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

/** Creates the view of a storage, or adds the new fields of the storage to its view. */
final class ProvisionViewTool extends AbstractTool
{
    protected const string ACTION = 'core.create';

    public function __construct(private readonly McpConfigWriter $writer, private readonly McpCatalog $catalog)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_provision_view';
    }

    #[\Override]
    public function title(): string
    {
        return 'Create the view of a storage';
    }

    #[\Override]
    public function description(): string
    {
        return 'Creates the ContentBuilder NG view of a storage, as the storage wizard does: list, details and edit '
            . 'form templates, editable fields, and frontend access for administrators only. When the storage '
            . 'already has a view, adds its new fields to that view and changes nothing else. Returns the view.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'storage_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the storage.'],
            ],
            'required' => ['storage_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $result = $this->writer->provisionView(CastHelper::toInt($arguments['storage_id']));

        return ['created' => $result['created'], 'view' => $this->catalog->getView($result['id'])];
    }
}
