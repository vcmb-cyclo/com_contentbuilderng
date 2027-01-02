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

use CB\Component\Contentbuilderng\Administrator\Service\DashboardLogService;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

$filters = $this->logFilters;
$report = $this->logReport;
$base = 'index.php?option=com_contentbuilderng&view=dashboard&layout=log';
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$label = static fn(string $key): string => Text::_('COM_CONTENTBUILDERNG_LOG_' . strtoupper($key));
$colors = ['error' => 'danger', 'warning' => 'warning', 'info' => 'primary', 'debug' => 'secondary'];
$page = $report['page'];
$pages = max(1, (int) ceil($report['total'] / DashboardLogService::LIMIT));
$query = [];
foreach ($filters as $key => $value) {
    if ($value !== '') {
        $query['log_' . $key] = $value;
    }
}
?>
<form method="post" action="index.php?option=com_contentbuilderng" name="adminForm" id="adminForm">
    <input type="hidden" name="task" value="">
    <?php foreach ($query as $name => $value) : ?>
        <input type="hidden" name="<?php echo $name; ?>" value="<?php echo $escape($value); ?>">
    <?php endforeach; ?>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
<div class="row g-3 mb-3">
    <?php foreach ($colors as $level => $color) : ?>
        <div class="col-6 col-lg-3">
            <div class="card h-100 border-start border-4 border-<?php echo $escape($color); ?>">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <span class="fw-semibold"><?php echo $escape($label($level)); ?></span>
                    <strong class="fs-3"><?php echo (int) $report['counts'][$level]; ?></strong>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<section class="card">
    <div class="card-body">
        <h2 class="h5"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_LOG_TITLE'); ?></h2>
        <form method="get" action="index.php" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="option" value="com_contentbuilderng">
            <input type="hidden" name="view" value="dashboard">
            <input type="hidden" name="layout" value="log">
            <?php foreach (['source' => DashboardLogService::SOURCES, 'level' => DashboardLogService::LEVELS, 'period' => DashboardLogService::PERIODS] as $key => $choices) : ?>
                <div class="col-sm-4 col-xl-2">
                    <label class="form-label" for="log_<?php echo $escape($key); ?>"><?php echo $escape($label($key)); ?></label>
                    <select class="form-select" name="log_<?php echo $escape($key); ?>" id="log_<?php echo $escape($key); ?>">
                        <?php if ($key !== 'period') : ?><option value=""><?php echo Text::_('JALL'); ?></option><?php endif; ?>
                        <?php foreach ($choices as $choice) : ?>
                            <option value="<?php echo $escape($choice); ?>"<?php echo ($choice === $filters[$key] ? ' selected' : ''); ?>><?php echo $escape($label($choice)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
            <?php foreach (['from' => 'date', 'to' => 'date', 'user' => 'number', 'view' => 'text', 'search' => 'search'] as $key => $type) : ?>
                <div class="col-sm-4 col-xl-<?php echo ($key === 'search' ? 4 : 2); ?>">
                    <label class="form-label" for="log_<?php echo $escape($key); ?>"><?php echo $escape($label($key)); ?></label>
                    <input class="form-control" type="<?php echo $type; ?>" name="log_<?php echo $escape($key); ?>" id="log_<?php echo $escape($key); ?>" value="<?php echo $escape($filters[$key]); ?>">
                </div>
            <?php endforeach; ?>
            <div class="col-auto me-auto">
                <label class="form-check">
                    <input type="checkbox" class="form-check-input" name="log_success" value="1"<?php echo ($filters['success'] === '1' ? ' checked' : ''); ?>>
                    <?php echo $escape($label('success')); ?>
                </label>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary" type="submit"><?php echo $escape($label('filter')); ?></button>
                <a class="btn btn-outline-secondary" href="<?php echo Route::_($base); ?>"><?php echo Text::_('COM_CONTENTBUILDERNG_RESET'); ?></a>
            </div>
        </form>
        <?php if (!$report['rows']) : ?>
            <div class="alert alert-info"><?php echo $escape($label('empty')); ?></div>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead><tr>
                        <?php foreach (['date', 'level', 'source', 'user', 'view', 'event'] as $key) : ?>
                            <th scope="col"><?php echo $escape($label($key)); ?></th>
                        <?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($report['rows'] as $row) : ?>
                        <tr>
                            <td class="text-nowrap"><?php echo $escape($row['date']); ?></td>
                            <td><span class="badge text-bg-<?php echo $escape($colors[$row['level']]); ?>"><?php echo $escape($label($row['level'])); ?></span></td>
                            <td><?php echo $escape($label($row['source'])); ?></td>
                            <td><?php echo ($row['user'] === '' ? '—' : $escape($row['user'])); ?></td>
                            <td class="text-break"><?php echo $escape($row['view']) ?: '—'; ?></td>
                            <td class="w-50 text-break">
                                <details>
                                    <summary><?php echo $escape($row['message']); ?></summary>
                                    <small class="text-body-secondary"><?php echo $escape($row['file']); ?></small>
                                    <pre class="mb-0"><?php echo $escape($row['details']); ?></pre>
                                </details>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <nav class="d-flex align-items-center gap-2">
            <span class="me-auto"><?php echo Text::sprintf('COM_CONTENTBUILDERNG_LOG_TOTAL', $report['total'], $page, $pages); ?></span>
            <?php foreach ([$page - 1 => 'JPREV', $page + 1 => 'JNEXT'] as $target => $key) : ?>
                <?php if ($target > 0 && $target <= $pages) : ?>
                    <a class="btn btn-outline-secondary" href="<?php echo Route::_($base . '&' . http_build_query($query + ['log_page' => $target])); ?>"><?php echo Text::_($key); ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    </div>
</section>
