<?php

/**
 * @package     Kunena.plg_system_kunenadocs
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\System\Kunenadocs\Extension;

use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\Component\Finder\Administrator\Indexer\Helper;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;

\defined('_JEXEC') or die;

/**
 * Suggests the help pages of the site while a new topic is written in the chosen categories of the forum.
 *
 * On the form of a new topic (Kunena, view=topic, layout=create) it adds a script which sends the subject, as it is
 * typed, to com_ajax (onAjaxKunenadocs). The answer comes from the Smart Search index: the words of the subject are
 * looked up in its terms, and only the pages of the chosen content types (by default Documentation, else Article)
 * which the visitor may see are ranked. Nothing of the subject is stored.
 */
final class Kunenadocs extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /** The content types of Smart Search which are searched when none is chosen: the first one which exists. */
    private const DEFAULT_TYPES = ['type/documentation', 'type/article'];

    /** The longest subject which is searched, in characters. */
    private const MAX_QUERY = 120;

    /** The most words of a subject which are looked up. */
    private const MAX_WORDS = 8;

    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterDispatch'  => 'onAfterDispatch',
            'onAjaxKunenadocs' => 'onAjaxKunenadocs',
        ];
    }

    /**
     * The script and the strings of the suggestions, on the form of a new topic only.
     */
    public function onAfterDispatch(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $input = $app->getInput();

        if (
            $input->getCmd('option') !== 'com_kunena'
            || $input->getCmd('view') !== 'topic'
            || $input->getCmd('layout') !== 'create'
            || $input->getCmd('format', 'html') !== 'html'
        ) {
            return;
        }

        $document = $app->getDocument();

        if (!$document || $document->getType() !== 'html') {
            return;
        }

        $categories = $this->categories();

        if (!$categories) {
            return;
        }

        $document->addScriptOptions('plg_system_kunenadocs', [
            'url'        => Route::_('index.php?option=com_ajax&group=system&plugin=kunenadocs&format=json', false),
            'categories' => $categories,
            'heading'    => Text::_('PLG_SYSTEM_KUNENADOCS_HEADING'),
            'dismiss'    => Text::_('PLG_SYSTEM_KUNENADOCS_DISMISS'),
            'newTab'     => Text::_('PLG_SYSTEM_KUNENADOCS_NEW_TAB'),
            'found1'     => Text::_('PLG_SYSTEM_KUNENADOCS_FOUND_1'),
            'foundN'     => Text::_('PLG_SYSTEM_KUNENADOCS_FOUND_N'),
        ]);

        $wa = $document->getWebAssetManager();
        $wa->registerAndUseStyle('plg_system_kunenadocs.suggest', 'plugins/system/kunenadocs/media/suggest.css');
        $wa->registerAndUseScript('plg_system_kunenadocs.suggest', 'plugins/system/kunenadocs/media/suggest.js', [], ['defer' => true]);
    }

    /**
     * The help pages which match a subject: index.php?option=com_ajax&group=system&plugin=kunenadocs
     * &format=json&q=... The answer is {"pages": [{"title", "summary", "url"}]}, an empty list when nothing matches.
     */
    public function onAjaxKunenadocs(AjaxEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            $event->addResult(['pages' => []]);

            return;
        }

        $query = (string) $app->getInput()->getString('q', '');
        $query = trim(preg_replace('/\s+/u', ' ', strip_tags($query)));
        $query = mb_substr($query, 0, self::MAX_QUERY);

        $event->addResult(['pages' => mb_strlen($query) >= 3 ? $this->search($query) : []]);
    }

    /**
     * The categories of the forum where the suggestions are shown: those of the options with their subcategories, else
     * every category of the forum.
     *
     * @return  int[]
     */
    private function categories(): array
    {
        $chosen = $this->params->get('categories', []);

        if (\is_string($chosen)) {
            $chosen = explode(',', $chosen);
        }

        $chosen = array_values(array_unique(array_filter(array_map('intval', (array) $chosen), static fn ($id) => $id > 0)));
        $db     = $this->getDatabase();
        $rows   = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['id', 'parentid']))
                ->from($db->quoteName('#__kunena_categories'))
                ->where($db->quoteName('published') . ' = 1')
        )->loadObjectList();

        $children  = [];
        $published = [];

        foreach ($rows as $row) {
            $children[(int) $row->parentid][] = (int) $row->id;
            $published[(int) $row->id]        = true;
        }

        // A new subcategory of a chosen category is included without a new choice; a chosen category which was
        // deleted or unpublished since is left out.
        $found = [];
        $todo  = $chosen ?: ($children[0] ?? []);

        while ($todo) {
            $id = array_shift($todo);

            if (isset($published[$id]) && !isset($found[$id])) {
                $found[$id] = $id;
                $todo       = array_merge($todo, $children[$id] ?? []);
            }
        }

        return array_values($found);
    }

    /**
     * The best help pages for the words of a subject.
     *
     * @return  array[]
     */
    private function search(string $text): array
    {
        $db    = $this->getDatabase();
        $nodes = $this->typeNodes();

        if (!$nodes) {
            return [];
        }

        // The words of the subject, as Smart Search indexed them, without the common ones ("the", "how") and the
        // single letters. The last word may still be typed: it also matches the longer words it begins.
        // The common words of the language of the page: the index of the site is in the language "*", which has none.
        $words  = [];
        $common = Helper::getPrimaryLanguage($this->getApplication()->getLanguage()->getTag());

        foreach (Helper::tokenize(mb_strtolower($text), '*') as $token) {
            if (!$token->phrase && !$token->common && mb_strlen($token->term) >= 2 && !Helper::isCommon($token->term, $common)) {
                $words[$token->term] = $token->stem;
            }
        }

        $words = \array_slice($words, 0, self::MAX_WORDS, true);

        if (!$words) {
            return [];
        }

        $last  = array_key_last($words);
        $terms = [];

        foreach ($words as $word => $stem) {
            $query = $db->createQuery()
                ->select($db->quoteName('term_id'))
                ->from($db->quoteName('#__finder_terms'))
                ->where($db->quoteName('phrase') . ' = 0');

            $match = [$db->quoteName('term') . ' = ' . $db->quote($word)];

            if ($stem !== '' && $stem !== $word) {
                $match[] = $db->quoteName('stem') . ' = ' . $db->quote($stem);
            }

            if ($word === $last && mb_strlen($word) >= 4) {
                $match[] = $db->quoteName('term') . ' LIKE ' . $db->quote($db->escape($word, true) . '%', false);
            }

            $query->extendWhere('AND', $match, 'OR')
                ->order($db->quoteName('links') . ' DESC');

            foreach ($db->setQuery($query, 0, 20)->loadColumn() as $termId) {
                $terms[(int) $termId] ??= $word;
            }
        }

        if (!$terms) {
            return [];
        }

        $app    = $this->getApplication();
        $levels = array_map('intval', $app->getIdentity()->getAuthorisedViewLevels());
        $now    = Factory::getDate()->toSql();
        $null   = $db->getNullDate();

        // The weights of those words in the help pages which the visitor may see.
        $query = $db->createQuery()
            ->select($db->quoteName(['lt.link_id', 'lt.term_id', 'lt.weight']))
            ->from($db->quoteName('#__finder_links_terms', 'lt'))
            ->join('INNER', $db->quoteName('#__finder_links', 'l'), $db->quoteName('l.link_id') . ' = ' . $db->quoteName('lt.link_id'))
            ->join('INNER', $db->quoteName('#__finder_taxonomy_map', 'm'), $db->quoteName('m.link_id') . ' = ' . $db->quoteName('l.link_id'))
            ->whereIn($db->quoteName('m.node_id'), $nodes)
            ->whereIn($db->quoteName('lt.term_id'), array_keys($terms))
            ->where($db->quoteName('l.state') . ' = 1')
            ->where($db->quoteName('l.published') . ' = 1')
            ->whereIn($db->quoteName('l.access'), $levels ?: [1])
            ->whereIn($db->quoteName('l.language'), ['*', $app->getLanguage()->getTag()], ParameterType::STRING)
            ->where('(' . $db->quoteName('l.publish_start_date') . ' IS NULL OR ' . $db->quoteName('l.publish_start_date') . ' <= :now1 OR ' . $db->quoteName('l.publish_start_date') . ' = :null1)')
            ->where('(' . $db->quoteName('l.publish_end_date') . ' IS NULL OR ' . $db->quoteName('l.publish_end_date') . ' >= :now2 OR ' . $db->quoteName('l.publish_end_date') . ' = :null2)')
            ->bind([':now1', ':now2'], $now)
            ->bind([':null1', ':null2'], $null);

        $rows = $db->setQuery($query)->loadObjectList();

        if (!$rows) {
            return [];
        }

        // Per page, the best weight of each word of the subject.
        $pages = [];

        foreach ($rows as $row) {
            $word = $terms[(int) $row->term_id];
            $link = (int) $row->link_id;

            $pages[$link][$word] = max($pages[$link][$word] ?? 0, (float) $row->weight);
        }

        // A word which most pages contain ("kunena", "forum") tells nothing: only the rarer words rank the pages.
        $total     = $this->pageCount($nodes, $levels);
        $frequency = [];

        foreach ($pages as $found) {
            foreach (array_keys($found) as $word) {
                $frequency[$word] = ($frequency[$word] ?? 0) + 1;
            }
        }

        $useful = array_filter($frequency, static fn ($count) => $count <= max(3, $total * 0.4));

        if (!$useful) {
            return [];
        }

        // A page matches with at least half of the useful words of the subject.
        $needed = (int) ceil(\count($useful) / 2);
        $pages  = array_filter($pages, static fn ($found) => \count(array_intersect_key($found, $useful)) >= $needed);

        if (!$pages) {
            return [];
        }

        // The rarer a word, the more it counts; a word of the title of a page counts more than one of its text (a long
        // page contains many words, its title tells what it is about).
        $titles = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['link_id', 'title']))
                ->from($db->quoteName('#__finder_links'))
                ->whereIn($db->quoteName('link_id'), array_keys($pages))
        )->loadAssocList('link_id', 'title');

        $scores = [];

        foreach ($pages as $link => $found) {
            $title = ' ' . implode(' ', array_map(static fn ($token) => $token->term, Helper::tokenize(mb_strtolower((string) ($titles[$link] ?? '')), '*'))) . ' ';
            $score = 0.0;

            foreach (array_intersect_key($found, $useful) as $word => $weight) {
                $rarity = log(($total + 1) / $useful[$word]);
                $score += $rarity * ($weight + (str_contains($title, ' ' . $word) ? 4 : 0));
            }

            $scores[$link] = $score;
        }

        arsort($scores);

        $limit = max(1, min(5, (int) $this->params->get('results', 3)));
        $ids   = \array_slice(array_keys($scores), 0, $limit);

        if (!$ids) {
            return [];
        }

        $links = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['link_id', 'route', 'title', 'description']))
                ->from($db->quoteName('#__finder_links'))
                ->whereIn($db->quoteName('link_id'), $ids)
        )->loadObjectList('link_id');

        $result = [];

        foreach ($ids as $id) {
            if (!isset($links[$id])) {
                continue;
            }

            $summary = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $links[$id]->description), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

            // The data is text: the script puts it in the page with textContent.
            $result[] = [
                'title'   => html_entity_decode(strip_tags((string) $links[$id]->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'summary' => mb_strimwidth($summary, 0, 180, '…'),
                'url'     => Route::_((string) $links[$id]->route, false, Route::TLS_IGNORE, true),
            ];
        }

        return $result;
    }

    /**
     * The nodes of the taxonomy "Type" of Smart Search which are searched: those of the options, else the first of
     * DEFAULT_TYPES which exists. Empty when none is published.
     *
     * @return  int[]
     */
    private function typeNodes(): array
    {
        $db     = $this->getDatabase();
        $chosen = $this->params->get('types', []);

        if (\is_string($chosen)) {
            $chosen = explode(',', $chosen);
        }

        $chosen = array_values(array_unique(array_filter(array_map('intval', (array) $chosen), static fn ($id) => $id > 0)));
        $query  = $db->createQuery()
            ->select($db->quoteName(['id', 'path']))
            ->from($db->quoteName('#__finder_taxonomy'))
            ->where($db->quoteName('state') . ' = 1');

        if ($chosen) {
            // Only nodes of the branch "Type": an id of another branch (a category, a language) is ignored.
            $query->whereIn($db->quoteName('id'), $chosen)
                ->where($db->quoteName('path') . ' LIKE ' . $db->quote('type/%'));

            return array_map('intval', $db->setQuery($query)->loadColumn());
        }

        $paths = $db->setQuery($query->whereIn($db->quoteName('path'), self::DEFAULT_TYPES, ParameterType::STRING))->loadAssocList('path', 'id');

        foreach (self::DEFAULT_TYPES as $path) {
            if (isset($paths[$path])) {
                return [(int) $paths[$path]];
            }
        }

        return [];
    }

    /**
     * The number of help pages which the visitor may see.
     *
     * @param   int[]  $nodes   The searched nodes of the taxonomy "Type".
     * @param   int[]  $levels  The view levels of the visitor.
     */
    private function pageCount(array $nodes, array $levels): int
    {
        $db = $this->getDatabase();

        return (int) $db->setQuery(
            $db->createQuery()
                ->select('COUNT(DISTINCT ' . $db->quoteName('l.link_id') . ')')
                ->from($db->quoteName('#__finder_links', 'l'))
                ->join('INNER', $db->quoteName('#__finder_taxonomy_map', 'm'), $db->quoteName('m.link_id') . ' = ' . $db->quoteName('l.link_id'))
                ->whereIn($db->quoteName('m.node_id'), $nodes)
                ->where($db->quoteName('l.state') . ' = 1')
                ->where($db->quoteName('l.published') . ' = 1')
                ->whereIn($db->quoteName('l.access'), $levels ?: [1])
        )->loadResult();
    }
}
