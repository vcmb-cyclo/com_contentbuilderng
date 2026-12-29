<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Sql;

use PHPUnit\Framework\TestCase;

/** Views are filed in real Joomla categories of com_contentbuilderng. */
final class FormCategoryWiringTest extends TestCase
{
    private static function read(string $relative): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 4) . '/' . $relative);
    }

    public function testSchemaIsCreatedAndUpgradedWithTheCategory(): void
    {
        self::assertStringContainsString('`catid`', self::read('admin/sql/install.sql'));
        self::assertStringContainsString("'catid'", self::read('admin/src/Service/SchemaService.php'));
        $script = self::read('script.php');
        self::assertStringContainsString('ensureFormsCategoryColumn()', $script);
        self::assertStringContainsString('->fileByTag(', $script);
    }

    public function testComponentOffersCategoriesToJoomla(): void
    {
        $manifest = self::read('contentbuilderng.xml');
        $access = simplexml_load_file(\dirname(__DIR__, 4) . '/admin/access.xml');

        self::assertStringContainsString('CategoryServiceInterface', self::read('admin/src/Extension/ContentbuilderngComponent.php'));
        self::assertStringContainsString('setCategoryFactory', self::read('admin/services/provider.php'));
        self::assertStringContainsString('extension=com_contentbuilderng', $manifest);
        self::assertInstanceOf(\SimpleXMLElement::class, $access);
        self::assertCount(1, $access->xpath('section[@name="category"]') ?: []);
    }

    public function testViewsAreFilteredAndEditedByCategory(): void
    {
        $model = self::read('admin/src/Model/FormsModel.php');

        self::assertStringContainsString("'a.catid'", $model);
        self::assertStringNotContainsString("'a.tag'", $model);
        self::assertStringContainsString('name="jform[catid]"', self::read('admin/layouts/form/view_tab.php'));
        self::assertStringContainsString('name="filter_category"', self::read('admin/tmpl/forms/default.php'));
        self::assertStringContainsString('filter_category', self::read('site/src/Model/PublicformsModel.php'));
    }

    public function testMenuEntryIsTranslatedInEveryLanguage(): void
    {
        foreach (['en-GB', 'fr-FR', 'de-DE'] as $tag) {
            foreach (['menu', 'sys'] as $file) {
                self::assertStringContainsString(
                    'COM_CONTENTBUILDERNG_CATEGORIES=',
                    self::read('admin/language/' . $tag . '/com_contentbuilderng.' . $file . '.ini')
                );
            }
        }
    }
}
