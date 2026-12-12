<?php

/**
 * @package     Kunena.mod_kunenaantispam
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaAntispam\Administrator\Dispatcher;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

\defined('_JEXEC') or die;

/**
 * The latest posts which the plugin Kunena - Anti-Spam held or refused, from its table #__kunena_antispam_log. Shown only to
 * the users who may manage Kunena.
 */
class Dispatcher extends AbstractModuleDispatcher
{
    /**
     * The data of the layout: the rows (null when the table of the plugin is missing).
     *
     * @return  array
     */
    protected function getLayoutData(): array
    {
        $data         = parent::getLayoutData();
        $data['rows'] = null;

        if (!$this->app->getIdentity() || !$this->app->getIdentity()->authorise('core.manage', 'com_kunena')) {
            $data['denied'] = true;

            return $data;
        }

        $data['denied'] = false;
        $db             = Factory::getContainer()->get(DatabaseInterface::class);
        $count          = min(100, max(1, (int) $data['params']->get('count', 10)));

        if (!\in_array($db->replacePrefix('#__kunena_antispam_log'), $db->getTableList(), true)) {
            return $data;
        }

        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'created', 'user_id', 'username', 'ip', 'category_id', 'topic_id', 'subject', 'action', 'reasons', 'flagged']))
            ->from($db->quoteName('#__kunena_antispam_log'))
            ->order($db->quoteName('id') . ' DESC')
            ->setLimit($count);

        if ((int) $data['params']->get('flagged_only', 0)) {
            $flagged = 1;
            $query->where($db->quoteName('flagged') . ' = :flagged')->bind(':flagged', $flagged, ParameterType::INTEGER);
        }

        $data['rows'] = $db->setQuery($query)->loadObjectList();

        return $data;
    }
}
