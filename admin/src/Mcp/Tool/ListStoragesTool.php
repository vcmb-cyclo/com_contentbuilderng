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
use Joomla\CMS\User\User;

/** Lists the storages of the site. */
final class ListStoragesTool extends AbstractTool
{
    public function __construct(private readonly McpCatalog $catalog)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_list_storages';
    }

    #[\Override]
    public function title(): string
    {
        return 'List storages';
    }

    #[\Override]
    public function description(): string
    {
        return 'Lists the ContentBuilder NG storages of the site: each holds records in a database table, its own or an '
            . 'external one. Returns their id, name (the table name without its prefix), title, whether the table is '
            . 'external, publication state and field count. Results are paged: use limit and offset.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string', 'maxLength' => 100, 'default' => '', 'description' => 'Text the name or the title contains.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25, 'description' => 'Storages to return.'],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Storages to skip.'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $offset = CastHelper::toInt($arguments['offset']);
        $result = $this->catalog->listStorages(trim(CastHelper::toString($arguments['search'])), CastHelper::toInt($arguments['limit']), $offset);

        return ['total' => $result['total'], 'offset' => $offset, 'storages' => $result['storages']];
    }
}
