<?php

/**
 * @package     Kunena.mod_kunenapoll
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Module\KunenaPoll\Site\Helper;

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPollHelper as KunenaPolls;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;

\defined('_JEXEC') or die;

/**
 * A poll of the forum: which one is shown, what a visitor sees of it, and the vote.
 *
 * The vote follows the rules of Kunena itself (TopicController::vote()): the form token, KunenaTopic::tryAuthorise
 * ('poll.vote') (read access to the category and the topic, not banned, topic not locked, poll not ended, one vote or the
 * time between two votes of the configuration), then KunenaPoll::saveVote(), a new vote or a changed one.
 *
 * com_ajax calls voteAjax() (index.php?option=com_ajax&module=kunenapoll&method=vote&format=json); without JavaScript the
 * form of the module posts to the vote of Kunena (index.php?option=com_kunena&view=topic&task=vote).
 */
class KunenapollHelper
{
    /** The empty end of a poll which never ends. */
    private const NO_END = ['', '0000-00-00 00:00:00', '1000-01-01 00:00:00'];

    /**
     * The settings of the module.
     *
     * @return  array{source: string, topic_id: int, categories: int[], subcategories: bool, results_first: bool, show_link: bool}
     */
    public static function settings(Registry $params): array
    {
        return [
            'source'        => $params->get('source', 'latest') === 'topic' ? 'topic' : 'latest',
            'topic_id'      => max(0, (int) $params->get('topic_id', 0)),
            'categories'    => array_values(array_filter(array_map('intval', (array) $params->get('categories', [])))),
            'subcategories' => (bool) $params->get('subcategories', 1),
            'results_first' => (bool) $params->get('results_first', 1),
            'show_link'     => (bool) $params->get('show_link', 1),
        ];
    }

    /**
     * The topic of the poll which the module shows: the chosen one, or the newest open poll of the chosen categories, if
     * the visitor may read it.
     *
     * @param   Registry    $params  The settings of the module.
     * @param   KunenaUser  $user    The visitor.
     *
     * @return  KunenaTopic|null
     */
    public static function findTopic(Registry $params, KunenaUser $user): ?KunenaTopic
    {
        if (!KunenaFactory::getConfig()->pollEnabled) {
            return null;
        }

        // The reasons of Kunena are in the language of its site (COM_KUNENA_NO_ACCESS, the bans): loaded before the first
        // check of access, which Kunena keeps for the next ones.
        KunenaFactory::loadLanguage('com_kunena', 'site');

        $settings = self::settings($params);

        if ($settings['source'] === 'topic') {
            $topic = $settings['topic_id'] ? KunenaTopicHelper::get($settings['topic_id']) : null;

            return $topic && self::showable($topic, $user) ? $topic : null;
        }

        $categories = self::readableCategories($settings['categories'], $settings['subcategories']);

        if (!$categories) {
            return null;
        }

        foreach (self::openPollTopicIds($categories, 20) as $id) {
            $topic = KunenaTopicHelper::get($id);

            if (self::showable($topic, $user)) {
                return $topic;
            }
        }

        return null;
    }

    /**
     * Whether a topic has a poll which the visitor may see: a published topic which they may read (KunenaAccess, the
     * categories where the users only see their own topics).
     */
    public static function showable(KunenaTopic $topic, KunenaUser $user): bool
    {
        return $topic->exists() && (int) $topic->poll_id > 0 && (int) $topic->hold === 0 && !$topic->moved_id
            && $topic->getPoll()->exists() && $topic->isAuthorised('read', $user);
    }

    /**
     * The ids of the categories which the visitor may read, among the chosen ones (none chosen: all of them).
     *
     * @return  int[]
     */
    public static function readableCategories(array $chosen, bool $subcategories): array
    {
        $ids = [];

        foreach (KunenaCategoryHelper::getCategories(false, false, 'read') as $category) {
            $id = (int) $category->id;

            if ($chosen && !\in_array($id, $chosen, true)) {
                if (!$subcategories) {
                    continue;
                }

                // Below one of the chosen categories? (A few levels at most; the limit guards against a loop in broken data.)
                $parent = (int) $category->parentid;
                $found  = false;

                for ($level = 0; $parent > 0 && $level < 20 && !$found; $level++) {
                    $found  = \in_array($parent, $chosen, true);
                    $parent = (int) KunenaCategoryHelper::get($parent)->parentid;
                }

                if (!$found) {
                    continue;
                }
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * The topics of the newest open polls in categories: a published topic which is not locked, a poll which has not ended.
     *
     * @return  int[]
     */
    public static function openPollTopicIds(array $categories, int $limit): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $now   = Factory::getDate()->toSql();
        $query = $db->createQuery()
            ->select($db->quoteName('t.id'))
            ->from($db->quoteName('#__kunena_polls', 'p'))
            ->innerJoin(
                $db->quoteName('#__kunena_topics', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('p.threadid')
                . ' AND ' . $db->quoteName('t.poll_id') . ' = ' . $db->quoteName('p.id')
            )
            ->whereIn($db->quoteName('t.category_id'), $categories)
            ->where($db->quoteName('t.hold') . ' = 0')
            ->where($db->quoteName('t.moved_id') . ' = 0')
            ->where($db->quoteName('t.locked') . ' = 0')
            // No end (the empty date of Kunena, 1000-01-01, or the one of older versions), or an end still to come.
            ->where('(' . $db->quoteName('p.polltimetolive') . ' IS NULL OR ' . $db->quoteName('p.polltimetolive') . ' < ' . $db->quote('1001-01-01')
                . ' OR ' . $db->quoteName('p.polltimetolive') . ' > :now)')
            ->order($db->quoteName('p.id') . ' DESC')
            ->bind(':now', $now)
            ->setLimit($limit);
        self::onlyListed($query);

        return array_map('intval', $db->setQuery($query)->loadColumn());
    }

    /**
     * Leaves out the topics which the lists of the forum leave out too: those of another language on a site with several ones, and
     * those of the users whom the visitor ignores.
     *
     * @param   QueryInterface  $query  A query with the topics as "t".
     */
    private static function onlyListed(QueryInterface $query): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        // Kunena 7.1 has neither of them.
        if (class_exists(KunenaUserIgnore::class)) {
            $ignored = KunenaUserIgnore::getIgnored((int) KunenaUserHelper::getMyself()->userid);

            if ($ignored) {
                $query->whereNotIn($db->quoteName('t.first_post_userid'), $ignored);
            }
        }

        if (class_exists(KunenaMultilanguage::class) && KunenaMultilanguage::isEnabled()) {
            $query->whereIn($db->quoteName('t.language'), [KunenaMultilanguage::ALL, KunenaMultilanguage::getCurrent()], ParameterType::STRING);
        }
    }

    /**
     * Whether a poll has ended.
     */
    public static function ended(KunenaTopic $topic): bool
    {
        $poll = $topic->getPoll();
        $end  = (string) $poll->polltimetolive;

        return !\in_array($end, self::NO_END, true) && $poll->getTimeToLive() < Factory::getDate()->toUnix();
    }

    /**
     * What the visitor sees of a poll: its options with their votes, and whether they may vote.
     *
     * @param   KunenaTopic  $topic     The topic of the poll.
     * @param   KunenaUser   $user      The visitor.
     * @param   int          $moduleId  The module (the ids of the fields).
     * @param   bool         $resultsFirst  A member who may vote sees the results before they vote.
     *
     * @return  array
     */
    public static function state(KunenaTopic $topic, KunenaUser $user, int $moduleId = 0, bool $resultsFirst = true): array
    {
        $poll    = $topic->getPoll();
        $config  = KunenaFactory::getConfig();
        $member  = $user->exists() && (int) $user->userid > 0;
        $options = [];
        $total   = 0;

        foreach ($poll->getOptions() as $option) {
            $total += (int) $option->votes;
        }

        foreach ($poll->getOptions() as $option) {
            $votes     = (int) $option->votes;
            $options[] = [
                'id'      => (int) $option->id,
                'text'    => KunenaParser::parseText((string) $option->text),
                'votes'   => $votes,
                'percent' => $total ? (int) round(100 * $votes / $total) : 0,
            ];
        }

        $myVote  = $member ? (int) $poll->getLastVoteId($user) : 0;
        $canVote = false;
        $reason  = '';

        if ($member) {
            // The reasons of Kunena are in the language of its site (COM_KUNENA_NO_ACCESS, the bans).
            KunenaFactory::loadLanguage('com_kunena', 'site');

            // The rules of Kunena: KunenaTopic::authoriseVote() and the access of the category (topic.poll.vote).
            $error   = $topic->tryAuthorise('poll.vote', $user, false);
            $canVote = !$error && !(isset($config->readOnly) && $config->readOnly);
            $reason  = $error ? $error->getMessage() : '';
        }

        $ended = self::ended($topic);
        $end   = \in_array((string) $poll->polltimetolive, self::NO_END, true) ? null : KunenaDate::getInstance($poll->polltimetolive);

        return [
            'module'      => $moduleId,
            'topic'       => $topic,
            'title'       => KunenaParser::parseText((string) $poll->title),
            'options'     => $options,
            'total'       => $total,
            'voters'      => (int) $poll->getUserCount(),
            'ended'       => $ended,
            'locked'      => (bool) $topic->locked,
            'end'         => $end ? $end->toKunena('datetime') : '',
            'endIso'      => $end ? $end->toISO8601() : '',
            'member'      => $member,
            'myVote'      => $myVote,
            'canVote'     => $canVote,
            'change'      => $canVote && $myVote > 0,
            'reason'      => $reason,
            'showResults' => !$canVote || $myVote > 0 || $resultsFirst,
            'formAction'  => KunenaRoute::_('index.php?option=com_kunena&view=topic'),
            'ajaxUrl'     => Route::_('index.php?option=com_ajax&module=kunenapoll&method=vote&format=json', false),
            'loginUrl'    => $member ? '' : self::loginUrl(),
            'topicUrl'    => $topic->getUrl(),
        ];
    }

    /**
     * A vote of a member, by the rules of Kunena (TopicController::vote()). The form token is checked by the caller.
     *
     * @param   int         $topicId   The topic of the poll.
     * @param   int         $optionId  The chosen option.
     * @param   KunenaUser  $user      The member who votes: the user of the request (KunenaPoll::saveVote() checks the
     *                                 access of the user of the request).
     *
     * @return  array{ok: bool, message: string}
     */
    public static function vote(int $topicId, int $optionId, KunenaUser $user): array
    {
        $config = KunenaFactory::getConfig();

        if (isset($config->readOnly) && $config->readOnly) {
            return ['ok' => false, 'message' => Text::_('MOD_KUNENAPOLL_ERROR_READONLY')];
        }

        if (!$user->exists() || (int) $user->userid < 1) {
            return ['ok' => false, 'message' => Text::_('MOD_KUNENAPOLL_ERROR_LOGIN')];
        }

        $topic = KunenaTopicHelper::get($topicId);

        // Only a published topic (Kunena 8.0 checks it in poll.vote too, Kunena 7.1 does not).
        if (!$topic->exists() || !(int) $topic->poll_id || (int) $topic->hold !== 0 || $topic->moved_id) {
            return ['ok' => false, 'message' => Text::_('MOD_KUNENAPOLL_ERROR_NO_POLL')];
        }

        // The reasons of Kunena are in the language of its site (COM_KUNENA_NO_ACCESS, the bans).
        KunenaFactory::loadLanguage('com_kunena', 'site');

        // Read access, not banned, topic not locked, poll not ended, the number of votes and the time between them.
        $error = $topic->tryAuthorise('poll.vote', $user, false);

        if ($error) {
            return ['ok' => false, 'message' => $error->getMessage()];
        }

        $poll = $topic->getPoll();

        if (!isset($poll->getOptions()[$optionId])) {
            return ['ok' => false, 'message' => Text::_('MOD_KUNENAPOLL_ERROR_CHOOSE')];
        }

        try {
            if (!$poll->getMyVotes($user)) {
                $poll->saveVote($optionId, $topic, false, $user);

                return ['ok' => true, 'message' => Text::_('MOD_KUNENAPOLL_VOTED')];
            }

            if (!$config->pollAllowVoteOne) {
                $poll->saveVote($optionId, $topic, true, $user);

                return ['ok' => true, 'message' => Text::_('MOD_KUNENAPOLL_VOTE_CHANGED')];
            }
        } catch (Exception $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => false, 'message' => Text::_('MOD_KUNENAPOLL_ERROR_VOTED')];
    }

    /**
     * The vote through com_ajax: POST index.php?option=com_ajax&module=kunenapoll&method=vote&format=json with the
     * fields of the form of the module (the token, id: the topic, kpollradio: the option, module: the module).
     *
     * @return  array{ok: bool, message: string, html: string}
     */
    public function voteAjax(): array
    {
        $app   = Factory::getApplication();
        $input = $app->getInput();

        $app->getLanguage()->load('mod_kunenapoll', JPATH_SITE . '/modules/mod_kunenapoll')
            || $app->getLanguage()->load('mod_kunenapoll', JPATH_SITE);

        if (!$app->isClient('site') || $input->getMethod() !== 'POST' || !class_exists(KunenaForum::class)
            || !KunenaForum::installed() || !KunenaForum::isCompatible('7.1') || !KunenaForum::enabled()) {
            return ['ok' => false, 'message' => Text::_('MOD_KUNENAPOLL_ERROR_UNAVAILABLE'), 'html' => ''];
        }

        // The form token, as Session::checkToken('post'), without its redirect to the login page when the session is new
        // (the script waits for JSON).
        if (!$input->post->get(Session::getFormToken(), '', 'alnum')) {
            return ['ok' => false, 'message' => Text::_('JINVALID_TOKEN_NOTICE'), 'html' => ''];
        }

        $app->bootComponent('com_kunena');
        KunenaForum::setup();

        $me      = KunenaUserHelper::getMyself();
        $topicId = $input->post->getInt('id', 0);
        $result  = self::vote($topicId, $input->post->getInt('kpollradio', 0), $me);

        // The poll as it is now, with the new votes: new objects (a topic of Kunena keeps the answers of its checks of
        // access, also when it is loaded again, so the vote would still be allowed).
        $topic = new KunenaTopic();
        $topic->load($topicId);
        $html = '';

        if (self::showable($topic, $me)) {
            KunenaPolls::get($topic->poll_id, true);
            $html = self::render(self::state($topic, $me, $input->post->getInt('module', 0), true));
        }

        return $result + ['html' => $html];
    }

    /**
     * The poll in the layout of the module (tmpl/default_poll.php, or its override in the template).
     */
    public static function render(array $poll): string
    {
        ob_start();
        require ModuleHelper::getLayoutPath('mod_kunenapoll', 'default_poll');

        return (string) ob_get_clean();
    }

    /**
     * The login page: the one of the login integration of Kunena (Community Builder...), else the one of Joomla, back to
     * this page afterwards.
     */
    public static function loginUrl(): string
    {
        $url    = html_entity_decode((string) KunenaLogin::getInstance()->getLoginURL(), ENT_COMPAT, 'UTF-8');
        $joomla = Route::_('index.php?option=com_users&view=login', false);

        if ($url !== '' && $url !== $joomla) {
            return $url;
        }

        return Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString()), false);
    }
}
