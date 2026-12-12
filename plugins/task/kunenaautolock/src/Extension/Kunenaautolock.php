<?php

/**
 * @package     Kunena.plg_task_kunenaautolock
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Task\Kunenaautolock\Extension;

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseQuery;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

\defined('_JEXEC') or die;

/**
 * The scheduled task "Kunena - Lock old topics": locks the topics of the forum which had no new post for some months.
 *
 * The topics are those of the chosen categories (with their subcategories, none chosen: every category) whose last post
 * is older than the months of the task: published, not locked yet, not the shadow of a moved topic and, by default, not
 * sticky. The oldest are locked first, at most the limit of the task in a run; the next runs lock the rest. A topic is
 * locked by Kunena (KunenaTopic::lock()), as a moderator does it in the forum: the topic is saved and the last topic of
 * its category updated, no e-mail is sent. A dry run only counts the topics which would be locked.
 */
final class Kunenaautolock extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;
    use TaskPluginTrait;

    /** The most topics locked in one run. */
    private const MAX_LIMIT = 1000;

    private const TASKS_MAP = [
        'kunena.lockoldtopics' => [
            'langConstPrefix' => 'PLG_TASK_KUNENAAUTOLOCK_LOCK',
            'method'          => 'lockOldTopics',
            'form'            => 'lock',
        ],
    ];

    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'standardRoutineHandler',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    /**
     * Locks the old topics, or counts them in a dry run.
     *
     * @return  int  The status of the task.
     */
    private function lockOldTopics(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !class_exists(KunenaForum::class)
            || !KunenaForum::installed()
            || !KunenaForum::isCompatible('7.1')
        ) {
            $this->logTask(Text::_('PLG_TASK_KUNENAAUTOLOCK_NO_KUNENA'), 'warning');

            return Status::NO_RUN;
        }

        $params  = (object) $event->getArgument('params');
        $months  = max(1, (int) ($params->months ?? 12));
        $limit   = min(self::MAX_LIMIT, max(1, (int) ($params->limit ?? 100)));
        $dryRun  = (int) ($params->dry_run ?? 0) === 1;
        $reason  = mb_substr(trim((string) ($params->reason ?? '')), 0, 255);
        $chosen  = $params->categories ?? [];
        $sticky  = (int) ($params->skip_sticky ?? 1) === 1;
        $subcats = (int) ($params->subcategories ?? 1) === 1;

        try {
            $categories = $this->categories($chosen, $subcats);

            if ($categories === null) {
                // Every chosen category was deleted since: nothing is locked (not the whole forum).
                $this->logTask(Text::_('PLG_TASK_KUNENAAUTOLOCK_NO_CATEGORY'), 'warning');

                return Status::OK;
            }

            $before = Factory::getDate('now -' . $months . ' months')->toUnix();
            $db     = $this->getDatabase();
            $total  = (int) $db->setQuery($this->query($before, $categories, $sticky)->select('COUNT(*)'))->loadResult();

            if ($dryRun) {
                $this->logTask(Text::sprintf('PLG_TASK_KUNENAAUTOLOCK_DRY_RUN_RESULT', $total, min($total, $limit), $months));

                return Status::OK;
            }

            $ids = array_map('intval', (array) $db->setQuery(
                $this->query($before, $categories, $sticky)
                    ->select($db->quoteName('id'))
                    ->order($db->quoteName('last_post_time') . ' ASC, ' . $db->quoteName('id') . ' ASC')
                    ->setLimit($limit)
            )->loadColumn());
        } catch (Exception $e) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENAAUTOLOCK_ERROR', $e->getMessage()), 'error');

            return Status::KNOCKOUT;
        }

        $locked = 0;
        $failed = 0;

        foreach ($ids as $id) {
            try {
                $topic = KunenaTopicHelper::get($id, true);

                // The topic may have changed since the query (a reply, a moderator): check it again.
                if (
                    !$topic->exists() || $topic->locked || $topic->hold || $topic->moved_id
                    || (int) $topic->last_post_time >= $before || ($sticky && $topic->ordering)
                ) {
                    continue;
                }

                // Kunena 8.0 keeps a reason with the lock; Kunena 7.1 has none.
                if ($reason !== '' && KunenaForum::isCompatible('8.0')) {
                    $done = $topic->lock(1, $reason);
                } else {
                    $done = $topic->lock(1);
                }

                $done ? $locked++ : $failed++;
            } catch (Exception $e) {
                $failed++;
                $this->logTask(Text::sprintf('PLG_TASK_KUNENAAUTOLOCK_TOPIC_ERROR', $id, $e->getMessage()), 'warning');
            }
        }

        $this->logTask(Text::sprintf('PLG_TASK_KUNENAAUTOLOCK_RESULT', $locked, $total, $months));

        if ($failed) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENAAUTOLOCK_FAILED', $failed), 'warning');
        }

        return Status::OK;
    }

    /**
     * The topics which are locked: published, not locked, not a shadow, with the last post before the time, in the
     * categories (none: every category), not sticky if asked.
     *
     * @param   int[]  $categories  Category ids, none for every category.
     */
    private function query(int $before, array $categories, bool $skipSticky): DatabaseQuery
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->from($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('locked') . ' = 0')
            ->where($db->quoteName('hold') . ' = 0')
            ->where($db->quoteName('moved_id') . ' = 0')
            ->where($db->quoteName('last_post_time') . ' > 0')
            ->where($db->quoteName('last_post_time') . ' < :before')
            ->bind(':before', $before, ParameterType::INTEGER);

        if ($categories) {
            $query->whereIn($db->quoteName('category_id'), $categories);
        }

        if ($skipSticky) {
            $query->where($db->quoteName('ordering') . ' = 0');
        }

        return $query;
    }

    /**
     * The categories of the task: the chosen ones which exist, with their subcategories if asked. The tree is read from
     * the table, not through the access of Kunena: the task has no user, and every category is locked whoever may read it.
     *
     * @param   mixed  $chosen  The ids of the option (an array, or a list separated by commas).
     *
     * @return  int[]|null  The ids; none for every category; null when categories were chosen but none exists.
     */
    private function categories(mixed $chosen, bool $subcategories): ?array
    {
        if (\is_string($chosen)) {
            $chosen = explode(',', $chosen);
        }

        $chosen = array_values(array_unique(array_filter(array_map('intval', (array) $chosen), static fn ($id) => $id > 0)));

        if (!$chosen) {
            return [];
        }

        $db   = $this->getDatabase();
        $rows = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['id', 'parentid']))
                ->from($db->quoteName('#__kunena_categories'))
        )->loadObjectList();

        $children = [];
        $exists   = [];

        foreach ($rows as $row) {
            $children[(int) $row->parentid][] = (int) $row->id;
            $exists[(int) $row->id]           = true;
        }

        $found = [];
        $todo  = $chosen;

        while ($todo) {
            $id = array_shift($todo);

            if (isset($exists[$id]) && !isset($found[$id])) {
                $found[$id] = $id;

                if ($subcategories) {
                    $todo = array_merge($todo, $children[$id] ?? []);
                }
            }
        }

        return $found ? array_values($found) : null;
    }
}
