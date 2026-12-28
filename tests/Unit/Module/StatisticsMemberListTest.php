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

use Kunena\Forum\Libraries\Integration\KunenaProfile;
use Kunena\Module\KunenaStats\Site\ModuleKunenaStats;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The number of members in the statistics links to the list of the members, for who may open it.
 */
class StatisticsMemberListTest extends UnitTestCase
{
    public static function addresses(): array
    {
        return [
            'who may see the list' => ['/forum/user/list', '<a href="/forum/user/list" title="" rel="nofollow">12</a>'],
            // The link had an empty address: it opened the page of the module again.
            'a guest without the right'                              => [false, '12'],
            'an integration which has no list of the members itself' => ['', '12'],
        ];
    }

    #[DataProvider('addresses')]
    public function testTheNumberIsALinkForWhoMayOpenTheList(string|false $address, string $expected): void
    {
        $this->requireJoomla();

        $profile = $this->createStub(KunenaProfile::class);
        $profile->method('getUserListURL')->willReturn($address);
        $instance = new ReflectionProperty(KunenaProfile::class, 'instance');
        $saved    = $instance->getValue();
        $instance->setValue(null, $profile);

        try {
            $this->assertSame($expected, self::invoke(self::bare(ModuleKunenaStats::class), '_getUserListLink', '', 12));
        } finally {
            $instance->setValue(null, $saved);
        }
    }
}
