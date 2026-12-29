<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;

/**
 * Regression checks for the points C-03, C-05 and C-11 of docs/security/audit-bfng-2026-12.md.
 */
final class AuditHardeningTest extends TestCase
{
    private static function source(string $relativePath): string
    {
        $source = \file_get_contents(\dirname(__DIR__, 4) . '/' . $relativePath);
        self::assertIsString($source, 'Unable to read ' . $relativePath);

        return $source;
    }

    public function testStoragePublishAndUnpublishCheckTheFormToken(): void
    {
        $source = self::source('admin/src/Controller/StorageController.php');

        self::assertMatchesRegularExpression(
            '/private function storagesPublish\(int \$state, string \$successMsgKey\)\s*\{\s*\$this->checkToken\(\);/',
            $source
        );
    }

    /** @return iterable<string, array{string}> */
    public static function includedTypeFiles(): iterable
    {
        yield 'form support' => ['admin/src/Service/FormSupportService.php'];
        yield 'permission' => ['admin/src/Service/PermissionService.php'];
        yield 'form resolver' => ['admin/src/Service/FormResolverService.php'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('includedTypeFiles')]
    public function testViewTypeIsRestrictedBeforeBuildingAnIncludedPath(string $file): void
    {
        $source = self::source($file);
        $pattern = "preg_match('/^[A-Za-z0-9_]+$/'";

        self::assertStringContainsString($pattern, $source);
    }

    public function testSortDirectionIsLimitedToAscAndDescInTheListState(): void
    {
        $source = self::source('site/src/Model/ListModel.php');

        self::assertStringContainsString('public static function normalizeSortDirection(string $direction): string', $source);
        self::assertStringNotContainsString("strtolower(CastHelper::toString(\$list['direction']))", $source);
        self::assertStringNotContainsString('strtolower((string) $parts[1])', $source);
        self::assertStringContainsString("self::normalizeSortDirection(CastHelper::toString(\$list['direction']))", $source);
        self::assertStringContainsString('self::normalizeSortDirection($parts[1])', $source);
    }

    public function testListFormEscapesTheSortValuesItPrints(): void
    {
        $template = self::source('site/tmpl/list/default.php');

        self::assertStringNotContainsString("value=\"<?php echo \$this->lists['order']; ?>\"", $template);
        self::assertStringNotContainsString("value=\"<?php echo \$this->lists['order_Dir']; ?>\"", $template);
        self::assertStringContainsString("htmlspecialchars((string) \$this->lists['order_Dir'], ENT_QUOTES, 'UTF-8')", $template);
    }

    public function testUploadFolderProtectionNeverDeletesAnExistingHtaccess(): void
    {
        foreach (['admin/src/Model/FormModel.php', 'admin/src/Model/ElementoptionsModel.php'] as $file) {
            $source = self::source($file);

            self::assertDoesNotMatchRegularExpression('/File::delete\([^;]*\.htaccess/', $source, $file);
            self::assertStringNotContainsString("'deny from all'", $source, $file);
            self::assertStringContainsString('PathService::HTACCESS_DENY_ALL', $source, $file);
        }
    }

    public function testUploadFolderGuardDeniesAccessOnApache24AndApache22(): void
    {
        $source = self::source('admin/src/Service/PathService.php');

        self::assertStringContainsString('Require all denied', $source);
        self::assertStringContainsString('Deny from all', $source);
    }

    public function testUploadFolderProtectionIsEnabledByDefaultInTheViewForm(): void
    {
        $form = self::source('admin/forms/form.xml');

        self::assertMatchesRegularExpression('/name="protect_upload_directory" type="checkbox" default="1"/', $form);
    }

    /** @return iterable<string, array{string}> */
    public static function visitorFacingFiles(): iterable
    {
        yield 'edit model' => ['site/src/Model/EditModel.php'];
        yield 'verify model' => ['admin/src/Model/VerifyModel.php'];
        yield 'categories field' => ['site/src/Field/CategoriesField.php'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('visitorFacingFiles')]
    public function testDatabaseErrorsAreLoggedAndNotShownToTheVisitor(string $file): void
    {
        $source = self::source($file);

        self::assertStringNotContainsString("Text::sprintf('COM_USERS_DATABASE_ERROR', \$e->getMessage())", $source, $file);
        self::assertStringNotContainsString("enqueueMessage(\$e->getMessage()", $source, $file);
        self::assertStringContainsString("Text::_('COM_CONTENTBUILDERNG_ERROR_DATABASE_GENERIC')", $source, $file);
        self::assertStringContainsString('Logger::exception($e', $source, $file);
    }

    public function testFrontendDeleteFailuresGoThroughTheSafeErrorMessage(): void
    {
        foreach (['site/src/Controller/EditController.php', 'site/src/Controller/ListController.php'] as $file) {
            $source = self::source($file);

            self::assertStringContainsString('use SafeErrorMessageTrait;', $source, $file);
            self::assertStringContainsString("enqueueMessage(\$this->safeErrorMessage(\$e), 'warning')", $source, $file);
        }
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function guardedTasks(): iterable
    {
        yield 'forms delete' => ['admin/src/Controller/FormsController.php', 'public function delete(): void', 'core.delete'];
        yield 'forms copy' => ['admin/src/Controller/FormsController.php', 'public function copy(): void', 'core.create'];
        yield 'storages copy' => ['admin/src/Controller/StoragesController.php', 'public function copy(): void', 'core.create'];
        yield 'storage delete' => ['admin/src/Controller/StorageController.php', 'public function delete()', 'core.delete'];
        yield 'storage list delete' => ['admin/src/Controller/StorageController.php', 'public function listDelete(): bool', 'core.delete'];
        yield 'form add' => ['admin/src/Controller/FormController.php', 'public function add()', 'core.create'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('guardedTasks')]
    public function testDestructiveAndCreatingTasksCheckTheirOwnPermission(string $file, string $signature, string $action): void
    {
        $source = self::source($file);
        $start = \strpos($source, $signature);

        self::assertNotFalse($start, $signature);
        self::assertStringContainsString(
            "\$this->assertComponentPermission('" . $action . "');",
            \substr($source, $start, 400),
            $file . ' ' . $signature
        );
    }

    public function testAuditLogRepairAndConfigurationTransferNeedTheConfigurationPermission(): void
    {
        foreach (['admin/src/Controller/AboutController.php', 'admin/src/Controller/ConfigtransferController.php'] as $file) {
            $source = self::source($file);

            self::assertStringContainsString("authorise('core.admin', 'com_contentbuilderng')", $source, $file);
            self::assertStringNotContainsString("authorise('core.manage', 'com_contentbuilderng')", $source, $file);
        }
    }

    public function testHtmlEmailEscapesSubmittedValuesInsteadOfStrippingTags(): void
    {
        $source = self::source('admin/src/Service/TemplateRenderService.php');

        self::assertStringContainsString("\$html ? htmlspecialchars(\$displayValue, ENT_QUOTES, 'UTF-8') : strip_tags(\$displayValue)", $source);
        self::assertStringNotContainsString('nl2br(strip_tags($displayValue))', $source);
    }

    public function testCaptchaImageEndpointLoadsTheShippedSecurimageWrapper(): void
    {
        $root = \dirname(__DIR__, 4);
        $endpoint = self::source('media/images/securimage/securimage_show.php');

        self::assertFileDoesNotExist($root . '/media/images/securimage_show.php');
        self::assertStringNotContainsString('/components/com_contentbuilderng/images/securimage', $endpoint);
        self::assertStringContainsString("/media/com_contentbuilderng/images/securimage/securimage.php", $endpoint);
        self::assertFileExists($root . '/media/images/securimage/securimage.php');
    }

    public function testComposerPruneScriptRemovesTheLibraryWebEntryPointsAndRunsOnlyFromTheCli(): void
    {
        $script = self::source('admin/scripts/prune-securimage-audio.php');

        self::assertStringContainsString("PHP_SAPI !== 'cli'", $script);
        self::assertStringContainsString("'securimage_show.php', 'securimage_play.php'", $script);
    }

    public function testRawHtmlFieldsUseTheSafeFilterForGuests(): void
    {
        $source = self::source('site/src/Model/EditModel.php');

        self::assertStringContainsString("(bool) (\$this->app->getIdentity()->guest ?? true) ? 'html' : 'raw'", $source);
        self::assertStringNotContainsString("->allow_raw) {\n                                \$value = \$this->app->getInput()->post->get('cb_' . \$id, null, 'raw');", $source);
        self::assertSame(2, \substr_count($source, '$this->allowRawInputFilter()'));
    }

    public function testDownloadPluginConfinesFilesToTheUploadDirectoryAndChecksPermissionInLists(): void
    {
        $source = self::source('plugins/content/contentbuilderng_download/src/Extension/ContentbuilderngDownload.php');

        self::assertStringContainsString('$this->isInsideUploadDirectory($the_value, (int) $form_id, (int) $item->recElementId, $formUploadDirectory)', $source);
        self::assertStringContainsString('private function isInsideUploadDirectory(', $source);
        self::assertStringContainsString("if (!\$is_list || \$this->app->getInput()->get->getString('contentbuilderng_download_file', '') !== '') {", $source);
        self::assertStringContainsString("\$this->db->quoteName('form.upload_directory')", $source);
    }

    public function testViewRegistrationHonoursTheClosedUserRegistrationOfComUsers(): void
    {
        $source = self::source('site/src/Model/EditModel.php');
        $start = \strpos($source, 'private function register(');

        self::assertNotFalse($start);
        self::assertStringContainsString(
            "CastHelper::toInt(\$params->get('allowUserRegistration', 0)) !== 1 && !\$this->app->getIdentity()?->authorise('core.create', 'com_users')",
            \substr($source, $start, 4000)
        );
    }

    public function testStorageImportSanitisesTheUploadedFileName(): void
    {
        $source = self::source('admin/src/Model/StorageModel.php');

        self::assertStringContainsString("\$fileName = File::makeSafe(CastHelper::toString(\$file['name'] ?? ''));", $source);
    }

    public function testEditRedirectsEncodeTitleTemplateAndLayout(): void
    {
        $source = self::source('site/src/Controller/EditController.php');

        foreach (['title', 'tmpl', 'layout'] as $key) {
            self::assertStringNotContainsString("&{$key}=' . \$this->siteApp->getInput()->getString('{$key}', '')", $source, $key);
        }
    }

    public function testDownloadPluginNoLongerCreatesFoldersOnEachRender(): void
    {
        $source = self::source('plugins/content/contentbuilderng_download/src/Extension/ContentbuilderngDownload.php');

        self::assertStringNotContainsString('media/contentbuilderng/plugins/download', $source);
        self::assertStringNotContainsString('Folder::create(', $source);
    }

    public function testVerificationAnswerIsAlwaysSeparatedFromStoredData(): void
    {
        $source = self::source('admin/src/Model/VerifyModel.php');

        self::assertStringNotContainsString("(\$verification_data ? '&' : '') . ''", $source);
        self::assertStringContainsString("\$verification_data = '&' . rtrim(\$verification_data, '&');", $source);
    }

    public function testStorageListChecksSortKeysBeforeBuildingTheOrderExpression(): void
    {
        $source = self::source('admin/src/types/com_contentbuilderng.php');
        $check = \strpos($source, "if (\$order && !isset(\$order_types[\$order]) && !in_array(\$order, \$validOrderKeys, true)) {");
        $cast = \strpos($source, "\$order = \" Cast(`\" . \$order . \"` As Char) \";");

        self::assertNotFalse($check);
        self::assertNotFalse($cast);
        self::assertLessThan($cast, $check, 'The sort key must be checked before it becomes an SQL expression.');
        self::assertStringContainsString("(\$orderIsRatingCount ? 'colRatingCount' : \$order)", $source);
    }
}
