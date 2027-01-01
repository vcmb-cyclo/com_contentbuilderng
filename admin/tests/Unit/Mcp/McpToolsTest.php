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
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ExportConfigurationTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ListExtensionsTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ListStoragesTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ListTrashTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ListViewsTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ProvisionViewTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\ReadLogTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\RunAuditTool;
use CB\Component\Contentbuilderng\Administrator\Mcp\Tool\UpdateViewTool;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/McpTestSupport.php';

/** The tools of ContentBuilder NG: their names, permissions and schemas. */
final class McpToolsTest extends TestCase
{
    private const READ_TOOLS = ['cbng_list_views', 'cbng_get_view', 'cbng_list_storages', 'cbng_get_storage'];
    private const ADMIN_READ_TOOLS = ['cbng_run_audit', 'cbng_list_extensions', 'cbng_list_trash', 'cbng_export_configuration', 'cbng_read_log'];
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
            new RunAuditTool(static fn (): array => []),
            new ListExtensionsTool(static fn (): array => []),
            new ListTrashTool(static fn (): array => []),
            new ExportConfigurationTool(static fn (): array => []),
            new ReadLogTool(static fn (): ?array => null),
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

        self::assertSame([...self::READ_TOOLS, ...self::WRITE_TOOLS, ...self::ADMIN_READ_TOOLS], $names);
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
        self::assertSame([...self::READ_TOOLS, ...self::ADMIN_READ_TOOLS], $this->listedFor(['core.manage', 'core.admin']));
    }

    public function testOnlyTheReadToolsAreMarkedReadOnlyAndNoneIsDestructive(): void
    {
        $response = (new McpServer($this->tools(), '1.0.0'))->handleBody(
            '{"jsonrpc":"2.0","id":1,"method":"tools/list"}',
            McpTestDoubles::user(['core.manage', 'core.create', 'core.edit', 'core.admin'])
        );

        foreach ($response['result']['tools'] as $tool) {
            self::assertSame(in_array($tool['name'], [...self::READ_TOOLS, ...self::ADMIN_READ_TOOLS], true), $tool['annotations']['readOnlyHint'], $tool['name']);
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

    public function testTheAuditReturnsCountsThenTheFindingsOfACategoryPaged(): void
    {
        $report = [
            'generated_at' => '2026-12-31 10:00:00',
            'scanned_tables' => 12,
            'summary' => ['issues_total' => 4],
            'menu_view_issues' => [['a'], ['b'], ['c']],
            'debug_mode_issues' => [['d']],
            'errors' => ['one', 'two'],
        ];
        $tool = new RunAuditTool(static fn (): array => $report);
        $user = McpTestDoubles::user(['core.manage', 'core.admin']);

        $overview = $tool->call(ArgumentValidator::validate([], $tool->inputSchema()), $user);
        self::assertSame(['menu_view_issues' => 3, 'debug_mode_issues' => 1], (array) $overview['categories']);
        self::assertSame(['issues_total' => 4], $overview['summary']);
        self::assertSame(['one', 'two'], $overview['errors']);

        $page = $tool->call(ArgumentValidator::validate(['category' => 'menu_view_issues', 'limit' => 2, 'offset' => 1], $tool->inputSchema()), $user);
        self::assertSame(3, $page['total']);
        self::assertSame([['b'], ['c']], $page['findings']);

        $this->expectException(\InvalidArgumentException::class);
        ArgumentValidator::validate(['category' => 'form_audits'], $tool->inputSchema());
    }

    public function testTheExtensionsAreListedWithTheirVersionAndState(): void
    {
        $tool = new ListExtensionsTool(static fn (): array => [
            ['extension_id' => '338', 'folder' => 'content', 'element' => 'contentbuilderng_cblist', 'enabled' => '1', 'manifest_cache' => '{"version":"6.1.24"}'],
            ['extension_id' => '340', 'folder' => 'webservices', 'element' => 'contentbuilderng', 'enabled' => '0', 'manifest_cache' => ''],
        ]);

        self::assertSame(
            [
                'total' => 2,
                'plugins' => [
                    ['id' => 338, 'group' => 'content', 'element' => 'contentbuilderng_cblist', 'version' => '6.1.24', 'enabled' => true],
                    ['id' => 340, 'group' => 'webservices', 'element' => 'contentbuilderng', 'version' => '', 'enabled' => false],
                ],
            ],
            $tool->call([], McpTestDoubles::user(['core.admin']))
        );
    }

    public function testTheTrashIsFlattenedAndPaged(): void
    {
        $tool = new ListTrashTool(static fn (): array => [
            ['form_id' => 15, 'form_name' => 'Contacts', 'items' => [['id' => 7, 'title' => 'A', 'record_id' => '1'], ['id' => 8, 'title' => 'B', 'record_id' => '2']]],
            ['form_id' => 16, 'form_name' => 'Events', 'items' => [['id' => 9, 'title' => 'C', 'record_id' => '3']]],
        ]);

        $result = $tool->call(ArgumentValidator::validate(['limit' => 2, 'offset' => 1], $tool->inputSchema()), McpTestDoubles::user(['core.admin']));

        self::assertSame(3, $result['total']);
        self::assertSame([8, 9], array_column($result['articles'], 'article_id'));
        self::assertSame('Events', $result['articles'][1]['view_name']);
    }

    public function testTheExportAsksForTheSectionsOfTheChosenIdsAndNeverForStorageContent(): void
    {
        $calls = [];
        $tool = new ExportConfigurationTool(static function (array $sections, array $viewIds, array $storageIds, int $userId) use (&$calls): array {
            $calls[] = [$sections, $viewIds, $storageIds, $userId];

            return ['data' => []];
        });
        $user = McpTestDoubles::user(['core.manage', 'core.admin']);
        $user->id = 42;

        $tool->call(['view_ids' => [15, 15, 16]], $user);
        $tool->call(['storage_ids' => [3]], $user);
        $tool->call(['view_ids' => [15], 'storage_ids' => [3]], $user);

        self::assertSame(
            [[['forms'], [15, 16], [], 42], [['storages'], [], [3], 42], [['forms', 'storages'], [15], [3], 42]],
            $calls
        );
    }

    public function testTheExportNeedsAnIdAndOffersNoWayToExportRecords(): void
    {
        $tool = new ExportConfigurationTool(static fn (): array => []);

        self::assertSame(['view_ids', 'storage_ids'], array_keys($tool->inputSchema()['properties']));

        try {
            $tool->call([], McpTestDoubles::user(['core.admin']));
            self::fail('An export without id was accepted.');
        } catch (\CB\Component\Contentbuilderng\Administrator\Mcp\ToolException) {
            self::assertTrue(true);
        }

        $this->expectException(\InvalidArgumentException::class);
        ArgumentValidator::validate(['view_ids' => [0]], $tool->inputSchema());
    }

    public function testTheLogGivesTheLastMatchingLinesWithoutItsServerPath(): void
    {
        $tool = new ReadLogTool(static fn (): array => [
            'file' => 'com_contentbuilderng.log',
            'size' => 90,
            'truncated' => 1,
            'content' => "ERROR one\nINFO two\nerror three\nINFO four",
        ]);
        $user = McpTestDoubles::user(['core.admin']);

        $all = $tool->call(ArgumentValidator::validate(['lines' => 3], $tool->inputSchema()), $user);
        self::assertSame(['INFO two', 'error three', 'INFO four'], $all['lines']);
        self::assertTrue($all['truncated']);
        self::assertArrayNotHasKey('path', $all);

        $errors = $tool->call(ArgumentValidator::validate(['search' => 'ERROR'], $tool->inputSchema()), $user);
        self::assertSame(['ERROR one', 'error three'], $errors['lines']);
        self::assertSame(2, $errors['matching_lines']);
    }

    public function testAMissingLogIsReportedToTheClient(): void
    {
        $tool = new ReadLogTool(static fn (): ?array => null);

        $this->expectException(\CB\Component\Contentbuilderng\Administrator\Mcp\ToolException::class);
        $tool->call(ArgumentValidator::validate([], $tool->inputSchema()), McpTestDoubles::user(['core.admin']));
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
