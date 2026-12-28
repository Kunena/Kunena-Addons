<?php

/**
 * @package     Kunena.mod_kunenahottopics
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaHotTopics\Site\Helper;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;

\defined('_JEXEC') or die;

/**
 * The hot topics of the forum: the topics with the most replies in the last days, or the most viewed topics which had
 * a post in the last days (Kunena keeps the views of a topic as one number, not by day), in the categories which the
 * visitor may read.
 */
final class HotTopicsHelper
{
    /** The most topics which are shown. */
    public const MAX_COUNT = 50;

    /** The longest period, in days. */
    public const MAX_DAYS = 365;

    /**
     * The settings of the module, within their bounds.
     *
     * @return  array{ordering: string, days: int, count: int, categories: int[], subcategories: bool}
     */
    public static function settings(Registry $params): array
    {
        $categories = array_values(array_filter(array_map('intval', (array) $params->get('categories', []))));

        return [
            'ordering'      => $params->get('ordering', 'replies') === 'views' ? 'views' : 'replies',
            'days'          => max(1, min(self::MAX_DAYS, (int) $params->get('days', 7))),
            'count'         => max(1, min(self::MAX_COUNT, (int) $params->get('count', 5))),
            'categories'    => $categories,
            'subcategories' => (bool) $params->get('subcategories', 1),
        ];
    }

    /**
     * The ids of the categories which the visitor may read, among the chosen ones (none chosen: all of them).
     *
     * @param   int[]  $chosen         The chosen categories.
     * @param   bool   $subcategories  With the subcategories of the chosen ones.
     *
     * @return  int[]
     */
    public static function readableCategories(array $chosen, bool $subcategories): array
    {
        // KunenaAccess: the categories which the user of the page may read.
        $readable = KunenaCategoryHelper::getCategories(false, false, 'read');
        $ids      = [];

        foreach ($readable as $category) {
            if (!$category instanceof KunenaCategory) {
                continue;
            }

            if ($chosen && !self::inChosen($category, $chosen, $subcategories)) {
                continue;
            }

            $ids[] = (int) $category->id;
        }

        return $ids;
    }

    /**
     * Whether a category is one of the chosen ones, or below one of them.
     */
    private static function inChosen(KunenaCategory $category, array $chosen, bool $subcategories): bool
    {
        if (\in_array((int) $category->id, $chosen, true)) {
            return true;
        }

        if (!$subcategories) {
            return false;
        }

        // Up the tree (a few levels at most; the limit guards against a loop in broken data).
        $parent = (int) $category->parentid;

        for ($level = 0; $parent > 0 && $level < 20; $level++) {
            if (\in_array($parent, $chosen, true)) {
                return true;
            }

            $parent = (int) KunenaCategoryHelper::get($parent)->parentid;
        }

        return false;
    }

    /**
     * The hot topics, the hottest first.
     *
     * @param   Registry  $params  The settings of the module.
     * @param   int|null  $now     The time of the count (tests), else now.
     *
     * @return  array<int, array{topic: KunenaTopic, count: int}>
     */
    public static function getTopics(Registry $params, ?int $now = null): array
    {
        $settings   = self::settings($params);
        $categories = self::readableCategories($settings['categories'], $settings['subcategories']);

        if (!$categories) {
            return [];
        }

        $since = ($now ?? time()) - $settings['days'] * 86400;

        // More rows than shown: the topics which the visitor may not read (the categories where the users only see their
        // own topics) are left out below.
        $rows = $settings['ordering'] === 'views'
            ? self::countViews($categories, $since, $settings['count'] * 3)
            : self::countReplies($categories, $since, $settings['count'] * 3);

        if (!$rows) {
            return [];
        }

        // The topics which the visitor may read (KunenaTopic::isAuthorised('read')).
        $topics = KunenaTopicHelper::getTopics(array_keys($rows), 'read');
        $list   = [];

        foreach ($rows as $id => $count) {
            if (!isset($topics[$id]) || (int) $topics[$id]->hold !== 0 || $topics[$id]->moved_id) {
                continue;
            }

            $list[] = ['topic' => $topics[$id], 'count' => (int) $count];

            if (\count($list) >= $settings['count']) {
                break;
            }
        }

        return $list;
    }

    /**
     * The topics with the most published replies since a time.
     *
     * @return  array<int, int>  topic id => replies
     */
    private static function countReplies(array $categories, int $since, int $limit): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select([$db->quoteName('m.thread', 'id'), 'COUNT(*) AS ' . $db->quoteName('hits')])
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_topics', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('m.thread'))
            ->whereIn($db->quoteName('m.catid'), $categories)
            ->where($db->quoteName('m.hold') . ' = 0')
            ->where($db->quoteName('m.moved') . ' = 0')
            ->where($db->quoteName('m.time') . ' >= :since')
            // A reply: not the first post of the topic.
            ->where($db->quoteName('m.id') . ' <> ' . $db->quoteName('t.first_post_id'))
            ->where($db->quoteName('t.hold') . ' = 0')
            ->where($db->quoteName('t.moved_id') . ' = 0')
            ->group($db->quoteName('m.thread'))
            ->order([$db->quoteName('hits') . ' DESC', 'MAX(' . $db->quoteName('m.time') . ') DESC'])
            ->bind(':since', $since, ParameterType::INTEGER)
            ->setLimit($limit);
        self::onlyListed($query);

        return array_map('intval', $db->setQuery($query)->loadAssocList('id', 'hits'));
    }

    /**
     * The most viewed topics which had a post since a time.
     *
     * @return  array<int, int>  topic id => views
     */
    private static function countViews(array $categories, int $since, int $limit): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select([$db->quoteName('t.id'), $db->quoteName('t.hits')])
            ->from($db->quoteName('#__kunena_topics', 't'))
            ->whereIn($db->quoteName('t.category_id'), $categories)
            ->where($db->quoteName('t.hold') . ' = 0')
            ->where($db->quoteName('t.moved_id') . ' = 0')
            ->where($db->quoteName('t.last_post_time') . ' >= :since')
            ->where($db->quoteName('t.hits') . ' > 0')
            ->order([$db->quoteName('t.hits') . ' DESC', $db->quoteName('t.last_post_time') . ' DESC'])
            ->bind(':since', $since, ParameterType::INTEGER)
            ->setLimit($limit);
        self::onlyListed($query);

        return array_map('intval', $db->setQuery($query)->loadAssocList('id', 'hits'));
    }

    /**
     * Leaves out the topics which the lists of the forum leave out too: those of another language on a site with several ones, and
     * those of the users whom the visitor ignores.
     *
     * @param   QueryInterface  $query  A query with the topics as "t".
     */
    private static function onlyListed(QueryInterface $query): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        // Kunena 7.1 has neither of them.
        if (class_exists(KunenaUserIgnore::class)) {
            $ignored = KunenaUserIgnore::getIgnored((int) KunenaUserHelper::getMyself()->userid);

            if ($ignored) {
                $query->whereNotIn($db->quoteName('t.first_post_userid'), $ignored);
            }
        }

        if (class_exists(KunenaMultilanguage::class) && KunenaMultilanguage::isEnabled()) {
            $query->whereIn($db->quoteName('t.language'), [KunenaMultilanguage::ALL, KunenaMultilanguage::getCurrent()], ParameterType::STRING);
        }
    }
}
