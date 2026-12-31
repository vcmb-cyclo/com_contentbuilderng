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
use CB\Component\Contentbuilderng\Administrator\Mcp\McpConfigWriter;
use Joomla\CMS\User\User;

/** Creates a storage, with its own database table and its fields. */
final class CreateStorageTool extends AbstractTool
{
    protected const string ACTION = 'core.create';

    public function __construct(private readonly McpConfigWriter $writer, private readonly McpCatalog $catalog)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_create_storage';
    }

    #[\Override]
    public function title(): string
    {
        return 'Create a storage';
    }

    #[\Override]
    public function description(): string
    {
        return 'Creates a ContentBuilder NG storage with its own database table, the system fields every storage has, '
            . 'and the fields given. The name becomes the table name (lowercase letters, digits and underscores). '
            . 'Then call cbng_provision_view to create the view that shows and edits its records.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Name of the storage and of its table, unique on the site.'],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Title of the storage.'],
                'fields' => self::fieldsSchema() + ['default' => []],
            ],
            'required' => ['name', 'title'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        /** @var list<array<string, mixed>> $fields */
        $fields = $arguments['fields'];
        $storageId = $this->writer->createStorage(
            CastHelper::toString($arguments['name']),
            trim(CastHelper::toString($arguments['title'])),
            $fields
        );

        return ['created' => true, 'storage' => $this->catalog->getStorage($storageId)];
    }
}
