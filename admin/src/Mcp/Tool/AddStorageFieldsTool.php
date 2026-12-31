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
use CB\Component\Contentbuilderng\Administrator\Mcp\McpConfigWriter;
use Joomla\CMS\User\User;

/** Adds fields to a storage with its own table. */
final class AddStorageFieldsTool extends AbstractTool
{
    protected const string ACTION = 'core.edit';

    public function __construct(private readonly McpConfigWriter $writer)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_add_storage_fields';
    }

    #[\Override]
    public function title(): string
    {
        return 'Add storage fields';
    }

    #[\Override]
    public function description(): string
    {
        return 'Adds fields to a ContentBuilder NG storage that has its own table: each field adds a column to the '
            . 'table. A field whose name already exists is left as it is. Fields of an external table cannot be '
            . 'added. Then call cbng_provision_view to add the new fields to the view of the storage.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        $fields = self::fieldsSchema();
        $fields['minItems'] = 1;

        return [
            'type' => 'object',
            'properties' => [
                'storage_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the storage.'],
                'fields' => $fields,
            ],
            'required' => ['storage_id', 'fields'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        /** @var list<array<string, mixed>> $fields */
        $fields = $arguments['fields'];

        return ['field_names' => $this->writer->addFields(CastHelper::toInt($arguments['storage_id']), $fields)];
    }
}
