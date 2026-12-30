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
import { cbGetEditorFieldValue, cbSetEditorFieldValue } from 'com_contentbuilderng.form-edit-editors';
import { cbQueueDetailsSampleGeneration, cbTemplateHasContent } from 'com_contentbuilderng.form-edit-samples';
import { cbSetListStateField } from 'com_contentbuilderng.form-edit-state-resets';

function cbSetNamedCheckbox(name, checked) {
    var field = document.querySelector('input[type="checkbox"][name="jform[' + name + ']"], input[type="checkbox"]#' + name);
    cbSetListStateField(field, checked);
}

function cbClearFrontendPermissions(actions) {
    actions.forEach(function(action) {
        var selector = [
            'input[type="checkbox"][name^="jform[perms_fe]"][name$="[' + action + ']"]',
            'input[type="checkbox"][name="jform[own_fe][' + action + ']"]'
        ].join(',');
        document.querySelectorAll(selector).forEach(function(input) {
            cbSetListStateField(input, false);
        });
    });
}

function cbApplyTemplateAction(context, action) {
    var confirmKey = context + (action === 'display'
        ? 'ResetDisplayConfirm'
        : action === 'regenerate'
            ? 'RegenerateConfirm'
            : action === 'disable'
                ? 'DisableConfirm'
                : 'ResetFullConfirm');
    var message = cbFormEditConfig.text[confirmKey] || '';

    if (action === 'regenerate') {
        var templateField = context === 'details' ? 'details_template' : 'editable_template';
        if (!cbTemplateHasContent(cbGetEditorFieldValue(templateField))) {
            message = '';
        }
    }

    if (message && !window.confirm(message)) {
        return;
    }

    if (action === 'display') {
        if (context === 'details') {
            cbSetNamedCheckbox('cb_show_details_top_bar', true);
            cbSetNamedCheckbox('cb_show_details_bottom_bar', false);
        } else {
            cbSetNamedCheckbox('cb_show_top_bar', true);
            cbSetNamedCheckbox('cb_show_bottom_bar', false);
        }
    } else if (action === 'regenerate') {
        if (context === 'details') {
            cbQueueDetailsSampleGeneration(null);
        } else {
            var flag = document.getElementById('cb_create_editable_sample_flag');
            if (flag) {
                flag.value = '1';
            }
        }
    } else if (action === 'disable') {
        if (context === 'details') {
            cbClearFrontendPermissions(['view']);
        } else {
            cbSetNamedCheckbox('edit_button', false);
            cbClearFrontendPermissions(['edit']);
        }
    } else if (action === 'full') {
        if (context === 'details') {
            cbSetEditorFieldValue('details_template', '');
            cbSetEditorFieldValue('details_prepare', '');
            cbSetNamedCheckbox('details_template_locked', false);
            cbSetNamedCheckbox('cb_show_details_top_bar', false);
            cbSetNamedCheckbox('cb_show_details_bottom_bar', false);
            cbClearFrontendPermissions(['view']);
        } else {
            cbSetEditorFieldValue('editable_template', '');
            cbSetEditorFieldValue('editable_prepare', '');
            cbSetNamedCheckbox('editable_template_locked', false);
            cbSetNamedCheckbox('cb_show_top_bar', false);
            cbSetNamedCheckbox('cb_show_bottom_bar', false);
            cbSetNamedCheckbox('edit_button', false);
            cbSetNamedCheckbox('new_button', false);
            cbClearFrontendPermissions(['edit', 'new']);
        }
    }

    cbHandleDirtyInteraction();
    window.setTimeout(function() {
        Joomla.submitbutton('form.apply');
    }, 0);
}

document.addEventListener('click', function(event) {
    var path = typeof event.composedPath === 'function' ? event.composedPath() : [];
    var button = event.target && event.target.closest
        ? event.target.closest('[data-cb-template-action]')
        : null;
    if (!button) {
        button = path.find(function(candidate) {
            return candidate && candidate.matches && candidate.matches('[data-cb-template-action]');
        }) || null;
    }

    var encoded = button ? String(button.getAttribute('data-cb-template-action') || '') : '';
    if (!encoded) {
        var names = ['details_reset_display', 'details_regenerate_template', 'details_disable', 'details_reset_full',
            'edit_reset_display', 'edit_regenerate_template', 'edit_disable', 'edit_reset_full'];
        var host = path.find(function(candidate) {
            return candidate && typeof candidate.id === 'string' && names.some(function(name) {
                return candidate.id === name || candidate.id.endsWith('-' + name);
            });
        });
        if (host) {
            var name = names.find(function(candidate) {
                return host.id === candidate || host.id.endsWith('-' + candidate);
            });
            var parts = name.split('_');
            encoded = parts[0] + ':' + (name.indexOf('reset_display') !== -1 ? 'display'
                : name.indexOf('regenerate') !== -1 ? 'regenerate'
                    : name.indexOf('reset_full') !== -1 ? 'full' : 'disable');
        }
    }

    if (!encoded || encoded.indexOf(':') === -1) {
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    var parts = encoded.split(':');
    cbApplyTemplateAction(parts[0], parts[1]);
}, true);

document.addEventListener('click', function(event) {
    var path = typeof event.composedPath === 'function' ? event.composedPath() : [];
    var button = event.target && event.target.closest
        ? event.target.closest('[data-cb-content-reset]')
        : null;
    if (!button) {
        button = path.find(function(candidate) {
            return candidate && candidate.matches && candidate.matches('[data-cb-content-reset]');
        }) || null;
    }
    var context = button ? String(button.getAttribute('data-cb-content-reset') || '') : '';
    if (!context) {
        var host = path.find(function(candidate) {
            return candidate && typeof candidate.id === 'string'
                && (candidate.id === 'intro_reset' || candidate.id.endsWith('-intro_reset')
                    || candidate.id === 'article_reset' || candidate.id.endsWith('-article_reset'));
        });
        if (host) {
            context = host.id.indexOf('intro_reset') !== -1 ? 'intro' : 'article';
        }
    }
    if (!context) {
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    if (context === 'intro') {
        if (!window.confirm(cbFormEditConfig.text.resetIntroConfirm || '')) {
            return;
        }
        cbSetEditorFieldValue('intro_text', '');
        cbHandleDirtyInteraction();
        window.setTimeout(function() { Joomla.submitbutton('form.apply'); }, 0);
    } else if (typeof window.cbResetArticleOptions === 'function') {
        window.cbResetArticleOptions();
    }
}, true);
