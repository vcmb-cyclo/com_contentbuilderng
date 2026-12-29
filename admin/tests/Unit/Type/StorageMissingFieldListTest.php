<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Type;

use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3) . '/src/Helper/CastHelper.php';
require_once \dirname(__DIR__, 3) . '/src/Helper/RuntimeContextHelper.php';
require_once \dirname(__DIR__, 3) . '/src/types/com_contentbuilderng.php';

final class StorageMissingFieldListTest extends TestCase
{
    /** @return iterable<string, array{list<int>}> */
    public static function requestedFields(): iterable
    {
        yield 'existing field' => [[12]];
        yield 'existing and deleted fields' => [[12, 99]];
        yield 'deleted field only' => [[99]];
    }

    /** @param list<int> $ids */
    #[DataProvider('requestedFields')]
    public function testMissingFieldsAreOmittedWithoutLosingRecords(array $ids): void
    {
        $queries = [];
        $record = (object) ['colRecord' => 7, 'col12' => 'Alice'];
        $db = $this->createStub(StorageListQueryDatabase::class);
        $db->method('setQuery')->willReturnCallback(static function ($query) use (&$queries): void {
            $queries[] = (string) $query;
        });
        $db->method('quote')->willReturnCallback(static fn($text): string => "'" . str_replace("'", "''", (string) $text) . "'");
        $db->method('quoteName')->willReturnCallback(
            static fn($name): string => implode('.', array_map(
                static fn(string $part): string => '`' . str_replace('`', '``', $part) . '`',
                explode('.', (string) $name)
            ))
        );
        $db->method('loadObjectList')->willReturn([$record]);
        $db->method('loadResult')->willReturn(1);

        $class = new \ReflectionClass(contentbuilderng_com_contentbuilderng::class);
        $source = $class->newInstanceWithoutConstructor();
        $source->properties = (object) ['id' => 15, 'name' => 'contacts', 'bytable' => 0];
        $source->elements = [['id' => 12, 'name' => 'Name']];
        $class->getProperty('sortableElements')->setValue($source, $source->elements);
        $class->getProperty('sourceColumns')->setValue($source, ['id' => true, 'name' => true]);

        $databaseProperty = new \ReflectionProperty(RuntimeContextHelper::class, 'db');
        $previousDatabase = $databaseProperty->getValue();
        $databaseProperty->setValue(null, $db);

        try {
            $records = $source->getListRecords($ids, show_all_languages: true);

            self::assertSame([$record], $records);
            self::assertSame(1, $source->getListRecordsTotal($ids));
            self::assertCount(2, $queries);
            foreach ($queries as $query) {
                self::assertStringContainsString('r.`Name` As `col12`', $query);
                self::assertStringNotContainsString('col99', $query);
                self::assertStringNotContainsString('r.``', $query);
            }
        } finally {
            $databaseProperty->setValue(null, $previousDatabase);
        }
    }
}

interface StorageListQueryDatabase extends DatabaseInterface
{
    public function quote($text, $escape = true);

    public function loadObjectList($key = '', $class = \stdClass::class);

    public function loadResult();
}
