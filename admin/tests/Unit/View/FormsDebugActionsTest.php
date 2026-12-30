<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormsDebugActionsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = \dirname(__DIR__, 4);
    }

    public function testDebugColumnIsRenderedBeforePublishedColumn(): void
    {
        $template = $this->read('admin/tmpl/forms/default.php');
        $debugHeading = "'COM_CONTENTBUILDERNG_DEBUG_MODE', 'a.debug_mode'";
        $publishedHeading = "'COM_CONTENTBUILDERNG_PUBLISHED', 'a.published'";

        $debugPosition = \strpos($template, $debugHeading);
        $publishedPosition = \strpos($template, $publishedHeading);

        self::assertNotFalse($debugPosition);
        self::assertNotFalse($publishedPosition);
        self::assertLessThan($publishedPosition, $debugPosition);
        self::assertStringContainsString(
            "ContentbuilderngHelper::listDebug('forms', \$row, \$i)",
            $template
        );
        self::assertStringContainsString('<td colspan="12">', $template);
    }

    public function testDebugStateToggleUsesDedicatedListTasks(): void
    {
        $helper = $this->read('admin/src/Helper/ContentbuilderngHelper.php');

        self::assertStringContainsString('public static function listDebug(', $helper);
        self::assertStringContainsString("'debug_on'", $helper);
        self::assertStringContainsString("'debug_off'", $helper);
        self::assertStringContainsString("'COM_CONTENTBUILDERNG_DEBUG_ON'", $helper);
        self::assertStringContainsString("'COM_CONTENTBUILDERNG_DEBUG_OFF'", $helper);
        self::assertStringContainsString(
            "str_replace('icon-publish', 'fa-solid fa-bug text-success', \$toggle)",
            $helper
        );
    }

    public function testEditViewMarksEnabledDebugStateWithADangerPill(): void
    {
        $layout = $this->read('admin/tmpl/form/edit.php');
        $script = $this->read('media/js/form-edit-*.js');
        $style = $this->read('media/css/form-edit.css');

        // An enabled debug mode must not read like the disabled one at a glance,
        // so the active toggle gets the danger pill rather than a tinted icon.
        self::assertStringContainsString(
            "str_replace('icon-publish', 'fa-solid fa-bug', \$debugToggleHtml)",
            $layout
        );
        self::assertStringContainsString('cb-debug-toggle is-active', $layout);
        self::assertStringContainsString('.cb-debug-toggle.is-active{', $style);
        self::assertStringContainsString(
            "enabled && useDebugIcon ? 'fa-bug'",
            $script
        );
        self::assertStringContainsString(
            "task === 'form.debug_on' || task === 'form.debug_off'",
            $script
        );
    }

    public function testEditViewAppliesInitialDebugTabStateAfterDomIsReady(): void
    {
        $script = $this->read('media/js/form-edit-*.js');

        self::assertStringContainsString(
            "document.addEventListener('DOMContentLoaded', function() {\n    cbToggleDebugTab(cbDebugModeEnabled);\n});",
            $script
        );
        self::assertStringNotContainsString(
            "if (!cbDebugModeEnabled) {\n    cbToggleDebugTab(false);\n}",
            $script
        );
    }

    public function testToolbarAndControllerExposeBulkDebugActions(): void
    {
        $view = $this->read('admin/src/View/Forms/HtmlView.php');
        $controller = $this->read('admin/src/Controller/FormsController.php');

        self::assertStringContainsString("->task('forms.debug_on')", $view);
        self::assertStringContainsString("->task('forms.debug_off')", $view);
        self::assertStringContainsString('public function debug_on(): void', $controller);
        self::assertStringContainsString('public function debug_off(): void', $controller);
        self::assertStringContainsString("->set(\$db->quoteName('debug_mode') . ' = ' . \$state)", $controller);
        self::assertStringContainsString(
            "->whereIn(\$db->quoteName('id'), \$cid, ParameterType::INTEGER)",
            $controller
        );
    }

    public function testDebugModeIsAnAllowedFormsOrderingField(): void
    {
        $model = $this->read('admin/src/Model/FormsModel.php');

        self::assertGreaterThanOrEqual(2, \substr_count($model, "'a.debug_mode'"));
    }

    public function testFormAuditRepairTasksHaveControllerHandlers(): void
    {
        $layout = $this->read('admin/layouts/form/audit_tab.php');
        $controller = $this->read('admin/src/Controller/FormController.php');
        $tasks = [
            'form.repairThemePlugin' => 'repairThemePlugin',
            'form.repairEditableTemplate' => 'repairEditableTemplate',
            'form.repairDetailsTemplate' => 'repairDetailsTemplate',
            'form.repairTemplates' => 'repairTemplates',
            'form.repairEditableFieldItem' => 'repairEditableFieldItem',
        ];

        foreach ($tasks as $task => $method) {
            self::assertStringContainsString("'task' => '{$task}'", $layout, $task);
            self::assertStringContainsString("public function {$method}(): void", $controller, $method);
        }
    }

    #[DataProvider('languageProvider')]
    public function testBulkDebugTranslationsAreComplete(string $language): void
    {
        $translations = $this->parseIni(
            'admin/language/' . $language . '/com_contentbuilderng.ini'
        );

        foreach ([
            'COM_CONTENTBUILDERNG_DEBUG_ON',
            'COM_CONTENTBUILDERNG_DEBUG_OFF',
            'COM_CONTENTBUILDERNG_N_ITEMS_DEBUG_ON',
            'COM_CONTENTBUILDERNG_N_ITEMS_DEBUG_ON_1',
            'COM_CONTENTBUILDERNG_N_ITEMS_DEBUG_OFF',
            'COM_CONTENTBUILDERNG_N_ITEMS_DEBUG_OFF_1',
        ] as $key) {
            self::assertArrayHasKey($key, $translations, $language . ': ' . $key);
            self::assertNotSame('', $translations[$key], $language . ': ' . $key);
        }
    }

    public static function languageProvider(): array
    {
        return [
            'English' => ['en-GB'],
            'French' => ['fr-FR'],
            'German' => ['de-DE'],
        ];
    }

    private function read(string $relativePath): string
    {
        $paths = \glob($this->root . '/' . $relativePath) ?: [];
        self::assertNotSame([], $paths, 'Unable to read ' . $relativePath);
        $contents = \implode("\n", \array_map('file_get_contents', $paths));

        return str_replace("\r\n", "\n", $contents);
    }

    /**
     * @return array<string,string>
     */
    private function parseIni(string $relativePath): array
    {
        $translations = \parse_ini_file($this->root . '/' . $relativePath);
        self::assertIsArray($translations, 'Unable to parse ' . $relativePath);

        return $translations;
    }
}
