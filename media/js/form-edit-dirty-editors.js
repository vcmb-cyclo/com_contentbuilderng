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

import { cbExtractSimpleJformFieldName, cbHandleDirtyInteraction, cbRefreshDirtyState, cbShouldIgnoreDirtyField } from 'com_contentbuilderng.form-edit-dirty-tracking';
import { cbBindCodeMirrorViewDirtyTracking, cbGetEditorFieldValue, cbGetEditorInstancesFromFields, cbGetJoomlaEditorInstance } from 'com_contentbuilderng.form-edit-editors';

export function cbSerializeTrackedEditorState(form) {
    if (!form) {
        return '';
    }

    var parts = [];
    var seen = {};
    var fields = form.querySelectorAll('textarea[name^="jform["], input[name^="jform["]');

    fields.forEach(function(field) {
        var key = String(field.name || '');
        var fieldName = cbExtractSimpleJformFieldName(key);

        if (!fieldName || seen[key]) {
            return;
        }

        var textarea = document.getElementById('jform_' + fieldName);
        var hasEditorInstance = !!cbGetJoomlaEditorInstance(fieldName);
        var looksLikeEditorField = hasEditorInstance ||
            (
                textarea &&
                textarea.tagName &&
                String(textarea.tagName).toLowerCase() === 'textarea' &&
                (
                    textarea.closest('.tox-tinymce') ||
                    textarea.closest('.editor') ||
                    textarea.dataset.editor === '1'
                )
            );

        if (!looksLikeEditorField) {
            return;
        }

        parts.push(key + '=' + cbGetEditorFieldValue(fieldName));
        seen[key] = true;
    });

    return parts.join('\n');
}

function cbBindEditorDirtyTracking() {
    var boundCount = 0;

    document.querySelectorAll('textarea[name^="jform["], input[name^="jform["]').forEach(function(field) {
        var fieldName = cbExtractSimpleJformFieldName(field.name || '');
        if (!fieldName) {
            return;
        }

        boundCount += cbBindCodeMirrorViewDirtyTracking(fieldName);
    });

    cbGetEditorInstancesFromFields(document).forEach(function(instance) {
        if (!instance || instance.__cbDirtyTrackingBound) {
            return;
        }

        if (typeof instance.on === 'function') {
            instance.__cbDirtyTrackingBound = true;
            ['change', 'input', 'keyup', 'undo', 'redo'].forEach(function(eventName) {
                try {
                    instance.on(eventName, cbHandleDirtyInteraction);
                } catch (e) {}
            });
            boundCount++;
            return;
        }

        if (typeof instance.getType === 'function' && instance.getType() === 'codemirror') {
            instance.__cbDirtyTrackingBound = true;

            var rawInstance = typeof instance.getRawInstance === 'function' ? instance.getRawInstance() : null;
            if (rawInstance && !rawInstance.__cbDirtyTrackingBound) {
                rawInstance.__cbDirtyTrackingBound = true;

                var targets = [];
                if (rawInstance.dom) {
                    targets.push(rawInstance.dom);
                }
                if (rawInstance.contentDOM && targets.indexOf(rawInstance.contentDOM) === -1) {
                    targets.push(rawInstance.contentDOM);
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
            }

            boundCount++;
        }
    });

    if (window.tinymce && typeof window.tinymce.get === 'function') {
        document.querySelectorAll('textarea[name^="jform["]').forEach(function(textarea) {
            var editorId = String(textarea.id || '');
            if (!editorId) {
                return;
            }

            var editor = window.tinymce.get(editorId);
            if (!editor || editor.__cbDirtyTrackingBound) {
                return;
            }

            editor.__cbDirtyTrackingBound = true;

            ['input', 'change', 'keyup', 'Undo', 'Redo'].forEach(function(eventName) {
                try {
                    editor.on(eventName, cbHandleDirtyInteraction);
                } catch (e) {}
            });

            try {
                var doc = editor.getDoc && editor.getDoc();
                if (doc && !doc.__cbDirtyTrackingBound) {
                    doc.__cbDirtyTrackingBound = true;
                    ['input', 'keyup', 'paste', 'cut'].forEach(function(eventName) {
                        doc.addEventListener(eventName, cbHandleDirtyInteraction, true);
                    });
                }
            } catch (e) {}

            try {
                var body = editor.getBody && editor.getBody();
                if (body && !body.__cbDirtyTrackingBound) {
                    body.__cbDirtyTrackingBound = true;
                    ['input', 'keyup', 'paste', 'cut'].forEach(function(eventName) {
                        body.addEventListener(eventName, cbHandleDirtyInteraction, true);
                    });
                }
            } catch (e) {}

            var iframe = document.getElementById(editorId + '_ifr');
            if (iframe && !iframe.__cbDirtyTrackingBound) {
                iframe.__cbDirtyTrackingBound = true;
                iframe.addEventListener('load', function() {
                    cbBindEditorDirtyTracking();
                    cbRefreshDirtyState();
                }, true);
            }

            var container = textarea.nextElementSibling;
            if (container && container.classList && container.classList.contains('tox-tinymce') && !container.__cbDirtyTrackingBound) {
                container.__cbDirtyTrackingBound = true;
                ['input', 'keyup', 'paste', 'cut'].forEach(function(eventName) {
                    container.addEventListener(eventName, cbHandleDirtyInteraction, true);
                });
            }

            boundCount++;
        });
    }

    return boundCount;
}

function cbBindEditorFieldDirtyTracking(form) {
    if (!form) {
        return 0;
    }

    var fields = form.querySelectorAll('textarea[name^="jform["], input[name^="jform["]');
    var boundCount = 0;

    fields.forEach(function(field) {
        var name = String(field.name || '');

        if (!/\]$/.test(name) || field.__cbDirtyTrackingBound || cbShouldIgnoreDirtyField(field)) {
            return;
        }

        field.__cbDirtyTrackingBound = true;
        boundCount++;

        ['input', 'change', 'keyup'].forEach(function(eventName) {
            field.addEventListener(eventName, cbHandleDirtyInteraction, true);
        });
    });

    return boundCount;
}

export function cbEnsureEditorDirtyTracking(form) {
    var editorBindings = cbBindEditorDirtyTracking();
    var fieldBindings = cbBindEditorFieldDirtyTracking(form);

    return editorBindings + fieldBindings;
}
