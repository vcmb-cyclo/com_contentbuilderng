<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * script.php (Installer Script)
 * - Single-file, clean & hardened, Joomla 6 style
 * - Keeps ALL legacy handling in best-effort mode
 * - Legacy plugins: DISABLE ONLY (no uninstall), with optional best-effort folder cleanup
 */

\defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\UploadDirectoryProtectionAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataMigrationHelper;
use CB\Component\Contentbuilderng\Administrator\Service\InstallSummary;
use CB\Component\Contentbuilderng\Administrator\Service\InstallerService;
use CB\Component\Contentbuilderng\Administrator\Service\MigrationService;
use CB\Component\Contentbuilderng\Administrator\Service\PathService;
use CB\Component\Contentbuilderng\Administrator\Service\PluginInstallerService;
use CB\Component\Contentbuilderng\Administrator\Model\FormModel;
use CB\Component\Contentbuilderng\Administrator\Service\FormCategoryService;
use CB\Component\Contentbuilderng\Administrator\Service\FormVersioning;
use CB\Component\Contentbuilderng\Administrator\Service\SchemaService;

$serviceBasePath = __DIR__ . '/admin/src/Service';
$helperBasePath = __DIR__ . '/admin/src/Helper';

// On update, Joomla's PSR-4 autoloader is already registered for the
// currently-installed (old) version of this component. If anything earlier
// in the request autoloads one of these classes from the old install path,
// the require_once below (which always targets the freshly extracted
// package here in the tmp install dir) would redeclare the same class name
// from a different file and fatal. class_exists(..., false) only checks
// already-declared classes without triggering autoload, so it safely
// no-ops the require in that case instead of crashing.
class_exists('CB\Component\Contentbuilderng\Administrator\Helper\CastHelper', false)
    || require_once $helperBasePath . '/CastHelper.php';
class_exists('CB\Component\Contentbuilderng\Administrator\Helper\XmlReaderHelper', false)
    || require_once $helperBasePath . '/XmlReaderHelper.php';
class_exists('CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper', false)
    || require_once $helperBasePath . '/PackedDataHelper.php';
class_exists(PackedDataMigrationHelper::class, false)
    || require_once $helperBasePath . '/PackedDataMigrationHelper.php';
class_exists(InstallSummary::class, false)
    || require_once $serviceBasePath . '/InstallSummary.php';
class_exists(InstallerService::class, false)
    || require_once $serviceBasePath . '/InstallerService.php';
class_exists(MigrationService::class, false)
    || require_once $serviceBasePath . '/MigrationService.php';
class_exists(PluginInstallerService::class, false)
    || require_once $serviceBasePath . '/PluginInstallerService.php';
class_exists(SchemaService::class, false)
    || require_once $serviceBasePath . '/SchemaService.php';
class_exists(FormCategoryService::class, false)
    || require_once $serviceBasePath . '/FormCategoryService.php';
class_exists(PathService::class, false)
    || require_once $serviceBasePath . '/PathService.php';
class_exists(ContentbuilderngHelper::class, false)
    || require_once $helperBasePath . '/ContentbuilderngHelper.php';
class_exists(UploadDirectoryProtectionAuditHelper::class, false)
    || require_once $helperBasePath . '/Audit/UploadDirectoryProtectionAuditHelper.php';

/**
 * Installer Script class for com_contentbuilderng
 *
 * Notes:
 * - Joomla does not require extending a base class; method signatures are what matters.
 * - Methods used by Joomla: preflight, install, update, uninstall, postflight
 */
class com_contentbuilderngInstallerScript
{
    // ---------------------------------------------------------------------
    // Configuration
    // ---------------------------------------------------------------------
    protected string $extension = 'com_contentbuilderng';
    protected string $minimumPhp = '8.4';
    protected string $minimumJoomla = '6.0';

    private const SHARED_LOG_FILE = 'com_contentbuilderng.log';
    private const LEGACY_NESTED_MENU_SETTING_KEYS = [
        'form_id',
        'record_id',
        'cb_controller',
        'cb_category_id',
        'cb_category_menu_filter',
        'cb_theme_plugin',
        'cb_list_filterhidden',
        'cb_list_orderhidden',
        'cb_show_author',
        'cb_show_top_bar',
        'cb_show_details_top_bar',
        'cb_show_bottom_bar',
        'cb_show_details_bottom_bar',
        'cb_show_details_back_button',
        'cb_latest',
        'cb_list_limit',
        'cb_filter_in_title',
        'cb_prefix_in_title',
        'force_menu_item_id',
        'cb_show_id',
        'cb_show_tags',
        'cb_show_permission_column',
        'cb_show_permission_new_column',
        'cb_show_permission_edit_column',
        'cb_show_introtext',
    ];

    /** Legacy table renames (without prefix) => target (without prefix) */
    private const LEGACY_TABLE_RENAMES = [
        'contentbuilder_articles'            => 'contentbuilderng_articles',
        'contentbuilder_ng_articles'         => 'contentbuilderng_articles',
        'contentbuilder_elements'            => 'contentbuilderng_elements',
        'contentbuilder_ng_elements'         => 'contentbuilderng_elements',
        'contentbuilder_forms'               => 'contentbuilderng_forms',
        'contentbuilder_ng_forms'            => 'contentbuilderng_forms',
        'contentbuilder_list_records'        => 'contentbuilderng_list_records',
        'contentbuilder_ng_list_records'     => 'contentbuilderng_list_records',
        'contentbuilder_list_states'         => 'contentbuilderng_list_states',
        'contentbuilder_ng_list_states'      => 'contentbuilderng_list_states',
        'contentbuilder_rating_cache'        => 'contentbuilderng_rating_cache',
        'contentbuilder_ng_rating_cache'     => 'contentbuilderng_rating_cache',
        'contentbuilder_records'             => 'contentbuilderng_records',
        'contentbuilder_ng_records'          => 'contentbuilderng_records',
        'contentbuilder_registered_users'    => 'contentbuilderng_registered_users',
        'contentbuilder_ng_registered_users' => 'contentbuilderng_registered_users',
        'contentbuilder_resource_access'     => 'contentbuilderng_resource_access',
        'contentbuilder_ng_resource_access'  => 'contentbuilderng_resource_access',
        'contentbuilder_storage_fields'      => 'contentbuilderng_storage_fields',
        'contentbuilder_ng_storage_fields'   => 'contentbuilderng_storage_fields',
        'contentbuilder_storages'            => 'contentbuilderng_storages',
        'contentbuilder_ng_storages'         => 'contentbuilderng_storages',
        'contentbuilder_users'               => 'contentbuilderng_users',
        'contentbuilder_ng_users'            => 'contentbuilderng_users',
        'contentbuilder_verifications'       => 'contentbuilderng_verifications',
        'contentbuilder_ng_verifications'    => 'contentbuilderng_verifications',
    ];

    // ---------------------------------------------------------------------
    // Runtime state
    // ---------------------------------------------------------------------
    private bool $criticalFailureDetected = false;
    /** @var list<string> */
    private array $criticalFailureMessages = [];
    private float $installStartedAt = 0.0;
    /** @var list<string> */
    private array $updateHighlights = [];
    /** @var list<string> */
    private array $libraryUpdateHighlights = [];
    /** @var array<string, string> */
    private array $preUpdatePhpLibraries = [];
    private ?string $incomingPackageSourceRoot = null;
    private const UNKNOWN_INSTALLED_VERSION = 'not installed';
    private const FORM_CONTENT_TYPE_ALIAS = 'com_contentbuilderng.form';
    private const CATEGORY_CONTENT_TYPE_ALIAS = 'com_contentbuilderng.category';
    private InstallerService $installerService;
    private MigrationService $migrationService;
    private PluginInstallerService $pluginInstallerService;
    private SchemaService $schemaService;

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------
    public function __construct()
    {
        $this->installStartedAt = microtime(true);
        $dbProvider = fn(): DatabaseInterface => $this->db();
        $logger = fn(string $message, int $priority = Log::INFO) => $this->log($message, $priority);
        $safeRunner = fn(callable $fn, mixed $fallback = null): mixed => $this->safe($fn, $fallback);
        $cachePurger = fn(string $context) => $this->purgeCaches($context);
        $updateHighlighter = fn(string $message) => $this->addUpdateHighlight($message);

        $this->installerService = new InstallerService($dbProvider, $logger, $safeRunner, $cachePurger);
        $this->migrationService = new MigrationService($dbProvider, $logger, $safeRunner, self::LEGACY_TABLE_RENAMES);
        $this->pluginInstallerService = new PluginInstallerService($dbProvider, $logger, $safeRunner, $cachePurger, $updateHighlighter);
        $this->schemaService = new SchemaService($dbProvider, $logger, $safeRunner);
        $this->loadComponentLanguage();
        $this->bootLogger();
        $this->writeInstallLogEntry('[INFO] ---------------------------------------------------------', Log::INFO);
        $this->log('[OK] <strong>ContentBuilder NG</strong> installer script booted.', Log::INFO);

        $detected = 'unknown';
        try {
            $detected = $this->getCurrentInstalledVersion();
        } catch (\Throwable) {
            $detected = 'unknown';
        }
        $this->log('[INFO] Detected installed version: <strong>' . htmlspecialchars((string) $detected, ENT_QUOTES, 'UTF-8') . '</strong>.', Log::INFO);
        $this->log('[INFO] Joomla version: <strong>' . htmlspecialchars(defined('JVERSION') ? JVERSION : 'unknown', ENT_QUOTES, 'UTF-8') . '</strong>.', Log::INFO);
        $this->log('[INFO] PHP version: ' . PHP_VERSION . '.', Log::INFO);

        $this->logDatabaseRuntimeInfo();
        $this->log('[INFO] User agent: ' . self::text($_SERVER['HTTP_USER_AGENT'] ?? 'CLI') . '.', Log::INFO);
        $this->writeInstallLogEntry('[INFO] ===================================================================', Log::INFO);
    }

    // ---------------------------------------------------------------------
    // Joomla callbacks
    // ---------------------------------------------------------------------
    /**
     * @param mixed $parent
     * @param string $type
     */
    public function preflight($type, $parent): bool
    {
        $this->resetCriticalFailures();

        try {
            if (!$this->checkRequirements()) {
                return false;
            }

            $type = strtolower($type);
            $incomingVersion = $this->getIncomingPackageVersion($parent);
            $incomingBuildType = $this->getIncomingPackageBuildType($parent);
            $incomingBuildTypeLabel = $this->getBuildTypeLabel($incomingBuildType);
            $incomingBuildTimestamp = $this->formatPackageBuildTimestamp($this->getIncomingPackageBuildTimestamp($parent));
            $currentVersion  = $this->safe(fn() => $this->getCurrentInstalledVersion(), self::UNKNOWN_INSTALLED_VERSION);

            $this->log(
                '[OK] Preflight: action <strong>' . htmlspecialchars(strtoupper($type), ENT_QUOTES, 'UTF-8') . '</strong>'
                    . ' | <strong>' . htmlspecialchars((string) $currentVersion, ENT_QUOTES, 'UTF-8') . '</strong>.'
                    . ' -> <strong>' . htmlspecialchars((string) $incomingVersion, ENT_QUOTES, 'UTF-8') . '</strong>',
                Log::INFO
            );
            if ($type !== 'uninstall') {
                $this->log(
                    '[INFO] ' . $this->formatIncomingBuildTypeMessage($incomingBuildTypeLabel, $incomingBuildTimestamp),
                    Log::INFO
                );
                if (!$this->checkInstalledFilePermissionsBeforeCopy()) {
                    return false;
                }
            }

            if ($type !== 'uninstall') {
                $context = 'preflight:' . $type;

                if ($type === 'update') {
                    $this->captureUpdatePackageSnapshot();
                }

                // Purge ALL stale *contentbuilder* language files before Joomla copies new ones.
                // Prevents old files (wrong naming, wrong version, old lang-prefix format) from
                // polluting the new installation and causing mixed-language display.
                $this->purgeStaleLanguageFiles();

                // Disable legacy plugins first, especially system/contentbuilder_system
                $this->disableLegacyPluginsInPriorityOrder($context);

                // Best-effort: remove the legacy system plugin folder early (if present)
                $this->removeLegacySystemPluginFolderEarly($context);

                // Report collisions (legacy+target tables both exist)
                $this->reportLegacyTableCollisions();

                // Ensure admin root exists (older DBs can be broken)
                $this->ensureAdminMenuRootNodeExists();

                // Rename legacy tables (best-effort)
                $this->renameLegacyTables();

                // Migrate legacy component extension rows (com_contentbuilder / com_contentbuilder_ng) to NG if safe
                $this->migrateLegacyContentbuilderName('contentbuilder');
                $this->migrateLegacyContentbuilderName('com_contentbuilder');
                $this->migrateLegacyContentbuilderName('com_contentbuilder_ng');
            }
        } catch (\Throwable $e) {
            $this->log('[ERROR] Preflight aborted: ' . $e->getMessage(), Log::ERROR);
            return false;
        }

        return !$this->hasCriticalFailure();
    }

    public function install(?InstallerAdapter $parent): bool
    {
        $this->resetCriticalFailures();

        if (!version_compare(PHP_VERSION, $this->minimumPhp, '>=')) {
            Factory::getApplication()->enqueueMessage(
                $this->installerText(
                    'COM_CONTENTBUILDERNG_INSTALLER_ERROR_PHP_TOO_OLD',
                    'You are running PHP %s. ContentBuilder NG requires PHP %s or later.',
                    PHP_VERSION,
                    $this->minimumPhp
                ),
                'error'
            );
        }

        try {
            return $parent && $this->installAndUpdate($parent, 'install') && !$this->hasCriticalFailure();
        } catch (\Throwable $e) {
            $this->log('[ERROR] Install aborted: ' . $e->getMessage(), Log::ERROR);
            return false;
        }
    }

    public function update(?InstallerAdapter $parent): bool
    {
        $this->resetCriticalFailures();

        if (!version_compare(PHP_VERSION, $this->minimumPhp, '>=')) {
            Factory::getApplication()->enqueueMessage(
                $this->installerText(
                    'COM_CONTENTBUILDERNG_INSTALLER_ERROR_PHP_TOO_OLD',
                    'You are running PHP %s. ContentBuilder NG requires PHP %s or later.',
                    PHP_VERSION,
                    $this->minimumPhp
                ),
                'error'
            );
        }

        try {
            return $parent && $this->installAndUpdate($parent, 'update') && !$this->hasCriticalFailure();
        } catch (\Throwable $e) {
            $this->log('[ERROR] Update aborted: ' . $e->getMessage(), Log::ERROR);
            return false;
        }
    }

    public function uninstall(?InstallerAdapter $parent): bool
    {
        $this->resetCriticalFailures();
        $this->log('[INFO] Uninstall of ContentBuilder NG.', Log::INFO);

        try {
            $db = $this->db();

            // Remove admin menu entries referencing component (best-effort)
            try {
                $conditions = array_merge(
                    $this->buildMenuLinkOptionWhereClauses($db, 'contentbuilder'),
                    $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilder'),
                    $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilderng'),
                    $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilder_ng'),
                );

                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName('#__menu'))
                        ->where('(' . implode(' OR ', $conditions) . ')')
                );
                $db->execute();

                $this->log('[OK] Component menu entries removed (best-effort).');
            } catch (\Throwable $e) {
                $this->log('[WARNING] Failed to remove component menu entries: ' . $e->getMessage(), Log::WARNING);
            }

            try {
                $this->unregisterFormContentType($db);
                $this->log('[OK] View content type and its versions removed.');
            } catch (\Throwable $e) {
                $this->log('[WARNING] Failed to remove the view content type: ' . $e->getMessage(), Log::WARNING);
            }

            // IMPORTANT: keep uninstall conservative (no destructive operations)
            // Your legacy plugins logic is not relevant here; uninstall removes only current component-related extras.

            // Ensure admin root exists (avoid corrupted menu trees after uninstall on broken DBs)
            $this->ensureAdminMenuRootNodeExists();
        } catch (\Throwable $e) {
            $this->log('[ERROR] Uninstall aborted: ' . $e->getMessage(), Log::ERROR);
            return false;
        }

        return !$this->hasCriticalFailure();
    }

    /**
     * @param mixed $parent
     * @param string $type
     */
    public function postflight($type, $parent): void
    {
        $this->resetCriticalFailures();
        $type = strtolower($type);
        $context = 'postflight:' . $type;

        try {
            if ($type !== 'uninstall') {
                $this->removeLegacyNamedComponentManifest();

                // Keep legacy plugins disabled (priority order)
                $this->disableLegacyPluginsInPriorityOrder($context);

                // Best-effort: delete legacy system plugin folder first if present
                $this->removeLegacySystemPluginFolderEarly($context);
                // Cleanup old directories/files (best-effort)
                $this->removeOldDirectories();
                $this->removeObsoleteFiles();
                $this->removeLegacyPluginLanguageFiles();
                $this->removeObsoleteLanguageFiles();

                // Ensure media templates / upload dir
                $this->ensureMediaListTemplateInstalled();
                $this->ensureUploadDirectoryExists();

                // DB migrations / hardening
                $this->updateDateColumns();
                $this->schemaService->ensureUniqueConstraints();
                $this->schemaService->normalizeExternalStorageModes();
                $this->ensureFormsDisplayColumns();
                $this->ensureFormsCategoryColumn();
                $this->fileFormsInCategories();
                $this->registerFormContentType();
                $this->registerCategoryContentType();
                $this->setVersionHistoryDefaults();
                $this->keepFormVersionOrigins();
                $this->ensureFormsFilterExactMatchDefault();
                $this->ensureElementsLinkableDefault();
                $this->ensureElementsDetailIncludeColumn();
                $this->ensureElementsApiAllowedColumn();
                $this->ensureElementsListIncludeDefault();
                $this->ensureElementsSearchIncludeDefault();
                $this->ensureStorageFieldSqlTypeColumn();
                $this->ensureStorageFieldSizeColumn();
                $this->migratePackedPayloadsToModernFormat();

                // Normalize menu links and titles
                $this->updateMenuLinks('contentbuilder', 'com_contentbuilderng');
                $this->updateMenuLinks('com_contentbuilder', 'com_contentbuilderng');
                $this->updateMenuLinks('com_contentbuilder_ng', 'com_contentbuilderng');
                $this->migrateLegacyNestedMenuSettingsToRootParams();
                $this->migrateLegacyMenuBackButtonParams();
                $this->migrateClassicListMenusToModernListView();

                // Install / update plugins shipped in package
                $source = $this->resolveInstallSourcePath($parent);
                $this->incomingPackageSourceRoot = $source;
                // Stale tmp/install_* directories are no longer purged here:
                // touching the installer temp area mid-install can break the
                // manifest copy. The audit & repair workflow handles it.
                if ($source && is_dir($source)) {
                    $this->log('[INFO] Plugin install source resolved: ' . $source, Log::INFO);
                } else {
                    $this->log('[WARNING] Plugin install source not resolved; missing plugins may not be installable in this run.', Log::WARNING);
                }

                $this->installerService->ensureComponentLanguageDirectories($source);

                // Refresh plugins on update (keeps manifest_cache aligned)
                $this->ensurePluginsInstalled($source, $type === 'update');
                $this->activatePlugins();

                // The five built-in field validations now live in the component service.
                $this->removeCoreValidationPlugins();
            }

            if ($type === 'update') {
                // Remove unsupported theme plugins (these are NG themes; ok to uninstall)
                $this->removeDeprecatedThemePlugins();

                // Remove the retired Ping plugin without executing obsolete uninstall hooks.
                $this->removeRetiredPlugins();

                // Normalize stored theme references to thoth when legacy/unsupported
                $this->normalizeFormThemePlugins();

                // Normalize legacy "type" fields pointing to component
                $this->normalizeLegacyComponentTypes();
                $this->normalizeLegacyBreezingFormsTypes();

                // Remove legacy components rows safely (no uninstall hooks)
                $this->removeLegacyComponent('contentbuilder');
                $this->removeLegacyComponent('com_contentbuilder');
                $this->removeLegacyComponent('com_contentbuilder_ng');

                // Legacy plugins: DISABLE ONLY (explicit), but allow best-effort folder cleanup
                $this->removeLegacyPluginsDisableOnly();
                $this->removeLegacyPluginFoldersBestEffort();

                // Deduplicate plugins (and component) extension rows pointing to contentbuilder*
                $this->deduplicateTargetPluginExtensions();

                // Remove old CB Menus.
                $this->removeLegacyAdminMenuBranchByAlias('contentbuilder');

                // Deny direct access to existing upload folders of protected views.
                $this->protectExistingUploadDirectories();
            }

            if ($type !== 'uninstall') {
                // Always keep component extension rows deduped
                $this->deduplicateTargetComponentExtensions();

                // Fix past bad replacements option=com_contentbuilder_ng_ng
                $this->normalizeBrokenTargetMenuLinks();

                // Ensure admin main entry exists for NG
                $this->ensureAdministrationMainMenuEntry();

                // Point the former About submenu entry at the Dashboard view
                $this->installerService->migrateAdminDashboardMenuLinks();

                // Ensure Joomla quicktasks (+) for submenu entries
                $this->ensureSubmenuQuickTasks();

                // Normalize legacy menu title keys (COM_CONTENTBUILDER -> COM_CONTENTBUILDERNG)
                $this->repairLegacyMenuTitleKeys();
            }

            // Normalize storages ordering (your original behavior, update only)
            if ($type === 'update') {
                $this->normalizeStoragesOrdering();
            }

            if ($type !== 'uninstall') {
                $this->reportUpdatedPackageAssets($type);

                // Guard against "phantom updates": DB updated but files never
                // copied (e.g. installer source lost before the copy phase).
                $this->verifyInstalledExtensionConsistency($parent);
            }

            // Final cache purge (autoload + caches + opcache)
            $this->purgeCaches($context . ':final');

            if ($this->hasCriticalFailure()) {
                $summary = $this->getCriticalFailureSummary();
                $this->log('[ERROR] Postflight completed with critical failures: ' . $summary, Log::ERROR);
                throw new \RuntimeException(
                    $this->installerText(
                        'COM_CONTENTBUILDERNG_INSTALLER_ERROR_POSTFLIGHT_FAILED',
                        'ContentBuilder NG postflight failed: %s',
                        $summary
                    )
                );
            }

            $timezoneName = $this->resolveJoomlaTimezoneName();
            $finishedAt = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone($timezoneName))
                ->format('Y-m-d H:i:s');
            $durationSeconds = max(0.0, microtime(true) - $this->installStartedAt);

            // Reload after installation so newly deployed language files are available for the final message.
            $this->loadComponentLanguage();

            $actionLabel = match ($type) {
                'install' => 'installation',
                'update' => 'update',
                'uninstall' => 'uninstallation',
                default => $type,
            };

            $finishedMessage = '[OK] ContentBuilder NG ' . $actionLabel . ' finished. ' . $finishedAt
                . ' ' . $timezoneName
                . '. Duration: ' . number_format($durationSeconds, 2, '.', '') . 's.';

            if ($type === 'uninstall') {
                $this->log($finishedMessage, Log::INFO);
                $this->cleanupComponentLogFile();
            } else {
                $auditUrl = Route::_('index.php?option=com_contentbuilderng&view=dashboard#cb-audit-section', false);
                $auditLink = '<a href="' . htmlspecialchars($auditUrl, ENT_QUOTES, 'UTF-8') . '">'
                    . '<strong>' . htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_ABOUT_AUDIT'), ENT_QUOTES, 'UTF-8') . '</strong>'
                    . '</a>';
                $auditReminder = Text::sprintf(
                    'COM_CONTENTBUILDERNG_INSTALLATION_AUDIT_REMINDER',
                    $auditLink
                );

                $this->log($finishedMessage, Log::INFO, $finishedMessage . '<br>' . $auditReminder);

                if (in_array($type, ['install', 'update', 'discover_install'], true)) {
                    $this->showInstallSummary($parent);
                    if ($type === 'update') {
                        Factory::getApplication()->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_EXPORT_ACL_NOTICE'), 'notice');
                    }
                }
            }
        } catch (\Throwable $e) {
            // In installer scripts, throwing aborts installer; log & rethrow for visibility
            $this->log('[ERROR] Postflight aborted: ' . $e->getMessage(), Log::ERROR);
            throw $e;
        }
    }

    /**
     * Deliver the summary through Joomla's message queue so it survives the installer redirect.
     * Never write HTML to CLI/JSON responses; a failure here never fails the installation.
     *
     * @param mixed $parent
     */
    private function showInstallSummary($parent): void
    {
        try {
            $app = Factory::getApplication();

            if (!$app->isClient('administrator') || $app->getInput()->getCmd('format', 'html') !== 'html') {
                return;
            }

            $version = $this->getIncomingPackageVersion($parent);
            $source = $this->incomingPackageSourceRoot;
            $index = 'index.php?option=com_contentbuilderng&view=';

            $summary = InstallSummary::render(
                $version,
                $this->installedPluginStates(),
                is_string($source)
                    ? InstallSummary::packageReleaseNotes($source, $version)
                    : [],
                static fn (string $key): string => Text::_($key),
                [
                    'logo' => Uri::root(true) . '/media/com_contentbuilderng/images/piranha_50x500_blanc.png',
                    'views' => $index . 'forms',
                    'wizard' => $index . 'storagewizard',
                    'site' => 'https://breezingforms-ng.vcmb.fr',
                    'support' => 'https://github.com/vcmb-cyclo/com_contentbuilderng/issues',
                ]
            );
            $app->enqueueMessage($summary, 'message');
            $this->writeInstallLogEntry('[INFO] Installation summary queued for version ' . $version . '.', Log::INFO);
        } catch (\Throwable $e) {
            $this->writeInstallLogEntry('[WARNING] The installation summary could not be shown: ' . $e->getMessage(), Log::WARNING);
            Factory::getApplication()->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_INSTALL_SUMMARY_UNAVAILABLE'), 'warning');
        }
    }

    /**
     * @return list<array{name: string, enabled: bool}> The plugins of the package, with their state
     */
    private function installedPluginStates(): array
    {
        $db = $this->db();
        $wanted = [];

        foreach ($this->pluginInstallerService->getPlugins() as $folder => $elements) {
            foreach ($elements as $element) {
                $wanted[] = $folder . ':' . $element;
            }
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName(['folder', 'element', 'name', 'enabled']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->order($db->quoteName(['folder', 'element']));
        $language = Factory::getApplication()->getLanguage();
        $states = [];

        foreach ($db->setQuery($query)->loadObjectList() as $plugin) {
            if (!in_array($plugin->folder . ':' . $plugin->element, $wanted, true)) {
                continue;
            }

            $file = 'plg_' . $plugin->folder . '_' . $plugin->element . '.sys';
            $language->load($file, JPATH_ADMINISTRATOR)
                || $language->load($file, JPATH_PLUGINS . '/' . $plugin->folder . '/' . $plugin->element);
            $states[] = ['name' => Text::_((string) $plugin->name), 'enabled' => (int) $plugin->enabled === 1];
        }

        return $states;
    }

    // ---------------------------------------------------------------------
    // Main install/update logic
    // ---------------------------------------------------------------------
    private function installAndUpdate(InstallerAdapter $parent, string $mode): bool
    {
        try {
            $this->ensureUploadDirectoryExists();

            // You can add more “always-run” install/update steps here if needed.
            // We keep most heavy work in postflight for a stable installation state.

            return !$this->hasCriticalFailure();
        } catch (\Throwable $e) {
            $this->log('[ERROR] installAndUpdate aborted: ' . $e->getMessage(), Log::ERROR);
            return false;
        }
    }

    // ---------------------------------------------------------------------
    // Requirements
    // ---------------------------------------------------------------------
    private function checkRequirements(): bool
    {
        if (!version_compare(PHP_VERSION, $this->minimumPhp, '>=')) {
            $this->log(
                '[ERROR] ' . $this->installerText(
                    'COM_CONTENTBUILDERNG_INSTALLER_ERROR_PHP_REQUIRES',
                    'PHP %s is too old. Requires PHP %s or later.',
                    PHP_VERSION,
                    $this->minimumPhp
                ),
                Log::ERROR
            );
            return false;
        }

        if (defined('JVERSION') && !version_compare(JVERSION, $this->minimumJoomla, '>=')) {
            $this->log(
                '[ERROR] ' . $this->installerText(
                    'COM_CONTENTBUILDERNG_INSTALLER_ERROR_JOOMLA_REQUIRES',
                    'Joomla %s is too old. Requires Joomla %s or later.',
                    JVERSION,
                    $this->minimumJoomla
                ),
                Log::ERROR
            );
            return false;
        }

        return true;
    }

    private function checkInstalledFilePermissionsBeforeCopy(): bool
    {
        $paths = $this->getInstalledWritableCheckPaths();
        $blocked = [];

        foreach ($paths as $path) {
            if (!file_exists($path)) {
                continue;
            }

            $blocked = array_merge($blocked, $this->collectNonWritablePaths($path, 25 - count($blocked)));

            if (count($blocked) >= 25) {
                break;
            }
        }

        if ($blocked === []) {
            $this->log('[OK] Existing ContentBuilder NG files are writable for this update.');
            return true;
        }

        $sample = array_slice($blocked, 0, 10);
        $lines = array_map(
            static fn(string $path): string => '<li><code>' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '</code></li>',
            $sample
        );
        $remaining = max(0, count($blocked) - count($sample));
        if ($remaining > 0) {
            $lines[] = '<li>... +' . $remaining . ' more</li>';
        }

        $message = '[ERROR] ContentBuilder NG update cannot copy files because some installed files or directories are not writable by Joomla.'
            . '<br>Fix ownership/permissions before reinstalling. On the standard Docker container, run:'
            . '<br><code>docker exec YOUR_JOOMLA_CONTAINER chown -R www-data:www-data /var/www/html/administrator/components/com_contentbuilderng /var/www/html/components/com_contentbuilderng /var/www/html/media/com_contentbuilderng /var/www/html/media/plg_content_contentbuilderng_cbstats /var/www/html/media/plg_content_contentbuilderng_cblist /var/www/html/media/plg_content_contentbuilderng_stats /var/www/html/plugins/system/contentbuilderng_system /var/www/html/plugins/content/contentbuilderng_verify /var/www/html/plugins/content/contentbuilderng_permission_observer /var/www/html/plugins/content/contentbuilderng_image_scale /var/www/html/plugins/content/contentbuilderng_download /var/www/html/plugins/content/contentbuilderng_rating /var/www/html/plugins/content/contentbuilderng_cbstats /var/www/html/plugins/content/contentbuilderng_cblist /var/www/html/plugins/content/contentbuilderng_stats /var/www/html/plugins/contentbuilderng_listaction /var/www/html/plugins/contentbuilderng_validation /var/www/html/plugins/contentbuilderng_themes /var/www/html/plugins/contentbuilderng_submit /var/www/html/plugins/contentbuilderng_verify</code>'
            . '<br>Examples of blocked paths:<ul>' . implode('', $lines) . '</ul>';

        $this->log($message, Log::ERROR);
        return false;
    }

    /** @return list<string> */
    private function getInstalledWritableCheckPaths(): array
    {
        return [
            JPATH_ADMINISTRATOR . '/components/com_contentbuilderng',
            JPATH_ROOT . '/components/com_contentbuilderng',
            JPATH_ROOT . '/media/com_contentbuilderng',
            JPATH_ROOT . '/media/plg_content_contentbuilderng_cbstats',
            JPATH_ROOT . '/media/plg_content_contentbuilderng_cblist',
            JPATH_ROOT . '/media/plg_content_contentbuilderng_stats',
            JPATH_ROOT . '/plugins/system/contentbuilderng_system',
            JPATH_ROOT . '/plugins/content/contentbuilderng_verify',
            JPATH_ROOT . '/plugins/content/contentbuilderng_permission_observer',
            JPATH_ROOT . '/plugins/content/contentbuilderng_image_scale',
            JPATH_ROOT . '/plugins/content/contentbuilderng_download',
            JPATH_ROOT . '/plugins/content/contentbuilderng_rating',
            JPATH_ROOT . '/plugins/content/contentbuilderng_cbstats',
            JPATH_ROOT . '/plugins/content/contentbuilderng_cblist',
            JPATH_ROOT . '/plugins/content/contentbuilderng_stats',
            JPATH_ROOT . '/plugins/contentbuilderng_listaction',
            JPATH_ROOT . '/plugins/contentbuilderng_validation',
            JPATH_ROOT . '/plugins/contentbuilderng_themes',
            JPATH_ROOT . '/plugins/contentbuilderng_submit',
            JPATH_ROOT . '/plugins/contentbuilderng_verify',
            JPATH_ADMINISTRATOR . '/language/en-GB/en-GB.com_contentbuilderng.ini',
            JPATH_ADMINISTRATOR . '/language/en-GB/en-GB.com_contentbuilderng.menu.ini',
            JPATH_ADMINISTRATOR . '/language/en-GB/en-GB.com_contentbuilderng.sys.ini',
            JPATH_ADMINISTRATOR . '/language/de-DE/de-DE.com_contentbuilderng.ini',
            JPATH_ADMINISTRATOR . '/language/de-DE/de-DE.com_contentbuilderng.menu.ini',
            JPATH_ADMINISTRATOR . '/language/de-DE/de-DE.com_contentbuilderng.sys.ini',
            JPATH_ADMINISTRATOR . '/language/fr-FR/fr-FR.com_contentbuilderng.ini',
            JPATH_ADMINISTRATOR . '/language/fr-FR/fr-FR.com_contentbuilderng.menu.ini',
            JPATH_ADMINISTRATOR . '/language/fr-FR/fr-FR.com_contentbuilderng.sys.ini',
            JPATH_ROOT . '/language/en-GB/en-GB.com_contentbuilderng.ini',
            JPATH_ROOT . '/language/de-DE/de-DE.com_contentbuilderng.ini',
            JPATH_ROOT . '/language/fr-FR/fr-FR.com_contentbuilderng.ini',
        ];
    }

    /** @return list<string> */
    private function collectNonWritablePaths(string $path, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        if (!is_writable($path)) {
            return [$path];
        }

        if (!is_dir($path)) {
            return [];
        }

        $blocked = [];

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                $itemPath = $item instanceof \SplFileInfo ? $item->getPathname() : self::text($item);

                if ($itemPath !== '' && !is_writable($itemPath)) {
                    $blocked[] = $itemPath;

                    if (count($blocked) >= $limit) {
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            if (!is_readable($path)) {
                $blocked[] = $path;
            }
        }

        return $blocked;
    }

    // ---------------------------------------------------------------------
    // Logging
    // ---------------------------------------------------------------------
    private function bootLogger(): void
    {
        $logPath = '';
        try {
            $app = Factory::getApplication();
            if (is_object($app) && method_exists($app, 'get')) {
                $logPath = self::text($app->get('log_path', ''));
            }
        } catch (\Throwable) {
            $logPath = '';
        }

        if ($logPath === '') {
            $logPath = JPATH_ROOT . '/logs';
        }

        if (!is_dir($logPath)) {
            Folder::create($logPath);
        }

        $this->applyJoomlaTimezoneForLogging();
        $this->rotateSharedLogIfNeeded($logPath);
    }

    private function applyJoomlaTimezoneForLogging(): void
    {
        try {
            $timezone = new DateTimeZone($this->resolveJoomlaTimezoneName());
            date_default_timezone_set($timezone->getName());
        } catch (\Throwable) {
            date_default_timezone_set('UTC');
        }
    }

    private function log(string $message, int $priority = Log::INFO, ?string $displayMessage = null): void
    {
        if ($priority === Log::ERROR) {
            $this->criticalFailureDetected = true;
            $normalized = trim(strip_tags($message));
            if ($normalized !== '' && !in_array($normalized, $this->criticalFailureMessages, true)) {
                $this->criticalFailureMessages[] = $normalized;
            }
        }

        $this->writeInstallLogEntry($message, $priority);

        try {
            $app = Factory::getApplication();

            // Messages go through Joomla's session-backed queue so they survive the installer
            // redirect; never push them to CLI or non-HTML (JSON) responses. The install log keeps them.
            if (!$app->isClient('administrator') || $app->getInput()->getCmd('format', 'html') !== 'html') {
                return;
            }

            $type = match ($priority) {
                Log::ERROR   => 'error',
                Log::WARNING => 'warning',
                default      => 'message',
            };
            $app->enqueueMessage(
                $this->formatInstallMessageForDisplay($displayMessage ?? $message),
                $type
            );
        } catch (\Throwable) {
            // ignore enqueue failures
        }
    }

    private function loadComponentLanguage(): void
    {
        try {
            $language = Factory::getApplication()->getLanguage();

            // 1) Component language directory in the current installed location
            // 2) Package source path available during install before files are copied
            $basePaths = [
                JPATH_ADMINISTRATOR . '/components/com_contentbuilderng',
            ];

            if (is_dir(__DIR__ . '/admin/language')) {
                $basePaths[] = __DIR__ . '/admin';
            }

            $basePaths = array_values(array_unique($basePaths));

            foreach ($basePaths as $basePath) {
                $language->load('com_contentbuilderng', $basePath, null, true, true);
                $language->load('com_contentbuilderng.sys', $basePath, null, true, true);
            }
        } catch (\Throwable) {
            // Installer output falls back to raw keys if language loading fails.
        }
    }

    private function installerText(string $key, string $fallback, bool|float|int|string|null ...$args): string
    {
        $translated = Text::sprintf($key, ...$args);

        if ($translated !== $key) {
            return $translated;
        }

        return sprintf($fallback, ...$args);
    }

    private function writeInstallLogEntry(string $message, int $priority = Log::INFO): void
    {
        $previousTz = date_default_timezone_get();
        $targetTz   = $this->resolveJoomlaTimezoneName();
        $switched   = false;

        if ($previousTz !== $targetTz) {
            $switched = (bool) @date_default_timezone_set($targetTz);
        }

        try {
            $now = new \DateTimeImmutable('now', new \DateTimeZone(date_default_timezone_get()));
            $line = sprintf(
                "%s %s %s %s\n",
                $now->format('Y-m-d'),
                $now->format('H:i:s'),
                $this->priorityToString($priority),
                $message
            );
            @file_put_contents($this->resolveSharedLogPath(), $line, FILE_APPEND | LOCK_EX);
        } finally {
            if ($switched) {
                @date_default_timezone_set($previousTz);
            }
        }
    }

    private function formatInstallMessageForDisplay(string $message): string
    {
        return str_replace(
            ['[OK]', '[INFO]', '[WARNING]', '[ERROR]'],
            [
                '<span style="color:#198754;font-weight:700;" aria-hidden="true">&#10003;</span>',
                '<span style="color:#0d6efd;font-weight:700;" aria-hidden="true">&#9432;</span>',
                '<span style="color:#fd7e14;font-weight:700;" aria-hidden="true">&#9888;</span>',
                '<span style="color:#dc3545;font-weight:700;" aria-hidden="true">&#10060;</span>',
            ],
            $message
        );
    }

    private function priorityToString(int $priority): string
    {
        return match ($priority) {
            Log::EMERGENCY => 'EMERGENCY',
            Log::ALERT => 'ALERT',
            Log::CRITICAL => 'CRITICAL',
            Log::ERROR => 'ERROR',
            Log::WARNING => 'WARNING',
            Log::NOTICE => 'NOTICE',
            Log::INFO => 'INFO',
            Log::DEBUG => 'DEBUG',
            default => 'INFO',
        };
    }

    private function rotateSharedLogIfNeeded(string $logPath): void
    {
        $directory = rtrim($logPath, '/\\');
        $activeLog = $directory . '/' . self::SHARED_LOG_FILE;

        if (!is_file($activeLog)) {
            return;
        }

        $fileTimestamp = @filemtime($activeLog);
        if ($fileTimestamp === false) {
            return;
        }

        $timezone = new \DateTimeZone($this->resolveJoomlaTimezoneName());
        $today = (new \DateTimeImmutable('now', $timezone))->format('Y-m-d');
        $fileDate = (new \DateTimeImmutable('@' . $fileTimestamp))->setTimezone($timezone)->format('Y-m-d');

        if ($fileDate === $today) {
            return;
        }

        $archivePath = $directory . '/com_contentbuilderng-' . $fileDate . '.log';
        $archiveIndex = 1;

        while (is_file($archivePath)) {
            $archivePath = $directory . '/com_contentbuilderng-' . $fileDate . '-' . $archiveIndex . '.log';
            $archiveIndex++;
        }

        @rename($activeLog, $archivePath);
        $archiveClass = \CB\Component\Contentbuilderng\Administrator\Service\LogArchive::class;
        class_exists($archiveClass, false) || require_once __DIR__ . '/admin/src/Service/LogArchive.php';
        $archiveClass::prune($directory, $timezone);
    }

    private function resolveSharedLogPath(): string
    {
        $logPath = '';

        try {
            $app = Factory::getApplication();
            if (is_object($app) && method_exists($app, 'get')) {
                $logPath = self::text($app->get('log_path', ''));
            }
        } catch (\Throwable) {
            $logPath = '';
        }

        if ($logPath === '') {
            $logPath = JPATH_ROOT . '/logs';
        }

        return rtrim($logPath, '/\\') . '/' . self::SHARED_LOG_FILE;
    }

    private function resetCriticalFailures(): void
    {
        $this->criticalFailureDetected = false;
        $this->criticalFailureMessages = [];
    }

    private function hasCriticalFailure(): bool
    {
        return $this->criticalFailureDetected;
    }

    private function getCriticalFailureSummary(int $max = 3): string
    {
        if (empty($this->criticalFailureMessages)) {
            return 'unknown critical error';
        }
        $messages = array_slice($this->criticalFailureMessages, 0, max(1, $max));
        $summary = implode(' | ', $messages);
        $remaining = count($this->criticalFailureMessages) - count($messages);
        if ($remaining > 0) {
            $summary .= " | +{$remaining} more";
        }
        return $summary;
    }

    // ---------------------------------------------------------------------
    // DB helpers
    // ---------------------------------------------------------------------
    private function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    /** The component classes may not be loadable yet during an installation. */
    private static function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    /**
     * @template T
     * @template F
     * @param callable(): T $fn
     * @param F $fallback
     * @return T|F
     */
    private function safe(callable $fn, $fallback = null)
    {
        try {
            return $fn();
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private function ensureUploadDirectoryExists(): void
    {
        $this->installerService->ensureUploadDirectoryExists();
    }

    /**
     * Older versions could leave the upload folder of a protected view without
     * an access denial. The missing .htaccess is created; an existing one is
     * never replaced, and a failure never stops the update.
     */
    private function protectExistingUploadDirectories(): void
    {
        try {
            $result = UploadDirectoryProtectionAuditHelper::protectMissingGuards($this->db());
        } catch (\Throwable $e) {
            $result = ['created' => [], 'warnings' => [$e->getMessage()]];
        }

        if ($result['created'] !== []) {
            $this->log(
                $this->installerText(
                    'COM_CONTENTBUILDERNG_INSTALLER_UPLOAD_PROTECTION_CREATED',
                    'Direct web access was denied in %d existing protected upload directory(ies).',
                    count($result['created'])
                ),
                Log::INFO
            );
        }

        foreach ($result['warnings'] as $warning) {
            $this->log(
                $this->installerText(
                    'COM_CONTENTBUILDERNG_INSTALLER_UPLOAD_PROTECTION_FAILED',
                    'An upload directory could not be protected: %s. Run the audit and the upload directory protection repair step.',
                    $warning
                ),
                Log::WARNING
            );
        }
    }

    private function cleanupComponentLogFile(): void
    {
        $logFile = JPATH_ADMINISTRATOR . '/logs/' . self::SHARED_LOG_FILE;

        if (!is_file($logFile)) {
            return;
        }

        try {
            if (File::delete($logFile)) {
                return;
            }

            Factory::getApplication()->enqueueMessage(
                'Unable to remove component log file during uninstall.',
                'warning'
            );
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage(
                'Unable to remove component log file during uninstall: ' . $e->getMessage(),
                'warning'
            );
        }
    }

    private function ensureMediaListTemplateInstalled(): void
    {
        $this->installerService->ensureMediaListTemplateInstalled();
    }

    private function removeOldDirectories(): void
    {
        $this->installerService->removeOldDirectories();
    }

    private function removeObsoleteFiles(): void
    {
        $this->installerService->removeObsoleteFiles();
    }

    private function removeLegacyPluginLanguageFiles(): void
    {
        $this->installerService->removeLegacyPluginLanguageFiles();
    }

    private function purgeStaleLanguageFiles(): void
    {
        $this->installerService->purgeStaleLanguageFiles();
    }

    private function removeObsoleteLanguageFiles(): void
    {
        $this->installerService->removeObsoleteLanguageFiles();
    }

    private function reportLegacyTableCollisions(): void
    {
        $this->migrationService->reportLegacyTableCollisions();
    }

    private function renameLegacyTables(): void
    {
        $this->migrationService->renameLegacyTables();
    }

    private function updateDateColumns(): void
    {
        $this->schemaService->updateDateColumns();
    }

    private function ensureFormsDisplayColumns(): void
    {
        $this->schemaService->ensureFormsDisplayColumns();
    }

    private function ensureFormsCategoryColumn(): void
    {
        $this->schemaService->ensureFormsCategoryColumn();
    }

    /** Files the views that have no Joomla category yet; replayable, nothing is deleted. */
    private function fileFormsInCategories(): void
    {
        $this->safe(function (): void {
            $categories = new FormCategoryService($this->db());
            $title = $this->installerText('JGLOBAL_UNCATEGORISED', 'Uncategorised');
            $categories->fileByTag($title);
            $categories->refileOrphans($title);
        });
    }

    /**
     * Declares the views to the Joomla content history, which keeps their
     * versions (Versions button of the view editor) and needs this type to
     * compare and preview them. Replayable: the row is updated when present.
     */
    private function registerFormContentType(): void
    {
        $this->safe(function (): void {
            $db = $this->db();
            $alias = self::FORM_CONTENT_TYPE_ALIAS;
            $values = [
                'type_title' => 'ContentBuilder NG View',
                'rules' => '',
                'router' => '',
                'table' => json_encode([
                    'special' => [
                        'dbtable' => '#__contentbuilderng_forms',
                        'key' => 'id',
                        'type' => 'FormTable',
                        'prefix' => 'CB\\Component\\Contentbuilderng\\Administrator\\Table\\',
                        'config' => 'array()',
                    ],
                    'common' => [
                        'dbtable' => '#__ucm_content',
                        'key' => 'ucm_id',
                        'type' => 'Corecontent',
                        'prefix' => 'Joomla\\CMS\\Table\\',
                        'config' => 'array()',
                    ],
                ]),
                'field_mappings' => json_encode([
                    'common' => [
                        'core_content_item_id' => 'id',
                        'core_title' => 'title',
                        'core_state' => 'published',
                        'core_alias' => 'name',
                        'core_created_time' => 'created',
                        'core_modified_time' => 'modified',
                    ],
                    'special' => [],
                ]),
                // As FormModel: what each save rewrites is not a change of the view.
                'content_history_options' => json_encode([
                    'formFile' => 'administrator/components/com_contentbuilderng/forms/form.xml',
                    'hideFields' => ['checked_out', 'checked_out_time', 'version', 'last_update', 'typeAlias'],
                    'ignoreChanges' => ['modified_by', 'modified', 'checked_out', 'checked_out_time', 'version', 'ordering', 'last_update'],
                    'convertToInt' => [],
                    'displayLookup' => [],
                ]),
            ];

            $typeId = (int) $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('type_id'))
                    ->from($db->quoteName('#__content_types'))
                    ->where($db->quoteName('type_alias') . ' = ' . $db->quote($alias))
            )->loadResult();

            if ($typeId > 0) {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__content_types'))
                    ->where($db->quoteName('type_id') . ' = ' . $typeId);

                foreach ($values as $column => $value) {
                    $query->set($db->quoteName($column) . ' = ' . $db->quote((string) $value));
                }
            } else {
                $query = $db->createQuery()
                    ->insert($db->quoteName('#__content_types'))
                    ->columns($db->quoteName(['type_alias', ...array_keys($values)]))
                    ->values(implode(',', array_map(
                        static fn ($value): string => $db->quote((string) $value),
                        [$alias, ...array_values($values)]
                    )));
            }

            $db->setQuery($query)->execute();
            $this->log('[OK] View content type registered for the version history.');
        });
    }

    /**
     * Declares the categories of the component to the Joomla content history,
     * which keeps their versions (Versions button of the category editor) only
     * for a declared type. The type is a copy of the one of the article
     * categories. Replayable: the row is updated when present.
     */
    private function registerCategoryContentType(): void
    {
        $this->safe(function (): void {
            $db = $this->db();
            $alias = self::CATEGORY_CONTENT_TYPE_ALIAS;
            $columns = ['rules', 'router', 'table', 'field_mappings', 'content_history_options'];

            $source = $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName($columns))
                    ->from($db->quoteName('#__content_types'))
                    ->where($db->quoteName('type_alias') . ' = ' . $db->quote('com_content.category'))
            )->loadAssoc();

            if (!\is_array($source)) {
                throw new \RuntimeException('The content type of the article categories is missing.');
            }

            $values = ['type_title' => 'ContentBuilder NG Category'] + $source;
            $typeId = (int) $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('type_id'))
                    ->from($db->quoteName('#__content_types'))
                    ->where($db->quoteName('type_alias') . ' = ' . $db->quote($alias))
            )->loadResult();

            if ($typeId > 0) {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__content_types'))
                    ->where($db->quoteName('type_id') . ' = ' . $typeId);

                foreach ($values as $column => $value) {
                    $query->set($db->quoteName($column) . ' = ' . $db->quote((string) $value));
                }
            } else {
                $query = $db->createQuery()
                    ->insert($db->quoteName('#__content_types'))
                    ->columns($db->quoteName(['type_alias', ...array_keys($values)]))
                    ->values(implode(',', array_map(
                        static fn ($value): string => $db->quote((string) $value),
                        [$alias, ...array_values($values)]
                    )));
            }

            $db->setQuery($query)->execute();
            $this->log('[OK] Category content type registered for the version history.');
        });
    }

    /**
     * The Versionable behaviour reads the option from the stored parameters,
     * where a missing value means off: enable the history with the defaults
     * of config.xml until an administrator saves the options.
     */
    private function setVersionHistoryDefaults(): void
    {
        $this->safe(function (): void {
            $db = $this->db();
            $query = $db->createQuery()
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote($this->extension));
            $params = json_decode((string) $db->setQuery($query)->loadResult(), true);
            $params = \is_array($params) ? $params : [];

            if (!\array_key_exists('save_history', $params)) {
                $params['save_history'] = 1;
                $params['history_limit'] = $params['history_limit'] ?? 10;

                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params)))
                        ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                        ->where($db->quoteName('element') . ' = ' . $db->quote($this->extension))
                )->execute();
                $this->log('[OK] Version history enabled with its default options.');
            }

            // Joomla keeps the components, with their parameters, in memory and
            // in its _system cache: the versions stored by this installation
            // must read the options from a fresh load.
            Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                ->createCacheController('callback', ['defaultgroup' => '_system'])
                ->clean();
            (new class () extends \Joomla\CMS\Component\ComponentHelper {
                public static function reset(): void
                {
                    static::$components = [];
                }
            })::reset();
        });
    }

    /**
     * Gives each view without versions its version of origin, kept forever.
     * Replayable: a view that has versions is left alone.
     */
    private function keepFormVersionOrigins(): void
    {
        try {
            if (!FormVersioning::isEnabled()) {
                return;
            }

            $db = $this->db();
            \JLoader::registerNamespace(
                'CB\\Component\\Contentbuilderng\\Administrator',
                JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/src'
            );
            \JLoader::registerNamespace(
                'CB\\Component\\Contentbuilderng\\Site',
                JPATH_SITE . '/components/com_contentbuilderng/src'
            );

            // The component boots behind the web application only: a command
            // line installation leaves the origins to the first save.
            $component = Factory::getApplication()->bootComponent($this->extension);
            $model = $component instanceof \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface
                ? $component->getMVCFactory()->createModel('Form', 'Administrator', ['ignore_request' => true])
                : null;

            if (!$model instanceof FormModel) {
                throw new \RuntimeException('No view model.');
            }

            $ids = array_map('intval', $db->setQuery(
                $db->createQuery()->select($db->quoteName('id'))->from($db->quoteName('#__contentbuilderng_forms'))
            )->loadColumn());
            $versioning = new FormVersioning($db, $model);

            foreach ($ids as $id) {
                $versioning->keepOrigin($id);
            }

            $this->log('[OK] Versions of origin kept in the history.');
        } catch (\Throwable $e) {
            $this->log('[WARNING] Versions of origin not kept in the history: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /** Removes the content types of the views and of the categories, and the versions kept under them. */
    private function unregisterFormContentType(DatabaseInterface $db): void
    {
        foreach ([self::FORM_CONTENT_TYPE_ALIAS, self::CATEGORY_CONTENT_TYPE_ALIAS] as $alias) {
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__history'))
                    ->where($db->quoteName('item_id') . ' LIKE ' . $db->quote($alias . '.%'))
            )->execute();
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__content_types'))
                    ->where($db->quoteName('type_alias') . ' = ' . $db->quote($alias))
            )->execute();
        }
    }

    private function ensureFormsFilterExactMatchDefault(): void
    {
        $this->schemaService->ensureFormsFilterExactMatchDefault();
    }

    private function ensureElementsLinkableDefault(): void
    {
        $this->schemaService->ensureElementsLinkableDefault();
    }

    private function ensureElementsDetailIncludeColumn(): void
    {
        $this->schemaService->ensureElementsDetailIncludeColumn();
    }

    private function ensureElementsApiAllowedColumn(): void
    {
        $this->schemaService->ensureElementsApiAllowedColumn();
    }

    private function ensureElementsListIncludeDefault(): void
    {
        $this->schemaService->ensureElementsListIncludeDefault();
    }

    private function ensureElementsSearchIncludeDefault(): void
    {
        $this->schemaService->ensureElementsSearchIncludeDefault();
    }

    private function ensureStorageFieldSqlTypeColumn(): void
    {
        $this->schemaService->ensureStorageFieldSqlTypeColumn();
    }

    private function ensureStorageFieldSizeColumn(): void
    {
        $this->schemaService->ensureStorageFieldSizeColumn();
    }

    /** @return list<string> */
    private function buildMenuLinkOptionWhereClauses(DatabaseInterface $db, string $option): array
    {
        return $this->migrationService->buildMenuLinkOptionWhereClauses($option);
    }

    private function updateMenuLinks(string $legacyElement, string $targetElement): void
    {
        $this->migrationService->updateMenuLinks($legacyElement, $targetElement);
    }

    private function normalizeBrokenTargetMenuLinks(): void
    {
        $this->migrationService->normalizeBrokenTargetMenuLinks();
    }

    private function ensureAdminMenuRootNodeExists(): void
    {
        $this->installerService->ensureAdminMenuRootNodeExists();
    }

    private function ensureAdministrationMainMenuEntry(): void
    {
        $this->installerService->ensureAdministrationMainMenuEntry();
    }

    private function ensureSubmenuQuickTasks(): void
    {
        $this->installerService->ensureSubmenuQuickTasks();
    }

    private function repairLegacyMenuTitleKeys(): void
    {
        $this->migrationService->repairLegacyMenuTitleKeys();
    }

    private function migratePackedPayloadsToModernFormat(): void
    {
        $db = $this->db();

        $summary = $this->safe(
            static fn() => PackedDataMigrationHelper::migratePackedPayloadsStep($db),
            null
        );

        if (!is_array($summary)) {
            return;
        }

        $migrated = (int) ($summary['migrated'] ?? 0);
        $candidates = (int) ($summary['candidates'] ?? 0);
        $errors = (int) ($summary['errors'] ?? 0);

        if ($migrated > 0) {
            $this->log("[OK] Migrated {$migrated} packed payload(s) to the modern j: JSON format.");
        } elseif ($candidates === 0) {
            $this->log('[INFO] No legacy packed payload required migration.');
        }

        if ($errors > 0) {
            $this->log("[WARNING] Packed payload migration reported {$errors} error(s); review the audit/repair screen.", Log::WARNING);
        }
    }

    private function migrateLegacyMenuBackButtonParams(): void
    {
        $db = $this->db();

        $rows = $this->safe(function () use ($db) {
            $conditions = array_merge(
                $this->buildMenuLinkOptionWhereClauses($db, 'contentbuilder'),
                $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilder'),
                $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilderng'),
                $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilder_ng')
            );

            $query = $db->getQuery(true)
                ->select($db->quoteName(['id', 'params']))
                ->from($db->quoteName('#__menu'))
                ->where('(' . implode(' OR ', $conditions) . ')')
                ->order($db->quoteName('id') . ' ASC');

            $db->setQuery($query);

            return $db->loadAssocList() ?: [];
        }, []);

        if ($rows === []) {
            return;
        }

        $updated = 0;

        foreach ($rows as $row) {
            $menuId = (int) ($row['id'] ?? 0);
            $rawParams = trim((string) ($row['params'] ?? ''));

            if ($menuId < 1) {
                continue;
            }

            $params = $rawParams === '' ? [] : json_decode($rawParams, true);

            if (!is_array($params)) {
                continue;
            }

            $changed = false;

            if (array_key_exists('show_back_button', $params)) {
                if (!array_key_exists('cb_show_details_back_button', $params)) {
                    $params['cb_show_details_back_button'] = $params['show_back_button'];
                }

                unset($params['show_back_button']);
                $changed = true;
            }

            $settings = $params['settings'] ?? null;

            if (is_array($settings) && array_key_exists('show_back_button', $settings)) {
                if (!array_key_exists('cb_show_details_back_button', $settings)) {
                    $settings['cb_show_details_back_button'] = $settings['show_back_button'];
                }

                unset($settings['show_back_button']);
                $params['settings'] = $settings;
                $changed = true;
            }

            if (!$changed) {
                continue;
            }

            $encodedParams = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($encodedParams === false) {
                continue;
            }

            $this->safe(function () use ($db, $menuId, $encodedParams, &$updated) {
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('params') . ' = ' . $db->quote($encodedParams))
                    ->where($db->quoteName('id') . ' = ' . $menuId);

                $db->setQuery($query);
                $db->execute();
                $updated++;
            });
        }

        if ($updated > 0) {
            $this->log("[OK] Migrated legacy menu back button parameter to cb_show_details_back_button: {$updated} menu item(s).");
        }
    }

    private function migrateLegacyNestedMenuSettingsToRootParams(): void
    {
        $db = $this->db();

        $rows = $this->safe(function () use ($db) {
            $conditions = array_merge(
                $this->buildMenuLinkOptionWhereClauses($db, 'contentbuilder'),
                $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilder'),
                $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilderng'),
                $this->buildMenuLinkOptionWhereClauses($db, 'com_contentbuilder_ng')
            );

            $query = $db->getQuery(true)
                ->select($db->quoteName(['id', 'params']))
                ->from($db->quoteName('#__menu'))
                ->where('(' . implode(' OR ', $conditions) . ')')
                ->order($db->quoteName('id') . ' ASC');

            $db->setQuery($query);

            return $db->loadAssocList() ?: [];
        }, []);

        if ($rows === []) {
            return;
        }

        $updated = 0;

        foreach ($rows as $row) {
            $menuId = (int) ($row['id'] ?? 0);
            $rawParams = trim((string) ($row['params'] ?? ''));

            if ($menuId < 1) {
                continue;
            }

            $params = $rawParams === '' ? [] : json_decode($rawParams, true);

            if (!is_array($params)) {
                continue;
            }

            $settings = $params['settings'] ?? null;

            if (!is_array($settings)) {
                continue;
            }

            $changed = false;

            foreach (self::LEGACY_NESTED_MENU_SETTING_KEYS as $key) {
                if (!array_key_exists($key, $settings)) {
                    continue;
                }

                if (!array_key_exists($key, $params)) {
                    $params[$key] = $settings[$key];
                }

                unset($settings[$key]);
                $changed = true;
            }

            if (!$changed) {
                continue;
            }

            if ($settings === []) {
                unset($params['settings']);
            } else {
                $params['settings'] = $settings;
            }
            $encodedParams = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($encodedParams === false) {
                continue;
            }

            $this->safe(function () use ($db, $menuId, $encodedParams, &$updated) {
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('params') . ' = ' . $db->quote($encodedParams))
                    ->where($db->quoteName('id') . ' = ' . $menuId);

                $db->setQuery($query);
                $db->execute();
                $updated++;
            });
        }

        if ($updated > 0) {
            $this->log("[OK] Migrated legacy params.settings menu values to Joomla root parameters: {$updated} menu item(s).");
        }
    }

    private function normalizeStoragesOrdering(): void
    {
        $this->schemaService->normalizeStoragesOrdering();
    }

    private function removeLegacyAdminMenuBranchByAlias(string $alias = 'contentbuilder'): void
    {
        $this->installerService->removeLegacyAdminMenuBranchByAlias($alias);
    }

    /** @param mixed $parent */
    private function resolveInstallSourcePath($parent): ?string
    {
        return $this->pluginInstallerService->resolveInstallSourcePath($parent);
    }

    private function ensurePluginsInstalled(?string $source = null, bool $forceUpdate = false): void
    {
        $this->pluginInstallerService->ensurePluginsInstalled($source, $forceUpdate);
    }

    private function activatePlugins(): void
    {
        $this->pluginInstallerService->activatePlugins();
    }

    private function removeDeprecatedThemePlugins(): void
    {
        $this->pluginInstallerService->removeDeprecatedThemePlugins();
    }

    private function removeCoreValidationPlugins(): void
    {
        $this->pluginInstallerService->removeCoreValidationPlugins();
    }

    private function removeRetiredPlugins(): void
    {
        $this->pluginInstallerService->removeRetiredPlugins();
    }

    private function normalizeFormThemePlugins(): void
    {
        $this->pluginInstallerService->normalizeFormThemePlugins();
    }

    private function disableLegacyPluginsInPriorityOrder(string $context = 'update'): int
    {
        return $this->pluginInstallerService->disableLegacyPluginsInPriorityOrder($context);
    }

    private function removeLegacySystemPluginFolderEarly(string $context = 'postflight'): void
    {
        $this->pluginInstallerService->removeLegacySystemPluginFolderEarly($context);
    }

    private function removeLegacyPluginsDisableOnly(): void
    {
        $this->pluginInstallerService->removeLegacyPluginsDisableOnly();
    }

    private function removeLegacyPluginFoldersBestEffort(): void
    {
        $this->pluginInstallerService->removeLegacyPluginFoldersBestEffort();
    }

    private function deduplicateTargetPluginExtensions(): void
    {
        $this->pluginInstallerService->deduplicateTargetPluginExtensions();
    }

    private function captureUpdatePackageSnapshot(): void
    {
        $installedComponentRoot = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng';
        $this->preUpdatePhpLibraries = $this->readComposerLockLibraries($installedComponentRoot . '/composer.lock');
    }

    /** @return array<string, string> */
    private function readComposerLockLibraries(string $lockPath): array
    {
        if (!is_file($lockPath)) {
            return [];
        }

        try {
            $raw = file_get_contents($lockPath);
            if (!is_string($raw) || trim($raw) === '') {
                return [];
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return [];
            }

            $libraries = [];

            foreach ((array) ($decoded['packages'] ?? []) as $package) {
                if (!is_array($package)) {
                    continue;
                }

                $name = trim(self::text($package['name'] ?? ''));
                $version = trim(self::text($package['version'] ?? ''));

                if ($name === '' || $version === '') {
                    continue;
                }

                $libraries[$name] = $version;
            }

            ksort($libraries);

            return $libraries;
        } catch (\Throwable) {
            return [];
        }
    }

    private function addUpdateHighlight(string $message): void
    {
        $message = trim($message);

        if ($message === '' || in_array($message, $this->updateHighlights, true)) {
            return;
        }

        $this->updateHighlights[] = $message;
    }

    private function addLibraryUpdateHighlight(string $message): void
    {
        $message = trim($message);

        if ($message === '' || in_array($message, $this->libraryUpdateHighlights, true)) {
            return;
        }

        $this->libraryUpdateHighlights[] = $message;
    }

    private function reportUpdatedPackageAssets(string $type): void
    {
        if ($type !== 'update') {
            return;
        }

        $packageRoot = $this->incomingPackageSourceRoot ?: __DIR__;
        $currentPhpLibraries = $this->readComposerLockLibraries(rtrim($packageRoot, '/\\') . '/administrator/composer.lock');
        if ($currentPhpLibraries === []) {
            $currentPhpLibraries = $this->readComposerLockLibraries(rtrim($packageRoot, '/\\') . '/composer.lock');
        }

        if ($currentPhpLibraries !== []) {
            foreach ($currentPhpLibraries as $name => $version) {
                $previousVersion = $this->preUpdatePhpLibraries[$name] ?? null;

                if ($previousVersion === null) {
                    $this->addLibraryUpdateHighlight("Bundled PHP library added: {$name} ({$version})");
                    continue;
                }

                if ((string) $previousVersion !== (string) $version) {
                    $this->addLibraryUpdateHighlight("Bundled PHP library updated: {$name} ({$previousVersion} -> {$version})");
                }
            }

            foreach ($this->preUpdatePhpLibraries as $name => $version) {
                if (!isset($currentPhpLibraries[$name])) {
                    $this->addLibraryUpdateHighlight("Bundled PHP library removed: {$name} ({$version})");
                }
            }
        } else {
            $this->log('[INFO] Bundled library diff skipped: incoming composer.lock not found in update package.', Log::INFO);
        }

        if ($this->updateHighlights === [] && $this->libraryUpdateHighlights === []) {
            $this->log('[INFO] No shipped plugin, script or bundled library change was detected during this update.', Log::INFO);
            return;
        }

        if ($this->updateHighlights !== []) {
            $this->log('[INFO] Visible update summary: shipped plugins/scripts modified during this update.', Log::INFO);
        }

        if ($this->libraryUpdateHighlights !== []) {
            $this->log('[INFO] Bundled library changes detected during this update.', Log::INFO);
            foreach ($this->libraryUpdateHighlights as $highlight) {
                $this->log('[INFO] ' . $highlight, Log::INFO);
            }
        }

        if ($this->updateHighlights !== []) {
            try {
                Factory::getApplication()->enqueueMessage(
                    '<strong>Updated shipped plugins/scripts:</strong><br>' . implode('<br>', array_map(
                        static fn(string $highlight): string => '- ' . htmlspecialchars($highlight, ENT_QUOTES, 'UTF-8'),
                        $this->updateHighlights
                    )),
                    'message'
                );
            } catch (\Throwable) {
                // Best-effort only; installer log already contains the details.
            }
        }
    }

    // ---------------------------------------------------------------------
    // Runtime info / charset checks
    // ---------------------------------------------------------------------
    private function logDatabaseRuntimeInfo(): void
    {
        try {
            $db = $this->db();

            $type = trim((string) $db->getServerType());
            if ($type === '') {
                $type = trim((string) $db->getName());
            }
            if ($type === '') {
                $type = 'unknown';
            }

            $version = trim((string) $db->getVersion());
            if ($version === '') {
                $version = 'unknown';
            }

            $prefix = trim((string) $db->getPrefix());
            if ($prefix === '') {
                $prefix = '(none)';
            }

            $this->log('[INFO] Database: ' . $type . ' ' . $version . ' (prefix: ' . $prefix . ').', Log::INFO);

            // Session charset/collation (best-effort; MySQL/MariaDB)
            try {
                $db->setQuery('SELECT @@character_set_connection, @@collation_connection');
                $row = $db->loadRow();
                $cs = trim((string) ($row[0] ?? ''));
                $co = trim((string) ($row[1] ?? ''));
                if ($cs !== '' || $co !== '') {
                    $this->log('[INFO] Database session charset/collation: ' . ($cs ?: 'unknown') . ' / ' . ($co ?: 'unknown') . '.', Log::INFO);
                    if ($cs !== '' && stripos($cs, 'utf8mb4') === false) {
                        $this->log('[WARNING] Database session charset is not utf8mb4 (' . $cs . ').', Log::WARNING);
                    }
                }
            } catch (\Throwable) {
                // ignore
            }
        } catch (\Throwable $e) {
            $this->log('[WARNING] Could not resolve database runtime info: ' . $e->getMessage(), Log::WARNING);
        }
    }

    // ---------------------------------------------------------------------
    // Versions
    // ---------------------------------------------------------------------
    /**
     * The manifest ships as contentbuilderng.xml, the name Joomla resolves for
     * a component. Earlier releases installed com_contentbuilderng.xml and
     * copied it to that name; drop the leftover so only one manifest remains.
     */
    private function removeLegacyNamedComponentManifest(): void
    {
        $legacyManifest = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/com_contentbuilderng.xml';

        if (!is_file($legacyManifest)) {
            return;
        }

        try {
            File::delete($legacyManifest);
        } catch (\Throwable $e) {
            $this->log('[WARNING] Legacy-named component manifest could not be removed: ' . $e->getMessage(), Log::WARNING);

            return;
        }

        $this->log('[OK] Legacy-named component manifest removed.');
    }

    private function getCurrentInstalledVersion(): string
    {
        $db = $this->db();
        $query = $db->getQuery(true)
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote($this->extension));
        $db->setQuery($query);

        $manifest = (string) $db->loadResult();
        if ($manifest === '') {
            return self::UNKNOWN_INSTALLED_VERSION;
        }

        $decoded = json_decode($manifest, true);
        if (!is_array($decoded)) {
            return self::UNKNOWN_INSTALLED_VERSION;
        }

        $version = trim(self::text($decoded['version'] ?? ''));

        return $version !== '' ? $version : self::UNKNOWN_INSTALLED_VERSION;
    }

    /** @param mixed $parent */
    private function verifyInstalledExtensionConsistency($parent): void
    {
        $manifestPath = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/contentbuilderng.xml';

        $requiredFiles = [
            $manifestPath,
            JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/services/provider.php',
            JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/src/Extension/ContentbuilderngComponent.php',
            JPATH_SITE . '/components/com_contentbuilderng/src/Controller/DisplayController.php',
        ];

        foreach ($requiredFiles as $requiredFile) {
            if (!is_file($requiredFile)) {
                $this->log(
                    '[ERROR] Installed files inconsistent: required file missing after copy: ' . $requiredFile
                        . '. The package files were not deployed correctly - reinstall the package.',
                    Log::ERROR
                );

                return;
            }
        }

        $expectedVersion = $this->getIncomingPackageVersion($parent);

        if ($expectedVersion === '' || $expectedVersion === self::UNKNOWN_INSTALLED_VERSION) {
            $this->log('[INFO] Installed files consistency: package version unknown, version check skipped.', Log::INFO);

            return;
        }

        $installedVersion = '';

        try {
            $manifest = @simplexml_load_file($manifestPath);
            if ($manifest instanceof \SimpleXMLElement) {
                $installedVersion = trim((string) ($manifest->version ?? ''));
            }
        } catch (\Throwable) {
            // handled below as mismatch
        }

        if ($installedVersion !== $expectedVersion) {
            $this->log(
                '[ERROR] Installed files inconsistent: deployed manifest reports version "' . $installedVersion
                    . '" but the installed package is "' . $expectedVersion
                    . '". The package files were not deployed correctly - reinstall the package.',
                Log::ERROR
            );

            return;
        }

        $this->log('[OK] Installed files consistency verified (manifest present, version ' . $installedVersion . ').');
    }

    /** @param mixed $parent */
    private function getIncomingPackageVersion($parent): string
    {
        try {
            if (is_object($parent) && method_exists($parent, 'getManifest')) {
                $manifest = $parent->getManifest();
                if ($manifest instanceof \SimpleXMLElement) {
                    $v = trim((string) ($manifest->version ?? ''));
                    if ($v !== '') {
                        return $v;
                    }
                    $attr = trim((string) ($manifest['version'] ?? ''));
                    if ($attr !== '') {
                        return $attr;
                    }
                }
            }
        } catch (\Throwable) {
            // ignore
        }
        return 'unknown';
    }

    /** @param mixed $parent */
    private function getIncomingPackageBuildType($parent): string
    {
        try {
            if (is_object($parent) && method_exists($parent, 'getManifest')) {
                $manifest = $parent->getManifest();
                if ($manifest instanceof \SimpleXMLElement) {
                    $buildType = strtolower(trim((string) ($manifest->buildType ?? '')));

                    if ($buildType === 'production') {
                        return 'production';
                    }
                }
            }
        } catch (\Throwable) {
            // ignore
        }

        return 'dev';
    }

    /** @param mixed $parent */
    private function getIncomingPackageBuildTimestamp($parent): string
    {
        try {
            if (is_object($parent) && method_exists($parent, 'getManifest')) {
                $manifest = $parent->getManifest();
                if ($manifest instanceof \SimpleXMLElement) {
                    return trim((string) ($manifest->buildTimestamp ?? ''));
                }
            }
        } catch (\Throwable) {
            // ignore
        }

        return '';
    }

    private function getBuildTypeLabel(string $buildType): string
    {
        $isProduction = strtolower(trim($buildType)) === 'production';
        $key = $isProduction
            ? 'COM_CONTENTBUILDERNG_PRODUCTION_BUILD_LABEL'
            : 'COM_CONTENTBUILDERNG_DEV_BUILD_LABEL';
        $label = Text::_($key);

        if ($label === $key || trim($label) === '') {
            return $isProduction ? 'Production build' : 'Development build';
        }

        return $label;
    }

    private function formatPackageBuildTimestamp(string $timestamp): string
    {
        if (trim($timestamp) === '') {
            return '';
        }

        try {
            $timezone = new \DateTimeZone($this->resolveJoomlaTimezoneName());
            $date = new \DateTimeImmutable($timestamp, new \DateTimeZone('UTC'));

            return $date->setTimezone($timezone)->format('Y-m-d H:i:s T');
        } catch (\Throwable) {
            return '';
        }
    }

    private function formatIncomingBuildTypeMessage(string $label, string $buildTimestamp): string
    {
        $hasBuildTimestamp = trim($buildTimestamp) !== '';
        $templateKey = $hasBuildTimestamp
            ? 'COM_CONTENTBUILDERNG_INSTALLATION_BUILD_TYPE_WITH_DATE'
            : 'COM_CONTENTBUILDERNG_INSTALLATION_BUILD_TYPE';
        $template = Text::_($templateKey);

        if ($template === $templateKey || trim($template) === '') {
            $template = $hasBuildTimestamp
                ? 'Package build type: %1$s. Built on: %2$s.'
                : 'Package build type: %s.';
        }

        $safeLabel = '<strong>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</strong>';

        if (!$hasBuildTimestamp) {
            return sprintf($template, $safeLabel);
        }

        return sprintf($template, $safeLabel, '<strong>' . htmlspecialchars($buildTimestamp, ENT_QUOTES, 'UTF-8') . '</strong>');
    }

    // ---------------------------------------------------------------------
    // Timezone
    // ---------------------------------------------------------------------
    private function resolveJoomlaTimezoneName(): string
    {
        $timezoneName = '';

        try {
            $app = Factory::getApplication();
            if (is_object($app) && method_exists($app, 'get')) {
                $timezoneName = trim(self::text($app->get('offset', '')));
            }
        } catch (\Throwable) {
            $timezoneName = '';
        }

        if ($timezoneName === '') {
            $timezoneName = 'UTC';
        }

        try {
            new \DateTimeZone($timezoneName);
        } catch (\Throwable) {
            $timezoneName = 'UTC';
        }

        return $timezoneName;
    }

    // ---------------------------------------------------------------------
    // Cache purges (autoload + Joomla cache + opcache)
    // ---------------------------------------------------------------------
    private function purgeCaches(string $context = 'install'): void
    {
        // 1) Autoload cache
        $autoloadFiles = [
            JPATH_ADMINISTRATOR . '/cache/autoload_psr4.php',
            JPATH_ADMINISTRATOR . '/cache/autoload_classmap.php',
            JPATH_ADMINISTRATOR . '/cache/autoload_namespaces.php',
        ];

        $deleted = 0;
        foreach ($autoloadFiles as $file) {
            try {
                if (is_file($file) && @unlink($file)) {
                    $deleted++;
                }
            } catch (\Throwable) {
                // ignore
            }
        }

        if ($deleted > 0) {
            $this->log("[OK] Autoload cache cleared ({$deleted} file(s)) during {$context}.");
        } else {
            $this->log("[INFO] No autoload cache file needed clearing during {$context}.", Log::INFO);
        }

        // Rebuild and load the map immediately. Otherwise the installer
        // request keeps its stale in-memory map until a later HTTP request.
        /** @var \Joomla\CMS\Application\CMSApplication $app */
        $app = Factory::getApplication();
        $app->createExtensionNamespaceMap();
        $this->log("[OK] Extension namespace map rebuilt during {$context}.");

        // 2) Joomla caches
        try {
            $cacheFactory = Factory::getContainer()->get(CacheControllerFactoryInterface::class);
            if ($cacheFactory instanceof CacheControllerFactoryInterface) {
                $this->safe(function () use ($cacheFactory) {
                    $cacheFactory->createCacheController('callback', [
                        'defaultgroup' => '_system',
                        'cachebase' => JPATH_ROOT . '/cache',
                    ])->clean();
                });

                foreach (['com_installer', 'com_plugins', 'contentbuilder', 'com_contentbuilder', 'com_contentbuilderng'] as $group) {
                    $this->safe(function () use ($cacheFactory, $group) {
                        $cacheFactory->createCacheController('callback', [
                            'defaultgroup' => $group,
                            'cachebase' => JPATH_ROOT . '/cache',
                        ])->clean();
                    });
                }
            }

            $this->log("[OK] Joomla cache cleaned (best-effort) during {$context}.");
        } catch (\Throwable $e) {
            $this->log("[WARNING] Joomla cache cleanup failed during {$context}: " . $e->getMessage(), Log::WARNING);
        }

        // 3) OPcache reset
        try {
            if (function_exists('opcache_reset')) {
                @opcache_reset();
                $this->log("[OK] OPcache reset attempted during {$context}.", Log::INFO);
            }
        } catch (\Throwable) {
            // ignore
        }
    }

    private function normalizeLegacyComponentTypes(): void
    {
        $db = $this->db();
        $targetType = 'com_contentbuilderng';

        $legacyTypes = [
            'contentbuilder',
            'contentbuilderng',
            'com_contentbuilder',
            'com_contentbuilder_ng',
            'com_contentbuilderng',
            'COM_CONTENTBUILDER',
            'COM_CONTENTBUILDER_NG',
            'COM_CONTENTBUILDERNG',
        ];
        $quoted = array_map(static fn($t) => $db->quote($t), $legacyTypes);

        $tables = [
            '#__contentbuilderng_forms',
            '#__contentbuilderng_records',
            '#__contentbuilderng_articles',
            '#__contentbuilderng_resource_access',
        ];

        $totalUpdated = 0;

        foreach ($tables as $table) {
            // Ensure column exists
            try {
                $cols = $db->getTableColumns($table, false);
                $cols = is_array($cols) ? array_change_key_case($cols, CASE_LOWER) : [];
                if (!array_key_exists('type', $cols)) {
                    continue;
                }
            } catch (\Throwable) {
                continue;
            }

            try {
                $q = $db->getQuery(true)
                    ->update($db->quoteName($table))
                    ->set($db->quoteName('type') . ' = ' . $db->quote($targetType))
                    ->where($db->quoteName('type') . ' IN (' . implode(',', $quoted) . ')');
                $db->setQuery($q);
                $db->execute();
                $updated = (int) $db->getAffectedRows();
                $totalUpdated += $updated;
                if ($updated > 0) {
                    $this->log("[OK] Normalized {$updated} legacy type row(s) in {$table}.");
                }
            } catch (\Throwable $e) {
                $this->log("[WARNING] Failed normalizing legacy types in {$table}: " . $e->getMessage(), Log::WARNING);
            }
        }

        if ($totalUpdated > 0) {
            $this->log("[OK] Legacy type normalization completed: {$totalUpdated} row(s) updated.");
        } else {
            $this->log('[INFO] No legacy ContentBuilder type value needed normalization.');
        }
    }

    private function normalizeLegacyBreezingFormsTypes(): void
    {
        $db = $this->db();
        $targetType = 'com_breezingformsng';

        $legacyTypes = [
            'com_breezingforms',
            'com_breezingforms_ng',
            'com_breezingformsng',
            'COM_BREEZINGFORMS',
            'COM_BREEZINGFORMS_NG',
            'COM_BREEZINGFORMSNG',
        ];
        $quoted = array_map(static fn($t) => $db->quote($t), $legacyTypes);

        $tables = [
            '#__contentbuilderng_forms',
            '#__contentbuilderng_records',
            '#__contentbuilderng_articles',
            '#__contentbuilderng_resource_access',
        ];

        $totalUpdated = 0;

        foreach ($tables as $table) {
            try {
                $cols = $db->getTableColumns($table, false);
                $cols = is_array($cols) ? array_change_key_case($cols, CASE_LOWER) : [];
                if (!array_key_exists('type', $cols)) {
                    continue;
                }
            } catch (\Throwable) {
                continue;
            }

            if ($table === '#__contentbuilderng_records') {
                try {
                    $totalUpdated += $this->normalizeLegacyBreezingFormsRecordTypes($legacyTypes, $targetType);
                } catch (\Throwable $e) {
                    $this->log("[WARNING] Failed normalizing legacy BreezingForms types in {$table}: " . $e->getMessage(), Log::WARNING);
                }
                continue;
            }

            try {
                $q = $db->getQuery(true)
                    ->update($db->quoteName($table))
                    ->set($db->quoteName('type') . ' = ' . $db->quote($targetType))
                    ->where($db->quoteName('type') . ' IN (' . implode(',', $quoted) . ')');
                $db->setQuery($q);
                $db->execute();
                $updated = (int) $db->getAffectedRows();
                $totalUpdated += $updated;
                if ($updated > 0) {
                    $this->log("[OK] Normalized {$updated} legacy BreezingForms type row(s) in {$table}.");
                }
            } catch (\Throwable $e) {
                $this->log("[WARNING] Failed normalizing legacy BreezingForms types in {$table}: " . $e->getMessage(), Log::WARNING);
            }
        }

        if ($totalUpdated > 0) {
            $this->log("[OK] Legacy BreezingForms type normalization completed: {$totalUpdated} row(s) updated.");
        } else {
            $this->log('[INFO] No legacy BreezingForms type value needed normalization.');
        }
    }

    private function migrateClassicListMenusToModernListView(): void
    {
        $summary = $this->migrationService->migrateClassicListMenus();
        $migrated = (int) ($summary['migrated'] ?? 0);
        $legacyMenus = is_array($summary['legacy'] ?? null) ? $summary['legacy'] : [];

        if ($migrated > 0) {
            $this->purgeCaches('postflight:migrateClassicListMenus');
        }

        if ($legacyMenus === []) {
            return;
        }

        $labels = array_map(
            static fn(mixed $label): string => htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8'),
            $legacyMenus
        );
        Factory::getApplication()->enqueueMessage(
            $this->installerText(
                'COM_CONTENTBUILDERNG_INSTALLER_CLASSIC_LIST_MIGRATION_WARNING',
                'Legacy filters or display ordering were removed while migrating these menu items to List View: %s. Recreate filters under Displayed columns → Data filter and sorting under Initial sort order → Custom.',
                implode(', ', $labels)
            ),
            'warning'
        );
    }

    /**
     * Normalize records one by one so legacy aliases that identify the same
     * source record cannot collide with the canonical unique key.
     * @param list<string> $legacyTypes
     */
    private function normalizeLegacyBreezingFormsRecordTypes(array $legacyTypes, string $targetType): int
    {
        $db = $this->db();
        $legacyTypes = array_values(array_filter(
            array_unique($legacyTypes),
            static fn(string $type): bool => $type !== $targetType
        ));

        if ($legacyTypes === []) {
            return 0;
        }

        $quoted = array_map(static fn(string $type): string => $db->quote($type), $legacyTypes);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'reference_id', 'record_id']))
            ->from($db->quoteName('#__contentbuilderng_records'))
            ->where($db->quoteName('type') . ' IN (' . implode(',', $quoted) . ')')
            ->order($db->quoteName('id') . ' ASC');
        $db->setQuery($query);
        $legacyRows = $db->loadAssocList() ?: [];
        $updated = 0;
        $removed = 0;

        foreach ($legacyRows as $legacyRow) {
            $id = (int) ($legacyRow['id'] ?? 0);
            $referenceId = (int) ($legacyRow['reference_id'] ?? 0);
            $recordId = (int) ($legacyRow['record_id'] ?? 0);

            if ($id < 1) {
                continue;
            }

            $canonicalQuery = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__contentbuilderng_records'))
                ->where($db->quoteName('type') . ' = ' . $db->quote($targetType))
                ->where($db->quoteName('reference_id') . ' = ' . $referenceId)
                ->where($db->quoteName('record_id') . ' = ' . $recordId);
            $db->setQuery($canonicalQuery, 0, 1);
            $canonicalId = (int) $db->loadResult();

            if ($canonicalId > 0 && $canonicalId !== $id) {
                $delete = $db->getQuery(true)
                    ->delete($db->quoteName('#__contentbuilderng_records'))
                    ->where($db->quoteName('id') . ' = ' . $id);
                $db->setQuery($delete);
                $db->execute();
                $removed++;
                continue;
            }

            $update = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_records'))
                ->set($db->quoteName('type') . ' = ' . $db->quote($targetType))
                ->where($db->quoteName('id') . ' = ' . $id);
            $db->setQuery($update);
            $db->execute();
            $updated += (int) $db->getAffectedRows();
        }

        if ($removed > 0) {
            $this->log("[OK] Removed {$removed} duplicate legacy BreezingForms record mapping(s) before type normalization.");
        }

        if ($updated > 0) {
            $this->log("[OK] Normalized {$updated} legacy BreezingForms type row(s) in #__contentbuilderng_records.");
        }

        return $updated + $removed;
    }

    // ---------------------------------------------------------------------
    // Legacy components migration / cleanup
    // ---------------------------------------------------------------------
    private function migrateLegacyContentbuilderName(string $legacyElement): void
    {
        $db = $this->db();
        $targetElement = 'com_contentbuilderng';

        // Find legacy component
        $legacyId = (int) $this->safe(function () use ($db, $legacyElement) {
            $q = $db->getQuery(true)
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote($legacyElement))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('client_id') . ' = 1');
            $db->setQuery($q);
            return $db->loadResult();
        }, 0);

        if ($legacyId === 0) {
            return;
        }

        // If target exists, don't overwrite now (cleanup later)
        $targetId = (int) $this->safe(function () use ($db, $targetElement) {
            $q = $db->getQuery(true)
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote($targetElement))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('client_id') . ' = 1');
            $db->setQuery($q);
            return $db->loadResult();
        }, 0);

        if ($targetId > 0) {
            $this->log("[INFO] Legacy component {$legacyElement} detected while {$targetElement} already exists; cleanup will run during postflight update.");
            return;
        }

        // Migrate extension row element/name
        try {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('element') . ' = ' . $db->quote($targetElement))
                    ->set($db->quoteName('name') . ' = ' . $db->quote($targetElement))
                    ->where($db->quoteName('extension_id') . ' = ' . (int) $legacyId)
            );
                $db->execute();

            $this->log("[OK] Migrated extension element from {$legacyElement} to {$targetElement}.");
        } catch (\Throwable $e) {
            $this->log("[ERROR] Failed to migrate legacy extension element: " . $e->getMessage(), Log::ERROR);
            return;
        }

        // Update asset name
        $this->safe(function () use ($db, $legacyElement, $targetElement) {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__assets'))
                    ->set($db->quoteName('name') . ' = ' . $db->quote($targetElement))
                    ->where($db->quoteName('name') . ' = ' . $db->quote($legacyElement))
            );
                $db->execute();
        });

        // Update menu links
        $this->updateMenuLinks($legacyElement, $targetElement);

        // Best-effort: normalize alias/title
        $this->safe(function () use ($db) {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('alias') . ' = ' . $db->quote('contentbuilderng'))
                    ->set($db->quoteName('path') . ' = ' . $db->quote('contentbuilderng'))
                    ->set($db->quoteName('title') . ' = ' . $db->quote('COM_CONTENTBUILDERNG'))
                    ->where($db->quoteName('alias') . ' = ' . $db->quote('contentbuilder'))
                    ->where($db->quoteName('link') . ' LIKE ' . $db->quote('%option=com_contentbuilder%'))
            );
                $db->execute();
        });
    }

    private function removeLegacyComponent(string $legacyElement): void
    {
        $db = $this->db();
        $targetElement = 'com_contentbuilderng';

        $legacyId = (int) $this->safe(function () use ($db, $legacyElement) {
            $q = $db->getQuery(true)
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote($legacyElement))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('client_id') . ' = 1');
            $db->setQuery($q);
            return $db->loadResult();
        }, 0);

        if ($legacyId === 0) {
            return;
        }

        $targetId = (int) $this->safe(function () use ($db, $targetElement) {
            $q = $db->getQuery(true)
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote($targetElement))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('client_id') . ' = 1');
            $db->setQuery($q);
            return $db->loadResult();
        }, 0);

        if ($targetId === 0) {
            $this->log("[WARNING] Legacy component {$legacyElement} found but target component is missing; skipping removal.", Log::WARNING);
            return;
        }

        $this->log("[INFO] Legacy component {$legacyElement} detected (id {$legacyId}). Cleaning stale extension row (safe mode, no uninstall hooks).");

        // Keep admin links pointing to NG
        $this->updateMenuLinks($legacyElement, $targetElement);

        // Disable legacy component
        $this->safe(function () use ($db, $legacyId, $legacyElement) {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 0')
                    ->where($db->quoteName('extension_id') . ' = ' . (int) $legacyId)
            );
                $db->execute();
            $this->log("[OK] Legacy component disabled: {$legacyElement} (id {$legacyId}).");
        });

        // Remap menu component_id
        $this->safe(function () use ($db, $legacyId, $targetId) {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('component_id') . ' = ' . (int) $targetId)
                    ->where($db->quoteName('component_id') . ' = ' . (int) $legacyId)
            );
                $db->execute();
        });

        // Clean related tables then delete legacy extension row (best-effort)
        foreach (['#__schemas', '#__update_sites_extensions'] as $table) {
            $this->safe(function () use ($db, $table, $legacyId) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName($table))
                        ->where($db->quoteName('extension_id') . ' = ' . (int) $legacyId)
                );
                $db->execute();
            });
        }

        $this->safe(function () use ($db, $legacyId, $legacyElement) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName('#__extensions'))
                    ->where($db->quoteName('extension_id') . ' = ' . (int) $legacyId)
            );
                $db->execute();
            $this->log("[OK] Legacy component extension row removed: {$legacyElement} (id {$legacyId}).");
        });

        $this->log('[INFO] Legacy component uninstall intentionally skipped to avoid destructive uninstall SQL/hooks.');
    }

    private function deduplicateTargetComponentExtensions(): void
    {
        $db = $this->db();
        $targetElement = 'com_contentbuilderng';

        $rows = $this->safe(function () use ($db, $targetElement) {
            $q = $db->getQuery(true)
                ->select($db->quoteName(['extension_id', 'enabled', 'manifest_cache']))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote($targetElement))
                ->where($db->quoteName('client_id') . ' = 1')
                ->order($db->quoteName('extension_id') . ' DESC');
            $db->setQuery($q);
            return $db->loadAssocList() ?: [];
        }, []);

        if (count($rows) <= 1) {
            return;
        }

        $ids = array_values(array_unique(array_map(static fn($r) => (int) ($r['extension_id'] ?? 0), $rows)));
        $ids = array_values(array_filter($ids, static fn($id) => $id > 0));
        if (count($ids) <= 1) {
            return;
        }

        // Menu ref counts
        $menuRefs = array_fill_keys($ids, 0);
        $this->safe(function () use ($db, $ids, &$menuRefs) {
            $q = $db->getQuery(true)
                ->select([$db->quoteName('component_id'), 'COUNT(1) AS refs'])
                ->from($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('component_id') . ' IN (' . implode(',', $ids) . ')')
                ->group($db->quoteName('component_id'));
            $db->setQuery($q);
            $refs = $db->loadAssocList() ?: [];
            foreach ($refs as $r) {
                $cid = (int) ($r['component_id'] ?? 0);
                if ($cid > 0) {
                    $menuRefs[$cid] = (int) ($r['refs'] ?? 0);
                }
            }
        });

        // Choose keep: enabled, has manifest, max menu refs, highest id
        $keepId = 0;
        $best = [-1, -1, -1, -1];

        foreach ($rows as $r) {
            $id = (int) ($r['extension_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $enabled = (int) ($r['enabled'] ?? 0);
            $hasManifest = trim((string) ($r['manifest_cache'] ?? '')) !== '' ? 1 : 0;
            $refs = (int) ($menuRefs[$id] ?? 0);

            $score = [$enabled, $hasManifest, $refs, $id];
            if ($keepId === 0 || $score > $best) {
                $best = $score;
                $keepId = $id;
            }
        }

        if ($keepId <= 0) {
            return;
        }

        $removeIds = array_values(array_filter($ids, static fn($id) => $id !== $keepId));
        if (empty($removeIds)) {
            return;
        }

        // Remap menu component_id
        $this->safe(function () use ($db, $keepId, $removeIds) {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('component_id') . ' = ' . (int) $keepId)
                    ->where($db->quoteName('component_id') . ' IN (' . implode(',', $removeIds) . ')')
            );
                $db->execute();
        });

        // Clean & delete duplicates
        foreach (['#__schemas', '#__update_sites_extensions'] as $table) {
            $this->safe(function () use ($db, $table, $removeIds) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName($table))
                        ->where($db->quoteName('extension_id') . ' IN (' . implode(',', $removeIds) . ')')
                );
                $db->execute();
            });
        }

        $this->safe(function () use ($db, $removeIds, $targetElement, $keepId) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName('#__extensions'))
                    ->where($db->quoteName('extension_id') . ' IN (' . implode(',', $removeIds) . ')')
            );
                $db->execute();
            $this->log("[OK] Deduplicated {$targetElement} component rows: kept extension_id {$keepId}, removed " . count($removeIds) . " duplicate(s).");
        });
    }
}
