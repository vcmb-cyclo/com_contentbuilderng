<?php

/**
 * @package     ContentBuilderNG
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Language\Text;

/** @var array<string,mixed> $displayData */
$audit = is_array($displayData['audit'] ?? null) ? $displayData['audit'] : [];
$data = is_array($audit['data'] ?? null) ? $audit['data'] : [];
$source = trim(CastHelper::toString($data['source_type'] ?? '')) . ' / ' . CastHelper::toInt($data['source_reference_id'] ?? 0);
$sourceTitle = trim(CastHelper::toString($data['source_title'] ?? ''));
?>
<div class="p-3" data-cb-live-fragment="data">
    <div class="alert alert-info">
        <span class="fa-solid fa-bug me-1" aria-hidden="true"></span><?php echo Text::_('COM_CONTENTBUILDERNG_AUDIT_SAVED_CONFIGURATION_NOTICE'); ?>
    </div>

    <h2 class="h5"><?php echo Text::_('COM_CONTENTBUILDERNG_TAB_DATA'); ?></h2>
    <table class="table table-sm">
        <tbody>
            <tr>
                <th scope="row" class="w-50"><?php echo Text::_('COM_CONTENTBUILDERNG_FORM_SOURCE'); ?></th>
                <td>
                    <?php echo htmlspecialchars($source, ENT_QUOTES, 'UTF-8'); ?>
                    <?php if ($sourceTitle !== '') : ?>
                        <br><span class="text-muted"><?php echo htmlspecialchars($sourceTitle, ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php echo Text::_('COM_CONTENTBUILDERNG_AUDIT_INFO_RECORDS'); ?></th>
                <td>
                    <?php echo htmlspecialchars(CastHelper::toString($data['records_total'] ?? 0), ENT_QUOTES, 'UTF-8'); ?>
                    <?php if (empty($data['records_count_available'])) : ?>
                        <span class="text-muted">(<?php echo Text::_('COM_CONTENTBUILDERNG_AUDIT_INFO_UNAVAILABLE'); ?>)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php echo Text::_('COM_CONTENTBUILDERNG_AUDIT_INFO_ELEMENTS'); ?></th>
                <td>
                    <?php echo CastHelper::toInt($data['elements_total'] ?? 0); ?>
                    (<?php echo CastHelper::toInt($data['elements_published'] ?? 0); ?> <?php echo Text::_('COM_CONTENTBUILDERNG_LIST_STATES_PUBLISHED'); ?>,
                    <?php echo CastHelper::toInt($data['elements_editable'] ?? 0); ?> <?php echo Text::_('COM_CONTENTBUILDERNG_EDITABLE'); ?>)
                </td>
            </tr>
        </tbody>
    </table>
</div>
