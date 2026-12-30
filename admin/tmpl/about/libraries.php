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

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Language\Text;

/*
 * About / Libraries: the PHP and JavaScript libraries used by the component, as in the
 * BreezingForms NG dashboard.
 */

$phpLibraries = (array) $this->phpLibraries;
$javascriptLibraries = (array) $this->javascriptLibraries;
$notAvailable = Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
$escape = static fn (mixed $value): string => htmlspecialchars(CastHelper::toString($value), ENT_QUOTES, 'UTF-8');
$language = \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()->getLanguage()->getTag();
$formatDate = static function (string $date) use ($language): string {
    $date = trim($date);

    if ($date === '') {
        return '';
    }

    try {
        $formatted = (new \IntlDateFormatter(
            str_replace('-', '_', $language),
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            'UTC',
            \IntlDateFormatter::GREGORIAN,
            'd MMM y'
        ))->format(new \DateTimeImmutable($date, new \DateTimeZone('UTC')));

        return is_string($formatted) ? $formatted : '';
    } catch (\Throwable) {
        return '';
    }
};
// The name opens the project page; its description shows as a tooltip.
$libraryName = static function (array $library) use ($escape): string {
    $name = $escape($library['name'] ?? '');

    if (($library['url'] ?? '') === '') {
        return $name;
    }

    return '<a href="' . $escape($library['url']) . '" target="_blank" rel="noopener noreferrer"'
        . (($library['description'] ?? '') !== '' ? ' title="' . $escape($library['description']) . '"' : '')
        . '>' . $name . '</a>';
};
// The use as an icon: its text is the tooltip, also read by screen readers.
$libraryUse = static function (array $library) use ($escape): string {
    [$order, $icon, $text] = !empty($library['direct']) || empty($library['needed_by'])
        ? [1, 'fa-circle-check', Text::_('COM_CONTENTBUILDERNG_LIBRARY_USE_DIRECT')]
        : [2, 'fa-link', Text::sprintf('COM_CONTENTBUILDERNG_LIBRARY_USE_NEEDED', implode(', ', (array) $library['needed_by']))];

    return '<td data-cb-sort-value="' . $order . '"><span class="d-inline-block position-relative" title="' . $escape($text) . '">'
        . '<span class="fa-solid ' . $icon . ' fa-fw" aria-hidden="true"></span>'
        . '<span class="visually-hidden">' . $escape($text) . '</span></span></td>';
};
$sortHeader = static fn (string $labelKey): string => '<th scope="col" aria-sort="none"><button type="button" '
    . 'class="btn btn-link p-0 text-reset text-decoration-none fw-bold" data-cb-table-sort="text">'
    . htmlspecialchars(Text::_($labelKey), ENT_QUOTES, 'UTF-8') . '</button></th>';
$dateCell = static fn (array $library): string => '<td data-cb-sort-value="' . $escape(substr(CastHelper::toString($library['released'] ?? ''), 0, 10)) . '">'
    . $escape($formatDate(CastHelper::toString($library['released'] ?? '')) ?: $notAvailable) . '</td>';
?>

<div class="card mt-3">
    <div class="card-body p-0">
        <div class="cb-about-libraries" id="cb-about-php-libraries">
            <h2 class="h5 cb-about-libraries-title"><?php echo Text::plural('COM_CONTENTBUILDERNG_N_PHP_LIBRARIES', count($phpLibraries)); ?></h2>
            <div class="cb-about-libraries-body">
                <?php if ($phpLibraries === []) : ?>
                    <div class="alert alert-info mb-0">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_PHP_LIBRARIES_NOT_AVAILABLE'); ?>
                    </div>
                <?php else : ?>
                    <div class="table-responsive">
                        <table id="cb-php-libraries-table" class="table table-sm table-striped align-middle mb-0" data-cb-sortable-table>
                            <thead>
                            <tr>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_JS_LIBRARY'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_JS_LIBRARY_VERSION'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_LIBRARY_RELEASED'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_LIBRARY_LICENSE'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_LIBRARY_USE'); ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($phpLibraries as $library) : ?>
                                <tr>
                                    <td><?php echo $libraryName($library); ?></td>
                                    <td><?php echo $escape(($library['version'] ?? '') !== '' ? $library['version'] : $notAvailable); ?></td>
                                    <?php echo $dateCell($library); ?>
                                    <td><?php echo $escape(($library['license'] ?? '') !== '' ? $library['license'] : $notAvailable); ?></td>
                                    <?php echo $libraryUse($library); ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-body p-0">
        <div class="cb-about-libraries" id="cb-about-js-libraries">
            <h2 class="h5 cb-about-libraries-title"><?php echo Text::plural('COM_CONTENTBUILDERNG_N_JS_LIBRARIES', count($javascriptLibraries)); ?></h2>
            <div class="cb-about-libraries-body">
                <?php if ($javascriptLibraries === []) : ?>
                    <div class="alert alert-info mb-0">
                        <?php echo Text::_('COM_CONTENTBUILDERNG_JS_LIBRARIES_NOT_AVAILABLE'); ?>
                    </div>
                <?php else : ?>
                    <div class="table-responsive">
                        <table id="cb-js-libraries-table" class="table table-sm table-striped align-middle mb-0" data-cb-sortable-table>
                            <thead>
                            <tr>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_JS_LIBRARY'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_JS_LIBRARY_VERSION'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_LIBRARY_RELEASED'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_JS_LIBRARY_ASSETS'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_JS_LIBRARY_SOURCE'); ?>
                                <?php echo $sortHeader('COM_CONTENTBUILDERNG_LIBRARY_LICENSE'); ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($javascriptLibraries as $library) : ?>
                                <tr>
                                    <td><?php echo $libraryName($library); ?></td>
                                    <td><?php echo $escape($library['version'] ?? $notAvailable); ?></td>
                                    <?php echo $dateCell($library); ?>
                                    <td class="text-break"><?php echo $escape($library['assets'] ?? $notAvailable); ?></td>
                                    <td>
                                        <?php if (!empty($library['external'])) : ?>
                                            <span class="cb-about-source-badge cb-about-source-badge--external"><?php echo $escape($library['source'] ?? $notAvailable); ?></span>
                                        <?php else : ?>
                                            <?php echo $escape($library['source'] ?? $notAvailable); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $escape(($library['license'] ?? '') !== '' ? $library['license'] : $notAvailable); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
