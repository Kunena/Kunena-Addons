<?php

/**
 * @package     Kunena.plg_kunena_webhooks
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Kunena\Webhooks\Extension;

use InvalidArgumentException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Plugin\Kunena\Webhooks\Formatter;
use Kunena\Plugin\Kunena\Webhooks\Transport\CurlTransport;
use Kunena\Plugin\Kunena\Webhooks\Transport\TransportInterface;
use Kunena\Plugin\Kunena\Webhooks\UrlGuard;
use Throwable;

\defined('_JEXEC') or die;

/**
 * Posts a short message to chat channels (Discord, Slack, Microsoft Teams, Matrix, a generic JSON webhook) when something
 * happens in the forum: a new topic, a new reply, a post which waits for approval, a reported post (Kunena 8.0).
 *
 * The events: onKunenaAfterSave of a new message (and of a message which was approved: it is new to the readers then, its
 * state before comes from onKunenaBeforeSave), and onKunenaReportMessage. The messages are only collected during the
 * request: they are sent at its end, by a shutdown function (Kunena ends a post with a redirect, which leaves out
 * onAfterRespond). Under PHP-FPM the answer goes to the poster first (fastcgi_finish_request()), so the poster does not wait at
 * all; else each send has a short timeout and the request sends for a few seconds at most. A failure is written to the log
 * file kunena_webhooks.php, never shown.
 *
 * What a channel gets: the name of the poster as the post shows it, what happened, the subject of the topic, the category
 * and the address of the post. A channel which is not a staff channel gets nothing of a category which guests cannot read,
 * and no post waiting for approval or report. The excerpt of the text (when the option asks for it) is only sent for a
 * category which guests can read.
 */
final class Webhooks extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    public const EVENTS = ['topic', 'reply', 'pending', 'report'];

    /** The events which only a staff channel gets. */
    private const STAFF_EVENTS = ['pending', 'report'];

    /** The most messages sent by one request. */
    private const MAX_SENDS = 10;

    protected $autoloadLanguage = true;

    /** @var array[] The messages waiting for the end of the request. */
    private array $queue = [];

    /** @var array<int, int> The state of messages before their save, by id. */
    private array $holdBefore = [];

    /** @var int[]|null The categories which guests can read. */
    private ?array $publicCategories = null;

    /** @var array<int, int>|null The parent of each category. */
    private ?array $parents = null;

    private ?array $targets = null;

    private bool $shutdownRegistered = false;

    private ?TransportInterface $transport = null;

    /** @var callable|null */
    private $resolver = null;

    private ?Language $language = null;

    private static bool $loggerAdded = false;

    public static function getSubscribedEvents(): array
    {
        return [
            'onKunenaBeforeSave'    => 'onKunenaBeforeSave',
            'onKunenaAfterSave'     => 'onKunenaAfterSave',
            'onKunenaReportMessage' => 'onKunenaReportMessage',
        ];
    }

    /** The transport of the sends (the tests give a fake one). */
    public function setTransport(TransportInterface $transport): void
    {
        $this->transport = $transport;
    }

    /** The resolver of the names of the hosts: fn (string $host): string[] (the tests). */
    public function setResolver(?callable $resolver): void
    {
        $this->resolver = $resolver;
    }

    /** The categories which guests can read (the tests). */
    public function setPublicCategories(array $ids): void
    {
        $this->publicCategories = array_map('intval', $ids);
    }

    /** @return array[] The messages waiting for the end of the request (the tests). */
    public function getQueue(): array
    {
        return $this->queue;
    }

    /**
     * The state of a message before its save: a message which waited for approval and is published now is new to the readers.
     */
    public function onKunenaBeforeSave(EventInterface $event): void
    {
        $table = self::argument($event, 'subject', 1);
        $isNew = (bool) self::argument($event, 'isNew', 2);

        if ($isNew || !self::isMessage($table) || (int) ($table->hold ?? -1) !== 0 || !$this->targets()) {
            return;
        }

        $id = (int) ($table->id ?? 0);

        if ($id > 0 && !isset($this->holdBefore[$id])) {
            $db    = $this->getDatabase();
            $query = $db->createQuery()
                ->select($db->quoteName('hold'))
                ->from($db->quoteName('#__kunena_messages'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);

            $hold = $db->setQuery($query)->loadResult();

            if ($hold !== null) {
                $this->holdBefore[$id] = (int) $hold;
            }
        }
    }

    /**
     * A new message (a topic, a reply, or a post waiting for approval), or a message which was approved.
     */
    public function onKunenaAfterSave(EventInterface $event): void
    {
        $table = self::argument($event, 'subject', 1);
        $isNew = (bool) self::argument($event, 'isNew', 2);

        if (!self::isMessage($table) || !$this->targets()) {
            return;
        }

        $id   = (int) ($table->id ?? 0);
        $hold = (int) ($table->hold ?? -1);

        if ($id <= 0) {
            return;
        }

        if (!$isNew) {
            $before = $this->holdBefore[$id] ?? null;
            unset($this->holdBefore[$id]);

            // Approved now: new to the readers.
            if ($before !== 1 || $hold !== 0) {
                return;
            }
        }

        if ($hold === 0) {
            $type = (int) ($table->parent ?? 0) === 0 ? 'topic' : 'reply';
        } elseif ($hold === 1 && $isNew) {
            $type = 'pending';
        } else {
            return;
        }

        try {
            $this->collect($type, [
                'message_id'  => $id,
                'topic_id'    => (int) ($table->thread ?? 0),
                'category_id' => (int) ($table->catid ?? 0),
                'name'        => (string) ($table->name ?? ''),
                'subject'     => (string) ($table->subject ?? ''),
                'text'        => (string) ($table->message ?? ''),
                'hold'        => $hold,
            ]);
        } catch (Throwable $e) {
            $this->log('collect', $type, $e->getMessage());
        }
    }

    /**
     * A post reported to the moderators (Kunena 8.0: the event does not exist in Kunena 7.1).
     */
    public function onKunenaReportMessage(EventInterface $event): void
    {
        if (!$this->targets()) {
            return;
        }

        try {
            $message  = $event->getArgument('message');
            $reporter = $event->getArgument('reporter');

            if (!\is_object($message) || empty($message->id)) {
                return;
            }

            $this->collect('report', [
                'message_id'  => (int) $message->id,
                'topic_id'    => (int) $message->thread,
                'category_id' => (int) $message->catid,
                'name'        => \is_object($reporter) && method_exists($reporter, 'getName') ? (string) $reporter->getName() : '',
                'subject'     => (string) $message->subject,
                'text'        => '',
                'reason'      => (string) $event->getArgument('reason', ''),
                'hold'        => null,
            ]);
        } catch (Throwable $e) {
            $this->log('collect', 'report', $e->getMessage());
        }
    }

    /**
     * Makes the messages of an event for each target which takes it.
     *
     * @param   string  $event  topic, reply, pending or report.
     * @param   array   $post   message_id, topic_id, category_id, name, subject, text, hold, reason.
     */
    public function collect(string $event, array $post): void
    {
        $categoryId = (int) $post['category_id'];
        $isPublic   = \in_array($categoryId, $this->publicCategories(), true);
        $targets    = [];

        foreach ($this->targets() as $target) {
            if (!\in_array($event, $target['events'], true)) {
                continue;
            }

            if (!$target['staff'] && (!$isPublic || \in_array($event, self::STAFF_EVENTS, true))) {
                continue;
            }

            if ($target['categories'] && !$this->inCategories($categoryId, $target['categories'])) {
                continue;
            }

            $targets[] = $target;
        }

        if (!$targets) {
            return;
        }

        $topic = $this->loadTopic((int) $post['topic_id']);

        $notification = [
            'event'       => $event,
            'template'    => $this->text('PLG_KUNENA_WEBHOOKS_TEXT_' . strtoupper($event)),
            'name'        => self::clean($post['name']) ?: $this->text('PLG_KUNENA_WEBHOOKS_SOMEONE'),
            'subject'     => self::clean($topic['subject'] ?? $post['subject'], 200),
            'category'    => self::clean($this->categoryName($categoryId), 100),
            'category_id' => $categoryId,
            'topic_id'    => (int) $post['topic_id'],
            'message_id'  => (int) $post['message_id'],
            'url'         => $this->postUrl((int) $post['message_id'], (int) $post['topic_id'], $categoryId),
            'link'        => $this->text('PLG_KUNENA_WEBHOOKS_LINK'),
            'excerpt'     => '',
            'reason'      => '',
            'site'        => (string) $this->getApplication()->get('sitename'),
            'site_url'    => Uri::root(),
            'time'        => time(),
        ];

        // The text of the post: only of a category which guests can read, and only of a published post.
        $length = (int) $this->params->get('excerpt', 0);

        if ($length > 0 && $isPublic && \in_array($event, ['topic', 'reply'], true)) {
            $notification['excerpt'] = self::excerpt((string) $post['text'], min(500, $length));
        }

        if ($event === 'report' && ($post['reason'] ?? '') !== '') {
            $notification['reason'] = \sprintf($this->text('PLG_KUNENA_WEBHOOKS_TEXT_REASON'), self::clean($post['reason'], 200));
        }

        foreach ($targets as $target) {
            $this->queue[] = [
                'target'       => $target,
                'notification' => $notification,
                'check'        => ['id' => (int) $post['message_id'], 'hold' => $post['hold']],
            ];
        }

        if (!$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function([$this, 'deliver']);
        }
    }

    /**
     * Sends the messages of the request: called at its end, after the answer when PHP-FPM can do that.
     */
    public function deliver(bool $finishRequest = true): void
    {
        $queue       = $this->queue;
        $this->queue = [];

        if (!$queue) {
            return;
        }

        try {
            if ($finishRequest) {
                ignore_user_abort(true);

                if (\function_exists('fastcgi_finish_request')) {
                    while (ob_get_level() > 0 && @ob_end_flush()) {
                    }

                    fastcgi_finish_request();
                } elseif (\function_exists('litespeed_finish_request')) {
                    litespeed_finish_request();
                }
            }

            $timeout  = max(1, min(10, (int) $this->params->get('timeout', 3)));
            $allow    = (bool) $this->params->get('allow_private', 0);
            $deadline = microtime(true) + min(15, 3 * $timeout);
            $checked  = [];
            $sent     = 0;

            foreach ($queue as $item) {
                $target = $item['target'];
                $event  = $item['notification']['event'];

                if ($sent >= self::MAX_SENDS || microtime(true) > $deadline) {
                    $this->log($target['title'], $event, 'skipped: the time or the number of sends of the request is used up');
                    continue;
                }

                // The post as it is at the end of the request: a post which a check removed after its save is not announced.
                $id = $item['check']['id'];

                if ($item['check']['hold'] !== null) {
                    $checked[$id] ??= $this->currentHold($id);

                    if ($checked[$id] !== $item['check']['hold']) {
                        continue;
                    }
                }

                try {
                    $address = UrlGuard::resolve($target['url'], $allow, $this->resolver);
                } catch (InvalidArgumentException $e) {
                    $this->log($target['title'], $event, 'refused address (' . $e->getMessage() . ')');
                    continue;
                }

                $payload = Formatter::build($target['format'], $item['notification'], $target['secret']);
                $sent++;

                try {
                    $status = ($this->transport ??= new CurlTransport())->post($target['url'], $payload['body'], $payload['headers'], $address, $timeout);

                    if ($status < 200 || $status >= 300) {
                        $this->log($target['title'], $event, 'HTTP ' . $status . ' from ' . $address['host']);
                    }
                } catch (Throwable $e) {
                    $this->log($target['title'], $event, 'no answer from ' . $address['host'] . ': ' . $e->getMessage());
                }
            }
        } catch (Throwable $e) {
            $this->log('-', '-', $e->getMessage());
        }
    }

    /**
     * The targets of the options which are on and have a good format: title, url, format, events, categories, staff, secret.
     *
     * @return  array[]
     */
    public function targets(): array
    {
        if ($this->targets !== null) {
            return $this->targets;
        }

        $this->targets = [];

        foreach ((array) $this->params->get('targets', []) as $row) {
            $row = (array) $row;

            if (isset($row['enabled']) && !(int) $row['enabled']) {
                continue;
            }

            $url    = trim((string) ($row['url'] ?? ''));
            $format = (string) ($row['format'] ?? '');
            $events = array_values(array_intersect(self::EVENTS, array_map('strval', (array) ($row['events'] ?? []))));

            if ($url === '' || !\in_array($format, Formatter::FORMATS, true) || !$events) {
                continue;
            }

            $categories = $row['categories'] ?? [];

            if (\is_string($categories)) {
                $categories = explode(',', $categories);
            }

            $this->targets[] = [
                'title'      => trim((string) ($row['title'] ?? '')) ?: parse_url($url, PHP_URL_HOST),
                'url'        => $url,
                'format'     => $format,
                'events'     => $events,
                'categories' => array_values(array_filter(array_map('intval', (array) $categories), static fn ($id) => $id > 0)),
                'staff'      => (bool) (int) ($row['staff'] ?? 0),
                'secret'     => $format === 'json' ? (string) ($row['secret'] ?? '') : '',
            ];
        }

        return $this->targets;
    }

    /**
     * Whether a category is one of the chosen ones or in one of them.
     */
    private function inCategories(int $categoryId, array $chosen): bool
    {
        if ($this->parents === null) {
            $db            = $this->getDatabase();
            $query         = $db->createQuery()
                ->select($db->quoteName(['id', 'parentid']))
                ->from($db->quoteName('#__kunena_categories'));
            $this->parents = array_map('intval', $db->setQuery($query)->loadAssocList('id', 'parentid'));
        }

        for ($depth = 0, $id = $categoryId; $id > 0 && $depth < 100; $depth++) {
            if (\in_array($id, $chosen, true)) {
                return true;
            }

            $id = $this->parents[$id] ?? 0;
        }

        return false;
    }

    /**
     * The categories which the guests can read, as Kunena says (closed when it cannot say).
     *
     * @return  int[]
     */
    private function publicCategories(): array
    {
        if ($this->publicCategories === null) {
            try {
                $this->publicCategories = array_map('intval', (array) KunenaAccess::getInstance()->getAllowedCategories(0));
            } catch (Throwable) {
                $this->publicCategories = [];
            }
        }

        return $this->publicCategories;
    }

    private function loadTopic(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['subject', 'category_id']))
            ->from($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadAssoc() ?: null;
    }

    private function categoryName(int $id): string
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('name'))
            ->from($db->quoteName('#__kunena_categories'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return (string) $db->setQuery($query)->loadResult();
    }

    private function currentHold(int $id): ?int
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('hold'))
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $hold = $db->setQuery($query)->loadResult();

        return $hold === null ? null : (int) $hold;
    }

    /**
     * The address of a post: the address of the forum on the site, else the address without SEF.
     */
    private function postUrl(int $messageId, int $topicId, int $categoryId): string
    {
        $plain = rtrim(Uri::root(), '/') . '/index.php?option=com_kunena&view=topic&catid=' . $categoryId . '&id=' . $topicId . '&mesid=' . $messageId;

        if (!$this->getApplication()->isClient('site')) {
            return $plain;
        }

        try {
            $relative = KunenaMessageHelper::get($messageId)->getPermaUrl(null, false);

            if (\is_string($relative) && str_starts_with($relative, '/')) {
                return Uri::getInstance()->toString(['scheme', 'host', 'port']) . $relative;
            }
        } catch (Throwable) {
        }

        return $plain;
    }

    /**
     * A text of the plugin in the default language of the site: the channel is the same for all the posters.
     */
    private function text(string $key): string
    {
        if ($this->language === null) {
            try {
                $tag            = ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
                $this->language = Factory::getContainer()->get(LanguageFactoryInterface::class)->createLanguage($tag);
                $this->language->load('plg_kunena_webhooks', JPATH_ADMINISTRATOR)
                    || $this->language->load('plg_kunena_webhooks', JPATH_PLUGINS . '/kunena/webhooks');

                if (!$this->language->hasKey('PLG_KUNENA_WEBHOOKS_TEXT_TOPIC')) {
                    $this->language->load('plg_kunena_webhooks', JPATH_PLUGINS . '/kunena/webhooks', 'en-GB');
                }
            } catch (Throwable) {
                $this->language = $this->getApplication()->getLanguage();
            }
        }

        return $this->language->_($key);
    }

    /**
     * The start of the text of a post in plain text: without the parts which guests do not see ([hide], [confidential]),
     * quotes, code, images and attachments, and without any BBCode.
     */
    public static function excerpt(string $bbcode, int $length): string
    {
        $text = $bbcode;

        foreach (['confidential', 'hide', 'spoiler', 'quote', 'code', 'img', 'attachment', 'video', 'ebay', 'map', 'tweet', 'instagram', 'soundcloud'] as $tag) {
            $text = preg_replace('#\[' . $tag . '(?:[= ][^\]]*)?\].*?\[/' . $tag . '\]#isu', ' ', $text) ?? '';
        }

        // A block which is not closed hides the rest.
        $text = preg_replace('#\[(?:confidential|hide)(?:[= ][^\]]*)?\].*$#isu', ' ', $text) ?? '';
        $text = preg_replace('#\[/?[a-z*][^\]]{0,200}\]#iu', '', $text) ?? '';

        return self::clean(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $length);
    }

    /**
     * A value of the forum on one line, without control characters, cut at a length.
     */
    public static function clean(string $value, int $length = 100): string
    {
        $value = trim(preg_replace('/[\s\p{Cc}\p{Cf}]+/u', ' ', $value) ?? '');

        return mb_strlen($value) > $length ? rtrim(mb_substr($value, 0, $length - 1)) . '…' : $value;
    }

    /**
     * Writes a failure to the log file kunena_webhooks.php: the title of the target and the host, never the address (it holds
     * the secret of the webhook).
     */
    private function log(string $target, string $event, string $message): void
    {
        try {
            if (!self::$loggerAdded) {
                self::$loggerAdded = true;
                Log::addLogger(['text_file' => 'kunena_webhooks.php'], Log::ALL, ['kunena.webhooks']);
            }

            Log::add(\sprintf('%s [%s]: %s', $target, $event, $message), Log::WARNING, 'kunena.webhooks');
        } catch (Throwable) {
        }
    }

    private static function isMessage(mixed $table): bool
    {
        return \is_object($table) && method_exists($table, 'getTableName') && $table->getTableName() === '#__kunena_messages';
    }

    private static function argument(EventInterface $event, string $name, int $position): mixed
    {
        return $event->getArgument($name) ?? $event->getArgument($position);
    }
}
