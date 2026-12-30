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

import { cbIsFirefoxBrowser } from 'com_contentbuilderng.form-edit-config';

function cbSetupFirefoxTinyMceIframeReloadGuard() {
    if (!cbIsFirefoxBrowser) {
        return;
    }

    var iframeProto = window.HTMLIFrameElement && window.HTMLIFrameElement.prototype;
    if (!iframeProto || typeof iframeProto.addEventListener !== 'function') {
        return;
    }

    if (iframeProto.addEventListener.__cbTinyMceReloadGuardApplied === true) {
        return;
    }

    var originalAddEventListener = iframeProto.addEventListener;
    iframeProto.addEventListener = function(type, listener, options) {
        try {
            if (type === 'load' && typeof listener === 'function') {
                var listenerCode = Function.prototype.toString.call(listener);
                var listenerCodeLower = listenerCode.toLowerCase();
                var stack = String((new Error()).stack || '').toLowerCase();
                var looksLikeJoomlaTinyReloadListener =
                    listenerCodeLower.indexOf('debouncereinit') !== -1 ||
                    /\/media\/plg_editors_tinymce\/js\/tinymce(?:\.min)?\.js/.test(stack);

                if (looksLikeJoomlaTinyReloadListener) {
                    return;
                }
            }
        } catch (e) {
            // no-op: keep default registration path
        }

        return originalAddEventListener.call(this, type, listener, options);
    };

    iframeProto.addEventListener.__cbTinyMceReloadGuardApplied = true;
}

// TODO: Remove this workaround once the upstream issue is fixed.
// Reference (observed on Firefox): repeated TinyMCE re-init loop on Joomla admin form edit
// via media/plg_editors_tinymce/js/tinymce(.min).js (listenIframeReload -> debounceReInit),
// with recursive editor init path also crossing media/vendor/tinymce/plugins/wordcount/plugin(.min).js setup.
cbSetupFirefoxTinyMceIframeReloadGuard();
