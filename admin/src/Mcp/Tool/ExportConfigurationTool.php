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
use CB\Component\Contentbuilderng\Administrator\Mcp\ToolException;
use Joomla\CMS\User\User;

/**
 * Exports the configuration of chosen views and storages, as the Export screen
 * of the dashboard does. The records stored in the storages are never exported.
 */
final class ExportConfigurationTool extends AbstractTool
{
    protected const string ACTION = 'core.admin';

    private const MAX_IDS = 20;

    /**
     * @param \Closure(list<string>, list<int>, list<int>, int): array<string, mixed> $export
     *        Builds the export from the sections, the view ids, the storage ids and the user id.
     */
    public function __construct(private readonly \Closure $export)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_export_configuration';
    }

    #[\Override]
    public function title(): string
    {
        return 'Export the configuration';
    }

    #[\Override]
    public function description(): string
    {
        return 'Exports the configuration of the given views and storages as the Export screen of the dashboard does: '
            . 'the views with their elements, list states and access rules, and the storages with their fields. '
            . 'Give at least one view id or storage id. The records stored in the storages and the component options are never exported. '
            . 'It only reads the site. Needs the administration right on the component.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        $ids = static fn (string $what): array => [
            'type' => 'array',
            'maxItems' => self::MAX_IDS,
            'items' => ['type' => 'integer', 'minimum' => 1],
            'description' => 'Ids of the ' . $what . ' to export (at most ' . self::MAX_IDS . ').',
        ];

        return [
            'type' => 'object',
            'properties' => [
                'view_ids' => $ids('views'),
                'storage_ids' => $ids('storages'),
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $viewIds = array_values(array_unique(array_map(CastHelper::toInt(...), (array) ($arguments['view_ids'] ?? []))));
        $storageIds = array_values(array_unique(array_map(CastHelper::toInt(...), (array) ($arguments['storage_ids'] ?? []))));

        if ($viewIds === [] && $storageIds === []) {
            throw new ToolException('Give at least one view id or storage id to export.');
        }

        $sections = [];
        if ($viewIds !== []) {
            $sections[] = 'forms';
        }
        if ($storageIds !== []) {
            $sections[] = 'storages';
        }

        return ($this->export)($sections, $viewIds, $storageIds, CastHelper::toInt($user->id));
    }
}
