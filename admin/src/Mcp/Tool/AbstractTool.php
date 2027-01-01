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

use CB\Component\Contentbuilderng\Administrator\Mcp\McpTool;
use Joomla\CMS\User\User;

/**
 * A tool of ContentBuilder NG: its permission is a Joomla action of the
 * component, which the user must have besides access to the component.
 */
abstract class AbstractTool implements McpTool
{
    /** The Joomla action the tool needs, besides core.manage. */
    protected const string ACTION = 'core.manage';

    #[\Override]
    public function readOnly(): bool
    {
        return in_array(static::ACTION, ['core.manage', 'core.admin'], true);
    }

    #[\Override]
    public function allows(User $user): bool
    {
        return $user->authorise('core.manage', 'com_contentbuilderng')
            && $user->authorise(static::ACTION, 'com_contentbuilderng');
    }

    /**
     * The schema of a list of storage fields to create.
     *
     * @return array<string, mixed>
     */
    protected static function fieldsSchema(): array
    {
        return [
            'type' => 'array',
            'maxItems' => 100,
            'description' => 'Fields to create, each a column of the storage table.',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Column name: start with a letter or underscore, then letters, digits and underscores.'],
                    'title' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Label of the field (default: its name).'],
                    'sql_type' => [
                        'type' => 'string',
                        'enum' => ['text', 'varchar', 'int', 'decimal', 'date', 'datetime', 'boolean'],
                        'default' => 'text',
                        'description' => 'Type of the column.',
                    ],
                    'field_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 65535, 'description' => 'Length of a varchar or text column.'],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
        ];
    }
}
