(function () {
    'use strict';

    function requestFailedMessage() {
        if (window.Joomla && window.Joomla.Text && typeof window.Joomla.Text._ === 'function') {
            return window.Joomla.Text._('COM_CONTENTBUILDERNG_ABOUT_AUDIT_AJAX_REQUEST_FAILED');
        }

        return 'The audit action could not be completed.';
    }

    function refreshFailedMessage() {
        if (window.Joomla && window.Joomla.Text && typeof window.Joomla.Text._ === 'function') {
            return window.Joomla.Text._('COM_CONTENTBUILDERNG_ABOUT_AUDIT_REFRESH_FAILED');
        }

        return 'The audit display could not be refreshed.';
    }

    function renderMessage(type, message) {
        if (window.Joomla && typeof window.Joomla.renderMessages === 'function') {
            var messages = {};
            messages[type] = [message];
            window.Joomla.renderMessages(messages);
            return;
        }

        window.alert(message);
    }

    function initializeTooltips() {
        if (!window.bootstrap || typeof window.bootstrap.Tooltip !== 'function') {
            return;
        }

        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (element) {
            if (!window.bootstrap.Tooltip.getInstance(element)) {
                new window.bootstrap.Tooltip(element);
            }
        });
    }

    function initializeEasterEgg() {
        var hotspot = document.querySelector('[data-cb-easter-egg-hotspot]');
        var overlay = document.querySelector('[data-cb-easter-egg]');
        var image = overlay ? overlay.querySelector('[data-cb-easter-egg-image]') : null;
        var closeButton = overlay ? overlay.querySelector('[data-cb-easter-egg-close]') : null;
        var clickCount = 0;
        var resetTimer = 0;

        if (!hotspot || !overlay || !image || !closeButton) {
            return;
        }

        var close = function () {
            overlay.hidden = true;
            overlay.setAttribute('aria-hidden', 'true');
            image.removeAttribute('src');
            document.body.classList.remove('cb-easter-egg-open');
        };

        var open = function () {
            var source = String(image.dataset.src || '');
            image.src = source + (source.indexOf('?') === -1 ? '?' : '&') + 'play=' + Date.now();
            overlay.hidden = false;
            overlay.setAttribute('aria-hidden', 'false');
            document.body.classList.add('cb-easter-egg-open');
            closeButton.focus();
        };

        hotspot.addEventListener('click', function () {
            clickCount += 1;
            window.clearTimeout(resetTimer);
            resetTimer = window.setTimeout(function () {
                clickCount = 0;
            }, 3000);

            if (clickCount < 5) {
                return;
            }

            clickCount = 0;
            window.clearTimeout(resetTimer);
            open();
        });

        closeButton.addEventListener('click', close);
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) {
                close();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !overlay.hidden) {
                close();
            }
        });
    }

    function refreshAuditSection() {
        var auditSection = document.getElementById('cb-audit-section');

        if (!auditSection) {
            return Promise.resolve();
        }

        return fetch(window.location.href, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error(refreshFailedMessage());
                }

                return response.text();
            })
            .then(function (html) {
                var parsedDocument = new DOMParser().parseFromString(html, 'text/html');
                var refreshedAuditSection = parsedDocument.getElementById('cb-audit-section');

                if (!refreshedAuditSection) {
                    throw new Error(refreshFailedMessage());
                }

                auditSection.replaceWith(refreshedAuditSection);
                initializeTooltips();
            });
    }

    function removeCompletedAction(button) {
        var item = button.closest('li');

        if (item && button.dataset.cbAuditAjaxTask === 'dashboard.deleteStaleInstallerTemp') {
            item.remove();
            return;
        }

        var warning = button.closest('.cb-audit-warning-alert');
        if (warning) {
            warning.remove();
        }
    }

    function executeAuditAction(button) {
        var form = document.getElementById('adminForm');
        var field = button.dataset.cbAuditAjaxField || '';
        var value = button.dataset.cbAuditAjaxValue || '';
        var task = button.dataset.cbAuditAjaxTask || '';
        var checkboxSelector = button.dataset.cbAuditAjaxCheckboxSelector || '';
        var markerName = button.dataset.cbAuditAjaxMarkerName || '';
        var templateType = button.dataset.cbAuditAjaxTemplateType || '';

        if (!form || field === '' || task === '') {
            return;
        }

        var formData = new FormData(form);
        formData.set('task', task);
        if (checkboxSelector !== '') {
            formData.delete(field);
            formData.delete(field + '[]');
            document.querySelectorAll(checkboxSelector + ':checked').forEach(function (checkbox) {
                formData.append(field + '[]', checkbox.value);
            });
        } else {
            formData.set(field, value);
        }
        if (markerName !== '') {
            formData.set('marker_name', markerName);
        }
        if (templateType !== '') {
            formData.set('template_type', templateType);
        }
        formData.set('cb_ajax', '1');
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');

        fetch(form.action + (form.action.indexOf('?') === -1 ? '?' : '&') + 'cb_ajax=1', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (response) {
                return response.json().then(function (payload) {
                    return {response: response, payload: payload};
                });
            })
            .then(function (result) {
                var payload = result.payload || {};
                var success = payload.success === true || payload.ok === true;
                var message = payload.message || requestFailedMessage();

                if (!result.response.ok || !success) {
                    throw new Error(message);
                }

                renderMessage('success', message);
                return refreshAuditSection().catch(function () {
                    removeCompletedAction(button);
                    renderMessage('warning', refreshFailedMessage());
                });
            })
            .catch(function (error) {
                renderMessage('error', error.message || requestFailedMessage());
                button.disabled = false;
                button.removeAttribute('aria-busy');
            });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-cb-audit-ajax-task]');

        if (!button) {
            return;
        }

        event.preventDefault();
        executeAuditAction(button);
    });

    document.addEventListener('change', function (event) {
        var target = event.target;

        if (!(target instanceof HTMLInputElement)) {
            return;
        }

        var group = target.dataset.cbSelectAll || target.dataset.cbSelectItem || '';

        if (group === '') {
            return;
        }

        var masterSelector = '[data-cb-select-all="' + group + '"]';
        var itemSelector = '[data-cb-select-item="' + group + '"]';

        if (target.matches(masterSelector)) {
            document.querySelectorAll(itemSelector).forEach(function (checkbox) {
                checkbox.checked = target.checked;
            });
        }

        var masters = document.querySelectorAll(masterSelector);
        var items = document.querySelectorAll(itemSelector);
        var checkedCount = document.querySelectorAll(itemSelector + ':checked').length;

        masters.forEach(function (master) {
            master.checked = items.length > 0 && checkedCount === items.length;
            master.indeterminate = checkedCount > 0 && checkedCount < items.length;
        });
    });

    // Sortable tables (Libraries screen): a click on a header sorts by that column, again to reverse.
    function initializeTableSorting() {
        document.querySelectorAll('[data-cb-sortable-table]').forEach(function (table) {
            var buttons = table.querySelectorAll('[data-cb-table-sort]');
            var body = table.tBodies[0];

            if (!body) {
                return;
            }

            buttons.forEach(function (button, index) {
                button.addEventListener('click', function () {
                    var direction = button.parentElement.getAttribute('aria-sort') === 'ascending' ? -1 : 1;
                    var numeric = button.dataset.cbTableSort === 'number';
                    var rows = Array.from(body.rows).map(function (row, position) {
                        var cell = row.cells[index];

                        return {
                            row: row,
                            position: position,
                            value: cell ? (cell.dataset.cbSortValue || cell.textContent.trim()) : ''
                        };
                    });

                    rows.sort(function (left, right) {
                        var comparison = numeric
                            ? Number(left.value) - Number(right.value)
                            : left.value.localeCompare(right.value, undefined, { sensitivity: 'base', numeric: true });

                        return comparison === 0 ? left.position - right.position : comparison * direction;
                    });

                    rows.forEach(function (item) {
                        body.appendChild(item.row);
                    });
                    buttons.forEach(function (otherButton) {
                        otherButton.parentElement.setAttribute(
                            'aria-sort',
                            otherButton !== button ? 'none' : (direction === 1 ? 'ascending' : 'descending')
                        );
                    });
                });
            });
        });
    }

    // The number of GitHub stars, shown when the public API answers; the link works without it.
    function initializeGithubStars() {
        var link = document.querySelector('[data-cb-github-stars]');
        var counter = link ? link.querySelector('[data-cb-github-stars-count]') : null;
        var badge = link ? link.querySelector('.cb-about-github-stars') : null;

        if (!link || !counter || !badge || typeof window.fetch !== 'function') {
            return;
        }

        window.fetch('https://api.github.com/repos/' + link.dataset.cbGithubStars, { headers: { Accept: 'application/vnd.github+json' } })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (repository) {
                if (repository && Number.isInteger(repository.stargazers_count)) {
                    counter.textContent = new Intl.NumberFormat(document.documentElement.lang || undefined).format(repository.stargazers_count);
                    badge.hidden = false;
                }
            })
            .catch(function () {});
    }

    // The presentation block can be hidden; the choice is kept in this browser.
    function initializePresentationVisibility() {
        var block = document.querySelector('[data-cb-about-top]');
        var restore = document.querySelector('[data-cb-about-restore]');
        var hide = document.querySelector('[data-cb-about-hide]');
        var show = document.querySelector('[data-cb-about-show]');
        var key = 'cbng.dashboard.presentationHidden';

        if (!block || !restore || !hide || !show) {
            return;
        }

        var apply = function (hidden) {
            block.hidden = hidden;
            restore.hidden = !hidden;
        };
        var store = function (hidden) {
            try {
                if (hidden) {
                    window.localStorage.setItem(key, '1');
                } else {
                    window.localStorage.removeItem(key);
                }
            } catch {
                // Storage can be blocked: the block is then hidden for this visit only.
            }
        };
        var remembered = false;

        try {
            remembered = window.localStorage.getItem(key) === '1';
        } catch {
            // Without storage nothing is remembered: the block is shown.
        }

        apply(remembered);
        hide.addEventListener('click', function () {
            apply(true);
            store(true);
            show.focus();
        });
        show.addEventListener('click', function () {
            apply(false);
            store(false);
            hide.focus();
        });
    }

    // A button with data-cb-confirm asks for confirmation before it submits its form.
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-cb-confirm]');

        if (button && !window.confirm(button.dataset.cbConfirm)) {
            event.preventDefault();
        }
    });

    initializeTooltips();
    initializeEasterEgg();
    initializeTableSorting();
    initializePresentationVisibility();
    initializeGithubStars();
}());
