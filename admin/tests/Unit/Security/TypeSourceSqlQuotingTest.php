<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;

/**
 * Stored field and table names must reach the raw SQL of the form sources
 * through quoteName() or quote(), never by direct interpolation.
 */
final class TypeSourceSqlQuotingTest extends TestCase
{
    private static function source(string $relativePath): string
    {
        $source = \file_get_contents(\dirname(__DIR__, 4) . '/' . $relativePath);
        self::assertIsString($source, 'Unable to read ' . $relativePath);

        return $source;
    }

    public function testStorageSourceQuotesStoredColumnAndTableNames(): void
    {
        $source = self::source('admin/src/types/com_contentbuilderng.php');

        self::assertStringNotContainsString('"r.`" . $element[\'name\']', $source);
        self::assertStringNotContainsString('"r.`" . $names[$id]', $source);
        self::assertStringNotContainsString('" . $this->bytable . $this->property(\'name\') . " As r', $source);
        self::assertSame(2, \substr_count($source, '"r." . $db->quoteName((string) $element[\'name\'])'));
        self::assertStringContainsString('"r." . $db->quoteName((string) $names[$id])', $source);
        self::assertSame(2, \substr_count($source, '$db->quoteName($this->bytable . $this->property(\'name\')) . " As r'));
    }

    public function testBreezingFormsSourceQuotesStoredElementNames(): void
    {
        $source = self::source('admin/src/types/com_breezingformsng.php');

        self::assertStringNotContainsString("s.`name` = '{\$element['name']}'", $source);
        self::assertStringNotContainsString("s.`name` = '\$name'", $source);
        self::assertSame(3, \substr_count($source, 's.`name` = " . $db->quote((string) $element[\'name\'])'));
        self::assertStringContainsString('s.`name` = " . $db->quote((string) $name)', $source);
    }
}
