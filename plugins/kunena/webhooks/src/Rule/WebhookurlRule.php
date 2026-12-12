<?php

/**
 * @package     Kunena.plg_kunena_webhooks
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 */

namespace Kunena\Plugin\Kunena\Webhooks\Rule;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\Registry\Registry;
use Kunena\Plugin\Kunena\Webhooks\UrlGuard;
use SimpleXMLElement;

\defined('_JEXEC') or die;

/**
 * The address of a webhook in the options: https, no user or password, no local or private address unless the option
 * "Allow local addresses" is on in the same form.
 */
class WebhookurlRule extends FormRule
{
    public function test(SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $value = trim((string) $value);

        if ($value === '') {
            return !((string) $element['required'] === 'true' || (string) $element['required'] === 'required');
        }

        $data  = Factory::getApplication()->getInput()->post->get('jform', [], 'array');
        $allow = !empty($data['params']['allow_private']);

        return UrlGuard::syntax($value, $allow) === null;
    }
}
