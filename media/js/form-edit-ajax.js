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

import { cbFormNotFoundMessage, cbSaveFailedMessage, cbState } from 'com_contentbuilderng.form-edit-config';
import { cbAnimateSaveButton, cbDismissTransientTooltips } from 'com_contentbuilderng.form-edit-feedback';
import { cbFlagTaskMap, cbPublishTaskMap } from 'com_contentbuilderng.form-edit-row-toggles';
import { cbRememberViewport } from 'com_contentbuilderng.form-edit-viewport';

var cbFormFlagTaskMap = {
    'form.debug_on':  { field: 'debug_mode', value: '1' },
    'form.debug_off': { field: 'debug_mode', value: '0' }
};

export function cbResolveServerTask(task, formData) {
    if (cbFlagTaskMap[task]) {
        formData.set('field', cbFlagTaskMap[task].field);
        formData.set('value', cbFlagTaskMap[task].value);
        return 'form.element_flag';
    }
    if (cbFormFlagTaskMap[task]) {
        formData.set('field', cbFormFlagTaskMap[task].field);
        formData.set('value', cbFormFlagTaskMap[task].value);
        return 'form.form_flag';
    }
    if (cbPublishTaskMap[task] !== undefined) {
        formData.set('value', cbPublishTaskMap[task]);
        return 'form.element_publish';
    }
    return task;
}

export function cbSubmitTaskAjax(task, rowId, onSuccess, onError, triggerElement) {
    var form = document.getElementById('adminForm') || document.adminForm;
    if (!form) {
        if (typeof onError === 'function') {
            onError(cbFormNotFoundMessage);
        }
        return;
    }

    if (cbState.ajaxBusy) {
        return;
    }

    cbState.ajaxBusy = true;
    cbRememberViewport(rowId || '');
    cbDismissTransientTooltips();
    cbAnimateSaveButton();

    var formData = new FormData(form);
    var resolvedTask = cbResolveServerTask(task, formData);
    formData.set('task', resolvedTask);
    formData.set('cb_ajax', '1');
    formData.set('option', 'com_contentbuilderng');

    if (rowId) {
        formData.delete('cid[]');
        formData.append('cid[]', String(rowId));
        formData.set('boxchecked', '1');
    }

    var endpoint = form.getAttribute('action') || 'index.php';
    fetch(endpoint, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(function(response) {
            return response.text().then(function(text) {
                var payload = null;
                try {
                    payload = JSON.parse(text);
                } catch (e) {
                    payload = null;
                }

                if (!response.ok || !payload || payload.success === false) {
                    throw new Error((payload && payload.message) ? payload.message : cbSaveFailedMessage);
                }

                return payload;
            });
        })
        .then(function(payload) {
            if (payload && Array.isArray(payload.messages) && window.Joomla && typeof Joomla.renderMessages === 'function') {
                var messages = {};
                payload.messages.forEach(function(item) {
                    if (!item || !item.message) {
                        return;
                    }

                    var type = String(item.type || 'message');
                    if (!messages[type]) {
                        messages[type] = [];
                    }
                    messages[type].push(String(item.message));
                });

                if (Object.keys(messages).length > 0) {
                    Joomla.renderMessages(messages);
                }
            }
            cbAnimateSaveButton();
            if (typeof onSuccess === 'function') {
                onSuccess(payload);
            }
        })
        .catch(function(error) {
            if (typeof onError === 'function') {
                onError(error && error.message ? error.message : cbSaveFailedMessage);
                return;
            }
            alert(error && error.message ? error.message : cbSaveFailedMessage);
        })
        .finally(function() {
            cbDismissTransientTooltips();
            if (triggerElement && typeof triggerElement.blur === 'function') {
                triggerElement.blur();
            }
            cbState.ajaxBusy = false;
        });
}
