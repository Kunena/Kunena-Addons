<?php

/**
 * @package     Kunena.plg_kunena_antispam
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Kunena\Antispam\Extension;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Http\Http;
use Kunena\Forum\Libraries\Event\KunenaCheckSpamEvent;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Plugin\Kunena\Antispam\Rules\ContentRules;
use Kunena\Plugin\Kunena\Antispam\Rules\StopForumSpam;
use Throwable;

\defined('_JEXEC') or die;

/**
 * Checks the first posts of new members (and of guests) before they are saved: links, banned words and, if chosen, a
 * StopForumSpam lookup of the IP address and of the e-mail address. A post which a check catches waits for a moderator
 * (Kunena's unapproved state) or is refused with a message, and is written in the log table #__kunena_antispam_log
 * (shown by the administrator module "Kunena Anti-Spam Log") and in the Joomla log file plg_kunena_antispam.php.
 *
 * Kunena 8.0 asks its plugins before it saves a new topic or a reply posted from the forum (onKunenaCheckSpam): the post can
 * be held or refused. Kunena 7.1 has no such event: the plugin listens to onKunenaBeforeSave of a new message on the site,
 * where it can only hold the post (a post which should be refused is held), because an exception there left a topic without a
 * post.
 *
 * Nothing is done to the accounts: a post of a member who has no approved post yet is only flagged in the log.
 */
class Antispam extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /** The option values of an action. */
    public const OFF = 0;

    public const HOLD = 1;

    public const REFUSE = 2;

    /** The category of the Joomla log. */
    public const LOG_CATEGORY = 'plg_kunena_antispam';

    protected $autoloadLanguage = true;

    private ?Http $http = null;

    private static bool $loggerAdded = false;

    public static function getSubscribedEvents(): array
    {
        // Kunena 8.0: the spam check of the forum. Kunena 7.1: the save of a new message.
        if (class_exists(KunenaCheckSpamEvent::class)) {
            return ['onKunenaCheckSpam' => 'onKunenaCheckSpam'];
        }

        return ['onKunenaBeforeSave' => 'onKunenaBeforeSave'];
    }

    /**
     * The HTTP client of the StopForumSpam lookup: the tests give one with a fake transport.
     *
     * @param   Http|null  $http  The client, null for the one of Joomla.
     *
     * @return  void
     */
    public function setHttp(?Http $http): void
    {
        $this->http = $http;
    }

    /**
     * Kunena 8.0: a new topic or a reply from the forum, before it is saved.
     *
     * @param   EventInterface  $event  The KunenaCheckSpamEvent.
     *
     * @return  void
     */
    public function onKunenaCheckSpam(EventInterface $event): void
    {
        try {
            $message  = $event->getMessage();
            $user     = $event->getUser();
            $category = $event->getCategory();
            $userid   = (int) $user->userid;

            $post = [
                'userid'    => $userid,
                'name'      => $userid ? (string) $user->username : (string) $message->name,
                'posts'     => (int) $user->posts,
                'moderator' => $userid && $user->isModerator($category),
                'email'     => $userid ? $this->emailOf($userid) : (string) $message->email,
                'ip'        => $event->getIp(),
                'subject'   => (string) $message->subject,
                // With the private part of the post, which the message does not have.
                'text'      => trim($message->message . "\n" . (method_exists($event, 'getPrivateText') ? $event->getPrivateText() : '')),
                'category'  => (int) $category->id,
                'topic'     => $event->isNewTopic() ? 0 : (int) $event->getTopic()->id,
            ];

            $result = $this->evaluate($post);

            if ($result['action'] === self::REFUSE) {
                $event->reject($result['notice']);
            } elseif ($result['action'] === self::HOLD) {
                $event->hold();
            }

            $this->record($post, $result);
        } catch (Throwable $e) {
            $this->logLine('Check failed, post let through: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /**
     * Kunena 7.1: a new message saved on the site. It can only be held: refusing it here left its new topic without a post.
     *
     * @param   EventInterface  $event  The KunenaBeforeSaveEvent: context, the table of the message, isNew.
     *
     * @return  void
     */
    public function onKunenaBeforeSave(EventInterface $event): void
    {
        try {
            if ($event->getArgument('context') !== 'com_kunena.message' || !$event->getArgument('isNew')) {
                return;
            }

            $app = $this->getApplication();

            if (!$app || !$app->isClient('site')) {
                return;
            }

            $table = $event->getArgument('subject');

            // Already waiting for a moderator (the forum holds it): nothing to add.
            if (!\is_object($table) || (int) ($table->hold ?? 0) !== 0) {
                return;
            }

            $user     = KunenaUserHelper::getMyself();
            $category = KunenaCategoryHelper::get((int) $table->catid);
            $userid   = (int) $user->userid;

            $post = [
                'userid'    => $userid,
                'name'      => $userid ? (string) $user->username : (string) ($table->name ?? ''),
                'posts'     => (int) $user->posts,
                'moderator' => $userid && $user->isModerator($category),
                'email'     => $userid ? $this->emailOf($userid) : (string) ($table->email ?? ''),
                'ip'        => KunenaUserHelper::getUserIp(),
                'subject'   => (string) ($table->subject ?? ''),
                'text'      => (string) ($table->message ?? ''),
                'category'  => (int) $table->catid,
                'topic'     => (int) ($table->parent ?? 0) ? (int) $table->thread : 0,
            ];

            $result = $this->evaluate($post);

            if ($result['action'] !== self::OFF) {
                // A refusal is a hold on Kunena 7.1.
                $result['action'] = self::HOLD;
                $table->hold      = 1;
            }

            $this->record($post, $result);
        } catch (Throwable $e) {
            $this->logLine('Check failed, post let through: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /**
     * The verdict for a post.
     *
     * @param   array  $post  userid, name, posts (approved posts of the member), moderator (bool), email, ip, subject, text.
     *
     * @return  array{action: int, reasons: string[], notice: string, flagged: bool, checked: bool}
     *          action: OFF, HOLD or REFUSE; reasons: what was found, for the log; notice: the text for the poster of a refused
     *          post; checked: false when the poster is not checked at all (moderator, trusted, enough posts).
     */
    public function evaluate(array $post): array
    {
        $result = ['action' => self::OFF, 'reasons' => [], 'notice' => '', 'flagged' => false, 'checked' => false];

        if (!$this->isChecked($post)) {
            return $result;
        }

        $result['checked'] = true;
        $hits              = [];

        // Links
        $linksMode = (int) $this->params->get('links_action', self::HOLD);

        if ($linksMode !== self::OFF) {
            $max     = max(0, (int) $this->params->get('links_max', 0));
            $allowed = ContentRules::domains((string) $this->params->get('links_allow', ''));
            $host    = mb_strtolower((string) Uri::getInstance(Uri::root())->getHost());

            if ($host !== '') {
                $allowed[] = preg_replace('~^www\.~', '', $host);
            }

            $links = ContentRules::links($post['subject'] . "\n" . $post['text'], $allowed);

            if (\count($links) > $max) {
                $hits[] = [
                    $linksMode,
                    'links: ' . \count($links),
                    $max ? Text::plural('PLG_KUNENA_ANTISPAM_REFUSED_LINKS_MAX', $max) : Text::_('PLG_KUNENA_ANTISPAM_REFUSED_LINKS'),
                ];
            }
        }

        // Banned words
        $wordsMode = (int) $this->params->get('words_action', self::HOLD);
        $words     = ContentRules::words((string) $this->params->get('words', ''));

        if ($wordsMode !== self::OFF && $words) {
            $found = ContentRules::bannedWords($post['subject'] . "\n" . $post['text'], $words);

            if ($found) {
                $hits[] = [$wordsMode, 'words: ' . implode(', ', \array_slice($found, 0, 5)), Text::_('PLG_KUNENA_ANTISPAM_REFUSED_WORDS')];
            }
        }

        // StopForumSpam: not asked when the post is refused already.
        $sfsMode  = (int) $this->params->get('sfs_action', self::HOLD);
        $refused  = \in_array(self::REFUSE, array_column($hits, 0), true);

        if ((int) $this->params->get('sfs', 0) && $sfsMode !== self::OFF && !$refused) {
            $threshold  = min(100, max(1, (int) $this->params->get('sfs_threshold', 50)));
            $email      = (int) $this->params->get('sfs_email', 1) ? (string) $post['email'] : '';
            $sfs        = new StopForumSpam($this->getDatabase(), $this->getHttp(), min(10, max(1, (int) $this->params->get('sfs_timeout', 3))));
            $confidence = $sfs->confidence((string) $post['ip'], $email);

            if ($confidence === null) {
                $this->logLine('StopForumSpam lookup failed, post let through: ' . $sfs->error(), Log::WARNING);
                $result['reasons'][] = 'sfs: lookup failed';
            } elseif ($confidence >= $threshold) {
                $hits[] = [$sfsMode, 'sfs: ' . round($confidence, 1) . '%', Text::_('PLG_KUNENA_ANTISPAM_REFUSED_SFS')];
            }
        }

        foreach ($hits as [$mode, $reason, $notice]) {
            $result['reasons'][] = $reason;

            if ($mode > $result['action']) {
                $result['action'] = $mode;
            }

            if ($mode === self::REFUSE && $result['notice'] === '') {
                $result['notice'] = $notice;
            }
        }

        $result['flagged'] = $result['action'] !== self::OFF && (int) $this->params->get('flag', 1)
            && $post['userid'] > 0 && (int) $post['posts'] === 0;

        return $result;
    }

    /**
     * Whether the poster is checked: guests (if chosen) and members with fewer approved posts than the option, who are not
     * moderators and not in a trusted group.
     */
    private function isChecked(array $post): bool
    {
        if (!empty($post['moderator'])) {
            return false;
        }

        $userid = (int) $post['userid'];

        if ($userid === 0) {
            return (bool) $this->params->get('guests', 1);
        }

        if ((int) $post['posts'] >= max(0, (int) $this->params->get('new_posts', 3))) {
            return false;
        }

        $trusted = array_map('intval', (array) $this->params->get('trusted_groups', []));

        return !$trusted || !array_intersect($trusted, Access::getGroupsByUser($userid));
    }

    /**
     * Write a post which was held, refused or flagged, or whose StopForumSpam lookup failed, in the log table and in the Joomla
     * log; forget the rows older than the option.
     */
    private function record(array $post, array $result): void
    {
        if ($result['action'] === self::OFF && !$result['reasons']) {
            return;
        }

        $action = match ($result['action']) {
            self::REFUSE => 'refused',
            self::HOLD   => 'held',
            default      => 'passed',
        };
        $reasons = mb_substr(implode('; ', $result['reasons']), 0, 255);

        $this->logLine(
            \sprintf('Post %s (user %d, IP %s, category %d): %s', $action, $post['userid'], $post['ip'], $post['category'], $reasons),
            $result['action'] === self::OFF ? Log::WARNING : Log::INFO
        );

        $db  = $this->getDatabase();
        $row = (object) [
            'created'     => Factory::getDate()->toSql(),
            'user_id'     => (int) $post['userid'],
            'username'    => mb_substr((string) $post['name'], 0, 150),
            'ip'          => mb_substr((string) $post['ip'], 0, 45),
            'category_id' => (int) $post['category'],
            'topic_id'    => (int) $post['topic'],
            'subject'     => mb_substr((string) $post['subject'], 0, 255),
            'action'      => $action,
            'reasons'     => $reasons,
            'flagged'     => $result['flagged'] ? 1 : 0,
        ];

        try {
            $db->insertObject('#__kunena_antispam_log', $row);

            $days = max(1, (int) $this->params->get('log_days', 90));
            $old  = Factory::getDate('-' . $days . ' days')->toSql();
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__kunena_antispam_log'))
                    ->where($db->quoteName('created') . ' < :old')
                    ->bind(':old', $old)
            )->execute();
        } catch (Throwable $e) {
            $this->logLine('The log table could not be written: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /**
     * The e-mail address of a member.
     */
    private function emailOf(int $userid): string
    {
        return (string) Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userid)->email;
    }

    /**
     * The HTTP client: the one given by setHttp(), else Joomla's.
     */
    private function getHttp(): Http
    {
        return $this->http ??= HttpFactory::getHttp();
    }

    /**
     * A line in the Joomla log file plg_kunena_antispam.php.
     */
    private function logLine(string $text, int $priority): void
    {
        if (!self::$loggerAdded) {
            Log::addLogger(['text_file' => 'plg_kunena_antispam.php'], Log::ALL, [self::LOG_CATEGORY]);
            self::$loggerAdded = true;
        }

        Log::add($text, $priority, self::LOG_CATEGORY);
    }
}
