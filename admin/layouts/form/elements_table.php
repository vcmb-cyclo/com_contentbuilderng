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
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;

/** @var array<string, mixed> $displayData */
/** @var array<int, \stdClass> $elements */
$elements = is_array($displayData['elements'] ?? null) ? $displayData['elements'] : [];
/** @var \Joomla\CMS\Pagination\Pagination|null $pagination */
$pagination = $displayData['pagination'] ?? null;
$ordering = (bool) ($displayData['ordering'] ?? false);
/** @var \stdClass|null $item */
$item = $displayData['item'] ?? null;
$sortLink = $displayData['sortLink'] ?? null;
$textUtilityService = $displayData['textUtilityService'] ?? null;
$isModifiedElementSettings = $displayData['isModifiedElementSettings'] ?? null;
$debugModeEnabled = (bool) ($displayData['debugModeEnabled'] ?? false);
$debugElementNames = (array) ($displayData['debugElementNames'] ?? []);
$hasBfSystemFields = false;
foreach ($elements as $element) {
    if ((int) ($element->reference_id ?? 0) < 0) {
        $hasBfSystemFields = true;
        break;
    }
}
$columnOptions = [
    'id' => Text::_('COM_CONTENTBUILDERNG_ID'),
    'publish' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_PUBLISH'),
    'label' => Text::_('COM_CONTENTBUILDERNG_LABEL'),
    'order-type' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_ORDER_TYPE'),
    'list' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_LIST'),
    'search' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_SEARCH'),
    'link' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_LINK'),
    'detail' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_DETAIL'),
    'edit' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_EDIT'),
    'api' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_API'),
    'export' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_EXPORT'),
    'wordwrap' => Text::_('COM_CONTENTBUILDERNG_LIST_WORDWRAP'),
    'order' => Text::_('COM_CONTENTBUILDERNG_ORDERBY'),
];
if ($debugModeEnabled) {
    $columnOptions = array_slice($columnOptions, 0, 1, true)
        + ['debug-name' => Text::_('COM_CONTENTBUILDERNG_DEBUG_BF_ELEMENT_NAME')]
        + array_slice($columnOptions, 1, null, true);
}
if ($hasBfSystemFields) {
    $labelSplitOffset = $debugModeEnabled ? 5 : 4;
    $columnOptions = array_slice($columnOptions, 0, $labelSplitOffset, true)
        + ['actions' => Text::_('COM_CONTENTBUILDERNG_TOOLBAR_ACTIONS')]
        + array_slice($columnOptions, $labelSplitOffset, null, true);
}
$defaultHiddenColumns = ['order-type', 'wordwrap'];
$visibleColumnCount = count($columnOptions);
$tableColumnCount = $hasBfSystemFields ? 15 : 14;
if ($debugModeEnabled) {
    $tableColumnCount++;
}
// Heading row grouping the columns; each group lists its columns, in table order.
$columnGroups = [
    ['label' => '', 'cols' => array_values(array_filter(['check', 'id', $debugModeEnabled ? 'debug-name' : '', 'publish', 'label', 'order-type', $hasBfSystemFields ? 'actions' : '']))],
    ['label' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_GROUP_DISPLAY'), 'cols' => ['list', 'search', 'link', 'detail']],
    ['label' => Text::_('COM_CONTENTBUILDERNG_ELEMENT_GROUP_INPUT_DATA'), 'cols' => ['edit', 'api', 'export']],
    ['label' => '', 'cols' => ['wordwrap', 'order']],
];
?>
<input type="hidden" name="bf_system_element_id" id="cb_bf_system_element_id" value="" />
<div class="alert alert-info hide-aware-inline-help d-none" role="note">
    <?php echo Text::_('COM_CONTENTBUILDERNG_ELEMENT_COLUMNS_PRIORITY_HELP'); ?>
</div>
<div class="d-flex justify-content-end mb-2 cb-elements-columns-pending">
    <div class="dropdown cb-elements-columns-dropdown">
        <button type="button"
            class="btn btn-primary btn-sm dropdown-toggle"
            id="cb-elements-columns-toggle"
            data-bs-toggle="dropdown"
            data-bs-auto-close="outside"
            data-bs-popper-config='{"strategy":"fixed"}'
            aria-haspopup="true"
            aria-expanded="false">
            <span class="cb-elements-columns-count"><?php echo (int) $visibleColumnCount; ?>/<?php echo (int) $visibleColumnCount; ?> <?php echo Text::_('COM_CONTENTBUILDERNG_COLUMNS'); ?></span>
        </button>
        <div class="dropdown-menu dropdown-menu-end p-2 cb-elements-columns-menu" aria-labelledby="cb-elements-columns-toggle">
            <?php foreach ($columnOptions as $columnKey => $columnLabel) : ?>
                <label class="dropdown-item form-check d-flex align-items-center gap-2 mb-0">
                    <input class="form-check-input mt-0 cb-elements-column-toggle"
                        type="checkbox"
                        value="<?php echo htmlspecialchars($columnKey, ENT_QUOTES, 'UTF-8'); ?>"
                        data-cb-column-toggle="1"
                        <?php echo in_array($columnKey, $defaultHiddenColumns, true) ? '' : 'checked'; ?>>
                    <span><?php echo htmlspecialchars($columnLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                </label>
            <?php endforeach; ?>
            <div class="dropdown-divider my-2"></div>
            <button type="button" class="btn btn-link btn-sm px-2 cb-elements-columns-reset" data-cb-columns-reset="1">
                <?php echo Text::_('COM_CONTENTBUILDERNG_RESET'); ?>
            </button>
        </div>
    </div>
</div>
<div class="table-responsive mb-3 cb-elements-columns-pending">
<table class="table table-striped cb-elements-table" data-cb-elements-ordering="<?php echo $ordering ? '1' : '0'; ?>">
    <thead>
        <tr class="cb-elements-group-row">
            <?php foreach ($columnGroups as $columnGroup) : ?>
                <?php if ($columnGroup['label'] === '') : ?>
                    <td colspan="<?php echo (int) count($columnGroup['cols']); ?>" data-cb-col-group="<?php echo htmlspecialchars(implode(' ', $columnGroup['cols']), ENT_QUOTES, 'UTF-8'); ?>"></td>
                <?php else : ?>
                    <th scope="colgroup" colspan="<?php echo (int) count($columnGroup['cols']); ?>" class="text-center border-bottom" data-cb-col-group="<?php echo htmlspecialchars(implode(' ', $columnGroup['cols']), ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars($columnGroup['label'], ENT_QUOTES, 'UTF-8'); ?>
                    </th>
                <?php endif; ?>
            <?php endforeach; ?>
        </tr>
        <tr>
            <th id="cb-form-view-elements-heading-checkall" width="20" data-cb-col="check">
                <input class="form-check-input" type="checkbox" name="checkall-toggle" value="" onclick="Joomla.checkAll(this);" aria-label="<?php echo htmlspecialchars(Text::_('JGLOBAL_CHECK_ALL'), ENT_QUOTES, 'UTF-8'); ?>">
            </th>
            <th id="cb-form-view-elements-heading-id" width="5" data-cb-col="id">
                <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ID'), 'id') : Text::_('COM_CONTENTBUILDERNG_ID'); ?>
            </th>
            <?php if ($debugModeEnabled) : ?>
                <th id="cb-form-view-elements-heading-debug-name" data-cb-col="debug-name">
                    <span class="editlinktip hasTip"
                        title="<?php echo Text::_('COM_CONTENTBUILDERNG_DEBUG_BF_ELEMENT_NAME_TIP'); ?>">
                        <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_DEBUG_BF_ELEMENT_NAME'), 'reference_id') : Text::_('COM_CONTENTBUILDERNG_DEBUG_BF_ELEMENT_NAME'); ?>
                    </span>
                </th>
            <?php endif; ?>
            <th id="cb-form-view-elements-heading-published" data-cb-col="publish">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_ELEMENT_PUBLISHED_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_PUBLISH'), 'published') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_PUBLISH'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-label" data-cb-col="label">
                <span class="editlinktip hasTip"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_LABEL_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_LABEL'), 'label') : Text::_('COM_CONTENTBUILDERNG_LABEL'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-order-type" data-cb-col="order-type">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_ORDER_TYPE_TIP'), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_ORDER_TYPE'), 'order_type') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_ORDER_TYPE'); ?>
                </span>
            </th>
            <?php if ($hasBfSystemFields) : ?>
                <th id="cb-form-view-elements-heading-actions" width="40" data-cb-col="actions">
                    <span class="cb-elements-heading-label">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_TOOLBAR_ACTIONS'); ?>
                    </span>
                </th>
            <?php endif; ?>
            <th id="cb-form-view-elements-heading-list-include" data-cb-col="list">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_LIST_INCLUDE_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_LIST'), 'list_include') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_LIST'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-search-include" data-cb-col="search">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_SEARCH_INCLUDE_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_SEARCH'), 'search_include') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_SEARCH'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-linkable" data-cb-col="link">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_LINKABLE_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_LINK'), 'linkable') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_LINK'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-detail" data-cb-col="detail">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_DETAIL_INCLUDE_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_DETAIL'), 'detail_include') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_DETAIL'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-editable" data-cb-col="edit">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_EDITABLE_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_EDIT'), 'editable') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_EDIT'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-api-allowed" data-cb-col="api">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_API_ALLOWED_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_API'), 'api_allowed') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_API'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-export-include" data-cb-col="export">
                <span class="editlinktip hasTip cb-elements-heading-label"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_EXPORT_INCLUDE_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_EXPORT'), 'export_include') : Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_EXPORT'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-wordwrap" data-cb-col="wordwrap">
                <span class="editlinktip hasTip"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_LIST_WORDWRAP_TIP'); ?>">
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_LIST_WORDWRAP'), 'wordwrap') : Text::_('COM_CONTENTBUILDERNG_LIST_WORDWRAP'); ?>
                </span>
            </th>
            <th id="cb-form-view-elements-heading-ordering" width="120" class="cb-order-head" data-cb-col="order">
                <?php if (!empty($elements)) : ?>
                    <?php echo is_callable($sortLink) ? $sortLink(Text::_('COM_CONTENTBUILDERNG_ORDERBY'), 'ordering') : Text::_('COM_CONTENTBUILDERNG_ORDERBY'); ?>
                    <?php echo CastHelper::toString(HTMLHelper::_('grid.order', $elements)); ?>
                <?php endif; ?>
            </th>
        </tr>
    </thead>
    <tbody>
        <?php
        $k = 0;
        $n = count($elements);
        for ($i = 0; $i < $n; $i++) {
            $row = $elements[$i];
            $checked = '<input class="form-check-input" type="checkbox" id="cb' . (int) $i . '" name="cid[]" value="' . (int) $row->id . '" onclick="Joomla.isChecked(this.checked);">';
            $published = ContentbuilderngHelper::listPublish('form', $row, $i);
            $listInclude = ContentbuilderngHelper::listIncludeInList('form', $row, $i);
            $searchInclude = ContentbuilderngHelper::listIncludeInSearch('form', $row, $i);
            $linkable = ContentbuilderngHelper::listLinkable('form', $row, $i);
            $detailInclude = ContentbuilderngHelper::listDetailInclude('form', $row, $i);
            $apiAllowed = ContentbuilderngHelper::listApiAllowed('form', $row, $i);
            $exportInclude = ContentbuilderngHelper::listIncludeInExport('form', $row, $i);
            $editable = ContentbuilderngHelper::listEditable('form', $row, $i);
            $isBfSystemField = (int) ($row->reference_id ?? 0) < 0;
            $isPublished = (int) ($row->published ?? 0) === 1;
            $isDetailEnabled = (int) ($row->detail_include ?? 0) === 1;
            $isEditEnabled = (int) ($row->editable ?? 0) === 1;
            $isExportEnabled = (int) ($row->export_include ?? 0) === 1;
            $selectedOrderType = strtoupper(trim((string) ($row->order_type ?? '')));
            $unavailable = '<span class="tbody-icon jgrid cb-view-capability-locked" title="'
                . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_FIELD_UNPUBLISHED_CAPABILITY_DISABLED'), ENT_QUOTES, 'UTF-8')
                . '"><span class="icon-lock" aria-hidden="true"></span></span>';
            $inactive = '<span class="tbody-icon jgrid text-muted cb-view-capability-off" aria-disabled="true" title="'
                . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_FIELD_UNPUBLISHED_CAPABILITY_DISABLED'), ENT_QUOTES, 'UTF-8')
                . '"><span class="icon-unpublish" aria-hidden="true"></span></span>';
            if ($isBfSystemField) {
                $searchInclude = '<span class="text-muted" title="' . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_SEARCH_DISABLED'), ENT_QUOTES, 'UTF-8') . '"><span class="icon-unpublish" aria-hidden="true"></span></span>';
                $editable = '<span class="text-muted" title="' . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_EDIT_DISABLED'), ENT_QUOTES, 'UTF-8') . '"><span class="icon-unpublish" aria-hidden="true"></span></span>';
            }
            $isModifiedElement = is_callable($isModifiedElementSettings) ? (bool) $isModifiedElementSettings($row) : false;
            ?>
            <tr id="cb-row-<?php echo (int) $row->id; ?>" class="<?php echo 'row' . $k; ?>" data-cb-row-id="<?php echo (int) $row->id; ?>">
                <td class="align-top" data-cb-col="check">
                    <?php echo $checked; ?>
                </td>
                <td class="align-top" data-cb-col="id">
                    <?php echo $row->id; ?>
                </td>
                <?php if ($debugModeEnabled) : ?>
                    <td class="align-top" data-cb-col="debug-name">
                        <?php echo htmlspecialchars(CastHelper::toString($debugElementNames[(int) ($row->reference_id ?? 0)] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                    </td>
                <?php endif; ?>
                <td class="align-top" data-cb-col="publish">
                    <?php echo $published; ?>
                </td>
                <td class="align-top" data-cb-col="label">
                    <div class="cb-item-label-cell">
                        <div class="cb-item-label-display"
                            id="itemLabels_<?php echo $row->id ?>"
                            onclick="document.getElementById('itemLabels<?php echo $row->id ?>').style.display='block';this.style.display='none';document.getElementById('itemLabels<?php echo $row->id ?>').focus();">
                            <b>
                                <?php echo htmlspecialchars($row->label ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($isBfSystemField) : ?>
                                    <span class="icon-cog text-muted ms-1"
                                        aria-hidden="true"
                                        title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD'), ENT_QUOTES, 'UTF-8'); ?>"></span>
                                <?php endif; ?>
                            </b>
                        </div>
                        <input class="form-control form-control-sm"
                            onblur="cbHandleItemLabelBlur(this, <?php echo (int) $row->id; ?>);"
                            onkeydown="if (event.key === 'Enter') { event.preventDefault(); this.blur(); }"
                            id="itemLabels<?php echo $row->id ?>" type="text" style="display:none; width: 100%;"
                            name="jform[itemLabels][<?php echo $row->id ?>]"
                            data-cb-last-saved="<?php echo htmlspecialchars($row->label ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                            value="<?php echo htmlspecialchars($row->label ?? '', ENT_QUOTES, 'UTF-8') ?>" />

                    </div>
                </td>
                <td class="align-top" data-cb-col="order-type">
                    <select class="form-select form-select-sm cb-item-order-type-select"
                        id="itemOrderTypes<?php echo (int) $row->id; ?>"
                        name="jform[itemOrderTypes][<?php echo (int) $row->id; ?>]"
                        title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_ORDER_TYPE_TIP'), ENT_QUOTES, 'UTF-8'); ?>"
                        aria-label="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_ELEMENT_HEADING_ORDER_TYPE'), ENT_QUOTES, 'UTF-8'); ?>">
                        <option value=""><?php echo Text::_('COM_CONTENTBUILDERNG_ORDER_TYPE_DEFAULT'); ?></option>
                        <option value="CHAR" <?php echo $selectedOrderType === 'CHAR' ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_ELEMENT_TYPE_TEXT'); ?>
                        </option>
                        <option value="DATETIME" <?php echo $selectedOrderType === 'DATETIME' ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_ORDER_TYPES_DATETIME'); ?>
                        </option>
                        <option value="DATE" <?php echo $selectedOrderType === 'DATE' ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_ORDER_TYPES_DATE'); ?>
                        </option>
                        <option value="TIME" <?php echo $selectedOrderType === 'TIME' ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_ORDER_TYPES_TIME'); ?>
                        </option>
                        <option value="UNSIGNED" <?php echo $selectedOrderType === 'UNSIGNED' ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_ORDER_TYPES_INTEGER'); ?>
                        </option>
                        <option value="DECIMAL" <?php echo $selectedOrderType === 'DECIMAL' ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_ORDER_TYPES_DECIMAL'); ?>
                        </option>
                    </select>
                </td>
                <?php if ($hasBfSystemFields) : ?>
                    <td class="align-top text-center" data-cb-col="actions">
                        <?php if ($isBfSystemField) : ?>
                            <a href="#"
                                id="cb_bf_system_field_delete_<?php echo (int) $row->id; ?>"
                                class="tbody-icon jgrid"
                                title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_BF_SYSTEM_FIELD_DELETE'), ENT_QUOTES, 'UTF-8'); ?>"
                                onclick="document.getElementById('cb_bf_system_element_id').value='<?php echo (int) $row->id; ?>'; Joomla.submitbutton('form.remove_bf_system_field'); return false;">
                                <span class="icon-trash"
                                    style="--border: #dc3545; color: #dc3545; border-color: #dc3545;"
                                    aria-hidden="true"></span>
                            </a>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
                <td class="align-top" data-cb-col="list">
                    <?php echo $listInclude; ?>
                </td>
                <td class="align-top" data-cb-col="search">
                    <?php echo $searchInclude; ?>
                </td>
                <td class="align-top" data-cb-col="link">
                    <?php echo $linkable; ?>
                </td>
                <td class="align-top" data-cb-col="detail" data-cb-published-capability="detail" data-cb-capability-enabled="<?php echo $isDetailEnabled ? '1' : '0'; ?>">
                    <span data-cb-capability-control<?php echo $isPublished ? '' : ' hidden'; ?>><?php echo $detailInclude; ?></span>
                    <span data-cb-capability-lock<?php echo !$isPublished && $isDetailEnabled ? '' : ' hidden'; ?>><?php echo $unavailable; ?></span>
                    <span data-cb-capability-off<?php echo !$isPublished && !$isDetailEnabled ? '' : ' hidden'; ?>><?php echo $inactive; ?></span>
                </td>
                <td class="align-top text-nowrap" data-cb-col="edit"<?php echo $isBfSystemField ? '' : ' data-cb-published-capability="edit" data-cb-capability-enabled="' . ($isEditEnabled ? '1' : '0') . '"'; ?>>
                    <?php if ($isBfSystemField) : ?>
                        <?php echo $editable; ?>
                    <?php else : ?>
                        <span data-cb-capability-control<?php echo $isPublished ? '' : ' hidden'; ?>><?php echo $editable; ?></span>
                        <span data-cb-capability-lock<?php echo !$isPublished && $isEditEnabled ? '' : ' hidden'; ?>><?php echo $unavailable; ?></span>
                        <span data-cb-capability-off<?php echo !$isPublished && !$isEditEnabled ? '' : ' hidden'; ?>><?php echo $inactive; ?></span>
                    <?php endif; ?>
                    <?php
                    if (!($item->edit_by_type ?? false) && (int) ($row->editable ?? 0) === 1) {
                        $typeBadgeClass = $isModifiedElement ? 'is-modified' : 'is-default';
                        $typeBadgeTitle = $isModifiedElement ? ' title="' . htmlspecialchars('Element settings changed from default', ENT_QUOTES, 'UTF-8') . '"' : '';
                        echo '<span class="ms-1" data-cb-edit-type-badge' . ($isPublished ? '' : ' hidden') . '><a class="cb-item-type-badge ' . $typeBadgeClass . '" href="index.php?option=com_contentbuilderng&amp;view=elementoptions&amp;tmpl=component&amp;element_id=' . $row->id . '&amp;id=' . (int) ($item->id ?? 0) . '" data-bs-toggle="modal" data-bs-target="#text-type-modal"' . $typeBadgeTitle . '>' . ($isModifiedElement ? 'Modified' : 'Default') . '</a></span>';
                    }
                    ?>
                </td>
                <td class="align-top" data-cb-col="api">
                    <?php echo $apiAllowed; ?>
                </td>
                <td class="align-top" data-cb-col="export" data-cb-published-capability="export" data-cb-capability-enabled="<?php echo htmlspecialchars($isExportEnabled ? '1' : '0', ENT_QUOTES, 'UTF-8'); ?>">
                    <span data-cb-capability-control<?php echo $isPublished ? '' : ' hidden'; ?>><?php echo $exportInclude; ?></span>
                    <span data-cb-capability-lock<?php echo !$isPublished && $isExportEnabled ? '' : ' hidden'; ?>><?php echo $unavailable; ?></span>
                    <span data-cb-capability-off<?php echo !$isPublished && !$isExportEnabled ? '' : ' hidden'; ?>><?php echo $inactive; ?></span>
                </td>
                <td class="align-top" data-cb-col="wordwrap">
                    <input class="form-control form-control-sm cb-wordwrap-input" type="text" size="4" maxlength="4" inputmode="numeric" pattern="[0-9]{0,4}" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,4);"
                        name="jform[itemWordwrap][<?php echo $row->id ?>]"
                        value="<?php echo htmlspecialchars($row->wordwrap ?? '', ENT_QUOTES, 'UTF-8') ?>" />
                </td>
                <td class="order align-top" data-cb-col="order">
                    <?php
                    $orderUp = '';
                    $orderDown = '';
                    if ($pagination) {
                        $orderUp = (string) $pagination->orderUpIcon($i, true, 'form.orderup', 'Move Up', $ordering);
                        $orderDown = (string) $pagination->orderDownIcon($i, $n, true, 'form.orderdown', 'Move Down', $ordering);
                    }
                    ?>
                    <span class="cb-order-slot">
                        <?php echo $orderUp !== '' ? $orderUp : '<span class="cb-order-placeholder">•</span>'; ?>
                    </span>
                    <span class="cb-order-slot">
                        <?php echo $orderDown !== '' ? $orderDown : '<span class="cb-order-placeholder">•</span>'; ?>
                    </span>
                    <?php $disabled = $ordering ? '' : 'disabled="disabled"'; ?>
                    <button type="button"
                        class="btn btn-sm btn-link p-0 me-1 cb-elements-drag-handle<?php echo $ordering ? '' : ' disabled'; ?>"
                        title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_DRAG_TO_REORDER'), ENT_QUOTES, 'UTF-8'); ?>"
                        aria-label="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_DRAG_TO_REORDER'), ENT_QUOTES, 'UTF-8'); ?>"
                        <?php echo $ordering ? '' : 'disabled="disabled"'; ?>>
                        <span class="fa-solid fa-grip-lines" aria-hidden="true"></span>
                    </button>
                    <input
                        type="text"
                        name="jform[order][<?php echo (int) $row->id; ?>]"
                        size="3"
                        value="<?php echo (int) $row->ordering; ?>"
                        <?php echo $disabled; ?>
                        class="text_area cb-order-input-field" />
                </td>
            </tr>
            <?php
            $k = 1 - $k;
        }
        ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="<?php echo (int) $tableColumnCount; ?>">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php echo $pagination ? $pagination->getPagesCounter() : ''; ?>
                        <span><?php echo Text::_('COM_CONTENTBUILDERNG_DISPLAY_NUM'); ?>&nbsp;</span>
                        <span class="d-inline-block cb-form-elements-pagination">
                            <?php echo $pagination ? $pagination->getLimitBox() : ''; ?>
                        </span>
                    </div>

                    <div class="cb-form-elements-pagination">
                        <?php echo $pagination ? $pagination->getPagesLinks() : ''; ?>
                    </div>
                </div>
            </td>
        </tr>
    </tfoot>
</table>
</div>
