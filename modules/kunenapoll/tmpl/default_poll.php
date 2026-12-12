<?php

/**
 * @package     Kunena.mod_kunenapoll
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * The poll: the form of the vote and the results. Rendered by the module and again by the vote through com_ajax.
 *
 * @var  array  $poll  KunenapollHelper::state()
 */

$prefix  = 'kpoll-' . (int) $poll['module'] . '-' . (int) $poll['topic']->id;
$closed  = $poll['ended'] || $poll['locked'];
$myText  = '';

foreach ($poll['options'] as $option) {
	if ($option['id'] === $poll['myVote']) {
		$myText = $option['text'];
	}
}
?>
<?php if ($poll['canVote']) : ?>
	<form class="kpoll-form" method="post" action="<?php echo $poll['formAction']; ?>" data-ajax="<?php echo htmlspecialchars($poll['ajaxUrl'], ENT_COMPAT, 'UTF-8'); ?>">
		<fieldset>
			<legend class="kpoll-title"><?php echo $poll['title']; ?></legend>
			<?php foreach ($poll['options'] as $option) : ?>
				<div class="form-check">
					<input class="form-check-input" type="radio" name="kpollradio" required
						id="<?php echo $prefix . '-' . $option['id']; ?>" value="<?php echo $option['id']; ?>"
						<?php echo $option['id'] === $poll['myVote'] ? 'checked' : ''; ?>>
					<label class="form-check-label" for="<?php echo $prefix . '-' . $option['id']; ?>"><?php echo $option['text']; ?></label>
				</div>
			<?php endforeach; ?>
		</fieldset>
		<input type="hidden" name="task" value="vote">
		<input type="hidden" name="catid" value="<?php echo (int) $poll['topic']->category_id; ?>">
		<input type="hidden" name="id" value="<?php echo (int) $poll['topic']->id; ?>">
		<input type="hidden" name="module" value="<?php echo (int) $poll['module']; ?>">
		<?php echo HTMLHelper::_('form.token'); ?>
		<button type="submit" class="btn btn-primary btn-sm kpoll-submit">
			<?php echo Text::_($poll['change'] ? 'MOD_KUNENAPOLL_CHANGE_VOTE' : 'MOD_KUNENAPOLL_VOTE'); ?>
		</button>
	</form>
<?php else : ?>
	<p class="kpoll-title"><?php echo $poll['title']; ?></p>
<?php endif; ?>

<?php if ($poll['ended']) : ?>
	<p class="kpoll-note"><?php echo Text::sprintf('MOD_KUNENAPOLL_ENDED', '<time datetime="' . $poll['endIso'] . '">' . $poll['end'] . '</time>'); ?></p>
<?php elseif ($poll['locked']) : ?>
	<p class="kpoll-note"><?php echo Text::_('MOD_KUNENAPOLL_LOCKED'); ?></p>
<?php elseif ($poll['end']) : ?>
	<p class="kpoll-note"><?php echo Text::sprintf('MOD_KUNENAPOLL_RUNS_UNTIL', '<time datetime="' . $poll['endIso'] . '">' . $poll['end'] . '</time>'); ?></p>
<?php endif; ?>

<?php if ($poll['showResults']) : ?>
	<div class="kpoll-results">
		<p class="kpoll-results-heading" id="<?php echo $prefix; ?>-results">
			<?php echo Text::_($closed ? 'MOD_KUNENAPOLL_RESULTS_FINAL' : 'MOD_KUNENAPOLL_RESULTS'); ?>
		</p>
		<ul class="kpoll-result-list" aria-labelledby="<?php echo $prefix; ?>-results">
			<?php foreach ($poll['options'] as $option) :
				$mine = $option['id'] === $poll['myVote'];
				?>
				<li class="kpoll-result<?php echo $mine ? ' kpoll-result-mine' : ''; ?>">
					<span class="kpoll-result-row">
						<span class="kpoll-result-text">
							<?php echo $option['text']; ?>
							<?php if ($mine) : ?>
								<span class="kpoll-mine"><?php echo Text::_('MOD_KUNENAPOLL_YOUR_VOTE'); ?></span>
							<?php endif; ?>
						</span>
						<span class="kpoll-result-value"><?php echo Text::plural('MOD_KUNENAPOLL_N_VOTES_PERCENT', $option['votes'], $option['percent']); ?></span>
					</span>
					<span class="kpoll-bar" aria-hidden="true"><span class="kpoll-bar-fill" style="width: <?php echo $option['percent']; ?>%"></span></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="kpoll-total">
			<?php echo $poll['total']
				? Text::sprintf('MOD_KUNENAPOLL_TOTAL', Text::plural('MOD_KUNENAPOLL_N_VOTES', $poll['total']), Text::plural('MOD_KUNENAPOLL_N_MEMBERS', $poll['voters']))
				: Text::_('MOD_KUNENAPOLL_NO_VOTES'); ?>
		</p>
	</div>
<?php else : ?>
	<p class="kpoll-note"><?php echo Text::_('MOD_KUNENAPOLL_RESULTS_AFTER_VOTE'); ?></p>
<?php endif; ?>

<?php if (!$poll['member'] && !$closed) : ?>
	<p class="kpoll-login">
		<?php echo Text::_('MOD_KUNENAPOLL_GUEST_HINT'); ?>
		<a href="<?php echo htmlspecialchars($poll['loginUrl'], ENT_COMPAT, 'UTF-8', false); ?>"><?php echo Text::_('MOD_KUNENAPOLL_LOG_IN'); ?></a>
	</p>
<?php elseif ($poll['member'] && !$poll['canVote'] && !$poll['myVote'] && !$closed && $poll['reason'] !== '') : ?>
	<p class="kpoll-note"><?php echo htmlspecialchars($poll['reason'], ENT_COMPAT, 'UTF-8'); ?></p>
<?php elseif ($poll['member'] && !$poll['canVote'] && $poll['myVote'] && $myText !== '') : ?>
	<p class="kpoll-note"><?php echo Text::sprintf('MOD_KUNENAPOLL_YOU_VOTED', $myText); ?></p>
<?php endif; ?>
