<?php

/**
 * @package     Kunena.plg_system_kunenadocs
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Kunena\Plugin\System\Kunenadocs\Extension\Kunenadocs;

return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(
            PluginInterface::class,
            $container->lazy(Kunenadocs::class, function (Container $container) {
                $plugin = new Kunenadocs((array) PluginHelper::getPlugin('system', 'kunenadocs'));
                $plugin->setApplication(Factory::getApplication());
                $plugin->setDatabase($container->get(DatabaseInterface::class));

                return $plugin;
            })
        );
    }
};
