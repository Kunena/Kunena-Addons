<?php

/**
 * @package     Kunena.mod_kunenapoll
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaPoll\Site\Dispatcher;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Module\KunenaPoll\Site\Helper\KunenapollHelper;

\defined('_JEXEC') or die;

/**
 * Displays the module: the checks of Kunena (installed, version, online), then the poll. No poll to show: nothing (the
 * module is not shown).
 */
class Dispatcher extends AbstractModuleDispatcher
{
    /** The Kunena version the module needs. */
    private const MIN_KUNENA_VERSION = '7.1';

    public function dispatch()
    {
        $this->loadLanguage();

        if (!class_exists(KunenaForum::class) || !KunenaForum::installed() || !KunenaForum::isCompatible(self::MIN_KUNENA_VERSION)) {
            echo Text::sprintf('MOD_KUNENAPOLL_KUNENA_NOT_INSTALLED', self::MIN_KUNENA_VERSION);

            return;
        }

        if (!KunenaForum::enabled()) {
            echo Text::_('MOD_KUNENAPOLL_KUNENA_OFFLINE');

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
        $me       = KunenaUserHelper::getMyself();
        $settings = KunenapollHelper::settings($data['params']);
        $topic    = KunenapollHelper::findTopic($data['params'], $me);

        if (!$topic) {
            return false;
        }

        $data['settings'] = $settings;
        $data['poll']     = KunenapollHelper::state($topic, $me, (int) $this->module->id, $settings['results_first']);

        $wa = $this->app->getDocument()->getWebAssetManager();
        $wa->registerAndUseStyle('mod_kunenapoll', 'modules/mod_kunenapoll/tmpl/css/kunenapoll.css');

        if ($data['poll']['canVote']) {
            $this->app->getDocument()->addScriptOptions('mod_kunenapoll', [
                'error' => Text::_('MOD_KUNENAPOLL_ERROR_NETWORK'),
                'wait'  => Text::_('MOD_KUNENAPOLL_SENDING'),
            ]);
            $wa->registerAndUseScript('mod_kunenapoll', 'modules/mod_kunenapoll/tmpl/js/kunenapoll.js', [], ['defer' => true]);
        }

        return $data;
    }
}
