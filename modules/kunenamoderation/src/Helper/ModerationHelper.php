<?php

/**
 * @package     Kunena.mod_kunenamoderation
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaModeration\Administrator\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageFinder;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;

\defined('_JEXEC') or die;

/**
 * What waits for the moderators of the forum: the posts waiting for approval, the reported posts (the reports of the
 * plugin Kunena - Reports of Kunena 8.0, #__kunena_reports) and the recent bans. Each part only with what the user may
 * moderate: the posts of the categories where they may approve (topic.post.approve), the bans for the global
 * moderators and the administrators.
 */
final class ModerationHelper
{
    /** The most items of each list. */
    public const MAX_COUNT = 20;

    /**
     * The settings of the module, within their bounds.
     *
     * @return  array{count: int, ban_days: int, pending: bool, reports: bool, bans: bool}
     */
    public static function settings(Registry $params): array
    {
        return [
            'count'    => max(1, min(self::MAX_COUNT, (int) $params->get('count', 5))),
            'ban_days' => max(1, min(365, (int) $params->get('ban_days', 7))),
            'pending'  => (bool) $params->get('show_pending', 1),
            'reports'  => (bool) $params->get('show_reports', 1),
            'bans'     => (bool) $params->get('show_bans', 1),
        ];
    }

    /**
     * The ids of the categories where the user may approve the posts (KunenaAccess: topic.post.approve).
     *
     * @return  int[]
     */
    public static function moderatedCategories(): array
    {
        return array_map('intval', array_keys(KunenaCategoryHelper::getCategories(false, false, 'topic.post.approve')));
    }

    /**
     * Whether the user moderates the forum: an administrator or a moderator of Kunena, globally or in a category.
     */
    public static function isModerator(KunenaUser $user, array $categories): bool
    {
        return $user->exists() && (int) $user->userid > 0 && ($user->isAdmin() || $user->isModerator() || $categories);
    }

    /**
     * The posts waiting for approval in categories, the newest first (not the scheduled replies of Kunena 8.0, which
     * wait for their time).
     *
     * @return  array{count: int, items: KunenaMessage[]}
     */
    public static function pending(array $categories, int $limit): array
    {
        if (!$categories) {
            return ['count' => 0, 'items' => []];
        }

        $finder = new KunenaMessageFinder();
        $finder->filterByCategories($categories)->filterByHold([1]);

        if (method_exists($finder, 'filterNotScheduled')) {
            $finder->filterNotScheduled();
        }

        $count = $finder->count();

        if (!$count) {
            return ['count' => 0, 'items' => []];
        }

        $items = $finder->order('time', -1)->start(0)->limit($limit)->find('none');

        return ['count' => $count, 'items' => array_values($items)];
    }

    /**
     * Whether the forum keeps the reports of the posts (#__kunena_reports, the plugin Kunena - Reports of Kunena 8.0).
     */
    public static function reportsKept(): bool
    {
        $db     = Factory::getContainer()->get(DatabaseInterface::class);
        $tables = $db->getTableList();

        return \in_array($db->replacePrefix('#__kunena_reports'), $tables, true);
    }

    /**
     * The reported posts which wait: the post is still there (published or held for review) in a category which the user
     * moderates, and the topic of the report is open (a moderator who handled it locks or deletes it). The newest first.
     *
     * @return  array{count: int, items: array<int, array{message: KunenaMessage, reports: int, time: int, topic: int}>}
     */
    public static function reports(array $categories, int $limit): array
    {
        if (!$categories || !self::reportsKept()) {
            return ['count' => 0, 'items' => []];
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->from($db->quoteName('#__kunena_reports', 'r'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('r.message_id'))
            ->innerJoin($db->quoteName('#__kunena_topics', 'rt') . ' ON ' . $db->quoteName('rt.id') . ' = ' . $db->quoteName('r.topic_id'))
            ->whereIn($db->quoteName('m.catid'), $categories)
            ->whereIn($db->quoteName('m.hold'), [0, 1])
            ->where($db->quoteName('rt.hold') . ' = 0')
            ->where($db->quoteName('rt.locked') . ' = 0');

        $count = (int) $db->setQuery((clone $query)->select('COUNT(*)'))->loadResult();

        if (!$count) {
            return ['count' => 0, 'items' => []];
        }

        $query->select($db->quoteName(['r.message_id', 'r.topic_id', 'r.reports', 'r.created_time']))
            ->order($db->quoteName('r.created_time') . ' DESC')
            ->setLimit($limit);

        $rows     = $db->setQuery($query)->loadObjectList();
        $messages = KunenaMessageHelper::getMessages(array_map(static fn ($row) => (int) $row->message_id, $rows), 'none');
        $items    = [];

        foreach ($rows as $row) {
            if (isset($messages[(int) $row->message_id])) {
                $items[] = [
                    'message' => $messages[(int) $row->message_id],
                    'reports' => (int) $row->reports,
                    'time'    => (int) $row->created_time,
                    'topic'   => (int) $row->topic_id,
                ];
            }
        }

        return ['count' => $count, 'items' => $items];
    }

    /**
     * The bans of the last days, the newest first.
     *
     * @param   int       $days   The period.
     * @param   int       $limit  The most bans.
     * @param   int|null  $now    The time (tests), else now.
     *
     * @return  array{count: int, items: KunenaBan[]}
     */
    public static function bans(int $days, int $limit, ?int $now = null): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $since = Factory::getDate(($now ?? time()) - $days * 86400)->toSql();
        $query = $db->createQuery()
            ->from($db->quoteName('#__kunena_users_banned'))
            ->where($db->quoteName('created_time') . ' >= :since')
            ->bind(':since', $since);

        $count = (int) $db->setQuery((clone $query)->select('COUNT(*)'))->loadResult();

        if (!$count) {
            return ['count' => 0, 'items' => []];
        }

        $query->select($db->quoteName('id'))
            ->order([$db->quoteName('created_time') . ' DESC', $db->quoteName('id') . ' DESC'])
            ->setLimit($limit);

        $items = [];

        foreach ($db->setQuery($query)->loadColumn() as $id) {
            $ban = KunenaBan::getInstance((int) $id);

            if ($ban && $ban->exists()) {
                $items[] = $ban;
            }
        }

        return ['count' => $count, 'items' => $items];
    }

    /**
     * A page of the forum on the site (from the administrator).
     */
    public static function siteUrl(string $url, string $fragment = ''): string
    {
        return Route::link('site', $url, false) . ($fragment !== '' ? '#' . $fragment : '');
    }

    /**
     * The address of a post on the site.
     */
    public static function messageUrl(KunenaMessage $message): string
    {
        return self::siteUrl(
            'index.php?option=com_kunena&view=topic&catid=' . (int) $message->catid . '&id=' . (int) $message->thread . '&mesid=' . (int) $message->id,
            (string) (int) $message->id
        );
    }

    /**
     * The address of the topic of a report on the site.
     */
    public static function topicUrl(int $topicId): string
    {
        $topic = KunenaTopicHelper::get($topicId);

        return self::siteUrl('index.php?option=com_kunena&view=topic&catid=' . (int) $topic->category_id . '&id=' . $topicId);
    }
}
