<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Mcp;

use CB\Component\Contentbuilderng\Administrator\Mcp\ArgumentValidator;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpCatalog;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpConfigWriter;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpServer;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpViewSettings;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\AddStorageFieldsTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\CreateStorageTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\GetStorageTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\GetViewTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ListStoragesTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ListViewsTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ProvisionViewTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\UpdateViewTool;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/McpTestSupport.php';

/** The tools of ContentBuilder NG: their names, permissions and schemas. */
final class McpToolsTest extends TestCase
{
    private const READ_TOOLS = ['cbng_list_views', 'cbng_get_view', 'cbng_list_storages', 'cbng_get_storage'];
    private const WRITE_TOOLS = ['cbng_create_storage', 'cbng_add_storage_fields', 'cbng_provision_view', 'cbng_update_view'];

    /** @return list<McpTool> */
    private function tools(): array
    {
        $catalog = new McpCatalog($this->createStub(DatabaseInterface::class));
        $writer = (new \ReflectionClass(McpConfigWriter::class))->newInstanceWithoutConstructor();

        return [
            new ListViewsTool($catalog),
            new GetViewTool($catalog),
            new ListStoragesTool($catalog),
            new GetStorageTool($catalog),
            new CreateStorageTool($writer, $catalog),
            new AddStorageFieldsTool($writer),
            new ProvisionViewTool($writer, $catalog),
            new UpdateViewTool($writer, $catalog),
        ];
    }

    /**
     * @param list<string> $actions
     * @return list<string>
     */
    private function listedFor(array $actions): array
    {
        $response = (new McpServer($this->tools(), '1.0.0'))->handleBody(
            '{"jsonrpc":"2.0","id":1,"method":"tools/list"}',
            McpTestDoubles::user($actions)
        );

        return array_column($response['result']['tools'] ?? [], 'name');
    }

    public function testEveryToolHasAUniqueNameOfThisComponent(): void
    {
        $names = array_map(static fn (McpTool $tool): string => $tool->name(), $this->tools());

        self::assertSame([...self::READ_TOOLS, ...self::WRITE_TOOLS], $names);
    }

    public function testReadingNeedsAccessAndChangingNeedsTheMatchingAction(): void
    {
        self::assertSame([], $this->listedFor(['core.create', 'core.edit']));
        self::assertSame(self::READ_TOOLS, $this->listedFor(['core.manage']));
        self::assertSame(
            [...self::READ_TOOLS, 'cbng_create_storage', 'cbng_provision_view'],
            $this->listedFor(['core.manage', 'core.create'])
        );
        self::assertSame(
            [...self::READ_TOOLS, 'cbng_add_storage_fields', 'cbng_update_view'],
            $this->listedFor(['core.manage', 'core.edit'])
        );
        self::assertSame([...self::READ_TOOLS, ...self::WRITE_TOOLS], $this->listedFor(['core.manage', 'core.create', 'core.edit']));
    }

    public function testOnlyTheReadToolsAreMarkedReadOnlyAndNoneIsDestructive(): void
    {
        $response = (new McpServer($this->tools(), '1.0.0'))->handleBody(
            '{"jsonrpc":"2.0","id":1,"method":"tools/list"}',
            McpTestDoubles::user(['core.manage', 'core.create', 'core.edit'])
        );

        foreach ($response['result']['tools'] as $tool) {
            self::assertSame(in_array($tool['name'], self::READ_TOOLS, true), $tool['annotations']['readOnlyHint'], $tool['name']);
            self::assertFalse($tool['annotations']['destructiveHint'], $tool['name']);
        }
    }

    public function testListArgumentsGetTheirDefaults(): void
    {
        $tools = $this->tools();

        self::assertSame(
            ['search' => '', 'state' => 'all', 'limit' => 25, 'offset' => 0],
            ArgumentValidator::validate([], $tools[0]->inputSchema())
        );
        self::assertSame(
            ['search' => '', 'limit' => 25, 'offset' => 0],
            ArgumentValidator::validate([], $tools[2]->inputSchema())
        );
    }

    public function testNewFieldsGetTheTextTypeAndOnlyKnownTypesAreAccepted(): void
    {
        $schema = $this->tools()[4]->inputSchema();

        self::assertSame(
            ['name' => 'contacts', 'title' => 'Contacts', 'fields' => [['name' => 'email', 'sql_type' => 'text']]],
            ArgumentValidator::validate(['name' => 'contacts', 'title' => 'Contacts', 'fields' => [['name' => 'email']]], $schema)
        );

        $this->expectException(\InvalidArgumentException::class);
        ArgumentValidator::validate(['name' => 'contacts', 'title' => 'Contacts', 'fields' => [['name' => 'email', 'sql_type' => 'blob']]], $schema);
    }

    public function testAViewCanOnlyChangeTheSettingsOfferedToMcp(): void
    {
        $schema = $this->tools()[7]->inputSchema();

        $values = ArgumentValidator::validate(
            ['view_id' => 15, 'settings' => ['title' => 'Contacts', 'show_filter' => true], 'elements' => [['id' => 3, 'list_include' => false]]],
            $schema
        );
        self::assertSame(['title' => 'Contacts', 'show_filter' => true], $values['settings']);
        self::assertSame([['id' => 3, 'list_include' => false]], $values['elements']);

        foreach ([['settings' => ['editable_template' => '<p>']], ['settings' => ['config' => '{}']], ['elements' => [['id' => 3, 'custom_init_script' => 'x']]], ['elements' => [['label' => 'No id']]]] as $arguments) {
            try {
                ArgumentValidator::validate(['view_id' => 15] + $arguments, $schema);
                self::fail('Accepted: ' . json_encode($arguments));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheSettingsAreColumnsOfTheirTables(): void
    {
        $sql = (string) file_get_contents(\dirname(__DIR__, 3) . '/sql/install.sql');
        $table = static function (string $name) use ($sql): string {
            $start = strpos($sql, 'CREATE TABLE IF NOT EXISTS `#__contentbuilderng_' . $name . '`');
            self::assertIsInt($start);

            return substr($sql, $start, (int) strpos($sql, 'ENGINE=', $start) - $start);
        };

        foreach (array_keys(McpViewSettings::VIEW) as $column) {
            self::assertStringContainsString('`' . $column . '` ', $table('forms'), $column);
        }
        foreach (array_keys(McpViewSettings::ELEMENT) as $column) {
            self::assertStringContainsString('`' . $column . '` ', $table('elements'), $column);
        }
    }

    public function testTheValuesOfASettingAreStoredAsTheirColumnsExpect(): void
    {
        self::assertSame(
            ['published' => 1, 'catid' => 4, 'title' => 'Contacts', 'show_filter' => 0],
            McpViewSettings::toColumns(['published' => true, 'catid' => 4, 'title' => ' Contacts ', 'show_filter' => false])
        );
        self::assertSame(
            ['title' => '7', 'published' => true, 'catid' => 0],
            array_intersect_key(McpViewSettings::read(McpViewSettings::VIEW, ['published' => '1', 'title' => 7]), ['published' => 1, 'title' => 1, 'catid' => 1])
        );
    }
}
