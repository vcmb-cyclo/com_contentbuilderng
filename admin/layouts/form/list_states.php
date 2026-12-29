<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Language\Text;

/** @var array<string, mixed> $displayData */
/** @var \stdClass|null $item */
$item = $displayData['item'] ?? null;
/** @var (callable(mixed...): string)|null $renderCheckbox */
$renderCheckbox = $displayData['renderCheckbox'] ?? null;
/** @var array<string> $listStatesActionPlugins */
$listStatesActionPlugins = is_array($displayData['listStatesActionPlugins'] ?? null) ? $displayData['listStatesActionPlugins'] : [];
$rawListStates = $item->list_states ?? null;
/** @var array<array{id: int|string, title?: string, color?: string, action: string, published: mixed}> $listStates */
$listStates = is_array($rawListStates) ? $rawListStates : [];
?>
<h3 id="cb-form-list-states" class="mb-3"><?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES'); ?></h3>
<p class="text-muted mb-3">
    <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_INTRO'); ?>
</p>
<div class="table-responsive mb-3">
<table id="cb-form-list-states-table" class="table table-striped">
    <thead>
        <tr>
            <th title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_LIST_STATES_PUBLISHED_TIP'), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_PUBLISHED') ?>
            </th>
            <th title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_LIST_STATES_TITLE_TIP'), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_TITLE') ?>
            </th>
            <th title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_LIST_STATES_COLOR_TIP'), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_COLOR') ?>
            </th>
            <th title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_LIST_STATES_ACTION_TIP'), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo Text::_('COM_CONTENTBUILDERNG_ELEMENT_ACTION') ?>
            </th>
        </tr>
    </thead>
    <?php
    foreach ($listStates as $stateIndex => $state) {
        $k = 0;
        $stateRawColor = CastHelper::toString($state['color'] ?? '');
        $previewHex = strtoupper(ltrim(trim($stateRawColor), '#'));
        if (preg_match('/^[0-9A-F]{3}$/', $previewHex)) {
            $previewHex = $previewHex[0] . $previewHex[0]
                . $previewHex[1] . $previewHex[1]
                . $previewHex[2] . $previewHex[2];
        }
        $stateColorStyle = '';
        if (preg_match('/^[0-9A-F]{6}$/', $previewHex)) {
            $red = hexdec(substr($previewHex, 0, 2));
            $green = hexdec(substr($previewHex, 2, 2));
            $blue = hexdec(substr($previewHex, 4, 2));
            $textColor = ((($red * 299) + ($green * 587) + ($blue * 114)) / 1000) >= 160 ? '#000000' : '#FFFFFF';
            $stateColorStyle = 'background-color:#' . $previewHex . ';color:' . $textColor . ';';
        }
        $stateColorInputId = 'list_state_color_' . CastHelper::toInt($state['id']);
        $stateColorPickerId = 'list_state_color_picker_' . CastHelper::toInt($state['id']);
        $stateNativePickerValue = preg_match('/^[0-9A-F]{6}$/', $previewHex) ? '#' . $previewHex : '#FFFFFF';
        ?>
        <tr class="<?php echo 'row' . $k; ?>" data-cb-list-state-row="<?php echo (int) $stateIndex + 1; ?>">
            <td>
                <?php echo is_callable($renderCheckbox) ? $renderCheckbox('jform[list_states][' . $state['id'] . '][published]', 'list_state_published_' . $state['id'], (bool) $state['published']) : ''; ?>
            </td>
            <td>
                <input class="form-control form-control-sm w-100" type="text"
                    name="jform[list_states][<?php echo $state['id']; ?>][title]"
                    value="<?php echo htmlspecialchars($state['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" />
            </td>
            <td>
                <div class="d-flex align-items-center gap-2">
                    <input
                        class="form-control form-control-sm w-100"
                        type="text"
                        id="<?php echo $stateColorInputId; ?>"
                        data-cb-color-text="1"
                        data-cb-color-picker-target="<?php echo $stateColorPickerId; ?>"
                        value="<?php echo htmlspecialchars($stateRawColor, ENT_QUOTES, 'UTF-8'); ?>"
                        style="<?php echo $stateColorStyle; ?>"
                        name="jform[list_states][<?php echo $state['id']; ?>][color]" />
                    <input
                        class="form-control form-control-color form-control-sm"
                        type="color"
                        id="<?php echo $stateColorPickerId; ?>"
                        data-cb-color-picker="1"
                        data-cb-color-target="<?php echo $stateColorInputId; ?>"
                        value="<?php echo $stateNativePickerValue; ?>"
                        title="<?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_COLOR'); ?>"
                        aria-label="<?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_COLOR'); ?>"
                        style="width: 3rem; min-width: 3rem; padding: 0.2rem;" />
                </div>
            </td>
            <td>
                <select class="form-select-sm" name="jform[list_states][<?php echo $state['id']; ?>][action]">
                    <option value=""> -
                        <?php echo Text::_('COM_CONTENTBUILDERNG_NONE'); ?> -
                    </option>
                    <?php foreach ($listStatesActionPlugins as $listStateActionPlugin) : ?>
                        <option value="<?php echo $listStateActionPlugin; ?>" <?php echo $listStateActionPlugin == $state['action'] ? ' selected="selected"' : ''; ?>>
                            <?php echo $listStateActionPlugin; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <?php
        $k = 1 - $k;
    }
    ?>
</table>
</div>
