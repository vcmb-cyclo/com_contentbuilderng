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

import { cbSubmitTaskAjax } from 'com_contentbuilderng.form-edit-ajax';
import { cbSaveFailedMessage, cbState, cbUnnamedLabel } from 'com_contentbuilderng.form-edit-config';
import { cbHandleDirtyInteraction } from 'com_contentbuilderng.form-edit-dirty-tracking';

document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('adminForm');

    if (!form) {
        return;
    }

    var setValue = function(name, value) {
        var element = form.elements[name];
        if (element) {
            element.value = value;
        }
    };

    document.querySelectorAll('#adminForm .js-stools-column-order').forEach(function(link) {
        link.addEventListener('click', function(event) {
            event.preventDefault();

            var order = String(link.getAttribute('data-order') || '');
            var dir = String(link.getAttribute('data-direction') || 'ASC').toUpperCase();

            setValue('filter_order', order);
            setValue('filter_order_Dir', dir.toLowerCase());
            setValue('list[ordering]', order);
            setValue('list[direction]', dir.toLowerCase());
            setValue('list[fullordering]', order !== '' ? (order + ' ' + dir) : '');
            setValue('limitstart', 0);
            setValue('task', 'form.display');

            form.submit();
        });
    });

    form.querySelectorAll('input[name^="jform[order]["]').forEach(function(input) {
        var sanitize = function() {
            input.value = String(input.value || '').replace(/[^0-9]/g, '');
        };

        input.setAttribute('inputmode', 'numeric');
        input.setAttribute('pattern', '[0-9]*');

        input.addEventListener('input', sanitize);
        input.addEventListener('paste', function() {
            window.setTimeout(sanitize, 0);
        });
    });

    var elementsTable = document.querySelector('.cb-elements-table[data-cb-elements-ordering="1"]');
    if (!elementsTable || !elementsTable.tBodies.length) {
        return;
    }

    var elementsTableBody = elementsTable.tBodies[0];
    var draggedRow = null;

    var getOrderRows = function() {
        return Array.prototype.slice.call(elementsTableBody.querySelectorAll('tr[data-cb-row-id]'));
    };

    var getRowOrderInput = function(row) {
        return row ? row.querySelector('input[name^="jform[order]["]') : null;
    };

    var refreshElementOrderValues = function() {
        var rows = getOrderRows();
        var values = rows.map(function(row, index) {
            var input = getRowOrderInput(row);
            var value = input ? parseInt(input.value, 10) : 0;

            return Number.isFinite(value) && value > 0 ? value : index + 1;
        }).sort(function(left, right) {
            return left - right;
        });

        rows.forEach(function(row, index) {
            var input = getRowOrderInput(row);
            if (input) {
                input.value = String(values[index] || index + 1);
            }
        });
    };

    var getDropTargetRow = function(clientY) {
        var rows = getOrderRows().filter(function(row) {
            return row !== draggedRow;
        });

        return rows.reduce(function(closest, row) {
            var box = row.getBoundingClientRect();
            var offset = clientY - box.top - (box.height / 2);

            if (offset < 0 && offset > closest.offset) {
                return {
                    offset: offset,
                    row: row
                };
            }

            return closest;
        }, {
            offset: Number.NEGATIVE_INFINITY,
            row: null
        }).row;
    };

    elementsTableBody.querySelectorAll('.cb-elements-drag-handle:not([disabled])').forEach(function(handle) {
        var row = handle.closest('tr[data-cb-row-id]');
        if (!row) {
            return;
        }

        handle.setAttribute('draggable', 'true');

        handle.addEventListener('dragstart', function(event) {
            draggedRow = row;
            row.classList.add('cb-elements-row-dragging');

            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(row.getAttribute('data-cb-row-id') || ''));
            }
        });

        handle.addEventListener('dragend', function() {
            row.classList.remove('cb-elements-row-dragging');
            draggedRow = null;
        });
    });

    elementsTableBody.addEventListener('dragover', function(event) {
        if (!draggedRow) {
            return;
        }

        event.preventDefault();
        var targetRow = getDropTargetRow(event.clientY);

        if (targetRow) {
            elementsTableBody.insertBefore(draggedRow, targetRow);
        } else {
            elementsTableBody.appendChild(draggedRow);
        }
    });

    elementsTableBody.addEventListener('drop', function(event) {
        if (!draggedRow) {
            return;
        }

        event.preventDefault();
        refreshElementOrderValues();
        cbHandleDirtyInteraction();
    });
});

export function cbHandleItemLabelBlur(input, elementId) {
    if (!input) {
        return;
    }

    var value = String(input.value || '').trim();
    if (value === '') {
        value = cbUnnamedLabel;
    }

    input.value = value;
    input.style.display = 'none';

    var displayNode = document.getElementById('itemLabels_' + elementId);
    if (displayNode) {
        displayNode.style.display = 'block';
        displayNode.innerHTML = '';
        var strong = document.createElement('b');
        strong.textContent = value;
        displayNode.appendChild(strong);
    }

    var lastSaved = String(input.getAttribute('data-cb-last-saved') || '');
    if (lastSaved === value) {
        return;
    }

    cbState.lastRowId = String(elementId);
    cbSubmitTaskAjax(
        'form.save_labels',
        cbState.lastRowId,
        function() {
            input.setAttribute('data-cb-last-saved', value);
        },
        function(message) {
            input.setAttribute('data-cb-last-saved', lastSaved);
            alert(message || cbSaveFailedMessage);
        }
    );
}
