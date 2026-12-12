<?php

/**
 * @package     Kunena.plg_content_kunenaembed
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 *
 * The latest topics of the forum in an article: {kunena latest category=5}. The heading, the subjects, the categories
 * and the names are HTML of Kunena (escaped).
 *
 * @var  array  $displayData  heading, more (url), order (active: by the last post, new: by the first post),
 *                            showCategory, items: subject, url, category, author, date, iso, replies.
 */

use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

$byKey = $displayData['order'] === 'new' ? 'PLG_CONTENT_KUNENAEMBED_STARTED_BY' : 'PLG_CONTENT_KUNENAEMBED_LAST_POST_BY';
?>
<section class="kembed kembed-latest card mb-3">
	<header class="kembed-head card-header">
		<h3 class="kembed-title h6 mb-0"><?php echo $displayData['heading']; ?></h3>
	</header>
	<ul class="list-group list-group-flush">
		<?php foreach ($displayData['items'] as $item) : ?>
			<li class="kembed-item list-group-item">
				<a class="kembed-subject" href="<?php echo htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo $item['subject']; ?></a>
				<p class="kembed-meta mb-0">
					<?php echo Text::sprintf($byKey, $item['author']); ?>
					<span aria-hidden="true">&middot;</span>
					<time datetime="<?php echo $item['iso']; ?>"><?php echo $item['date']; ?></time>
					<span aria-hidden="true">&middot;</span>
					<?php echo Text::plural('PLG_CONTENT_KUNENAEMBED_N_REPLIES', (int) $item['replies']); ?>
					<?php if ($displayData['showCategory']) : ?>
						<span aria-hidden="true">&middot;</span>
						<?php echo $item['category']; ?>
					<?php endif; ?>
				</p>
			</li>
		<?php endforeach; ?>
	</ul>
	<footer class="kembed-foot card-footer">
		<a href="<?php echo htmlspecialchars($displayData['more'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::_('PLG_CONTENT_KUNENAEMBED_MORE'); ?></a>
	</footer>
</section>
