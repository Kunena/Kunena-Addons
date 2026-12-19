<?php

/**
 * Kunena Discuss Plugin
 *
 * @package       Kunena.plg_content_kunenadiscuss
 *
 * @copyright     @kunenacopyright@
 * @license       http://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Plugin\Content\Kunenadiscuss\Helper;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Plugin\Content\Kunenadiscuss\Extension\Kunenadiscuss;

defined('_JEXEC') or die('');

/**
 * Helper class for Kunena Discuss
 *
 * @since   6.0.0
 */
class KunenaDiscussHelper
{
    /**
     * @var   Kunenadiscuss
     * @since Kunena
     *
     */
    private Kunenadiscuss $plugin;

    /**
     * Constructor Function
     *
     * @param   Kunenadiscuss  $plugin  The plugin to use the helper with
     */
    public function __construct(Kunenadiscuss $plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * Function to display debug messages
     *
     * @param   string   $msg    The message to display
     * @param   integer  $fatal  Fatal message
     *
     * @return void
     * @since  Kunena 6.0.0
     */
    public function debug(string $msg, int $fatal = 0): void
    {
        // Print out debug info!
        $pluginParams = $this->plugin->params;
        $debug        = $pluginParams->get('show_debug', \false);

        // Joomla Id's of Users who can see debug info
        $debugUsers = $pluginParams->get('show_debug_userids', '');

        if (!$debug || ($debugUsers && !\in_array($this->plugin->user->userid, explode(',', $debugUsers)))) {
            return;
        }

        // The messages can hold texts of the visitors (the errors of the form): printed as text, not as HTML.
        $msg = \htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');

        if ($fatal) {
            echo "<br /><span class=\"kdb-fatal\">[KunenaDiscuss FATAL: $msg ]</span>";
        } else {
            echo "<br />[KunenaDiscuss debug: $msg ]";
        }
    }

    /**
     * Function to create the Kunena Discuss table (if not exists)
     *
     * @return boolean
     *
     * @since  Kunena
     * @throws \Exception
     */
    public function createTable(): bool
    {
        $this->debug('createTable: Check if plugin table exists.');

        // Create plugin table if doesn't exist
        /** @var DatabaseDriver $db */
        $db    = $this->plugin->database;
        $query = "SHOW TABLES LIKE '{$db->getPrefix()}kunenadiscuss'";
        $db->setQuery($query);

        if (!$db->loadResult()) {
            $query = "CREATE TABLE IF NOT EXISTS `#__kunenadiscuss`
					(`content_id` int(11) NOT NULL default '0',
					 `thread_id` int(11) NOT NULL default '0',
					 PRIMARY KEY  (`content_id`)
					 )";
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return \false;
            }

            $this->debug("Created #__kunenadiscuss cross reference table.");

            // Migrate data from old FireBoard discussbot if it exists
            $query = "SHOW TABLES LIKE '{$db->getPrefix()}fb_discussbot'";
            $db->setQuery($query);

            if ($db->loadResult()) {
                $query = "REPLACE INTO `#__kunenadiscuss`
					SELECT `content_id` , `thread_id`
					FROM `#__fb_discussbot`";
                $db->setQuery($query);

                try {
                    $db->execute();
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);

                    return \false;
                }

                $this->debug("Migrated old data.");
            }
        }

        return \true;
    }

    /**
     * Function to prepare the Content
     *
     * @param   string    $context  The context we are in
     * @param   object    $article  The article to prepare
     * @param   Registry  $params   The parameters to use
     *
     * @return object  The (modified) Article
     * @since  Kunena
     * @throws \Exception
     */
    public function prepareContent(string $context, Object $article, Registry $params): Object
    {
        if (!isset($article->state) || $article->state != 1) {
            $this->debug("onPrepareContent: Article not published");

            return $article;
        }

        // Only proceed if this event is not originated by Kunena itself or we run the danger of an event recursion
        $ksource = '';

        if ($params instanceof Registry) {
            $ksource = $params->get('ksource', '');
        }

        if ($ksource != 'kunena') {
            /** @var SiteApplication $app */
            $app          = $this->plugin->application;
            $pluginParams = $this->plugin->params;
            $customTopics = $pluginParams->get('custom_topics', 1);

            $articleCategory = (isset($article->catid) ? $article->catid : 0);
            $isStaticContent = !$articleCategory;
            $articleCategory = (int) $articleCategory;

            if ($isStaticContent) {
                $kunenaCategory = \false;
            } else {
                $kunenaCategory = $this->getForumCategory($articleCategory);

                if (!$kunenaCategory) {
                    if (!$customTopics) {
                        $this->debug("onPrepareContent: Allowing only Custom Topics");
                    }
                }
            }

            $kunenaTopic = \false;
            $regex       = '/{kunena_discuss:(\d+?)}/s';

            if (
                $app->getInput()->getCmd('tmpl', '') == 'component'
                || $app->getInput()->getBool('print')
                || $app->getInput()->getCmd('format', 'html') != 'html'
                || (isset($article->state) && !$article->state)
                || empty($article->id)
                || $app->scope == 'com_kunena'
            ) {
                $this->debug("onPrepareContent: Not allowed - removing tags.");

                if (isset($article->text)) {
                    $article->text = \preg_replace($regex, '', $article->text);
                }

                if (isset($article->introtext)) {
                    $article->introtext = \preg_replace($regex, '', $article->introtext);
                }

                if (isset($article->fulltext)) {
                    $article->fulltext = \preg_replace($regex, '', $article->fulltext);
                }
            }

            $view        = $app->getInput()->getCmd('view');
            $layout      = $app->getInput()->getCmd('layout');
            $isBlogPage  = ($view == 'section' || $view == 'category') && $layout == 'blog';
            $isFrontPage = $view == 'frontpage' || $view == 'featured';
            $isArticle   = $view == 'article';

            if ($isBlogPage) {
                $this->debug("onPrepareContent: we are in blog page.");
                $show = $pluginParams->get('show_blog_page', 2);
            } elseif ($isFrontPage) {
                $this->debug("onPrepareContent: we are in front page.");
                $show = $pluginParams->get('show_front_page', 2);
            } elseif ($isArticle) {
                $this->debug("onPrepareContent: we are viewing an article.");
                $show = $pluginParams->get('show_article_pages', 2);
            } else {
                $this->debug("onPrepareContent: we are in {$view}/{$layout} page.");
                $show = $pluginParams->get('show_other_pages', 2);
            }

            if (!$show || isset($this->plugin::$plgDisplay[$article->id])) {
                $this->debug("onPrepareContent: Configured to show nothing");

                if (isset($article->text)) {
                    $article->text = \preg_replace($regex, '', $article->text);
                }

                if (isset($article->introtext)) {
                    $article->introtext = \preg_replace($regex, '', $article->introtext);
                }

                if (isset($article->fulltext)) {
                    $article->fulltext = \preg_replace($regex, '', $article->fulltext);
                }

                return $article;
            }

            $this->debug("onPrepareContent: Article {$article->id}");

            if (!$customTopics) {
                $this->debug("onPrepareContent: Custom Topics disabled");
            } else {
                // Get fulltext from frontpage articles (tag can be inside fulltext)
                if ($isFrontPage) {
                    /** @var DatabaseDriver $db */
                    $db    = $this->plugin->database;
                    $query = $db->createQuery();
                    $query->select($db->quoteName('fulltext'))
                        ->from('#__content')
                        ->where("id={$db->quote($article->id)}");
                    $db->setQuery($query);

                    try {
                        $fulltext = $db->loadResult();
                    } catch (ExecutionFailureException $e) {
                        KunenaError::displayDatabaseError($e);

                        return $article;
                    }

                    $text = $article->introtext . ' ' . $fulltext;
                } else {
                    if (isset($article->text)) {
                        $text = $article->text;
                    } else {
                        $text = [];

                        if (isset($article->introtext)) {
                            $text[] = $article->introtext;
                        }

                        if (isset($article->fulltext)) {
                            $text[] = $article->fulltext;
                        }

                        $text = \implode("\n\n", $text);
                    }
                }

                $matches = [];

                if (\preg_match($regex, $text, $matches)) {
                    $kunenaTopic = \intval($matches[1]);

                    if (isset($article->text)) {
                        $article->text = \preg_replace("/{kunena_discuss:$kunenaTopic}/", '', $article->text, 1);
                    }

                    if (isset($article->introtext)) {
                        $article->introtext = \preg_replace("/{kunena_discuss:$kunenaTopic}/", '', $article->introtext, 1);
                    }

                    if (isset($article->fulltext)) {
                        $article->fulltext = \preg_replace("/{kunena_discuss:$kunenaTopic}/", '', $article->fulltext, 1);
                    }

                    if ($kunenaTopic == 0) {
                        $this->debug("onPrepareContent: Searched for {kunena_discuss:#}: Discussion of this article has been disabled.");

                        return $article;
                    }
                }

                $this->debug(
                    "onPrepareContent: Searched for {kunena_discuss:#}: Custom Topic "
                        . ($kunenaTopic ? "{$kunenaTopic} found." : "not found.")
                );
            }

            if ($kunenaCategory || $kunenaTopic) {
                $this->plugin::$plgDisplay[$article->id] = $this->showPlugin($kunenaCategory, $kunenaTopic, $article, $show == 1);
            }
        }

        return $article;
    }

    /**
     * Function to get the Forum Category
     *
     * @param   integer  $catid  The Category to get
     *
     * @return boolean|integer
     * @since  Kunena
     */
    protected function getForumCategory(int $catid): bool|int
    {
        $pluginParams = $this->plugin->params;

        // Default Kunena category to put new topics into
        $default = \intval($pluginParams->get('default_category', 0));

        // Category pairs will be always allowed
        $categoryMap = $this->getCategoryMap($pluginParams->get('category_mapping', ''));

        // Limit plugin to the following content categories
        $allowCategories = $this->getCategoryIds($pluginParams->get('allow_categories', ''));

        // Exclude the plugin from the following categories
        $denyCategories = $this->getCategoryIds($pluginParams->get('deny_categories', ''));

        if (!\is_numeric($catid) || \intval($catid) == 0) {
            $this->debug("onPrepareContent.Deny: Category {$catid} is not valid");

            return false;
        }

        /** @var DatabaseDriver $db */
        $db    = $this->plugin->database;
        $query = $db->createQuery();
        $query->select($db->quoteName('parent_id'))
            ->from('#__categories')
            ->where("id = {$db->quote($catid)}");
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            $this->debug("onPrepareContent.Parent IDs: Error executing query - " . $e);
        }

        // Parent ID of the article's category
        $parent_catid = $db->loadResult();
        $this->debug("onPrepareContent.Parent category ID is: " . $parent_catid);

        // Let's check the mapping
        if (!empty($categoryMap)) {
            if (isset($categoryMap[$catid])) {
                $forumcatid = \intval($categoryMap[$catid]);

                if (!$forumcatid) {
                    $this->debug("onPrepareContent.Deny: Category {$catid} was disabled in the category map.");

                    return \false;
                }

                $this->debug("onPrepareContent.Allow: Category {$catid} is in the category map using Kunena category {$forumcatid}");

                return $forumcatid;
            } else {
                if (!empty($parent_catid) && isset($categoryMap[$parent_catid])) {
                    $forumcatid = \intval($categoryMap[$parent_catid]);
                    $msg        = "onPrepareContent.Allow: "
                        . "Parent category {$parent_catid} of the article category {$catid} is in the category map using Kunena category {$forumcatid}";
                    $this->debug($msg);

                    return $forumcatid;
                }
            }
        }

        if (!$default) {
            $this->debug("onPrepareContent.Deny: There is no default Kunena category");

            return \false;
        }

        if (\in_array('0', $allowCategories) || \in_array($catid, $allowCategories)) {
            $this->debug("onPrepareContent.Allow: Category {$catid} was listed in allow list and is using default Kunena category {$default}");

            return $default;
        }

        if (\in_array('0', $denyCategories) || \in_array($catid, $denyCategories)) {
            $this->debug("onPrepareContent.Deny: Category {$catid} was listed in deny list");

            return \false;
        }

        $this->debug("onPrepareContent.Allow: Category {$catid} is using default Kunena category {$default}");

        return $default;
    }

    /**
     * The forum category of each mapped article category.
     *
     * @param   mixed  $mapping  The rows of the settings (article and forum category), or the text "5,6;7,10" saved before 8.0
     *
     * @return  array  The ids of the forum categories by the ids of the article categories (0: no discussion)
     *
     * @since   8.0.0
     */
    private function getCategoryMap(mixed $mapping): array
    {
        $categoryMap = [];

        if (\is_string($mapping)) {
            $rows = [];

            foreach (\explode(';', $mapping) as $pair) {
                $pair   = \explode(',', $pair);
                $rows[] = ['content' => $pair[0] ?? 0, 'forum' => $pair[1] ?? 0];
            }
        } else {
            $rows = (array) $mapping;
        }

        foreach ($rows as $row) {
            $row   = (array) $row;
            $key   = \intval($row['content'] ?? 0);
            $value = \intval($row['forum'] ?? 0);

            if ($key > 0) {
                $categoryMap[$key] = $value;
            }
        }

        return $categoryMap;
    }

    /**
     * The ids of a list of article categories.
     *
     * @param   mixed  $categories  The list of the settings, or the text "1,2,3" saved before 8.0
     *
     * @return  array  The ids, as strings ("0" is all the categories)
     *
     * @since   8.0.0
     */
    private function getCategoryIds(mixed $categories): array
    {
        $ids = \is_string($categories) ? \explode(',', $categories) : (array) $categories;
        $ids = \array_map(static fn ($id): string => \trim((string) $id), $ids);

        return \array_values(\array_filter($ids, static fn (string $id): bool => $id !== ''));
    }

    /**
     * Function to show the plugin content / form
     *
     * @param   integer  $catid     The category ID
     * @param   integer  $topic_id  The Topic ID
     * @param   Object   $row       The Content
     * @param   boolean  $linkOnly  Show link only toggle
     *
     * @return  string
     * @since   Kunena
     * @throws  \Exception
     */
    protected function showPlugin(int $catid, int $topic_id, Object &$row, bool $linkOnly): string
    {
        $pluginParams = $this->plugin->params;

        // Show a simple form to allow posting to forum from the plugin
        $plgShowForm = $pluginParams->get('form', 1);

        // Default is to put QuickPost at the very bottom.
        $formLocation = $pluginParams->get('form_location', 0);

        // Don't repeat the CSS for each instance of this plugin in a page!
        if (!$this->plugin::$includedCss) {
            $layout = $pluginParams->get('layout', 'default');

            /** @var Joomla\CMS\WebAsset\WebAssetManager $wa */
            $wa = $this->plugin->application->getDocument()->getWebAssetManager();
            $wa->registerAndUseStyle('plg_content_kunenadiscuss', 'plg_content_kunenadiscuss/' . $layout . '.css');

            $this->plugin::$includedCss = \true;
        }

        $result = \false;

        // Find cross reference and the real topic
        /** @var DatabaseDriver $db */
        $db    = $this->plugin->database;
        $query = $db->createQuery();
        $query->select($db->quoteName('thread_id'))
            ->from('#__kunenadiscuss')
            ->where("content_id = {$db->quote($row->id)}");
        $db->setQuery($query);

        try {
            $result = $db->loadResult();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        if ($topic_id) {
            // Custom topic found
            $this->debug("showPlugin: Loading Custom Topic {$topic_id}");
            $id = $topic_id;
        } elseif ($result) {
            // Reference found
            $this->debug("showPlugin: Loading Stored Topic {$result}");
            $id = $result;
        } else {
            // No topic exists
            $this->debug("showPlugin: No topic found");
            $id = 0;
        }

        $topic = KunenaTopicHelper::get($id);

        // If topic has been moved, find the real topic
        while ($topic->moved_id) {
            $this->debug("showPlugin: Topic {$topic->id} has been moved to {$topic->moved_id}");
            $topic = KunenaTopicHelper::get($topic->moved_id);
        }

        if ($result) {
            if (!$topic->exists()) {
                $this->debug("showPlugin: Topic does not exist, removing reference to {$result}");
                $this->deleteReference($row);
            } elseif ($topic->id != $id) {
                $this->debug("showPlugin: Topic has been moved or changed, updating reference to {$topic->id}");
                $this->updateReference($row, $topic->id);
            }
        } elseif ($topic_id && $topic->exists()) {
            $this->debug("showPlugin: First hit to Custom Topic, created reference to topic {$topic_id}");
            $this->createReference($row, $topic_id);
        }

        // Initialise some variables
        $subject = $row->title;

        if (isset($row->publish_up) && $row->publish_up != '1000-01-01 00:00:00') {
            // Take start publishing date
            $published = Factory::getDate($row->publish_up)->toUnix();
        } else {
            // Or created date if publish_up is empty
            $published = Factory::getDate($row->created)->toUnix();
        }

        $now = Factory::getDate()->toUnix();

        if ($topic->exists()) {
            // If current user doesn't have authorisation to read existing topic, we are done
            if ($id && !$topic->isAuthorised('read')) {
                $this->debug("showPlugin: Access denied to topic {$topic->id} (topic may be deleted or user lacks permission)");

                return '';
            }

            $category = $topic->getCategory();
        } else {
            $this->debug("showPlugin: Let's see what we can do..");

            // If current user doesn't have authorisation to read category, we are done
            $category = KunenaCategoryHelper::get($catid);

            if (!$category->isAuthorised('read')) {
                $this->debug("showPlugin: Kunena Category {$catid} is not readable for this user");

                return '';
            }

            $create = $pluginParams->get('create', 0);

            // Weeks in seconds
            $createTime = $pluginParams->get('create_time', 0) * 604800;

            if ($createTime && $published + $createTime < $now) {
                $this->debug("showPlugin: Topic creation time expired, cannot start new discussion anymore");

                return '';
            }

            if ($create) {
                $this->debug("showPlugin: First hit, created new topic {$topic_id} into forum");
                $topic = $this->createTopic($row, $category, $subject);

                if ($topic === \false) {
                    return '';
                }
            }
        }

        // Do we allow answers into the topic? Weeks in seconds or 0 (forever)
        $closeTime = $pluginParams->get('close_time', 0) * 604800;

        if ($closeTime && $topic->exists()) {
            $closeReason = $pluginParams->get('close_reason', 0);

            if ($closeReason) {
                $this->debug("showPlugin: Close time by last post");
                $closeTime += $topic->last_post_time;
            } else {
                $this->debug("showPlugin: Close time by topic creation");
                $closeTime += $topic->first_post_time;
            }
        } else {
            // Topic has not yet been created or will kept open forever
            $closeTime = $now + 1;
        }

        $linktopic = '';

        if ($topic->exists() && $linkOnly) {
            $this->debug("showPlugin: Displaying only link to the topic");
            $linktitle = Text::sprintf('PLG_KUNENADISCUSS_DISCUSS_ON_FORUMS', $topic->getReplies());
            $linktopic = $this->getKunenaForumLink($topic->getUri($category), $linktitle);

            return $linktopic;
        } elseif ($topic->exists() && !$plgShowForm) {
            $this->debug("showPlugin: Displaying link to the topic because the form is disabled");
            $linktitle = Text::sprintf('PLG_KUNENADISCUSS_DISCUSS_ON_FORUMS', $topic->getReplies());
            $linktopic = $this->getKunenaForumLink($topic->getUri($category), $linktitle);
        } elseif (!$topic->exists() && !$plgShowForm) {
            $linktopic = Text::_('PLG_KUNENADISCUSS_NEW_TOPIC_NOT_CREATED');
        }

        // Process the QuickPost form
        $quickPost = '';
        $canPost   = $this->canPost($category, $topic);

        if ($canPost && $plgShowForm && (!$closeTime || $closeTime >= $now)) {
            if (Factory::getApplication()->getIdentity()->guest) {
                $this->debug("showPlugin: Guest can post: this feature doesn't work well if Joomla caching or Cache Plugin is enabled!");
            }

            if (Factory::getApplication()->getInput()->getInt('kdiscussContentId', -1, 'POST') == $row->id) {
                $this->debug("showPlugin: Reply topic!");
                $quickPost .= $this->replyTopic($row, $category, $topic, $subject);
            } else {
                $this->debug("showPlugin: Displaying form");
                $quickPost .= $this->showForm($row, $category, $topic, $subject);
            }
        }

        // This will be used all the way through to tell users how many posts are in the forum.
        $content = $this->showTopic($category, $topic, $linktopic);

        if (!$content && !$quickPost) {
            return $linktopic;
        }

        // The space between the form and the posts comes from the stylesheet (a gap), not from a line break.
        if ($formLocation) {
            $content = '<div id="kdiscuss" class="kunenadiscuss">' . $content . $quickPost . '</div>';
        } else {
            $content = '<div id="kdiscuss" class="kunenadiscuss">' . $quickPost . $content . '</div>';
        }

        return $content;
    }

    /**
     * @param   object  $row
     *
     * @return  bool
     * @since   Kunena
     * @throws  \Exception
     */
    protected function deleteReference(Object $row): bool
    {
        $this->debug("deleteReference: Delete");

        /** @var DatabaseDriver $db */
        $db    = $this->plugin->database;
        $query = $db->createQuery();
        $query->delete('#__kunenadiscuss')
            ->where("content_id={$db->quote($row->id)}");
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            $this->debug("deleteReference: Delete error " . $e);

            KunenaError::displayDatabaseError($e);

            return \false;
        }

        return \true;
    }

    /**
     * @param   object  $row
     * @param   int     $topic_id
     *
     * @return  bool
     * @since   Kunena
     * @throws  \Exception
     */
    protected function updateReference($row, $topic_id)
    {
        $this->debug("updateReference: Update");

        /** @var DatabaseDriver $db */
        $db    = $this->plugin->database;
        $query = $db->createQuery();
        $query->update('#__kunenadiscuss')
            ->set("thread_id={$db->quote($topic_id)}")
            ->where("content_id={$db->quote($row->id)}");
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            $this->debug("updateReference: Update error " . $e);

            KunenaError::displayDatabaseError($e);

            return \false;
        }

        return \true;
    }

    /**
     *
     * @param   Object   $row
     * @param   Integer  $topic_id
     *
     * @return  bool
     * @since   Kunena
     *
     * @throws  \Exception
     */
    protected function createReference(Object $row, int $topic_id): bool
    {
        $this->debug("createReference: create");

        /** @var DatabaseDriver $db */
        $db    = $this->plugin->database;
        $query = $db->createQuery();
        $query->insert('#__kunenadiscuss')
            ->columns('content_id, thread_id')
            ->values("{$db->quote($row->id)}, {$db->quote($topic_id)}");
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            $this->debug("createReference: Error:" . $e);
            $this->deleteReference($row);
        }

        return \true;
    }

    /**
     * @param   object          $row
     * @param   KunenaCategory  $category
     * @param   string          $subject
     *
     * @return  KunenaTopic|false
     * @since   Kunena
     * @throws  \Exception
     */
    protected function createTopic(Object $row, KunenaCategory $category, string $subject): KunenaTopic|false
    {
        if (!$category->exists()) {
            $this->debug("showPlugin: Topic creation failed: forum category doesn't exist!");

            return \false;
        }

        $this->debug("showPlugin: Create topic!");

        $pluginParams = $this->plugin->params;

        $add_snippet = $pluginParams->get('add_article_snippet');
        $textwords   = \implode(' ', \array_slice(\explode(' ', $row->fulltext), 0, 10));

        if (empty($textwords)) {
            $textwords = \implode(' ', \array_slice(\explode(' ', $row->introtext), 0, 10));
        }

        $snippet = \strip_tags($textwords) . "..." . "\n\n";

        $type = $pluginParams->get('bbcode');

        switch ($type) {
            case 'full':
            case 'intro':
            case 'link':
                if ($add_snippet) {
                    $contents = $snippet . "[article={$type}]{$row->id}[/article]";
                } else {
                    $contents = "[article={$type}]{$row->id}[/article]";
                }
                break;

            default:
                if ($add_snippet) {
                    $contents = $snippet . "[article]{$row->id}[/article]";
                } else {
                    $contents = "[article]{$row->id}[/article]";
                }
        }

        // Save the ID for later use
        $topic_owner = $pluginParams->get('topic_owner', $row->created_by);
        $user        = KunenaUserHelper::get($topic_owner);

        // Get real email, we need to pass email of the topic starter (robot) when 'Require E-mail' option is enabled
        $email      = $user->email;
        $params     = [
            'email'   => $email,
            'subject' => $subject,
            'message' => $contents,
        ];
        $safefields = [
            'category_id' => \intval($category->id)
        ];
        list($topic, $message) = $category->newTopic($params, $topic_owner, $safefields);

        // Set time of message published by the plugin in the Unix timestamp format, start publishing date of the article
        if (isset($row->publish_up) && $row->publish_up != '1000-01-01 00:00:00') {
            $message->time = Factory::getDate($row->publish_up)->toUnix();
        } else {
            if (isset($row->created) && $row->created != '1000-01-01 00:00:00') {
                // Created date of the article
                $message->time = Factory::getDate($row->created)->toUnix();
            } else {
                // Current date and time
                $message->time = Factory::getDate()->toUnix();
            }
        }

        if (!$this->saveMessage($message)) {
            return \false;
        }

        // Create a reference
        $this->createReference($row, $topic->id);

        return $topic;
    }

    /**
     * Saves a message. Kunena 8.0 refuses one (flood protection, the same text twice...) with an exception: the visitor sees
     * the reason on the page of the article, not an error page.
     *
     * @param   KunenaMessage  $message  The message
     *
     * @return  boolean  False when Kunena refused the message
     * @since   Kunena 8.0
     */
    protected function saveMessage(KunenaMessage $message): bool
    {
        try {
            if ($message->save()) {
                return \true;
            }

            $reason = Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED');
        } catch (\Exception $e) {
            $reason = $e->getMessage();
        }

        $this->debug("saveMessage: can't save message: " . $reason);
        $this->plugin->application->enqueueMessage($reason, 'error');

        return \false;
    }

    /**
     * @param   KunenaCategory  $category
     * @param   KunenaTopic     $topic
     *
     * @return  boolean
     * @since   Kunena
     * @throws  \Exception
     */
    protected function canPost(KunenaCategory $category, KunenaTopic $topic): bool
    {
        if ($topic->exists()) {
            return $topic->isAuthorised('reply');
        } else {
            return $category->isAuthorised('topic.reply');
        }
    }

    /**
     * @param   object          $row
     * @param   KunenaCategory  $category
     * @param   KunenaTopic     $topic
     * @param   string          $subject
     *
     * @return  boolean
     * @since   Kunena
     * @throws  \Exception
     */
    public function replyTopic(Object $row, KunenaCategory $category, KunenaTopic $topic, string $subject): bool
    {
        /** @var SiteApplication $app */
        $app = $this->plugin->application;

        // Get return URI from form
        $return = \base64_decode($app->getInput()->get('return', '', 'string'));

        // Only an address of this site: another one (sent by a form of another site) would make this an open redirect.
        if (empty($return) || !Uri::isInternal($return)) {
            // When no valid return URI is set, redirect to the current URL
            $return = Uri::getInstance()->toString();
        }

        // Check for request forgeries.
        if (!Session::checkToken()) {
            $app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $app->redirect($return);

            return \false;
        }

        // Get the data from POST
        $data = $app->getInput()->post->get('jform', [], 'array');

        $formFactory = Factory::getContainer()->get(FormFactoryInterface::class);
        $form = $formFactory->createForm('kunenadiscuss', ['control' => 'jform', 'load_data' => false]);
        $form->loadFile(JPATH_SITE . '/plugins/content/kunenadiscuss/forms/kunenadiscuss.xml');

        // When user is logged in disable name field and fill in user name
        if ($this->plugin->user->exists()) {
            $form->setFieldAttribute('name', 'required', 'false');
            $form->setFieldAttribute('name', 'default', $this->plugin->user->getName());
        }

        // Remove Email field when not needed / required
        if (!$this->plugin->config->askEmail || $this->plugin->user->exists()) {
            $form->removeField('email');
        }

        // Set or remove captcha depending on settings
        if ($this->hasCaptcha()) {
            $captcha = $app->get('captcha', '0');

            // Check if the current page we are on has a captcha enabled / disabled
            if ($app->getParams()->get('captcha', '0') == '0') {
                $app->getParams()->set('captcha', $captcha);
            }

            $form->setFieldAttribute('captcha', 'plugin', $captcha);
        } else {
            $form->removeField('captcha');
        }

        if (!$form->process($data)) {
            foreach ($form->getErrors() as $error) {
                $this->debug("replyTopic: form data validation failed!: " . $error->getMessage());
            }

            $app->setUserState('plg_content_kunenadiscuss.form.data', $data);
            $app->redirect($return);

            return \false;
        }

        // Create topic if it doesn't exist
        if (!$topic->exists()) {
            $this->debug("replyTopic: Create topic");

            $topic = $this->createTopic($row, $category, $subject);

            if ($topic === \false) {
                $app->setUserState('plg_content_kunenadiscuss.form.data', $data);
                $app->redirect($return);

                return \false;
            }
        }

        $params = [
            'name'    => isset($data['name']) ? $data['name'] : null,
            'email'   => isset($data['email']) ? $data['email'] : null,
            'subject' => $subject,
            'message' => isset($data['message']) ? $data['message'] : null,
        ];

        $message = $topic->newReply($params);

        if (!$this->saveMessage($message)) {
            // The text stays in the form.
            $app->setUserState('plg_content_kunenadiscuss.form.data', $data);
            $app->redirect($return);

            return \false;
        }

        // Queues (or sends) the e-mails of the reply.
        $message->processNotification();

        $app->setUserState('plg_content_kunenadiscuss.form.data', null);
        $app->enqueueMessage(Text::_('PLG_KUNENADISCUSS_POST_SUCCESS'), 'success');

        // Redirect
        $app->redirect($return);

        return \true;
    }

    /**
     * Check if the user will have captcha or not
     *
     * @return  boolean
     * @since   Kunena
     * @throws  \Exception
     */
    protected function hasCaptcha(): bool
    {
        $captcha = $this->plugin->application->get('captcha', '0');

        return ($captcha && $this->plugin->user->canDoCaptcha());
    }

    /**
     * @param   object          $row
     * @param   KunenaCategory  $category
     * @param   KunenaTopic     $topic
     * @param   string          $subject
     *
     * @return  string
     * @since   Kunena
     * @throws  \Exception
     */
    protected function showForm(Object $row, KunenaCategory $category, KunenaTopic $topic, string $subject): string
    {
        $canPost = $this->canPost($category, $topic);

        if (!$canPost) {
            if (!$this->plugin->user->exists()) {
                $this->debug("showForm: Public posting is not permitted, show login instead");
                $login        = KunenaLogin::getInstance();
                $loginlink    = $login->getLoginURL();
                $registerlink = $login->getRegistrationURL();
                $this->msg    = Text::sprintf('PLG_KUNENADISCUSS_LOGIN_OR_REGISTER', '"' . $loginlink . '"', '"' . $registerlink . '"');
            } else {
                $this->debug("showForm: Unfortunately you cannot discuss this item");
                $this->msg = Text::_('PLG_KUNENADISCUSS_NO_PERMISSION_TO_POST');
            }
        }

        $app         = $this->plugin->application;
        $formFactory = Factory::getContainer()->get(FormFactoryInterface::class);
        $form        = $formFactory->createForm('kunenadiscuss', ['control' => 'jform', 'load_data' => false]);
        $form->loadFile(JPATH_SITE . '/plugins/content/kunenadiscuss/forms/kunenadiscuss.xml');

        // Load form data from previous attempt
        $formData = $app->getUserState('plg_content_kunenadiscuss.form.data', []);

        // Store previous data in form
        $form->bind($formData);

        // When user is logged in disable name field and fill in user name
        if ($this->plugin->user->exists()) {
            $form->setFieldAttribute('name', 'disabled', 'true');
            $form->setFieldAttribute('name', 'default', $this->plugin->user->getName());
        }

        // Remove Email field when not needed / required
        if (!$this->plugin->config->askEmail || $this->plugin->user->exists()) {
            $form->removeField('email');
        }

        // Set or remove captcha depending on settings
        if ($this->hasCaptcha()) {
            $captcha = $app->get('captcha', '0');
            $form->setFieldAttribute('captcha', 'plugin', $captcha);
            // $form->setFieldAttribute('captcha', 'required', 'true');
        } else {
            $form->removeField('captcha');
        }

        $queuedMessages = $app->getMessageQueue();
        $layout         = $this->plugin->params->get('layout', 'default');
        $formLayoutPath = PluginHelper::getLayoutPath('content', 'kunenadiscuss', $layout . '_form');

        \ob_start();
        include $formLayoutPath;
        $str = \ob_get_clean();

        return $str;
    }

    /**
     * @param   KunenaCategory  $category
     * @param   KunenaTopic     $topic
     * @param   string               $link_topic
     *
     * @return  string
     * @since   Kunena
     * @throws  \Exception
     */
    protected function showTopic(KunenaCategory $category, KunenaTopic $topic, string $link_topic): string
    {
        if (!$topic->exists()) {
            $this->debug("showTopic: No messages to render");

            return '';
        }

        $this->debug("showTopic: Rendering discussion");

        /** @var SiteApplication $app */
        $app          = $this->plugin->application;
        $pluginParams = $this->plugin->params;
        $article_id   = $app->getInput()->get('id');
        $layout       = $pluginParams->get('layout', 'default');
        $layoutPath   = PluginHelper::getLayoutPath('content', 'kunenadiscuss', $layout);

        $ordering = $pluginParams->get('ordering', 1);        // 0=ASC, 1=DESC
        $params   = [
            'catid'            => $category->id,
            'id'               => $topic->id,
            'limitstart'       => (int) !$ordering,
            'limit'            => $pluginParams->get('limit', 25),
            'filter_order_Dir' => $ordering ? 'desc' : 'asc',
            'templatepath'     => dirname($layoutPath)
        ];

        $messages          = KunenaMessageHelper::getMessagesByTopic($topic->id, (int) !$ordering, $pluginParams->get('limit', 25), $ordering ? 'desc' : 'asc');
        $messageLayoutPath = PluginHelper::getLayoutPath('content', 'kunenadiscuss', $layout);

        \ob_start();
        include $messageLayoutPath;
        $messagesHtml = \ob_get_clean();

        // Set the correct article id back on the content page
        $app->getInput()->set('id', $article_id);

        return $link_topic . $messagesHtml;
    }

    /**
     * Function to get a tmpl overrideable link
     *
     * @param   string  $url    The url to use on the link
     * @param   string  $title  The Title to use on the link
     * @param   string  $class  The class to set on the link
     *
     * @return  string  html link
     */
    private function getKunenaForumLink(string $url, string $title, string $class = ''): string
    {
        $layout         = $this->plugin->params->get('layout', 'default');
        $linkLayoutPath = PluginHelper::getLayoutPath('content', 'kunenadiscuss', $layout . '_link');

        \ob_start();
        include $linkLayoutPath;
        return \ob_get_clean();
    }
}
