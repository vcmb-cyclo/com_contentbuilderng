<?php

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\Folder;

final class PluginInstallerService
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $installedPluginConfiguration = null;

    /** Capture before any nested plugin installation can change extension state. */
    public function captureInstalledPluginConfiguration(): void
    {
        if ($this->installedPluginConfiguration !== null) {
            return;
        }

        $db = $this->db();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['folder', 'element', 'enabled', 'params', 'access', 'ordering']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'));
        $db->setQuery($query);
        $configuration = [];
        $rows = $db->loadAssocList();
        foreach ($rows as $row) {
            $folder = (string) $row['folder'];
            $element = (string) $row['element'];
            if ($this->isManagedPlugin($folder, $element)
                || ($folder === 'content' && $element === 'contentbuilderng_stats')) {
                $key = $folder . '/' . $element;
                if (isset($configuration[$key]) && $configuration[$key] !== $row) {
                    throw new \RuntimeException("Conflicting plugin configurations: {$key}. Resolve duplicate extension rows before updating.");
                }
                $configuration[$key] = $row;
            }
        }
        // A known historical identity can seed its replacement only when the
        // canonical plugin was not installed. Capture before disabling legacy rows.
        $historical = [];
        foreach ($rows as $row) {
            $folder = $this->canonicalizePluginFolder((string) $row['folder']);
            $element = $this->canonicalizePluginElement((string) $row['element']);
            $key = $folder . '/' . $element;
            if (!$this->isManagedPlugin($folder, $element) || isset($configuration[$key])) {
                continue;
            }
            unset($row['folder'], $row['element']);
            if (isset($historical[$key]) && $historical[$key] !== $row) {
                throw new \RuntimeException("Conflicting historical plugin configurations: {$key}.");
            }
            $historical[$key] = $row;
        }
        $configuration += $historical;
        $this->installedPluginConfiguration = $configuration;
    }

    private function isManagedPlugin(string $folder, string $element): bool
    {
        return in_array($element, $this->getPlugins()[$folder] ?? [], true);
    }

    /** Reject incomplete or misidentified packages before changing the installed site. */
    public function validatePluginSources(?string $source): void
    {
        foreach ($this->getPlugins() as $folder => $elements) {
            foreach ($elements as $element) {
                $path = rtrim((string) $source, '/\\') . '/plugins/' . $folder . '/' . $element;
                $manifest = $source ? $this->getPluginManifestPath($path) : null;
                $xml = $manifest !== null ? simplexml_load_file($manifest) : false;
                if (!$xml || (string) $xml['type'] !== 'plugin' || (string) $xml['group'] !== $folder
                    || count($xml->xpath('files/filename[@plugin="' . $element . '"]') ?: []) !== 1) {
                    throw new \RuntimeException("Required plugin source missing or invalid: {$folder}/{$element}.");
                }
                foreach ($xml->files->children() as $entry) {
                    $entryPath = $path . '/' . (string) $entry;
                    if (($entry->getName() === 'filename' && !is_file($entryPath))
                        || ($entry->getName() === 'folder' && !is_dir($entryPath))) {
                        throw new \RuntimeException("Required plugin package entry missing: {$folder}/{$element}/{$entry}.");
                    }
                }
            }
        }
    }

    public function __construct(
        private readonly \Closure $dbProvider,
        private readonly \Closure $logger,
        private readonly \Closure $safeRunner,
        private readonly \Closure $cachePurger,
        private readonly \Closure $updateHighlighter,
    ) {
    }

    public function resolveInstallSourcePath(mixed $parent): ?string
    {
        $candidates = [];
        $push = static function (array &$list, mixed $path): void {
            $path = trim((string) $path);

            if ($path === '') {
                return;
            }

            if (is_file($path)) {
                $path = dirname($path);
            }

            $path = rtrim($path, '/\\');

            if ($path !== '' && !in_array($path, $list, true)) {
                $list[] = $path;
            }
        };

        if (is_object($parent) && method_exists($parent, 'getPath')) {
            $this->safe(function () use ($parent, &$push, &$candidates): void {
                $push($candidates, $parent->getPath('source'));
                $push($candidates, $parent->getPath('manifest'));
            });
        }

        if (is_object($parent) && method_exists($parent, 'getParent')) {
            $this->safe(function () use ($parent, &$push, &$candidates): void {
                $installerParent = $parent->getParent();

                if (is_object($installerParent) && method_exists($installerParent, 'getPath')) {
                    $push($candidates, $installerParent->getPath('source'));
                    $push($candidates, $installerParent->getPath('manifest'));
                }
            });
        }

        $push($candidates, __DIR__ . '/../../../..');

        foreach ($candidates as $candidate) {
            if (is_dir($candidate . '/plugins')) {
                return $candidate;
            }
        }

        return $candidates[0] ?? null;
    }

    public function ensurePluginsInstalled(?string $source = null, bool $forceUpdate = false): void
    {
        $db = $this->db();
        $this->captureInstalledPluginConfiguration();
        $this->validatePluginSources($source);
        $plugins = $this->getPlugins();

        $total = 0;
        if ($forceUpdate) {
            foreach ($plugins as $elements) {
                $total += count($elements);
            }
        }

        $index = 0;

        foreach ($plugins as $folder => $elements) {
            foreach ($elements as $element) {
                $query = $db->getQuery(true)
                    ->select($db->quoteName(['extension_id', 'manifest_cache']))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
                    ->where($db->quoteName('element') . ' = ' . $db->quote($element));
                $db->setQuery($query);
                $row = $db->loadAssoc() ?: [];
                $extensionId = (int) ($row['extension_id'] ?? 0);

                $installedVersion = null;
                if (!empty($row['manifest_cache'])) {
                    $cache = json_decode((string) $row['manifest_cache'], true);
                    if (is_array($cache)) {
                        $installedVersion = $cache['version'] ?? null;
                    }
                }

                $path = rtrim((string) $source, '/\\') . '/plugins/' . $folder . '/' . $element;
                if (!is_dir($path)) {
                    throw new \RuntimeException("Required plugin folder not found: {$folder}/{$element}");
                }

                $manifestPath = $this->getPluginManifestPath($path);
                if ($manifestPath === null) {
                    throw new \RuntimeException("Required plugin manifest missing or invalid: {$folder}/{$element}");
                }

                if ($forceUpdate) {
                    $index++;
                    $rank = $total > 0 ? " ({$index}/{$total})" : '';
                    $manifestVersion = $this->getPluginManifestVersion($path);
                    $versionChanged = !$installedVersion || !$manifestVersion || ((string) $installedVersion !== (string) $manifestVersion);
                    $ok = $this->installPluginFromPath($path);

                    if ($ok) {
                        if ($versionChanged) {
                            $detail = $installedVersion && $manifestVersion
                                ? " ({$installedVersion} -> {$manifestVersion})"
                                : ($manifestVersion ? " ({$manifestVersion})" : '');
                            $this->addUpdateHighlight("Plugin refreshed: {$folder}/{$element}{$detail}");
                        }
                    } else {
                        throw new \RuntimeException("Plugin refresh failed{$rank}: {$folder}/{$element}");
                    }

                    continue;
                }

                if ($extensionId > 0) {
                    $manifestVersion = $this->getPluginManifestVersion($path);
                    $needsUpdate = !$installedVersion || !$manifestVersion
                        || version_compare((string) $installedVersion, (string) $manifestVersion, '<')
                        || ((string) $installedVersion !== (string) $manifestVersion)
                        || ($folder === 'content' && $element === 'contentbuilderng_cbstats');

                    if (!$needsUpdate) {
                        $this->log("[INFO] Plugin already installed: {$folder}/{$element} (version {$installedVersion})");
                        continue;
                    }

                    $ok = $this->installPluginFromPath($path);
                    if ($ok) {
                        $this->log("[OK] Plugin updated: {$folder}/{$element} (version {$installedVersion} -> {$manifestVersion})");
                        $this->addUpdateHighlight("Plugin updated: {$folder}/{$element} ({$installedVersion} -> {$manifestVersion})");
                    } else {
                        throw new \RuntimeException("Plugin update failed: {$folder}/{$element}");
                    }
                } else {
                    $ok = $this->installPluginFromPath($path);
                    if ($ok) {
                        $this->log("[OK] Plugin installed: {$folder}/{$element}");
                        $manifestVersion = $this->getPluginManifestVersion($path);
                        $this->addUpdateHighlight("Plugin installed: {$folder}/{$element}" . ($manifestVersion ? " ({$manifestVersion})" : ''));
                    } else {
                        throw new \RuntimeException("Plugin install failed: {$folder}/{$element}");
                    }
                }
            }
        }

        $this->migrateRenamedPlugin('content', 'contentbuilderng_stats', 'contentbuilderng_cbstats');
    }

    public function activatePlugins(): void
    {
        $db = $this->db();
        if ($this->installedPluginConfiguration === null) {
            throw new \LogicException('Plugin configuration must be captured before installation.');
        }

        foreach ($this->getPlugins() as $folder => $elements) {
            foreach ($elements as $element) {
                $key = $folder . '/' . $element;
                $existing = $this->installedPluginConfiguration[$key] ?? null;
                if ($existing === null && $key === 'content/contentbuilderng_cbstats') {
                    $existing = $this->installedPluginConfiguration['content/contentbuilderng_stats'] ?? null;
                }
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = ' . (int) ($existing['enabled'] ?? 1))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
                    ->where($db->quoteName('element') . ' = ' . $db->quote($element));
                if ($existing !== null) {
                    $query->set($db->quoteName('params') . ' = ' . $db->quote((string) $existing['params']))
                        ->set($db->quoteName('access') . ' = ' . (int) $existing['access'])
                        ->set($db->quoteName('ordering') . ' = ' . (int) $existing['ordering']);
                }
                $db->setQuery($query);
                $db->execute();
                $this->log($existing === null
                    ? "[OK] Newly installed plugin enabled: {$key}"
                    : "[OK] Existing plugin configuration preserved: {$key}");
            }
        }
    }

    public function removeCoreValidationPlugins(): void
    {
        $db = $this->db();
        $elements = ['notempty', 'equal', 'email', 'date_not_before', 'date_is_valid'];

        try {
            $query = $db->getQuery(true)
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('contentbuilderng_validation'))
                ->whereIn($db->quoteName('element'), $elements, ParameterType::STRING);
            $db->setQuery($query);
            $extensionIds = array_map('intval', (array) $db->loadColumn());
        } catch (\Throwable $e) {
            $this->log('[WARNING] Failed reading built-in validation plugins: ' . $e->getMessage(), Log::WARNING);
            $extensionIds = [];
        }

        foreach ($extensionIds as $extensionId) {
            if ($extensionId < 1) {
                continue;
            }

            $this->log("[INFO] Removing built-in validation plugin extension row (id {$extensionId}).");
            $this->safe(function () use ($db, $extensionId): void {
                foreach (['#__schemas', '#__update_sites_extensions'] as $table) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->quoteName($table))
                            ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
                    );
                    $db->execute();
                }

                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName('#__extensions'))
                        ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
                );
                $db->execute();
            });
        }

        foreach ($elements as $element) {
            $pluginPath = JPATH_PLUGINS . '/contentbuilderng_validation/' . $element;
            if (!is_dir($pluginPath)) {
                continue;
            }

            $this->safe(function () use ($pluginPath, $element): void {
                if (Folder::delete($pluginPath)) {
                    $this->log("[OK] Removed built-in validation plugin files: contentbuilderng_validation/{$element}.");
                } else {
                    $this->log("[WARNING] Failed removing built-in validation plugin files: {$pluginPath}.", Log::WARNING);
                }
            });
        }
    }

    public function removeRetiredPlugins(): void
    {
        $db = $this->db();
        $folder = 'content';
        $element = 'contentbuilderng_ping';

        try {
            $query = $db->getQuery(true)
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
                ->where($db->quoteName('element') . ' = ' . $db->quote($element));
            $db->setQuery($query);
            $extensionIds = array_map('intval', (array) $db->loadColumn());
        } catch (\Throwable $e) {
            $this->log('[WARNING] Failed reading retired ContentBuilder NG plugins: ' . $e->getMessage(), Log::WARNING);
            $extensionIds = [];
        }

        foreach ($extensionIds as $extensionId) {
            if ($extensionId < 1) {
                continue;
            }

            $this->log("[INFO] Removing retired plugin {$folder}/{$element} extension row (id {$extensionId}).");
            $this->safe(function () use ($db, $extensionId): void {
                foreach (['#__schemas', '#__update_sites_extensions'] as $table) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->quoteName($table))
                            ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
                    );
                    $db->execute();
                }

                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName('#__extensions'))
                        ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
                );
                $db->execute();
            });
        }

        $pluginPath = JPATH_PLUGINS . '/' . $folder . '/' . $element;
        if (!is_dir($pluginPath)) {
            return;
        }

        $this->safe(function () use ($pluginPath, $folder, $element): void {
            if (Folder::delete($pluginPath)) {
                $this->log("[OK] Removed retired plugin files: {$folder}/{$element}.");
            } else {
                $this->log("[WARNING] Failed removing retired plugin files: {$pluginPath}.", Log::WARNING);
            }
        });
    }

    public function normalizeFormThemePlugins(): void
    {
        $db = $this->db();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__contentbuilderng_forms'))
            ->set($db->quoteName('theme_plugin') . ' = ' . $db->quote('thoth'))
            ->whereIn($db->quoteName('theme_plugin'), ['joomla3', 'joomla6'], ParameterType::STRING);
        $db->setQuery($query);
        $db->execute();
        $this->log('[OK] Known historical theme references migrated to thoth; other themes preserved.');
    }

    public function disableLegacyPluginsInPriorityOrder(string $context = 'update'): int
    {
        $disabled = 0;
        $disabled += $this->disableLegacySystemPluginFirst($context . ':first');
        $disabled += $this->disableLegacyContentbuilderPlugins($context . ':others', true);

        return $disabled;
    }

    public function removeLegacyPluginsDisableOnly(): void
    {
        $disabled = $this->disableLegacyContentbuilderPlugins('postflight:disableOnly');

        if ($disabled > 0) {
            $this->log('[INFO] Legacy plugins are disabled (NOT uninstalled) to avoid destructive uninstall hooks.');
        }
    }

    public function deduplicateTargetPluginExtensions(): void
    {
        $db = $this->db();

        $rows = $this->safe(function () use ($db) {
            $query = $db->getQuery(true)
                ->select($db->quoteName(['extension_id', 'folder', 'element', 'enabled', 'manifest_cache']))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where(
                    '('
                    . $db->quoteName('folder') . ' LIKE ' . $db->quote('contentbuilder%')
                    . ' OR '
                    . $db->quoteName('element') . ' LIKE ' . $db->quote('contentbuilder%')
                    . ')'
                )
                ->order($db->quoteName('extension_id') . ' DESC');
            $db->setQuery($query);

            return $db->loadAssocList() ?: [];
        }, []);

        if ($rows === []) {
            return;
        }

        $groups = [];
        foreach ($rows as $row) {
            $id = (int) ($row['extension_id'] ?? 0);
            $folder = strtolower(trim((string) ($row['folder'] ?? '')));
            $element = strtolower(trim((string) ($row['element'] ?? '')));
            if ($id <= 0 || $folder === '' || $element === '') {
                continue;
            }

            $canonicalFolder = $this->canonicalizePluginFolder($folder);
            $canonicalElement = $this->canonicalizePluginElement($element);
            if (!$this->isManagedPlugin($folder, $element)) {
                continue;
            }
            $key = $canonicalFolder . '/' . $canonicalElement;

            $row['extension_id'] = $id;
            $row['folder'] = $folder;
            $row['element'] = $element;
            $row['canonical_folder'] = $canonicalFolder;
            $row['canonical_element'] = $canonicalElement;
            $groups[$key][] = $row;
        }

        $removedTotal = 0;
        $groupCount = 0;

        foreach ($groups as $key => $groupRows) {
            if (!is_array($groupRows) || count($groupRows) < 2) {
                continue;
            }

            [$canonicalFolder, $canonicalElement] = explode('/', $key, 2);
            $keepId = 0;
            $best = [-1, -1, -1, -1];

            foreach ($groupRows as $row) {
                $id = (int) ($row['extension_id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }

                $isCanonical = ((string) ($row['folder'] ?? '') === $canonicalFolder && (string) ($row['element'] ?? '') === $canonicalElement) ? 1 : 0;
                $enabled = (int) ($row['enabled'] ?? 0);
                $hasManifest = trim((string) ($row['manifest_cache'] ?? '')) !== '' ? 1 : 0;
                $score = [$isCanonical, $enabled, $hasManifest, $id];

                if ($keepId === 0 || $score > $best) {
                    $best = $score;
                    $keepId = $id;
                }
            }

            if ($keepId <= 0) {
                continue;
            }

            $removeIds = [];
            foreach ($groupRows as $row) {
                $id = (int) ($row['extension_id'] ?? 0);
                if ($id > 0 && $id !== $keepId) {
                    $removeIds[] = $id;
                }
            }

            $removeIds = array_values(array_unique($removeIds));
            if ($removeIds === []) {
                continue;
            }

            try {
                $db->setQuery(
                    $db->getQuery(true)
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('folder') . ' = ' . $db->quote($canonicalFolder))
                        ->set($db->quoteName('element') . ' = ' . $db->quote($canonicalElement))
                        ->where($db->quoteName('extension_id') . ' = ' . (int) $keepId)
                );
                $db->execute();

                foreach (['#__schemas', '#__update_sites_extensions'] as $table) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->quoteName($table))
                            ->where($db->quoteName('extension_id') . ' IN (' . implode(',', $removeIds) . ')')
                    );
                    $db->execute();
                }

                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName('#__extensions'))
                        ->where($db->quoteName('extension_id') . ' IN (' . implode(',', $removeIds) . ')')
                );
                $db->execute();

                $removedTotal += count($removeIds);
                $groupCount++;
                $this->log("[OK] Deduplicated plugin {$canonicalFolder}/{$canonicalElement}: kept {$keepId}, removed " . implode(',', $removeIds) . '.');
            } catch (\Throwable $e) {
                $this->log("[WARNING] Failed deduplicating plugin {$canonicalFolder}/{$canonicalElement}: " . $e->getMessage(), Log::WARNING);
            }
        }

        if ($groupCount > 0) {
            $this->log("[OK] Plugin deduplication completed: {$groupCount} group(s), {$removedTotal} duplicate row(s) removed.");
        }
    }

    private function getPlugins(): array
    {
        return [
            'contentbuilderng_verify' => ['paypal', 'passthrough'],
            'contentbuilderng_themes' => ['khepri', 'blank', 'thoth', 'dark'],
            'system' => ['contentbuilderng_system'],
            'contentbuilderng_submit' => ['submit_sample'],
            'contentbuilderng_listaction' => ['trash', 'untrash'],
            'content' => ['contentbuilderng_verify', 'contentbuilderng_permission_observer', 'contentbuilderng_image_scale', 'contentbuilderng_download', 'contentbuilderng_rating', 'contentbuilderng_cbstats', 'contentbuilderng_cblist'],
        ];
    }

    private function migrateRenamedPlugin(string $folder, string $oldElement, string $newElement): void
    {
        $db = $this->db();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['extension_id', 'element', 'enabled', 'access', 'ordering', 'params']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
            ->whereIn($db->quoteName('element'), [$oldElement, $newElement], ParameterType::STRING);

        try {
            $db->setQuery($query);
            $rows = $db->loadAssocList('element') ?: [];
        } catch (\Throwable $e) {
            $this->log("[WARNING] Failed reading {$folder}/{$oldElement} migration state: " . $e->getMessage(), Log::WARNING);
            return;
        }

        if (!isset($rows[$oldElement], $rows[$newElement])) {
            return;
        }

        $old = $rows[$oldElement];
        $oldId = (int) $old['extension_id'];
        $newId = (int) $rows[$newElement]['extension_id'];

        if (!isset($this->installedPluginConfiguration[$folder . '/' . $newElement])) {
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = ' . (int) $old['enabled'])
                ->set($db->quoteName('access') . ' = ' . (int) $old['access'])
                ->set($db->quoteName('ordering') . ' = ' . (int) $old['ordering'])
                ->set($db->quoteName('params') . ' = ' . $db->quote((string) $old['params']))
                ->where($db->quoteName('extension_id') . ' = ' . $newId);
            $db->setQuery($query);
            $db->execute();
        }

        // Keep historical files and parameters without running destructive uninstall hooks.
        $db->setQuery($db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 0')
            ->where($db->quoteName('extension_id') . ' = ' . $oldId));
        $db->execute();
        $this->log("[OK] Historical {$folder}/{$oldElement} disabled; files and parameters preserved.");
        $this->purgeCaches('migrateRenamedPlugin');
    }

    private function installPluginFromPath(string $path): bool
    {
        if ($this->getPluginManifestPath($path) === null) {
            return false;
        }

        $installer = new Installer();
        $installer->setDatabase($this->db());

        return (bool) $installer->install($path);
    }

    private function getPluginManifestVersion(string $path): ?string
    {
        $manifestPath = $this->getPluginManifestPath($path);

        if ($manifestPath === null) {
            return null;
        }

        try {
            $xml = simplexml_load_file($manifestPath);

            if (!$xml || $xml->getName() !== 'extension') {
                return null;
            }

            $version = isset($xml->version) ? trim((string) $xml->version) : '';
            if ($version !== '') {
                return $version;
            }

            $attribute = isset($xml['version']) ? trim((string) $xml['version']) : '';
            if ($attribute !== '') {
                return $attribute;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function getPluginManifestPath(string $path): ?string
    {
        $files = glob(rtrim($path, '/') . '/*.xml') ?: [];

        foreach ($files as $file) {
            try {
                $xml = simplexml_load_file($file);

                if ($xml && $xml->getName() === 'extension') {
                    return $file;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function disableLegacySystemPluginFirst(string $context = 'update'): int
    {
        $db = $this->db();

        try {
            $query = $db->getQuery(true)
                ->select($db->quoteName(['extension_id', 'enabled']))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('contentbuilder_system'));

            $db->setQuery($query);
            $rows = $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            $this->log("[WARNING] Failed to detect legacy system plugin during {$context}: " . $e->getMessage(), Log::WARNING);
            return 0;
        }

        if ($rows === []) {
            return 0;
        }

        $ids = [];
        $alreadyDisabled = 0;

        foreach ($rows as $row) {
            $id = (int) ($row['extension_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
            if ((int) ($row['enabled'] ?? 0) === 0) {
                $alreadyDisabled++;
            }
        }

        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return 0;
        }

        try {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 0')
                    ->where($db->quoteName('extension_id') . ' IN (' . implode(',', $ids) . ')')
            );
            $db->execute();
        } catch (\Throwable $e) {
            $this->log("[WARNING] Failed disabling legacy system plugin during {$context}: " . $e->getMessage(), Log::WARNING);
            return 0;
        }

        $disabledNow = max(0, count($ids) - $alreadyDisabled);
        $this->log("[OK] Legacy plugin disabled first: system/contentbuilder_system ({$disabledNow} newly disabled, " . count($ids) . " total) during {$context}.");
        $this->purgeCaches($context . ':disableLegacySystemPluginFirst');

        return count($ids);
    }

    private function getLegacyContentbuilderPlugins(): array
    {
        $db = $this->db();
        $likeLegacy = $db->quote('contentbuilder%');
        $likeNg = $db->quote('contentbuilderng%');
        $folderCondition = $db->quoteName('folder') . ' LIKE ' . $likeLegacy . ' AND ' . $db->quoteName('folder') . ' NOT LIKE ' . $likeNg;
        $elementCondition = $db->quoteName('element') . ' LIKE ' . $likeLegacy . ' AND ' . $db->quoteName('element') . ' NOT LIKE ' . $likeNg;

        $query = $db->getQuery(true)
            ->select($db->quoteName(['extension_id', 'folder', 'element', 'enabled']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where("(($folderCondition) OR ($elementCondition))");

        try {
            $db->setQuery($query);
            return $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            $this->log('[WARNING] Failed to detect legacy ContentBuilder plugins: ' . $e->getMessage(), Log::WARNING);
            return [];
        }
    }

    private function disableLegacyContentbuilderPlugins(string $context = 'update', bool $excludeSystemPlugin = false): int
    {
        $db = $this->db();
        $rows = $this->getLegacyContentbuilderPlugins();

        if ($rows === []) {
            return 0;
        }

        $ids = [];
        $alreadyDisabled = 0;

        foreach ($rows as $row) {
            $folder = strtolower((string) ($row['folder'] ?? ''));
            $element = strtolower((string) ($row['element'] ?? ''));

            if (!$this->isManagedPlugin($this->canonicalizePluginFolder($folder), $this->canonicalizePluginElement($element))) {
                continue;
            }

            if ($excludeSystemPlugin && $folder === 'system' && $element === 'contentbuilder_system') {
                continue;
            }

            $id = (int) ($row['extension_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
            if ((int) ($row['enabled'] ?? 0) === 0) {
                $alreadyDisabled++;
            }
        }

        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return 0;
        }

        try {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 0')
                    ->where($db->quoteName('extension_id') . ' IN (' . implode(',', $ids) . ')')
            );
            $db->execute();
        } catch (\Throwable $e) {
            $this->log('[WARNING] Failed disabling legacy ContentBuilder plugins: ' . $e->getMessage(), Log::WARNING);
            return 0;
        }

        $disabledNow = max(0, count($ids) - $alreadyDisabled);
        $this->log("[OK] Legacy ContentBuilder plugins disabled ({$disabledNow} newly disabled, " . count($ids) . " total) during {$context}.");

        return count($ids);
    }

    private function canonicalizePluginFolder(string $folder): string
    {
        $folder = strtolower(trim($folder));
        if ($folder === '') {
            return $folder;
        }

        if ($folder === 'contentbuilder_themes_ng' || $folder === 'contentbuilder_themes') {
            return 'contentbuilderng_themes';
        }

        if (str_starts_with($folder, 'contentbuilder_ng_')) {
            return 'contentbuilderng_' . substr($folder, strlen('contentbuilder_ng_'));
        }

        if (str_starts_with($folder, 'contentbuilder_')) {
            return 'contentbuilderng_' . substr($folder, strlen('contentbuilder_'));
        }

        return $folder;
    }

    private function canonicalizePluginElement(string $element): string
    {
        $element = strtolower(trim($element));
        if ($element === '') {
            return $element;
        }

        if (str_starts_with($element, 'contentbuilder_ng_')) {
            return 'contentbuilderng_' . substr($element, strlen('contentbuilder_ng_'));
        }

        if (str_starts_with($element, 'contentbuilder_')) {
            return 'contentbuilderng_' . substr($element, strlen('contentbuilder_'));
        }

        return $element;
    }

    private function addUpdateHighlight(string $message): void
    {
        ($this->updateHighlighter)($message);
    }

    private function db(): DatabaseInterface
    {
        return ($this->dbProvider)();
    }

    private function log(string $message, int $priority = Log::INFO): void
    {
        ($this->logger)($message, $priority);
    }

    private function safe(callable $callback, mixed $fallback = null): mixed
    {
        return ($this->safeRunner)($callback, $fallback);
    }

    private function purgeCaches(string $context): void
    {
        ($this->cachePurger)($context);
    }
}
