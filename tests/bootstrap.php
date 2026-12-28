<?php

/**
 * The tests of the add-ons use the library and the base classes of the tests of Kunena: a checkout of Kunena 8.0 with its vendor
 * folder, next to this one (../kunena) or in the environment variable KUNENA_CHECKOUT. Its bootstrap loads the framework of Joomla
 * from KUNENA_TEST_JOOMLA.
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

// phpcs:disable PSR1.Files.SideEffects

$kunena = rtrim((string) getenv('KUNENA_CHECKOUT'), '/\\') ?: \dirname(__DIR__, 2) . '/kunena';

if (!is_file($kunena . '/tests/Unit/bootstrap.php') || !is_file($kunena . '/vendor/autoload.php')) {
    fwrite(STDERR, "No checkout of Kunena in $kunena: set KUNENA_CHECKOUT to one, and run composer install there.\n");
    exit(1);
}

require $kunena . '/tests/Unit/bootstrap.php';

$loader = require $kunena . '/vendor/autoload.php';
$loader->addPsr4('Kunena\\Addons\\Tests\\', __DIR__ . '/');

// The classes of the integrations are those of this checkout, also when the Joomla has its own copy of the plugin, or none.
foreach (['Community', 'Comprofiler', 'Easyblog', 'Easysocial'] as $plugin) {
    $loader->addPsr4('Kunena\\Forum\\Plugin\\Kunena\\' . $plugin . '\\', \dirname(__DIR__) . '/plugins/kunena/' . strtolower($plugin) . '/src/');
}

// The modules.
foreach (['KunenaHotTopics', 'KunenaLatest', 'KunenaPoll', 'KunenaStats'] as $module) {
    $loader->addPsr4('Kunena\\Module\\' . $module . '\\Site\\', \dirname(__DIR__) . '/modules/' . strtolower($module) . '/src/');
}
