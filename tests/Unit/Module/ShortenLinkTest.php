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

use Kunena\Module\KunenaLatest\Site\ModuleKunenaLatest;
use Kunena\Module\KunenaStats\Site\ModuleKunenaStats;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * "Title length" of the modules with the latest topics and with the statistics.
 */
class ShortenLinkTest extends UnitTestCase
{
    public static function links(): array
    {
        $cases = [
            'a longer title'  => ['Hello world', 5, 'Hello...'],
            'a shorter title' => ['Hello', 6, 'Hello'],
            // It got the dots too, though nothing was left out.
            'a title of just that length' => ['Hello', 5, 'Hello'],
            // An entity is one character: it was cut in the middle ("Tom &am...").
            'an entity at the end'            => ['Tom &amp; Jerry', 5, 'Tom &amp;...'],
            'an entity counts as one'         => ['Tom &amp; Jerry', 11, 'Tom &amp; Jerry'],
            'a numeric entity'                => ['It&#039;s &#x27;it&#x27;', 4, 'It&#039;s...'],
            'an ampersand which is no entity' => ['A & B and C', 4, 'A & ...'],
            'letters of other alphabets'      => ['Привет мир', 6, 'Привет...'],
            // No length: the whole title. 0 left only the dots.
            'the length 0'    => ['Hello world', 0, 'Hello world'],
            'an empty length' => ['Hello world', '', 'Hello world'],
            'no length'       => ['Hello world', null, 'Hello world'],
        ];
        $all = [];

        foreach ($cases as $name => [$title, $length, $expected]) {
            foreach (['latest' => ModuleKunenaLatest::class, 'statistics' => ModuleKunenaStats::class] as $module => $class) {
                $all["$module: $name"] = [$class, $title, $length, $expected];
            }
        }

        return $all;
    }

    #[DataProvider('links')]
    public function testTheTitleIsCutAtTheLength(string $class, string $title, mixed $length, string $expected): void
    {
        $this->requireJoomla();

        $module = self::bare($class);
        $link   = '<a href="/forum/1-topic?a=1&amp;b=2" title="View &#039;it&#039;">%s</a>';

        $this->assertSame(\sprintf($link, $expected), $module->shortenLink(\sprintf($link, $title), $length));
    }
}
