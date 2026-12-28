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

use Joomla\CMS\Document\Document;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\Registry\Registry;
use Kunena\Addons\Tests\Support\Addons;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Forum\Site\Model\TopicsModel;
use Kunena\Module\KunenaLatest\Site\ModuleKunenaLatest;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;
use stdClass;
use Throwable;

/**
 * The categories of the module with the latest topics and posts.
 */
class LatestCategoriesTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    /**
     * The topics which the module lists, by the settings which it gives to the model of the forum. Topic 1 is in the first category,
     * topic 2 in the other one.
     */
    private function listed(string $kind, array $settings): array
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', Addons::path('../kunena/src/site'));
        $this->user(10, ['userListtime' => -2]);
        $now = time();

        foreach ([1 => self::CATEGORY, 2 => self::OTHER_CATEGORY] as $id => $category) {
            $this->insertRow('#__kunena_topics', [
                'id'                => $id, 'category_id' => $category, 'subject' => "Topic $id", 'posts' => 1, 'first_post_id' => $id, 'first_post_time' => $now - 60,
                'first_post_userid' => 10, 'last_post_id' => $id, 'last_post_time' => $now - 60, 'last_post_userid' => 10, 'language' => '*',
            ]);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => $category, 'userid' => 10, 'name' => 'Name', 'subject' => "Topic $id", 'time' => $now - 60, 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }

        $document = $this->createStub(Document::class);
        $document->method('getType')->willReturn('html');
        $document->method('getWebAssetManager')->willReturn($this->createStub(WebAssetManager::class));
        // A refused task: the application of a request.
        $this->runTask('post', 10, [], 'wrong', 'site');
        $app = Factory::getApplication();
        $app->method('getDocument')->willReturn($document);
        $app->method('getMenu')->willReturn($this->createStub(AbstractMenu::class));
        $app->method('getTemplate')->willReturn((object) ['template' => 'cassiopeia', 'parent' => '']);
        $app->method('bootComponent')->willReturn($this->createStub(ComponentInterface::class));
        $app->method('getUserStateFromRequest')->willReturnCallback(static fn ($key, $request, $default = null) => $default);

        $params = new Registry($settings + ['choosemodel' => $kind]);
        $module = new ModuleKunenaLatest(new stdClass(), $params);

        try {
            ob_start();
            (new ReflectionMethod($module, '_display'))->invoke($module);
        } catch (Throwable) {
            // The page of the list needs a whole site. The settings are there before it.
        } finally {
            ob_end_clean();
        }

        $this->assertSame('recent', $params->get('mode'), 'The module got as far as its list.');

        $model = new TopicsModel(['ignore_request' => false]);
        $model->initialize(['userid' => 0] + $params->toArray());
        $rows = $kind === 'latestposts' ? $model->getMessages() : $model->getTopics();
        $ids  = array_map(static fn ($row): int => (int) $row->id, array_values($rows));
        sort($ids);

        return $ids;
    }

    /**
     * "Hide categories" with "All categories" showed all the topics, but no post at all.
     */
    #[TestWith(['latesttopics'])]
    #[TestWith(['latestposts'])]
    public function testHideCategoriesWithAllCategoriesHidesNone(string $kind): void
    {
        $this->assertSame([1, 2], $this->listed($kind, ['sh_category_id_in' => '2', 'category_id' => ['0']]));
    }

    #[TestWith(['latesttopics'])]
    #[TestWith(['latestposts'])]
    public function testAHiddenCategoryIsLeftOut(string $kind): void
    {
        $this->assertSame([2], $this->listed($kind, ['sh_category_id_in' => '2', 'category_id' => [(string) self::CATEGORY]]));
    }

    #[TestWith(['latesttopics'])]
    #[TestWith(['latestposts'])]
    public function testOnlyTheShownCategory(string $kind): void
    {
        $this->assertSame([1], $this->listed($kind, ['sh_category_id_in' => '1', 'category_id' => [(string) self::CATEGORY]]));
    }
}
