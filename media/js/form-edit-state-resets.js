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

import { cbApplyListStateColorPreview, cbSyncNativePickerFromTextInput } from 'com_contentbuilderng.form-edit-colors';
import { cbFormEditConfig } from 'com_contentbuilderng.form-edit-config';
import { cbHandleDirtyInteraction } from 'com_contentbuilderng.form-edit-dirty-tracking';

const cbListStatePalette = Object.freeze(['60E309', 'FF9800', 'FCFC00', 'FC0000']);

export function cbSetListStateField(field, value) {
    if (!field) {
        return;
    }

    if (field.type === 'checkbox') {
        field.checked = !!value;
    } else {
        field.value = String(value);
    }

    field.dispatchEvent(new Event('change', { bubbles: true }));
}

function cbResetListStateRow(row, index, published, color) {
    if (!row) {
        return;
    }

    var titles = Array.isArray(cbFormEditConfig.listStateDefaultTitles)
        ? cbFormEditConfig.listStateDefaultTitles
        : [];
    var publishedInput = row.querySelector('input[name$="[published]"]');
    var titleInput = row.querySelector('input[name$="[title]"]');
    var colorInput = row.querySelector('input[data-cb-color-text="1"]');
    var actionInput = row.querySelector('select[name$="[action]"]');

    cbSetListStateField(publishedInput, published);
    cbSetListStateField(titleInput, titles[index - 1] || ('State ' + index));
    cbSetListStateField(colorInput, color);
    cbSetListStateField(actionInput, '');

    if (colorInput) {
        cbApplyListStateColorPreview(colorInput);
        cbSyncNativePickerFromTextInput(colorInput);
        colorInput.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

function cbDisableListStateDisplay() {
    cbSetListStateField(document.getElementById('list_state'), false);
}

function cbClearListStatePermissions() {
    var selector = [
        'input[type="checkbox"][name^="jform[perms_fe]"][name$="[state]"]',
        'input[type="checkbox"][name="jform[own_fe][state]"]'
    ].join(',');

    document.querySelectorAll(selector).forEach(function(input) {
        cbSetListStateField(input, false);
    });
}

function cbApplyListStatesReset(action) {
    var confirmMessages = {
        inactive: cbFormEditConfig.text.listStatesResetInactiveConfirm,
        palette: cbFormEditConfig.text.listStatesResetPaletteConfirm,
        disable: cbFormEditConfig.text.listStatesResetDisableConfirm,
        full: cbFormEditConfig.text.listStatesResetFullConfirm
    };

    if (!confirmMessages[action] || !window.confirm(confirmMessages[action])) {
        return;
    }

    var rows = Array.from(document.querySelectorAll('[data-cb-list-state-row]'));

    if (action === 'inactive') {
        rows.forEach(function(row, rowIndex) {
            var publishedInput = row.querySelector('input[name$="[published]"]');
            if (!publishedInput || !publishedInput.checked) {
                cbResetListStateRow(row, rowIndex + 1, false, 'FFFFFF');
            }
        });
    } else if (action === 'palette' || action === 'full') {
        rows.forEach(function(row, rowIndex) {
            var color = cbListStatePalette[rowIndex] || 'FFFFFF';
            cbResetListStateRow(row, rowIndex + 1, rowIndex < cbListStatePalette.length, color);
        });

        if (action === 'full') {
            cbDisableListStateDisplay();
            cbClearListStatePermissions();
        }
    } else if (action === 'disable') {
        rows.forEach(function(row) {
            cbSetListStateField(row.querySelector('input[name$="[published]"]'), false);
        });
        cbDisableListStateDisplay();
        cbClearListStatePermissions();
    }

    cbHandleDirtyInteraction();
    window.setTimeout(function() {
        Joomla.submitbutton('form.apply');
    }, 0);
}

document.addEventListener('click', function(event) {
    var eventPath = typeof event.composedPath === 'function' ? event.composedPath() : [];
    var button = event.target && event.target.closest
        ? event.target.closest('[data-cb-list-states-reset]')
        : null;

    if (!button) {
        button = eventPath.find(function(candidate) {
            return candidate && candidate.matches
                && candidate.matches('[data-cb-list-states-reset]');
        }) || null;
    }

    var resetAction = button
        ? String(button.getAttribute('data-cb-list-states-reset') || '')
        : '';

    if (!resetAction) {
        var resetByButtonId = {
            'state_reset_inactive': 'inactive',
            'state_reset_palette': 'palette',
            'state_reset_disable': 'disable',
            'state_reset_full': 'full'
        };
        var resetHost = eventPath.find(function(candidate) {
            if (!candidate || typeof candidate.id !== 'string') {
                return false;
            }
            return Object.keys(resetByButtonId).some(function(name) {
                return candidate.id === name || candidate.id.endsWith('-' + name);
            });
        }) || null;

        if (resetHost) {
            Object.keys(resetByButtonId).some(function(name) {
                if (resetHost.id === name || resetHost.id.endsWith('-' + name)) {
                    resetAction = resetByButtonId[name];
                    return true;
                }
                return false;
            });
        }
    }

    if (!resetAction) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    cbApplyListStatesReset(resetAction);
}, true);
