<?php

/**
 * @package     Kunena.plg_content_kunenaembed
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Content\Kunenaembed\Extension;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Throwable;

\defined('_JEXEC') or die;

/**
 * Shows a topic of the forum, or a list of the latest topics, in an article: {kunena topic=123} and
 * {kunena latest category=5}.
 *
 * {kunena topic=123 posts=3 length=500}  The subject, the first post (rendered by the BBCode of Kunena), its author and
 *                                        date, the number of replies and a link to the discussion; posts= adds the last
 *                                        replies, length= shortens the posts (in characters).
 * {kunena latest category=5,6 limit=5 subcategories=1 order=active|new}
 *                                        The latest topics of the categories (none given: of every category).
 *
 * Only what the visitor may read in the forum is shown: a topic which does not exist, is not published or is in a
 * category the visitor may not read shows nothing, as a list without a topic. The tags are rendered on the site in HTML
 * pages only; anywhere else (the index of Smart Search, the command line, a feed, a post of the forum) they are removed.
 * For guests the HTML is cached when the cache of the site is on.
 */
final class Kunenaembed extends CMSPlugin implements SubscriberInterface
{
    /** A tag alone in a paragraph: the paragraph is replaced with the block, which may not be inside a p. */
    private const TAG_IN_PARAGRAPH = '#<p\b[^>]*>(?:\s|\x{00A0}|&nbsp;)*(\{kunena(?:\s|\x{00A0}|&nbsp;)+(?:topic|latest)\b[^}]*\})(?:\s|\x{00A0}|&nbsp;)*</p>#iu';

    /** The type of a tag, then its attributes: the type of {kunena topic=123} is an attribute too. */
    private const TAG = '#\{kunena(?:\s|\x{00A0}|&nbsp;)+((topic|latest)\b[^}]*)\}#iu';

    /** The most replies shown under a topic. */
    private const MAX_POSTS = 10;

    /** The most topics of a list. */
    private const MAX_LIMIT = 20;

    protected $autoloadLanguage = true;

    /** The tags being rendered: a post of the forum may show an article (the [article] tag) which has a tag again. */
    private static int $depth = 0;

    /** Kunena is installed, online and loaded: null until it is checked. */
    private ?bool $kunena = null;

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepare' => 'onContentPrepare',
        ];
    }

    public function onContentPrepare(ContentPrepareEvent $event): void
    {
        $item = $event->getItem();

        if (!\is_object($item) || !isset($item->text) || !\is_string($item->text) || stripos($item->text, '{kunena') === false) {
            return;
        }

        if (!preg_match(self::TAG, $item->text)) {
            return;
        }

        $item->text = preg_replace(self::TAG_IN_PARAGRAPH, '$1', $item->text) ?? $item->text;

        if (!$this->rendersIn((string) $event->getContext())) {
            $item->text = preg_replace(self::TAG, '', $item->text) ?? $item->text;

            return;
        }

        self::$depth++;

        try {
            $item->text = preg_replace_callback(
                self::TAG,
                fn (array $match): string => $this->render(strtolower($match[2]), $this->attributes($match[1])),
                $item->text
            ) ?? $item->text;
        } finally {
            self::$depth--;
        }
    }

    /**
     * Whether the tags are rendered here: on the site, in an HTML page, with Kunena online, and not in the index of
     * Smart Search nor in a post of the forum. Elsewhere the application may be no CMSApplication (the command line:
     * the index of Smart Search loads the content plugins), so nothing else of it is used before it is known to be the site.
     */
    private function rendersIn(string $context): bool
    {
        $app = $this->getApplication() ?? Factory::getApplication();

        if (!$app->isClient('site') || self::$depth > 0) {
            return false;
        }

        if ($context === 'com_finder.indexer' || str_starts_with($context, 'com_kunena')) {
            return false;
        }

        $document = $app->getDocument();

        if (!$document || $document->getType() !== 'html' || $app->getInput()->getCmd('format', 'html') !== 'html') {
            return false;
        }

        return $this->kunena();
    }

    /**
     * Kunena 7.1 or later is installed and online (or offline for an administrator), and loaded.
     */
    private function kunena(): bool
    {
        if ($this->kunena !== null) {
            return $this->kunena;
        }

        $this->kunena = false;

        if (!class_exists(KunenaForum::class) || !KunenaForum::installed() || !KunenaForum::isCompatible('7.1') || !KunenaForum::enabled()) {
            return false;
        }

        $app = $this->getApplication();

        if (!$app->bootComponent('com_kunena')) {
            return false;
        }

        KunenaForum::setup();

        return $this->kunena = true;
    }

    /**
     * The attributes of a tag: name=value pairs, the value with or without quotes. Editors may write the spaces as
     * &nbsp; and wrap a part in a span.
     *
     * @return  array<string, string>
     */
    private function attributes(string $text): array
    {
        $text  = strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text  = str_replace("\u{00A0}", ' ', $text);
        $found = [];

        preg_match_all('#([a-z]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))#i', $text, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $found[strtolower($match[1])] = trim($match[2] . ($match[3] ?? '') . ($match[4] ?? ''));
        }

        return $found;
    }

    /**
     * The HTML of a tag, from the cache of the site for guests.
     *
     * @param   string                 $type        topic or latest
     * @param   array<string, string>  $attributes  The attributes of the tag.
     */
    private function render(string $type, array $attributes): string
    {
        $app     = $this->getApplication();
        $options = $type === 'topic' ? $this->topicOptions($attributes) : $this->latestOptions($attributes);

        if ($options === null) {
            return '';
        }

        // The block is the same for every guest: cached for them only (the access of a user is their own), in the
        // language of the page and for its menu item (the links of the forum depend on it).
        $minutes = (int) $this->params->get('cache', 15);
        $cache   = null;
        $key     = '';

        if ($minutes > 0 && (int) $app->get('caching', 0) > 0 && $app->getIdentity()->guest) {
            $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', [
                'defaultgroup' => 'plg_content_kunenaembed',
                'lifetime'     => $minutes,
                'caching'      => true,
            ]);
            $key = md5(json_encode([
                $type,
                $options,
                $app->getLanguage()->getTag(),
                $app->getInput()->getInt('Itemid'),
                Uri::root(),
            ]));

            $html = $cache->get($key);

            if (\is_string($html)) {
                $this->loadStyle($html);

                return $html;
            }
        }

        try {
            $html = $type === 'topic' ? $this->renderTopic(...$options) : $this->renderLatest(...$options);
        } catch (Throwable $e) {
            // A forum which fails shows nothing in the article rather than an error page.
            $html = '';
        }

        if ($cache) {
            $cache->store($html, $key);
        }

        $this->loadStyle($html);

        return $html;
    }

    /**
     * The options of {kunena topic=...}: null without a topic id.
     *
     * @return  array{topic: int, posts: int, length: int}|null
     */
    private function topicOptions(array $attributes): ?array
    {
        $id = (int) ($attributes['topic'] ?? 0);

        if ($id < 1) {
            return null;
        }

        return [
            'topic'  => $id,
            'posts'  => min(self::MAX_POSTS, max(0, (int) ($attributes['posts'] ?? $this->params->get('posts', 0)))),
            'length' => max(0, (int) ($attributes['length'] ?? $this->params->get('length', 0))),
        ];
    }

    /**
     * The options of {kunena latest ...}: null when categories are given but none is an id.
     *
     * @return  array{categories: int[], subcategories: bool, limit: int, order: string}|null
     */
    private function latestOptions(array $attributes): ?array
    {
        $categories = [];

        foreach (explode(',', $attributes['category'] ?? $attributes['categories'] ?? '') as $id) {
            if ((int) $id > 0) {
                $categories[(int) $id] = (int) $id;
            }
        }

        if (!$categories && trim($attributes['category'] ?? $attributes['categories'] ?? '') !== '') {
            return null;
        }

        $subcategories = $attributes['subcategories'] ?? $this->params->get('subcategories', 1);
        $order         = strtolower($attributes['order'] ?? (string) $this->params->get('order', 'active'));

        return [
            'categories'    => array_values($categories),
            'subcategories' => !\in_array(strtolower((string) $subcategories), ['0', 'no', 'false', 'off'], true),
            'limit'         => min(self::MAX_LIMIT, max(1, (int) ($attributes['limit'] ?? $this->params->get('limit', 5)))),
            'order'         => $order === 'new' ? 'new' : 'active',
        ];
    }

    /**
     * A topic with its first post and its last replies, if the visitor may read it.
     */
    private function renderTopic(int $topic, int $posts, int $length): string
    {
        $topic = KunenaTopicHelper::get($topic);

        // The shadow of a moved topic stands for the topic in its new category.
        if ($topic->exists() && $topic->moved_id) {
            $topic = KunenaTopicHelper::get((int) $topic->moved_id);
        }

        if (!$topic->exists() || $topic->moved_id || !$topic->isAuthorised('read')) {
            return '';
        }

        $first = KunenaMessageHelper::get((int) $topic->first_post_id);

        if (!$first->exists() || !$first->isAuthorised('read')) {
            return '';
        }

        $replies = [];

        if ($posts > 0 && $topic->getReplies() > 0) {
            // The newest replies first, one more in case the first post is among them; shown oldest first.
            foreach (KunenaMessageHelper::getMessagesByTopic($topic, 0, $posts + 1, 'DESC') as $message) {
                if ((int) $message->id !== (int) $first->id && $message->isAuthorised('read') && \count($replies) < $posts) {
                    $replies[] = $this->post($message, $length);
                }
            }

            $replies = array_reverse($replies);
        }

        $category = $topic->getCategory();

        return $this->layout('topic', [
            'subject'  => (string) $topic->displayField('subject'),
            'url'      => (string) $topic->getUrl($category, true),
            'category' => (string) $category->displayField('name'),
            'catUrl'   => (string) $category->getUrl(null, true),
            'replies'  => $topic->getReplies(),
            'locked'   => (bool) $topic->locked,
            'first'    => $this->post($first, $length),
            'posts'    => $replies,
        ]);
    }

    /**
     * The latest topics of categories (with their subcategories) which the visitor may read.
     *
     * @param   int[]  $categories  Category ids, none for every category.
     */
    private function renderLatest(array $categories, bool $subcategories, int $limit, string $order): string
    {
        $ids = $categories;

        if ($ids && $subcategories) {
            foreach (KunenaCategoryHelper::getChildren($ids, 100) as $id => $child) {
                $ids[] = (int) $id;
            }

            $ids = array_values(array_unique($ids));
        }

        // getLatestTopics() keeps the categories the visitor may read, and in those the topics they may see.
        $field      = $order === 'new' ? 'first' : 'last';
        [, $topics] = KunenaTopicHelper::getLatestTopics($ids ?: false, 0, $limit, ['orderby' => 'tt.' . $field . '_post_time DESC']);

        $items = [];

        /** @var KunenaTopic $topic */
        foreach ($topics as $topic) {
            if (!$topic->isAuthorised('read')) {
                continue;
            }

            $author   = $field === 'first' ? $topic->getFirstPostAuthor() : $topic->getLastPostAuthor();
            $time     = (int) ($field === 'first' ? $topic->first_post_time : $topic->last_post_time);
            $category = $topic->getCategory();
            $items[]  = [
                'subject'  => (string) $topic->displayField('subject'),
                'url'      => (string) $topic->getUrl($category, true, $field === 'first' ? null : 'last'),
                'category' => (string) $category->displayField('name'),
                'author'   => $author->getName(),
                'date'     => $this->date($time),
                'iso'      => Factory::getDate($time)->toISO8601(),
                'replies'  => $topic->getReplies(),
            ];
        }

        if (!$items) {
            return '';
        }

        // One category asked: the list is named after it and links to it, if the visitor may read it.
        $heading = Text::_('PLG_CONTENT_KUNENAEMBED_LATEST');
        $more    = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=replies');

        if (\count($categories) === 1) {
            $category = KunenaCategoryHelper::get($categories[0]);

            if ($category->exists() && $category->isAuthorised('read')) {
                $heading = Text::sprintf('PLG_CONTENT_KUNENAEMBED_LATEST_IN', $category->displayField('name'));
                $more    = (string) $category->getUrl(null, true);
            }
        }

        return $this->layout('latest', [
            'heading'      => $heading,
            'more'         => $more,
            'order'        => $field === 'first' ? 'new' : 'active',
            'showCategory' => \count($categories) !== 1 || $subcategories,
            'items'        => $items,
        ]);
    }

    /**
     * The data of a post for the layout.
     */
    private function post(KunenaMessage $message, int $length): array
    {
        $time = (int) $message->time;

        return [
            'id'      => (int) $message->id,
            'author'  => $message->getAuthor()->getName(),
            'date'    => $this->date($time),
            'iso'     => Factory::getDate($time)->toISO8601(),
            'message' => (string) KunenaParser::parseBBCode((string) $message->message, $message, $length),
        ];
    }

    /**
     * A date in the time zone of the visitor (no "2 hours ago": the block may be cached).
     */
    private function date(int $time): string
    {
        return HTMLHelper::_('date', Factory::getDate($time)->toSql(), Text::_('DATE_FORMAT_LC3'));
    }

    /**
     * A layout of tmpl/, which a template may override (html/plg_content_kunenaembed/<layout>.php).
     */
    private function layout(string $layout, array $displayData): string
    {
        $path = PluginHelper::getLayoutPath('content', 'kunenaembed', $layout);

        ob_start();
        (static function (string $path, array $displayData): void {
            include $path;
        })($path, $displayData);

        return (string) ob_get_clean();
    }

    private function loadStyle(string $html): void
    {
        if ($html === '') {
            return;
        }

        $this->getApplication()->getDocument()->getWebAssetManager()
            ->registerAndUseStyle('plg_content_kunenaembed', 'plugins/content/kunenaembed/media/kunenaembed.css');
    }
}
