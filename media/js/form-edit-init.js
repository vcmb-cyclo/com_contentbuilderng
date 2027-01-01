/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Part of the form edit screen scripts; see form-edit-init.js for the entry point.
 */

import { cbState } from 'com_contentbuilderng.form-edit-config';
import { cbHandleItemLabelBlur } from 'com_contentbuilderng.form-edit-element-order';
import 'com_contentbuilderng.form-edit-firefox';
import { cbRememberViewport, cbRestoreViewport } from 'com_contentbuilderng.form-edit-viewport';
import 'com_contentbuilderng.form-edit-feedback';
import { cbApplyAjaxRowMutation, cbExtractListItemTask, cbIsAjaxToggleTask, cbNormalizeRowTask, cbRefreshServerState, cbResolveRowId } from 'com_contentbuilderng.form-edit-row-toggles';
import { cbSubmitTaskAjax } from 'com_contentbuilderng.form-edit-ajax';
import { listItemTask, saveorder, submitbutton } from 'com_contentbuilderng.form-edit-submit';
import { cbQueueEmailAdminSampleGeneration, cbQueueEmailUserSampleGeneration } from 'com_contentbuilderng.form-edit-samples';
import 'com_contentbuilderng.form-edit-editors';
import { cbHandleEditByTypeToggle, cbNormalizeEditableTemplateForEditByType } from 'com_contentbuilderng.form-edit-edit-by-type';
import { cbAutoSizeSelectToContent, cbInsertDetailsPrepareSnippet, cbInsertEditablePrepareSnippet, cbOpenPrepareExamples } from 'com_contentbuilderng.form-edit-prepare-snippets';
import { contentbuilderng_selectAll } from 'com_contentbuilderng.form-edit-permissions';
import 'com_contentbuilderng.form-edit-colors';
import 'com_contentbuilderng.form-edit-state-resets';
import 'com_contentbuilderng.form-edit-template-actions';
import 'com_contentbuilderng.form-edit-contextual-actions';
import { cbHandleDirtyInteraction } from 'com_contentbuilderng.form-edit-dirty-tracking';
import 'com_contentbuilderng.form-edit-dirty-editors';
import 'com_contentbuilderng.form-edit-save-buttons';
import 'com_contentbuilderng.form-edit-elements-table';

document.addEventListener('DOMContentLoaded', function() {
    cbRestoreViewport();

    var form = document.getElementById('adminForm') || document.adminForm;
    if (!form) {
        return;
    }

    cbAutoSizeSelectToContent('cb_details_prepare_snippet_select');
    cbAutoSizeSelectToContent('cb_editable_prepare_snippet_select');

    var editByTypeCheckbox = document.getElementById('edit_by_type');
    if (editByTypeCheckbox) {
        editByTypeCheckbox.addEventListener('change', function() {
            cbHandleEditByTypeToggle(editByTypeCheckbox);
        });
    }

    form.addEventListener('click', function(event) {
        var target = event.target;
        if (!target || typeof target.closest !== 'function') {
            return;
        }

        var actionElement = target.closest('[onclick*="listItemTask("], [data-item-task], [data-submit-task], [data-task]');
        if (!actionElement) {
            return;
        }

        var parsed = cbExtractListItemTask(actionElement);
        if (!parsed) {
            return;
        }

        var task = cbNormalizeRowTask(parsed.task);
        if (!cbIsAjaxToggleTask(task)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        if (typeof event.stopImmediatePropagation === 'function') {
            event.stopImmediatePropagation();
        }

        var rowId = cbResolveRowId(actionElement, parsed.checkboxId);
        if (rowId !== '') {
            cbState.lastRowId = rowId;
        }

        cbSubmitTaskAjax(task, rowId, function() {
            cbApplyAjaxRowMutation(actionElement, task, rowId);
            cbRefreshServerState(task, rowId);
        }, null, actionElement);
    }, true);

    form.addEventListener('click', function(event) {
        var target = event.target;
        if (!target || typeof target.closest !== 'function') {
            return;
        }

        var row = target.closest('tr[data-cb-row-id]');
        if (row) {
            cbState.lastRowId = String(row.getAttribute('data-cb-row-id') || '');
        }
    });

    form.addEventListener('submit', function() {
        cbNormalizeEditableTemplateForEditByType();
        cbRememberViewport();
    });
});

// Functions called by inline attributes in the form edit templates.
Object.assign(window, {
    submitbutton,
    saveorder,
    listItemTask,
    contentbuilderng_selectAll,
    cbHandleDirtyInteraction,
    cbInsertEditablePrepareSnippet,
    cbHandleItemLabelBlur,
    cbQueueEmailAdminSampleGeneration,
    cbQueueEmailUserSampleGeneration,
    cbOpenPrepareExamples,
    cbInsertDetailsPrepareSnippet,
});
