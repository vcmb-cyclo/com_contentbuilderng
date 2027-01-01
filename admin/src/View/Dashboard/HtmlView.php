<?php

/**
 * @package     ContentBuilderNG
 * @author      Xavier DANO
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
*/

namespace CB\Component\Contentbuilderng\Administrator\View\Dashboard;

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\BreadcrumbHelper;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpAvailability;
use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\DatabaseAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\PluginInventoryHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\XmlReaderHelper;
use Joomla\CMS\Language\Text;
use CB\Component\Contentbuilderng\Administrator\Service\DashboardLogService;
use Joomla\CMS\Session\Session;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseInterface;
use CB\Component\Contentbuilderng\Administrator\Service\OpenApiSpecService;
use CB\Component\Contentbuilderng\Administrator\Service\TrashInventoryService;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;

class HtmlView extends BaseHtmlView
{
    protected string $componentVersion = '';
    protected string $componentCreationDate = '';
    protected string $componentAuthor = '';
    protected string $componentCopyright = '';
    protected string $componentLicense = '';
    protected string $componentBuildType = '';
    protected string $componentBuildTimestamp = '';
    /** @var array<mixed> */
    protected array $phpLibraries = [];
    /** @var array<mixed> */
    protected array $javascriptLibraries = [];
    /** @var array<mixed> */
    protected array $plugins = [];
    protected string $pluginNameFilter = '';
    /** Switching a plugin on or off keeps the right of Joomla's Plugins screen. */
    protected bool $canEditPluginState = false;
    /** The changelog dialog is the one of Joomla's Extensions: Manage screen. */
    protected bool $canViewChangelog = false;
    /** @var array<mixed> */
    protected array $auditReport = [];
    /** @var array<mixed> */
    protected array $logReport = [];
    /** @var array<string,string> */
    protected array $logFilters = [];
    /** @var array<mixed> */
    protected array $packedPayloadReport = [];
    /** @var list<array{form_id: int, form_name: string, items: list<array{id: int, title: string, record_id: string}>}> */
    protected array $trashedArticles = [];
    protected int $trashedTotal = 0;
    protected bool $mcpEnabled = false;
    protected bool $mcpRouted = false;
    protected bool $canConfigure = false;

    private function getApp(): AdministratorApplication
    {
        $app = RuntimeContextHelper::getApplication();

        if (!$app instanceof AdministratorApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    private function getComponent(): ContentbuilderngComponent
    {
        $component = $this->getApp()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    private function getDatabase(): DatabaseInterface
    {
        return $this->getComponent()->getContainer()->get(DatabaseInterface::class);
    }

    #[\Override]
    protected function getLanguage(): Language
    {
        return $this->getApp()->getLanguage();
    }

    #[\Override]
    public function display($tpl = null)
    {
        $app = $this->getApp();

        if ($this->getLayout() === 'help') {
            parent::display($tpl);
            return;
        }

        if ($this->getLayout() === 'openapi') {
            if (!$app->getIdentity()?->authorise('core.manage', 'com_contentbuilderng')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }

            $spec = (new OpenApiSpecService())->build($this->getVersionInformation()['version'] ?? '');
            $json = json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
            $app->sendHeaders();
            echo $json !== false ? $json : '{}';
            $app->close();
        }

        // 1️⃣ Récupération du WebAssetManager
        /** @var HtmlDocument $document */
        $document = $this->getDocument();
        $wa = $document->getWebAssetManager();

        // 2️⃣ Enregistrement + chargement du CSS
        $wa->registerAndUseStyle(
            'com_contentbuilderng.admin',
            'COM_CONTENTBUILDERNG/admin.css',
            [],
            ['media' => 'all']
        );

        // Icon addition.
        $wa->addInlineStyle(
            '.icon-logo_left{
                background-image:url(' . Uri::root(true) . '/media/com_contentbuilderng/images/logo_left.png);
                background-size:contain;
                background-repeat:no-repeat;
                background-position:center;
                display:inline-block;
                width:48px;
                height:48px;
                vertical-align:middle;
            }'
        );

        $layout = $this->getLayout();

        // Breadcrumb: the sub-screens reached from the tiles name themselves after "About".
        $subScreenTitles = [
            'libraries' => 'COM_CONTENTBUILDERNG_ABOUT_LIBRARIES_TITLE',
            'audit' => 'COM_CONTENTBUILDERNG_ABOUT_AUDIT_TITLE',
            'log' => 'COM_CONTENTBUILDERNG_ABOUT_SHOW_LOG',
            'trash' => 'COM_CONTENTBUILDERNG_ABOUT_TRASH_TITLE',
            'extensions' => 'COM_CONTENTBUILDERNG_ABOUT_EXTENSIONS',
            'statistics' => 'COM_CONTENTBUILDERNG_ABOUT_STATISTICS',
            'mcp' => 'COM_CONTENTBUILDERNG_CONFIG_MCP_FIELDSET',
        ];
        $breadcrumb = Text::_('COM_CONTENTBUILDERNG') . ' › ';

        if (isset($subScreenTitles[$layout])) {
            $breadcrumb .= BreadcrumbHelper::link(Text::_('COM_CONTENTBUILDERNG_ABOUT'), 'index.php?option=com_contentbuilderng&view=dashboard') . ' › ' . Text::_($subScreenTitles[$layout]);
        } else {
            $breadcrumb .= Text::_('COM_CONTENTBUILDERNG_ABOUT');
        }

        ToolbarHelper::title(
            $layout === 'packedpayload'
                ? Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_RAW_TITLE')
                : $breadcrumb,
            'logo_left'
        );

        $wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');
        $wa->useStyle('com_contentbuilderng.admin-about');
        $wa->useScript('com_contentbuilderng.admin-about.js');

        if ($layout === 'extensions') {
            $user = $this->getCurrentUser();
            // Like the other tools of the dashboard, the switch belongs to administrators.
            $this->canEditPluginState = $user->authorise('core.admin', 'com_contentbuilderng')
                && $user->authorise('core.edit.state', 'com_plugins');
            $this->canViewChangelog = $user->authorise('core.manage', 'com_installer');

            if ($this->canEditPluginState) {
                $wa->useScript('com_contentbuilderng.dashboard-extensions');
                $document->addScriptOptions('com_contentbuilderng.dashboard-extensions', [
                    'url' => Route::_('index.php?option=com_contentbuilderng&task=dashboard.setPluginState&format=json', false),
                    'token' => Session::getFormToken(),
                ]);
                Text::script('JPUBLISHED');
                Text::script('JUNPUBLISHED');
                Text::script('COM_CONTENTBUILDERNG_ABOUT_EXTENSIONS_STATE_ERROR');
            }

            if ($this->canViewChangelog) {
                $wa->useScript('joomla.dialog-autocreate');
                $this->getLanguage()->load('com_installer', JPATH_ADMINISTRATOR);
            }
        }

        /** @var Toolbar $toolbar */
        $toolbar = $document->getToolbar('toolbar');

        if (in_array($layout, ['libraries', 'audit', 'log', 'trash', 'extensions', 'statistics', 'mcp'], true)) {
            $toolbar->linkButton('about_back')
                ->url(Route::_('index.php?option=com_contentbuilderng&view=dashboard', false))
                ->text('JTOOLBAR_BACK')
                ->icon('fa-solid fa-arrow-left');
        }

        if ($layout === 'audit') {
            $toolbar->standardButton('about_audit')
                ->task('dashboard.runAudit')
                ->text('COM_CONTENTBUILDERNG_ABOUT_RUN_AUDIT')
                ->icon('fa-solid fa-wave-square')
                ->listCheck(false);
        }

        if ($layout === 'default') {
            $toolbar->linkButton('about_extensions')
                ->url(Route::_('index.php?option=com_contentbuilderng&view=dashboard&layout=extensions', false))
                ->text('COM_CONTENTBUILDERNG_ABOUT_EXTENSIONS')
                ->icon('fa-solid fa-puzzle-piece');
        }

        $configReturn = urlencode(base64_encode(
            (string) Uri::base() . 'index.php?option=com_contentbuilderng&view=forms&layout=default'
        ));
        ToolbarHelper::link(
            'index.php?option=com_config&view=component&component=com_contentbuilderng&return=' . $configReturn,
            'JTOOLBAR_OPTIONS',
            'options'
        );

        ToolbarHelper::help(
            'COM_CONTENTBUILDERNG_HELP_ABOUT_TITLE',
            false,
            Uri::base() . 'index.php?option=com_contentbuilderng&view=dashboard&layout=help&tmpl=component'
        );

        $versionInformation = $this->getVersionInformation();
        $this->componentVersion = (string) ($versionInformation['version'] ?? '');
        $this->componentCreationDate = (string) ($versionInformation['creationDate'] ?? '');
        $this->componentAuthor = (string) ($versionInformation['author'] ?? '');
        $this->componentCopyright = (string) ($versionInformation['copyright'] ?? '');
        $this->componentLicense = (string) ($versionInformation['license'] ?? '');
        $this->componentBuildType = (string) ($versionInformation['buildType'] ?? '');
        $this->componentBuildTimestamp = (string) ($versionInformation['buildTimestamp'] ?? '');
        $this->phpLibraries = $this->getInstalledPhpLibraries();
        $this->javascriptLibraries = $this->getInstalledJavascriptLibraries();
        $this->mcpEnabled = McpAvailability::isEnabled();
        $this->mcpRouted = McpAvailability::isRouted();
        $this->canConfigure = (bool) $app->getIdentity()?->authorise('core.admin', 'com_contentbuilderng');
        $this->pluginNameFilter = trim((string) $app->getInput()->getString('filter_plugin_name', ''));
        $this->plugins = $this->filterPluginsByName($this->getInstalledPlugins(), $this->pluginNameFilter);

        if ($layout === 'log') {
            $logs = DashboardLogService::forAdmin($app);
            $app->setHeader('Cache-Control', 'private, no-store', true);
            $this->logFilters = DashboardLogService::filters($app);
            $this->logReport = $logs->report($this->logFilters, $app->getInput()->getInt('log_page', 1));
            $toolbar->linkButton('refresh_logs')
                ->url(Route::_('index.php?' . Uri::getInstance()->getQuery(), false))
                ->text('COM_CONTENTBUILDERNG_LOG_REFRESH')
                ->icon('fa-solid fa-rotate');
            $toolbar->standardButton('download_logs')
                ->task('dashboard.downloadLog')
                ->text('COM_CONTENTBUILDERNG_LOG_DOWNLOAD')
                ->icon('fa-solid fa-download')
                ->listCheck(false);
        } else {
            $auditReport = $app->getUserState('com_contentbuilderng.dashboard.audit', []);
            $this->auditReport = is_array($auditReport) ? $auditReport : [];
            $app->setUserState('com_contentbuilderng.dashboard.audit', []);
        }

        // The trash lists the titles of generated articles: it belongs to administrators, like the other tools.
        if ($app->getIdentity()?->authorise('core.admin', 'com_contentbuilderng')) {
            $trash = new TrashInventoryService($this->getDatabase());

            if ($layout === 'trash') {
                $this->trashedArticles = $trash->getTrashedArticles();
            } elseif ($layout === 'default') {
                $this->trashedTotal = $trash->countTrashedArticles();
                try {
                    $this->logReport['counts'] = DashboardLogService::forAdmin($app)->recentIssues();
                } catch (\RuntimeException) {
                    $this->logReport = [];
                }
                $wa->useScript('com_contentbuilderng.tools-audit');

                foreach (['ISSUES', 'ISSUES_1', 'CLEAN', 'UNAVAILABLE'] as $key) {
                    Text::script('COM_CONTENTBUILDERNG_TOOLS_AUDIT_' . $key);
                }
            }
        } elseif ($layout === 'trash') {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->packedPayloadReport = $this->getLayout() === 'packedpayload'
            ? $this->getPackedPayloadReport($app)
            : [];
        if ($layout === 'statistics') {
            $this->auditReport = DatabaseAuditHelper::collectTableStatistics();
        }
        // 3️⃣ Affichage du layout
        parent::display($tpl);
    }

    /** @return array<string, string> */
    private function getVersionInformation(): array
    {
        $versionInformation = [
            'version' => '',
            'creationDate' => '',
            'author' => '',
            'copyright' => '',
            'license' => '',
            'buildType' => '',
            'buildTimestamp' => '',
        ];

        try {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select($db->quoteName('manifest_cache'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_contentbuilderng'));

            $db->setQuery($query);
            $manifestCache = (string) $db->loadResult();

            if ($manifestCache !== '') {
                $manifestData = json_decode($manifestCache, true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($manifestData)) {
                    $versionInformation['version'] = CastHelper::toString($manifestData['version'] ?? '');
                    $versionInformation['creationDate'] = CastHelper::toString($manifestData['creationDate'] ?? '');
                    $versionInformation['author'] = CastHelper::toString($manifestData['author'] ?? '');
                    $versionInformation['copyright'] = CastHelper::toString($manifestData['copyright'] ?? '');
                    $versionInformation['license'] = CastHelper::toString($manifestData['license'] ?? '');
                    $versionInformation['buildType'] = CastHelper::toString($manifestData['buildType'] ?? '');
                    $versionInformation['buildTimestamp'] = CastHelper::toString($manifestData['buildTimestamp'] ?? '');
                }
            }
        } catch (\Throwable $e) {
            // Ignore and fallback to manifest XML.
        }

        $needsManifestFallback = false;

        foreach (['version', 'creationDate', 'author', 'copyright', 'license', 'buildType', 'buildTimestamp'] as $key) {
            if (trim($versionInformation[$key]) === '') {
                $needsManifestFallback = true;
                break;
            }
        }

        if (!$needsManifestFallback) {
            return $versionInformation;
        }

        $manifestPath = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/contentbuilderng.xml';

        if (!is_file($manifestPath)) {
            return $versionInformation;
        }

        $manifest = XmlReaderHelper::loadFile($manifestPath);

        if ($manifest instanceof \SimpleXMLElement) {
            $manifestValues = [
                'version' => (string) ($manifest->version ?? ''),
                'creationDate' => (string) ($manifest->creationDate ?? ''),
                'author' => (string) ($manifest->author ?? ''),
                'copyright' => (string) ($manifest->copyright ?? ''),
                'license' => (string) ($manifest->license ?? ''),
                'buildType' => (string) ($manifest->buildType ?? ''),
                'buildTimestamp' => (string) ($manifest->buildTimestamp ?? ''),
            ];

            foreach ($manifestValues as $key => $value) {
                if (trim($versionInformation[$key]) === '' && trim($value) !== '') {
                    $versionInformation[$key] = $value;
                }
            }
        }

        return $versionInformation;
    }

    /** @return array<string, int|string> */
    private function getPackedPayloadReport(AdministratorApplication $app): array
    {
        $source = trim(CastHelper::toString($app->getInput()->get('packed_source', '', 'cmd')));
        $recordId = $app->getInput()->getInt('id', 0);

        if (!in_array($source, ['elements', 'forms'], true) || $recordId <= 0) {
            return [];
        }

        try {
            $db = $this->getDatabase();

            if ($source === 'elements') {
                $query = $db->getQuery(true)
                    ->select([
                        $db->quoteName('e.id'),
                        $db->quoteName('e.label'),
                        $db->quoteName('e.reference_id'),
                        $db->quoteName('e.options', 'raw_value'),
                    ])
                    ->from($db->quoteName('#__contentbuilderng_elements', 'e'))
                    ->where($db->quoteName('e.id') . ' = ' . $recordId);

                $table = '#__contentbuilderng_elements';
                $column = 'options';
            } else {
                $query = $db->getQuery(true)
                    ->select([
                        $db->quoteName('f.id'),
                        $db->quoteName('f.name'),
                        $db->quoteName('f.title'),
                        $db->quoteName('f.config', 'raw_value'),
                    ])
                    ->from($db->quoteName('#__contentbuilderng_forms', 'f'))
                    ->where($db->quoteName('f.id') . ' = ' . $recordId);

                $table = '#__contentbuilderng_forms';
                $column = 'config';
            }

            $db->setQuery($query);
            $row = $db->loadAssoc();

            if (!is_array($row) || $row === []) {
                return [
                    'status' => 'error',
                    'message' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_RAW_NOT_FOUND'),
                ];
            }

            $recordLabel = trim((string) ($row['label'] ?? ''));
            if ($recordLabel === '') {
                $recordLabel = trim((string) ($row['reference_id'] ?? ''));
            }
            if ($recordLabel === '') {
                $recordLabel = trim((string) ($row['name'] ?? ''));
            }
            if ($recordLabel === '') {
                $recordLabel = trim((string) ($row['title'] ?? ''));
            }
            if ($recordLabel === '') {
                $recordLabel = '#' . $recordId;
            }

            return [
                'status' => 'ok',
                'table' => $table,
                'column' => $column,
                'record_id' => $recordId,
                'record_label' => $recordLabel,
                'raw_value' => (string) ($row['raw_value'] ?? ''),
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }

    /** @return list<array<string, bool|int|string>> */
    private function getInstalledPlugins(): array
    {
        try {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('extension_id'),
                    $db->quoteName('name'),
                    $db->quoteName('element'),
                    $db->quoteName('folder'),
                    $db->quoteName('enabled'),
                    $db->quoteName('manifest_cache'),
                ])
                ->from($db->quoteName('#__extensions'))
                ->where(PluginInventoryHelper::condition($db))
                ->order([$db->quoteName('folder') . ' ASC', $db->quoteName('element') . ' ASC']);

            $db->setQuery($query);
            $rows = $db->loadAssocList() ?: [];
        } catch (\Throwable) {
            return [];
        }

        $plugins = [];
        $language = $this->getLanguage();

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $manifest = [];
            $manifestCache = (string) ($row['manifest_cache'] ?? '');
            if ($manifestCache !== '') {
                $decodedManifest = json_decode($manifestCache, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decodedManifest)) {
                    $manifest = $decodedManifest;
                }
            }

            $group = (string) ($row['folder'] ?? '');
            $element = (string) ($row['element'] ?? '');
            $languageExtension = 'plg_' . $group . '_' . $element;
            $pluginPath = JPATH_PLUGINS . '/' . $group . '/' . $element;
            $language->load($languageExtension . '.sys', $pluginPath)
                || $language->load($languageExtension, $pluginPath)
                || $language->load($languageExtension, JPATH_ADMINISTRATOR)
                || $language->load($languageExtension, JPATH_SITE);

            $name = trim(CastHelper::toString($manifest['name'] ?? $row['name'] ?? ''));
            $description = trim(CastHelper::toString($manifest['description'] ?? ''));
            $description = trim(strip_tags(Text::_($description)));
            $description = preg_replace('/\s+/', ' ', $description) ?? $description;
            $pluginInfo = $this->getPluginInfo($group, $element);

            $plugins[] = [
                'id' => (int) ($row['extension_id'] ?? 0),
                // The changelog XML the plugin declares in its manifest, when it has one.
                'changelogUrl' => $this->changelogUrl(CastHelper::toString($manifest['changelogurl'] ?? '')),
                'name' => $name !== '' ? Text::_($name) : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE'),
                'group' => $group,
                'element' => $element,
                'version' => CastHelper::toString($manifest['version'] ?? ''),
                'enabled' => (int) ($row['enabled'] ?? 0) === 1,
                'description' => $description !== '' ? $description : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE'),
                'category' => Text::_($pluginInfo['category']),
                'purpose' => Text::_($pluginInfo['purpose']),
            ];
        }

        return $plugins;
    }

    /** Only a web address is linked: a manifest is not trusted to hold anything else. */
    private function changelogUrl(string $url): string
    {
        $url = trim($url);

        return preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
    }

    /**
     * @param array<mixed> $plugins
     * @return array<mixed>
     */
    private function filterPluginsByName(array $plugins, string $filter): array
    {
        if ($filter === '') {
            return $plugins;
        }

        return array_values(array_filter(
            $plugins,
            static fn(mixed $plugin): bool => is_array($plugin)
                && stripos(CastHelper::toString($plugin['name'] ?? ''), $filter) !== false
        ));
    }

    /** @return array<string, string> */
    private function getPluginInfo(string $group, string $element): array
    {
        $pluginKey = $group . '.' . $element;

        $purposes = [
            'content.contentbuilderng_download' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_CONTENT_DOWNLOAD',
            'content.contentbuilderng_image_scale' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_CONTENT_IMAGE_SCALE',
            'content.contentbuilderng_permission_observer' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_CONTENT_PERMISSION_OBSERVER',
            'content.contentbuilderng_rating' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_CONTENT_RATING',
            'content.contentbuilderng_cbstats' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_CONTENT_STATS',
            'content.contentbuilderng_verify' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_CONTENT_VERIFY',
            'contentbuilderng_listaction.trash' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_LISTACTION_TRASH',
            'contentbuilderng_listaction.untrash' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_LISTACTION_UNTRASH',
            'contentbuilderng_submit.submit_sample' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_SUBMIT_SAMPLE',
            'contentbuilderng_themes.blank' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_THEME_BLANK',
            'contentbuilderng_themes.dark' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_THEME_DARK',
            'contentbuilderng_themes.thoth' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_THEME_THOTH',
            'contentbuilderng_themes.khepri' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_THEME_KHEPRI',
            'contentbuilderng_verify.passthrough' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_VERIFY_PASSTHROUGH',
            'contentbuilderng_verify.paypal' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_VERIFY_PAYPAL',
            'system.contentbuilderng_system' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_SYSTEM',
            'webservices.contentbuilderng' => 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_WEBSERVICES',
        ];

        $categories = [
            'content' => 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_CONTENT',
            'contentbuilderng_listaction' => 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_LISTACTION',
            'contentbuilderng_submit' => 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_SUBMIT',
            'contentbuilderng_themes' => 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_THEME',
            'contentbuilderng_validation' => 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_VALIDATION',
            'contentbuilderng_verify' => 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_VERIFY',
            'system' => 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_SYSTEM',
            'webservices' => 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_WEBSERVICES',
        ];

        return [
            'category' => $categories[$group] ?? 'COM_CONTENTBUILDERNG_EXTENSION_CATEGORY_OTHER',
            'purpose' => $purposes[$pluginKey] ?? 'COM_CONTENTBUILDERNG_EXTENSION_PURPOSE_OTHER',
        ];
    }

    /** @return list<array<string, mixed>> */
    private function getInstalledPhpLibraries(): array
    {
        $componentRoot = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng';
        $libraries = $this->readInstalledLibrariesFromVendor($componentRoot);

        if ($libraries === []) {
            $libraries = $this->readInstalledLibrariesFromComposerLock($componentRoot);
        }

        $this->mergeDirectRequirements($libraries, $componentRoot);
        $libraries = $this->describeLibraries($libraries, $componentRoot);

        usort(
            $libraries,
            static fn(array $a, array $b): int => strcmp(CastHelper::toString($a['name']), CastHelper::toString($b['name']))
        );

        return $libraries;
    }

    /**
     * Adds what the Libraries screen shows: release date, licence, description, project page and use.
     * The details come from the Composer metadata shipped with the component, when it is there.
     *
     * @param list<array<string, bool|string>> $libraries
     * @return list<array<string, mixed>>
     */
    private function describeLibraries(array $libraries, string $componentRoot): array
    {
        $details = [];
        $installedJson = $componentRoot . '/vendor/composer/installed.json';
        $jsonData = is_file($installedJson) ? file_get_contents($installedJson) : false;
        $installed = is_string($jsonData) && $jsonData !== '' ? json_decode($jsonData, true) : null;
        $packages = is_array($installed) ? ($installed['packages'] ?? $installed) : [];

        foreach (is_array($packages) ? $packages : [] as $package) {
            if (is_array($package) && is_string($package['name'] ?? null)) {
                $details[$package['name']] = $package;
            }
        }

        $composerJson = $componentRoot . '/composer.json';
        $composerData = is_file($composerJson) ? json_decode((string) file_get_contents($composerJson), true) : null;
        $direct = is_array($composerData) && is_array($composerData['require'] ?? null)
            ? array_keys($composerData['require'])
            : [];
        $requires = [];

        foreach ($libraries as $library) {
            $name = CastHelper::toString($library['name'] ?? '');
            $requires[$name] = array_keys((array) ($details[$name]['require'] ?? []));
        }

        $described = [];

        foreach ($libraries as $library) {
            $name = CastHelper::toString($library['name'] ?? '');
            $package = $details[$name] ?? [];
            $neededBy = [];

            foreach ($requires as $other => $otherRequires) {
                if (in_array($name, $otherRequires, true)) {
                    $neededBy[] = (string) $other;
                }
            }

            sort($neededBy);
            $described[] = $library + [
                'released' => CastHelper::toString($package['time'] ?? ''),
                'license' => implode(', ', array_filter((array) ($package['license'] ?? []), 'is_string')),
                'description' => trim(CastHelper::toString($package['description'] ?? '')),
                'url' => $this->libraryUrl($name, $package),
                'direct' => in_array($name, $direct, true),
                'needed_by' => $neededBy,
            ];
        }

        return $described;
    }

    /**
     * The page of a library: only a secure web address from its package, else its Packagist page.
     *
     * @psalm-taint-escape url_scheme
     * @param array<mixed> $package
     */
    private function libraryUrl(string $name, array $package): string
    {
        $source = is_array($package['source'] ?? null) ? CastHelper::toString($package['source']['url'] ?? '') : '';

        foreach ([CastHelper::toString($package['homepage'] ?? ''), (string) preg_replace('/\.git$/', '', $source)] as $url) {
            if (str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                return $url;
            }
        }

        return 'https://packagist.org/packages/' . implode('/', array_map('rawurlencode', explode('/', $name)));
    }

    /** @return list<array<string, bool|string>> */
    private function readInstalledLibrariesFromVendor(string $componentRoot): array
    {
        $libraries = [];
        $installedPhp = $componentRoot . '/vendor/composer/installed.php';

        if (is_file($installedPhp)) {
            $installedData = include $installedPhp;

            if (is_array($installedData)) {
                $rootPackage = (array) ($installedData['root'] ?? []);
                $rootPackageName = CastHelper::toString($rootPackage['name'] ?? '');
                $versions = $installedData['versions'] ?? [];

                if (is_array($versions)) {
                    foreach ($versions as $packageName => $packageData) {
                        if (!is_array($packageData)) {
                            continue;
                        }

                        if ($packageName === '__root__' || $packageName === $rootPackageName) {
                            continue;
                        }

                        if (!empty($packageData['dev_requirement'])) {
                            continue;
                        }

                        $libraries[] = [
                            'name' => (string) $packageName,
                            'version' => CastHelper::toString($packageData['pretty_version'] ?? $packageData['version'] ?? ''),
                            'is_dev' => (bool) ($packageData['dev_requirement'] ?? false),
                        ];
                    }
                }
            }
        }

        $installedJson = $componentRoot . '/vendor/composer/installed.json';

        if ($libraries === [] && is_file($installedJson)) {
            $jsonData = file_get_contents($installedJson);

            if (is_string($jsonData) && $jsonData !== '') {
                $installed = json_decode($jsonData, true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($installed)) {
                    $packages = $installed['packages'] ?? $installed;

                    if (is_array($packages)) {
                        foreach ($packages as $package) {
                            if (!is_array($package)) {
                                continue;
                            }

                            $packageName = CastHelper::toString($package['name'] ?? '');

                            if ($packageName === '') {
                                continue;
                            }

                            if (!empty($package['dev_requirement'])) {
                                continue;
                            }

                            $libraries[] = [
                                'name' => $packageName,
                                'version' => CastHelper::toString($package['version'] ?? ''),
                                'is_dev' => false,
                            ];
                        }
                    }
                }
            }
        }

        return $libraries;
    }

    /** @return list<array<string, string|false>> */
    private function readInstalledLibrariesFromComposerLock(string $componentRoot): array
    {
        $composerLock = $componentRoot . '/composer.lock';

        if (!is_file($composerLock)) {
            return [];
        }

        $jsonData = file_get_contents($composerLock);

        if (!is_string($jsonData) || $jsonData === '') {
            return [];
        }

        $lockData = json_decode($jsonData, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($lockData)) {
            return [];
        }

        $libraries = [];
        $runtimePackages = $lockData['packages'] ?? [];

        if (is_array($runtimePackages)) {
            foreach ($runtimePackages as $package) {
                if (!is_array($package)) {
                    continue;
                }

                $packageName = CastHelper::toString($package['name'] ?? '');

                if ($packageName === '') {
                    continue;
                }

                $libraries[] = [
                    'name' => $packageName,
                    'version' => CastHelper::toString($package['version'] ?? ''),
                    'is_dev' => false,
                ];
            }
        }

        return $libraries;
    }

    /** @param list<array<string, bool|string>> $libraries */
    private function mergeDirectRequirements(array &$libraries, string $componentRoot): void
    {
        $composerJson = $componentRoot . '/composer.json';

        if (!is_file($composerJson)) {
            return;
        }

        $jsonData = file_get_contents($composerJson);

        if (!is_string($jsonData) || $jsonData === '') {
            return;
        }

        $composerData = json_decode($jsonData, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($composerData)) {
            return;
        }

        $indexed = [];

        foreach ($libraries as $index => $library) {
            $name = CastHelper::toString($library['name'] ?? '');

            if ($name === '') {
                continue;
            }

            $indexed[$name] = $index;
        }

        $this->mergeRequirementSet($libraries, $indexed, $composerData['require'] ?? [], false);
    }

    /**
     * @param array<string, int> $indexed
     * @param list<array<string, bool|string>> $libraries
     */
    private function mergeRequirementSet(array &$libraries, array &$indexed, mixed $requirements, bool $isDev): void
    {
        if (!is_array($requirements)) {
            return;
        }

        foreach ($requirements as $packageName => $constraint) {
            $name = (string) $packageName;

            // Skip platform requirements like "php" and "ext-*".
            if ($name === '' || !str_contains($name, '/')) {
                continue;
            }

            $constraintValue = CastHelper::toString($constraint);

            if (isset($indexed[$name])) {
                $existingIndex = $indexed[$name];

                if (($libraries[$existingIndex]['version'] ?? '') === '' && $constraintValue !== '') {
                    $libraries[$existingIndex]['version'] = $constraintValue;
                }

                continue;
            }

            $libraries[] = [
                'name' => $name,
                'version' => $constraintValue,
                'is_dev' => $isDev,
            ];
            $indexed[$name] = \count($libraries) - 1;
        }
    }

    /** @return list<array<string, mixed>> */
    private function getInstalledJavascriptLibraries(): array
    {
        $assetFile = JPATH_ROOT . '/media/com_contentbuilderng/joomla.asset.json';

        if (!is_file($assetFile)) {
            return [];
        }

        $jsonData = file_get_contents($assetFile);

        if (!is_string($jsonData) || $jsonData === '') {
            return [];
        }

        $assetData = json_decode($jsonData, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($assetData)) {
            return [];
        }

        $assets = $assetData['assets'] ?? [];

        if (!is_array($assets)) {
            return [];
        }

        $libraries = [];

        foreach ($assets as $asset) {
            if (!is_array($asset)) {
                continue;
            }

            $name = CastHelper::toString($asset['name'] ?? '');
            $uri = CastHelper::toString($asset['uri'] ?? '');

            if (!str_contains(strtolower($name . ' ' . $uri), 'coloris')) {
                continue;
            }

            $type = strtolower(CastHelper::toString($asset['type'] ?? ''));

            if ($type !== 'script' && $type !== 'style') {
                continue;
            }

            $key = 'coloris';

            if (!isset($libraries[$key])) {
                $libraries[$key] = [
                    'name' => 'Coloris',
                    'version' => $this->extractVersionFromUri($uri),
                    'assets' => [],
                    'source' => $this->extractHostFromUri($uri),
                    'url' => 'https://www.npmjs.com/package/@melloware/coloris',
                    'external' => true,
                ];
            }

            if ($libraries[$key]['version'] === '' && $uri !== '') {
                $libraries[$key]['version'] = $this->extractVersionFromUri($uri);
            }

            if ($libraries[$key]['source'] === '' && $uri !== '') {
                $libraries[$key]['source'] = $this->extractHostFromUri($uri);
            }

            $assetLabel = $type === 'script' ? 'JS' : 'CSS';

            if (!in_array($assetLabel, $libraries[$key]['assets'], true)) {
                $libraries[$key]['assets'][] = $assetLabel;
            }
        }

        foreach ($libraries as &$library) {
            sort($library['assets']);
            $library['assets'] = implode(' + ', $library['assets']);
            if ($library['version'] === '') {
                $library['version'] = Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            }
            if ($library['source'] === '') {
                $library['source'] = Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            }
        }
        unset($library);

        return array_values($libraries);
    }

    private function extractVersionFromUri(string $uri): string
    {
        if ($uri === '') {
            return '';
        }

        if (preg_match('/@([0-9]+(?:\.[0-9]+){1,3})/', $uri, $matches)) {
            return (string) $matches[1];
        }

        return '';
    }

    private function extractHostFromUri(string $uri): string
    {
        if ($uri === '') {
            return '';
        }

        $host = parse_url($uri, PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }
}
