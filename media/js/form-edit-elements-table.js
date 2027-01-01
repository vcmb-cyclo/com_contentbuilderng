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

import { cbElementsColumnsDefaultState, cbElementsColumnsLabel, cbElementsColumnsStateKey, cbPermissionsColumnsStateKey } from 'com_contentbuilderng.form-edit-config';
import { cbBypassDirtyBeforeUnload } from 'com_contentbuilderng.form-edit-dirty-tracking';
import { cbInitBootstrapTooltips } from 'com_contentbuilderng.form-edit-feedback';

function cbInitColumnToggle(config) {
    var toggleButton = document.getElementById(config.toggleId);
    var menu = document.querySelector(config.menuSel);
    var countLabel = toggleButton ? toggleButton.querySelector(config.countSel) : null;
    var checkboxes = Array.from(document.querySelectorAll(config.checkboxSel));
    var resetButton = menu ? menu.querySelector(config.resetSel) : null;
    var pendingNodes = config.pendingClass
        ? Array.from(document.querySelectorAll('.' + config.pendingClass)) : [];

    if (!toggleButton || !menu || !countLabel || !checkboxes.length) {
        pendingNodes.forEach(function(node) { node.classList.remove(config.pendingClass); });
        return;
    }

    var columnsControl = typeof toggleButton.closest === 'function'
        ? toggleButton.closest('.cb-elements-columns-pending') : null;

    // The control sits at the end of the heading row grouping the columns, in its last visible cell.
    var placeColumnsControl = function() {
        if (!columnsControl || !config.groupAttr) {
            return;
        }
        var cells = Array.from(document.querySelectorAll('[' + config.groupAttr + ']')).filter(function(cell) {
            return !cell.classList.contains(config.hiddenClass);
        });
        var target = cells[cells.length - 1];
        if (target && columnsControl.parentElement !== target) {
            target.appendChild(columnsControl);
            columnsControl.classList.remove('mb-2');
        }
    };

    var defaultState = config.buildDefaultState(checkboxes);
    var totalCount = checkboxes.length;

    var readState = function() {
        try {
            var raw = window.localStorage.getItem(config.storageKey);
            if (!raw) {
                return Object.assign({}, defaultState);
            }
            var parsed = JSON.parse(raw);
            if (!parsed || typeof parsed !== 'object') {
                return Object.assign({}, defaultState);
            }
            return Object.assign({}, defaultState, parsed);
        } catch (e) {
            return Object.assign({}, defaultState);
        }
    };

    var writeState = function(state) {
        try {
            window.localStorage.setItem(config.storageKey, JSON.stringify(state));
        } catch (e) {
            // ignore storage failures
        }
    };

    var updateCountLabel = function(state) {
        var visibleCount = Object.keys(defaultState).filter(function(key) {
            return state[key] !== false;
        }).length;
        countLabel.textContent = visibleCount + '/' + totalCount + ' ' + cbElementsColumnsLabel;
    };

    var applyState = function(state) {
        Object.keys(defaultState).forEach(function(key) {
            var visible = state[key] !== false;
            document.querySelectorAll('[' + config.colAttr + '="' + key + '"]').forEach(function(cell) {
                cell.classList.toggle(config.hiddenClass, !visible);
            });
        });

        if (config.groupAttr) {
            document.querySelectorAll('[' + config.groupAttr + ']').forEach(function(cell) {
                var span = String(cell.getAttribute(config.groupAttr) || '').split(' ').filter(function(key) {
                    return key !== '' && state[key] !== false;
                }).length;
                cell.colSpan = Math.max(span, 1);
                cell.classList.toggle(config.hiddenClass, span === 0);
            });
            placeColumnsControl();
        }

        checkboxes.forEach(function(input) {
            input.checked = state[String(input.value || '')] !== false;
        });

        updateCountLabel(state);
    };

    var state = readState();
    applyState(state);
    pendingNodes.forEach(function(node) { node.classList.remove(config.pendingClass); });

    checkboxes.forEach(function(input) {
        input.addEventListener('change', function() {
            var key = String(input.value || '');
            var visibleCount = checkboxes.filter(function(item) {
                return item !== input && item.checked;
            }).length;

            if (!input.checked && visibleCount === 0) {
                input.checked = true;
                return;
            }

            state[key] = input.checked;
            writeState(state);
            applyState(state);
        });
    });

    if (resetButton) {
        resetButton.addEventListener('click', function() {
            state = Object.assign({}, defaultState);
            writeState(state);
            applyState(state);
        });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    cbInitBootstrapTooltips();
    cbInitColumnToggle({
        storageKey:        cbElementsColumnsStateKey,
        toggleId:          'cb-elements-columns-toggle',
        menuSel:           '.cb-elements-columns-menu',
        countSel:          '.cb-elements-columns-count',
        checkboxSel:       '.cb-elements-column-toggle[data-cb-column-toggle="1"]',
        resetSel:          '.cb-elements-columns-reset[data-cb-columns-reset="1"]',
        colAttr:           'data-cb-col',
        groupAttr:         'data-cb-col-group',
        hiddenClass:       'cb-elements-col-hidden',
        pendingClass:      'cb-elements-columns-pending',
        buildDefaultState: function(cbs) {
            var s = Object.assign({}, cbElementsColumnsDefaultState);
            cbs.forEach(function(input) {
                var key = String(input.value || '');
                if (!Object.prototype.hasOwnProperty.call(s, key)) {
                    s[key] = true;
                }
            });
            return s;
        }
    });

    cbInitColumnToggle({
        storageKey:        cbPermissionsColumnsStateKey,
        toggleId:          'cb-perm-columns-toggle',
        menuSel:           '.cb-perm-columns-menu',
        countSel:          '.cb-perm-columns-count',
        checkboxSel:       '.cb-perm-column-toggle[data-cb-perm-column-toggle="1"]',
        resetSel:          '.cb-perm-columns-reset[data-cb-perm-columns-reset="1"]',
        colAttr:           'data-cb-perm-col',
        hiddenClass:       'cb-perm-col-hidden',
        pendingClass:      null,
        buildDefaultState: function(cbs) {
            var s = {};
            var showAllColumns = window.matchMedia('(min-width: 1500px)').matches;
            cbs.forEach(function(input) {
                s[String(input.value || '')] = showAllColumns || input.getAttribute('data-cb-default-visible') !== '0';
            });
            return s;
        }
    });
});

document.addEventListener('DOMContentLoaded', function() {
    var paginationRoots = document.querySelectorAll('.cb-form-elements-pagination');
    if (!paginationRoots.length) {
        return;
    }

    paginationRoots.forEach(function(root) {
        root.addEventListener('click', function(event) {
            var target = event.target ? event.target.closest('a') : null;
            if (!target) {
                return;
            }

            cbBypassDirtyBeforeUnload();
        }, true);

        root.addEventListener('change', function(event) {
            var target = event.target || null;
            if (!target || target.tagName !== 'SELECT') {
                return;
            }

            cbBypassDirtyBeforeUnload();
        }, true);
    });
});
