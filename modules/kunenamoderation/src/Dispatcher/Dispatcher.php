<?php

/**
 * @package     Kunena.mod_kunenamoderation
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaModeration\Administrator\Dispatcher;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Module\KunenaModeration\Administrator\Helper\ModerationHelper;

\defined('_JEXEC') or die;

/**
 * Displays the module in the administrator: only to the administrators and the moderators of Kunena. Without Kunena
 * (or an older version) the module shows nothing.
 */
class Dispatcher extends AbstractModuleDispatcher
{
    /** The Kunena version the module needs. */
    private const MIN_KUNENA_VERSION = '7.1';

    public function dispatch()
    {
        if (!class_exists(KunenaForum::class) || !KunenaForum::installed() || !KunenaForum::isCompatible(self::MIN_KUNENA_VERSION)) {
            return;
        }

        $this->app->bootComponent('com_kunena');
        KunenaForum::setup();

        parent::dispatch();
    }

    protected function getLayoutData()
    {
        $me         = KunenaUserHelper::getMyself();
        $categories = ModerationHelper::moderatedCategories();

        // Only the moderators: for anyone else the module is not shown.
        if (!$me || !ModerationHelper::isModerator($me, $categories)) {
            return false;
        }

        $data     = parent::getLayoutData();
        $settings = ModerationHelper::settings($data['params']);
        $empty    = ['count' => 0, 'items' => []];

        // The bans: for the global moderators and the administrators (the ones who may ban, KunenaBan::canBan()).
        $mayBan  = $me->isAdmin() || $me->isModerator();
        $reports = $settings['reports'] && ModerationHelper::reportsKept();

        $data['settings']    = $settings;
        $data['me']          = $me;
        $data['pending']     = $settings['pending'] ? ModerationHelper::pending($categories, $settings['count']) : $empty;
        $data['showReports'] = $reports;
        $data['reports']     = $reports ? ModerationHelper::reports($categories, $settings['count']) : $empty;
        $data['showBans']    = $settings['bans'] && $mayBan;
        $data['bans']        = $data['showBans'] ? ModerationHelper::bans($settings['ban_days'], $settings['count']) : $empty;

        // The lists of Kunena: the posts waiting for approval on the site; the banned users in the administrator of Kunena
        // when the user may manage it, else the ban manager of the site.
        $data['pendingUrl']  = ModerationHelper::siteUrl('index.php?option=com_kunena&view=topics&layout=posts&mode=unapproved&userid=0&sel=-1');
        $data['adminKunena'] = (bool) $this->app->getIdentity()?->authorise('core.manage', 'com_kunena');
        $data['bansUrl']     = $data['adminKunena']
            ? Route::_('index.php?option=com_kunena&view=users&filter_banned=1', false)
            : ModerationHelper::siteUrl('index.php?option=com_kunena&view=user&layout=banmanager');

        return $data;
    }
}
