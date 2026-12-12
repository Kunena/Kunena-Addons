<?php

/**
 * @package     Kunena.mod_kunenapoll
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Kunena\Module\KunenaPoll\Site\Helper\KunenapollHelper;

/**
 * @var  \stdClass                  $module
 * @var  \Joomla\Registry\Registry  $params
 * @var  array                      $settings  KunenapollHelper::settings()
 * @var  array                      $poll      KunenapollHelper::state()
 */

$suffix = htmlspecialchars((string) $params->get('moduleclass_sfx', ''), ENT_COMPAT, 'UTF-8');
?>
<div class="kpoll<?php echo $suffix ? ' ' . $suffix : ''; ?>" data-kpoll>
	<div class="kpoll-body">
		<?php echo KunenapollHelper::render($poll); ?>
	</div>
	<p class="kpoll-status" role="status" aria-live="polite"></p>
	<?php if ($settings['show_link']) : ?>
		<p class="kpoll-topic">
			<a href="<?php echo $poll['topicUrl']; ?>"><?php echo Text::_('MOD_KUNENAPOLL_DISCUSS'); ?></a>
		</p>
	<?php endif; ?>
</div>
