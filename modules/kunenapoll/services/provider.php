<?php

/**
 * @package     Kunena.mod_kunenapoll
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\Service\Provider\HelperFactory;
use Joomla\CMS\Extension\Service\Provider\Module;
use Joomla\CMS\Extension\Service\Provider\ModuleDispatcherFactory;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * The service provider of the module: Joomla runs its dispatcher (src/Dispatcher/Dispatcher.php), and com_ajax finds
 * the vote of the module in its helper (src/Helper/KunenapollHelper.php, method voteAjax).
 */
return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new ModuleDispatcherFactory('\\Kunena\\Module\\KunenaPoll'));
        $container->registerServiceProvider(new HelperFactory('\\Kunena\\Module\\KunenaPoll\\Site\\Helper'));
        $container->registerServiceProvider(new Module());
    }
};
