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

import { cbGetEditorFieldValue, cbSetEditorFieldValue } from 'com_contentbuilderng.form-edit-editors';

function cbGetPrepareExamplesModalElement() {
    var modalElement = document.getElementById('cb-prepare-examples-modal');
    if (!modalElement) {
        return null;
    }

    if (modalElement.parentNode !== document.body) {
        document.body.appendChild(modalElement);
    }

    return modalElement;
}

export function cbOpenPrepareExamples(triggerElement) {
    var modalElement = cbGetPrepareExamplesModalElement();
    if (!modalElement || !window.bootstrap || typeof window.bootstrap.Modal !== 'function') {
        return;
    }

    if (triggerElement && window.bootstrap && typeof window.bootstrap.Tooltip === 'function') {
        var tooltipInstance = window.bootstrap.Tooltip.getInstance(triggerElement);
        if (tooltipInstance && typeof tooltipInstance.hide === 'function') {
            tooltipInstance.hide();
        }
    }

    window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
}

function cbAppendLineToEditorField(fieldName, line) {
    var current = cbGetEditorFieldValue(fieldName);
    var next = String(current || '');

    if (next && !/(\r\n|\r|\n)$/.test(next)) {
        next += '\n';
    }

    next += String(line || '');
    cbSetEditorFieldValue(fieldName, next);
}

export function cbInsertEditablePrepareSnippet() {
    cbInsertPrepareSnippet('editable_prepare', 'cb_editable_prepare_snippet_select', 'cb_editable_prepare_slot', 'cb_editable_prepare_effect_select', 'cb_editable_prepare_snippet_hint');
}

export function cbInsertDetailsPrepareSnippet() {
    cbInsertPrepareSnippet('details_prepare', 'cb_details_prepare_snippet_select', 'cb_details_prepare_slot', 'cb_details_prepare_effect_select', 'cb_details_prepare_snippet_hint');
}

function cbGetPrepareSnippetSlot(radioName) {
    if (!radioName) {
        return 'value';
    }

    var checked = document.querySelector('input[name="' + radioName + '"]:checked');
    if (!checked) {
        return 'value';
    }

    return String(checked.value || '').toLowerCase() === 'label' ? 'label' : 'value';
}

function cbBuildPrepareSnippetWithEffect(sourcePath, effectName) {
    var effect = String(effectName || 'none').toLowerCase();
    var expression = sourcePath;

    switch (effect) {
        case 'bold':
            expression = '"<b>".' + sourcePath + '."</b>"';
            break;
        case 'red':
            expression = '"<span style=\\"color:#dc3545\\">".' + sourcePath + '."</span>"';
            break;
        case 'italic':
            expression = '"<i>".' + sourcePath + '."</i>"';
            break;
        case 'gray':
            expression = '"<span style=\\"color:#6c757d\\">".' + sourcePath + '."</span>"';
            break;
        case 'negativered':
            expression = '(is_numeric((string) ' + sourcePath + ') && (float) ' + sourcePath + ' < 0) ? "<span style=\\"color:#dc3545\\">".' + sourcePath + '."</span>" : ' + sourcePath;
            break;
        case 'eurosuffix':
            expression = '((string) ' + sourcePath + ') . " €"';
            break;
        case 'upper':
            expression = 'strtoupper((string) ' + sourcePath + ')';
            break;
        case 'lower':
            expression = 'strtolower((string) ' + sourcePath + ')';
            break;
        case 'blink':
            expression = '"<span class=\\"cb-prepare-blink\\">".' + sourcePath + '."</span>"';
            break;
        case 'truncate10':
            expression = '(mb_strlen((string) ' + sourcePath + ') > 10) ? mb_substr((string) ' + sourcePath + ', 0, 10) . "..." : (string) ' + sourcePath;
            break;
        case 'none':
        default:
            expression = sourcePath;
            break;
    }

    return sourcePath + ' = ' + expression + ';';
}

function cbInsertPrepareSnippet(fieldName, selectId, slotRadioName, effectSelectId, hintId) {
    var select = document.getElementById(selectId);
    if (!select) {
        return;
    }

    var baseItemPath = String(select.value || '').trim();
    if (!baseItemPath) {
        return;
    }

    var slot = cbGetPrepareSnippetSlot(slotRadioName);
    var sourcePath = baseItemPath + '["' + slot + '"]';
    var effect = 'none';
    var effectSelect = effectSelectId ? document.getElementById(effectSelectId) : null;
    if (effectSelect) {
        effect = String(effectSelect.value || 'none');
    }

    var snippet = cbBuildPrepareSnippetWithEffect(sourcePath, effect);
    cbAppendLineToEditorField(fieldName, snippet);

    var hint = document.getElementById(hintId);
    if (hint) {
        hint.classList.remove('d-none');
    }
}

export function cbAutoSizeSelectToContent(selectId) {
    var select = document.getElementById(selectId);
    if (!select || !select.options) {
        return;
    }

    var maxChars = 0;
    Array.prototype.forEach.call(select.options, function(option) {
        var length = String((option && option.text) ? option.text : '').trim().length;
        if (length > maxChars) {
            maxChars = length;
        }
    });

    if (maxChars < 1) {
        return;
    }

    var widthCh = Math.min(Math.max(maxChars + 4, 12), 42);
    select.style.width = widthCh + 'ch';
    select.style.minWidth = '12ch';
    select.style.maxWidth = '42ch';
}
