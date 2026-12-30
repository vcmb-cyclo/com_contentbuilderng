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

import { cbBreezingFormsEditableToken, cbEditByTypeEnableConfirm, cbIsBreezingFormsType } from 'com_contentbuilderng.form-edit-config';
import { cbGetEditorFieldValue, cbSetEditorFieldValue } from 'com_contentbuilderng.form-edit-editors';

function cbIsBreezingFormsPlaceholder(value) {
    return /^\s*\{BreezingForms\s*:[^}]+\}\s*$/i.test(String(value || ''));
}

export function cbNormalizeEditableTemplateForEditByType() {
    var checkbox = document.getElementById('edit_by_type');
    if (!checkbox) {
        return;
    }

    if (checkbox.checked) {
        if (cbIsBreezingFormsType && cbBreezingFormsEditableToken.trim() !== '') {
            var currentEditableTemplate = cbGetEditorFieldValue('editable_template');
            if (String(currentEditableTemplate || '') !== String(cbBreezingFormsEditableToken || '')) {
                cbSetEditorFieldValue('editable_template', cbBreezingFormsEditableToken);
            }
        }
        return;
    }

    var currentTemplate = cbGetEditorFieldValue('editable_template');
    if (cbIsBreezingFormsPlaceholder(currentTemplate)) {
        cbSetEditorFieldValue('editable_template', '');
    }
}

export function cbHandleEditByTypeToggle(checkbox) {
    if (!checkbox) {
        return;
    }

    if (checkbox.checked && cbIsBreezingFormsType) {
        var confirmed = confirm(cbEditByTypeEnableConfirm);
        if (!confirmed) {
            checkbox.checked = false;
            return;
        }
    }

    cbNormalizeEditableTemplateForEditByType();
}
