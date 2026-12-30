<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Mcp;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;

/**
 * The settings of a view, and of its elements, that the MCP tools read and
 * change: display and list options only. Templates, scripts, e-mails,
 * registration and permissions stay in the administrator.
 */
final class McpViewSettings
{
    /** @var array<string, array<string, mixed>> Column => JSON Schema, for the view */
    public const VIEW = [
        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Title of the view.'],
        'published' => ['type' => 'boolean', 'description' => 'Whether the view is published.'],
        'catid' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Id of the ContentBuilder NG category the view is filed under (0: none).'],
        'intro_text' => ['type' => 'string', 'maxLength' => 20000, 'description' => 'HTML introduction shown above the list.'],
        'initial_order_dir' => ['type' => 'string', 'enum' => ['asc', 'desc'], 'description' => 'Default sort direction of the list.'],
        'new_button' => ['type' => 'boolean', 'description' => 'Show the New record button.'],
        'edit_button' => ['type' => 'boolean', 'description' => 'Show the Edit button on each list row.'],
        'print_button' => ['type' => 'boolean', 'description' => 'Show the Print button on the details page.'],
        'export_xls' => ['type' => 'boolean', 'description' => 'Show the Excel export button.'],
        'show_back_button' => ['type' => 'boolean', 'description' => 'Show the Back button on the details page.'],
        'button_bar_sticky' => ['type' => 'boolean', 'description' => 'Keep the button bar visible while scrolling.'],
        'show_id_column' => ['type' => 'boolean', 'description' => 'Show the record id column in the list.'],
        'show_filter' => ['type' => 'boolean', 'description' => 'Show the search filter of the list.'],
        'filter_exact_match' => ['type' => 'boolean', 'description' => 'Search for exact values instead of contained text.'],
        'show_records_per_page' => ['type' => 'boolean', 'description' => 'Show the records-per-page selector.'],
        'list_state' => ['type' => 'boolean', 'description' => 'Show the state column in the list.'],
        'list_publish' => ['type' => 'boolean', 'description' => 'Show the published column in the list.'],
        'list_author' => ['type' => 'boolean', 'description' => 'Show the author column in the list.'],
        'list_last_modification' => ['type' => 'boolean', 'description' => 'Show the last modification column in the list.'],
        'list_rating' => ['type' => 'boolean', 'description' => 'Enable the star rating of records.'],
        'published_only' => ['type' => 'boolean', 'description' => 'List only published records.'],
        'own_only' => ['type' => 'boolean', 'description' => 'In the administrator, list only the records of the current user.'],
        'own_only_fe' => ['type' => 'boolean', 'description' => 'On the site, list only the records of the current user.'],
        'save_button_title' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Label of the Save button (empty: the default label).'],
        'apply_button_title' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Label of the Apply button (empty: the default label).'],
    ];

    /** @var array<string, array<string, mixed>> Column => JSON Schema, for an element */
    public const ELEMENT = [
        'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Label of the field in the view.'],
        'hint' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Help text shown with the field in the edit form.'],
        'published' => ['type' => 'boolean', 'description' => 'Whether the field is used by the view.'],
        'list_include' => ['type' => 'boolean', 'description' => 'Show the field as a list column.'],
        'search_include' => ['type' => 'boolean', 'description' => 'Search the field from the list filter.'],
        'detail_include' => ['type' => 'boolean', 'description' => 'Show the field on the details page.'],
        'export_include' => ['type' => 'boolean', 'description' => 'Include the field in exports.'],
        'linkable' => ['type' => 'boolean', 'description' => 'Link the list value to the details page.'],
        'editable' => ['type' => 'boolean', 'description' => 'Let users fill the field in the edit form.'],
        'api_allowed' => ['type' => 'boolean', 'description' => 'Expose the field through the ContentBuilder NG API.'],
        'ordering' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000, 'description' => 'Position of the field in the view.'],
    ];

    /**
     * Converts a database row to the values of the given settings.
     *
     * @param array<string, array<string, mixed>> $settings
     * @param array<string, mixed>                $row
     * @return array<string, bool|int|string>
     */
    public static function read(array $settings, array $row): array
    {
        $values = [];

        foreach ($settings as $column => $schema) {
            $value = $row[$column] ?? null;
            $values[$column] = match ($schema['type']) {
                'boolean' => CastHelper::toInt($value) === 1,
                'integer' => CastHelper::toInt($value),
                default => CastHelper::toString($value),
            };
        }

        return $values;
    }

    /**
     * Converts checked values to database values.
     *
     * @param array<string, mixed> $values
     * @return array<string, int|string>
     */
    public static function toColumns(array $values): array
    {
        $columns = [];

        foreach ($values as $column => $value) {
            $columns[$column] = is_bool($value) ? (int) $value : (is_int($value) ? $value : trim(CastHelper::toString($value)));
        }

        return $columns;
    }
}
