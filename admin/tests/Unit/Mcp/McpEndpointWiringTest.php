<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Mcp;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * How the MCP endpoint is shipped, routed and guarded: off by default,
 * authenticated by the Joomla API token, and changes kept in the history.
 */
final class McpEndpointWiringTest extends TestCase
{
    private static function read(string $path): string
    {
        $content = file_get_contents(\dirname(__DIR__, 4) . '/' . $path);
        self::assertIsString($content, $path);

        return $content;
    }

    public function testTheEndpointIsOffByDefaultAndRoutedOnlyWhenEnabled(): void
    {
        $config = new \SimpleXMLElement(self::read('admin/config.xml'));
        $option = $config->xpath('//fieldset[@name="mcp"]/field[@name="mcp_enabled"]');
        self::assertIsArray($option);
        self::assertSame('0', (string) ($option[0]['default'] ?? ''));

        $plugin = self::read('plugins/webservices/contentbuilderng/src/Extension/Contentbuilderng.php');
        self::assertMatchesRegularExpression('/if \(!McpAvailability::isEnabled\(\)\) \{\s*return;\s*\}\s*.*addRoutes/s', $plugin);
        self::assertStringContainsString("'v1/contentbuilderng/mcp'", $plugin);
        self::assertStringContainsString("'mcp.handle'", $plugin);
    }

    public function testTheControllerAuthenticatesEachRequestItself(): void
    {
        $controller = self::read('api/src/Controller/McpController.php');

        self::assertStringContainsString('namespace CB\Component\Contentbuilderng\Api\Controller;', $controller);
        $checks = [
            'McpAvailability::isEnabled()',
            "'action' => 'core.login.api'",
            "authorise('core.manage', 'com_contentbuilderng')",
            'OriginValidator::isAllowed(',
            "getMethod() !== 'POST'",
            'self::MAX_BODY',
            'McpServerFactory::create()',
        ];
        $position = 0;
        foreach ($checks as $check) {
            $found = strpos($controller, $check, $position);
            self::assertIsInt($found, $check);
            $position = $found;
        }
    }

    public function testThePackageShipsTheEndpointAndItsPlugin(): void
    {
        $manifest = new \SimpleXMLElement(self::read('contentbuilderng.xml'));
        self::assertSame('api', (string) ($manifest->api->files['folder'] ?? ''));
        self::assertSame('src', (string) ($manifest->api->files->folder ?? ''));

        self::assertStringContainsString('cp -R "${root_dir}/api" "${package_dir}/api"', self::read('scripts/build-package.sh'));
        $installer = self::read('admin/src/Service/PluginInstallerService.php');
        self::assertStringContainsString("'webservices' => ['contentbuilderng'],", $installer);
        // Installed disabled, as Joomla does: never enabled by an installation or an update.
        self::assertStringContainsString("public const NOT_ACTIVATED = ['webservices/contentbuilderng'];", $installer);
        self::assertMatchesRegularExpression(
            "/function activatePlugins\\(\\).*?in_array\\(\\\$folder \\. '\\/' \\. \\\$element, self::NOT_ACTIVATED, true\\)\\) \\{\\s*continue;/s",
            $installer
        );

        $plugin = new \SimpleXMLElement(self::read('plugins/webservices/contentbuilderng/contentbuilderng.xml'));
        self::assertSame('webservices', (string) $plugin['group']);
        self::assertSame('CB\Plugin\WebServices\Contentbuilderng', (string) $plugin->namespace);
        self::assertStringContainsString(
            'new Contentbuilderng((array) PluginHelper::getPlugin(\'webservices\', \'contentbuilderng\'))',
            self::read('plugins/webservices/contentbuilderng/services/provider.php')
        );
    }

    public function testAChangeOfAViewIsKeptInItsVersionHistory(): void
    {
        $writer = self::read('admin/src/Mcp/McpConfigWriter.php');

        self::assertMatchesRegularExpression(
            '/->keepOrigin\(\$viewId\);.*transactionStart\(\);.*->record\(\$viewId, self::VERSION_NOTE\);.*transactionCommit\(\);/s',
            $writer
        );
    }

    public function testTheDashboardShowsTheStateOfTheEndpoint(): void
    {
        self::assertStringContainsString("layout=mcp", self::read('admin/tmpl/dashboard/tools.php'));
        $layout = self::read('admin/tmpl/dashboard/mcp.php');
        self::assertStringContainsString('$this->mcpEnabled && $this->mcpRouted', $layout);
        self::assertStringContainsString('McpAvailability::ENDPOINT', $layout);
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        foreach (['de-DE', 'en-GB', 'fr-FR'] as $tag) {
            yield $tag => [$tag];
        }
    }

    #[DataProvider('languages')]
    public function testTheTextsAreTranslated(string $tag): void
    {
        $strings = parse_ini_file(\dirname(__DIR__, 4) . '/admin/language/' . $tag . '/com_contentbuilderng.ini');
        self::assertIsArray($strings);

        foreach ([
            'ABOUT_MCP_TITLE', 'ABOUT_TILE_MCP_DESC', 'CONFIG_MCP_FIELDSET', 'CONFIG_MCP_FIELDSET_DESC', 'CONFIG_MCP_ENABLED',
            'CONFIG_MCP_ENABLED_DESC', 'MCP_STATUS_LOGO_ALT', 'MCP_STATUS_ENABLED', 'MCP_STATUS_DISABLED', 'MCP_STATUS_ENABLED_DESC',
            'MCP_STATUS_DISABLED_DESC', 'MCP_STATUS_PLUGIN_DISABLED', 'MCP_ENDPOINT', 'MCP_STATUS_NOT_ENDORSED',
        ] as $key) {
            self::assertNotEmpty($strings['COM_CONTENTBUILDERNG_' . $key] ?? '', $key);
        }

        foreach (['', '.sys'] as $suffix) {
            $plugin = parse_ini_file(\dirname(__DIR__, 4) . '/plugins/webservices/contentbuilderng/language/' . $tag . '/plg_webservices_contentbuilderng' . $suffix . '.ini');
            self::assertIsArray($plugin);
            self::assertNotEmpty($plugin['PLG_WEBSERVICES_CONTENTBUILDERNG'] ?? '');
            self::assertNotEmpty($plugin['PLG_WEBSERVICES_CONTENTBUILDERNG_XML_DESCRIPTION'] ?? '');
        }
    }
}
