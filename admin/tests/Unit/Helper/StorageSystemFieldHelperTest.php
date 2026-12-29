<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Helper;

use CB\Component\Contentbuilderng\Administrator\Helper\StorageSystemFieldHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3) . '/src/Helper/StorageSystemFieldHelper.php';

/**
 * Characterisation tests: they freeze the current behaviour, they do not judge it.
 */
final class StorageSystemFieldHelperTest extends TestCase
{
    public function testDefinitionsListReservedColumnsInOrder(): void
    {
        self::assertSame(
            ['id', 'user_id', 'created', 'created_by', 'modified_user_id', 'modified', 'modified_by'],
            array_keys(StorageSystemFieldHelper::definitions())
        );
    }

    public function testDefinitionsExposeSqlTypeAndRequiredFlag(): void
    {
        $definitions = StorageSystemFieldHelper::definitions();

        self::assertSame('int', $definitions['id']['sql_type']);
        self::assertSame('datetime', $definitions['created']['sql_type']);
        self::assertSame('varchar', $definitions['modified_by']['sql_type']);
        self::assertTrue($definitions['created']['required']);
        self::assertFalse($definitions['modified']['required']);
    }

    public function testLabelsAreTranslationKeysWithTheTestTextStub(): void
    {
        self::assertSame(
            'COM_CONTENTBUILDERNG_STORAGE_SYSTEM_FIELD_MODIFIED_USER_ID',
            StorageSystemFieldHelper::definitions()['modified_user_id']['label']
        );
    }

    /** @return array<string, array{0:string, 1:bool}> */
    public static function nameProvider(): array
    {
        return [
            'known column' => ['created_by', true],
            'unknown column' => ['title', false],
            'empty string' => ['', false],
            'upper case is not matched' => ['ID', false],
            'surrounding space is not trimmed' => [' id', false],
            'storage_id is not a system field here' => ['storage_id', false],
            'unicode' => ['créé', false],
        ];
    }

    #[DataProvider('nameProvider')]
    public function testIsSystemFieldName(string $name, bool $expected): void
    {
        self::assertSame($expected, StorageSystemFieldHelper::isSystemFieldName($name));
    }
}
