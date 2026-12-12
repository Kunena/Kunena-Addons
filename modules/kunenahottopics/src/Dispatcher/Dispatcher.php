<?php

/**
 * @package     Kunena.mod_kunenahottopics
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaHotTopics\Site\Dispatcher;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Module\KunenaHotTopics\Site\Helper\HotTopicsHelper;

\defined('_JEXEC') or die;

/**
 * Displays the module: the checks of Kunena (installed, version, online), then the hot topics.
 */
class Dispatcher extends AbstractModuleDispatcher
{
    /** The Kunena version the module needs. */
    private const MIN_KUNENA_VERSION = '7.1';

    public function dispatch()
    {
        $this->loadLanguage();

        if (!class_exists(KunenaForum::class) || !KunenaForum::installed() || !KunenaForum::isCompatible(self::MIN_KUNENA_VERSION)) {
            echo Text::sprintf('MOD_KUNENAHOTTOPICS_KUNENA_NOT_INSTALLED', self::MIN_KUNENA_VERSION);

            return;
        }

        if (!KunenaForum::enabled()) {
            echo Text::_('MOD_KUNENAHOTTOPICS_KUNENA_OFFLINE');

            return;
        }

        // Kunena is loaded, so that the module also works on the pages of other components.
        $this->app->bootComponent('com_kunena');
        KunenaForum::setup();

        parent::dispatch();
    }

    protected function getLayoutData()
    {
        $data = parent::getLayoutData();

        $data['settings'] = HotTopicsHelper::settings($data['params']);
        $data['topics']   = HotTopicsHelper::getTopics($data['params']);

        $this->app->getDocument()->getWebAssetManager()
            ->registerAndUseStyle('mod_kunenahottopics', 'modules/mod_kunenahottopics/tmpl/css/kunenahottopics.css');

        return $data;
    }
}
