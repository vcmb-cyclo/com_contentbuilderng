<?php

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

/**
 * The About screen replaces the former Actions menu by tiles: each former entry stays reachable,
 * by a button that posts the same task with its token, or by a link.
 */
final class AboutDashboardTilesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = \dirname(__DIR__, 4);
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($this->root . '/' . $path);
    }

    public function testActionsMenuIsReplacedByTiles(): void
    {
        $view = $this->read('admin/src/View/About/HtmlView.php');

        self::assertStringNotContainsString('dropdownButton', $view);
        self::assertStringNotContainsString('COM_CONTENTBUILDERNG_TOOLBAR_ACTIONS', $view);
        self::assertStringNotContainsString('about_show_log', $view);
    }

    /** @return array<string, array{string, string}> */
    public static function formerActions(): array
    {
        return [
            'audit' => ['about.runAudit', 'COM_CONTENTBUILDERNG_ABOUT_RUN_AUDIT'],
            'log' => ['about.showLog', 'COM_CONTENTBUILDERNG_ABOUT_SHOW_LOG'],
            'export' => ['configtransfer.export', 'COM_CONTENTBUILDERNG_ABOUT_EXPORT_CONFIGURATION'],
            'import' => ['configtransfer.import', 'COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formerActions')]
    public function testFormerActionIsATileButtonWithItsToken(string $task, string $label): void
    {
        $tools = $this->read('admin/tmpl/about/tools.php');

        self::assertStringContainsString("'task' => '" . $task . "'", $tools);
        self::assertStringContainsString("'title' => '" . $label . "'", $tools);
        // The button submits a small form of its own, which carries the token.
        self::assertStringContainsString('type="submit" form="', $tools);
        self::assertStringContainsString('&task=\' . $tile[\'task\']', $tools);
        self::assertStringContainsString("HTMLHelper::_('form.token')", $tools);
    }

    public function testTitlesetsAndExtensionsStayReachable(): void
    {
        $tools = $this->read('admin/tmpl/about/tools.php');

        self::assertStringContainsString('view=titlesets', $tools);
        self::assertStringContainsString('view=about&layout=extensions', $tools);
        self::assertStringContainsString('view=about&layout=libraries', $tools);
    }

    public function testAdminTilesAreOnlyOfferedToAdministrators(): void
    {
        $tools = $this->read('admin/tmpl/about/tools.php');
        $controller = $this->read('admin/src/Controller/AboutController.php');

        self::assertStringContainsString("authorise('core.admin', 'com_contentbuilderng')", $tools);
        // The controllers still refuse anyone else.
        self::assertGreaterThanOrEqual(2, substr_count($controller, "authorise('core.admin', 'com_contentbuilderng')"));
    }

    public function testLogScreenIsALayoutOfItsOwn(): void
    {
        $controller = $this->read('admin/src/Controller/AboutController.php');
        $view = $this->read('admin/src/View/About/HtmlView.php');

        self::assertStringContainsString('view=about&layout=log', $controller);
        self::assertStringContainsString("\$layout === 'log'", $view);
        self::assertFileExists($this->root . '/admin/tmpl/about/log.php');
        self::assertFileExists($this->root . '/admin/tmpl/about/libraries.php');
    }

    public function testNewStringsExistInEveryLanguage(): void
    {
        foreach (['en-GB', 'fr-FR', 'de-DE'] as $language) {
            $ini = $this->read('admin/language/' . $language . '/com_contentbuilderng.ini');

            foreach (['ABOUT_TOOLS_MAINTENANCE_TITLE', 'ABOUT_TILE_AUDIT_DESC', 'ABOUT_LIBRARIES_TITLE', 'LIBRARY_USE_NEEDED'] as $key) {
                self::assertStringContainsString("\nCOM_CONTENTBUILDERNG_" . $key . '="', $ini, $language . ' ' . $key);
            }
        }
    }
}
