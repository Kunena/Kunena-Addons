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

namespace Kunena\Addons\Tests\Integration\Module;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Module\KunenaHotTopics\Site\Helper\HotTopicsHelper;
use Kunena\Module\KunenaPoll\Site\Helper\KunenapollHelper;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The modules which choose topics with a query of their own (the hot topics, the newest poll) leave out what the lists of the forum
 * leave out: the topics of the users whom the visitor ignores (ListedTopicsLanguageTest: the topics of another language).
 */
class ListedTopicsTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The lists of the ignored users are kept for the request.
        $this->replace(KunenaUserIgnore::class, 'lists', []);
    }

    /**
     * Four topics with an open poll and two replies each, the visitor is the member 10: topic 1 is of member 11, topic 2 of member
     * 12, topic 3 is in Dutch, topic 4 in English: on a site with one language that changes nothing.
     */
    private function topics(): void
    {
        array_map(fn (int $id) => $this->user($id), [10, 11, 12]);
        $now = time();

        foreach ([1 => [11, '*'], 2 => [12, '*'], 3 => [11, 'nl-NL'], 4 => [11, 'en-GB']] as $id => [$author, $language]) {
            $this->insertRow('#__kunena_topics', [
                'id'               => $id, 'category_id' => self::CATEGORY, 'subject' => "Topic $id", 'posts' => 3, 'hits' => 10 * $id, 'first_post_id' => 10 * $id,
                'first_post_time'  => $now - 60, 'first_post_userid' => $author, 'last_post_id' => 10 * $id + 2, 'last_post_time' => $now - 50,
                'last_post_userid' => 10, 'language' => $language, 'poll_id' => $id,
            ]);
            $this->insertRow('#__kunena_polls', ['id' => $id, 'title' => "Poll $id", 'threadid' => $id, 'polltimetolive' => '1000-01-01 00:00:00']);

            foreach ([$author, 10, 10] as $number => $userid) {
                $post = 10 * $id + $number;
                $this->insertRow('#__kunena_messages', ['id' => $post, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => $userid, 'name' => "Name $userid", 'subject' => "Topic $id", 'time' => $now - 60 + $number, 'ip' => '']);
                $this->insertRow('#__kunena_messages_text', ['mesid' => $post, 'message' => "Message $post"]);
            }
        }

        // A refused task: the application of a request.
        $this->runTask('post', 10, [], 'wrong', 'site');
    }

    private function hotTopics(string $ordering): array
    {
        $ids = array_map(static fn (array $row): int => (int) $row['topic']->id, HotTopicsHelper::getTopics(new Registry(['ordering' => $ordering, 'count' => 10])));
        sort($ids);

        return $ids;
    }

    private function polls(): array
    {
        $ids = KunenapollHelper::openPollTopicIds(array_map('intval', array_keys(KunenaCategoryHelper::getCategories())), 20);
        sort($ids);

        return $ids;
    }

    #[TestWith(['replies'])]
    #[TestWith(['views'])]
    public function testTheHotTopicsAreNotThoseOfAnIgnoredUser(string $ordering): void
    {
        $this->insertRow('#__kunena_user_ignore', ['user_id' => 10, 'ignored_id' => 12, 'created_time' => 1]);
        $this->topics();

        $this->assertSame([1, 3, 4], $this->hotTopics($ordering));
    }

    #[TestWith(['replies'])]
    #[TestWith(['views'])]
    public function testAllTheHotTopicsWithoutIgnoredUsersAndWithOneLanguage(string $ordering): void
    {
        $this->topics();

        $this->assertSame([1, 2, 3, 4], $this->hotTopics($ordering));
    }

    public function testTheNewestPollIsNotTheOneOfAnIgnoredUser(): void
    {
        $this->insertRow('#__kunena_user_ignore', ['user_id' => 10, 'ignored_id' => 12, 'created_time' => 1]);
        $this->topics();

        $this->assertSame([1, 3, 4], $this->polls());
    }

    public function testAllThePollsWithoutIgnoredUsersAndWithOneLanguage(): void
    {
        $this->topics();

        $this->assertSame([1, 2, 3, 4], $this->polls());
    }
}
