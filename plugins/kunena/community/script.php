<?php

/**
 * Kunena JomSocial
 *
 * @package        Kunena.plg_kunena_community
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

\defined('_JEXEC') or die();

use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\Filesystem\File;

/**
 * The installer script of the plugin.
 *
 * @since Kunena 6.0
 */
class plgKunenaCommunityInstallerScript extends InstallerScript // phpcs:ignore PSR1.Classes.ClassDeclaration.MissingNamespace, Squiz.Classes.ValidClassName.NotPascalCase
{
    /**
     * Where JomSocial finds the rules of its points for the forum.
     *
     * @since  8.0.0
     */
    private const string RULES = JPATH_SITE . '/components/com_kunena/jomsocial_rule.xml';

    /**
     * The extension name. This should be set in the installer script.
     *
     * @var    string
     * @since  5.4.0
     */
    protected $extension = 'plg_kunena_community';

    /**
     * The minimum version of PHP, the one of Kunena 8.0.
     *
     * @var    string
     * @since  8.0.0
     */
    protected $minimumPhp = '8.4.1';

    /**
     * The minimum version of Joomla, the one of Kunena 8.0: Kunena 7.1 has this plugin in its own package.
     *
     * @var    string
     * @since  8.0.0
     */
    protected $minimumJoomla = '6.2.2';

    /**
     * Function called before extension installation/update/removal procedure commences
     *
     * @param   string            $type    The type of change (install, update or discover_install, not uninstall)
     * @param   InstallerAdapter  $parent  The class calling this method
     *
     * @return  boolean  True on success
     * @since   Kunena 7.0.0
     */
    public function preflight($type, $parent): bool
    {
        if (!parent::preflight($type, $parent)) {
            return false;
        }

        // Delete kunena.php
        $this->deleteFiles[] = '/plugins/kunena/community/community.php';
        $this->deleteFiles[] = '/plugins/kunena/community/KunenaAccessCommunity.php';
        $this->deleteFiles[] = '/plugins/kunena/community/KunenaActivityCommunity.php';
        $this->deleteFiles[] = '/plugins/kunena/community/KunenaAvatarCommunity.php';
        $this->deleteFiles[] = '/plugins/kunena/community/KunenaLoginCommunity.php';
        $this->deleteFiles[] = '/plugins/kunena/community/KunenaPrivateCommunity.php';
        $this->deleteFiles[] = '/plugins/kunena/community/KunenaProfileCommunity.php';
        $this->removeFiles();

        return true;
    }

    /**
     * JomSocial looks for the rules of its points in the folders of the components: the file of the plugin is copied to the one of
     * Kunena, which had it up to 7.1.
     *
     * @param   string            $type    The type of change (install, update or discover_install)
     * @param   InstallerAdapter  $parent  The class calling this method
     *
     * @return  boolean  True on success
     * @since   8.0.0
     */
    public function postflight($type, $parent): bool
    {
        $source = JPATH_PLUGINS . '/kunena/community/jomsocial_rule.xml';

        if ($type !== 'uninstall' && is_file($source) && is_dir(\dirname(self::RULES))) {
            File::copy($source, self::RULES);
        }

        return true;
    }

    /**
     * Removes the copy of the rules of the points.
     *
     * @param   InstallerAdapter  $parent  The class calling this method
     *
     * @return  boolean  True on success
     * @since   8.0.0
     */
    public function uninstall($parent): bool
    {
        if (is_file(self::RULES)) {
            File::delete(self::RULES);
        }

        return true;
    }
}
