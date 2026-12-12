<?php

/**
 * @package     Kunena.plg_actionlog_kunena
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Actionlog\Kunena\Extension;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Actionlogs\Administrator\Plugin\ActionLogPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Throwable;

\defined('_JEXEC') or die;

/**
 * Writes the moderation of the Kunena forum to the User Actions Log of Joomla.
 *
 * Kunena has no event per moderation action, so the plugin reads them from the events it has in 7.1 and 8.0: before a topic,
 * a message or a category is saved (onKunenaBeforeSave) the row as it is in the database is read, and after the save
 * (onKunenaAfterSave) the two are compared: the state of approval or deletion, the lock, the sticky flag, the category, the
 * topic it was merged into, the text of a post. A delete for good is read from onKunenaBeforeDelete and onKunenaAfterDelete.
 * The bans of Kunena have no event at all: at the end of a request to Kunena which sent a form, the bans which the user
 * created or changed in that request are read from their table. A post moved or split into another topic is read the same
 * way: its topic before (onAfterRoute) and after the request.
 *
 * The entries of a request are written at its end (a shutdown function: Kunena ends its moderation with a redirect, which
 * leaves out onAfterRespond), so that one action which saves several rows (a post approved, then its topic) gives one entry.
 */
final class Kunena extends ActionLogPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /** The extension of the entries: the one Kunena registers in "Events To Log", as Kunena 8.0 does for its own copy. */
    public const EXTENSION = 'com_kunena';

    /** The columns of a category which are no setting: the counters, the last post, the check-out and the order. */
    private const CATEGORY_IGNORED = [
        'numTopics', 'numPosts', 'last_topic_id', 'last_post_id', 'last_post_time', 'checked_out', 'checked_out_time', 'hits',
        'ordering',
    ];

    /** A topic and a post action which are the same action when both are done in one request (the topic follows its post). */
    private const SAME_ACTION = [
        'TOPIC_APPROVED'   => 'POST_APPROVED',
        'TOPIC_UNAPPROVED' => 'POST_UNAPPROVED',
        'TOPIC_DELETED'    => 'POST_DELETED',
        'TOPIC_RESTORED'   => 'POST_RESTORED',
    ];

    /** The actions which are left out when users do them to their own posts (unless the option says otherwise). */
    private const OWN_ACTIONS = ['POST_DELETED', 'POST_RESTORED', 'TOPIC_DELETED', 'TOPIC_RESTORED'];

    protected $autoloadLanguage = true;

    /** @var array<string, array<int, array>> The rows before their save, by kind and id. */
    private array $before = [];

    /** @var array<int, array> The rows before their delete, by kind and id. */
    private array $deleting = [];

    /** @var int[] The topics created in this request. */
    private array $createdTopics = [];

    /** @var array[] The entries of this request. */
    private array $entries = [];

    /** @var array|null The post which a move request moves, with its topic before the request. */
    private ?array $movingPost = null;

    /** @var array<int, string> The names of the categories, by id. */
    private array $categoryNames = [];

    private bool $shutdownRegistered = false;

    private ?bool $loggable = null;

    /** @var callable|null Writes an entry instead of the action log model (the tests). */
    private $writer = null;

    /** The start of the request, as the dates of the bans (UTC). */
    private string $requestStart;

    public function __construct($config = [])
    {
        parent::__construct(...\func_get_args());

        $this->requestStart = gmdate('Y-m-d H:i:s', (int) ($_SERVER['REQUEST_TIME'] ?? time()));
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterRoute'         => 'onAfterRoute',
            'onKunenaBeforeSave'   => 'onKunenaBeforeSave',
            'onKunenaAfterSave'    => 'onKunenaAfterSave',
            'onKunenaBeforeDelete' => 'onKunenaBeforeDelete',
            'onKunenaAfterDelete'  => 'onKunenaAfterDelete',
        ];
    }

    /**
     * Writes the entries through this callable instead of the model of the action log: fn (array $message, string $key,
     * string $context, int $userId). For the tests.
     */
    public function setWriter(?callable $writer): void
    {
        $this->writer = $writer;
    }

    /**
     * Sets the start of the request, as a date of the database (UTC). For the tests.
     */
    public function setRequestStart(string $date): void
    {
        $this->requestStart = $date;
    }

    /**
     * A request to Kunena which sent a form: the end of the request looks for the bans of the user, and a move of a post
     * remembers the topic of the post.
     */
    public function onAfterRoute(EventInterface $event): void
    {
        if (!$this->isLoggable() || $this->actorId() === 0) {
            return;
        }

        $input = $this->getApplication()->getInput();

        if ($input->getCmd('option') !== 'com_kunena' || strtoupper($input->getMethod()) !== 'POST') {
            return;
        }

        $this->registerShutdown();

        $task  = $input->getCmd('task');
        $mesid = $input->getInt('mesid', 0);

        if (($task === 'move' || $task === 'topic.move') && $mesid > 0) {
            $this->rememberMovingPost($mesid, $input->getWord('mode', 'selected') === 'newer');
        }
    }

    /**
     * The row of a topic, a message or a category as it is before its save.
     */
    public function onKunenaBeforeSave(EventInterface $event): void
    {
        $table = self::argument($event, 'subject', 1);
        $isNew = (bool) self::argument($event, 'isNew', 2);
        $kind  = self::kind($table);

        if ($isNew || $kind === null || !$this->isLoggable() || $this->actorId() === 0) {
            return;
        }

        if ($kind === 'category' && !$this->logsCategories()) {
            return;
        }

        $id = (int) ($table->id ?? 0);

        if ($id > 0 && !isset($this->before[$kind][$id])) {
            $row = $this->loadRow($kind, $id);

            if ($row !== null) {
                $this->before[$kind][$id] = $row;
            }
        }
    }

    /**
     * Compares the saved row with the row before.
     */
    public function onKunenaAfterSave(EventInterface $event): void
    {
        $table = self::argument($event, 'subject', 1);
        $isNew = (bool) self::argument($event, 'isNew', 2);
        $kind  = self::kind($table);

        if ($kind === null || !$this->isLoggable() || $this->actorId() === 0) {
            return;
        }

        $id = (int) ($table->id ?? 0);

        if ($id <= 0) {
            return;
        }

        $after = get_object_vars($table);

        if ($isNew) {
            if ($kind === 'topic') {
                $this->createdTopics[] = $id;
            } elseif ($kind === 'category' && $this->logsCategories()) {
                $this->add('CATEGORY_CREATED', 'category', $this->categoryData($id, (string) ($after['name'] ?? '')));
            }

            return;
        }

        $before = $this->before[$kind][$id] ?? null;

        if ($before === null) {
            return;
        }

        // A second save of the same row in the request compares with this one.
        $this->before[$kind][$id] = array_merge($before, array_intersect_key($after, $before));

        match ($kind) {
            'topic'    => $this->compareTopic($id, $before, $after),
            'message'  => $this->compareMessage($id, $before, $after),
            'category' => $this->compareCategory($id, $before, $after),
        };
    }

    /**
     * The row which is deleted, as it is before its delete.
     */
    public function onKunenaBeforeDelete(EventInterface $event): void
    {
        $table = self::argument($event, 'subject', 1);
        $kind  = self::kind($table);

        if ($kind === null || !$this->isLoggable() || $this->actorId() === 0) {
            return;
        }

        $id = (int) ($table->id ?? 0);

        if ($id > 0) {
            $this->deleting[$kind][$id] = $this->loadRow($kind, $id) ?? get_object_vars($table);
        }
    }

    /**
     * A topic, a post or a category deleted for good.
     */
    public function onKunenaAfterDelete(EventInterface $event): void
    {
        $table = self::argument($event, 'subject', 1);
        $kind  = self::kind($table);

        if ($kind === null || !$this->isLoggable() || $this->actorId() === 0) {
            return;
        }

        $id  = (int) ($table->id ?? 0);
        $row = $this->deleting[$kind][$id] ?? get_object_vars($table);

        unset($this->deleting[$kind][$id]);

        if ($id <= 0) {
            return;
        }

        if ($kind === 'topic') {
            // A shadow of a moved topic is no topic of its own.
            if ((int) ($row['moved_id'] ?? 0) > 0) {
                return;
            }

            $data = $this->topicData($id, (string) ($row['subject'] ?? ''), (int) ($row['category_id'] ?? 0), false);
            $this->add('TOPIC_DESTROYED', 'topic', $data, $id);
        } elseif ($kind === 'message') {
            $data               = $this->topicData((int) ($row['thread'] ?? 0), (string) ($row['subject'] ?? ''), (int) ($row['catid'] ?? 0));
            $data['id']         = $id;
            $data['authorname'] = self::text($row['name'] ?? '');
            $this->add('POST_DESTROYED', 'post', $data, (int) ($row['thread'] ?? 0));
        } elseif ($this->logsCategories()) {
            $data = $this->categoryData($id, (string) ($row['name'] ?? ''), false);
            $this->add('CATEGORY_DELETED', 'category', $data);
        }
    }

    /**
     * Writes the entries of the request: called at its end.
     */
    public function flush(): void
    {
        try {
            if ($this->getApplication()->getInput()->getCmd('option') === 'com_kunena' && $this->params->get('bans', 1)) {
                $this->findBans();
            }

            if ($this->movingPost !== null) {
                $this->findMovedPost();
            }

            $entries       = $this->finalEntries();
            $this->entries = [];

            foreach ($entries as $entry) {
                $this->write($entry);
            }
        } catch (Throwable) {
            // The log never breaks the forum, and nothing is shown after the page.
        }
    }

    /**
     * The entries as they are written: one per action, without those of Kunena's own copy, without the users' own posts.
     *
     * @return  array[]
     */
    public function finalEntries(): array
    {
        $entries = $this->entries;
        $own     = (bool) $this->params->get('own', 0);
        $core    = $this->kunenaCopies();

        // Topics deleted for good take their posts with them.
        $destroyed = [];

        foreach ($entries as $entry) {
            if ($entry['key'] === 'TOPIC_DESTROYED') {
                $destroyed[$entry['topic']] = true;
            }
        }

        $postActions = [];

        foreach ($entries as $entry) {
            if ($entry['group'] === 'post') {
                $postActions[$entry['key'] . ':' . $entry['topic']] = true;
            }
        }

        $result = [];

        foreach ($entries as $entry) {
            if ($entry['key'] === 'POST_DESTROYED' && isset($destroyed[$entry['topic']])) {
                continue;
            }

            if (isset(self::SAME_ACTION[$entry['key']], $postActions[self::SAME_ACTION[$entry['key']] . ':' . $entry['topic']])) {
                continue;
            }

            if (!$own && \in_array($entry['key'], self::OWN_ACTIONS, true) && $entry['author'] !== null && $entry['author'] === $entry['user']) {
                continue;
            }

            // Kunena 8.0 writes the moderation of its frontend itself when its option says so: not twice.
            if ($core && $entry['site'] && $entry['group'] !== 'category') {
                continue;
            }

            $result[] = $entry;
        }

        return $result;
    }

    private function compareTopic(int $id, array $before, array $after): void
    {
        // A shadow (the place where a moved topic was) is no topic of its own.
        if ((int) $before['moved_id'] > 0) {
            return;
        }

        $author   = (int) $before['first_post_userid'];
        $title    = (string) ($after['subject'] ?? $before['subject']);
        $category = (int) ($after['category_id'] ?? $before['category_id']);
        $movedId  = (int) ($after['moved_id'] ?? 0);

        if ($movedId > 0) {
            $target = $this->loadRow('topic', $movedId);

            if ($target === null) {
                return;
            }

            $data = $this->topicData($movedId, (string) $target['subject'], (int) $target['category_id']);

            if (\in_array($movedId, $this->createdTopics, true)) {
                // Moved with a shadow: the topic is the new one, in the target category.
                $data['fromcategory'] = $this->categoryName((int) $before['category_id']);
                $this->add('TOPIC_MOVED', 'topic', $data, $movedId);
            } else {
                $data['targetlink']  = $data['topiclink'];
                $data['targettitle'] = $data['title'];
                $data['title']       = self::text($before['subject']);
                $data['id']          = $id;
                $this->add('TOPIC_MERGED', 'topic', $data, $id);
            }

            return;
        }

        $data = $this->topicData($id, $title, $category);

        if ((int) $before['category_id'] !== $category && $category > 0) {
            $moved                 = $data;
            $moved['fromcategory'] = $this->categoryName((int) $before['category_id']);
            $this->add('TOPIC_MOVED', 'topic', $moved, $id);
        }

        if (isset($after['hold'])) {
            $key = self::holdChange('TOPIC', (int) $before['hold'], (int) $after['hold']);

            if ($key !== null) {
                $this->add($key, 'topic', $data, $id, $author);
            }
        }

        if (isset($after['locked']) && (int) $before['locked'] !== (int) $after['locked']) {
            $this->add((int) $after['locked'] ? 'TOPIC_LOCKED' : 'TOPIC_UNLOCKED', 'topic', $data, $id, $author);
        }

        if (isset($after['ordering']) && ((int) $before['ordering'] > 0) !== ((int) $after['ordering'] > 0)) {
            $this->add((int) $after['ordering'] > 0 ? 'TOPIC_STICKY' : 'TOPIC_UNSTICKY', 'topic', $data, $id, $author);
        }
    }

    private function compareMessage(int $id, array $before, array $after): void
    {
        $author = (int) $before['userid'];
        $topic  = (int) ($after['thread'] ?? $before['thread']);
        $data   = $this->postData($id, $topic, (int) ($after['catid'] ?? $before['catid']), (string) $before['name']);

        if (isset($after['hold'])) {
            $key = self::holdChange('POST', (int) $before['hold'], (int) $after['hold']);

            if ($key !== null) {
                $this->add($key, 'post', $data, $topic, $author);
            }
        }

        // An edit of the post of someone else: its subject or its text changed.
        $edited = (isset($after['subject']) && (string) $after['subject'] !== (string) $before['subject'])
            || (isset($after['message']) && $before['message'] !== null && trim((string) $after['message']) !== trim((string) $before['message']));

        if ($edited && $author !== $this->actorId()) {
            $this->add('POST_EDITED', 'post', $data, $topic, $author);
        }
    }

    private function compareCategory(int $id, array $before, array $after): void
    {
        $data = $this->categoryData($id, (string) ($after['name'] ?? $before['name']));

        if (isset($after['published']) && (int) $after['published'] !== (int) $before['published']) {
            $key = match ((int) $after['published']) {
                1       => 'CATEGORY_PUBLISHED',
                2       => 'CATEGORY_ARCHIVED',
                -2      => 'CATEGORY_TRASHED',
                default => 'CATEGORY_UNPUBLISHED',
            };
            $this->add($key, 'category', $data);
        }

        $changed = [];

        foreach ($before as $column => $value) {
            if ($column === 'id' || $column === 'published' || \in_array($column, self::CATEGORY_IGNORED, true) || !\array_key_exists($column, $after)) {
                continue;
            }

            $new = $after[$column];

            // A column which the save does not write.
            if ($new === null) {
                continue;
            }

            if (\is_array($new) || \is_object($new)) {
                $new = json_encode($new);
            }

            if ((string) $new !== (string) $value) {
                $changed[] = $column;
            }
        }

        if ($changed) {
            $data['fields'] = implode(', ', $changed);
            $this->add('CATEGORY_EDITED', 'category', $data);
        }
    }

    /**
     * The bans which the user created or changed in this request (Kunena has no event for them).
     */
    private function findBans(): void
    {
        $input = $this->getApplication()->getInput();
        $actor = $this->actorId();

        if ($actor === 0 || strtoupper($input->getMethod()) !== 'POST' || !$this->isLoggable()) {
            return;
        }

        $db    = $this->getDatabase();
        $start = $this->requestStart;
        $query = $db->createQuery()
            ->select($db->quoteName(['b.id', 'b.userid', 'b.ip', 'b.blocked', 'b.expiration', 'b.created_by', 'b.created_time', 'b.modified_by', 'b.modified_time']))
            ->select($db->quoteName(['u.username', 'u.name']))
            ->from($db->quoteName('#__kunena_users_banned', 'b'))
            ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('b.userid'))
            ->where(
                '((' . $db->quoteName('b.created_by') . ' = :actor1 AND ' . $db->quoteName('b.created_time') . ' >= :start1)'
                . ' OR (' . $db->quoteName('b.modified_by') . ' = :actor2 AND ' . $db->quoteName('b.modified_time') . ' >= :start2))'
            )
            ->bind(':actor1', $actor, ParameterType::INTEGER)
            ->bind(':actor2', $actor, ParameterType::INTEGER)
            ->bind(':start1', $start)
            ->bind(':start2', $start)
            ->order($db->quoteName('b.id'));

        $now = gmdate('Y-m-d H:i:s');

        foreach ($db->setQuery($query)->loadAssocList() as $ban) {
            $this->addBan($ban, $start, $now);
        }
    }

    /**
     * The entry of one ban: created (a ban or a block, until a date or for life), ended, or changed.
     */
    public function addBan(array $ban, string $start, string $now): void
    {
        $userId     = (int) $ban['userid'];
        $expiration = (string) ($ban['expiration'] ?? '');
        $lifetime   = $expiration === '' || str_starts_with($expiration, '0000') || str_starts_with($expiration, '1000');
        $created    = (string) $ban['created_time'] >= $start && (int) $ban['created_by'] === $this->actorId();

        $data = [
            'id'         => $userId ?: (int) $ban['id'],
            'banid'      => (string) (int) $ban['id'],
            'expiration' => $lifetime ? '' : $expiration,
        ];

        if ($userId > 0) {
            $data['targetusername'] = self::text($ban['username'] ?? ('#' . $userId));
            $data['targetlink']     = 'index.php?option=com_kunena&view=user&layout=edit&userid=' . $userId;
        }

        if ($created) {
            $key = $userId > 0 ? ((int) $ban['blocked'] ? 'USER_BLOCKED' : 'USER_BANNED') : 'IP_BANNED';
            $key .= $lifetime ? '_LIFETIME' : '';
        } elseif (!$lifetime && $expiration <= $now) {
            $key = $userId > 0 ? 'USER_UNBANNED' : 'IP_UNBANNED';
        } else {
            $key = ($userId > 0 ? 'USER_BAN_CHANGED' : 'IP_BAN_CHANGED') . ($lifetime ? '_LIFETIME' : '');
        }

        $this->add($key, 'user', $data, 0, null, 'com_kunena.user');
    }

    /**
     * A post moved or split by the moderation of a topic: its topic before the request.
     */
    private function rememberMovingPost(int $mesid, bool $newer): void
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['m.thread', 'm.name', 't.subject']))
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->join('LEFT', $db->quoteName('#__kunena_topics', 't'), $db->quoteName('t.id') . ' = ' . $db->quoteName('m.thread'))
            ->where($db->quoteName('m.id') . ' = :id')
            ->bind(':id', $mesid, ParameterType::INTEGER);
        $row = $db->setQuery($query)->loadAssoc();

        if ($row) {
            $this->movingPost = ['id' => $mesid, 'thread' => (int) $row['thread'], 'subject' => (string) $row['subject'], 'name' => (string) $row['name'], 'newer' => $newer];
        }
    }

    /**
     * The post of a move request, when it is in another topic now: moved into an existing topic, or split into a new one.
     */
    private function findMovedPost(): void
    {
        $moving           = $this->movingPost;
        $this->movingPost = null;
        $db               = $this->getDatabase();
        $query            = $db->createQuery()
            ->select($db->quoteName(['thread', 'catid']))
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $moving['id'], ParameterType::INTEGER);
        $row = $db->setQuery($query)->loadAssoc();

        if (!$row || (int) $row['thread'] === $moving['thread']) {
            return;
        }

        $target = (int) $row['thread'];
        $data   = $this->postData($moving['id'], $target, (int) $row['catid'], $moving['name']);

        $data['fromtitle'] = self::text($moving['subject']);
        $key               = \in_array($target, $this->createdTopics, true) ? 'POST_SPLIT' : 'POST_MOVED';
        $key .= $moving['newer'] ? '_NEWER' : '';

        $this->add($key, 'post', $data, $target);
    }

    /**
     * Adds an entry of the request.
     */
    private function add(string $key, string $group, array $data, int $topic = 0, ?int $author = null, ?string $context = null): void
    {
        $app  = $this->getApplication();
        $user = $app->getIdentity();

        $data['userid']      = (string) $this->actorId();
        $data['username']    = self::text($user->username ?? '');
        $data['accountlink'] = 'index.php?option=com_users&task=user.edit&id=' . $this->actorId();

        $this->entries[] = [
            'key'     => $key,
            'group'   => $group,
            'context' => $context ?? 'com_kunena.' . $group,
            'topic'   => $topic,
            'author'  => $author,
            'user'    => $this->actorId(),
            'site'    => $app->isClient('site'),
            'data'    => $data,
        ];

        $this->registerShutdown();
    }

    private function write(array $entry): void
    {
        $key = 'PLG_ACTIONLOG_KUNENA_' . $entry['key'];

        if ($this->writer !== null) {
            ($this->writer)($entry['data'], $key, $entry['context'], $entry['user']);

            return;
        }

        $this->addLog([$entry['data']], $key, $entry['context'], $entry['user']);
    }

    private function registerShutdown(): void
    {
        if (!$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function([$this, 'flush']);
        }
    }

    /**
     * The entries waiting for the end of the request (the tests).
     *
     * @return  array[]
     */
    public function getEntries(): array
    {
        return $this->entries;
    }

    private function topicData(int $topicId, string $title, int $categoryId, bool $link = true): array
    {
        return [
            'id'        => $topicId,
            'title'     => self::text($title),
            'topiclink' => $link && $topicId > 0 ? self::siteLink('index.php?option=com_kunena&view=topic&catid=' . $categoryId . '&id=' . $topicId) : '',
            'category'  => $this->categoryName($categoryId),
            'catid'     => (string) $categoryId,
        ];
    }

    private function postData(int $messageId, int $topicId, int $categoryId, string $author): array
    {
        $topic = $topicId > 0 ? $this->loadRow('topic', $topicId) : null;
        $data  = $this->topicData($topicId, (string) ($topic['subject'] ?? ''), $categoryId);

        $data['id']         = $messageId;
        $data['postlink']   = self::siteLink('index.php?option=com_kunena&view=topic&catid=' . $categoryId . '&id=' . $topicId . '&mesid=' . $messageId);
        $data['authorname'] = self::text($author);

        return $data;
    }

    private function categoryData(int $id, string $name, bool $link = true): array
    {
        $this->categoryNames[$id] = self::text($name);

        return [
            'id'           => $id,
            'category'     => self::text($name),
            'categorylink' => $link ? 'index.php?option=com_kunena&view=category&layout=edit&catid=' . $id : '',
        ];
    }

    private function categoryName(int $id): string
    {
        if ($id <= 0) {
            return '';
        }

        if (!isset($this->categoryNames[$id])) {
            $row                      = $this->loadRow('category', $id);
            $this->categoryNames[$id] = self::text($row['name'] ?? ('#' . $id));
        }

        return $this->categoryNames[$id];
    }

    /**
     * The row of a topic, a message (with its text) or a category in the database.
     */
    private function loadRow(string $kind, int $id): ?array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        switch ($kind) {
            case 'topic':
                $query->select($db->quoteName(['hold', 'locked', 'ordering', 'category_id', 'moved_id', 'subject', 'first_post_userid']))
                    ->from($db->quoteName('#__kunena_topics'));
                break;

            case 'message':
                $query->select($db->quoteName(['m.hold', 'm.thread', 'm.catid', 'm.subject', 'm.userid', 'm.name', 't.message']))
                    ->from($db->quoteName('#__kunena_messages', 'm'))
                    ->join('LEFT', $db->quoteName('#__kunena_messages_text', 't'), $db->quoteName('t.mesid') . ' = ' . $db->quoteName('m.id'));
                break;

            default:
                $query->select('*')
                    ->from($db->quoteName('#__kunena_categories'));
        }

        $query->where($db->quoteName($kind === 'message' ? 'm.id' : 'id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        $row = $db->setQuery($query)->loadAssoc();

        return $row ?: null;
    }

    /**
     * The action of a change of the state of a topic or a post (0 published, 1 waiting for approval, 2 and 3 deleted).
     */
    public static function holdChange(string $prefix, int $before, int $after): ?string
    {
        if ($before === $after) {
            return null;
        }

        $wasDeleted = $before >= 2;
        $isDeleted  = $after >= 2;

        if ($isDeleted && !$wasDeleted) {
            return $prefix . '_DELETED';
        }

        if ($wasDeleted && !$isDeleted) {
            return $prefix . '_RESTORED';
        }

        if ($before === 1 && $after === 0) {
            return $prefix . '_APPROVED';
        }

        if ($before === 0 && $after === 1) {
            return $prefix . '_UNAPPROVED';
        }

        return null;
    }

    /**
     * The kind of a table of Kunena which the plugin follows: topic, message or category.
     */
    public static function kind(mixed $table): ?string
    {
        if (!\is_object($table) || !method_exists($table, 'getTableName')) {
            return null;
        }

        return match ($table->getTableName()) {
            '#__kunena_topics'     => 'topic',
            '#__kunena_messages'   => 'message',
            '#__kunena_categories' => 'category',
            default                => null,
        };
    }

    /**
     * An argument of an event of Kunena, by its name or its position (the events of Kunena 7.1 and 8.0 are made with a list).
     */
    private static function argument(EventInterface $event, string $name, int $position): mixed
    {
        return $event->getArgument($name) ?? $event->getArgument($position);
    }

    /**
     * A value written by a user, without braces: Joomla must never read it as a placeholder of the message.
     */
    public static function text(mixed $value): string
    {
        return str_replace(['{', '}'], ['(', ')'], trim((string) $value));
    }

    /**
     * An address of the forum for the log: absolute, so that the log of the administrator does not make it one of its own.
     */
    private static function siteLink(string $url): string
    {
        return rtrim(Uri::root(), '/') . '/' . $url;
    }

    private function actorId(): int
    {
        $user = $this->getApplication()->getIdentity();

        return $user ? (int) $user->id : 0;
    }

    private function logsCategories(): bool
    {
        return (bool) $this->params->get('categories', 1) && $this->getApplication()->isClient('administrator');
    }

    /**
     * Whether the user actions log takes entries of Kunena: com_actionlogs enabled, and Kunena one of its "Events To Log".
     */
    private function isLoggable(): bool
    {
        if ($this->loggable === null) {
            $this->loggable = ComponentHelper::isEnabled('com_actionlogs')
                && \in_array(self::EXTENSION, (array) ComponentHelper::getParams('com_actionlogs')->get('loggable_extensions', []), true);
        }

        return $this->loggable;
    }

    /**
     * Whether Kunena 8.0 writes the moderation of its frontend to this log itself (its options "Log moderation" and "Also
     * write to the User Actions Log").
     */
    private function kunenaCopies(): bool
    {
        if (!class_exists('Kunena\Forum\Libraries\Log\KunenaActionLog') || !class_exists('Kunena\Forum\Libraries\Factory\KunenaFactory')) {
            return false;
        }

        try {
            $config = KunenaFactory::getConfig();

            return (bool) ($config->logModeration ?? false) && (bool) ($config->logModerationActionlog ?? false);
        } catch (Throwable) {
            return false;
        }
    }
}
