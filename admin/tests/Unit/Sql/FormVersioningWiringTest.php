<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Sql;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormVersioningWiringTest extends TestCase
{
    private const KEYS = [
        'COM_CONTENTBUILDERNG_FORM_VERSION_NOT_FOUND',
        'COM_CONTENTBUILDERNG_FORM_VERSION_NOT_STORED',
        'COM_CONTENTBUILDERNG_FORM_VERSION_NOTE_ORIGIN',
        'COM_CONTENTBUILDERNG_FORM_VERSION_NOTE_COPY',
        'COM_CONTENTBUILDERNG_FORM_VERSION_NOTE_RESTORED_DATE',
        'COM_CONTENTBUILDERNG_FORM_VERSION_RESTORE_FAILED',
    ];

    public function testVersionColumnIsInstalledAndUpdated(): void
    {
        $admin = \dirname(__DIR__, 3);
        $install = (string) file_get_contents($admin . '/sql/install.sql');
        $update = (string) file_get_contents($admin . '/sql/updates/mysql/6.1.24.sql');

        self::assertMatchesRegularExpression('/CREATE TABLE IF NOT EXISTS `#__contentbuilderng_forms`.*?`version`\s+int unsigned NOT NULL DEFAULT \'0\'/s', $install);
        self::assertStringContainsString('ADD COLUMN `version` INT UNSIGNED NOT NULL DEFAULT 0', $update);
    }

    public function testInstallerRegistersTheViewContentTypeForTheHistory(): void
    {
        $script = (string) file_get_contents(\dirname(__DIR__, 4) . '/script.php');

        self::assertStringContainsString("FORM_CONTENT_TYPE_ALIAS = 'com_contentbuilderng.form'", $script);
        self::assertStringContainsString('$this->registerFormContentType();', $script);
        self::assertStringContainsString('$this->unregisterFormContentType($db);', $script);
        self::assertStringContainsString("'dbtable' => '#__contentbuilderng_forms'", $script);
    }

    public function testInstallerEnablesTheHistoryAndKeepsTheOriginsOfExistingViews(): void
    {
        $root = \dirname(__DIR__, 4);
        $script = (string) file_get_contents($root . '/script.php');
        $config = (string) file_get_contents($root . '/admin/config.xml');

        self::assertStringContainsString('$this->setVersionHistoryDefaults();', $script);
        self::assertStringContainsString('$this->keepFormVersionOrigins();', $script);
        self::assertStringContainsString('$versioning->keepOrigin($id);', $script);
        self::assertMatchesRegularExpression('/name="save_history"\s+type="radio"\s+default="1"/', $config);
    }

    public function testFirstVersionOfANewOrCopiedViewIsKeptForever(): void
    {
        $root = \dirname(__DIR__, 4);
        $model = (string) file_get_contents($root . '/admin/src/Model/FormModel.php');

        self::assertStringContainsString("->record(\$formId, '', \$id === 0);", $model);
        self::assertMatchesRegularExpression('/FORM_VERSION_NOTE_COPY[^;]*,\s*true\s*\);/s', $model);
    }

    public function testVersionComparisonUsesTheLabelsOfTheViewForm(): void
    {
        $root = \dirname(__DIR__, 4);
        $script = (string) file_get_contents($root . '/script.php');
        $form = (string) file_get_contents($root . '/admin/forms/form.xml');

        self::assertStringContainsString("'formFile' => 'administrator/components/com_contentbuilderng/forms/form.xml'", $script);
        self::assertStringContainsString('name="cb_elements"', $form);
        self::assertStringContainsString('name="cb_list_states"', $form);
    }

    public function testOnlyTheRecordStoresAVersionOfTheView(): void
    {
        $model = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/Model/FormModel.php');
        $service = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/Service/FormVersioning.php');

        self::assertMatchesRegularExpression('/public function saveHistory\(array \$data, string \$context\)\s*\{\s*return true;/', $model);
        self::assertStringContainsString('$this->forms->storeVersion([], self::TYPE_ALIAS)', $service);
    }

    public function testHistoryOptionsAreInTheConfiguration(): void
    {
        $config = (string) file_get_contents(\dirname(__DIR__, 3) . '/config.xml');

        self::assertStringContainsString('name="save_history"', $config);
        self::assertStringContainsString('name="history_limit"', $config);
    }

    #[DataProvider('localeProvider')]
    public function testVersionStringsExistInEveryLanguage(string $locale): void
    {
        $strings = parse_ini_file(\dirname(__DIR__, 3) . '/language/' . $locale . '/com_contentbuilderng.ini');

        self::assertIsArray($strings);

        foreach (self::KEYS as $key) {
            self::assertArrayHasKey($key, $strings);
            self::assertNotSame('', $strings[$key]);
        }
    }

    /** @return array<string, array{string}> */
    public static function localeProvider(): array
    {
        return ['en-GB' => ['en-GB'], 'fr-FR' => ['fr-FR'], 'de-DE' => ['de-DE']];
    }
}
