<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

final class StorageWizardLayoutTest extends TestCase
{
    public function testWizardOpensOnTheStorageStepWithoutAWelcomePage(): void
    {
        $root = \dirname(__DIR__, 4);
        $template = \file_get_contents($root . '/admin/tmpl/storagewizard/default.php');
        $controller = \file_get_contents($root . '/admin/src/Controller/StoragewizardController.php');
        $service = \file_get_contents($root . '/admin/src/Service/StorageWizardService.php');
        self::assertIsString($template);
        self::assertIsString($controller);
        self::assertIsString($service);

        self::assertStringNotContainsString('WIZARD_WELCOME', $template);
        self::assertStringNotContainsString('storagewizard.begin', $template);
        self::assertStringNotContainsString('function begin()', $controller);
        self::assertStringNotContainsString("'started'", $service);
    }

    public function testViewIsCreatedAutomaticallyOnceTheStorageHasFields(): void
    {
        $root = \dirname(__DIR__, 4);
        $template = \file_get_contents($root . '/admin/tmpl/storagewizard/default.php');
        $controller = \file_get_contents($root . '/admin/src/Controller/StoragewizardController.php');
        self::assertIsString($template);
        self::assertIsString($controller);

        // No separate "Form" step: confirming the fields creates the view,
        // and a storage that already has fields skips the Fields step.
        self::assertStringNotContainsString('STEP_FORM', $template);
        self::assertStringNotContainsString('function createForm()', $controller);
        self::assertStringNotContainsString('function confirmForm()', $controller);
        self::assertMatchesRegularExpression('/function confirmFields\(\).*?\$this->provisionView\(\$state\);/s', $controller);
        self::assertMatchesRegularExpression('/function continueWithStorage\(.*?countUserFields\(.*?\$this->provisionView\(\$state\);/s', $controller);
        self::assertStringContainsString("Joomla.submitbutton('storagewizard.confirmFields')", $template);
        self::assertStringContainsString('COM_CONTENTBUILDERNG_WIZARD_CREATE_VIEW', $template);
    }

    public function testWizardKeepsSpreadsheetImportAvailableFromTheFieldsStep(): void
    {
        $template = \file_get_contents(\dirname(__DIR__, 4) . '/admin/tmpl/storagewizard/default.php');
        $model = \file_get_contents(\dirname(__DIR__, 4) . '/admin/src/Model/StorageModel.php');
        $layout = \file_get_contents(\dirname(__DIR__, 4) . '/admin/layouts/storage/information_tab.php');

        self::assertIsString($template);
        self::assertIsString($model);
        self::assertIsString($layout);
        self::assertStringContainsString('tabStartOffset=tab1&csv_import=1', $template);
        self::assertStringContainsString("\$supportedExtensions = ['csv', 'xlsx', 'xls'];", $model);
        self::assertStringContainsString('accept=".csv,.xlsx,.xls', $layout);
    }

    public function testExistingTablePickerWarnsOnlyWhenColumnsAreMissing(): void
    {
        $root = \dirname(__DIR__, 4);
        $wizard = \file_get_contents($root . '/admin/tmpl/storagewizard/default.php');
        $infoTab = \file_get_contents($root . '/admin/layouts/storage/information_tab.php');
        $adminUi = \file_get_contents($root . '/media/js/admin-ui.js');
        $controller = \file_get_contents($root . '/admin/src/Controller/StorageController.php');

        self::assertIsString($wizard);
        self::assertIsString($infoTab);
        self::assertIsString($adminUi);
        self::assertIsString($controller);

        // Both existing-table pickers route through the shared guard instead of
        // an unconditional alert().
        self::assertStringContainsString('ContentBuilderNgAdmin.warnBeforeExistingTable', $wizard);
        self::assertStringContainsString('ContentBuilderNgAdmin.warnBeforeExistingTable', $infoTab);
        self::assertStringNotContainsString("alert(selectedMode === '2'", $wizard);
        self::assertStringNotContainsString("alert(selectedMode === '2'", $infoTab);

        // The guard asks the server which system columns are missing.
        self::assertStringContainsString('warnBeforeExistingTable', $adminUi);
        self::assertStringContainsString('storage.checkExistingTableColumns', $adminUi);
        self::assertStringContainsString('function checkExistingTableColumns()', $controller);
    }

    public function testEveryWizardScreenHeadingHasTheAssistantIcon(): void
    {
        $template = \file_get_contents(\dirname(__DIR__, 4) . '/admin/tmpl/storagewizard/default.php');
        self::assertIsString($template);

        preg_match_all('/<h2 class="h5">/', $template, $headings);
        preg_match_all('/<h2 class="h5"><span class="fa-solid fa-wand-magic-sparkles me-2" aria-hidden="true"><\/span>/', $template, $iconHeadings);

        self::assertCount(count($headings[0]), $iconHeadings[0]);
    }

    public function testStorageStepIsASingleScreenWithThreeChoices(): void
    {
        $root = \dirname(__DIR__, 4);
        $template = \file_get_contents($root . '/admin/tmpl/storagewizard/default.php');
        $controller = \file_get_contents($root . '/admin/src/Controller/StoragewizardController.php');

        self::assertIsString($template);
        self::assertIsString($controller);

        self::assertStringContainsString("Joomla.submitbutton('storagewizard.saveStorage')", $template);
        self::assertStringContainsString('SOURCE_EXISTING_TABLE', $template);
        self::assertStringContainsString('SOURCE_RESUME', $template);
        // The former multi-screen sub-steps and the nested "how to create the
        // fields" choice are gone: both methods are offered on the Fields step.
        foreach (['chooseStorageMode', 'chooseCreationMode', 'chooseInitializationMode', 'saveStorageDetails', 'backSubstep', 'fields_mode'] as $removed) {
            self::assertStringNotContainsString($removed, $controller);
            self::assertStringNotContainsString($removed, $template);
        }
        // Hidden option fields are never "required": validation is server-side.
        self::assertStringNotContainsString(' required', $template);
    }

    public function testReusedViewIsNotAnnouncedAsCreated(): void
    {
        $controller = \file_get_contents(\dirname(__DIR__, 4) . '/admin/src/Controller/StoragewizardController.php');
        self::assertIsString($controller);

        // The existing view is looked up before provisioning, so a resumed
        // storage that already has one gets the "reused" message.
        self::assertMatchesRegularExpression(
            '/findExistingFormId\(\$storageId\) > 0;.*resolveOrCreateFormId\(.*WIZARD_VIEW_REUSED/s',
            $controller
        );
    }

    public function testStorageScreenKeepsWizardContextOnApply(): void
    {
        $controller = \file_get_contents(\dirname(__DIR__, 4) . '/admin/src/Controller/StorageController.php');
        self::assertIsString($controller);

        $start = \strpos($controller, 'function getRedirectToItemAppend');
        self::assertIsInt($start);
        self::assertStringContainsString("\$append .= '&wizard=1';", \substr($controller, $start));
    }

    public function testWizardIgnoresSystemFieldsWhenCountingFields(): void
    {
        $service = \file_get_contents(\dirname(__DIR__, 4) . '/admin/src/Service/StorageWizardService.php');
        self::assertIsString($service);

        self::assertStringContainsString('StorageModel::SYSTEM_FIELD_NAMES', $service);
    }

    public function testStorageScreenReloadAfterAjaxFieldAddKeepsWizardContext(): void
    {
        $template = \file_get_contents(\dirname(__DIR__, 4) . '/admin/tmpl/storage/default.php');
        self::assertIsString($template);

        self::assertMatchesRegularExpression('/const cbStorageEditUrl = .*wizardReturnUrl.*&wizard=1/', $template);
    }
}
