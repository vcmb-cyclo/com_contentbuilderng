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

import { cbExtractSimpleJformFieldName, cbHandleDirtyInteraction } from 'com_contentbuilderng.form-edit-dirty-tracking';

export function cbGetJoomlaEditorInstance(fieldName) {
    var editorId = 'jform_' + fieldName;
    var api = window.JoomlaEditor;

    if (api && typeof api.get === 'function') {
        var joomlaInstance = api.get(editorId) || api.get(fieldName) || null;
        if (joomlaInstance) {
            return joomlaInstance;
        }
    }

    var codeMirrorHost = document.querySelector('joomla-editor-codemirror textarea#' + editorId + ', joomla-editor-codemirror textarea[name="jform[' + fieldName + ']"]');
    if (codeMirrorHost && typeof codeMirrorHost.closest === 'function') {
        var codeMirrorElement = codeMirrorHost.closest('joomla-editor-codemirror');
        if (codeMirrorElement && codeMirrorElement.jEditor) {
            return codeMirrorElement.jEditor;
        }
    }

    if (window.tinymce && typeof window.tinymce.get === 'function') {
        var tinyInstance = window.tinymce.get(editorId);
        if (tinyInstance) {
            return tinyInstance;
        }
    }

    return null;
}

function cbGetCodeMirrorEditorView(fieldName) {
    var editorId = 'jform_' + fieldName;
    var textarea = document.getElementById(editorId) ||
        document.querySelector('textarea[name="jform[' + fieldName + ']"]');

    if (!textarea || typeof textarea.closest !== 'function') {
        return null;
    }

    var host = textarea.closest('joomla-editor-codemirror');
    if (!host) {
        return null;
    }

    if (host.instance) {
        return host.instance;
    }

    var editorDom = host.querySelector('.cm-editor');
    if (editorDom && editorDom.cmView && editorDom.cmView.view) {
        return editorDom.cmView.view;
    }

    return null;
}

export function cbBindCodeMirrorViewDirtyTracking(fieldName) {
    var editorView = cbGetCodeMirrorEditorView(fieldName);
    if (!editorView || editorView.__cbDirtyTrackingBound) {
        return 0;
    }

    editorView.__cbDirtyTrackingBound = true;

    var targets = [];
    if (editorView.dom) {
        targets.push(editorView.dom);
    }
    if (editorView.contentDOM && targets.indexOf(editorView.contentDOM) === -1) {
        targets.push(editorView.contentDOM);
    }

    targets.forEach(function(target) {
        if (!target || target.__cbDirtyTrackingListenersBound) {
            return;
        }

        target.__cbDirtyTrackingListenersBound = true;

        ['beforeinput', 'input', 'change', 'keyup', 'keydown', 'paste', 'cut'].forEach(function(eventName) {
            target.addEventListener(eventName, function() {
                window.requestAnimationFrame(cbHandleDirtyInteraction);
            }, true);
        });
    });

    return 1;
}

export function cbGetEditorInstancesFromFields(root) {
    var scope = root || document;
    var instances = [];
    var seen = {};

    scope.querySelectorAll('textarea[name^="jform["], input[name^="jform["]').forEach(function(field) {
        var fieldName = cbExtractSimpleJformFieldName(field.name || '');
        if (!fieldName) {
            return;
        }

        var instance = cbGetJoomlaEditorInstance(fieldName);
        if (!instance) {
            return;
        }

        var key = String(fieldName);
        if (seen[key]) {
            return;
        }

        seen[key] = true;
        instances.push(instance);
    });

    return instances;
}

export function cbGetEditorFieldValue(fieldName) {
    var value = '';
    var instance = cbGetJoomlaEditorInstance(fieldName);

    if (instance) {
        if (typeof instance.getValue === 'function') {
            value = instance.getValue();
        } else if (typeof instance.getContent === 'function') {
            value = instance.getContent();
        }
    }

    if (!value || !String(value).trim()) {
        var input = document.querySelector('textarea[name="jform[' + fieldName + ']"], input[name="jform[' + fieldName + ']"]');
        if (input && typeof input.value === 'string') {
            value = input.value;
        }
    }

    return String(value || '');
}

export function cbSetEditorFieldValue(fieldName, value) {
    var stringValue = String(value || '');
    var updatedViaEditor = false;
    var instance = cbGetJoomlaEditorInstance(fieldName);

    if (instance) {
        var currentValue = '';
        if (typeof instance.getValue === 'function') {
            currentValue = String(instance.getValue() || '');
        } else if (typeof instance.getContent === 'function') {
            currentValue = String(instance.getContent() || '');
        }

        if (currentValue !== stringValue) {
            if (typeof instance.setValue === 'function') {
                instance.setValue(stringValue);
                updatedViaEditor = true;
            } else if (typeof instance.setContent === 'function') {
                instance.setContent(stringValue);
                updatedViaEditor = true;
            }
        }
    }

    if (!updatedViaEditor) {
        document.querySelectorAll('textarea[name="jform[' + fieldName + ']"], input[name="jform[' + fieldName + ']"]').forEach(function(input) {
            if (String(input.value || '') !== stringValue) {
                input.value = stringValue;
            }
        });
    }
}
