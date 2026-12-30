<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Mcp\Tool;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Mcp\McpCatalog;
use CB\Component\Contentbuilderng\Administrator\Mcp\ToolException;
use Joomla\CMS\User\User;

/** Reads a storage: its fields and its views. */
final class GetStorageTool extends AbstractTool
{
    public function __construct(private readonly McpCatalog $catalog)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_get_storage';
    }

    #[\Override]
    public function title(): string
    {
        return 'Get a storage';
    }

    #[\Override]
    public function description(): string
    {
        return 'Reads a ContentBuilder NG storage: its fields (column name, label, SQL type and size, required and '
            . 'published states, order) and the ids of the views showing it. The system fields every storage has '
            . '(id, created, modified...) are listed too, unpublished until an administrator publishes them.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'storage_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the storage, from cbng_list_storages.'],
            ],
            'required' => ['storage_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $storageId = CastHelper::toInt($arguments['storage_id']);

        return $this->catalog->getStorage($storageId) ?? throw new ToolException(sprintf('No storage has the id %d.', $storageId));
    }
}
