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

import { cbResolveServerTask, cbSubmitTaskAjax } from 'com_contentbuilderng.form-edit-ajax';
import { cbCloseUnsavedMessage, cbFormEditConfig, cbState } from 'com_contentbuilderng.form-edit-config';
import { cbBypassDirtyBeforeUnload, cbRefreshDirtyState, cbSetDirtyState } from 'com_contentbuilderng.form-edit-dirty-tracking';
import { cbNormalizeEditableTemplateForEditByType } from 'com_contentbuilderng.form-edit-edit-by-type';
import { cbAnimateSaveButton } from 'com_contentbuilderng.form-edit-feedback';
import { cbApplyAjaxRowMutation, cbIsAjaxToggleTask, cbReloadForDebugToggle, cbSetOrCreateHidden } from 'com_contentbuilderng.form-edit-row-toggles';
import { cbRememberViewport } from 'com_contentbuilderng.form-edit-viewport';

export function listItemTask(id, task) {

    var f = document.adminForm;
    f.limitstart.value = cbFormEditConfig.limitstart;
    var cb = f.elements[id] || document.getElementById(id);

    if (cb) {
        for (var i = 0; true; i++) {
            var cbx = f.elements['cb' + i] || document.getElementById('cb' + i);
            if (!cbx) break;
            cbx.checked = false;
        } // for
        cb.checked = true;
        f.boxchecked.value = 1;
        if (typeof cb.value !== 'undefined' && cb.value !== '') {
            cbState.lastRowId = String(cb.value);
            cbRememberViewport(cbState.lastRowId);
        }

        switch (task) {
            case 'form.publish':
                task = 'form.listpublish';
                break;
            case 'form.unpublish':
                task = 'form.listunpublish';
                break;
            case 'form.orderdown':
                task = 'form.listorderdown';
                break;
            case 'form.orderup':
                task = 'form.listorderup';
                break;
        }

        if (cbIsAjaxToggleTask(task)) {
            var rowId = (typeof cb.value !== 'undefined' && cb.value !== '') ? String(cb.value) : '';
            var actionElement = null;

            if (cb && typeof cb.closest === 'function') {
                var row = cb.closest('tr[data-cb-row-id]');
                if (row) {
                    actionElement = row.querySelector(
                        '[data-item-task="' + task + '"], [data-submit-task="' + task + '"], [data-task="' + task + '"], [onclick*="' + task + '"]'
                    );
                    if (!actionElement && (task === 'form.listpublish' || task === 'form.listunpublish')) {
                        actionElement = row.querySelector('[data-cb-col="publish"] .js-grid-item-action, [data-cb-col="publish"] button, [data-cb-col="publish"] a');
                    }
                }
            }

            cbSubmitTaskAjax(task, rowId, function() {
                cbApplyAjaxRowMutation(actionElement, task, rowId);
                // Element actions are persisted immediately by the AJAX endpoint.
                // Reload the saved view so every server-derived tab indicator,
                // audit result and locked template reflects the new configuration.
                cbReloadForDebugToggle(rowId);
            }, null, actionElement);
            return false;
        }

        submitbutton(task);
    }
    return false;
}

export function submitbutton(task) {
    const form = document.getElementById('adminForm') || document.adminForm;
    if (!form) return;

    if (!task || task === 'form.display') {
        Joomla.submitform('form.display', form);
        return;
    }

    if (task == 'form.remove') {
        task = 'form.listremove';
    }


    switch (task) {
        case 'form.cancel':
            try {
                cbRefreshDirtyState();
            } catch (e) {
                cbSetDirtyState(false);
            }

            if (cbState.dirtyState && !confirm(cbCloseUnsavedMessage)) {
                return;
            }

            cbBypassDirtyBeforeUnload();
            cbSubmitFormCancel(form, task);
            break;
        case 'form.formpublish':
        case 'form.formunpublish':
        case 'form.listorderdown':
        case 'form.listorderup':
        case 'form.saveorder':
        case 'form.listremove':
        case 'form.save_labels':
        case 'form.add_bf_system_field':
        case 'form.remove_bf_system_field':
            Joomla.submitform(task, form);
            break;
        case 'form.publish':
        case 'form.unpublish':
        case 'form.listpublish':
        case 'form.listunpublish':
        case 'form.linkable':
        case 'form.not_linkable':
        case 'form.detail_include':
        case 'form.no_detail_include':
        case 'form.editable':
        case 'form.not_editable':
        case 'form.api_allowed':
        case 'form.not_api_allowed':
        case 'form.list_include':
        case 'form.no_list_include':
        case 'form.search_include':
        case 'form.no_search_include':
        case 'form.export_include':
        case 'form.no_export_include': {
            var fakeFormData = new FormData();
            var serverTask = cbResolveServerTask(task, fakeFormData);
            ['field', 'value'].forEach(function(name) {
                var val = fakeFormData.get(name);
                if (val !== null) {
                    cbSetOrCreateHidden(form, name, val);
                }
            });
            Joomla.submitform(serverTask, form);
            break;
        }
        case 'form.save':
        case 'form.save2new':
        case 'form.apply':
            cbNormalizeEditableTemplateForEditByType();
            var error = false;
            var nodes = document.adminForm['cid[]'];

            if (document.getElementById('name').value == '') {
                error = true;
                alert(cbFormEditConfig.text.errorEnterFormname);
            } else if (nodes) {
                if (typeof nodes.value != 'undefined') {
                    if (nodes.checked && document.adminForm['elementLabels[' + nodes.value + ']'].value == '') {
                        error = true;
                        alert(cbFormEditConfig.text.errorEnterFormnameAll);
                        break;
                    }
                } else {
                    for (var i = 0; i < nodes.length; i++) {
                        if (nodes[i].checked && document.adminForm['elementLabels[' + nodes[i].value + ']'].value == '') {
                            error = true;
                            alert(cbFormEditConfig.text.errorEnterFormnameAll);
                            break;
                        }
                    }
                }
            }

            if (!error) {
                cbSetDirtyState(false);
                cbAnimateSaveButton();
                Joomla.submitform(task, form);
            }

            break;
    }
}

function cbSubmitFormCancel(form, task) {
    if (!form) {
        return;
    }

    var taskField = form.querySelector('input[name="task"]');
    if (taskField) {
        taskField.value = task;
    }

    form.setAttribute('novalidate', 'novalidate');
    form.noValidate = true;

    HTMLFormElement.prototype.submit.call(form);
}

export function saveorder(n, task) {
    if (task === 'saveorder') {
        task = 'form.saveorder';
    }
    submitbutton(task);
}

if (typeof Joomla != 'undefined') {
    Joomla.submitbutton = submitbutton;
    Joomla.listItemTask = listItemTask;
}
