<?php

/**
 * Kunena Latest Module
 *
 * @package       Kunena.mod_kunenalatest
 *
 * @Copyright     @kunenacopyright@
 * @license       http://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Module\KunenaLatest\Site;

use Joomla\CMS\Factory;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Helper\ModuleHelper;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Module\KunenaModule;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

defined('_JEXEC') or die();

/**
 * Class ModuleKunenaLatest
 */
class ModuleKunenaLatest extends KunenaModule
{
    /**
     * @var     CMSApplication
     * @since   Kunena 6.0
     */
    public $application = null;
    
    protected function _display(): void
    {
        // A path from the root of Joomla: the asset manager loads it (a path with the base of the site is not found).
        $this->document->getWebAssetManager()->registerAndUseStyle('mod_kunenalatest', 'modules/mod_kunenalatest/tmpl/css/kunenalatest.css');
        $this->application = Factory::getApplication();
        
        // Boot Kunena component for use of Kunena registered function in non com_kunena page
        if (!$this->application->bootComponent('com_kunena')) {
            return;
        }
        
        // Load language files.
        KunenaFactory::loadLanguage('com_kunena.sys', 'admin');
        KunenaFactory::loadLanguage();
        KunenaFactory::loadLanguage('com_kunena.templates');

        // Convert module parameters into topics view parameters
        $categories = $this->params->get('category_id', 0);
        $this->params->set('limitstart', 0);
        $this->params->set('limit', $this->params->get('nbpost', 5));

        // "Hide categories" with "All categories" (the value 0, the default) hides none: the list of the posts was empty.
        if ((int) $this->params->get('sh_category_id_in', 1) === 2) {
            $categories = array_values(array_filter(array_map('intval', (array) $categories), static fn (int $id): bool => $id > 0));
        }

        $this->params->set('topics_categories_klatest', $categories);
        $this->params->set('topics_catselection_klatest', $this->params->get('sh_category_id_in', 1));
        $this->params->set('topics_time', $this->params->get('show_list_time', 168));
        $userid = KunenaUserHelper::get()->userid;

        switch ($this->params->get('choosemodel')) {
            case 'latestposts':
                $userid = 0;
                $layout = 'posts';
                $mode   = 'recent';
                break;
            case 'noreplies':
                $layout = 'default';
                $mode   = 'noreplies';
                break;
            case 'catsubscriptions':
                // TODO
                break;
            case 'subscriptions':
                $userid = -1;
                $layout = 'user';
                $mode   = 'subscriptions';
                break;
            case 'favorites':
                $userid = -1;
                $layout = 'user';
                $mode   = 'favorites';
                break;
            case 'owntopics':
                $layout = 'user';
                $mode   = 'posted';
                break;
            case 'deleted':
                $layout = 'posts';
                $mode   = 'deleted';
                break;
            case 'saidthankyouposts':
                $userid = -1;
                $layout = 'posts';
                $mode   = 'mythanks';
                break;
            case 'gotthankyouposts':
                $userid = -1;
                $layout = 'posts';
                $mode   = 'thankyou';
                break;
            case 'userposts':
                $userid = -1;
                $layout = 'posts';
                $mode   = 'recent';
                break;
            case 'latesttopics':
            default:
                $layout = 'default';
                $mode   = 'recent';
        }

        $this->params->set('modlastestcontext', true);
        $this->params->set('layout', $layout);
        $this->params->set('mode', $mode);
        $this->params->set('userid', $userid);
        $this->params->set('moreuri', "index.php?option=com_kunena&view=topics&layout={$layout}&mode={$mode}" . ($userid ? "&userid={$userid}" : ''));

        // Set template path to module
        $this->params->set('templatepath', dirname(ModuleHelper::getLayoutPath('mod_kunenalatest')));

        // Display topics view
        KunenaForum::display('Topics', $layout, null, $this->params);
    }

    /**
     * Shorten the text of a link. An entity (&amp;) counts as one character and is never cut in the middle, and the dots are only there
     * when something is left out.
     *
     * @param   string $link
     * @param   int    $len
     *
     * @return string
     */
    public static function shortenLink($link, $len)
    {
        $len = (int) $len;

        // No length: the whole text.
        if ($len < 1) {
            return $link;
        }

        return preg_replace('/>((?>&(?:#\d+|#x[\da-f]+|[a-z][a-z\d]*);|[^<]){' . min($len, 1000) . '})[^<]+</iu', '>\1...<', $link) ?? $link;
    }
}
