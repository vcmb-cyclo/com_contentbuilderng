<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

/**
 * The Extensions screen follows the one of BreezingForms NG: the Status icon
 * switches a plugin on or off without reloading the page, and the version is
 * shown as a badge.
 */
final class DashboardExtensionsStateTest extends TestCase
{
    private function read(string $path): string
    {
        $content = \file_get_contents(\dirname(__DIR__, 4) . '/' . $path);
        self::assertIsString($content);

        return $content;
    }

    public function testStatusIconIsAButtonForUsersWhoMayChangePlugins(): void
    {
        $template = $this->read('admin/tmpl/dashboard/extensions.php');

        self::assertStringContainsString('$this->canEditPluginState && $pluginId > 0', $template);
        self::assertStringContainsString('class="tbody-icon js-cb-plugin-state', $template);
        self::assertStringContainsString('data-plugin-id="<?php echo htmlspecialchars((string) $pluginId, ENT_QUOTES, \'UTF-8\'); ?>"', $template);
        self::assertStringContainsString('aria-pressed=', $template);
    }

    public function testVersionIsABadgeOrOpensTheJoomlaChangelog(): void
    {
        $template = $this->read('admin/tmpl/dashboard/extensions.php');

        self::assertStringContainsString('<span class="badge bg-info">', $template);
        self::assertStringContainsString('task=manage.loadChangelogRaw', $template);
        self::assertStringContainsString('data-joomla-dialog=', $template);
    }

    public function testStateTaskChecksTokenRightsAndThePluginList(): void
    {
        $controller = $this->read('admin/src/Controller/DashboardController.php');
        $start = \strpos($controller, 'public function setPluginState(): void');
        self::assertIsInt($start);
        $task = \substr($controller, $start, 2500);

        self::assertStringContainsString("checkToken('post', false)", $task);
        self::assertStringContainsString("authorise('core.edit.state', 'com_plugins')", $task);
        self::assertStringContainsString('PluginInventoryHelper::isListedPlugin(', $task);
        self::assertStringContainsString("bootComponent('com_plugins')", $task);
    }

    public function testScreenAndTaskShareThePluginFilter(): void
    {
        $view = $this->read('admin/src/View/Dashboard/HtmlView.php');

        self::assertStringContainsString('->where(PluginInventoryHelper::condition($db))', $view);
        self::assertStringContainsString("useScript('com_contentbuilderng.dashboard-extensions')", $view);
    }

    public function testScriptIsRegisteredAsAModule(): void
    {
        $assets = \json_decode($this->read('media/joomla.asset.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($assets);
        $script = null;

        foreach ($assets['assets'] as $asset) {
            if ($asset['name'] === 'com_contentbuilderng.dashboard-extensions') {
                $script = $asset;
            }
        }

        self::assertIsArray($script);
        self::assertSame('module', $script['attributes']['type'] ?? null);
        self::assertFileExists(\dirname(__DIR__, 4) . '/media/js/dashboard-extensions.js');
    }
}
