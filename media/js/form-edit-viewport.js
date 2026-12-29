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

import { cbState, cbViewportStateKey } from 'com_contentbuilderng.form-edit-config';

export function cbRememberViewport(rowId) {
    var payload = {
        y: window.scrollY || document.documentElement.scrollTop || 0,
        rowId: rowId ? String(rowId) : (cbState.lastRowId ? String(cbState.lastRowId) : ''),
        ts: Date.now()
    };

    try {
        window.sessionStorage.setItem(cbViewportStateKey, JSON.stringify(payload));
    } catch (e) {
        // ignore storage failures
    }
}

export function cbRestoreViewport() {
    var payloadRaw = null;

    try {
        payloadRaw = window.sessionStorage.getItem(cbViewportStateKey);
    } catch (e) {
        payloadRaw = null;
    }

    if (!payloadRaw) {
        return;
    }

    var payload = null;
    try {
        payload = JSON.parse(payloadRaw);
    } catch (e) {
        payload = null;
    }

    try {
        window.sessionStorage.removeItem(cbViewportStateKey);
    } catch (e) {
        // ignore storage failures
    }

    if (!payload || typeof payload !== 'object') {
        return;
    }

    var ageMs = Date.now() - Number(payload.ts || 0);
    if (!Number.isFinite(ageMs) || ageMs > 120000) {
        return;
    }

    var y = Number(payload.y || 0);
    if (Number.isFinite(y) && y > 0) {
        window.requestAnimationFrame(function() {
            window.scrollTo(0, y);
        });
    }
}
