<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Helper;

use CB\Component\Contentbuilderng\Administrator\Helper\StorageAuditColumnsHelper;
use CB\Component\Contentbuilderng\Tests\Unit\Support\RecordingDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__) . '/Support/RecordingQuery.php';
require_once \dirname(__DIR__) . '/Support/RecordingDatabase.php';
require_once \dirname(__DIR__, 3) . '/src/Helper/StorageAuditColumnsHelper.php';

/**
 * Characterisation tests of the pure SQL building blocks (private, reached by
 * reflection): they freeze the current behaviour, they do not judge it.
 */
final class StorageAuditColumnsHelperTest extends TestCase
{
    private function call(string $method, mixed ...$arguments): mixed
    {
        $reflection = new \ReflectionMethod(StorageAuditColumnsHelper::class, $method);

        return $reflection->invoke(null, ...$arguments);
    }

    public function testAllRequiredColumnsAreMissingFromAnEmptyTable(): void
    {
        self::assertSame(
            ['id', 'storage_id', 'user_id', 'created', 'created_by', 'modified_user_id', 'modified', 'modified_by'],
            $this->call('computeMissingColumns', [])
        );
    }

    public function testMissingColumnsAreFoundByExactName(): void
    {
        $columns = ['id' => 'int', 'storage_id' => 'int', 'user_id' => 'int', 'created' => 'datetime',
            'created_by' => 'varchar', 'modified_user_id' => 'int', 'modified' => 'datetime'];

        self::assertSame(['modified_by'], $this->call('computeMissingColumns', $columns));
        // A column name in another case is not recognised.
        self::assertSame(['modified_by'], $this->call('computeMissingColumns', ['MODIFIED_BY' => 'x'] + $columns));
    }

    public function testNullTypedColumnCountsAsMissing(): void
    {
        // CurrentBehaviour: isset() is used, so a column whose recorded type is null is reported missing.
        $columns = array_fill_keys(
            ['id', 'storage_id', 'user_id', 'created', 'created_by', 'modified_user_id', 'modified', 'modified_by'],
            'int'
        );
        $columns['created'] = null;

        self::assertSame(['created'], $this->call('computeMissingColumns', $columns));
    }

    /** @return array<string, array{0:string,1:string}> */
    public static function addColumnProvider(): array
    {
        return [
            'id' => ['id', 'ALTER TABLE `t` ADD `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY'],
            'storage_id' => ['storage_id', 'ALTER TABLE `t` ADD `storage_id` INT NOT NULL DEFAULT 12'],
            'user_id' => ['user_id', 'ALTER TABLE `t` ADD `user_id` INT NOT NULL DEFAULT 0'],
            'created' => ['created', "ALTER TABLE `t` ADD `created` DATETIME NOT NULL DEFAULT '2026-02-17 12:00:00'"],
            'created_by' => ['created_by', "ALTER TABLE `t` ADD `created_by` VARCHAR(255) NOT NULL DEFAULT ''"],
            'modified_user_id' => ['modified_user_id', 'ALTER TABLE `t` ADD `modified_user_id` INT NOT NULL DEFAULT 0'],
            'modified' => ['modified', 'ALTER TABLE `t` ADD `modified` DATETIME NULL DEFAULT NULL'],
            'modified_by' => ['modified_by', "ALTER TABLE `t` ADD `modified_by` VARCHAR(255) NOT NULL DEFAULT ''"],
        ];
    }

    #[DataProvider('addColumnProvider')]
    public function testBuildsAddColumnSql(string $column, string $expected): void
    {
        self::assertSame(
            $expected,
            $this->call('buildAddColumnSql', new RecordingDatabase(), '`t`', $column, 12, '2026-02-17 12:00:00')
        );
    }

    public function testUnknownColumnIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported audit column: title');

        $this->call('buildAddColumnSql', new RecordingDatabase(), '`t`', 'title', 1, 'now');
    }

    public function testNormalizeOnlyTouchesColumnsThatExist(): void
    {
        $db = new RecordingDatabase();

        $errors = $this->call('normalizeAuditValues', $db, '`t`', ['user_id' => 'int', 'created_by' => 'varchar'], 12, 'now');

        self::assertSame([], $errors);
        self::assertSame(
            [
                'UPDATE `t` SET `user_id` = 0 WHERE `user_id` IS NULL',
                "UPDATE `t` SET `created_by` = '' WHERE `created_by` IS NULL",
            ],
            $db->executed
        );
    }

    public function testNormalizeNeverNormalisesTheModifiedColumn(): void
    {
        // CurrentBehaviour: `modified` is nullable by design and has no normalisation statement, nor has `id`.
        $db = new RecordingDatabase();

        $this->call('normalizeAuditValues', $db, '`t`', ['id' => 'int', 'modified' => 'datetime'], 12, 'now');

        self::assertSame([], $db->executed);
    }

    public function testNormalizeFillsStorageIdWhenNullOrZero(): void
    {
        $db = new RecordingDatabase();

        $this->call('normalizeAuditValues', $db, '`t`', ['storage_id' => 'int'], 12, 'now');

        self::assertSame(
            ['UPDATE `t` SET `storage_id` = 12 WHERE `storage_id` IS NULL OR `storage_id` = 0'],
            $db->executed
        );
    }

    /** @return array<string, array{0:string,1:string,2:string}> */
    public static function aliasProvider(): array
    {
        return [
            'prefixed table' => ['jos_storage_a', 'jos_', '#__storage_a'],
            'other prefix' => ['x_storage_a', 'jos_', 'x_storage_a'],
            'empty prefix' => ['jos_storage_a', '', 'jos_storage_a'],
            'prefix only' => ['jos_', 'jos_', '#__'],
            'prefix in the middle' => ['my_jos_a', 'jos_', 'my_jos_a'],
            'case differs' => ['JOS_a', 'jos_', 'JOS_a'],
            'unicode table' => ['jos_café', 'jos_', '#__café'],
        ];
    }

    #[DataProvider('aliasProvider')]
    public function testToAlias(string $table, string $prefix, string $expected): void
    {
        self::assertSame($expected, $this->call('toAlias', $table, $prefix));
    }
}
