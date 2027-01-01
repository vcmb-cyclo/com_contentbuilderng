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

import { cbDebugModeEnabled, cbFormId } from 'com_contentbuilderng.form-edit-config';
import { cbRememberViewport } from 'com_contentbuilderng.form-edit-viewport';

function cbGetToggleTaskMeta(task) {
    var map = {
        'form.list_include': {
            nextTask: 'form.no_list_include',
            enabled: true
        },
        'form.no_list_include': {
            nextTask: 'form.list_include',
            enabled: false
        },
        'form.export_include': {
            nextTask: 'form.no_export_include',
            enabled: true
        },
        'form.no_export_include': {
            nextTask: 'form.export_include',
            enabled: false
        },
        'form.search_include': {
            nextTask: 'form.no_search_include',
            enabled: true
        },
        'form.no_search_include': {
            nextTask: 'form.search_include',
            enabled: false
        },
        'form.linkable': {
            nextTask: 'form.not_linkable',
            enabled: true
        },
        'form.not_linkable': {
            nextTask: 'form.linkable',
            enabled: false
        },
        'form.detail_include': {
            nextTask: 'form.no_detail_include',
            enabled: true
        },
        'form.no_detail_include': {
            nextTask: 'form.detail_include',
            enabled: false
        },
        'form.api_allowed': {
            nextTask: 'form.not_api_allowed',
            enabled: true
        },
        'form.not_api_allowed': {
            nextTask: 'form.api_allowed',
            enabled: false
        },
        'form.editable': {
            nextTask: 'form.not_editable',
            enabled: true
        },
        'form.not_editable': {
            nextTask: 'form.editable',
            enabled: false
        },
        'form.listpublish': {
            nextTask: 'form.listunpublish',
            enabled: true
        },
        'form.listunpublish': {
            nextTask: 'form.listpublish',
            enabled: false
        },
        'form.debug_on': {
            nextTask: 'form.debug_off',
            enabled: true
        },
        'form.debug_off': {
            nextTask: 'form.debug_on',
            enabled: false
        }
    };

    return map[String(task || '')] || null;
}

function cbUpdateToggleIconClasses(container, enabled, useDebugIcon) {
    if (!container || !container.classList) {
        return;
    }

    var icons = [];

    function collectIcon(el) {
        if (!el || !el.classList) {
            return;
        }

        var className = String(el.className || '');
        if (className.indexOf('fa-') === -1 && className.indexOf('icon-') === -1) {
            return;
        }

        if (icons.indexOf(el) === -1) {
            icons.push(el);
        }
    }

    collectIcon(container);
    if (typeof container.querySelectorAll === 'function') {
        container.querySelectorAll('span, i').forEach(collectIcon);
    }

    icons.forEach(function(icon) {
        var className = String(icon.className || '');
        var isFontAwesomeIcon = className.indexOf('fa-') !== -1;
        var isLegacyJoomlaIcon = className.indexOf('icon-') !== -1;

        icon.classList.remove(
            'fa-check',
            'fa-circle-xmark',
            'fa-xmark',
            'fa-times',
            'fa-bug',
            'text-success',
            'icon-publish',
            'icon-unpublish',
            'icon-check',
            'icon-times',
            'icon-checkbox',
            'icon-checkbox-partial'
        );

        if (isFontAwesomeIcon) {
            icon.classList.add(
                'fa-solid',
                enabled && useDebugIcon ? 'fa-bug' : (enabled ? 'fa-check' : 'fa-circle-xmark')
            );
            if (enabled && useDebugIcon) {
                icon.classList.add('text-success');
            }
        }

        if (isLegacyJoomlaIcon) {
            if (enabled && useDebugIcon) {
                icon.classList.remove('icon');
                icon.classList.add('fa', 'fa-solid', 'fa-bug', 'text-success');
            } else {
                icon.classList.add(enabled ? 'icon-publish' : 'icon-unpublish');
            }
        }
    });
}

function cbApplyAjaxToggleState(actionElement, task) {
    if (!actionElement) {
        return;
    }

    var meta = cbGetToggleTaskMeta(task);
    if (!meta) {
        return;
    }

    if (actionElement.hasAttribute('data-item-task')) {
        actionElement.setAttribute('data-item-task', meta.nextTask);
    }
    if (actionElement.hasAttribute('data-submit-task')) {
        actionElement.setAttribute('data-submit-task', meta.nextTask);
    }
    if (actionElement.hasAttribute('data-task')) {
        actionElement.setAttribute('data-task', meta.nextTask);
    }

    var onclick = String(actionElement.getAttribute('onclick') || '');
    if (onclick.indexOf('listItemTask(') !== -1) {
        actionElement.setAttribute(
            'onclick',
            onclick.replace(
                /(listItemTask\(\s*['"][^'"]+['"]\s*,\s*['"])([^'"]+)(['"]\s*\))/,
                '$1' + meta.nextTask + '$3'
            )
        );
    }

    if (actionElement.classList) {
        actionElement.classList.toggle('active', !!meta.enabled);
    }

    var visualHost = actionElement;
    if (typeof actionElement.closest === 'function') {
        var host = actionElement.closest('.tbody-icon, .js-grid-item-action, button, a');
        if (host) {
            visualHost = host;
        }
    }

    if (visualHost !== actionElement && visualHost.classList) {
        visualHost.classList.toggle('active', !!meta.enabled);
    }

    var useDebugIcon = task === 'form.debug_on' || task === 'form.debug_off';
    cbUpdateToggleIconClasses(visualHost, !!meta.enabled, useDebugIcon);
    if (visualHost !== actionElement) {
        cbUpdateToggleIconClasses(actionElement, !!meta.enabled, useDebugIcon);
    }
}

function cbUpdateEditableBadge(actionElement, task, rowId) {
    if (task !== 'form.editable' && task !== 'form.not_editable') {
        return;
    }

    var editByTypeEl = document.getElementById('edit_by_type');
    if (editByTypeEl && editByTypeEl.checked) {
        return;
    }

    var row = actionElement && typeof actionElement.closest === 'function'
        ? actionElement.closest('tr[data-cb-row-id]') : null;
    if (!row) {
        return;
    }

    var editCell = row.querySelector('[data-cb-col="edit"]');
    if (!editCell) {
        return;
    }

    if (task === 'form.not_editable') {
        var defaultBadge = editCell.querySelector('.cb-item-type-badge.is-default');
        if (defaultBadge && defaultBadge.parentElement) {
            defaultBadge.parentElement.remove();
        }
        return;
    }

    if (!editCell.querySelector('.cb-item-type-badge')) {
        var wrapper = document.createElement('span');
        wrapper.className = 'ms-1';
        var link = document.createElement('a');
        link.className = 'cb-item-type-badge is-default';
        link.href = 'index.php?option=com_contentbuilderng&view=elementoptions&tmpl=component&element_id='
            + encodeURIComponent(rowId) + '&id=' + encodeURIComponent(cbFormId);
        link.setAttribute('data-bs-toggle', 'modal');
        link.setAttribute('data-bs-target', '#text-type-modal');
        link.textContent = 'Default';
        wrapper.appendChild(link);
        editCell.appendChild(wrapper);
    }
}

function cbRefreshPublishedCapabilityCell(cell, published) {
    var control = cell.querySelector('[data-cb-capability-control]');
    var lock = cell.querySelector('[data-cb-capability-lock]');
    var off = cell.querySelector('[data-cb-capability-off]');
    var enabled = cell.dataset.cbCapabilityEnabled === '1';

    if (control) {
        control.hidden = !published;
    }
    if (lock) {
        lock.hidden = published || !enabled;
    }
    if (off) {
        off.hidden = published || enabled;
    }
}

function cbUpdateStoredCapabilityState(actionElement, task, rowId) {
    var capability = '';

    if (task === 'form.detail_include' || task === 'form.no_detail_include') {
        capability = 'detail';
    } else if (task === 'form.editable' || task === 'form.not_editable') {
        capability = 'edit';
    } else if (task === 'form.export_include' || task === 'form.no_export_include') {
        capability = 'export';
    } else {
        return;
    }

    var row = actionElement && typeof actionElement.closest === 'function'
        ? actionElement.closest('tr[data-cb-row-id]') : null;
    if (!row && rowId !== '') {
        row = document.querySelector('tr[data-cb-row-id="' + window.CSS.escape(String(rowId)) + '"]');
    }
    if (!row) {
        return;
    }

    var cell = row.querySelector('[data-cb-published-capability="' + capability + '"]');
    var meta = cbGetToggleTaskMeta(task);
    if (!cell || !meta) {
        return;
    }

    cell.dataset.cbCapabilityEnabled = meta.enabled ? '1' : '0';
}

function cbUpdatePublishedCapabilities(actionElement, task, rowId) {
    if (task !== 'form.listpublish' && task !== 'form.listunpublish') {
        return;
    }

    var row = actionElement && typeof actionElement.closest === 'function'
        ? actionElement.closest('tr[data-cb-row-id]') : null;
    if (!row && rowId !== '') {
        row = document.querySelector('tr[data-cb-row-id="' + window.CSS.escape(String(rowId)) + '"]');
    }
    if (!row) {
        return;
    }

    var published = task === 'form.listpublish';
    row.querySelectorAll('[data-cb-published-capability]').forEach(function(cell) {
        cbRefreshPublishedCapabilityCell(cell, published);
    });

    var editTypeBadge = row.querySelector('[data-cb-edit-type-badge]');
    if (editTypeBadge) {
        editTypeBadge.hidden = !published;
    }
}

export function cbApplyAjaxRowMutation(actionElement, task, rowId) {
    cbApplyAjaxToggleState(actionElement, task);
    cbUpdateStoredCapabilityState(actionElement, task, rowId);
    cbUpdateEditableBadge(actionElement, task, rowId);
    cbUpdatePublishedCapabilities(actionElement, task, rowId);
}

export function cbIsAjaxToggleTask(task) {
    return [
        'form.list_include',
        'form.no_list_include',
        'form.search_include',
        'form.no_search_include',
        'form.export_include',
        'form.no_export_include',
        'form.linkable',
        'form.not_linkable',
        'form.detail_include',
        'form.no_detail_include',
        'form.api_allowed',
        'form.not_api_allowed',
        'form.editable',
        'form.not_editable',
        'form.listpublish',
        'form.listunpublish',
        'form.debug_on',
        'form.debug_off'
    ].indexOf(task) !== -1;
}

export function cbNormalizeRowTask(task) {
    switch (task) {
        case 'form.publish':
            return 'form.listpublish';
        case 'form.unpublish':
            return 'form.listunpublish';
        default:
            return task;
    }
}

export function cbExtractListItemTask(actionElement) {
    if (!actionElement) {
        return null;
    }

    var onclick = String(actionElement.getAttribute('onclick') || '');
    var match = onclick.match(/listItemTask\(\s*['"]([^'"]+)['"]\s*,\s*['"]([^'"]+)['"]/);
    if (match) {
        return {
            checkboxId: String(match[1] || ''),
            task: String(match[2] || '')
        };
    }

    var dataTask = String(
        actionElement.getAttribute('data-item-task') ||
        actionElement.getAttribute('data-submit-task') ||
        actionElement.getAttribute('data-task') ||
        ''
    ).trim();

    if (dataTask === '') {
        return null;
    }

    return {
        checkboxId: '',
        task: dataTask.indexOf('.') === -1 ? ('form.' + dataTask) : dataTask
    };
}

export function cbResolveRowId(actionElement, checkboxId) {
    if (actionElement && typeof actionElement.closest === 'function') {
        var row = actionElement.closest('tr[data-cb-row-id]');
        if (row) {
            var rowId = String(row.getAttribute('data-cb-row-id') || '');
            if (rowId !== '') {
                return rowId;
            }
        }
    }

    if (checkboxId !== '') {
        var checkbox = document.getElementById(checkboxId);
        if (checkbox && typeof checkbox.value !== 'undefined' && String(checkbox.value) !== '') {
            return String(checkbox.value);
        }
    }

    return '';
}

export function cbSetOrCreateHidden(form, name, value) {
    var el = form.querySelector('input[name="' + name + '"][type="hidden"][data-cb-temp]');
    if (!el) {
        el = document.createElement('input');
        el.type = 'hidden';
        el.name = name;
        el.setAttribute('data-cb-temp', '1');
        form.appendChild(el);
    }
    el.value = value;
}

export var cbFlagTaskMap = {
    'form.linkable':          { field: 'linkable',       value: '1' },
    'form.not_linkable':      { field: 'linkable',       value: '0' },
    'form.detail_include':    { field: 'detail_include', value: '1' },
    'form.no_detail_include': { field: 'detail_include', value: '0' },
    'form.editable':          { field: 'editable',       value: '1' },
    'form.not_editable':      { field: 'editable',       value: '0' },
    'form.api_allowed':       { field: 'api_allowed',    value: '1' },
    'form.not_api_allowed':   { field: 'api_allowed',    value: '0' },
    'form.list_include':      { field: 'list_include',   value: '1' },
    'form.no_list_include':   { field: 'list_include',   value: '0' },
    'form.search_include':    { field: 'search_include', value: '1' },
    'form.no_search_include': { field: 'search_include', value: '0' },
    'form.export_include':    { field: 'export_include', value: '1' },
    'form.no_export_include': { field: 'export_include', value: '0' }
};

export var cbPublishTaskMap = {
    'form.listpublish':   '1',
    'form.listunpublish': '0',
    'form.publish':       '1',
    'form.unpublish':     '0'
};

function cbToggleDebugTab(show) {
    var tabEl = document.getElementById('tab11');
    var tabBtn = document.querySelector('[aria-controls="tab11"]');
    if (tabEl) {
        if (show) {
            tabEl.removeAttribute('hidden');
            tabEl.style.display = '';
        } else {
            tabEl.setAttribute('hidden', '');
            tabEl.style.display = 'none';
        }
    }
    if (tabBtn) {
        if (show) {
            tabBtn.removeAttribute('hidden');
            tabBtn.style.display = '';
        } else {
            tabBtn.setAttribute('hidden', '');
            tabBtn.style.display = 'none';
        }
    }
}

// La colonne "Champ BF" (mode Debug) de la liste des fields est rendue
// côté serveur : un rechargement est nécessaire pour qu'elle apparaisse/disparaisse.
// After a sort or a save the address is the bare form action, so the edit
// screen URL is rebuilt: reloading it never re-sends the posted form.
function cbEditScreenUrl() {
    var url = 'index.php?option=com_contentbuilderng&view=form&layout=edit&id=' + encodeURIComponent(String(cbFormId));
    var activeTab = document.querySelector('joomla-tab#view-pane > div[role="tablist"] > button[aria-selected="true"][aria-controls]');
    if (activeTab) {
        url += '&tab=' + encodeURIComponent(activeTab.getAttribute('aria-controls'));
    }

    return url;
}

function cbReloadForDebugToggle(rowId) {
    cbRememberViewport(rowId || '');
    window.location.assign(cbEditScreenUrl());
}

var cbServerStateRequest = 0;

function cbDisposeTooltips(root) {
    if (!window.bootstrap || typeof window.bootstrap.Tooltip !== 'function') {
        return;
    }

    root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function(el) {
        var tooltip = window.bootstrap.Tooltip.getInstance(el);
        if (tooltip) {
            tooltip.dispose();
        }
    });
}

function cbInitTooltips(root) {
    var adminUi = window.ContentBuilderNgAdmin || null;
    if (adminUi && typeof adminUi.initBootstrapTooltips === 'function') {
        adminUi.initBootstrapTooltips(root);
    }
}

function cbRefreshViewTabLabels(freshDocument) {
    document.querySelectorAll('joomla-tab#view-pane > div[role="tablist"] > button[aria-controls]').forEach(function(button) {
        var id = button.getAttribute('aria-controls');
        var freshPanel = freshDocument.getElementById(id);
        var livePanel = document.getElementById(id);
        if (!freshPanel || !livePanel) {
            return;
        }

        var label = String(freshPanel.getAttribute('name') || '');
        if (label === '' || label === String(livePanel.getAttribute('name') || '')) {
            return;
        }

        cbDisposeTooltips(button);
        livePanel.setAttribute('name', label);
        button.innerHTML = label;

        var tip = button.querySelector('[data-bs-title]');
        if (tip && button.hasAttribute('data-bs-title')) {
            var tooltip = window.bootstrap && window.bootstrap.Tooltip ? window.bootstrap.Tooltip.getInstance(button) : null;
            if (tooltip) {
                tooltip.dispose();
            }
            button.setAttribute('title', tip.getAttribute('data-bs-title'));
            button.setAttribute('data-bs-title', tip.getAttribute('data-bs-title'));
        }

        cbInitTooltips(button);
    });
}

function cbRefreshLiveFragments(freshDocument) {
    document.querySelectorAll('[data-cb-live-fragment]').forEach(function(fragment) {
        var key = fragment.getAttribute('data-cb-live-fragment');
        var freshFragment = freshDocument.querySelector('[data-cb-live-fragment="' + window.CSS.escape(key) + '"]');
        if (!freshFragment) {
            return;
        }

        var replacement = document.importNode(freshFragment, true);
        cbDisposeTooltips(fragment);
        fragment.replaceWith(replacement);
        cbInitTooltips(replacement);
    });

    document.querySelectorAll('select.cb-snippet-select[id]').forEach(function(select) {
        var freshSelect = freshDocument.getElementById(select.id);
        if (!freshSelect) {
            return;
        }

        var value = select.value;
        select.innerHTML = freshSelect.innerHTML;
        if (Array.prototype.some.call(select.options, function(option) { return option.value === value; })) {
            select.value = value;
        }
    });
}

// Element actions are persisted immediately by the AJAX endpoint. The tab
// indicators, audit results and template helpers depend on the whole view
// configuration, so the saved edit screen is read again and only those
// server-rendered parts are swapped in: unsaved edits elsewhere are kept.
export function cbRefreshServerState(task, rowId) {
    if (task === 'form.debug_on' || task === 'form.debug_off') {
        cbReloadForDebugToggle(rowId);
        return;
    }

    var request = ++cbServerStateRequest;

    fetch(cbEditScreenUrl(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(function(response) {
            if (!response.ok) {
                throw new Error(String(response.status));
            }

            return response.text();
        })
        .then(function(html) {
            if (request !== cbServerStateRequest) {
                return;
            }

            var freshDocument = new DOMParser().parseFromString(html, 'text/html');
            if (!freshDocument.getElementById('view-pane')) {
                throw new Error('view-pane');
            }

            cbRefreshViewTabLabels(freshDocument);
            cbRefreshLiveFragments(freshDocument);
        })
        .catch(function() {
            if (request === cbServerStateRequest) {
                cbReloadForDebugToggle(rowId);
            }
        });
}

document.addEventListener('DOMContentLoaded', function() {
    cbToggleDebugTab(cbDebugModeEnabled);
});
