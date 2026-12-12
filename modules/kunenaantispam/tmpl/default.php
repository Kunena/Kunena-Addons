<?php

/**
 * @package     Kunena.mod_kunenaantispam
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var bool $denied */
/** @var object[]|null $rows */

if ($denied) {
    return;
}

if ($rows === null) {
    echo '<div class="alert alert-info">' . Text::_('MOD_KUNENAANTISPAM_NO_TABLE') . '</div>';

    return;
}

if (!$rows) {
    echo '<div class="alert alert-info">' . Text::_('MOD_KUNENAANTISPAM_EMPTY') . '</div>';

    return;
}

$actions = [
    'held'    => ['MOD_KUNENAANTISPAM_ACTION_HELD', 'text-bg-warning'],
    'refused' => ['MOD_KUNENAANTISPAM_ACTION_REFUSED', 'text-bg-danger'],
    'passed'  => ['MOD_KUNENAANTISPAM_ACTION_PASSED', 'text-bg-secondary'],
];
?>
<table class="table table-sm">
    <caption class="visually-hidden"><?php echo Text::_('MOD_KUNENAANTISPAM_CAPTION'); ?></caption>
    <thead>
        <tr>
            <th scope="col"><?php echo Text::_('MOD_KUNENAANTISPAM_HEADING_POST'); ?></th>
            <th scope="col"><?php echo Text::_('MOD_KUNENAANTISPAM_HEADING_ACTION'); ?></th>
            <th scope="col"><?php echo Text::_('MOD_KUNENAANTISPAM_HEADING_REASONS'); ?></th>
            <th scope="col"><?php echo Text::_('JDATE'); ?></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $row) :
        [$label, $class] = $actions[$row->action] ?? $actions['passed'];
        ?>
        <tr>
            <th scope="row">
                <?php echo htmlspecialchars($row->subject, ENT_QUOTES, 'UTF-8'); ?>
                <div class="small text-body-secondary">
                    <?php if ((int) $row->user_id) : ?>
                        <a href="<?php echo Route::_('index.php?option=com_users&task=user.edit&id=' . (int) $row->user_id); ?>"><?php echo htmlspecialchars($row->username, ENT_QUOTES, 'UTF-8'); ?></a>
                    <?php else : ?>
                        <?php echo Text::sprintf('MOD_KUNENAANTISPAM_GUEST', htmlspecialchars($row->username, ENT_QUOTES, 'UTF-8')); ?>
                    <?php endif; ?>
                    <?php if ($row->ip !== '') : ?>
                        &middot; <?php echo htmlspecialchars($row->ip, ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                </div>
            </th>
            <td>
                <span class="badge <?php echo $class; ?>"><?php echo Text::_($label); ?></span>
                <?php if ((int) $row->flagged) : ?>
                    <span class="badge text-bg-primary" title="<?php echo Text::_('MOD_KUNENAANTISPAM_FLAGGED_DESC'); ?>"><?php echo Text::_('MOD_KUNENAANTISPAM_FLAGGED'); ?></span>
                <?php endif; ?>
            </td>
            <td class="small"><?php echo htmlspecialchars($row->reasons, ENT_QUOTES, 'UTF-8'); ?></td>
            <td class="small text-nowrap"><?php echo HTMLHelper::_('date', $row->created, Text::_('DATE_FORMAT_LC5')); ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<p class="small text-body-secondary mb-0"><?php echo Text::_('MOD_KUNENAANTISPAM_FOOTER'); ?></p>
