<?php

/**
 * @package     Kunena.plg_actionlog_kunena
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\Database\DatabaseInterface;

/**
 * Adds Kunena to the extensions of the User Actions Log of Joomla (the choices of its option "Events To Log"), which Kunena
 * 8.0 does itself and Kunena 7.1 does not. The row stays when the plugin is removed while Kunena 8.0 is installed: it is
 * Kunena's own then.
 */
class PlgActionlogKunenaInstallerScript extends InstallerScript
{
    protected $extension = 'plg_actionlog_kunena';

    protected $minimumPhp = '8.1';

    protected $minimumJoomla = '5.0';

    public function postflight($type, $parent): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__action_logs_extensions'))
                ->where($db->quoteName('extension') . ' = ' . $db->quote('com_kunena'));

            if ((int) $db->setQuery($query)->loadResult() === 0) {
                $query = $db->createQuery()
                    ->insert($db->quoteName('#__action_logs_extensions'))
                    ->columns($db->quoteName('extension'))
                    ->values($db->quote('com_kunena'));
                $db->setQuery($query)->execute();
            }
        } catch (Throwable) {
            // The plugin works without the row: Kunena is then missing from the choices of "Events To Log" only.
        }

        return true;
    }

    /**
     * On uninstall: the row goes when Kunena does not keep it itself (Kunena 7.1, or no Kunena at all).
     *
     * @param   InstallerAdapter  $parent  The adapter.
     *
     * @return  boolean
     */
    public function uninstall($parent): bool
    {
        if (is_file(JPATH_LIBRARIES . '/kunena/src/Log/KunenaActionLog.php')) {
            return true;
        }

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->delete($db->quoteName('#__action_logs_extensions'))
                ->where($db->quoteName('extension') . ' = ' . $db->quote('com_kunena'));
            $db->setQuery($query)->execute();
        } catch (Throwable) {
        }

        return true;
    }
}
