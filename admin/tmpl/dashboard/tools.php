<?php

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/*
 * The tools of the About screen as tiles, like the dashboard of BreezingForms NG. A tile that acts
 * is a button of its own small form, with its token; a tile that opens a screen is a link.
 * The tasks are those of the former Actions menu, still guarded by the controllers (core.admin).
 */

$canAdmin = (bool) \CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper::getApplication()
    ->getIdentity()?->authorise('core.admin', 'com_contentbuilderng');
$libraryCounts = Text::plural('COM_CONTENTBUILDERNG_N_PHP_LIBRARIES', count((array) $this->phpLibraries))
    . ' · ' . Text::plural('COM_CONTENTBUILDERNG_N_JS_LIBRARIES', count((array) $this->javascriptLibraries));

// Each tile: id, icon, title key, description key, then either a task (form) or a link.
$maintenanceTiles = [];
$transferTiles = [];

if ($canAdmin) {
    $maintenanceTiles = [
        ['id' => 'cb-tools-audit', 'icon' => 'fa-stethoscope', 'title' => 'COM_CONTENTBUILDERNG_ABOUT_RUN_AUDIT',
            'desc' => 'COM_CONTENTBUILDERNG_ABOUT_TILE_AUDIT_DESC', 'task' => 'dashboard.runAudit', 'async' => true],
        ['id' => 'cb-tools-log', 'icon' => 'fa-file-lines', 'title' => 'COM_CONTENTBUILDERNG_ABOUT_SHOW_LOG',
            'desc' => 'COM_CONTENTBUILDERNG_ABOUT_TILE_LOG_DESC', 'task' => 'dashboard.showLog', 'counts' => $this->logReport['counts'] ?? []],
        ['id' => 'cb-tools-trash', 'icon' => 'fa-trash-can', 'title' => 'COM_CONTENTBUILDERNG_ABOUT_TRASH_TITLE',
            'desc' => 'COM_CONTENTBUILDERNG_ABOUT_TILE_TRASH_DESC', 'badge' => (int) $this->trashedTotal,
            'url' => Route::_('index.php?option=com_contentbuilderng&view=dashboard&layout=trash', false)],
    ];
    $transferTiles = [        ['id' => 'cb-tools-export', 'icon' => 'fa-download', 'title' => 'COM_CONTENTBUILDERNG_ABOUT_EXPORT_CONFIGURATION',
            'desc' => 'COM_CONTENTBUILDERNG_ABOUT_TILE_EXPORT_DESC', 'task' => 'configtransfer.export'],
        ['id' => 'cb-tools-import', 'icon' => 'fa-upload', 'title' => 'COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION',
            'desc' => 'COM_CONTENTBUILDERNG_ABOUT_TILE_IMPORT_DESC', 'task' => 'configtransfer.import'],
    ];
}

$statisticsTiles = [
    ['id' => 'cb-tools-titlesets', 'icon' => 'fa-list', 'title' => 'COM_CONTENTBUILDERNG_TITLESETS_TITLE',
        'desc' => 'COM_CONTENTBUILDERNG_ABOUT_TILE_TITLESETS_DESC',
        'url' => Route::_('index.php?option=com_contentbuilderng&view=titlesets', false)],
    ['id' => 'cb-tools-statistics', 'icon' => 'fa-chart-column', 'title' => 'COM_CONTENTBUILDERNG_ABOUT_STATISTICS',
        'desc' => 'COM_CONTENTBUILDERNG_ABOUT_TILE_STATISTICS_DESC',
        'url' => Route::_('index.php?option=com_contentbuilderng&view=dashboard&layout=statistics', false)],
];

$informationTiles = [
    ['id' => 'cb-tools-libraries', 'icon' => 'fa-book', 'title' => 'COM_CONTENTBUILDERNG_ABOUT_LIBRARIES_TITLE',
        'description' => $libraryCounts,
        'url' => Route::_('index.php?option=com_contentbuilderng&view=dashboard&layout=libraries', false)],
    ['id' => 'cb-tools-mcp', 'logo' => true, 'state' => $this->mcpEnabled && $this->mcpRouted, 'title' => 'COM_CONTENTBUILDERNG_ABOUT_MCP_TITLE',
        'desc' => 'COM_CONTENTBUILDERNG_ABOUT_TILE_MCP_DESC',
        'url' => Route::_('index.php?option=com_contentbuilderng&view=dashboard&layout=mcp', false)],
];

/** One tile: a link, or the submit button of a form that posts its task with the token. */
$mcpLogo = Uri::root(true) . '/media/com_contentbuilderng/images/mcp/';
$renderTile = static function (array $tile) use ($mcpLogo): string {
    $title = htmlspecialchars(Text::_($tile['title']), ENT_QUOTES, 'UTF-8');
    $desc = htmlspecialchars($tile['description'] ?? Text::_($tile['desc']), ENT_QUOTES, 'UTF-8');
    $id = htmlspecialchars($tile['id'], ENT_QUOTES, 'UTF-8');
    // The MCP mark, in the variant made for the color scheme, cropped by the CSS to the mark alone.
    $icon = !empty($tile['logo'])
        ? '<span class="cb-tile__icon cb-tile__icon--logo" aria-hidden="true">'
            . '<img class="cb-mcp-logo cb-mcp-logo--light" src="' . $mcpLogo . 'light.svg" alt="">'
            . '<img class="cb-mcp-logo cb-mcp-logo--dark" src="' . $mcpLogo . 'dark.svg" alt=""></span>'
        : '<span class="cb-tile__icon fa-solid ' . htmlspecialchars($tile['icon'], ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></span>';
    $inner = $icon
        . '<span class="cb-tile__title">' . $title . '</span>'
        . '<span class="cb-tile__desc">' . $desc . '</span>';

    // Counted in the background so that the page is not slowed down: the script fills it in.
    if (!empty($tile['async'])) {
        $inner .= '<span class="cb-tile__badge badge bg-secondary" data-cb-audit-badge><span class="spinner-border spinner-border-sm" role="status">'
            . '<span class="visually-hidden">' . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_TOOLS_AUDIT_LOADING'), ENT_QUOTES, 'UTF-8')
            . '</span></span></span>';
    }

    if ($tile['id'] === 'cb-tools-log') {
        $counts = $tile['counts'];
        $errors = (int) ($counts['error'] ?? 0);
        $warnings = (int) ($counts['warning'] ?? 0);
        $color = !$counts ? 'secondary' : ($errors ? 'danger' : ($warnings ? 'warning text-dark' : 'success'));
        $summary = $counts ? Text::sprintf('COM_CONTENTBUILDERNG_LOG_DAY', $errors, $warnings) : Text::_('COM_CONTENTBUILDERNG_LOG_UNREADABLE');
        $inner .= '<span class="cb-tile__badge badge bg-' . $color . '" title="' . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') . '">'
            . ($counts ? ($errors + $warnings ?: '✓') : '?') . '<span class="visually-hidden">' . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') . '</span></span>';
    }

    // The state of a switchable feature: green when it works, grey when it does not.
    if (array_key_exists('state', $tile)) {
        $inner .= $tile['state']
            ? '<span class="cb-tile__badge badge bg-success" data-mcp-state="enabled">'
                . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_ENABLED'), ENT_QUOTES, 'UTF-8') . '</span>'
            : '<span class="cb-tile__badge badge bg-secondary" data-mcp-state="disabled">'
                . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_MCP_STATUS_DISABLED'), ENT_QUOTES, 'UTF-8') . '</span>';
    }

    // The number of articles in the trash, as a badge on the tile.
    if (!empty($tile['badge'])) {
        $inner .= '<span class="cb-tile__badge badge bg-danger">' . number_format((int) $tile['badge'], 0, '.', ' ')
            . '<span class="visually-hidden"> – ' . htmlspecialchars(Text::plural('COM_CONTENTBUILDERNG_ABOUT_TRASH_TOTAL', (int) $tile['badge']), ENT_QUOTES, 'UTF-8')
            . '</span></span>';
    }

    if (isset($tile['task'])) {
        return '<button type="submit" form="' . $id . '-form" id="' . $id . '" class="cb-tile">' . $inner . '</button>';
    }

    return '<a id="' . $id . '" class="cb-tile" href="' . htmlspecialchars($tile['url'], ENT_QUOTES, 'UTF-8') . '">' . $inner . '</a>';
};
?>
<div class="d-flex flex-column gap-3 mt-3">
    <?php if ($maintenanceTiles !== []) : ?>
    <section class="card" id="cb-tools-maintenance" aria-labelledby="cb-tools-maintenance-title">
        <div class="card-body">
            <h2 class="h5" id="cb-tools-maintenance-title"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_TOOLS_MAINTENANCE_TITLE'); ?></h2>
            <?php foreach (array_merge($maintenanceTiles, $transferTiles) as $tile) : ?>
                <?php if (isset($tile['task'])) : ?>
                    <form action="<?php echo Route::_('index.php?option=com_contentbuilderng&task=' . $tile['task']); ?>" method="post" id="<?php echo htmlspecialchars($tile['id'], ENT_QUOTES, 'UTF-8'); ?>-form" class="d-none"<?php if (!empty($tile['async'])) : ?> data-cb-summary-url="<?php echo htmlspecialchars(Route::_('index.php?option=com_contentbuilderng&task=dashboard.auditSummary&format=json', false), ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?>>
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                <?php endif; ?>
            <?php endforeach; ?>
            <div class="cb-tiles">
                <?php foreach ($maintenanceTiles as $tile) : ?>
                    <?php echo $renderTile($tile); ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <?php endif; ?>

    <section class="card" id="cb-tools-stats" aria-labelledby="cb-tools-stats-title">
        <div class="card-body">
            <h2 class="h5" id="cb-tools-stats-title"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_STATISTICS'); ?></h2>
            <div class="cb-tiles">
                <?php foreach ($statisticsTiles as $tile) : ?>
                    <?php echo $renderTile($tile); ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <?php if ($transferTiles !== []) : ?>
    <section class="card" id="cb-tools-transfer" aria-labelledby="cb-tools-transfer-title">
        <div class="card-body">
            <h2 class="h5" id="cb-tools-transfer-title"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_TOOLS_TRANSFER_TITLE'); ?></h2>
            <div class="cb-tiles">
                <?php foreach ($transferTiles as $tile) : ?>
                    <?php echo $renderTile($tile); ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="card" id="cb-tools-information" aria-labelledby="cb-tools-information-title">
        <div class="card-body">
            <h2 class="h5" id="cb-tools-information-title"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_TOOLS_INFORMATION_TITLE'); ?></h2>
            <div class="cb-tiles">
                <?php foreach ($informationTiles as $tile) : ?>
                    <?php echo $renderTile($tile); ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>
