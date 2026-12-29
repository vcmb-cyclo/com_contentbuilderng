<?php

/**
 * @package     BreezingCommerce
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Site\Field;

use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;

\defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

class CategoriesField extends FormField
{
    protected $type = 'Categories';

    #[\Override]
    protected function getDatabase(): DatabaseInterface
    {
        return RuntimeContextHelper::getDatabase();
    }

    #[\Override]
    protected function getInput()
    {
        $options = [];
        $app = RuntimeContextHelper::getApplication();
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select('a.id AS value, a.title AS text, a.level');
        $query->from('#__categories AS a');
        $query->join('LEFT', '`#__categories` AS b ON a.lft > b.lft AND a.rgt < b.rgt');
        $query->where('(a.extension = ' . $db->quote('com_content') . ' OR a.parent_id = 0)');
        $query->where('a.published IN (0,1)');
        $query->group('a.id');
        $query->order('a.lft ASC');

        $db->setQuery($query);

        try {
            $options = $db->loadObjectList();
        } catch (\Exception $e) {
            Logger::exception($e, ['context' => 'categories_field']);
            $app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_ERROR_DATABASE_GENERIC'), 'error');
        }

        for ($i = 0, $n = count($options); $i < $n; $i++) {
            if ($options[$i]->level == 0) {
                $options[$i]->text = Text::_('JGLOBAL_ROOT_PARENT');
            }

            $options[$i]->text = str_repeat('- ', $options[$i]->level) . $options[$i]->text;
        }

        $user = $app->getIdentity();

        foreach ($options as $i => $option) {
            if (!$user?->authorise('core.create', 'com_content.category.' . $option->value)) {
                unset($options[$i]);
            }
        }

        $fieldClass = (string) ($this->element['class'] ?: '');
        $out = '<select style="max-width: 200px;" name="' . $this->name . '" id="' . $this->id . '" class="' . $fieldClass . '">' . "\n";
        $out .= '<option value="-2">' . Text::_('COM_CONTENTBUILDERNG_INHERIT') . '</option>' . "\n";

        foreach ($options as $category) {
            $out .= '<option ' . ($this->value == $category->value ? ' selected="selected"' : '') . 'value="' . $category->value . '">' . htmlspecialchars($category->text, ENT_QUOTES, 'UTF-8') . '</option>' . "\n";
        }

        $out .= '</select>' . "\n";

        return $out;
    }
}
