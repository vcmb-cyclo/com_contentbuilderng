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

import { cbSaveAnimationDurationMs, cbState } from 'com_contentbuilderng.form-edit-config';
import { cbGetSaveButtons, cbSetSaveButtonsEnabled } from 'com_contentbuilderng.form-edit-save-buttons';

export function cbAnimateSaveButton() {
    var shouldRestoreDisabled = !cbState.dirtyState;
    var targets = cbGetSaveButtons();

    if (!targets.length) {
        return;
    }

    cbSetSaveButtonsEnabled(true);

    targets.forEach(function(el) {
        el.classList.remove('cb-save-animate');
        void el.offsetWidth;
        el.classList.add('cb-save-animate');

        if (el.parentElement && el.parentElement.classList) {
            el.parentElement.classList.remove('cb-save-animate');
            void el.parentElement.offsetWidth;
            el.parentElement.classList.add('cb-save-animate');
        }
    });

    if (cbState.saveButtonTimer) {
        window.clearTimeout(cbState.saveButtonTimer);
        cbState.saveButtonTimer = null;
    }

    cbState.saveButtonTimer = window.setTimeout(function() {
        targets.forEach(function(el) {
            el.classList.remove('cb-save-animate');
            if (el.parentElement && el.parentElement.classList) {
                el.parentElement.classList.remove('cb-save-animate');
            }
        });

        if (shouldRestoreDisabled) {
            cbSetSaveButtonsEnabled(false);
        }
    }, cbSaveAnimationDurationMs);
}

export function cbInitBootstrapTooltips(root) {
    if (!window.bootstrap || typeof window.bootstrap.Tooltip !== 'function') {
        return;
    }

    (root || document).querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function(el) {
        if (!window.bootstrap.Tooltip.getInstance(el)) {
            new window.bootstrap.Tooltip(el);
        }
    });
}

export function cbDismissTransientTooltips() {
    if (window.bootstrap && typeof window.bootstrap.Tooltip === 'function') {
        document.querySelectorAll('[data-bs-toggle="tooltip"], .hasTip, .editlinktip, .js-grid-item-action').forEach(function(el) {
            var instance = window.bootstrap.Tooltip.getInstance(el);
            if (instance && typeof instance.hide === 'function') {
                instance.hide();
            }
        });
    }

    document.querySelectorAll('.tooltip.show').forEach(function(el) {
        el.classList.remove('show');
        el.setAttribute('aria-hidden', 'true');
    });
}
