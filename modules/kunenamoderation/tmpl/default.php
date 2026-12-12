<?php

/**
 * @package     Kunena.mod_kunenamoderation
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Module\KunenaModeration\Administrator\Helper\ModerationHelper;

/**
 * @var  \stdClass                  $module
 * @var  \Joomla\Registry\Registry  $params
 * @var  array                      $settings     ModerationHelper::settings()
 * @var  \Kunena\Forum\Libraries\User\KunenaUser  $me
 * @var  array                      $pending      ModerationHelper::pending()
 * @var  bool                       $showReports
 * @var  array                      $reports      ModerationHelper::reports()
 * @var  bool                       $showBans
 * @var  array                      $bans         ModerationHelper::bans()
 * @var  string                     $pendingUrl
 * @var  string                     $bansUrl
 * @var  bool                       $adminKunena  The user may manage Kunena in the administrator.
 */

$id      = 'kmodq-' . (int) $module->id;
$nothing = !$pending['count'] && !$reports['count'] && !$bans['count'];
$e       = static fn (string $text): string => htmlspecialchars($text, ENT_COMPAT, 'UTF-8');
$when    = static function (int $time): string {
	$date = KunenaDate::getInstance($time);

	return '<time datetime="' . $date->toISO8601() . '" title="' . $date->toKunena('datetime') . '">' . $date->toKunena('ago') . '</time>';
};
?>
<div class="kmodq" id="<?php echo $id; ?>">
	<?php if ($nothing) : ?>
		<p class="kmodq-empty mb-0">
			<span class="icon-check text-success" aria-hidden="true"></span>
			<?php echo Text::_('MOD_KUNENAMODERATION_NOTHING'); ?>
		</p>
	<?php endif; ?>

	<?php if ($settings['pending'] && !$nothing) : ?>
		<section class="kmodq-section mb-3" aria-labelledby="<?php echo $id; ?>-pending">
			<h3 class="h6 d-flex align-items-center gap-2" id="<?php echo $id; ?>-pending">
				<?php echo Text::_('MOD_KUNENAMODERATION_PENDING'); ?>
				<span class="badge <?php echo $pending['count'] ? 'bg-warning text-dark' : 'bg-secondary'; ?>"><?php echo (int) $pending['count']; ?></span>
			</h3>
			<?php if (!$pending['count']) : ?>
				<p class="text-body-secondary small mb-0"><?php echo Text::_('MOD_KUNENAMODERATION_PENDING_NONE'); ?></p>
			<?php else : ?>
				<ul class="list-unstyled mb-1">
					<?php foreach ($pending['items'] as $message) : ?>
						<li class="py-1 border-bottom">
							<a href="<?php echo $e(ModerationHelper::messageUrl($message)); ?>" target="_blank" rel="noopener">
								<?php echo $message->displayField('subject'); ?>
								<span class="visually-hidden"><?php echo Text::_('JGLOBAL_OPENS_IN_A_NEW_WINDOW'); ?></span>
							</a>
							<span class="d-block small text-body-secondary">
								<?php echo Text::sprintf('MOD_KUNENAMODERATION_BY_IN', $e($message->getAuthor()->getName((string) $message->name, false)), $message->getCategory()->displayField('name'), $when((int) $message->time)); ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<a class="small" href="<?php echo $e($pendingUrl); ?>" target="_blank" rel="noopener">
					<?php echo Text::_('MOD_KUNENAMODERATION_PENDING_ALL'); ?>
					<span class="visually-hidden"><?php echo Text::_('JGLOBAL_OPENS_IN_A_NEW_WINDOW'); ?></span>
				</a>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ($showReports && !$nothing) : ?>
		<section class="kmodq-section mb-3" aria-labelledby="<?php echo $id; ?>-reports">
			<h3 class="h6 d-flex align-items-center gap-2" id="<?php echo $id; ?>-reports">
				<?php echo Text::_('MOD_KUNENAMODERATION_REPORTS'); ?>
				<span class="badge <?php echo $reports['count'] ? 'bg-danger' : 'bg-secondary'; ?>"><?php echo (int) $reports['count']; ?></span>
			</h3>
			<?php if (!$reports['count']) : ?>
				<p class="text-body-secondary small mb-0"><?php echo Text::_('MOD_KUNENAMODERATION_REPORTS_NONE'); ?></p>
			<?php else : ?>
				<ul class="list-unstyled mb-0">
					<?php foreach ($reports['items'] as $report) :
						$message = $report['message'];
						?>
						<li class="py-1 border-bottom">
							<a href="<?php echo $e(ModerationHelper::topicUrl($report['topic'])); ?>" target="_blank" rel="noopener">
								<?php echo $message->displayField('subject'); ?>
								<span class="visually-hidden"><?php echo Text::_('JGLOBAL_OPENS_IN_A_NEW_WINDOW'); ?></span>
							</a>
							<span class="d-block small text-body-secondary">
								<?php echo Text::plural('MOD_KUNENAMODERATION_N_REPORTS', $report['reports'], $when($report['time'])); ?>
								&middot;
								<a href="<?php echo $e(ModerationHelper::messageUrl($message)); ?>" target="_blank" rel="noopener">
									<?php echo Text::_('MOD_KUNENAMODERATION_REPORTED_POST'); ?>
									<span class="visually-hidden"><?php echo Text::_('JGLOBAL_OPENS_IN_A_NEW_WINDOW'); ?></span>
								</a>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ($showBans && !$nothing) : ?>
		<section class="kmodq-section" aria-labelledby="<?php echo $id; ?>-bans">
			<h3 class="h6 d-flex align-items-center gap-2" id="<?php echo $id; ?>-bans">
				<?php echo Text::plural('MOD_KUNENAMODERATION_BANS_N_DAYS', $settings['ban_days']); ?>
				<span class="badge bg-secondary"><?php echo (int) $bans['count']; ?></span>
			</h3>
			<?php if (!$bans['count']) : ?>
				<p class="text-body-secondary small mb-0"><?php echo Text::plural('MOD_KUNENAMODERATION_BANS_NONE_N_DAYS', $settings['ban_days']); ?></p>
			<?php else : ?>
				<ul class="list-unstyled mb-1">
					<?php foreach ($bans['items'] as $ban) :
						$user    = $ban->getUser();
						$isUser  = (int) $ban->userid > 0;
						$name    = $isUser ? $e($user->getName('', false)) : ($me->isAdmin() ? $e((string) $ban->ip) : Text::_('MOD_KUNENAMODERATION_IP_BAN'));
						$link    = $isUser
							? ($adminKunena
								? Route::_('index.php?option=com_kunena&view=user&layout=edit&userid=' . (int) $ban->userid, false)
								: ModerationHelper::siteUrl('index.php?option=com_kunena&view=user&userid=' . (int) $ban->userid))
							: '';
						$status  = !$ban->isEnabled()
							? Text::_('MOD_KUNENAMODERATION_BAN_ENDED')
							: ($ban->isLifetime() ? Text::_('MOD_KUNENAMODERATION_BAN_LIFETIME') : Text::sprintf('MOD_KUNENAMODERATION_BAN_UNTIL', $ban->getExpirationDate()->toKunena('datetime')));
						?>
						<li class="py-1 border-bottom">
							<?php if ($link) : ?>
								<a href="<?php echo $e($link); ?>"><?php echo $name; ?></a>
							<?php else : ?>
								<?php echo $name; ?>
							<?php endif; ?>
							<span class="d-block small text-body-secondary">
								<?php echo Text::sprintf('MOD_KUNENAMODERATION_BAN_BY', $e($ban->getCreator()->getName('', false)), $when($ban->getCreationDate()->toUnix())); ?>
								&middot; <?php echo $status; ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<a class="small" href="<?php echo $e($bansUrl); ?>"><?php echo Text::_('MOD_KUNENAMODERATION_BANS_ALL'); ?></a>
			<?php endif; ?>
		</section>
	<?php endif; ?>
</div>
