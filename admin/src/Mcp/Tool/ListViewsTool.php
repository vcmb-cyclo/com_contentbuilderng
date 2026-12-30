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

/** Lists the views of the site. */
final class ListViewsTool extends AbstractTool
{
    public function __construct(private readonly McpCatalog $catalog)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_list_views';
    }

    #[\Override]
    public function title(): string
    {
        return 'List views';
    }

    #[\Override]
    public function description(): string
    {
        return 'Lists the ContentBuilder NG views of the site, in their admin order, with their id, name, title, '
            . 'source (a ContentBuilder NG storage or a BreezingForms NG form) and its id, publication state, category '
            . 'and element count. Results are paged: use limit and offset, and total to know how many match.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string', 'maxLength' => 100, 'default' => '', 'description' => 'Text the name or the title contains.'],
                'state' => ['type' => 'string', 'enum' => ['all', 'published', 'unpublished'], 'default' => 'all', 'description' => 'Publication state of the views.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25, 'description' => 'Views to return.'],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Views to skip.'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $published = match ($arguments['state']) {
            'published' => true,
            'unpublished' => false,
            default => null,
        };
        $offset = CastHelper::toInt($arguments['offset']);
        $result = $this->catalog->listViews(trim(CastHelper::toString($arguments['search'])), $published, CastHelper::toInt($arguments['limit']), $offset);

        return ['total' => $result['total'], 'offset' => $offset, 'views' => $result['views']];
    }
}
