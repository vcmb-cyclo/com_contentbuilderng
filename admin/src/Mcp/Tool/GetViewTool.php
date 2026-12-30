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

/** Reads a view: its settings and its elements. */
final class GetViewTool extends AbstractTool
{
    public function __construct(private readonly McpCatalog $catalog)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_get_view';
    }

    #[\Override]
    public function title(): string
    {
        return 'Get a view';
    }

    #[\Override]
    public function description(): string
    {
        return 'Reads a ContentBuilder NG view: its source, its version, its display and list settings, and its elements '
            . '(the fields of the source, with their label and where the view uses them: list, search, details, export, '
            . 'edit form). The settings and elements returned are the ones cbng_update_view changes.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'view_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the view, from cbng_list_views.'],
            ],
            'required' => ['view_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $viewId = CastHelper::toInt($arguments['view_id']);

        return $this->catalog->getView($viewId) ?? throw new ToolException(sprintf('No view has the id %d.', $viewId));
    }
}
