<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use CB\Component\Contentbuilderng\Administrator\Service\PluginInstallerService;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

require_once \dirname(__DIR__, 3) . '/src/Service/PluginInstallerService.php';

final class PluginInstallerServiceTest extends TestCase
{
    private string $source;

    protected function setUp(): void
    {
        $path = \dirname(__DIR__, 4)
            . '/admin/src/Service/PluginInstallerService.php';
        $source = \file_get_contents($path);
        self::assertIsString($source);
        $this->source = $source;
    }

    private function service(PluginInstallerFakeDatabase $db): PluginInstallerService
    {
        return new PluginInstallerService(
            static fn(): DatabaseInterface => $db,
            static function (): void {},
            static fn(callable $callback, mixed $fallback = null): mixed => $callback(),
            static function (): void {},
            static function (): void {},
        );
    }

    public function testFreshInstallationEnablesTheSeventeenShippedPlugins(): void
    {
        $db = new PluginInstallerFakeDatabase();
        $service = $this->service($db);
        $service->captureInstalledPluginConfiguration();
        $service->activatePlugins();
        self::assertCount(17, $db->updates);
        foreach ($db->updates as $query) {
            self::assertSame(['`enabled` = 1'], $query->sets);
        }
    }

    public function testDisabledPluginConfigurationIsRestoredFromThePreflightSnapshot(): void
    {
        $db = new PluginInstallerFakeDatabase();
        $db->rows = [$this->row('content', 'contentbuilderng_cblist', 0)];
        $service = $this->service($db);
        $service->captureInstalledPluginConfiguration();
        $db->rows[0]['enabled'] = 1;
        $db->rows[0]['params'] = '{}';
        $service->captureInstalledPluginConfiguration();
        $service->activatePlugins();
        $query = $db->forPlugin('contentbuilderng_cblist');
        self::assertContains('`enabled` = 0', $query->sets);
        self::assertContains('`params` = ' . $db->quote('{"custom":"kept"}'), $query->sets);
        self::assertContains('`access` = 3', $query->sets);
        self::assertContains('`ordering` = 8', $query->sets);
        self::assertSame(1, $db->reads);
    }

    public function testThirdPartyPluginsAreNeverUpdatedByActivation(): void
    {
        $db = new PluginInstallerFakeDatabase();
        $db->rows = [$this->row('contentbuilderng_themes', 'custom_theme', 0),
            $this->row('content', 'contentbuilder_custom_plugin', 1)];
        $service = $this->service($db);
        $service->captureInstalledPluginConfiguration();
        $service->activatePlugins();
        self::assertCount(17, $db->updates);
        foreach ($db->updates as $query) {
            self::assertStringNotContainsString('custom_theme', implode(' ', $query->wheres));
            self::assertStringNotContainsString('contentbuilder_custom_plugin', implode(' ', $query->wheres));
        }
    }

    public function testHistoricalStatsConfigurationIsUsedOnlyWhenCanonicalPluginWasAbsent(): void
    {
        $db = new PluginInstallerFakeDatabase();
        $db->rows = [$this->row('content', 'contentbuilderng_stats', 0)];
        $service = $this->service($db);
        $service->captureInstalledPluginConfiguration();
        $service->activatePlugins();
        self::assertContains('`enabled` = 0', $db->forPlugin('contentbuilderng_cbstats')->sets);

        $db->rows[] = $this->row('content', 'contentbuilderng_cbstats', 1);
        $db->updates = [];
        $service = $this->service($db);
        $service->captureInstalledPluginConfiguration();
        $service->activatePlugins();
        self::assertContains('`enabled` = 1', $db->forPlugin('contentbuilderng_cbstats')->sets);
    }

    public function testConflictingDuplicateConfigurationsAbortWithoutWriting(): void
    {
        $db = new PluginInstallerFakeDatabase();
        $db->rows = [$this->row('content', 'contentbuilderng_cblist', 0),
            $this->row('content', 'contentbuilderng_cblist', 1)];
        try {
            $this->service($db)->captureInstalledPluginConfiguration();
            self::fail('Conflicting configurations must require administrator intervention.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Conflicting plugin configurations', $e->getMessage());
        }
        self::assertSame([], $db->updates);
    }

    public function testActivationWithoutSnapshotIsRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->service(new PluginInstallerFakeDatabase())->activatePlugins();
    }

    public function testKnownDisabledHistoricalPluginSeedsItsMissingReplacement(): void
    {
        $db = new PluginInstallerFakeDatabase();
        $db->rows = [$this->row('content', 'contentbuilder_cblist', 0)];
        $service = $this->service($db);
        $service->captureInstalledPluginConfiguration();
        $service->activatePlugins();
        self::assertContains('`enabled` = 0', $db->forPlugin('contentbuilderng_cblist')->sets);
        self::assertContains('`params` = ' . $db->quote('{"custom":"kept"}'), $db->forPlugin('contentbuilderng_cblist')->sets);
    }

    public function testRepeatingConfigurationRestorationUsesTheSameValues(): void
    {
        $db = new PluginInstallerFakeDatabase();
        $db->rows = [$this->row('content', 'contentbuilderng_cblist', 0)];
        $service = $this->service($db);
        $service->captureInstalledPluginConfiguration();
        $service->activatePlugins();
        $first = $db->updates;
        $db->updates = [];
        $service->activatePlugins();
        self::assertEquals($first, $db->updates);
        self::assertSame(1, $db->reads);
    }

    public function testMissingPackagePluginIsRejectedBeforeDatabaseAccess(): void
    {
        $db = new PluginInstallerFakeDatabase();
        try {
            $this->service($db)->validatePluginSources(__DIR__);
            self::fail('An incomplete package must not use installed plugin files.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Required plugin source missing or invalid', $e->getMessage());
        }
        self::assertSame(0, $db->reads);
        self::assertSame([], $db->updates);
    }

    public function testCurrentPackagePluginIdentitiesAreValid(): void
    {
        $this->service(new PluginInstallerFakeDatabase())->validatePluginSources(\dirname(__DIR__, 4));
        $this->addToAssertionCount(1);
    }

    private function row(string $folder, string $element, int $enabled): array
    {
        return ['folder' => $folder, 'element' => $element, 'enabled' => $enabled,
            'params' => '{"custom":"kept"}', 'access' => 3, 'ordering' => 8];
    }

    public function testRetiredPingPluginIsRemovedWithoutRunningItsUninstallHooks(): void
    {
        self::assertStringContainsString(
            "\$element = 'contentbuilderng_ping';",
            $this->source
        );
        self::assertStringContainsString(
            'public function removeRetiredPlugins(): void',
            $this->source
        );
        self::assertStringContainsString(
            "JPATH_PLUGINS . '/' . \$folder . '/' . \$element",
            $this->source
        );
        self::assertStringNotContainsString(
            "uninstall('plugin', \$extensionId",
            $this->source
        );

        $installerSource = file_get_contents(\dirname(__DIR__, 4) . '/script.php');
        self::assertIsString($installerSource);
        self::assertStringContainsString('$this->removeRetiredPlugins();', $installerSource);
    }
}

final class PluginInstallerFakeDatabase implements DatabaseInterface
{
    public array $rows = [];
    public array $updates = [];
    public int $reads = 0;
    private PluginInstallerFakeQuery $query;

    public function getPrefix(): string { return 'test_'; }
    public function getTableColumns(string $table, bool $type = true): array { return []; }
    public function getTableList(): array { return []; }
    public function getQuery(bool $new = false): PluginInstallerFakeQuery { return new PluginInstallerFakeQuery(); }
    public function quoteName(array|string $name, array|string|null $as = null): array|string
    {
        return is_array($name) ? array_map(fn($n) => $this->quoteName($n), $name) : '`' . $name . '`';
    }
    public function quote(mixed $value): string { return "'" . str_replace("'", "''", (string) $value) . "'"; }
    public function setQuery(QueryInterface|string $query): self { $this->query = $query; return $this; }
    public function execute(): void { $this->updates[] = clone $this->query; }
    public function loadAssocList(): array { $this->reads++; return $this->rows; }
    public function forPlugin(string $element): PluginInstallerFakeQuery
    {
        foreach ($this->updates as $query) {
            if (in_array('`element` = ' . $this->quote($element), $query->wheres, true)) {
                return $query;
            }
        }
        throw new \RuntimeException('Plugin was not updated: ' . $element);
    }
}

final class PluginInstallerFakeQuery implements QueryInterface
{
    public array $sets = [];
    public array $wheres = [];
    public function select(mixed $columns): self { return $this; }
    public function from(string $table): self { return $this; }
    public function update(string $table): self { return $this; }
    public function set(string $value): self { $this->sets[] = $value; return $this; }
    public function where(string $value): self { $this->wheres[] = $value; return $this; }
}
