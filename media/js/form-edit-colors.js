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

function cbNormalizeColorForPreview(value) {
    if (typeof value !== 'string') {
        return '';
    }

    var hex = value.trim().replace(/^#/, '');

    if (/^[0-9a-fA-F]{3}$/.test(hex)) {
        return (
            hex.charAt(0) + hex.charAt(0) +
            hex.charAt(1) + hex.charAt(1) +
            hex.charAt(2) + hex.charAt(2)
        ).toUpperCase();
    }

    if (/^[0-9a-fA-F]{6}$/.test(hex)) {
        return hex.toUpperCase();
    }

    return '';
}

function cbNormalizeColorForNativePicker(value) {
    var hex = cbNormalizeColorForPreview(value);
    return hex ? '#' + hex : '';
}

function cbSyncTextInputToColorisFormat(textInput) {
    if (!textInput) {
        return;
    }

    var normalized = cbNormalizeColorForNativePicker(textInput.value);

    if (normalized) {
        textInput.value = normalized.toUpperCase();
    }
}

function cbUpdateColorisDefaultFromInput(input) {
    if (!input || typeof window.Coloris !== 'function') {
        return;
    }

    cbSyncTextInputToColorisFormat(input);
    var normalized = cbNormalizeColorForNativePicker(input.value);

    if (!normalized) {
        return;
    }

    window.Coloris({
        defaultColor: normalized
    });
}

function cbPreviewTextColor(hex) {
    var red = parseInt(hex.substr(0, 2), 16);
    var green = parseInt(hex.substr(2, 2), 16);
    var blue = parseInt(hex.substr(4, 2), 16);
    var luminance = ((red * 299) + (green * 587) + (blue * 114)) / 1000;
    return luminance >= 160 ? '#000000' : '#FFFFFF';
}

export function cbApplyListStateColorPreview(input) {
    if (!input) {
        return;
    }

    var hex = cbNormalizeColorForPreview(input.value);
    var previewColor = hex ? '#' + hex : '';
    var colorisField = input.closest ? input.closest('.clr-field') : null;

    if (!hex) {
        input.style.backgroundColor = '';
        input.style.color = '';
    } else {
        input.style.backgroundColor = previewColor;
        input.style.color = cbPreviewTextColor(hex);
    }

    if (colorisField) {
        colorisField.style.color = previewColor;
        colorisField.style.setProperty('--clr-color', previewColor);

        var colorisButton = colorisField.querySelector('button');
        if (colorisButton) {
            colorisButton.style.color = previewColor;
            colorisButton.style.backgroundColor = previewColor;
        }
    }
}

export function cbSyncNativePickerFromTextInput(textInput) {
    if (!textInput) {
        return;
    }

    var pickerId = textInput.getAttribute('data-cb-color-picker-target');

    if (!pickerId) {
        return;
    }

    var picker = document.getElementById(pickerId);

    if (!picker) {
        return;
    }

    var normalized = cbNormalizeColorForNativePicker(textInput.value);

    if (normalized) {
        picker.value = normalized;
    }
}

function cbSyncTextInputFromNativePicker(pickerInput) {
    if (!pickerInput) {
        return;
    }

    var textId = pickerInput.getAttribute('data-cb-color-target');

    if (!textId) {
        return;
    }

    var textInput = document.getElementById(textId);

    if (!textInput) {
        return;
    }

    textInput.value = pickerInput.value.toUpperCase();
    cbApplyListStateColorPreview(textInput);
}

function cbInitListStateColorControls() {
    var inputs = document.querySelectorAll('input[data-cb-color-text="1"]');

    for (var i = 0; i < inputs.length; i++) {
        cbSyncTextInputToColorisFormat(inputs[i]);
        cbApplyListStateColorPreview(inputs[i]);
        cbSyncNativePickerFromTextInput(inputs[i]);
    }
}



function cbInitColoris() {
    if (cbState.colorisConfigured) {
        return;
    }

    if (typeof window.Coloris !== 'function') {
        if (cbState.colorisInitRetries < 12) {
            cbState.colorisInitRetries++;
            window.setTimeout(cbInitColoris, 250);
        }
        return;
    }

    window.Coloris({
        el: 'input[data-cb-color-text="1"]',
        alpha: false,
        format: 'hex',
        clearButton: false,
        themeMode: 'light',
        defaultColor: '#FFFFFF'
    });
    cbState.colorisConfigured = true;
}

document.addEventListener('DOMContentLoaded', cbInitListStateColorControls);

document.addEventListener('DOMContentLoaded', cbInitColoris);

window.addEventListener('load', cbInitListStateColorControls);

window.addEventListener('load', cbInitColoris);

document.addEventListener('shown.bs.tab', cbInitListStateColorControls);

document.addEventListener('shown.bs.tab', cbInitColoris);

document.addEventListener('pointerdown', function(event) {
    if (event.target && event.target.matches('input[data-cb-color-text="1"]')) {
        cbUpdateColorisDefaultFromInput(event.target);
    }
}, true);

document.addEventListener('focusin', function(event) {
    if (event.target && event.target.matches('input[data-cb-color-text="1"]')) {
        cbUpdateColorisDefaultFromInput(event.target);
    }
});

document.addEventListener('input', function(event) {
    if (event.target && event.target.matches('input[data-cb-color-text="1"]')) {
        cbApplyListStateColorPreview(event.target);
        cbSyncNativePickerFromTextInput(event.target);
        cbUpdateColorisDefaultFromInput(event.target);
        return;
    }

    if (event.target && event.target.matches('input[data-cb-color-picker="1"]')) {
        cbSyncTextInputFromNativePicker(event.target);
    }
});

document.addEventListener('change', function(event) {
    if (event.target && event.target.matches('input[data-cb-color-text="1"]')) {
        cbApplyListStateColorPreview(event.target);
        cbSyncNativePickerFromTextInput(event.target);
        return;
    }

    if (event.target && event.target.matches('input[data-cb-color-picker="1"]')) {
        cbSyncTextInputFromNativePicker(event.target);
    }
});

window.setTimeout(cbInitListStateColorControls, 300);

window.setTimeout(cbInitListStateColorControls, 1200);

window.setTimeout(cbInitColoris, 300);

window.setTimeout(cbInitColoris, 1200);
