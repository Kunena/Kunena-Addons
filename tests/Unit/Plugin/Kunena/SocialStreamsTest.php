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

namespace Kunena\Addons\Tests\Unit\Plugin\Kunena;

use Kunena\Addons\Tests\Support\Addons;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * What a security scan of Kunena found in the integrations. (JomSocial and EasySocial are needed to run them: their code is read.)
 */
class SocialStreamsTest extends UnitTestCase
{
    /** The social streams got the posts of a helpdesk category and kept deleted posts. */
    public function testTheSocialStreamsLeaveOutWhatTheReaderMayNotRead(): void
    {
        $community = Addons::read('plugins/kunena/community/src/Helper/KunenaActivityCommunity.php');

        $this->assertStringContainsString("if (self::hiddenFromStream(\$category)) {\n            return 40;", $community);
        $this->assertStringContainsString('public function onAfterDelete($message): void', $community);
        $this->assertStringContainsString("CActivityStream::remove('kunena.thread.reply', (int) \$message->thread);", $community);

        $easysocial = Addons::read('plugins/kunena/easysocial/src/Helper/KunenaActivityEasySocial.php');
        $this->assertStringContainsString("\$message->isAuthorised('read', KunenaUserHelper::get((int) \$subscriber->id))", $easysocial);
    }

    /** JomSocial: one reward for a thank you, no notification from an ignored user, and the stream follows an edit. */
    public function testJomSocialThankyouDeduplicatesAndRespectsIgnoreList(): void
    {
        $community = Addons::read('plugins/kunena/community/src/Helper/KunenaActivityCommunity.php');

        $this->assertStringContainsString('!KunenaUserIgnore::isIgnoring($targetId, $actorId)', $community);
        $this->assertStringContainsString('!KunenaMessageThankyouHelper::claimReward($actor, (int) $message->id)', $community);
        $this->assertStringContainsString('public function onAfterEdit($message): void', $community);
    }

    /** The task of the forum follows the return address when the login of Community Builder gives no error (null). */
    public function testTheLoginOfCommunityBuilderGivesNullWithoutAnError(): void
    {
        $this->assertStringContainsString(
            'return $resultError ? $resultError : null;',
            Addons::read('plugins/kunena/comprofiler/src/Helper/KunenaLoginComprofiler.php')
        );
    }
}
