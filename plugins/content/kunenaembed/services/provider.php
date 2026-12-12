<?php

/**
 * @package     Kunena.plg_content_kunenaembed
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Kunena\Plugin\Content\Kunenaembed\Extension\Kunenaembed;

return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(
            PluginInterface::class,
            $container->lazy(Kunenaembed::class, function (Container $container) {
                $plugin = new Kunenaembed((array) PluginHelper::getPlugin('content', 'kunenaembed'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            })
        );
    }
};
