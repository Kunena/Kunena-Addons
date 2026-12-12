<?php

/**
 * @package     Kunena.mod_kunenahottopics
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * @var  \stdClass                  $module
 * @var  \Joomla\Registry\Registry  $params
 * @var  array                      $settings  HotTopicsHelper::settings()
 * @var  array                      $topics    HotTopicsHelper::getTopics()
 */

$views     = $settings['ordering'] === 'views';
$suffix    = htmlspecialchars((string) $params->get('moduleclass_sfx', ''), ENT_COMPAT, 'UTF-8');
$showCat   = (bool) $params->get('show_category', 1);
$showBars  = (bool) $params->get('show_bars', 1);
$headingId = 'kht-period-' . (int) $module->id;
$max       = $topics ? max(1, max(array_column($topics, 'count'))) : 1;
?>
<div class="kht<?php echo $suffix ? ' ' . $suffix : ''; ?>">
	<p class="kht-period" id="<?php echo $headingId; ?>">
		<?php echo Text::plural($views ? 'MOD_KUNENAHOTTOPICS_PERIOD_VIEWS_N_DAYS' : 'MOD_KUNENAHOTTOPICS_PERIOD_REPLIES_N_DAYS', $settings['days']); ?>
	</p>
	<?php if (!$topics) : ?>
		<p class="kht-empty"><?php echo Text::plural($views ? 'MOD_KUNENAHOTTOPICS_EMPTY_VIEWS_N_DAYS' : 'MOD_KUNENAHOTTOPICS_EMPTY_REPLIES_N_DAYS', $settings['days']); ?></p>
	<?php else : ?>
		<ol class="kht-list" aria-labelledby="<?php echo $headingId; ?>">
			<?php foreach ($topics as $item) :
				$topic    = $item['topic'];
				$category = $topic->getCategory();
				$width    = (int) round(100 * $item['count'] / $max);
				?>
				<li class="kht-item">
					<a class="kht-title" href="<?php echo $topic->getUrl($category); ?>"><?php echo $topic->displayField('subject'); ?></a>
					<span class="kht-meta">
						<span class="kht-count"><?php echo Text::plural($views ? 'MOD_KUNENAHOTTOPICS_N_VIEWS' : 'MOD_KUNENAHOTTOPICS_N_REPLIES', $item['count']); ?></span>
						<?php if ($showCat) : ?>
							<span class="kht-category"><?php echo Text::sprintf('MOD_KUNENAHOTTOPICS_IN_CATEGORY', '<a href="' . $category->getUrl() . '">' . $category->displayField('name') . '</a>'); ?></span>
						<?php endif; ?>
					</span>
					<?php if ($showBars) : ?>
						<span class="kht-bar" aria-hidden="true"><span class="kht-bar-fill" style="width: <?php echo $width; ?>%"></span></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
</div>
