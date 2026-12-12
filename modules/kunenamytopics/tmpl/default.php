<?php

/**
 * @package     Kunena.mod_kunenamytopics
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Module\KunenaMyTopics\Site\Helper\MyTopicsHelper;

/**
 * @var  \stdClass                                    $module
 * @var  \Joomla\Registry\Registry                    $params
 * @var  array                                        $settings   MyTopicsHelper::settings()
 * @var  bool                                         $guest
 * @var  string                                       $loginUrl   For a guest.
 * @var  bool                                         $readState  The forum keeps the read state.
 * @var  \Kunena\Forum\Libraries\Forum\Topic\KunenaTopic[]  $topics
 */

$suffix = htmlspecialchars((string) $params->get('moduleclass_sfx', ''), ENT_COMPAT, 'UTF-8');
?>
<div class="kmt<?php echo $suffix ? ' ' . $suffix : ''; ?>">
	<?php if ($guest) : ?>
		<p class="kmt-guest">
			<?php echo Text::_('MOD_KUNENAMYTOPICS_GUEST_HINT'); ?>
			<a href="<?php echo htmlspecialchars($loginUrl, ENT_COMPAT, 'UTF-8', false); ?>"><?php echo Text::_('MOD_KUNENAMYTOPICS_LOG_IN'); ?></a>
		</p>
	<?php elseif (!$topics) : ?>
		<p class="kmt-empty">
			<?php echo Text::_($settings['unread_only'] && $readState ? 'MOD_KUNENAMYTOPICS_EMPTY_UNREAD' : 'MOD_KUNENAMYTOPICS_EMPTY_' . strtoupper($settings['source'])); ?>
		</p>
	<?php else : ?>
		<ul class="kmt-list">
			<?php foreach ($topics as $topic) :
				$category = $topic->getCategory();
				$unread   = $readState ? (int) ($topic->unread ?? 0) : 0;
				$date     = KunenaDate::getInstance($topic->last_post_time);
				?>
				<li class="kmt-item<?php echo $unread ? ' kmt-item-unread' : ''; ?>">
					<a class="kmt-title" href="<?php echo $topic->getUrl($category, true, $unread ? 'unread' : 'last'); ?>"><?php echo $topic->displayField('subject'); ?></a>
					<?php if ($unread) : ?>
						<span class="kmt-unread badge rounded-pill"><?php echo Text::plural('MOD_KUNENAMYTOPICS_N_UNREAD', $unread); ?></span>
					<?php endif; ?>
					<span class="kmt-meta">
						<?php echo Text::sprintf(
							'MOD_KUNENAMYTOPICS_LAST_POST',
							'<time datetime="' . $date->toISO8601() . '">' . $date->toKunena('ago') . '</time>',
							'<a href="' . $category->getUrl() . '">' . $category->displayField('name') . '</a>'
						); ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if (!$guest) : ?>
		<p class="kmt-more">
			<a href="<?php echo KunenaRoute::_(MyTopicsHelper::moreUri($settings['source'])); ?>"><?php echo Text::_('MOD_KUNENAMYTOPICS_MORE_' . strtoupper($settings['source'])); ?></a>
		</p>
	<?php endif; ?>
</div>
