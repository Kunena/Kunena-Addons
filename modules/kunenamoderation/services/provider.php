<?php

/**
 * @package     Kunena.mod_kunenamoderation
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\Service\Provider\Module;
use Joomla\CMS\Extension\Service\Provider\ModuleDispatcherFactory;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * The service provider of the module: Joomla runs its dispatcher (src/Dispatcher/Dispatcher.php).
 */
return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new ModuleDispatcherFactory('\\Kunena\\Module\\KunenaModeration'));
        $container->registerServiceProvider(new Module());
    }
};
