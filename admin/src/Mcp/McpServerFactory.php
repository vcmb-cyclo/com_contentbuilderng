<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Mcp;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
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
use CB\Component\Contentbuilderng\Administrator\Helper\DatabaseAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\PluginInventoryHelper;
use CB\Component\Contentbuilderng\Administrator\Model\FormModel;
use CB\Component\Contentbuilderng\Administrator\Model\StorageModel;
use CB\Component\Contentbuilderng\Administrator\Service\ConfigExportService;
use CB\Component\Contentbuilderng\Administrator\Service\DirectStorageFormProvisioningService;
use CB\Component\Contentbuilderng\Administrator\Service\LogTailService;
use CB\Component\Contentbuilderng\Administrator\Service\StorageFieldService;
use CB\Component\Contentbuilderng\Administrator\Service\TrashInventoryService;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

/** Builds the MCP server of ContentBuilder NG with all its tools. */
final class McpServerFactory
{
    public static function create(): McpServer
    {
        $app = Factory::getApplication();
        $component = $app->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('The ContentBuilder NG component is unavailable.');
        }

        $container = $component->getContainer();
        $db = $container->get(DatabaseInterface::class);
        $mvcFactory = $component->getMVCFactory();
        $forms = $mvcFactory->createModel('Form', 'Administrator', ['ignore_request' => true]);

        if (!$forms instanceof FormModel) {
            throw new \RuntimeException('The ContentBuilder NG view model is unavailable.');
        }

        // The API application loads no component language: models and new views read their texts from it.
        $app->getLanguage()->load('com_contentbuilderng', JPATH_ADMINISTRATOR . '/components/com_contentbuilderng');

        $catalog = new McpCatalog($db);
        $writer = new McpConfigWriter(
            $db,
            $catalog,
            static function () use ($mvcFactory): StorageModel {
                $model = $mvcFactory->createModel('Storage', 'Administrator', ['ignore_request' => true]);

                return $model instanceof StorageModel
                    ? $model
                    : throw new \RuntimeException('The ContentBuilder NG storage model is unavailable.');
            },
            $container->get(StorageFieldService::class),
            $container->get(DirectStorageFormProvisioningService::class),
            $forms
        );

        return new McpServer(
            [
                new ListViewsTool($catalog),
                new GetViewTool($catalog),
                new ListStoragesTool($catalog),
                new GetStorageTool($catalog),
                new CreateStorageTool($writer, $catalog),
                new AddStorageFieldsTool($writer),
                new ProvisionViewTool($writer, $catalog),
                new UpdateViewTool($writer, $catalog),
                new RunAuditTool(static fn (): array => DatabaseAuditHelper::run()),
                new ListExtensionsTool(static fn (): array => array_values((array) $db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName(['extension_id', 'element', 'folder', 'enabled', 'manifest_cache']))
                        ->from($db->quoteName('#__extensions'))
                        ->where(PluginInventoryHelper::condition($db))
                        ->order([$db->quoteName('folder') . ' ASC', $db->quoteName('element') . ' ASC'])
                )->loadAssocList())),
                new ExportConfigurationTool(
                    static fn (array $sections, array $viewIds, array $storageIds, int $userId): array => (new ConfigExportService($db))->buildPayload($sections, $viewIds, $storageIds, false, $userId)
                ),
                new ReadLogTool(static fn (): ?array => (new LogTailService(LogTailService::directory(CastHelper::toString($app->get('log_path', '')))))->read()),
                new ListTrashTool(static fn (): array => (new TrashInventoryService($db))->getTrashedArticles()),
            ],
            self::version($db),
            // The class and place of the failure only: its message may quote site data.
            static function (\Throwable $e): void {
                Log::add(sprintf('MCP tool failure: %s at %s:%d', $e::class, $e->getFile(), $e->getLine()), Log::ERROR, 'com_contentbuilderng');
            }
        );
    }

    private static function version(DatabaseInterface $db): string
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_contentbuilderng'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'));
        $manifest = json_decode(CastHelper::toString($db->setQuery($query, 0, 1)->loadResult()), true);

        return is_array($manifest) && is_string($manifest['version'] ?? null) ? $manifest['version'] : '';
    }
}
