<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Type;

use CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once \dirname(__DIR__, 4) . '/admin/src/types/com_contentbuilderng.php';

final class StorageColumnSortTest extends TestCase
{
    #[DataProvider('columnProvider')]
    public function testSelectedColumnsAreSortedByTheirType(int|string $column, string $expected): void
    {
        $method = new ReflectionMethod(contentbuilderng_com_contentbuilderng::class, 'buildOrderExpression');

        self::assertSame($expected, $method->invoke(
            null,
            $column,
            ['col8' => '', 'col11' => 'UNSIGNED', 'col12' => 'DATE', 'col99' => 'CHAR'],
            ['colRecord', 'col8', 'col11', 'col12']
        ));
    }

    /** @return array<string, array{int|string, string}> */
    public static function columnProvider(): array
    {
        return [
            'untyped column' => ['col8', '`col8`'],
            'numeric column' => ['col11', 'Cast(`col11` As Unsigned)'],
            'date column' => ['col12', 'Cast(`col12` As Date)'],
            'record id' => ['colRecord', '`colRecord`'],
            'no sort' => ['', ''],
            'no initial sort' => [-1, ''],
            'unset initial sort' => ['col0', ''],
            'removed field' => ['col99', ''],
            'unsafe value' => ['col8` Desc -- ', ''],
        ];
    }
}
