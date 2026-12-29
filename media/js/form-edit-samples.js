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

import { cbFormEditConfig } from 'com_contentbuilderng.form-edit-config';
import { cbHandleDirtyInteraction } from 'com_contentbuilderng.form-edit-dirty-tracking';
import { cbGetEditorFieldValue } from 'com_contentbuilderng.form-edit-editors';

export function cbQueueDetailsSampleGeneration(button) {
    var hiddenFlag = document.getElementById('cb_create_sample_flag');
    if (!hiddenFlag) {
        return;
    }

    hiddenFlag.value = '1';

    if (button) {
        button.classList.remove('btn-outline-secondary');
        button.classList.add('btn-success');
    }

    var hint = document.getElementById('cb_create_sample_hint');
    if (hint) {
        hint.classList.remove('d-none');
    }

    cbHandleDirtyInteraction();
}

export function cbTemplateHasContent(rawValue) {
    if (typeof rawValue !== 'string' || !rawValue.trim()) {
        return false;
    }

    // Strip tags via regex instead of DOM innerHTML: setting innerHTML can
    // still fire handlers such as onerror/onload even on a detached node,
    // so this avoids that sink entirely for a simple "has visible text?" check.
    var text = rawValue
        .replace(/<(script|style)\b[^>]*>[\s\S]*?<\/\1>/gi, ' ')
        .replace(/<[^>]*>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/\u00a0/g, ' ')
        .trim();

    if (text !== '') {
        return true;
    }

    return /<(img|table|iframe|video|audio|svg|object|embed|canvas|hr)\b/i.test(rawValue);
}

function cbQueueEditableSampleGeneration(button) {
    var hiddenFlag = document.getElementById('cb_create_editable_sample_flag');
    if (!hiddenFlag) {
        return;
    }

    var currentTemplate = cbGetEditorFieldValue('editable_template');
    if (cbTemplateHasContent(currentTemplate)) {
        var shouldContinue = confirm(cbFormEditConfig.text.initialiseOverwriteConfirm);
        if (!shouldContinue) {
            return;
        }
    }

    hiddenFlag.value = '1';

    if (button) {
        button.classList.remove('btn-outline-secondary');
        button.classList.add('btn-success');
    }

    var hint = document.getElementById('cb_create_editable_sample_hint');
    if (hint) {
        hint.classList.remove('d-none');
    }

    cbHandleDirtyInteraction();
}

export function cbQueueEmailAdminSampleGeneration(button) {
    var hiddenFlag = document.getElementById('cb_email_admin_create_sample_flag');
    if (!hiddenFlag) {
        return;
    }

    var currentTemplate = cbGetEditorFieldValue('email_admin_template');
    if (cbTemplateHasContent(currentTemplate)) {
        var shouldContinue = confirm(cbFormEditConfig.text.initialiseOverwriteConfirm);
        if (!shouldContinue) {
            return;
        }
    }

    hiddenFlag.value = '1';

    if (button) {
        button.classList.remove('btn-outline-secondary');
        button.classList.add('btn-success');
    }

    var hint = document.getElementById('cb_email_admin_create_sample_hint');
    if (hint) {
        hint.classList.remove('d-none');
    }

    cbHandleDirtyInteraction();
}

export function cbQueueEmailUserSampleGeneration(button) {
    var hiddenFlag = document.getElementById('cb_email_create_sample_flag');
    if (!hiddenFlag) {
        return;
    }

    var currentTemplate = cbGetEditorFieldValue('email_template');
    if (cbTemplateHasContent(currentTemplate)) {
        var shouldContinue = confirm(cbFormEditConfig.text.initialiseOverwriteConfirm);
        if (!shouldContinue) {
            return;
        }
    }

    hiddenFlag.value = '1';

    if (button) {
        button.classList.remove('btn-outline-secondary');
        button.classList.add('btn-success');
    }

    var hint = document.getElementById('cb_email_create_sample_hint');
    if (hint) {
        hint.classList.remove('d-none');
    }

    cbHandleDirtyInteraction();
}
