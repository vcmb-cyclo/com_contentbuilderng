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

import { cbInheritedFromLabel } from 'com_contentbuilderng.form-edit-config';

export function contentbuilderng_selectAll(checker, type) {
    var type = type == 'fe' ? 'jform[perms_fe][' : 'jform[perms][';
    for (var i = 0; i < document.adminForm.elements.length; i++) {
        if (typeof document.adminForm.elements[i].name != 'undefined' && document.adminForm.elements[i].name.startsWith(type) && document.adminForm.elements[i].name.endsWith(checker.value + "]")) {
            if (checker.checked) {
                document.adminForm.elements[i].checked = true;
            } else {
                document.adminForm.elements[i].checked = false;
            }
        }
    }
}

function cbRefreshInheritedPermissionMatrix() {
    const matrixInputs = Array.from(document.querySelectorAll('input[data-cb-perm-matrix="1"]'));

    if (!matrixInputs.length) {
        return;
    }

    const checkedMap = new Map();
    const labelMap = new Map();

    matrixInputs.forEach((input) => {
        const groupId = String(input.dataset.cbGroupId || '');
        const permKey = String(input.dataset.cbPermKey || '');

        if (!groupId || !permKey) {
            return;
        }

        const cellKey = `${groupId}:${permKey}`;

        if (input.checked) {
            checkedMap.set(cellKey, true);
        }

        const row = input.closest('tr');
        const label = row ? row.querySelector('.cb-perm-group-text') : null;
        if (label) {
            labelMap.set(groupId, label.textContent.trim());
        }
    });

    matrixInputs.forEach((input) => {
        const permKey = String(input.dataset.cbPermKey || '');
        const ancestorIds = String(input.dataset.cbAncestorIds || '')
            .split(',')
            .map((value) => value.trim())
            .filter(Boolean);
        const td = input.closest('td');

        input.indeterminate = false;

        if (!td) {
            return;
        }

        td.classList.remove('cb-perm-inherited');
        td.removeAttribute('title');

        if (input.checked) {
            return;
        }

        for (const ancestorId of ancestorIds) {
            if (!checkedMap.has(`${ancestorId}:${permKey}`)) {
                continue;
            }

            input.indeterminate = true;
            td.classList.add('cb-perm-inherited');

            const ancestorLabel = labelMap.get(ancestorId);
            if (ancestorLabel) {
                td.setAttribute('title', cbInheritedFromLabel + ' ' + ancestorLabel);
            }

            break;
        }
    });
}

document.addEventListener('DOMContentLoaded', cbRefreshInheritedPermissionMatrix);

document.addEventListener('change', function(event) {
    if (!event.target || !event.target.matches('input[data-cb-perm-matrix="1"]')) {
        return;
    }

    cbRefreshInheritedPermissionMatrix();
}, true);
