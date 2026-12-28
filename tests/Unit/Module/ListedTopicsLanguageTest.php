<?php

/**
 * Kunena Add-ons
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Addons\Tests\Unit\Module;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Mysqli\MysqliQuery;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Module\KunenaHotTopics\Site\Helper\HotTopicsHelper;
use Kunena\Module\KunenaPoll\Site\Helper\KunenapollHelper;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;
use ReflectionProperty;

/**
 * On a site with several languages the hot topics and the newest poll are of the language of the page, or of all languages, as the
 * topics of the lists of the forum. In a process of its own: the forum asks only once whether the site has several languages.
 */
class ListedTopicsLanguageTest extends UnitTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith([HotTopicsHelper::class, 'countReplies', [[2], 1, 5]])]
    #[TestWith([HotTopicsHelper::class, 'countViews', [[2], 1, 5]])]
    #[TestWith([KunenapollHelper::class, 'openPollTopicIds', [[2], 5]])]
    public function testOnlyTheTopicsOfTheLanguageOfThePage(string $class, string $method, array $arguments): void
    {
        $this->requireJoomla();

        $queries = [];
        $driver  = $this->createStub(DatabaseDriver::class);
        $driver->method('quoteName')->willReturnCallback(static fn ($name, $as = null) => $name . ($as ? ' AS ' . $as : ''));
        $driver->method('quote')->willReturnCallback(static fn ($text) => "'" . $text . "'");
        $driver->method('getDateFormat')->willReturn('Y-m-d H:i:s');
        $driver->method('createQuery')->willReturnCallback(static fn () => new MysqliQuery($driver));
        $driver->method('setQuery')->willReturnCallback(static function ($query) use (&$queries, $driver) {
            $queries[] = $query;

            return $driver;
        });
        $driver->method('getTableColumns')->willReturn(['userid' => 'int']);
        $driver->method('loadAssocList')->willReturn([]);
        $driver->method('loadColumn')->willReturn([]);

        $container = new Container();
        $container->share('DatabaseDriver', static fn () => $driver);
        $container->share(DatabaseInterface::class, static fn () => $driver);
        Factory::$container = $container;
        Factory::$database  = $driver;

        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('nl-NL');
        $site = $this->createStub(CMSApplication::class);
        $site->method('isClient')->willReturnCallback(static fn (string $client): bool => $client === 'site');
        $site->method('getLanguage')->willReturn($language);
        $site->method('getDispatcher')->willReturn(new Dispatcher());
        Factory::$application   = $site;
        Factory::$language      = $language;
        Multilanguage::$enabled = true;

        // A guest: he ignores nobody.
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => ['enableIgnore' => 1]]));
        (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, []);
        class_exists(KunenaUserHelper::class);
        $queries = [];
        (new ReflectionProperty(KunenaUserHelper::class, '_me'))->setValue(null, self::bare(KunenaUser::class, ['userid' => 0]));

        (new ReflectionMethod($class, $method))->invoke(null, ...$arguments);

        $this->assertCount(1, $queries);
        $this->assertMatchesRegularExpression('/t\.language IN \((:\w+),(:\w+)\)/', (string) $queries[0]);
        preg_match('/t\.language IN \((:\w+),(:\w+)\)/', (string) $queries[0], $names);
        $values = array_map(static fn (string $name): string => (string) $queries[0]->getBounded($name)->value, \array_slice($names, 1));
        $this->assertSame(['*', 'nl-NL'], $values);
    }
}
