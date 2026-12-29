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
import { cbEnsureEditorDirtyTracking, cbSerializeTrackedEditorState } from 'com_contentbuilderng.form-edit-dirty-editors';
import { cbGetEditorFieldValue } from 'com_contentbuilderng.form-edit-editors';
import { cbNeutralizeHiddenHeaderDropdown, cbSetAuditButtonEnabled, cbSetSaveButtonsEnabled } from 'com_contentbuilderng.form-edit-save-buttons';









export function cbShouldIgnoreDirtyField(field) {
    if (!field) {
        return false;
    }

    var name = String(field.name || '');

    return name === 'limit'
        && String(field.id || '') === 'limit'
        && typeof field.closest === 'function'
        && !!field.closest('.cb-form-elements-pagination');
}

function cbShouldTrackField(field) {
    if (!field || field.disabled || cbShouldIgnoreDirtyField(field)) {
        return false;
    }

    var name = String(field.name || '');
    if (name === '' || name === 'cid[]') {
        return false;
    }

    var type = String(field.type || '').toLowerCase();

    if (type === 'hidden' && field.dataset.cbDirtyTrack === 'true') {
        return true;
    }

    if (
        type === 'hidden' &&
        /^(cb_create_sample_flag|cb_create_editable_sample_flag|cb_email_admin_create_sample_flag|cb_email_create_sample_flag)$/.test(String(field.id || ''))
    ) {
        return true;
    }

    if (type === 'hidden' || type === 'submit' || type === 'button' || type === 'reset' || type === 'file') {
        return false;
    }

    return true;
}

export function cbExtractSimpleJformFieldName(name) {
    var match = String(name || '').match(/^jform\[([^\]]+)\]$/);
    return match && match[1] ? match[1] : '';
}

function cbSerializeTrackedFormState(form) {
    if (!form || !form.elements) {
        return '';
    }

    var parts = [];
    var editorKeys = {};

    for (var i = 0; i < form.elements.length; i++) {
        var field = form.elements[i];

        if (!cbShouldTrackField(field)) {
            continue;
        }

        var type = String(field.type || '').toLowerCase();
        var key = String(field.name || '');
        var editorFieldName = cbExtractSimpleJformFieldName(key);

        if (type === 'checkbox' || type === 'radio') {
            parts.push(key + '=' + (field.checked ? '1' : '0'));
            continue;
        }

        if (field.tagName && String(field.tagName).toLowerCase() === 'select' && field.multiple) {
            var selected = [];
            for (var j = 0; j < field.options.length; j++) {
                if (field.options[j].selected) {
                    selected.push(field.options[j].value);
                }
            }
            parts.push(key + '=' + selected.join('|'));
            continue;
        }

        if (editorFieldName && !editorKeys[key]) {
            var editorValue = cbGetEditorFieldValue(editorFieldName);
            var textarea = document.getElementById('jform_' + editorFieldName);

            if (
                textarea &&
                textarea.tagName &&
                String(textarea.tagName).toLowerCase() === 'textarea' &&
                editorValue !== String(field.value || '')
            ) {
                parts.push(key + '=' + editorValue);
                editorKeys[key] = true;
                continue;
            }
        }

        parts.push(key + '=' + String(field.value || ''));
    }

    return parts.join('\n');
}

export function cbSetDirtyState(isDirty) {
    cbState.dirtyState = !!isDirty;
    cbSetSaveButtonsEnabled(cbState.dirtyState);
    // The audit reads the saved configuration: keep it out of reach while
    // unsaved changes could contradict its report.
    cbSetAuditButtonEnabled(!cbState.dirtyState);
}

export function cbBypassDirtyBeforeUnload() {
    cbState.dirtyBypassBeforeUnload = true;
    cbSetDirtyState(false);
}

export function cbHandleDirtyInteraction(event) {
    if (event && event.target && cbShouldIgnoreDirtyField(event.target)) {
        return;
    }

    cbState.dirtyUserInteracted = true;
    cbRefreshDirtyState();
}

function cbStabilizeDirtySnapshot() {
    if (cbState.dirtyUserInteracted) {
        cbRefreshDirtyState();
        return;
    }

    cbMarkDirtySnapshot();
}

export function cbRefreshDirtyState() {
    var form = document.getElementById('adminForm') || document.adminForm;
    if (!form) {
        return;
    }

    var currentState = cbSerializeTrackedFormState(form);

    if (!cbState.dirtyUserInteracted) {
        if (currentState !== cbState.dirtySnapshot) {
            cbState.dirtySnapshot = currentState;
        }

        cbSetDirtyState(false);
        return;
    }

    cbSetDirtyState(currentState !== cbState.dirtySnapshot);
}

function cbMarkDirtySnapshot() {
    var form = document.getElementById('adminForm') || document.adminForm;
    if (!form) {
        return;
    }

    cbState.dirtySnapshot = cbSerializeTrackedFormState(form);
    cbSetDirtyState(false);
}

function cbInitDirtyTracking() {
    cbNeutralizeHiddenHeaderDropdown();

    var form = document.getElementById('adminForm') || document.adminForm;
    if (!form || cbState.dirtyTrackingInitialized) {
        return;
    }

    cbState.dirtyTrackingInitialized = true;
    cbMarkDirtySnapshot();

    form.addEventListener('input', cbHandleDirtyInteraction, true);
    form.addEventListener('change', cbHandleDirtyInteraction, true);
    cbEnsureEditorDirtyTracking(form);
    window.setTimeout(function() {
        cbEnsureEditorDirtyTracking(form);
        cbStabilizeDirtySnapshot();
    }, 250);
    window.setTimeout(function() {
        cbEnsureEditorDirtyTracking(form);
        cbStabilizeDirtySnapshot();
    }, 1000);
    window.setTimeout(function() {
        cbEnsureEditorDirtyTracking(form);
        cbStabilizeDirtySnapshot();
    }, 1600);
    window.addEventListener('focus', cbRefreshDirtyState);
    document.addEventListener('visibilitychange', cbRefreshDirtyState);

    if (!cbState.editorObserver && typeof MutationObserver === 'function') {
        cbState.editorObserver = new MutationObserver(function() {
            cbEnsureEditorDirtyTracking(form);
        });
        cbState.editorObserver.observe(form, {
            childList: true,
            subtree: true
        });
    }

    if (!cbState.editorPollHandle) {
        cbState.editorPollHandle = window.setInterval(function() {
            if (document.visibilityState === 'hidden') {
                return;
            }

            var editorState = cbSerializeTrackedEditorState(form);
            if (editorState !== '') {
                cbRefreshDirtyState();
            }
        }, 600);
    }

    window.addEventListener('beforeunload', function(event) {
        if (cbState.dirtyBypassBeforeUnload) {
            return;
        }

        if (!cbState.dirtyState) {
            return;
        }

        event.preventDefault();
        event.returnValue = '';
    });
}

document.addEventListener('DOMContentLoaded', cbInitDirtyTracking);
