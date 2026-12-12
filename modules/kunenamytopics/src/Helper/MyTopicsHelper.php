<?php

/**
 * @package     Kunena.mod_kunenamytopics
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaMyTopics\Site\Helper;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\User\KunenaUser;

\defined('_JEXEC') or die;

/**
 * The topics of a member: the ones they subscribed to, the ones they posted in, or both, the newest activity first,
 * with the number of the replies they have not read (the read state of Kunena: KunenaTopicHelper::fetchNewStatus()).
 */
final class MyTopicsHelper
{
    /** The most topics which are shown. */
    public const MAX_COUNT = 50;

    /** The most topics which are looked through for the unread ones (option "Only unread"). */
    private const UNREAD_SCAN = 200;

    /**
     * The settings of the module, within their bounds.
     *
     * @return  array{source: string, count: int, unread_only: bool, guest: string}
     */
    public static function settings(Registry $params): array
    {
        $source = (string) $params->get('source', 'both');

        return [
            'source'      => \in_array($source, ['subscribed', 'posted'], true) ? $source : 'both',
            'count'       => max(1, min(self::MAX_COUNT, (int) $params->get('count', 5))),
            'unread_only' => (bool) $params->get('unread_only', 0),
            'guest'       => $params->get('guest', 'login') === 'hide' ? 'hide' : 'login',
        ];
    }

    /**
     * Whether the forum keeps the read state (the "new" indicator of the configuration of Kunena).
     */
    public static function readStateEnabled(): bool
    {
        return (bool) KunenaFactory::getConfig()->showNew;
    }

    /**
     * The topics of the member, the newest activity first. Each topic has the property unread (the number of replies the
     * member has not read) and lastread (the first of them) when the forum keeps the read state.
     *
     * @param   Registry    $params  The settings of the module.
     * @param   KunenaUser  $user    The member (the user of the page).
     *
     * @return  KunenaTopic[]
     */
    public static function getTopics(Registry $params, KunenaUser $user): array
    {
        if (!$user->exists() || !(int) $user->userid) {
            return [];
        }

        $settings = self::settings($params);
        $unread   = $settings['unread_only'] && self::readStateEnabled();

        // KunenaAccess: the categories which the member may read.
        $categories = array_map('intval', array_keys(KunenaCategoryHelper::getCategories(false, false, 'read')));

        if (!$categories) {
            return [];
        }

        $ids = self::topicIds((int) $user->userid, $settings['source'], $categories, $unread ? self::UNREAD_SCAN : $settings['count'] * 3);

        if (!$ids) {
            return [];
        }

        // The topics which the member may read (KunenaTopic::isAuthorised('read'): the categories where the users only see
        // their own topics, the topics on hold).
        $topics = KunenaTopicHelper::getTopics($ids, 'read');
        $list   = [];

        foreach ($ids as $id) {
            if (isset($topics[$id])) {
                $list[$id] = $topics[$id];
            }
        }

        if (!$unread) {
            $list = \array_slice($list, 0, $settings['count'], true);
        }

        KunenaTopicHelper::fetchNewStatus($list, $user);

        if ($unread) {
            $list = array_filter($list, static fn ($topic) => (int) ($topic->unread ?? 0) > 0);
            $list = \array_slice($list, 0, $settings['count'], true);
        }

        return array_values($list);
    }

    /**
     * The ids of the topics of the member, the newest activity first.
     *
     * @param   int     $userid      The member.
     * @param   string  $source      subscribed, posted or both.
     * @param   int[]   $categories  The categories which the member may read.
     * @param   int     $limit       The most ids.
     *
     * @return  int[]
     */
    public static function topicIds(int $userid, string $source, array $categories, int $limit): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        // A subscription is subscribed > 0 (Kunena 8.0 sets 2 for "first new post only" until the topic is read).
        $subscribed = $db->quoteName('ut.subscribed') . ' > 0';
        $posted     = $db->quoteName('ut.posts') . ' > 0';
        $condition  = match ($source) {
            'subscribed' => $subscribed,
            'posted'     => $posted,
            default      => '(' . $subscribed . ' OR ' . $posted . ')',
        };

        $query = $db->createQuery()
            ->select($db->quoteName('t.id'))
            ->from($db->quoteName('#__kunena_user_topics', 'ut'))
            ->innerJoin($db->quoteName('#__kunena_topics', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('ut.topic_id'))
            ->where($db->quoteName('ut.user_id') . ' = :userid')
            ->where($condition)
            ->where($db->quoteName('t.hold') . ' = 0')
            ->where($db->quoteName('t.moved_id') . ' = 0')
            ->whereIn($db->quoteName('t.category_id'), $categories)
            ->order([$db->quoteName('t.last_post_time') . ' DESC', $db->quoteName('t.id') . ' DESC'])
            ->bind(':userid', $userid, ParameterType::INTEGER)
            ->setLimit($limit);

        return array_map('intval', $db->setQuery($query)->loadColumn());
    }

    /**
     * The page of the forum with all the topics of the member (the list of Kunena for the same choice).
     */
    public static function moreUri(string $source): string
    {
        $mode = match ($source) {
            'subscribed' => 'subscriptions',
            'posted'     => 'posted',
            default      => 'default',
        };

        return 'index.php?option=com_kunena&view=topics&layout=user&mode=' . $mode;
    }
}
