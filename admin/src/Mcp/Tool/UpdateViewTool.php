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
use CB\Component\Contentbuilderng\Administrator\Mcp\McpViewSettings;
use CB\Component\Contentbuilderng\Administrator\Mcp\ToolException;
use Joomla\CMS\User\User;

/** Changes settings of a view and of its elements. */
final class UpdateViewTool extends AbstractTool
{
    protected const string ACTION = 'core.edit';

    public function __construct(private readonly McpConfigWriter $writer, private readonly McpCatalog $catalog)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_update_view';
    }

    #[\Override]
    public function title(): string
    {
        return 'Update a view';
    }

    #[\Override]
    public function description(): string
    {
        return 'Changes display and list settings of a ContentBuilder NG view and of its elements (label, help text, '
            . 'and where the view uses each field). Only the settings given change. The view keeps its version '
            . 'history: the change is stored as a new version an administrator can restore. Read the view with '
            . 'cbng_get_view first. Templates, e-mails, scripts and permissions are changed in the administrator.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'view_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the view.'],
                'settings' => [
                    'type' => 'object',
                    'default' => [],
                    'description' => 'Settings of the view to change.',
                    'properties' => McpViewSettings::VIEW,
                    'additionalProperties' => false,
                ],
                'elements' => [
                    'type' => 'array',
                    'maxItems' => 200,
                    'default' => [],
                    'description' => 'Elements to change, each by its id from cbng_get_view.',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the element.']] + McpViewSettings::ELEMENT,
                        'required' => ['id'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['view_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $viewId = CastHelper::toInt($arguments['view_id']);

        if ($this->catalog->getView($viewId) === null) {
            throw new ToolException(sprintf('No view has the id %d.', $viewId));
        }

        /** @var array<string, mixed> $settings */
        $settings = $arguments['settings'];
        /** @var list<array<string, mixed>> $elements */
        $elements = $arguments['elements'];

        if ($settings === [] && $elements === []) {
            throw new ToolException('Give the settings or the elements to change.');
        }

        $version = $this->writer->updateView($viewId, $settings, $elements, $user);

        return ['version' => $version, 'view' => $this->catalog->getView($viewId)];
    }
}
