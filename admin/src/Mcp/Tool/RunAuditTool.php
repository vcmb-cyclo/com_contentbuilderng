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
use Joomla\CMS\User\User;

/** Runs the database audit of the dashboard, which only reads the site. */
final class RunAuditTool extends AbstractTool
{
    protected const string ACTION = 'core.admin';

    /** The lists of findings of the audit report, by name. */
    public const CATEGORIES = [
        'duplicate_indexes', 'historical_tables', 'historical_menu_entries', 'table_encoding_issues',
        'column_encoding_issues', 'mixed_table_collations', 'missing_audit_columns', 'missing_form_audit_columns',
        'plugin_extension_duplicates', 'bf_view_field_sync_issues', 'menu_view_issues', 'frontend_permission_issues',
        'element_reference_issues', 'content_record_duplicate_issues', 'bf_content_record_orphans',
        'invalid_datetime_sort_issues', 'storage_column_type_issues', 'legacy_storage_index_issues',
        'upload_directory_protection_issues', 'generated_article_category_issues', 'debug_mode_issues',
        'stale_language_files', 'stale_installer_temp_dirs',
    ];

    private const MAX_ERRORS = 20;

    /** @param \Closure(): array<string, mixed> $audit Runs the audit and returns its report. */
    public function __construct(private readonly \Closure $audit)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'cbng_run_audit';
    }

    #[\Override]
    public function title(): string
    {
        return 'Run the database audit';
    }

    #[\Override]
    public function description(): string
    {
        return 'Runs the ContentBuilder NG database audit of the dashboard. It only reads the site and changes nothing. '
            . 'Without category it returns the summary, the number of findings per category and the first audit errors. '
            . 'With category it returns the findings of that category, paged with limit and offset. Needs the administration right on the component.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'category' => ['type' => 'string', 'enum' => self::CATEGORIES, 'description' => 'Category whose findings to return.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25, 'description' => 'Findings to return.'],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Findings to skip.'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        $report = ($this->audit)();

        if (isset($arguments['category'])) {
            $category = CastHelper::toString($arguments['category']);
            $findings = array_values((array) ($report[$category] ?? []));
            $offset = CastHelper::toInt($arguments['offset']);

            return [
                'category' => $category,
                'total' => count($findings),
                'offset' => $offset,
                'findings' => array_slice($findings, $offset, CastHelper::toInt($arguments['limit'])),
            ];
        }

        $categories = [];
        foreach (self::CATEGORIES as $category) {
            $count = count((array) ($report[$category] ?? []));
            if ($count > 0) {
                $categories[$category] = $count;
            }
        }

        $errors = array_values((array) ($report['errors'] ?? []));

        return [
            'generated_at' => CastHelper::toString($report['generated_at'] ?? ''),
            'scanned_tables' => CastHelper::toInt($report['scanned_tables'] ?? 0),
            'summary' => (array) ($report['summary'] ?? []),
            'categories' => (object) $categories,
            'errors_total' => count($errors),
            'errors' => array_slice($errors, 0, self::MAX_ERRORS),
        ];
    }
}
