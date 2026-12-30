(function () {
    'use strict';

    /**
     * Fills in the badge of the Audit tile of the dashboard: the audit scans the tables,
     * so it is asked for in the background and the tile shows a spinner until the number
     * of issues is known.
     */
    function initialize() {
        var form = document.getElementById('cb-tools-audit-form');
        var badge = document.querySelector('[data-cb-audit-badge]');

        if (!form || !badge || !form.dataset.cbSummaryUrl) {
            return;
        }

        var show = function (css, html, label) {
            badge.className = 'cb-tile__badge badge ' + css;
            badge.innerHTML = html;
            badge.setAttribute('title', label);
        };
        var visuallyHidden = function (label) {
            var span = document.createElement('span');
            span.className = 'visually-hidden';
            span.textContent = ' – ' + label;

            return span.outerHTML;
        };

        fetch(form.dataset.cbSummaryUrl, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.ok ? response.json() : Promise.reject(new Error(String(response.status)));
        }).then(function (payload) {
            var issues = payload && payload.data ? parseInt(payload.data.issues, 10) : NaN;

            if (isNaN(issues)) {
                throw new Error('invalid');
            }

            if (issues === 0) {
                var clean = Joomla.Text._('COM_CONTENTBUILDERNG_TOOLS_AUDIT_CLEAN');
                show('bg-success', '<span class="icon-check" aria-hidden="true"></span>' + visuallyHidden(clean), clean);

                return;
            }

            var label = Joomla.Text._(issues === 1 ? 'COM_CONTENTBUILDERNG_TOOLS_AUDIT_ISSUES_1' : 'COM_CONTENTBUILDERNG_TOOLS_AUDIT_ISSUES')
                .replace('%d', String(issues));
            show('bg-danger', String(issues) + visuallyHidden(label), label);
        }).catch(function () {
            var label = Joomla.Text._('COM_CONTENTBUILDERNG_TOOLS_AUDIT_UNAVAILABLE');
            show('bg-secondary', '?' + visuallyHidden(label), label);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
}());
