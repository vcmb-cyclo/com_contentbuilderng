<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

\defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$plugins = is_array($this->plugins ?? null) ? $this->plugins : [];
$columns = [
    ['JGRID_HEADING_ID', 'number', 'w-1 text-center'],
    ['COM_CONTENTBUILDERNG_PLUGIN', 'text', 'cb-extension-name'],
    ['COM_CONTENTBUILDERNG_ABOUT_EXTENSION_CATEGORY', 'text', ''],
    ['COM_CONTENTBUILDERNG_PLUGIN_STATUS', 'number', 'text-center'],
    ['COM_CONTENTBUILDERNG_ABOUT_EXTENSION_PURPOSE', 'text', 'cb-extension-description-column'],
    ['JVERSION', 'text', ''],
];
?>
<div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h2 class="h5 mb-1"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_EXTENSIONS_TITLE'); ?></h2>
            <p class="text-muted mb-0"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_EXTENSIONS_DESC'); ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm btn-outline-primary" href="<?php echo Route::_('index.php?option=com_plugins&view=plugins&filter[search]=' . rawurlencode('contentbuilder ng'), false); ?>">
                <span class="fa-solid fa-plug" aria-hidden="true"></span>
                <?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_EXTENSIONS_MANAGE_PLUGINS'); ?>
            </a>
        </div>
    </div>
    <div class="card-body">
        <?php if ($plugins === []) : ?>
            <div class="alert alert-info mb-0">
                <?php echo Text::_('COM_CONTENTBUILDERNG_PLUGINS_NOT_AVAILABLE'); ?>
            </div>
        <?php else : ?>
            <div class="table-responsive">
                <table id="cb-extensions-table" class="table table-sm table-striped align-middle mb-0" data-cb-sortable-table>
                    <thead>
                    <tr>
                        <?php foreach ($columns as [$labelKey, $sortType, $columnClass]) : ?>
                            <th scope="col"<?php echo $columnClass !== '' ? ' class="' . htmlspecialchars($columnClass, ENT_QUOTES, 'UTF-8') . '"' : ''; ?> aria-sort="none">
                                <button type="button" class="btn btn-link p-0 text-reset text-decoration-none fw-bold" data-cb-table-sort="<?php echo htmlspecialchars($sortType, ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::_($labelKey); ?></button>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($plugins as $plugin) : ?>
                        <?php
                        $pluginId = (int) ($plugin['id'] ?? 0);
                        $pluginEditUrl = $pluginId > 0
                            ? Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $pluginId, false)
                            : '';
                        ?>
                        <?php $isEnabled = !empty($plugin['enabled']); ?>
                        <tr>
                            <td class="text-center" data-cb-sort-value="<?php echo htmlspecialchars((string) $pluginId, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string) $pluginId, ENT_QUOTES, 'UTF-8'); ?></td>
                            <th scope="row">
                                <?php if ($pluginEditUrl !== '') : ?>
                                    <a href="<?php echo htmlspecialchars($pluginEditUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                        <strong><?php echo htmlspecialchars((string) ($plugin['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </a>
                                <?php else : ?>
                                    <strong><?php echo htmlspecialchars((string) ($plugin['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong>
                                <?php endif; ?>
                                <span class="text-muted small d-block">
                                    <?php echo htmlspecialchars((string) ($plugin['group'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> /
                                    <?php echo htmlspecialchars((string) ($plugin['element'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </th>
                            <td><?php echo htmlspecialchars((string) ($plugin['category'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-center" data-cb-sort-value="<?php echo htmlspecialchars($isEnabled ? '1' : '0', ENT_QUOTES, 'UTF-8'); ?>">
                                <?php if ($this->canEditPluginState && $pluginId > 0) : ?>
                                    <button type="button"
                                        class="tbody-icon js-cb-plugin-state<?php echo htmlspecialchars($isEnabled ? ' active' : '', ENT_QUOTES, 'UTF-8'); ?>"
                                        data-plugin-id="<?php echo htmlspecialchars((string) $pluginId, ENT_QUOTES, 'UTF-8'); ?>"
                                        title="<?php echo htmlspecialchars(Text::_($isEnabled ? 'JPUBLISHED' : 'JUNPUBLISHED'), ENT_QUOTES, 'UTF-8'); ?>"
                                        aria-pressed="<?php echo htmlspecialchars($isEnabled ? 'true' : 'false', ENT_QUOTES, 'UTF-8'); ?>"
                                        aria-label="<?php echo htmlspecialchars(Text::_($isEnabled ? 'JPUBLISHED' : 'JUNPUBLISHED'), ENT_QUOTES, 'UTF-8'); ?>">
                                        <span class="<?php echo htmlspecialchars($isEnabled ? 'icon-publish' : 'icon-unpublish', ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></span>
                                    </button>
                                <?php else : ?>
                                    <span class="tbody-icon<?php echo htmlspecialchars($isEnabled ? ' active' : '', ENT_QUOTES, 'UTF-8'); ?>"
                                        title="<?php echo htmlspecialchars(Text::_($isEnabled ? 'JPUBLISHED' : 'JUNPUBLISHED'), ENT_QUOTES, 'UTF-8'); ?>">
                                        <span class="<?php echo htmlspecialchars($isEnabled ? 'icon-publish' : 'icon-unpublish', ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></span>
                                        <span class="visually-hidden"><?php echo htmlspecialchars(Text::_($isEnabled ? 'JPUBLISHED' : 'JUNPUBLISHED'), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php $purpose = htmlspecialchars((string) ($plugin['purpose'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                <div class="cb-extension-description" title="<?php echo htmlspecialchars((string) ($plugin['purpose'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string) ($plugin['purpose'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td>
                                <?php $pluginVersion = (string) ($plugin['version'] ?? ''); ?>
                                <?php if ($pluginVersion !== '' && $this->canViewChangelog && ($plugin['changelogUrl'] ?? '') !== '' && $pluginId > 0) : ?>
                                    <?php
                                    // Same dialog as Joomla's Extensions: Manage screen: the version opens the changelog.
                                    $changelogDialog = [
                                        'popupType' => 'ajax',
                                        'textHeader' => Text::sprintf('COM_INSTALLER_CHANGELOG_TITLE', (string) ($plugin['name'] ?? ''), $pluginVersion),
                                        'src' => Route::_('index.php?option=com_installer&task=manage.loadChangelogRaw&eid=' . $pluginId . '&source=manage&format=raw', false),
                                        'width' => '800px',
                                        'height' => 'fit-content',
                                    ];
                                    ?>
                                    <button type="button" class="btn btn-info btn-sm"
                                        data-joomla-dialog="<?php echo htmlspecialchars(json_encode($changelogDialog, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($pluginVersion, ENT_QUOTES, 'UTF-8'); ?>
                                    </button>
                                <?php elseif ($pluginVersion !== '') : ?>
                                    <span class="badge bg-info"><?php echo htmlspecialchars($pluginVersion, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
