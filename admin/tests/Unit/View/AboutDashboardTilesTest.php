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
        $view = $this->read('admin/src/View/Dashboard/HtmlView.php');

        self::assertStringNotContainsString('dropdownButton', $view);
        self::assertStringNotContainsString('COM_CONTENTBUILDERNG_TOOLBAR_ACTIONS', $view);
        self::assertStringNotContainsString('about_show_log', $view);
    }

    /** @return array<string, array{string, string}> */
    public static function formerActions(): array
    {
        return [
            'audit' => ['dashboard.runAudit', 'COM_CONTENTBUILDERNG_ABOUT_RUN_AUDIT'],
            'log' => ['dashboard.showLog', 'COM_CONTENTBUILDERNG_ABOUT_SHOW_LOG'],
            'export' => ['configtransfer.export', 'COM_CONTENTBUILDERNG_ABOUT_EXPORT_CONFIGURATION'],
            'import' => ['configtransfer.import', 'COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formerActions')]
    public function testFormerActionIsATileButtonWithItsToken(string $task, string $label): void
    {
        $tools = $this->read('admin/tmpl/dashboard/tools.php');

        self::assertStringContainsString("'task' => '" . $task . "'", $tools);
        self::assertStringContainsString("'title' => '" . $label . "'", $tools);
        // The button submits a small form of its own, which carries the token.
        self::assertStringContainsString('type="submit" form="', $tools);
        self::assertStringContainsString('&task=\' . $tile[\'task\']', $tools);
        self::assertStringContainsString("HTMLHelper::_('form.token')", $tools);
    }

    public function testTitlesetsAndExtensionsStayReachable(): void
    {
        $tools = $this->read('admin/tmpl/dashboard/tools.php');

        self::assertStringContainsString('view=titlesets', $tools);
        self::assertStringContainsString('view=dashboard&layout=libraries', $tools);
        // Extensions is a button of the title bar, not a tile.
        self::assertStringNotContainsString('view=dashboard&layout=extensions', $tools);
        self::assertStringContainsString("linkButton('about_extensions')", $this->read('admin/src/View/Dashboard/HtmlView.php'));
    }

    public function testAdminTilesAreOnlyOfferedToAdministrators(): void
    {
        $tools = $this->read('admin/tmpl/dashboard/tools.php');
        $controller = $this->read('admin/src/Controller/DashboardController.php');

        self::assertStringContainsString("authorise('core.admin', 'com_contentbuilderng')", $tools);
        // The controllers still refuse anyone else.
        self::assertGreaterThanOrEqual(2, substr_count($controller, "authorise('core.admin', 'com_contentbuilderng')"));
    }

    public function testLogScreenIsALayoutOfItsOwn(): void
    {
        $controller = $this->read('admin/src/Controller/DashboardController.php');
        $view = $this->read('admin/src/View/Dashboard/HtmlView.php');

        self::assertStringContainsString('view=dashboard&layout=log', $controller);
        self::assertStringContainsString("\$layout === 'log'", $view);
        self::assertFileExists($this->root . '/admin/tmpl/dashboard/log.php');
        self::assertFileExists($this->root . '/admin/tmpl/dashboard/libraries.php');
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

    public function testSubScreensReachedFromAboutAreNamedInTheBreadcrumb(): void
    {
        $root = \dirname(__DIR__, 4);
        $about = (string) \file_get_contents($root . '/admin/src/View/Dashboard/HtmlView.php');
        $titlesets = (string) \file_get_contents($root . '/admin/src/View/Titlesets/HtmlView.php');
        $titleset = (string) \file_get_contents($root . '/admin/src/View/Titleset/HtmlView.php');

        foreach (['COM_CONTENTBUILDERNG_ABOUT_LIBRARIES_TITLE', 'COM_CONTENTBUILDERNG_ABOUT_SHOW_LOG', 'COM_CONTENTBUILDERNG_ABOUT_TRASH_TITLE', 'COM_CONTENTBUILDERNG_ABOUT_EXTENSIONS'] as $key) {
            self::assertStringContainsString("'" . $key . "'", $about);
        }

        self::assertStringContainsString("['libraries', 'audit', 'log', 'trash', 'extensions', 'statistics', 'mcp']", $about);
        self::assertStringContainsString("'index.php?option=com_contentbuilderng&view=dashboard') . ' › ' . Text::_('COM_CONTENTBUILDERNG_TITLESETS_TITLE')", $titlesets);
        self::assertStringContainsString("'index.php?option=com_contentbuilderng&view=dashboard') . ' › ' . Text::_(\$isProvided", $titleset);
    }

    public function testTrashTileListsTrashedGeneratedArticlesForAdministratorsOnly(): void
    {
        $tools = $this->read('admin/tmpl/dashboard/tools.php');
        $view = $this->read('admin/src/View/Dashboard/HtmlView.php');
        $service = $this->read('admin/src/Service/TrashInventoryService.php');
        $template = $this->read('admin/tmpl/dashboard/trash.php');

        // The tile sits among the administrator tiles and opens the trash layout.
        self::assertStringContainsString("'id' => 'cb-tools-trash'", $tools);
        self::assertStringContainsString('view=dashboard&layout=trash', $tools);
        self::assertStringContainsString('$this->trashedTotal', $tools);
        // The view loads the inventory for administrators and refuses the layout to others.
        self::assertStringContainsString("authorise('core.admin', 'com_contentbuilderng')", $view);
        self::assertStringContainsString('TrashInventoryService', $view);
        self::assertStringContainsString("throw new \\RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403)", $view);
        // The inventory joins the generated articles on the trashed state of Joomla.
        self::assertStringContainsString('#__contentbuilderng_articles', $service);
        self::assertStringContainsString('TRASHED = -2', $service);
        self::assertStringContainsString('filter[published]=-2', $template);
    }

    /** @return array<string, array{string}> */
    public static function trashTasks(): array
    {
        return ['restore' => ['restoreTrash'], 'delete' => ['deleteTrash'], 'empty' => ['emptyTrash']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('trashTasks')]
    public function testTrashActionIsAButtonWithTokenAndRights(string $task): void
    {
        $controller = $this->read('admin/src/Controller/DashboardController.php');
        $template = $this->read('admin/tmpl/dashboard/trash.php');

        self::assertStringContainsString('public function ' . $task . '(): void', $controller);
        self::assertStringContainsString("'" . $task . "'", $template);
        self::assertStringContainsString("HTMLHelper::_('form.token')", $template);
    }

    public function testTrashFormActionIsNotEscapedTwice(): void
    {
        $template = $this->read('admin/tmpl/dashboard/trash.php');

        // Route::_() escapes the address by default; escaping it again would turn "&" into "&amp;amp;"
        // and the task would never reach the controller.
        self::assertStringContainsString("'index.php?option=com_contentbuilderng&task=dashboard.' . \$task, false)", $template);
    }

    public function testTrashActionsCheckTokenRightsAndOnlyTouchTrashedArticles(): void
    {
        $controller = $this->read('admin/src/Controller/DashboardController.php');
        $start = (int) strpos($controller, 'private function applyToTrash');
        $body = substr($controller, $start, 3600);

        self::assertStringContainsString('$this->checkToken();', $body);
        self::assertStringContainsString('getAuthorizedApplication()', $body);
        // Identifiers from the request are narrowed to the articles of the trash before any action.
        self::assertStringContainsString('onlyTrashed(', $body);
        // The Joomla article model does the work, and checks the rights on each article.
        self::assertStringContainsString("createModel('Article', 'Administrator'", $body);
        self::assertStringContainsString('->publish($ids, 0)', $body);
        self::assertStringContainsString('->delete($ids)', $body);
    }
}
