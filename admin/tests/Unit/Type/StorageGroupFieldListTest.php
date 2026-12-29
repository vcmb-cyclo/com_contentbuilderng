<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Type;

use PHPUnit\Framework\TestCase;

final class StorageGroupFieldListTest extends TestCase
{
    public function testListQueryKnowsTheColumnsOfGroupFields(): void
    {
        $source = file_get_contents(\dirname(__DIR__, 3) . '/src/types/com_contentbuilderng.php');
        self::assertIsString($source);

        $start = strpos($source, 'private function getSortableElements(): array');
        self::assertIsInt($start);
        $end = strpos($source, 'public function getReferenceId()', $start);
        self::assertIsInt($end);

        // getListRecords() resolves every listed column name from this list.
        self::assertStringNotContainsString('is_group', substr($source, $start, $end - $start));
    }
}
