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
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

/*
 * About / Log: the tail of the latest log, loaded by the Show log tile (task dashboard.showLog).
 */

$notAvailable = Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
$logReport = is_array($this->logReport ?? null) ? $this->logReport : [];
$logFileName = CastHelper::toString($logReport['file'] ?? $notAvailable);
$logSize = CastHelper::toInt($logReport['size'] ?? 0);
$logLoadedAt = CastHelper::toString($logReport['loaded_at'] ?? $notAvailable);
$logContent = CastHelper::toString($logReport['content'] ?? '');
$logTruncated = CastHelper::toInt($logReport['truncated'] ?? 0) === 1;
$logTailBytes = CastHelper::toInt($logReport['tail_bytes'] ?? 0);

// Newest line first.
$logLines = $logContent === '' ? [] : (preg_split('/\r\n|\r|\n/', $logContent) ?: []);
$logDisplayContent = implode(PHP_EOL, array_reverse($logLines));
?>

<div class="card mt-3" id="cb-about-log">
    <div class="card-body">
        <h2 class="h5 card-title mb-3"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_LOG_TITLE'); ?></h2>
        <form action="<?php echo Route::_('index.php?option=com_contentbuilderng&task=dashboard.showLog'); ?>" method="post" class="mb-3">
            <?php echo HTMLHelper::_('form.token'); ?>
            <button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_SHOW_LOG'); ?></button>
        </form>

        <?php if ($logReport === []) : ?>
            <div class="alert alert-info mb-0">
                <?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_LOG_EMPTY'); ?>
            </div>
        <?php else : ?>
            <p class="text-muted small mb-2">
                <?php echo Text::sprintf(
                    'COM_CONTENTBUILDERNG_ABOUT_LOG_LAST_READ',
                    htmlspecialchars($logFileName, ENT_QUOTES, 'UTF-8'),
                    number_format($logSize, 0, '.', ' '),
                    htmlspecialchars($logLoadedAt, ENT_QUOTES, 'UTF-8')
                ); ?>
            </p>

            <?php if ($logTruncated) : ?>
                <div class="alert alert-warning py-2">
                    <?php echo Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_LOG_TRUNCATED', max(1, $logTailBytes)); ?>
                </div>
            <?php endif; ?>

            <?php if ($logDisplayContent === '') : ?>
                <div class="alert alert-info mb-0">
                    <?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_LOG_NO_CONTENT'); ?>
                </div>
            <?php else : ?>
                <pre class="cb-about-log-content bg-body-tertiary text-body p-3 border rounded small mb-0"><?php echo htmlspecialchars($logDisplayContent, ENT_QUOTES, 'UTF-8'); ?></pre>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
