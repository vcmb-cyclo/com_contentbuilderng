<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * About / Statistics: the ContentBuilder NG tables, with their rows and sizes.
 */

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$wa = RuntimeContextHelper::getApplication()->getDocument()->getWebAssetManager();
$wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');
$wa->useScript('com_contentbuilderng.admin-about.js');

$auditReport = is_array($this->auditReport ?? null) ? $this->auditReport : [];
$cbTableStats = is_array($auditReport['cb_tables'] ?? null) ? $auditReport['cb_tables'] : [];
$cbTableSummary = (array) ($cbTableStats['summary'] ?? []);
$cbTableDetails = array_filter((array) ($cbTableStats['tables'] ?? []), 'is_array');
$notAvailable = Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
$sortButton = static fn (string $label, string $type): string => '<th scope="col" aria-sort="none"><button type="button" '
    . 'class="btn btn-link p-0 text-reset text-decoration-none" data-cb-table-sort="' . $type . '">'
    . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</button></th>';
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<div class="card" id="cb-statistics-section">
    <div class="card-body p-3 p-lg-4">
        <h4 class="h6"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT_CB_TABLE_STATS'); ?></h4>
        <?php if ($cbTableDetails === []) : ?>
            <div class="alert alert-info mb-0"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT_NO_CB_TABLE_STATS'); ?></div>
        <?php else : ?>
            <div class="table-responsive">
                <table id="cb-statistics-table" class="table table-sm table-striped align-middle mb-0" data-cb-sortable-table>
                    <thead>
                        <tr>
                            <?php echo $sortButton(Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT_TABLE'), 'text'); ?>
                            <?php echo $sortButton(Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT_COUNT'), 'number'); ?>
                            <?php echo $sortButton(Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT_ENGINE'), 'text'); ?>
                            <?php echo $sortButton(Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT_COLLATION'), 'text'); ?>
                            <?php echo $sortButton(Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT_SIZE'), 'number'); ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($cbTableDetails as $table) : ?>
                        <?php $rows = (int) ($table['rows'] ?? 0); $sizeBytes = (int) ($table['size_bytes'] ?? 0); ?>
                        <tr>
                            <td><code><?php echo $escape((string) ($table['table'] ?? '')); ?></code></td>
                            <td data-cb-sort-value="<?php echo number_format($rows, 0, '', ''); ?>"><?php echo number_format($rows, 0, '.', ' '); ?></td>
                            <td><?php echo $escape((string) (($table['engine'] ?? '') !== '' ? $table['engine'] : $notAvailable)); ?></td>
                            <td><?php echo $escape((string) (($table['collation'] ?? '') !== '' ? $table['collation'] : $notAvailable)); ?></td>
                            <td data-cb-sort-value="<?php echo number_format($sizeBytes, 0, '', ''); ?>"><?php echo (string) HTMLHelper::_('number.bytes', $sizeBytes); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold">
                            <td><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT_CB_TABLES_TOTAL'); ?> (<?php echo (int) ($cbTableSummary['tables_total'] ?? count($cbTableDetails)); ?>)</td>
                            <td><?php echo number_format((int) ($cbTableSummary['rows_total'] ?? 0), 0, '.', ' '); ?></td>
                            <td></td>
                            <td></td>
                            <td><?php echo (string) HTMLHelper::_('number.bytes', (int) ($cbTableSummary['size_bytes_total'] ?? 0)); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
