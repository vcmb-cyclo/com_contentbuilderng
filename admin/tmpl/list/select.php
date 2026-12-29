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

namespace CB\Component\Contentbuilderng\Administrator\View\List\Tmpl;

// No direct access
\defined('_JEXEC') or die('Restricted access');


use Joomla\CMS\Factory;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Router\Route;
use Joomla\CMS\HTML\HTMLHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RatingHelper;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;

$permissionService = PermissionService::createFromRuntimeContext();
$language_allowed = $permissionService->authorize('language');
$edit_allowed = $permissionService->authorize('edit');
$delete_allowed = $permissionService->authorize('delete');
$view_allowed = $permissionService->authorize('view');
$new_allowed = $permissionService->authorize('new');
$state_allowed = $permissionService->authorize('state');
$publish_allowed = $permissionService->authorize('publish');
$rating_allowed = $permissionService->authorize('rating');

/** @var AdministratorApplication $app */
$app = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication();
$document = $app->getDocument();
$wa = $document->getWebAssetManager();

// Charge le manifeste joomla.asset.json du composant
$wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');
$wa->useScript('core');
$wa->useScript('com_contentbuilderng.contentbuilderng');
Text::script('COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE');
$wa->useStyle('com_contentbuilderng.admin-list');

?>
<?php
$themeCss = trim((string) ($this->theme_css ?? ''));
if ($themeCss !== '') {
    $wa->addInlineStyle($themeCss);
}

$themeJs = trim((string) ($this->theme_js ?? ''));
if ($themeJs !== '') {
    $wa->addInlineScript($themeJs);
}
?>
<script type="text/javascript">
<!--
    function contentbuilderng_state() {
        document.getElementById('controller').value = 'edit';
        document.getElementById('view').value = 'edit';
        document.getElementById('task').value = 'list.state';
        document.adminForm.submit();
    }
    function contentbuilderng_publish() {
        document.getElementById('controller').value = 'edit';
        document.getElementById('view').value = 'edit';
        document.getElementById('task').value = 'list.publish';
        document.adminForm.submit();
    }
    function contentbuilderng_language() {
        document.getElementById('controller').value = 'edit';
        document.getElementById('view').value = 'edit';
        document.getElementById('task').value = 'list.language';
        document.adminForm.submit();
    }
    function contentbuilderng_delete() {
        const confirmed = confirm(Joomla.Text._('COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE'));
        if (confirmed) {
            document.getElementById('controller').value = 'edit';
            document.getElementById('view').value = 'edit';
            document.getElementById('task').value = 'list.delete';
            document.adminForm.submit();
        }
    }
    function contentbuilderng_related_item(record_id) {
        window.parent.contentbuilderng_related_item(record_id);
    }
    function contentbuilderng_close_parent_modal() {
        if (!window.parent) {
            return;
        }

        if (window.parent.Joomla && window.parent.Joomla.Modal) {
            const currentModal = window.parent.Joomla.Modal.getCurrent();
            if (currentModal) {
                currentModal.close();
                return;
            }
        }

    }
    // Search/reset buttons used to carry their behaviour as inline
    // onclick="..." attributes, including PHP-generated JS fragments —
    // incompatible with a strict script-src CSP. Bound here instead, same
    // as the delegated handlers already used in tmpl/list/default.php.
    document.addEventListener('DOMContentLoaded', function () {
        const searchButton = document.querySelector('.cbSearchButton');
        if (searchButton) {
            searchButton.addEventListener('click', function () {
                document.adminForm.submit();
            });
        }

        const resetButton = document.querySelector('.cbResetButton');
        if (resetButton) {
            resetButton.addEventListener('click', function () {
                const filterInput = document.getElementById('contentbuilderng_filter');
                if (filterInput) {
                    filterInput.value = '';
                }

                const stateFilter = document.getElementById('list_state_filter');
                if (stateFilter) {
                    stateFilter.selectedIndex = 0;
                }

                const publishFilter = document.getElementById('list_publish_filter');
                if (publishFilter) {
                    publishFilter.selectedIndex = 0;
                }

                document.adminForm.submit();
            });
        }
    });
    //-->
</script>
SELECT
<form action="index.php" method="get" name="adminForm" id="adminForm">
    <?php if ($this->page_title): ?>
        <h1 class="display-6 mb-4">
            <?php echo $this->page_title; ?>
            <?php
            if ($this->export_xls):
                ?>
                <span style="float: right; text-align: right;"><a
                        href="<?php echo Route::link('site', 'index.php?option=com_contentbuilderng&view=export&id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0) . '&type=xls&format=raw&tmpl=component'); ?>">
                        <div class="cbXlsExportButton"
                            style="background-image: url(<?php echo Uri::root(true); ?>/media/com_contentbuilderng/images/xls.png); background-repeat: no-repeat; width: 16px; height: 16px;"
                            alt="Export"></div>
                    </a></span>
                <?php
            endif;
            ?>
        </h1>
    <?php endif; ?>
    <?php echo $this->intro_text; ?>
    <div id="editcell">
        <table class="cbFilterTable" width="100%">
            <tr>
                <td>

                </td>
                <td class="text-nowrap text-end" style="width: 40%;">
                    <?php
                    if ($new_allowed) {
                        ?>
                        <a class="btn btn-sm btn-primary cbButton cbNewButton"
                            href="<?php echo Route::_('index.php?option=com_contentbuilderng&task=edit.display&backtolist=1&id=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0) . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&record_id=&limitstart=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('limitstart', 0) . '&filter_order=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('filter_order')); ?>">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_NEW'); ?>
                        </a>
                        <?php
                    }
                    ?>
                    <?php if ($new_allowed && $delete_allowed) { ?>|
                    <?php } ?>
                    <?php
                    if ($delete_allowed) {
                        ?>
                        <a class="btn btn-sm btn-outline-danger cbButton cbDeleteButton" href="javascript:contentbuilderng_delete();">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_DELETE'); ?>
                        </a>
                        <?php
                    }
                    ?>
                    <?php if (($new_allowed || $delete_allowed) && $state_allowed) { ?>|
                    <?php } ?>
                    <?php
                    if ($state_allowed && count($this->states)) {
                        ?>
                        <select class="d-inline-block cb-list-compact-select" style="width: fit-content; min-width: 0; max-width: 100px;" name="list_state">
                            <option value="0"> -
                                <?php echo Text::_('COM_CONTENTBUILDERNG_EDIT_STATE'); ?> -
                            </option>
                            <?php
                            foreach ($this->states as $state) {
                                ?>
                                <option value="<?php echo $state['id'] ?>">
                                    <?php echo $this->escape($state['title']) ?>
                                </option>
                                <?php
                            }
                            ?>
                        </select>
                        <a class="btn btn-sm btn-outline-primary cbButton cbSetButton" href="javascript:contentbuilderng_state();">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_APPLY'); ?>
                        </a>
                        <?php
                    }
                    ?>
                    <?php if (($new_allowed || $delete_allowed || $state_allowed) && $publish_allowed) { ?>|
                    <?php } ?>
                    <?php
                    if ($publish_allowed) {
                        ?>
                        <select class="d-inline-block cb-list-compact-select" style="width: fit-content; min-width: 0; max-width: 100px;" name="list_publish">
                            <option value="-1"> -
                                <?php echo Text::_('COM_CONTENTBUILDERNG_UPDATE_STATUS'); ?> -
                            </option>
                            <option value="1">
                                <?php echo Text::_('COM_CONTENTBUILDERNG_PUBLISH') ?>
                            </option>
                            <option value="0">
                                <?php echo Text::_('COM_CONTENTBUILDERNG_UNPUBLISH') ?>
                            </option>
                        </select>
                        <a class="btn btn-sm btn-outline-primary cbButton cbSetButton" href="javascript:contentbuilderng_publish();">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_APPLY'); ?>
                        </a>
                        <?php
                    }
                    ?>
                    <?php if (($new_allowed || $delete_allowed || $state_allowed || $publish_allowed) && $language_allowed) { ?>|
                    <?php } ?>
                    <?php
                    if ($language_allowed) {
                        ?>
                        <select class="d-inline-block cb-list-compact-select" style="width: fit-content; min-width: 0; max-width: 100px;" name="list_language">
                            <option value="*"> -
                                <?php echo Text::_('COM_CONTENTBUILDERNG_LANGUAGE'); ?> -
                            </option>
                            <option value="*">
                                <?php echo Text::_('COM_CONTENTBUILDERNG_ANY'); ?>
                            </option>
                            <?php
                            foreach ($this->languages as $filter_language) {
                                ?>
                                <option value="<?php echo $filter_language; ?>">
                                    <?php echo $filter_language; ?>
                                </option>
                                <?php
                            }
                            ?>
                        </select>
                        <a class="btn btn-sm btn-outline-primary cbButton cbSetButton" href="javascript:contentbuilderng_language();">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_APPLY'); ?>
                        </a>
                        <?php
                    }

                    if ($this->show_records_per_page) {
                        ?>

                        <?php echo $this->pagination->getPagesCounter(); ?>
                        <?php
                        echo '&nbsp;&nbsp;&nbsp;' . Text::_('COM_CONTENTBUILDERNG_DISPLAY_NUM') . '&nbsp;';
                        echo $this->pagination->getLimitBox();
                        ?>
                        <?php echo Text::_('COM_CONTENTBUILDERNG_OF'); ?>
                        <?php echo $this->total; ?>

                        <?php
                    }
                    ?>
                </td>
            </tr>
            <tr>
                <?php
                if ($this->display_filter) {
                    ?>
                    <td class="text-nowrap text-start" style="width: 60%;">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_FILTER') . '&nbsp;'; ?>
                        <input type="text" id="contentbuilderng_filter" name="filter"
                            value="<?php echo $this->escape($this->lists['filter']); ?>" class="form-control form-control-sm d-inline-block"
                            onchange="document.adminForm.submit();" />
                        <?php
                        if ($this->list_state && count($this->states)) {
                            ?>
                            <select class="d-inline-block cb-list-compact-select" style="width: fit-content; min-width: 0; max-width: 100px;" name="list_state_filter" id="list_state_filter"
                                onchange="document.adminForm.submit();">
                                <option value="0"> -
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_EDIT_STATE'); ?> -
                                </option>
                                <?php
                                foreach ($this->states as $state) {
                                    ?>
                                    <option value="<?php echo $state['id'] ?>" <?php echo $this->lists['filter_state'] == $state['id'] ? ' selected="selected"' : ''; ?>>
                                        <?php echo $this->escape($state['title']) ?>
                                    </option>
                                    <?php
                                }
                                ?>
                            </select>
                            <?php
                        }

                        if ($this->list_publish && $publish_allowed) {
                            ?>

                            <select class="d-inline-block cb-list-compact-select" style="width: fit-content; min-width: 0; max-width: 100px;" name="list_publish_filter" id="list_publish_filter"
                                onchange="document.adminForm.submit();">
                                <option value="-1"> -
                                    <?php echo Text::_('JOPTION_SELECT_PUBLISHED'); ?> -
                                </option>
                                <option value="1" <?php echo $this->lists['filter_publish'] == 1 ? ' selected="selected"' : ''; ?>>
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_PUBLISHED') ?>
                                </option>
                                <option value="0" <?php echo $this->lists['filter_publish'] == 0 ? ' selected="selected"' : ''; ?>>
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_UNPUBLISHED') ?>
                                </option>
                            </select>
                            <?php
                        }

                        if ($this->list_language) {
                            ?>
                            <select class="d-inline-block cb-list-compact-select" style="width: fit-content; min-width: 0; max-width: 100px;" name="list_language_filter" id="list_language_filter"
                                onchange="document.adminForm.submit();">
                                <option value=""> -
                                    <?php echo Text::_('COM_CONTENTBUILDERNG_LANGUAGE'); ?> -
                                </option>
                                <?php
                                foreach ($this->languages as $filter_language) {
                                    ?>
                                    <option value="<?php echo $filter_language; ?>" <?php echo $this->lists['filter_language'] == $filter_language ? ' selected="selected"' : ''; ?>>
                                        <?php echo $filter_language; ?>
                                    </option>
                                    <?php
                                }
                                ?>
                            </select>
                            <?php
                        }
                        ?>
                        <button class="btn btn-sm btn-primary cbButton cbSearchButton" type="button">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_SEARCH') ?>
                        </button>
                        <button class="btn btn-sm btn-outline-secondary cbButton cbResetButton" type="button">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_RESET') ?>
                        </button>
                    </td>
                    <?php
                }
                ?>
                <td>

                </td>
            </tr>
        </table>
        <?php
        $current_order = isset($this->lists['order']) ? $this->lists['order'] : '';
        $current_dir = isset($this->lists['order_Dir']) ? strtolower($this->lists['order_Dir']) : '';
        $current_dir = $current_dir === 'desc' ? 'desc' : 'asc';
        $sort_indicator = function ($order_key) use ($current_order, $current_dir) {
            if ($order_key !== $current_order) {
                return '';
            }
            return $current_dir === 'asc'
                ? ' <span class="ms-1 fa-solid fa-sort fa-solid fa-sort-up" aria-hidden="true"></span>'
                : ' <span class="ms-1 fa-solid fa-sort fa-solid fa-sort-down" aria-hidden="true"></span>';
        };
        $formId = (int) ($this->form_id ?? \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0));
        $itemId = (int) \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0);
        $tmpl = (string) \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string');
        $layout = (string) \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string');
        $tmplParam = $tmpl !== '' ? '&tmpl=' . $tmpl : '';
        $layoutParam = $layout !== '' ? '&layout=' . $layout : '';
        $itemIdParam = $itemId ? '&Itemid=' . $itemId : '';
        $sortLink = function (string $labelHtml, string $field) use ($current_order, $current_dir, $formId, $tmplParam, $layoutParam, $itemIdParam) {
            $nextDir = ($current_order === $field && $current_dir === 'asc') ? 'desc' : 'asc';
            $url = Route::_(
                'index.php?option=com_contentbuilderng&task=list.display&id=' . $formId
                . $tmplParam . $layoutParam . $itemIdParam
                . '&limitstart=0&filter_order=' . $field . '&filter_order_Dir=' . $nextDir
            );

            return '<a href="' . $url . '">' . $labelHtml . '</a>';
        };
        ?>
        <table class="table table-striped">
            <thead>
                <tr>
                    <?php
                    if ($this->show_id_column) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="5">
                            <?php echo $sortLink(
                                htmlspecialchars('COM_CONTENTBUILDERNG_ID', ENT_QUOTES, 'UTF-8') . $sort_indicator('colRecord'),
                                'colRecord'
                            ); ?>
                        </th>
                        <?php
                    }

                    if ($this->select_column && ($delete_allowed || $state_allowed || $publish_allowed)) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="20">
                            <input class="form-check-input" type="checkbox" name="checkall-toggle" value="" onclick="Joomla.checkAll(this);" aria-label="<?php echo htmlspecialchars(Text::_('JGLOBAL_CHECK_ALL'), ENT_QUOTES, 'UTF-8'); ?>">
                        </th>
                        <?php
                    }
                    ?>
                    <th class="align-middle text-nowrap small text-uppercase" width="20">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_ADD_RELATION'); ?>
                    </th>
                    <?php
                    if ($this->edit_button && $edit_allowed) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="20">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_EDIT'); ?>
                        </th>
                        <?php
                    }

                    if ($this->list_state) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="20">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_EDIT_STATE'); ?>
                        </th>
                        <?php
                    }

                    if ($this->list_publish && $publish_allowed) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="20">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_PUBLISHED'); ?>
                        </th>
                        <?php
                    }

                    if ($this->list_language) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="20">
                            <?php echo Text::_('COM_CONTENTBUILDERNG_LANGUAGE'); ?>
                        </th>
                        <?php
                    }

                    if ($this->list_article) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="20">
                            <?php echo $sortLink(
                                htmlspecialchars('COM_CONTENTBUILDERNG_ARTICLE', ENT_QUOTES, 'UTF-8') . $sort_indicator('colArticleId'),
                                'colArticleId'
                            ); ?>
                        </th>
                        <?php
                    }

                    if ($this->list_author) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="20">
                            <?php echo $sortLink(
                                htmlspecialchars('COM_CONTENTBUILDERNG_AUTHOR', ENT_QUOTES, 'UTF-8') . $sort_indicator('colAuthor'),
                                'colAuthor'
                            ); ?>
                        </th>
                        <?php
                    }

                    if ($this->list_rating) {
                        ?>
                        <th class="align-middle text-nowrap small text-uppercase" width="20">
                            <?php echo $sortLink(
                                htmlspecialchars('COM_CONTENTBUILDERNG_RATING', ENT_QUOTES, 'UTF-8') . $sort_indicator('colRating'),
                                'colRating'
                            ); ?>
                        </th>
                        <?php
                    }

                    if ($this->labels) {
                        foreach ($this->labels as $reference_id => $label) {
                            ?>
                            <th class="align-middle text-nowrap small text-uppercase">
                                <?php echo $sortLink(
                                    nl2br(htmlspecialchars(ContentbuilderngHelper::contentbuilderng_wordwrap($label, 20, "\n", true), ENT_QUOTES, 'UTF-8')) . $sort_indicator("col$reference_id"), "col$reference_id"
                                ); ?>
                            </th>
                            <?php
                        }
                    }
                    ?>
                </tr>
            </thead>
            <?php
            $n = count($this->items);
            for ($i = 0; $i < $n; $i++) {
                $row = $this->items[$i];
                $link = Route::_('index.php?option=com_contentbuilderng&layout=select&&task=details.display&id=' . $this->form_id . '&record_id=' . $row->colRecord . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&limitstart=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('limitstart', 0) . '&filter_order=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('filter_order'));
                $edit_link = Route::_('index.php?option=com_contentbuilderng&layout=select&task=edit.display&backtolist=1&id=' . $this->form_id . '&record_id=' . $row->colRecord . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&limitstart=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('limitstart', 0) . '&filter_order=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('filter_order'));
                $publish_link = Route::_('index.php?option=com_contentbuilderng&layout=select&task=edit.display&task=edit.publish&backtolist=1&id=' . $this->form_id . '&list_publish=1&cid[]=' . $row->colRecord . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&limitstart=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('limitstart', 0) . '&filter_order=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('filter_order'));
                $unpublish_link = Route::_('index.php?option=com_contentbuilderng&layout=select&task=edit.display&task=edit.publish&backtolist=1&id=' . $this->form_id . '&list_publish=0&cid[]=' . $row->colRecord . '&Itemid=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0) . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '' ? '&tmpl=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') : '') . (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') != '' ? '&layout=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('layout', '', 'string') : '') . '&limitstart=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('limitstart', 0) . '&filter_order=' . \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('filter_order'));
                $select = '<input class="form-check-input" type="checkbox" id="cb' . (int) $i . '" name="cid[]" value="' . (int) $row->colRecord . '" onclick="Joomla.isChecked(this.checked);">';
                ?>
                <tr>
                    <?php
                    if ($this->show_id_column) {
                        ?>
                        <td>
                            <?php
                            if (($view_allowed || $this->own_only)) {
                                ?>
                                <a href=" <?php echo $link; ?>">
                                    <?php echo $this->escape($row->colRecord); ?>
                                </a>
                                <?php
                            } else {
                                ?>
                                <?php echo $this->escape($row->colRecord); ?>
                                <?php
                            }
                            ?>
                        </td>
                        <?php
                    }
                    ?>
                    <?php
                    if ($this->select_column && ($delete_allowed || $state_allowed || $publish_allowed)) {
                        ?>
                        <td>
                            <?php echo $select; ?>
                        </td>
                        <?php
                    }
                    ?>

                    <td>
                        <a href="#"
                            onclick="contentbuilderng_related_item(<?php echo $row->colRecord; ?>);contentbuilderng_close_parent_modal();return false;"><img
                                src="<?php echo \Joomla\CMS\Uri\Uri::root(); ?>media/com_contentbuilderng/images/plus.png" border="0" width="18"
                                height="18" /></a>
                    </td>

                    <?php
                    if ($this->edit_button && $edit_allowed) {
                        ?>
                        <td>
                            <a href="<?php echo $edit_link; ?>"><img src="<?php echo \Joomla\CMS\Uri\Uri::root(); ?>media/com_contentbuilderng/images/edit.png"
                                    border="0" width="18" height="18" /></a>
                        </td>
                        <?php
                    }
                    ?>
                    <?php
                    if ($this->list_state) {
                        ?>
                        <td
                            style="background-color: #<?php echo isset($this->state_colors[$row->colRecord]) ? $this->escape($this->state_colors[$row->colRecord]) : 'FFFFFF'; ?>;">
                            <?php echo isset($this->state_titles[$row->colRecord]) ? htmlspecialchars($this->state_titles[$row->colRecord], ENT_QUOTES, 'UTF-8') : ''; ?>
                        </td>
                        <?php
                    }
                    ?>
                    <?php
                    if ($this->list_publish && $publish_allowed) {
                        ?>
                        <td class="text-center align-middle">
                            <?php echo ContentbuilderngHelper::publishButton(isset($this->published_items[$row->colRecord]) && $this->published_items[$row->colRecord] ? true : false, $publish_link, $unpublish_link, 'tick.png', 'publish_x.png', $publish_allowed); ?>
                        </td>
                        <?php
                    }
                    ?>
                    <?php
                    if ($this->list_language) {
                        ?>
                        <td>
                            <?php echo isset($this->lang_codes[$row->colRecord]) && $this->lang_codes[$row->colRecord] ? $this->escape($this->lang_codes[$row->colRecord]) : '*'; ?>
                        </td>
                        <?php
                    }
                    ?>
                    <?php
                    if ($this->list_article) {
                        ?>
                        <td>
                            <?php
                            if (($view_allowed || $this->own_only)) {
                                ?>
                                <a href="<?php echo $link; ?>">
                                    <?php echo $this->escape($row->colArticleId); ?>
                                </a>
                                <?php
                            } else {
                                ?>
                                <?php echo $this->escape($row->colArticleId); ?>
                                <?php
                            }
                            ?>
                        </td>
                        <?php
                    }
                    ?>
                    <?php
                    if ($this->list_author) {
                        ?>
                        <td>
                            <?php
                            if (($view_allowed || $this->own_only)) {
                                ?>
                                <a href=" <?php echo $link; ?>">
                                    <?php echo htmlspecialchars($row->colAuthor, ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                                <?php
                            } else {
                                ?>
                                <?php echo htmlspecialchars($row->colAuthor, ENT_QUOTES, 'UTF-8'); ?>
                                <?php
                            }
                            ?>
                        </td>
                        <?php
                    }
                    ?>
                    <?php
                    if ($this->list_rating) {
                        ?>
                        <td>
                            <?php
                            echo RatingHelper::getRating(\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0), $row->colRecord, $row->colRating, $this->rating_slots, \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getCmd('lang', ''), $rating_allowed, $row->colRatingCount, $row->colRatingSum);
                            ?>
                        </td>
                        <?php
                    }
                    ?>
                    <?php
                    foreach ($row as $key => $value) {
                        // filtering out disallowed columns
                        if (in_array(str_replace('col', '', $key), $this->visible_cols)) {
                            ?>
                            <td>
                                <?php
                                if (in_array(str_replace('col', '', $key), $this->linkable_elements) && ($view_allowed || $this->own_only)) {
                                    ?>
                                    <a href="<?php echo $link; ?>">
                                        <?php echo $this->escape($value); ?>
                                    </a>
                                    <?php
                                } else {
                                    ?>
                                    <?php echo $this->escape($value); ?>
                                    <?php
                                }
                                ?>
                            </td>
                            <?php
                        }
                    }
                    ?>
                </tr>
                <?php
            }
            $pages_links = $this->pagination->getPagesLinks();
            if ($pages_links) {
                ?>
                <tfoot>
                    <tr>
                        <td colspan="1000" class="text-center align-middle">
                            <div class="pagination">
                                <?php echo $pages_links; ?>
                            </div>
                        </td>
                    </tr>
                </tfoot>
                <?php
            }
            ?>
        </table>
    </div>
    <?php
    if (\CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string') != '') {
        ?>
        <input type="hidden" name="tmpl" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string'); ?>" />
        <?php
    }
    ?>
    <input type="hidden" name="option" value="com_contentbuilderng" />
    <input type="hidden" name="task" id="task" value="" />
    <input type="hidden" name="boxchecked" value="0" />
    <input type="hidden" name="view" id="view" value="list" />
    <input type="hidden" name="layout" id="view" value="select" />
    <input type="hidden" name="Itemid" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('Itemid', 0); ?>" />
    <input type="hidden" name="limitstart" value="" />
    <input type="hidden" name="id" value="<?php echo \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getInput()->getInt('id', 0) ?>" />
    <input type="hidden" name="filter_order" value="<?php echo $this->escape($this->lists['order']); ?>" />
    <input type="hidden" name="filter_order_Dir" value="<?php echo $this->escape($this->lists['order_Dir']); ?>" />
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
