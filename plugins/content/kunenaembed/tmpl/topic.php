<?php

/**
 * @package     Kunena.plg_content_kunenaembed
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 *
 * A topic of the forum in an article: {kunena topic=123}. The subject, the category and the posts are HTML of Kunena
 * (escaped, the posts rendered by its BBCode); the names are escaped by Kunena too.
 *
 * @var  array  $displayData  subject, url, category, catUrl, replies, locked, first (a post), posts (posts):
 *                            a post is id, author, date, iso and message.
 */

use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

$first   = $displayData['first'];
$replies = (int) $displayData['replies'];
$url     = htmlspecialchars($displayData['url'], ENT_QUOTES, 'UTF-8');
?>
<article class="kembed kembed-topic card mb-3">
	<header class="kembed-head card-header">
		<h3 class="kembed-title h5 mb-1">
			<a href="<?php echo $url; ?>"><?php echo $displayData['subject']; ?></a>
			<?php if ($displayData['locked']) : ?>
				<span class="kembed-badge badge text-bg-secondary"><?php echo Text::_('PLG_CONTENT_KUNENAEMBED_LOCKED'); ?></span>
			<?php endif; ?>
		</h3>
		<p class="kembed-meta mb-0">
			<?php echo Text::sprintf('PLG_CONTENT_KUNENAEMBED_STARTED_BY', $first['author']); ?>
			<span aria-hidden="true">&middot;</span>
			<time datetime="<?php echo $first['iso']; ?>"><?php echo $first['date']; ?></time>
			<span aria-hidden="true">&middot;</span>
			<?php echo Text::plural('PLG_CONTENT_KUNENAEMBED_N_REPLIES', $replies); ?>
			<span aria-hidden="true">&middot;</span>
			<a href="<?php echo htmlspecialchars($displayData['catUrl'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo $displayData['category']; ?></a>
		</p>
	</header>
	<div class="kembed-body card-body">
		<div class="kembed-message"><?php echo $first['message']; ?></div>
	</div>
	<?php if ($displayData['posts']) : ?>
		<section class="kembed-replies" aria-label="<?php echo htmlspecialchars(Text::_('PLG_CONTENT_KUNENAEMBED_LAST_REPLIES'), ENT_QUOTES, 'UTF-8'); ?>">
			<p class="kembed-replies-title"><?php echo Text::_('PLG_CONTENT_KUNENAEMBED_LAST_REPLIES'); ?></p>
			<ol class="list-group list-group-flush">
				<?php foreach ($displayData['posts'] as $post) : ?>
					<li class="kembed-reply list-group-item">
						<p class="kembed-meta mb-1">
							<strong class="kembed-author"><?php echo $post['author']; ?></strong>
							<span aria-hidden="true">&middot;</span>
							<time datetime="<?php echo $post['iso']; ?>"><?php echo $post['date']; ?></time>
						</p>
						<div class="kembed-message"><?php echo $post['message']; ?></div>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
	<?php endif; ?>
	<footer class="kembed-foot card-footer">
		<a class="btn btn-sm btn-primary" href="<?php echo $url; ?>"><?php echo Text::_('PLG_CONTENT_KUNENAEMBED_READ'); ?></a>
	</footer>
</article>
