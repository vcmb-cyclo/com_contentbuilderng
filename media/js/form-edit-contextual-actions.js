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

import { cbFormEditConfig, cbState } from 'com_contentbuilderng.form-edit-config';

const cbViewActionButtonNames = Object.freeze([
    'list_include', 'no_list_include', 'search_include', 'no_search_include',
    'linkable', 'not_linkable', 'detail_include', 'no_detail_include',
    'api_allowed', 'not_api_allowed', 'editable', 'not_editable',
    'export_include', 'no_export_include', 'publish', 'unpublish'

]);

const cbStateResetButtonNames = Object.freeze([
    'state_reset_inactive', 'state_reset_palette', 'state_reset_disable', 'state_reset_full'

]);

const cbDetailsActionButtonNames = Object.freeze([
    'details_reset_display', 'details_regenerate_template', 'details_disable', 'details_reset_full'

]);

const cbEditActionButtonNames = Object.freeze([
    'edit_reset_display', 'edit_regenerate_template', 'edit_disable', 'edit_reset_full'

]);

const cbIntroActionButtonNames = Object.freeze(['intro_reset']);

const cbArticleActionButtonNames = Object.freeze(['article_reset']);

function cbToolbarRoots() {
    var roots = [document];
    document.querySelectorAll('joomla-toolbar-button').forEach(function(host) {
        if (host.shadowRoot) {
            roots.push(host.shadowRoot);
        }
    });
    return roots;
}

function cbToolbarFindAll(selector) {
    var matches = [];
    cbToolbarRoots().forEach(function(root) {
        root.querySelectorAll(selector).forEach(function(element) {
            if (matches.indexOf(element) === -1) {
                matches.push(element);
            }
        });
    });
    return matches;
}

function cbToolbarNamedElements(name) {
    var escapedName = window.CSS.escape(String(name));
    return cbToolbarFindAll([
        '#toolbar-' + escapedName,
        '[id="' + escapedName + '"]',
        '[id$="-' + escapedName + '"]',
        '[data-task="form.' + escapedName + '"]',
        '[task="form.' + escapedName + '"]',
        '[onclick*="form.' + escapedName + '"]'
    ].join(','));
}

function cbToolbarSetItemVisible(name, visible) {
    cbToolbarNamedElements(name).forEach(function(element) {
        var item = element.closest
            ? (element.closest('joomla-toolbar-button, li, .dropdown-item') || element)
            : element;
        item.hidden = !visible;
        item.classList.toggle('d-none', !visible);
        if (!visible) {
            item.style.setProperty('display', 'none', 'important');
        } else {
            item.style.removeProperty('display');
        }
    });
}

function cbGetActionsToolbarHost() {
    return document.getElementById('toolbar-form-status-group')
        || document.getElementById('form-status-group')
        || document.querySelector('[id$="form-status-group"]');
}

function cbGetActionsToolbarButtons() {
    var host = cbGetActionsToolbarHost();
    var buttons = [];
    var collect = function(root) {
        if (!root) {
            return;
        }
        root.querySelectorAll('button, a[role="button"], .dropdown-toggle').forEach(function(button) {
            if (buttons.indexOf(button) === -1) {
                buttons.push(button);
            }
        });
    };

    if (host) {
        if (host.matches && host.matches('button, a[role="button"]')) {
            buttons.push(host);
        }
        collect(host);
        collect(host.shadowRoot);
    }

    return buttons;
}

function cbCloseActionsToolbarMenu() {
    cbGetActionsToolbarButtons().forEach(function(toggle) {
        if (window.bootstrap && typeof window.bootstrap.Dropdown === 'function') {
            var dropdown = window.bootstrap.Dropdown.getInstance(toggle);
            if (dropdown && typeof dropdown.hide === 'function') {
                dropdown.hide();
            }
        }
        toggle.setAttribute('aria-expanded', 'false');
    });

    var host = cbGetActionsToolbarHost();
    [host, host && host.shadowRoot].forEach(function(root) {
        if (!root || !root.querySelectorAll) {
            return;
        }
        root.querySelectorAll('.dropdown-menu.show, .show.dropdown-menu').forEach(function(menu) {
            menu.classList.remove('show');
        });
    });
}

function cbSetActionsToolbarEnabled(enabled) {
    var host = cbGetActionsToolbarHost();
    if (host) {
        host.classList.toggle('disabled', !enabled);
        host.setAttribute('aria-disabled', enabled ? 'false' : 'true');
        if ('disabled' in host) {
            host.disabled = !enabled;
        }
    }

    cbGetActionsToolbarButtons().forEach(function(button) {
        if ('disabled' in button) {
            button.disabled = !enabled;
        }
        button.classList.toggle('disabled', !enabled);
        button.setAttribute('aria-disabled', enabled ? 'false' : 'true');
    });
}


function cbViewTabTargetId(trigger) {
    if (!trigger || typeof trigger.getAttribute !== 'function') {
        return '';
    }

    var target = trigger.getAttribute('aria-controls')
        || trigger.getAttribute('data-tab')
        || trigger.getAttribute('data-bs-target')
        || trigger.getAttribute('data-target')
        || trigger.getAttribute('href')
        || '';

    return String(target).replace(/^#/, '').replace(/-tab$/, '');
}

function cbFindViewTabTrigger(event) {
    var tabset = document.getElementById('view-pane');
    var path = event && typeof event.composedPath === 'function'
        ? event.composedPath()
        : [];

    return path.find(function(candidate) {
        return candidate
            && candidate !== tabset
            && typeof candidate.matches === 'function'
            && candidate.matches('button[aria-controls], button[data-tab], button[data-bs-target], button[data-target], a[aria-controls], a[data-tab], a[data-bs-target], a[data-target], a[href^="#"]')
            && cbViewTabTargetId(candidate).indexOf('tab') === 0;
    }) || null;
}

function cbGetActiveViewTabId() {
    if (cbState.activeViewTabId) {
        return cbState.activeViewTabId;
    }

    var tabset = document.getElementById('view-pane');
    var roots = [tabset, tabset && tabset.shadowRoot];
    var selected = null;

    roots.some(function(root) {
        if (!root || !root.querySelector) {
            return false;
        }
        selected = root.querySelector(
            'button[aria-selected="true"], a[aria-selected="true"], '
            + 'button.active[aria-controls], a.active[aria-controls]'
        );
        return selected !== null;
    });

    if (selected) {
        cbState.activeViewTabId = cbViewTabTargetId(selected);
    }

    if (!cbState.activeViewTabId && tabset) {
        var activePanel = tabset.querySelector(
            'joomla-tab-element[active], joomla-tab-element[aria-hidden="false"], '
            + '[role="tabpanel"][active], [role="tabpanel"]:not([hidden])'
        );
        cbState.activeViewTabId = activePanel
            ? String(activePanel.getAttribute('name') || activePanel.id || '')
            : '';
    }

    return cbState.activeViewTabId || 'tab0';
}

function cbHasSelectedViewElements() {
    return document.querySelector('.cb-elements-table input[name="cid[]"]:checked') !== null;
}

function cbRefreshContextualActions(closeMenu) {
    var tabId = cbGetActiveViewTabId();
    var isViewTab = tabId === 'tab0';
    var isStatesTab = tabId === 'tab1';
    var isIntroTab = tabId === 'tab2';
    var isDetailsTab = tabId === 'tab3';
    var isEditTab = tabId === 'tab5';
    var isArticleTab = tabId === 'tab10';

    if (closeMenu) {
        cbCloseActionsToolbarMenu();
    }

    cbViewActionButtonNames.forEach(function(name) {
        cbToolbarSetItemVisible(name, isViewTab);
    });
    cbStateResetButtonNames.forEach(function(name) {
        cbToolbarSetItemVisible(name, isStatesTab);
    });
    cbDetailsActionButtonNames.forEach(function(name) {
        cbToolbarSetItemVisible(name, isDetailsTab);
    });
    cbEditActionButtonNames.forEach(function(name) {
        cbToolbarSetItemVisible(name, isEditTab);
    });
    cbIntroActionButtonNames.forEach(function(name) {
        cbToolbarSetItemVisible(name, isIntroTab);
    });
    cbArticleActionButtonNames.forEach(function(name) {
        cbToolbarSetItemVisible(name, isArticleTab);
    });

    cbSetActionsToolbarEnabled(isStatesTab || isIntroTab || isDetailsTab || isEditTab || isArticleTab || (isViewTab && cbHasSelectedViewElements()));
}

function cbInitContextualActions() {
    cbRefreshContextualActions(true);

    document.addEventListener('change', function(event) {
        if (event.target && event.target.matches('.cb-elements-table input[name="cid[]"], .cb-elements-table input[name="checkall-toggle"]')) {
            window.setTimeout(function() {
                cbRefreshContextualActions(!cbHasSelectedViewElements());
            }, 0);
        }
    }, true);

    document.addEventListener('click', function(event) {
        var trigger = cbFindViewTabTrigger(event);
        var targetId = cbViewTabTargetId(trigger);

        if (targetId) {
            cbState.activeViewTabId = targetId;
            cbRefreshContextualActions(true);
        }
    }, true);

    var tabList = document.querySelector('joomla-tab#view-pane > div[role="tablist"]');
    if (tabList && typeof MutationObserver === 'function') {
        new MutationObserver(function(mutations) {
            if (mutations.some(function(mutation) { return mutation.attributeName === 'aria-selected'; })) {
                cbRefreshContextualActions(true);
            }
        }).observe(tabList, { subtree: true, attributes: true, attributeFilter: ['aria-selected'] });
    }
}

document.addEventListener('click', function(event) {
    var path = typeof event.composedPath === 'function' ? event.composedPath() : [];
    var helpHost = path.find(function(candidate) {
        if (!candidate || typeof candidate.getAttribute !== 'function') {
            return false;
        }
        var id = String(candidate.id || '');
        var href = String(candidate.getAttribute('href') || '');
        return id === 'toolbar-help' || id === 'help' || id.endsWith('-help')
            || href.indexOf('layout=help') !== -1;
    }) || null;

    if (!helpHost || !cbFormEditConfig.helpUrl) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    if (typeof event.stopImmediatePropagation === 'function') {
        event.stopImmediatePropagation();
    }

    var separator = cbFormEditConfig.helpUrl.indexOf('?') === -1 ? '?' : '&';
    var helpUrl = cbFormEditConfig.helpUrl + separator + 'section=' + encodeURIComponent(cbGetActiveViewTabId());
    window.open(helpUrl, 'cbng-view-help', 'width=1100,height=800,resizable=yes,scrollbars=yes');
}, true);

document.addEventListener('DOMContentLoaded', cbInitContextualActions);

window.addEventListener('load', function() { cbRefreshContextualActions(true); });

window.setTimeout(function() { cbRefreshContextualActions(true); }, 300);
