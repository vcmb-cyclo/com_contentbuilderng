<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Mcp;

use CB\Component\Contentbuilderng\Administrator\Mcp\McpConfigWriter;
use CB\Component\Contentbuilderng\Administrator\Mcp\ToolException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/McpTestSupport.php';

final class McpWriterValidationTest extends TestCase
{
    /** @param list<array{name: string}> $fields */
    #[DataProvider('invalidFields')]
    public function testInvalidIdentifiersAreRejectedBeforeAccessingTheStorage(array $fields): void
    {
        // No dependencies are initialized: rejection must precede any database access.
        $writer = (new \ReflectionClass(McpConfigWriter::class))->newInstanceWithoutConstructor();
        $this->expectException(ToolException::class);
        $writer->addFields(15, $fields);
    }

    /** @return iterable<string, array{list<array{name: string}>}> */
    public static function invalidFields(): iterable
    {
        yield 'normalization collision' => [[['name' => 'first-name'], ['name' => 'first_name']]];
        yield 'whitespace' => [[['name' => 'first name']]];
        yield 'leading space' => [[['name' => ' first_name']]];
        yield 'numeric prefix' => [[['name' => '1name']]];
        yield 'SQL identifier length' => [[['name' => str_repeat('a', 65)]]];
        yield 'case-insensitive duplicate' => [[['name' => 'Name'], ['name' => 'name']]];
        yield 'system field' => [[['name' => 'created_by']]];
    }
}
