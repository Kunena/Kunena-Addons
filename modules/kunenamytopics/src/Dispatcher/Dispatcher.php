<?php

/**
 * @package     Kunena.mod_kunenamytopics
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaMyTopics\Site\Dispatcher;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Module\KunenaMyTopics\Site\Helper\MyTopicsHelper;

\defined('_JEXEC') or die;

/**
 * Displays the module: the checks of Kunena (installed, version, online), then the topics of the member, or for a
 * guest nothing or a hint to log in.
 */
class Dispatcher extends AbstractModuleDispatcher
{
    /** The Kunena version the module needs. */
    private const MIN_KUNENA_VERSION = '7.1';

    public function dispatch()
    {
        $this->loadLanguage();

        if (!class_exists(KunenaForum::class) || !KunenaForum::installed() || !KunenaForum::isCompatible(self::MIN_KUNENA_VERSION)) {
            echo Text::sprintf('MOD_KUNENAMYTOPICS_KUNENA_NOT_INSTALLED', self::MIN_KUNENA_VERSION);

            return;
        }

        if (!KunenaForum::enabled()) {
            echo Text::_('MOD_KUNENAMYTOPICS_KUNENA_OFFLINE');

            return;
        }

        // Kunena is loaded, so that the module also works on the pages of other components.
        $this->app->bootComponent('com_kunena');
        KunenaForum::setup();

        parent::dispatch();
    }

    protected function getLayoutData()
    {
        $data     = parent::getLayoutData();
        $settings = MyTopicsHelper::settings($data['params']);
        $me       = KunenaUserHelper::getMyself();

        $data['settings'] = $settings;
        $data['me']       = $me;
        $data['guest']    = !$me->exists() || !(int) $me->userid;

        // A guest: nothing at all (the module is not shown), or a hint to log in.
        if ($data['guest'] && $settings['guest'] === 'hide') {
            return false;
        }

        $this->app->getDocument()->getWebAssetManager()
            ->registerAndUseStyle('mod_kunenamytopics', 'modules/mod_kunenamytopics/tmpl/css/kunenamytopics.css');

        if ($data['guest']) {
            $data['loginUrl'] = self::loginUrl();
            $data['topics']   = [];

            return $data;
        }

        $data['topics']    = MyTopicsHelper::getTopics($data['params'], $me);
        $data['readState'] = MyTopicsHelper::readStateEnabled();

        return $data;
    }

    /**
     * The login page: the one of the login integration of Kunena (Community Builder...), else the one of Joomla, back to
     * this page afterwards.
     */
    public static function loginUrl(): string
    {
        $url    = html_entity_decode((string) KunenaLogin::getInstance()->getLoginURL(), ENT_COMPAT, 'UTF-8');
        $joomla = Route::_('index.php?option=com_users&view=login', false);

        if ($url !== '' && $url !== $joomla) {
            return $url;
        }

        return Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString()), false);
    }
}
