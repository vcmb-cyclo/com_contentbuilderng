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

export function cbNeutralizeHiddenHeaderDropdown() {
    var headerMore = document.getElementById('header-more-items');

    if (!headerMore || !headerMore.classList.contains('d-none')) {
        return;
    }

    var toggle = headerMore.querySelector('.header-more-btn[data-bs-toggle="dropdown"]');
    if (toggle) {
        toggle.removeAttribute('data-bs-toggle');
        toggle.classList.remove('dropdown-toggle');
        toggle.setAttribute('aria-hidden', 'true');
        toggle.tabIndex = -1;
    }

    var menu = headerMore.querySelector('.dropdown-menu');
    if (menu) {
        menu.classList.remove('dropdown-menu');
    }
}

export function cbGetSaveButtons() {
    if (cbState.saveButtonsCache) {
        return cbState.saveButtonsCache;
    }

    var tasks = ['form.apply', 'form.save', 'form.save2new'];
    var hostIds = ['save-group-children-apply', 'save-group-children-save', 'save-group-children-save2new'];
    var classNames = ['button-apply', 'button-save', 'button-save-new'];
    var targets = [];

    var collectTarget = function(el) {
        if (!el || targets.indexOf(el) !== -1) {
            return;
        }

        if (el.classList && el.classList.contains('dropdown-toggle-split')) {
            return;
        }

        if (typeof el.closest === 'function' && el.closest('.dropdown-menu')) {
            return;
        }

        targets.push(el);
    };

    var collectToolbarHostButtons = function(host) {
        if (!host) {
            return;
        }

        collectTarget(host);

        if (host.shadowRoot) {
            host.shadowRoot.querySelectorAll('button, a, [role="button"]').forEach(function(el) {
                collectTarget(el);
            });
        }

        host.querySelectorAll('button, a, [role="button"]').forEach(function(el) {
            collectTarget(el);
        });
    };

    tasks.forEach(function(task) {
        document.querySelectorAll('[data-task="' + task + '"]').forEach(function(el) {
            collectTarget(el);
        });

        document.querySelectorAll('[onclick*="' + task + '"]').forEach(function(el) {
            collectTarget(el);
        });

        document.querySelectorAll('joomla-toolbar-button').forEach(function(host) {
            if (!host || !host.shadowRoot) {
                return;
            }

            host.shadowRoot.querySelectorAll('[data-task="' + task + '"], [onclick*="' + task + '"]').forEach(function(el) {
                collectTarget(el);
            });
        });
    });

    hostIds.forEach(function(hostId) {
        collectToolbarHostButtons(document.getElementById(hostId));
        collectToolbarHostButtons(document.querySelector('joomla-toolbar-button#' + hostId));
    });

    classNames.forEach(function(className) {
        document.querySelectorAll('joomla-toolbar-button .' + className + ', #toolbar .' + className).forEach(function(el) {
            collectTarget(el);
        });

        document.querySelectorAll('joomla-toolbar-button').forEach(function(host) {
            if (!host || !host.shadowRoot) {
                return;
            }

            host.shadowRoot.querySelectorAll('.' + className).forEach(function(el) {
                collectTarget(el);
            });
        });
    });

    cbState.saveButtonsCache = targets;
    return targets;
}

export function cbSetSaveButtonsEnabled(enabled) {
    cbGetSaveButtons().forEach(function(el) {
        if ('disabled' in el) {
            el.disabled = !enabled;
        } else if (enabled) {
            el.removeAttribute('disabled');
        } else {
            el.setAttribute('disabled', 'disabled');
        }

        el.classList.toggle('cb-save-disabled', !enabled);
        el.setAttribute('aria-disabled', enabled ? 'false' : 'true');

        if (el.parentElement && el.parentElement.classList) {
            el.parentElement.classList.toggle('cb-save-disabled', !enabled);
        }
    });
}

export function cbSetAuditButtonEnabled(enabled) {
    var button = document.querySelector('#toolbar-audit button, joomla-toolbar-button[id="toolbar-audit"] button');
    if (!button) {
        return;
    }
    button.disabled = !enabled;
    button.classList.toggle('disabled', !enabled);
}
