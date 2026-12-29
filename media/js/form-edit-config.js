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

// Set inline by admin/tmpl/form/edit_init_scripts.php before the modules load.
export const cbFormEditConfig = window.cbFormEditConfig;

// Mutable state shared between the form edit modules.
export const cbState = {
    lastRowId: '',
    ajaxBusy: false,
    saveButtonTimer: null,
    colorisConfigured: false,
    colorisInitRetries: 0,
    activeViewTabId: '',
    dirtyState: false,
    dirtySnapshot: '',
    editorObserver: null,
    editorPollHandle: null,
    dirtyTrackingInitialized: false,
    dirtyUserInteracted: false,
    dirtyBypassBeforeUnload: false,
    saveButtonsCache: null,
};

export const cbViewportStateKey = 'cbng.form.viewport.' + cbFormEditConfig.formId;

export const cbElementsColumnsStateKey = 'cbng.form.elements.columns.' + cbFormEditConfig.formId;

export const cbPermissionsColumnsStateKey = 'cbng.form.permissions.columns.' + cbFormEditConfig.formId;

export const cbElementsColumnsLabel = cbFormEditConfig.text.columns;

export const cbElementsColumnsDefaultState = Object.freeze({
    id: true,
    label: true,
    'order-type': false,
    list: true,
    search: true,
    link: true,
    detail: true,
    edit: true,
    wordwrap: false,
    export: true,
    publish: true,
    order: true
});

export const cbFormId = cbFormEditConfig.formId;

export const cbDebugModeEnabled = cbFormEditConfig.debugModeEnabled;

export const cbSaveAnimationDurationMs = 500;

export const cbIsBreezingFormsType = cbFormEditConfig.isBreezingFormsType;

export const cbBreezingFormsEditableToken = cbFormEditConfig.breezingFormsEditableToken;

export const cbEditByTypeEnableConfirm = cbFormEditConfig.text.typeEditEnableBfConfirm;

export const cbFormNotFoundMessage = cbFormEditConfig.text.formNotFound;

export const cbSaveFailedMessage = cbFormEditConfig.text.saveFailed;

export const cbCloseUnsavedMessage = cbFormEditConfig.text.confirmCloseUnsaved;

export const cbUnnamedLabel = cbFormEditConfig.text.unnamed;

export const cbInheritedFromLabel = cbFormEditConfig.text.inheritedFrom;

const cbFirefoxVersionMatch = String(window.navigator.userAgent || '').match(/\bfirefox\/(\d+)/i);

const cbFirefoxMajorVersion = cbFirefoxVersionMatch ? parseInt(cbFirefoxVersionMatch[1], 10) : 0;

export const cbIsFirefoxBrowser = cbFirefoxMajorVersion > 0;
