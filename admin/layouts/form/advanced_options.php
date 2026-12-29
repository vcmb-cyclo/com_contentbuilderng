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
use CB\Component\Contentbuilderng\Administrator\Field\ListlimitField as ListLimitFieldControl;
use CB\Component\Contentbuilderng\Administrator\Helper\ListLimitHelper;
use Joomla\CMS\Form\Form;

/** @var array<string, mixed> $displayData */
/** @var \stdClass|null $item */
$item = $displayData['item'] ?? null;
/** @var array<int, \stdClass> $elements */
$elements = is_array($displayData['elements'] ?? null) ? $displayData['elements'] : [];
/** @var array<array<string, mixed>> $referencingMenuItems */
$referencingMenuItems = is_array($displayData['referencingMenuItems'] ?? null) ? $displayData['referencingMenuItems'] : [];
/** @var (callable(mixed...): string)|null $renderCheckbox */
$renderCheckbox = $displayData['renderCheckbox'] ?? null;

if (!is_callable($renderCheckbox)) {
    $renderCheckbox = static fn (): string => '';
}

$renderDirectionButtonGroup = static function (string $name, string $id, string $selected): string {
    $selected = strtolower($selected) === 'asc' ? 'asc' : 'desc';

    return '<div class="btn-group btn-group-sm" role="group" aria-label="' . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_INITIAL_SORT_ORDER'), ENT_QUOTES, 'UTF-8') . '">'
        . '<input class="btn-check" type="radio" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" id="' . $id . '_asc" value="asc"' . ($selected === 'asc' ? ' checked="checked"' : '') . ' />'
        . '<label class="btn btn-outline-secondary" for="' . $id . '_asc">' . Text::_('COM_CONTENTBUILDERNG_INITIAL_SORT_ORDER_ASC') . '</label>'
        . '<input class="btn-check" type="radio" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" id="' . $id . '_desc" value="desc"' . ($selected === 'desc' ? ' checked="checked"' : '') . ' />'
        . '<label class="btn btn-outline-secondary" for="' . $id . '_desc">' . Text::_('COM_CONTENTBUILDERNG_INITIAL_SORT_ORDER_DESC') . '</label>'
        . '</div>';
};

$advancedDefaults = [
    'show_id_column' => 1,
    'auto_publish' => 0,
    'select_column' => 1,
    'list_state' => 0,
    'list_state_bulk' => 0,
    'list_publish' => 0,
    'list_language' => 0,
    'list_article' => 0,
    'list_author' => 0,
    'list_last_modification' => 0,
    'metadata' => 0,
    'edit_button' => 0,
    'new_button' => 0,
    'export_xls' => 1,
    'export_id_column' => 1,
    'export_state_column' => 0,
    'export_publish_column' => 0,
    'print_button' => 0,
    'show_back_button' => 1,
    'show_title_breadcrumb' => 1,
    'button_bar_sticky' => 0,
    'use_view_name_as_title' => 0,
    'list_header_sticky' => 0,
    'show_preview_link' => 0,
    'cb_filter_in_title' => 0,
    'cb_prefix_in_title' => 0,
    'show_filter' => 1,
    'show_state_filter' => 0,
    'show_records_per_page' => 1,
    'initial_list_limit' => ListLimitHelper::INHERIT,
    'maximum_records' => ListLimitHelper::ALL,
    'published_only' => 0,
    'allow_external_filter' => 0,
    'filter_exact_match' => 1,
    'initial_sort_order' => '',
    'initial_sort_order2' => '-1',
    'initial_sort_order3' => '-1',
    'initial_order_dir' => 'desc',
    'initial_order_dir2' => 'asc',
    'initial_order_dir3' => 'asc',
    'list_rating' => 0,
    'rating_slots' => '5',
    'cb_show_author' => 1,
    'save_button_title' => '',
    'apply_button_title' => '',
];
?>
<div id="advancedOptions">
    <fieldset id="cb-form-advanced-publish" aria-labelledby="cb-form-advanced-publish-title">
        <legend>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <h3 id="cb-form-advanced-publish-title" class="mb-0">
                    <?php echo Text::_('COM_CONTENTBUILDERNG_PUBLISH'); ?>
                </h3>
                <button
                    type="button"
                    class="btn btn-secondary"
                    id="cb-reset-advanced-options"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_RESET_MENU_OPTIONS_TOOLTIP'); ?>"
                    aria-label="<?php echo Text::_('COM_CONTENTBUILDERNG_RESET_MENU_OPTIONS_TOOLTIP'); ?>"
                    data-defaults="<?php echo htmlspecialchars((string) json_encode($advancedDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>"
                    data-confirm="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_RESET_MENU_OPTIONS_CONFIRM'), ENT_QUOTES, 'UTF-8'); ?>"
                >
                    <span class="fa-solid fa-rotate-left" aria-hidden="true"></span>
                    <?php echo Text::_('COM_CONTENTBUILDERNG_RESET'); ?>
                </button>
            </div>
        </legend>
        <div class="row gx-3 gy-1 mt-0 align-items-stretch mb-3">
            <div class="col-12 col-xl-3 d-flex">
                <div class="border rounded bg-body p-3 d-flex flex-column flex-grow-1">
                    <h4 class="h6 text-body-secondary mb-2">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_RECORD_PUBLISH_OPTIONS'); ?>
                    </h4>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div>
                            <input type="hidden" name="jform[auto_publish]" id="cb-form-advanced-auto-publish-hidden" value="0" />
                            <?php echo $renderCheckbox('jform[auto_publish]', 'auto_publish', (int) ($item->auto_publish ?? 0) === 1); ?>
                            <label class="form-check-label" for="auto_publish">
                                <span class="editlinktip hasTip" title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_AUTO_PUBLISH_TIP'), ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_AUTO_PUBLISH'); ?>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-xl-3 d-flex">
                <div class="border rounded bg-body p-3 d-flex flex-column flex-grow-1">
                    <h4 class="h6 text-body-secondary mb-2">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_DISPLAY_OPTIONS'); ?>
                    </h4>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div>
                            <input type="hidden" name="jform[published_only]" value="0" />
                            <?php echo $renderCheckbox('jform[published_only]', 'published_only', (bool) ($item->published_only ?? false)); ?>
                            <label class="form-check-label" for="published_only">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_PUBLISHED_ONLY_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_PUBLISHED_ONLY'); ?>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </fieldset>

    <fieldset id="cb-form-advanced-show" aria-labelledby="cb-form-advanced-show-title">
        <legend>
            <h3 id="cb-form-advanced-show-title" class="editlinktip hasTip mb-0"
                title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_COLUMNS_TIP'); ?>">
                <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW'); ?>
            </h3>
        </legend>


        <div class="row gx-3 gy-1 mt-0 align-items-stretch">
            <div class="col-12 col-xl-3 d-flex">
                <div class="border rounded bg-body p-3 d-flex flex-column flex-grow-1">
                    <h4 class="h6 text-body-secondary mb-2">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_DATA_OPTIONS'); ?>
                    </h4>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div>
                            <input type="hidden" name="jform[show_id_column]" value="0" />
                            <?php echo $renderCheckbox('jform[show_id_column]', 'show_id_column', (bool) ($item->show_id_column ?? false)); ?>
                            <label class="form-check-label" for="show_id_column">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_ID_COLUMN_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_ID_COLUMN'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[select_column]" value="0" />
                            <?php echo $renderCheckbox('jform[select_column]', 'select_column', (bool) ($item->select_column ?? false)); ?>
                            <label class="form-check-label" for="select_column">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_SELECT_COLUMN_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SELECT_COLUMN'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[list_state]" value="0" />
                            <?php echo $renderCheckbox('jform[list_state]', 'list_state', (bool) ($item->list_state ?? false)); ?>
                            <label class="form-check-label" for="list_state">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_STATE_COLUMN_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_EDIT_STATE'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[list_publish]" value="0" />
                            <?php echo $renderCheckbox('jform[list_publish]', 'list_publish', (bool) ($item->list_publish ?? false)); ?>
                            <label class="form-check-label" for="list_publish">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_PUBLISH_COLUMN_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_PUBLISH'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[list_language]" value="0" />
                            <?php echo $renderCheckbox('jform[list_language]', 'list_language', (bool) ($item->list_language ?? false)); ?>
                            <label class="form-check-label" for="list_language">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_LANGUAGE_COLUMN_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_LANGUAGE'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[list_article]" value="0" />
                            <?php echo $renderCheckbox('jform[list_article]', 'list_article', (bool) ($item->list_article ?? false)); ?>
                            <label class="form-check-label" for="list_article">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_ARTICLE_COLUMN_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_ARTICLE'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[list_author]" value="0" />
                            <?php echo $renderCheckbox('jform[list_author]', 'list_author', (bool) ($item->list_author ?? false)); ?>
                            <label class="form-check-label" for="list_author">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_AUTHOR_COLUMN_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_AUTHOR'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[list_last_modification]" value="0" />
                            <?php echo $renderCheckbox('jform[list_last_modification]', 'list_last_modification', (bool) ($item->list_last_modification ?? false)); ?>
                            <label class="form-check-label" for="list_last_modification">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_LAST_MODIFICATION_COLUMN_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_LAST_MODIFICATION'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[metadata]" value="0" />
                            <?php echo $renderCheckbox('jform[metadata]', 'metadata', (bool) ($item->metadata ?? false)); ?>
                            <label class="form-check-label" for="metadata">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_METADATA_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_METADATA'); ?>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-3 d-flex">
                <div class="border rounded bg-body p-3 d-flex flex-column flex-grow-1">
                    <h4 class="h6 text-body-secondary mb-2">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_BUTTON_OPTIONS'); ?>
                    </h4>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div>
                            <input type="hidden" name="jform[edit_button]" value="0" />
                            <?php echo $renderCheckbox('jform[edit_button]', 'edit_button', (bool) ($item->edit_button ?? false)); ?>
                            <label class="form-check-label" for="edit_button">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_EDIT_BUTTON_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_EDIT'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[new_button]" value="0" />
                            <?php echo $renderCheckbox('jform[new_button]', 'new_button', (bool) ($item->new_button ?? false)); ?>
                            <label class="form-check-label" for="new_button">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_NEW_BUTTON_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_NEW'); ?>
                                </span>
                            </label>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-3 w-100">
                        <div>
                            <input type="hidden" name="jform[export_xls]" value="0" />
                            <?php echo $renderCheckbox('jform[export_xls]', 'export_xls', (bool) ($item->export_xls ?? false)); ?>
                            <label class="form-check-label" for="export_xls">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_XLSEXPORT_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_XLSEXPORT'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[print_button]" value="0" />
                            <?php echo $renderCheckbox('jform[print_button]', 'print_button', (bool) ($item->print_button ?? false)); ?>
                            <label class="form-check-label" for="print_button">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_PRINTBUTTON_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_PRINTBUTTON'); ?>
                                </span>
                            </label>
                        </div>
                        </div>
                        <div class="w-100">
                            <div class="dropdown">
                                <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle"
                                    id="cb-export-system-columns-toggle"
                                    data-bs-toggle="dropdown"
                                    data-bs-auto-close="outside"
                                    aria-expanded="false"
                                    title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_EXPORT_SYSTEM_COLUMNS_DESC'), ENT_QUOTES, 'UTF-8'); ?>">
                                    <span class="fa-solid fa-table-columns me-1" aria-hidden="true"></span>
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_EXPORT_SYSTEM_COLUMNS'); ?>
                                </button>
                                <div class="dropdown-menu p-2" aria-labelledby="cb-export-system-columns-toggle">
                                    <?php
                                    $exportSystemColumns = [
                                        'export_id_column' => 'COM_CONTENTBUILDERNG_EXPORT_SYSTEM_ID',
                                        'export_state_column' => 'COM_CONTENTBUILDERNG_EXPORT_SYSTEM_STATE',
                                        'export_publish_column' => 'COM_CONTENTBUILDERNG_EXPORT_SYSTEM_PUBLISHED',
                                    ];
                                    foreach ($exportSystemColumns as $fieldName => $labelKey) :
                                        ?>
                                        <label class="dropdown-item form-check d-flex align-items-center gap-2 mb-0">
                                            <input type="hidden" name="jform[<?php echo $fieldName; ?>]" value="0" />
                                            <?php echo $renderCheckbox(
                                                'jform[' . $fieldName . ']',
                                                $fieldName,
                                                (bool) ($item->{$fieldName} ?? ($fieldName === 'export_id_column'))
                                            ); ?>
                                            <span><?php echo htmlspecialchars(Text::_($labelKey), ENT_QUOTES, 'UTF-8'); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div>
                            <input type="hidden" id="list_state_bulk_saved" name="jform[list_state_bulk]" value="0" />
                            <?php echo $renderCheckbox('jform[list_state_bulk]', 'list_state_bulk', (bool) ($item->list_state_bulk ?? false)); ?>
                            <label class="form-check-label" for="list_state_bulk">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_STATE_BULK_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_STATE_BULK'); ?>
                                </span>
                            </label>
                            <div id="list_state_bulk_dependency" class="small text-body-secondary" hidden>
                                <?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_SHOW_STATE_BULK_DEPENDENCY'), ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                        <div>
                            <input type="hidden" name="jform[show_back_button]" value="0" />
                            <?php echo $renderCheckbox('jform[show_back_button]', 'show_back_button', (bool) ($item->show_back_button ?? true)); ?>
                            <label class="form-check-label" for="show_back_button">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_BACK_BUTTON_DESC'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_BACK_BUTTON'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[button_bar_sticky]" value="0" />
                            <?php echo $renderCheckbox('jform[button_bar_sticky]', 'button_bar_sticky', (bool) ($item->button_bar_sticky ?? false)); ?>
                            <label class="form-check-label" for="button_bar_sticky">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_BUTTON_BAR_STICKY_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_BUTTON_BAR_STICKY'); ?>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-3 d-flex">
                <div class="border rounded bg-body p-3 d-flex flex-column flex-grow-1">
                    <h4 class="h6 text-body-secondary mb-2">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_DISPLAY_OPTIONS'); ?>
                    </h4>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div>
                            <input type="hidden" name="jform[use_view_name_as_title]" value="0" />
                            <?php echo $renderCheckbox('jform[use_view_name_as_title]', 'use_view_name_as_title', (bool) ($item->use_view_name_as_title ?? false)); ?>
                            <label class="form-check-label" for="use_view_name_as_title">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_USE_VIEW_NAME_AS_TITLE_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_USE_VIEW_NAME_AS_TITLE'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[list_header_sticky]" value="0" />
                            <?php echo $renderCheckbox('jform[list_header_sticky]', 'list_header_sticky', (bool) ($item->list_header_sticky ?? false)); ?>
                            <label class="form-check-label" for="list_header_sticky">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_LIST_HEADER_STICKY_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_HEADER_STICKY'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[show_preview_link]" value="0" />
                            <?php echo $renderCheckbox('jform[show_preview_link]', 'show_preview_link', (bool) ($item->show_preview_link ?? false)); ?>
                            <label class="form-check-label" for="show_preview_link">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_PREVIEW_LINK_TIP'); ?>">
                                    <span class="fa-solid fa-eye" aria-hidden="true"></span>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[show_title_breadcrumb]" value="0" />
                            <?php echo $renderCheckbox('jform[show_title_breadcrumb]', 'show_title_breadcrumb', (bool) ($item->show_title_breadcrumb ?? true)); ?>
                            <label class="form-check-label" for="show_title_breadcrumb">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_TITLE_BREADCRUMB_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_TITLE_BREADCRUMB'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[cb_filter_in_title]" value="0" />
                            <?php echo $renderCheckbox('jform[cb_filter_in_title]', 'cb_filter_in_title', (bool) ($item->cb_filter_in_title ?? false)); ?>
                            <label class="form-check-label" for="cb_filter_in_title">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_FILTER_IN_TITLE_DESC'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_FILTER_IN_TITLE'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[cb_prefix_in_title]" value="0" />
                            <?php echo $renderCheckbox('jform[cb_prefix_in_title]', 'cb_prefix_in_title', (bool) ($item->cb_prefix_in_title ?? false)); ?>
                            <label class="form-check-label" for="cb_prefix_in_title">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_PREFIX_IN_TITLE_DESC'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_PREFIX_IN_TITLE'); ?>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-3 d-flex">
                <div class="border rounded bg-body p-3 d-flex flex-column flex-grow-1">
                    <h4 class="h6 text-body-secondary mb-2">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_FILTERS'); ?>
                    </h4>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div>
                            <input type="hidden" name="jform[show_filter]" value="0" />
                            <?php echo $renderCheckbox('jform[show_filter]', 'show_filter', (bool) ($item->show_filter ?? false)); ?>
                            <label class="form-check-label" for="show_filter">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_FILTER_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_FILTER'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[show_state_filter]" value="0" />
                            <?php echo $renderCheckbox('jform[show_state_filter]', 'show_state_filter', (bool) ($item->show_state_filter ?? false)); ?>
                            <label class="form-check-label" for="show_state_filter">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_STATE_FILTER_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_STATE_FILTER'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[show_records_per_page]" value="0" />
                            <?php echo $renderCheckbox('jform[show_records_per_page]', 'show_records_per_page', (bool) ($item->show_records_per_page ?? false)); ?>
                            <label class="form-check-label" for="show_records_per_page">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_RECORDS_PER_PAGE_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_LIMIT_LABEL'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <label class="form-label mb-1" for="initial_list_limit">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_INITIAL_LIST_LIMIT_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_FIELD_INITIAL_LIST_LIMIT'); ?>
                                </span>
                            </label>
                            <?php
                            $globalListLimit = ListLimitHelper::getGlobalDefault();
                            $storedListLimit = ListLimitHelper::normalizeStoredViewValue(
                                $item->initial_list_limit ?? ListLimitHelper::INHERIT
                            );
                            $listLimitForm = new Form('contentbuilderng-list-limit', ['control' => 'jform']);
                            $listLimitField = new ListLimitFieldControl($listLimitForm);
                            $listLimitField->setup(
                                new SimpleXMLElement(sprintf(
                                    '<field name="initial_list_limit" id="initial_list_limit" type="listlimit" data-cb-list-limit-mode="view" data-cb-list-limit-inherited="%d" filter="integer" />',
                                    $globalListLimit
                                )),
                                $storedListLimit
                            );
                            ?>
                            <?php echo $listLimitField->renderInput(); ?>
                        </div>
                        <div>
                            <label class="form-label mb-1" for="maximum_records">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_MAXIMUM_RECORDS_DESC'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_MAXIMUM_RECORDS'); ?>
                                </span>
                            </label>
                            <?php
                            $maximumRecordsForm = new Form('contentbuilderng-maximum-records', ['control' => 'jform']);
                            $maximumRecordsField = new ListLimitFieldControl($maximumRecordsForm);
                            $maximumRecordsField->setup(
                                new SimpleXMLElement(
                                    '<field name="maximum_records" id="maximum_records" type="listlimit" data-cb-list-limit-mode="global" filter="integer" />'
                                ),
                                max(ListLimitHelper::ALL, (int) ($item->maximum_records ?? ListLimitHelper::ALL))
                            );
                            ?>
                            <?php echo $maximumRecordsField->renderInput(); ?>
                        </div>
                        <div>
                            <input type="hidden" name="jform[allow_external_filter]" value="0" />
                            <?php echo $renderCheckbox('jform[allow_external_filter]', 'allow_external_filter', (bool) ($item->allow_external_filter ?? false)); ?>
                            <label class="form-check-label" for="allow_external_filter">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_ALLOW_EXTERNAL_FILTER_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_ALLOW_EXTERNAL_FILTER'); ?>
                                </span>
                            </label>
                        </div>
                        <div>
                            <input type="hidden" name="jform[filter_exact_match]" value="0" />
                            <?php echo $renderCheckbox('jform[filter_exact_match]', 'filter_exact_match', (bool) ($item->filter_exact_match ?? false)); ?>
                            <label class="form-check-label" for="filter_exact_match">
                                <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_FILTER_EXACT_MATCH_TIP'); ?>">
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_FILTER_EXACT_MATCH'); ?>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </fieldset>

    <hr />

    <div class="row g-3 align-items-stretch">
        <div class="col-12 col-xl-8 d-flex">
            <fieldset id="cb-form-advanced-sorting" class="d-flex flex-column flex-grow-1" aria-labelledby="cb-form-advanced-sorting-title">
                <legend class="mb-2">
                    <h3 id="cb-form-advanced-sorting-title" class="mb-0">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_SORTING'); ?>
                    </h3>
                </legend>
                <div class="border rounded p-2 flex-grow-1">
                    <label for="initial_sort_order">
                        <span class="editlinktip hasTip"
                            title="<?php echo Text::_('COM_CONTENTBUILDERNG_INITIAL_SORT_ORDER_TIP'); ?>"><b>
                                <?php echo Text::_('COM_CONTENTBUILDERNG_INITIAL_SORT_ORDER'); ?>:
                            </b></span>
                    </label>
                    <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                    <select class="form-select form-select-sm" name="jform[initial_sort_order]" id="initial_sort_order" style="width: 20rem; max-width: 100%;">
                        <option value="" <?php echo (($item->initial_sort_order ?? null) === 0 || (string) ($item->initial_sort_order ?? '') === '0') ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_INITIAL_SORT_ORDER_BY_ID'); ?>
                        </option>
                        <?php foreach ($elements as $sortable) : ?>
                            <option value="<?php echo (int) $sortable->reference_id; ?>" <?php echo ($item->initial_sort_order ?? null) == $sortable->reference_id ? ' selected="selected"' : ''; ?>>
                                <?php echo htmlspecialchars($sortable->label ?? '', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php echo $renderDirectionButtonGroup('jform[initial_order_dir]', 'initial_order_dir', (string) ($item->initial_order_dir ?? 'desc')); ?>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                    <select class="form-select form-select-sm" name="jform[initial_sort_order2]" id="initial_sort_order2"
                        style="width: 20rem; max-width: 100%;">
                        <option value="-1">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_NONE'); ?>
                        </option>
                        <option value="0" <?php echo (($item->initial_sort_order2 ?? null) === 0 || (string) ($item->initial_sort_order2 ?? '') === '0') ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_INITIAL_SORT_ORDER_BY_ID'); ?>
                        </option>
                        <?php foreach ($elements as $sortable) : ?>
                            <option value="<?php echo (int) $sortable->reference_id; ?>" <?php echo ($item->initial_sort_order2 ?? null) == $sortable->reference_id ? ' selected="selected"' : ''; ?>>
                                <?php echo htmlspecialchars($sortable->label ?? '', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php echo $renderDirectionButtonGroup('jform[initial_order_dir2]', 'initial_order_dir2', (string) (($item->initial_sort_order2 ?? -1) == -1 ? 'asc' : ($item->initial_order_dir2 ?? 'asc'))); ?>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-1">
                    <select class="form-select form-select-sm" name="jform[initial_sort_order3]" id="initial_sort_order3"
                        style="width: 20rem; max-width: 100%;">
                        <option value="-1">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_NONE'); ?>
                        </option>
                        <option value="0" <?php echo (($item->initial_sort_order3 ?? null) === 0 || (string) ($item->initial_sort_order3 ?? '') === '0') ? ' selected="selected"' : ''; ?>>
                            <?php echo Text::_('COM_CONTENTBUILDERNG_INITIAL_SORT_ORDER_BY_ID'); ?>
                        </option>
                        <?php foreach ($elements as $sortable) : ?>
                            <option value="<?php echo (int) $sortable->reference_id; ?>" <?php echo ($item->initial_sort_order3 ?? null) == $sortable->reference_id ? ' selected="selected"' : ''; ?>>
                                <?php echo htmlspecialchars($sortable->label ?? '', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php echo $renderDirectionButtonGroup('jform[initial_order_dir3]', 'initial_order_dir3', (string) (($item->initial_sort_order3 ?? -1) == -1 ? 'asc' : ($item->initial_order_dir3 ?? 'asc'))); ?>
                    </div>
                </div>
            </fieldset>
        </div>
        <div class="col-12 col-xl-4 d-flex">
            <fieldset id="cb-form-advanced-rating" class="d-flex flex-column flex-grow-1" aria-labelledby="cb-form-advanced-rating-title">
                <legend>
                    <h3 id="cb-form-advanced-rating-title">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_PERM_RATING'); ?>
                    </h3>
                </legend>
                <div class="alert flex-grow-1 mb-0">
                    <input type="hidden" name="jform[list_rating]" value="0" />
                    <?php echo $renderCheckbox('jform[list_rating]', 'list_rating', (bool) ($item->list_rating ?? false)); ?>
                    <label class="form-check-label" for="list_rating">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_PERM_RATING'); ?>
                    </label>

                    <select class="form-select-sm" name="jform[rating_slots]" id="rating_slots">
                        <option value="1" <?php echo (int) ($item->rating_slots ?? 0) === 1 ? ' selected="selected"' : ''; ?>>1</option>
                        <option value="2" <?php echo (int) ($item->rating_slots ?? 0) === 2 ? ' selected="selected"' : ''; ?>>2</option>
                        <option value="3" <?php echo (int) ($item->rating_slots ?? 0) === 3 ? ' selected="selected"' : ''; ?>>3</option>
                        <option value="4" <?php echo (int) ($item->rating_slots ?? 0) === 4 ? ' selected="selected"' : ''; ?>>4</option>
                        <option value="5" <?php echo (int) ($item->rating_slots ?? 0) === 5 ? ' selected="selected"' : ''; ?>>5</option>
                    </select>
                    <label for="rating_slots">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_RATING_SLOTS'); ?>
                    </label>
                </div>
            </fieldset>
        </div>
    </div>

    <hr />

    <div id="cb-form-advanced-referencing-menus" class="alert alert-info">
        <div class="fw-semibold mb-2"><?php echo Text::_('COM_CONTENTBUILDERNG_REFERENCING_MENUS'); ?></div>
        <?php if ($referencingMenuItems !== []) : ?>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($referencingMenuItems as $referencingMenuItem) : ?>
                    <?php
                    $menuLabel = trim(CastHelper::toString($referencingMenuItem['title'] ?? ''));
                    $menuType = trim(CastHelper::toString($referencingMenuItem['menutype'] ?? ''));
                    if ($menuType !== '') {
                        $menuLabel .= ' [' . $menuType . ']';
                    }
                    ?>
                    <div>
                        <a href="<?php echo htmlspecialchars(CastHelper::toString($referencingMenuItem['edit_link'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($menuLabel, ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else : ?>
            <div><?php echo Text::_('COM_CONTENTBUILDERNG_REFERENCING_MENUS_NONE'); ?></div>
        <?php endif; ?>
    </div>

    <fieldset id="cb-form-advanced-buttons" aria-labelledby="cb-form-advanced-buttons-title">
        <legend>
            <h3 id="cb-form-advanced-buttons-title">
                <?php echo Text::_('COM_CONTENTBUILDERNG_BUTTONS'); ?>
            </h3>
        </legend>
        <div class="alert">
            <div class="fw-semibold mb-2">
                <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_BUTTON_OPTIONS'); ?>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <div>
                    <input type="hidden" name="jform[cb_show_author]" value="0" />
                    <?php echo $renderCheckbox('jform[cb_show_author]', 'cb_show_author', (bool) ($item->cb_show_author ?? true)); ?>
                    <label class="form-check-label" for="cb_show_author">
                        <span class="editlinktip hasTip" title="<?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_AUTHOR_DESC'); ?>">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_SHOW_AUTHOR'); ?>
                        </span>
                    </label>
                </div>
            </div>
            <label for="save_button_title">
                <span class="editlinktip hasTip"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_SAVE_BUTTON_TITLE_TIP'); ?>"><b>
                        <?php echo Text::_('COM_CONTENTBUILDERNG_SAVE_BUTTON_TITLE'); ?>:
                    </b></span>
            </label>
            <input class="form-control form-control-sm" type="text" id="save_button_title"
                name="jform[save_button_title]"
                value="<?php echo htmlspecialchars($item->save_button_title ?? '', ENT_QUOTES, 'UTF-8'); ?>" />

            <label for="apply_button_title">
                <span class="editlinktip hasTip"
                    title="<?php echo Text::_('COM_CONTENTBUILDERNG_APPLY_BUTTON_TITLE_TIP'); ?>"><b>
                        <?php echo Text::_('COM_CONTENTBUILDERNG_APPLY_BUTTON_TITLE'); ?>:
                    </b></span>
            </label>
            <input class="form-control form-control-sm" type="text" id="apply_button_title"
                name="jform[apply_button_title]"
                value="<?php echo htmlspecialchars($item->apply_button_title ?? '', ENT_QUOTES, 'UTF-8'); ?>" />
        </div>
    </fieldset>

</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var button = document.getElementById('cb-reset-advanced-options');
    var selection = document.getElementById('select_column');
    var bulkState = document.getElementById('list_state_bulk');
    var bulkStateSaved = document.getElementById('list_state_bulk_saved');
    var bulkStateDependency = document.getElementById('list_state_bulk_dependency');

    var updateBulkStateAvailability = function () {
        bulkState.disabled = !selection.checked;
        // Disabled checkboxes are not submitted: preserve the configured value.
        bulkStateSaved.value = bulkState.disabled && bulkState.checked ? '1' : '0';
        bulkState.labels[0].classList.toggle('text-body-secondary', bulkState.disabled);
        bulkStateDependency.hidden = !bulkState.disabled;
    };

    bulkState.setAttribute('aria-describedby', 'list_state_bulk_dependency');
    selection.addEventListener('change', updateBulkStateAvailability);
    bulkState.addEventListener('change', updateBulkStateAvailability);
    updateBulkStateAvailability();

    ['2', '3'].forEach(function (suffix) {
        var orderField = document.getElementById('initial_sort_order' + suffix);

        if (!orderField) {
            return;
        }

        orderField.addEventListener('change', function () {
            if (String(orderField.value) !== '-1') {
                return;
            }

            var ascending = document.getElementById('initial_order_dir' + suffix + '_asc');
            if (ascending && !ascending.checked) {
                ascending.checked = true;
                ascending.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    });

    if (!button) {
        return;
    }

    var defaults = {};

    try {
        defaults = JSON.parse(button.getAttribute('data-defaults') || '{}');
    } catch (error) {
        defaults = {};
    }

    var setCheckbox = function (name, checked) {
        var field = document.querySelector('input[type="checkbox"][name="jform[' + name + ']"]');

        if (!field) {
            return;
        }

        field.checked = checked;
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };

    var setRadio = function (name, value) {
        var selector = 'input[type="radio"][name="jform[' + name + ']"][value="' + String(value) + '"]';
        var field = document.querySelector(selector);

        if (!field) {
            return;
        }

        field.checked = true;
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };

    var setValue = function (name, value) {
        var field = document.querySelector('[name="jform[' + name + ']"]');

        if (!field) {
            return;
        }

        field.value = value;
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };

    button.addEventListener('click', function () {
        var confirmMessage = button.getAttribute('data-confirm') || '';

        if (confirmMessage && !window.confirm(confirmMessage)) {
            return;
        }

        Object.keys(defaults).forEach(function (name) {
            var value = defaults[name];

            switch (name) {
                case 'initial_order_dir':
                case 'initial_order_dir2':
                case 'initial_order_dir3':
                    setRadio(name, value);
                    break;

                case 'initial_sort_order':
                case 'initial_sort_order2':
                case 'initial_sort_order3':
                case 'initial_list_limit':
                case 'maximum_records':
                case 'rating_slots':
                case 'save_button_title':
                case 'apply_button_title':
                    setValue(name, value);
                    break;

                default:
                    setCheckbox(name, Number(value) === 1);
                    break;
            }
        });
    });
});
</script>
