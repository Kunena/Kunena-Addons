<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Addons\Tests\Unit\Plugin\Kunena\Easysocial;

use Kunena\Addons\Tests\Support\Addons;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A thank you gives its points, its badge and its entry of the stream once per user and message: taken back and given again, it gave
 * them each time. (The plugin needs EasySocial: its code is read. The record is tested in KunenaMessageThankyouRewardTest.)
 */
class KunenaActivityEasySocialThankyouTest extends UnitTestCase
{
    public function testTheRewardIsAskedBeforeItIsGiven(): void
    {
        $source = str_replace("\r\n", "\n", Addons::read('plugins/kunena/easysocial/src/Helper/KunenaActivityEasySocial.php'));

        $this->assertSame(1, preg_match('/public function onAfterThankyou\(.*?\n    \}\n/s', $source, $method));

        $asked = strpos($method[0], '!KunenaMessageThankyouHelper::claimReward($actor, (int) $message->id)');
        $this->assertIsInt($asked);

        foreach (['$this->assignPoints(', '$this->assignBadge(', 'FD::stream()->add('] as $reward) {
            $this->assertGreaterThan($asked, strpos($method[0], $reward), $reward);
        }
    }
}
