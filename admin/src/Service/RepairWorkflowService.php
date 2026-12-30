<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\BfFieldSyncAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\BfContentRecordOrphanAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\ElementReferenceAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\StaleInstallerTempAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\StaleLanguageFilesAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\EncodingAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\GeneratedArticleCategoryAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\DatabaseAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\DatabaseRepairHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Audit\ContentRecordDuplicateAuditHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\FormDisplayColumnsHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataMigrationHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\PluginExtensionDedupHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\StorageAuditColumnsHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

class RepairWorkflowService
{
    public const string WORKFLOW_STATE_KEY = 'com_contentbuilderng.dashboard.repair_workflow';

    private const WORKFLOW_STEPS = [
        'duplicate_indexes',
        'historical_tables',
        'historical_menu_entries',
        'table_encoding',
        'packed_data',
        'audit_columns',
        'form_audit_columns',
        'plugin_duplicates',
        'bf_field_sync',
        'menu_view_consistency',
        'frontend_permission_consistency',
        'element_reference_consistency',
        'content_record_duplicates',
        'bf_content_record_orphans',
        'generated_article_categories',
        'stale_language_files',
        'stale_installer_temp',
    ];

    public function __construct(
        private readonly AdministratorApplication $app,
        private readonly DatabaseInterface $db,
        private readonly FormSupportService $formSupportService
    ) {
    }

    /** @return array<string, list<array<string, mixed>>|bool|int|string> */
    public function createWorkflowState(): array
    {
        $steps = [];
        $now = $this->localNow();
        $prechecks = $this->buildPrechecks($this->db);

        foreach (self::WORKFLOW_STEPS as $stepId) {
            $step = [
                'id' => $stepId,
                'status' => 'pending',
                'decision' => '',
                'completed_at' => '',
                'result' => [
                    'level' => 'message',
                    'summary' => '',
                    'lines' => [],
                ],
            ];

            if (isset($prechecks[$stepId])) {
                $step['precheck'] = $prechecks[$stepId];
            }

            if (($prechecks[$stepId]['mode'] ?? '') === 'diagnostic') {
                $step['status'] = 'done';
                $step['decision'] = 'diagnostic';
                $step['completed_at'] = $now;
                $step['result'] = (array) ($prechecks[$stepId]['result'] ?? [
                    'level' => 'message',
                    'summary' => CastHelper::toString($prechecks[$stepId]['description'] ?? ''),
                    'lines' => [],
                ]);
                $steps[] = $step;
                continue;
            }

            if (CastHelper::toInt($prechecks[$stepId]['count'] ?? 0) === 0 && empty($prechecks[$stepId]['has_errors'])) {
                $step['status'] = 'not_required';
                $step['decision'] = 'not_required';
                $step['completed_at'] = $now;
                $step['result'] = [
                    'level' => 'message',
                    'summary' => CastHelper::toString($prechecks[$stepId]['skip_summary'] ?? Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY')),
                    'lines' => [],
                ];
            }

            $steps[] = $step;
        }

        $currentStep = 0;
        while ($currentStep < count($steps) && $steps[$currentStep]['status'] !== 'pending') {
            $currentStep++;
        }

        $completed = $currentStep >= count($steps);
        if ($completed) {
            $currentStep = max(0, count($steps) - 1);
        }

        return [
            'active' => true,
            'completed' => $completed,
            'current_step' => $currentStep,
            'steps' => $steps,
            'started_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** @return array<mixed> */
    public function getWorkflowState(AdministratorApplication $app): array
    {
        $workflow = $app->getUserState(self::WORKFLOW_STATE_KEY, []);
        return is_array($workflow) ? $workflow : [];
    }

    /**
     * @param array<mixed> $workflow
     * @return array<mixed>
     */
    public function advanceToNextPendingStep(array $workflow, int $currentIndex): array
    {
        $steps = array_values((array) ($workflow['steps'] ?? []));

        for ($nextIndex = $currentIndex + 1; $nextIndex < count($steps); $nextIndex++) {
            $step = $steps[$nextIndex];
            $status = is_array($step) && is_string($step['status'] ?? null) ? $step['status'] : 'pending';
            if ($status !== 'pending') {
                continue;
            }

            $workflow['current_step'] = $nextIndex;
            $workflow['completed'] = false;

            return $workflow;
        }

        $workflow['completed'] = true;

        if ($steps !== []) {
            $workflow['current_step'] = min(max(0, $currentIndex), count($steps) - 1);
        }

        return $workflow;
    }

    /** @return array<mixed> */
    public function executeStep(string $stepId): array
    {
        return match ($stepId) {
            'duplicate_indexes'    => $this->buildDuplicateIndexStepResult(DatabaseRepairHelper::repairDuplicateIndexesStep($this->db)),
            'historical_tables'    => $this->buildHistoricalTablesStepResult(DatabaseRepairHelper::repairHistoricalTablesStep($this->db)),
            'table_encoding'       => $this->buildTableEncodingStepResult(PackedDataMigrationHelper::repairTableCollationsStep($this->db)),
            'packed_data'          => $this->buildPackedDataStepResult(PackedDataMigrationHelper::migratePackedPayloadsStep($this->db)),
            'audit_columns'        => $this->buildAuditColumnsStepResult(StorageAuditColumnsHelper::repair($this->db)),
            'form_audit_columns'   => $this->buildFormAuditColumnsStepResult(FormDisplayColumnsHelper::repair($this->db)),
            'plugin_duplicates'    => $this->buildPluginDuplicateStepResult(PluginExtensionDedupHelper::repair($this->db)),
            'historical_menu_entries' => $this->buildHistoricalMenuStepResult(PackedDataMigrationHelper::repairLegacyMenuEntriesStep($this->db)),
            'bf_field_sync'        => $this->buildBfFieldSyncStepResult($this->repairBfFieldSync($this->db)),
            'generated_article_categories'   => $this->buildGeneratedArticleCategoryStepResult(GeneratedArticleCategoryAuditHelper::repair($this->db)),
            'element_reference_consistency'  => $this->buildElementReferenceConsistencyStepResult(ElementReferenceAuditHelper::repair($this->db)),
            'content_record_duplicates'      => $this->buildContentRecordDuplicatesStepResult(ContentRecordDuplicateAuditHelper::repair($this->db)),
            'bf_content_record_orphans'      => $this->buildBfContentRecordOrphansStepResult(BfContentRecordOrphanAuditHelper::repair($this->db)),
            'stale_language_files'           => $this->buildStaleLanguageFilesStepResult(StaleLanguageFilesAuditHelper::repair()),
            'stale_installer_temp'           => $this->buildStaleInstallerTempStepResult(StaleInstallerTempAuditHelper::repair()),
            default                          => throw new \RuntimeException('Unknown repair step: ' . $stepId),
        };
    }

    /** @return array<string, array<int, array<string, mixed>|string>|int> */
    private function repairBfFieldSync(DatabaseInterface $db): array
    {
        return BfFieldSyncAuditHelper::repair($db, $this->formSupportService);
    }

    /** @param array<mixed> $result */
    public function logStepResult(string $stepId, string $action, array $result): void
    {
        $level = strtolower(CastHelper::toString($result['level'] ?? 'info'));
        $summary = trim(CastHelper::toString($result['summary'] ?? ''));
        $lines = array_values(array_filter(
            array_map('trim', array_map(CastHelper::toString(...), (array) ($result['lines'] ?? []))),
            static fn(string $line): bool => $line !== ''
        ));

        $blockLines = [
            'step: ' . $stepId,
            'action: ' . $action,
            'summary: ' . ($summary !== '' ? $summary : '-'),
            'details_count: ' . count($lines),
        ];

        foreach ($lines as $index => $line) {
            $blockLines[] = sprintf('%d. %s', $index + 1, $line);
        }

        $context = [
            'step' => $stepId,
            'action' => $action,
            'summary' => $summary,
            'lines_count' => count($lines),
        ];

        if (in_array($level, ['warning', 'error', 'danger'], true)) {
            $this->logStructuredReport('Audit repair completed', $blockLines, $context, $level);
            return;
        }

        $this->logStructuredReport('Audit repair completed', $blockLines, $context, 'info');
    }

    /** @param array<string, array<array<mixed>|int|string>|int|string> $report */
    public function logAuditReport(array $report): void
    {
        $summary = (array) ($report['summary'] ?? []);
        $duplicateIndexes = (array) ($report['duplicate_indexes'] ?? []);
        $historicalTables = (array) ($report['historical_tables'] ?? []);
        $historicalMenuEntries = (array) ($report['historical_menu_entries'] ?? []);
        $tableEncodingIssues = (array) ($report['table_encoding_issues'] ?? []);
        $columnEncodingIssues = (array) ($report['column_encoding_issues'] ?? []);
        $mixedTableCollations = (array) ($report['mixed_table_collations'] ?? []);
        $missingAuditColumns = (array) ($report['missing_audit_columns'] ?? []);
        $pluginExtensionDuplicates = (array) ($report['plugin_extension_duplicates'] ?? []);
        $bfFieldSyncIssues = (array) ($report['bf_view_field_sync_issues'] ?? []);
        $menuViewIssues = (array) ($report['menu_view_issues'] ?? []);
        $frontendPermissionIssues = (array) ($report['frontend_permission_issues'] ?? []);
        $elementReferenceIssues = (array) ($report['element_reference_issues'] ?? []);
        $invalidDatetimeSortIssues = (array) ($report['invalid_datetime_sort_issues'] ?? []);
        $generatedArticleCategoryIssues = (array) ($report['generated_article_category_issues'] ?? []);
        $summaryLines = [
            'scanned_tables: ' . (int) ($report['scanned_tables'] ?? 0),
            'issues_total: ' . (int) ($summary['issues_total'] ?? 0),
            'table_encoding_issues: ' . (int) ($summary['table_encoding_issues'] ?? 0),
            'column_encoding_issues: ' . (int) ($summary['column_encoding_issues'] ?? 0),
            'mixed_table_collations: ' . (int) ($summary['mixed_table_collations'] ?? 0),
            'duplicate_index_groups: ' . (int) ($summary['duplicate_index_groups'] ?? 0),
            'duplicate_indexes_to_drop: ' . (int) ($summary['duplicate_indexes_to_drop'] ?? 0),
            'historical_tables: ' . (int) ($summary['historical_tables'] ?? 0),
            'historical_menu_entries: ' . (int) ($summary['historical_menu_entries'] ?? 0),
            'missing_audit_columns_total: ' . (int) ($summary['missing_audit_columns_total'] ?? 0),
            'plugin_duplicate_groups: ' . (int) ($summary['plugin_duplicate_groups'] ?? 0),
            'plugin_duplicate_rows_to_remove: ' . (int) ($summary['plugin_duplicate_rows_to_remove'] ?? 0),
            'bf_view_field_sync_views: ' . (int) ($summary['bf_view_field_sync_views'] ?? 0),
            'menu_view_issues: ' . (int) ($summary['menu_view_issues'] ?? 0),
            'frontend_permission_issues: ' . (int) ($summary['frontend_permission_issues'] ?? 0),
            'element_reference_issues: ' . (int) ($summary['element_reference_issues'] ?? 0),
            'invalid_datetime_sort_issues: ' . (int) ($summary['invalid_datetime_sort_issues'] ?? 0),
            'invalid_datetime_sort_rows: ' . (int) ($summary['invalid_datetime_sort_rows'] ?? 0),
            'generated_article_category_issues: ' . (int) ($summary['generated_article_category_issues'] ?? 0),
            'generated_article_category_rows: ' . (int) ($summary['generated_article_category_rows'] ?? 0),
        ];

        $this->logStructuredReport(
            'Database audit summary',
            $summaryLines,
            [
                'scanned_tables' => (int) ($report['scanned_tables'] ?? 0),
                'issues_total' => (int) ($summary['issues_total'] ?? 0),
            ]
        );

        $this->logStructuredSection('Database audit table collation issues', $tableEncodingIssues, static function (array $issue, int $index): ?string {
            $table = (string) ($issue['table'] ?? '');
            if ($table === '') {
                return null;
            }
            return sprintf('%d. table=%s current=%s expected=%s', $index + 1, $table, (string) ($issue['collation'] ?? ''), (string) ($issue['expected'] ?? ''));
        });

        $this->logStructuredSection('Database audit column collation issues', $columnEncodingIssues, static function (array $issue, int $index): ?string {
            $table = (string) ($issue['table'] ?? '');
            $column = (string) ($issue['column'] ?? '');
            if ($table === '' || $column === '') {
                return null;
            }
            return sprintf('%d. table=%s column=%s charset=%s collation=%s expected_charset=%s expected_collation=%s', $index + 1, $table, $column, (string) ($issue['charset'] ?? ''), (string) ($issue['collation'] ?? ''), (string) ($issue['expected_charset'] ?? ''), (string) ($issue['expected_collation'] ?? ''));
        });

        $this->logStructuredSection('Database audit mixed table collations', $mixedTableCollations, static function (array $item, int $index): ?string {
            $collation = (string) ($item['collation'] ?? '');
            if ($collation === '') {
                return null;
            }
            return sprintf('%d. collation=%s count=%d tables=%s', $index + 1, $collation, (int) ($item['count'] ?? 0), implode(', ', array_values((array) ($item['tables'] ?? []))));
        });

        $this->logStructuredSection('Database audit duplicate index groups', $duplicateIndexes, static function (array $group, int $index): ?string {
            $table = (string) ($group['table'] ?? '');
            if ($table === '') {
                return null;
            }
            return sprintf('%d. table=%s keep=%s drop=%s', $index + 1, $table, (string) ($group['keep'] ?? ''), implode(', ', array_values((array) ($group['drop'] ?? []))));
        });

        $this->logStructuredSection('Database audit historical tables', $historicalTables, static function (string|array $historicalTable, int $index): ?string {
            $table = trim(is_array($historicalTable) ? implode(', ', array_map(CastHelper::toString(...), $historicalTable)) : (string) $historicalTable);
            return $table === '' ? null : sprintf('%d. %s', $index + 1, $table);
        });

        $this->logStructuredSection('Database audit historical menu entries', $historicalMenuEntries, static function (array $entry, int $index): ?string {
            $menuId = (int) ($entry['menu_id'] ?? 0);
            if ($menuId <= 0) {
                return null;
            }
            return sprintf('%d. menu_id=%d title=%s normalized_title=%s link=%s', $index + 1, $menuId, (string) ($entry['title'] ?? ''), (string) ($entry['normalized_title'] ?? ''), (string) ($entry['link'] ?? ''));
        });

        $this->logStructuredSection('Database audit missing audit columns', $missingAuditColumns, static function (array $issue, int $index): ?string {
            $table = (string) ($issue['table'] ?? '');
            if ($table === '') {
                return null;
            }
            return sprintf('%d. table=%s storage_id=%d storage_name=%s missing=%s', $index + 1, $table, (int) ($issue['storage_id'] ?? 0), (string) ($issue['storage_name'] ?? ''), implode(', ', array_values((array) ($issue['missing'] ?? []))));
        });

        $this->logStructuredSection('Database audit invalid DATETIME sort casts', $invalidDatetimeSortIssues, static function (array $issue, int $index): ?string {
            $formId = (int) ($issue['form_id'] ?? 0);
            if ($formId <= 0) {
                return null;
            }
            return sprintf('%d. form_id=%d form_name=%s storage_id=%d table=%s column=%s invalid_count=%d', $index + 1, $formId, (string) ($issue['form_name'] ?? ''), (int) ($issue['storage_id'] ?? 0), (string) ($issue['table'] ?? ''), (string) ($issue['column'] ?? ''), (int) ($issue['invalid_count'] ?? 0));
        });

        $this->logStructuredSection('Database audit plugin duplicate groups', $pluginExtensionDuplicates, static function (array $group, int $index): ?string {
            $folder = (string) ($group['canonical_folder'] ?? '');
            if ($folder === '') {
                return null;
            }
            return sprintf('%d. canonical_folder=%s canonical_element=%s keep_id=%d duplicate_ids=%s', $index + 1, $folder, (string) ($group['canonical_element'] ?? ''), (int) ($group['keep_id'] ?? 0), implode(', ', array_values((array) ($group['duplicate_ids'] ?? []))));
        });

        $this->logStructuredSection('Database audit BF field sync issues', $bfFieldSyncIssues, static function (array $issue, int $index): ?string {
            $formId = (int) ($issue['form_id'] ?? 0);
            if ($formId <= 0) {
                return null;
            }
            return sprintf('%d. form_id=%d form_name=%s source_name=%s missing_count=%d orphan_count=%d', $index + 1, $formId, (string) ($issue['form_name'] ?? ''), (string) ($issue['source_name'] ?? ''), (int) ($issue['missing_count'] ?? 0), (int) ($issue['orphan_count'] ?? 0));
        });

        $this->logStructuredSection('Database audit menu consistency issues', $menuViewIssues, static function (array $issue, int $index): ?string {
            $menuId = (int) ($issue['menu_id'] ?? 0);
            if ($menuId <= 0) {
                return null;
            }
            return sprintf('%d. menu_id=%d title=%s target=%s issues=%s', $index + 1, $menuId, (string) ($issue['title'] ?? ''), (string) ($issue['target'] ?? ''), implode(', ', array_values((array) ($issue['issues'] ?? []))));
        });

        $this->logStructuredSection('Database audit frontend permission issues', $frontendPermissionIssues, static function (array $issue, int $index): ?string {
            $formId = (int) ($issue['form_id'] ?? 0);
            if ($formId <= 0) {
                return null;
            }
            return sprintf('%d. form_id=%d form_name=%s issues=%s', $index + 1, $formId, (string) ($issue['form_name'] ?? ''), implode(', ', array_values((array) ($issue['issues'] ?? []))));
        });

        $this->logStructuredSection('Database audit element reference issues', $elementReferenceIssues, static function (array $issue, int $index): ?string {
            $formId = (int) ($issue['form_id'] ?? 0);
            if ($formId <= 0) {
                return null;
            }
            return sprintf('%d. form_id=%d form_name=%s type=%s empty_reference_ids=%s duplicate_reference_ids=%s orphan_reference_ids=%s', $index + 1, $formId, (string) ($issue['form_name'] ?? ''), (string) ($issue['type'] ?? ''), implode(', ', array_values((array) ($issue['empty_reference_ids'] ?? []))), implode(', ', array_values((array) ($issue['duplicate_reference_ids'] ?? []))), implode(', ', array_values((array) ($issue['orphan_reference_ids'] ?? []))));
        });

        $this->logStructuredSection('Database audit generated article category issues', $generatedArticleCategoryIssues, static function (array $issue, int $index): ?string {
            $formId = (int) ($issue['form_id'] ?? 0);
            if ($formId <= 0) {
                return null;
            }
            return sprintf(
                '%d. form_id=%d form_name=%s default_category_id=%d default_category_valid=%d invalid_categories=%d missing_assets=%d missing_workflows=%d',
                $index + 1,
                $formId,
                (string) ($issue['form_name'] ?? ''),
                (int) ($issue['default_category_id'] ?? 0),
                !empty($issue['default_category_valid']) ? 1 : 0,
                (int) ($issue['invalid_category_count'] ?? 0),
                (int) ($issue['missing_asset_count'] ?? 0),
                (int) ($issue['missing_workflow_count'] ?? 0)
            );
        });
    }

    /** @return array<string, array<string, mixed>> */
    private function buildPrechecks(DatabaseInterface $db): array
    {
        $prechecks = [];

        try {
            $auditReport = DatabaseAuditHelper::run();
            $auditSummary = (array) ($auditReport['summary'] ?? []);

            $duplicateIndexGroups = (int) ($auditSummary['duplicate_index_groups'] ?? 0);
            $duplicateIndexesToDrop = (int) ($auditSummary['duplicate_indexes_to_drop'] ?? 0);
            $historicalTablesCount = (int) ($auditSummary['historical_tables'] ?? 0);
            $tableEncodingCount = (int) ($auditSummary['table_encoding_issues'] ?? 0);
            $columnEncodingCount = (int) ($auditSummary['column_encoding_issues'] ?? 0);
            $mixedCollationsCount = (int) ($auditSummary['mixed_table_collations'] ?? 0);
            $collationIssueCount = $tableEncodingCount + $columnEncodingCount + $mixedCollationsCount;
            $missingAuditColumnsTotal = (int) ($auditSummary['missing_audit_columns_total'] ?? 0);
            $missingAuditColumnsTables = (int) ($auditSummary['missing_audit_column_tables'] ?? 0);
            $missingFormAuditColumnsTotal = (int) ($auditSummary['missing_form_audit_columns_total'] ?? 0);
            $missingFormAuditColumnsTables = (int) ($auditSummary['missing_form_audit_column_tables'] ?? 0);
            $pluginDuplicateRows = (int) ($auditSummary['plugin_duplicate_rows_to_remove'] ?? 0);
            $pluginDuplicateGroups = (int) ($auditSummary['plugin_duplicate_groups'] ?? 0);
            $historicalMenuEntriesCount = (int) ($auditSummary['historical_menu_entries'] ?? 0);
            $bfFieldSyncViews = (int) ($auditSummary['bf_view_field_sync_views'] ?? 0);
            $bfMissingInCbTotal = (int) ($auditSummary['bf_view_field_sync_missing_in_cb'] ?? 0);
            $bfOrphanInCbTotal = (int) ($auditSummary['bf_view_field_sync_orphan_in_cb'] ?? 0);
            $menuViewIssues = (array) ($auditReport['menu_view_issues'] ?? []);
            $frontendPermissionIssues = (array) ($auditReport['frontend_permission_issues'] ?? []);
            $elementReferenceIssues = (array) ($auditReport['element_reference_issues'] ?? []);
            $generatedArticleCategoryIssues = (array) ($auditReport['generated_article_category_issues'] ?? []);
            $generatedArticleCategoryRows = (int) ($auditSummary['generated_article_category_rows'] ?? 0);
            $encodingTargetCollation = EncodingAuditHelper::resolveTargetCollation($db);

            $prechecks['duplicate_indexes'] = [
                'count' => $duplicateIndexesToDrop,
                'description' => match (true) {
                    $duplicateIndexesToDrop <= 0 => 'No duplicate index to remove was detected by the last audit.',
                    $duplicateIndexesToDrop === 1 => '1 duplicate index was detected in ' . max(1, $duplicateIndexGroups) . ' group and can be removed in this step.',
                    default => $duplicateIndexesToDrop . ' duplicate indexes were detected in ' . max(1, $duplicateIndexGroups) . ' groups and can be removed in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $prechecks['historical_tables'] = [
                'count' => $historicalTablesCount,
                'description' => match (true) {
                    $historicalTablesCount <= 0 => 'No historical table name was detected by the last audit.',
                    $historicalTablesCount === 1 => '1 historical table name was detected by the last audit and can be renamed in this step when the NG target table does not already exist.',
                    default => $historicalTablesCount . ' historical table names were detected by the last audit and can be renamed in this step when the NG target tables do not already exist.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $prechecks['table_encoding'] = [
                'count' => $collationIssueCount,
                'description' => match (true) {
                    $collationIssueCount <= 0 => Text::sprintf('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_ENCODING_PRECHECK_NONE', 'utf8mb4', $encodingTargetCollation),
                    default => Text::sprintf('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_ENCODING_PRECHECK', $collationIssueCount, $tableEncodingCount, $columnEncodingCount, $mixedCollationsCount, 'utf8mb4', $encodingTargetCollation),
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $prechecks['audit_columns'] = [
                'count' => $missingAuditColumnsTotal,
                'description' => match (true) {
                    $missingAuditColumnsTotal <= 0 => 'No missing audit column was detected by the last audit.',
                    $missingAuditColumnsTotal === 1 => '1 missing audit column was detected across ' . max(1, $missingAuditColumnsTables) . ' table and can be repaired in this step.',
                    default => $missingAuditColumnsTotal . ' missing audit columns were detected across ' . max(1, $missingAuditColumnsTables) . ' tables and can be repaired in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $prechecks['form_audit_columns'] = [
                'count' => $missingFormAuditColumnsTotal,
                'description' => match (true) {
                    $missingFormAuditColumnsTotal <= 0 => 'No missing form column was detected by the last audit.',
                    $missingFormAuditColumnsTotal === 1 => '1 missing form column was detected across ' . max(1, $missingFormAuditColumnsTables) . ' table and can be repaired in this step.',
                    default => $missingFormAuditColumnsTotal . ' missing form columns were detected across ' . max(1, $missingFormAuditColumnsTables) . ' tables and can be repaired in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $prechecks['plugin_duplicates'] = [
                'count' => $pluginDuplicateRows,
                'description' => match (true) {
                    $pluginDuplicateRows <= 0 => 'No duplicate plugin row was detected by the last audit.',
                    $pluginDuplicateRows === 1 => '1 duplicate plugin row was detected in ' . max(1, $pluginDuplicateGroups) . ' group and can be removed in this step.',
                    default => $pluginDuplicateRows . ' duplicate plugin rows were detected in ' . max(1, $pluginDuplicateGroups) . ' groups and can be removed in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $prechecks['historical_menu_entries'] = [
                'count' => $historicalMenuEntriesCount,
                'description' => match (true) {
                    $historicalMenuEntriesCount <= 0 => 'No historical menu entry was detected by the last audit.',
                    $historicalMenuEntriesCount === 1 => '1 historical menu entry was detected by the last audit and can be repaired in this step.',
                    default => $historicalMenuEntriesCount . ' historical menu entries were detected by the last audit and can be repaired in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $prechecks['bf_field_sync'] = [
                'count' => $bfFieldSyncViews,
                'description' => match (true) {
                    $bfFieldSyncViews <= 0 => 'No BF-linked CB view synchronization issue was detected by the last audit.',
                    default => $bfFieldSyncViews . ' BF-linked CB views have synchronization issues (' . $bfMissingInCbTotal . ' source fields missing in CB, ' . $bfOrphanInCbTotal . ' extra fields in CB). Missing source fields will be automatically added and orphan CB elements will be deleted.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $menuViewLines = [];
            foreach ($menuViewIssues as $menuViewIssue) {
                if (!is_array($menuViewIssue)) {
                    continue;
                }
                $menuId = (int) ($menuViewIssue['menu_id'] ?? 0);
                $menuTitle = trim((string) ($menuViewIssue['title'] ?? ''));
                $menuIssueText = implode(' | ', array_filter(array_map(CastHelper::toString(...), (array) ($menuViewIssue['issues'] ?? []))));
                $menuViewLines[] = 'Menu #' . $menuId . ($menuTitle !== '' ? ' (' . $menuTitle . ')' : '') . ': ' . $menuIssueText;
            }

            $prechecks['menu_view_consistency'] = [
                'count' => count($menuViewIssues),
                'description' => match (true) {
                    count($menuViewIssues) <= 0 => 'No menu -> view inconsistency was detected by the last audit.',
                    count($menuViewIssues) === 1 => '1 ContentBuilder menu points to an invalid or inconsistent target. This diagnostic step does not perform an automatic repair.',
                    default => count($menuViewIssues) . ' ContentBuilder menus point to invalid or inconsistent targets. This diagnostic step does not perform an automatic repair.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
                'mode' => 'diagnostic',
                'result' => [
                    'level' => count($menuViewIssues) > 0 ? 'warning' : 'message',
                    'summary' => match (true) {
                        count($menuViewIssues) <= 0 => 'No menu -> view inconsistency detected by the last audit.',
                        count($menuViewIssues) === 1 => '1 menu -> view inconsistency detected. Review the affected menu in the Audit section.',
                        default => count($menuViewIssues) . ' menu -> view inconsistencies detected. Review the affected menus in the Audit section.',
                    },
                    'lines' => $menuViewLines,
                ],
            ];

            $frontendPermissionLines = [];
            foreach ($frontendPermissionIssues as $frontendPermissionIssue) {
                if (!is_array($frontendPermissionIssue)) {
                    continue;
                }
                $formId = (int) ($frontendPermissionIssue['form_id'] ?? 0);
                $formName = trim((string) ($frontendPermissionIssue['form_name'] ?? ''));
                $issueText = implode(' | ', array_filter(array_map(CastHelper::toString(...), (array) ($frontendPermissionIssue['issues'] ?? []))));
                $frontendPermissionLines[] = 'View #' . $formId . ($formName !== '' ? ' (' . $formName . ')' : '') . ': ' . $issueText;
            }

            $prechecks['frontend_permission_consistency'] = [
                'count' => count($frontendPermissionIssues),
                'description' => match (true) {
                    count($frontendPermissionIssues) <= 0 => 'No frontend permission incoherence was detected by the last audit.',
                    count($frontendPermissionIssues) === 1 => '1 view has an incoherent frontend permission setup. This diagnostic step does not perform an automatic repair.',
                    default => count($frontendPermissionIssues) . ' views have an incoherent frontend permission setup. This diagnostic step does not perform an automatic repair.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
                'mode' => 'diagnostic',
                'result' => [
                    'level' => count($frontendPermissionIssues) > 0 ? 'warning' : 'message',
                    'summary' => match (true) {
                        count($frontendPermissionIssues) <= 0 => 'No frontend permission incoherence detected by the last audit.',
                        count($frontendPermissionIssues) === 1 => '1 frontend permission incoherence detected. Review the affected view in the Audit section.',
                        default => count($frontendPermissionIssues) . ' frontend permission incoherences detected. Review the affected views in the Audit section.',
                    },
                    'lines' => $frontendPermissionLines,
                ],
            ];

            $elementReferenceLines = [];
            foreach ($elementReferenceIssues as $elementReferenceIssue) {
                if (!is_array($elementReferenceIssue)) {
                    continue;
                }
                $formId = (int) ($elementReferenceIssue['form_id'] ?? 0);
                $formName = trim((string) ($elementReferenceIssue['form_name'] ?? ''));
                $issueParts = [];

                foreach ((array) ($elementReferenceIssue['empty_reference_ids'] ?? []) as $emptyReferenceId) {
                    $issueParts[] = 'empty reference_id on ' . trim((string) $emptyReferenceId);
                }
                foreach ((array) ($elementReferenceIssue['duplicate_reference_ids'] ?? []) as $duplicateReferenceId) {
                    if (!is_array($duplicateReferenceId)) {
                        continue;
                    }
                    $issueParts[] = 'duplicate reference_id ' . trim((string) ($duplicateReferenceId['reference_id'] ?? ''));
                }
                foreach ((array) ($elementReferenceIssue['orphan_reference_ids'] ?? []) as $orphanReferenceId) {
                    if (!is_array($orphanReferenceId)) {
                        continue;
                    }
                    $issueParts[] = 'orphan reference_id ' . trim((string) ($orphanReferenceId['reference_id'] ?? ''));
                }

                $elementReferenceLines[] = 'View #' . $formId . ($formName !== '' ? ' (' . $formName . ')' : '') . ': ' . implode(' | ', $issueParts);
            }

            $orphanFormsCount  = count(array_filter($elementReferenceIssues, static fn($i) => !empty($i['orphan_reference_ids'])));
            $totalOrphanCount  = (int) array_sum(array_map(static fn($i) => count((array) ($i['orphan_reference_ids'] ?? [])), $elementReferenceIssues));
            $orphanPreviewLines = [];
            foreach ($elementReferenceIssues as $elementReferenceIssue) {
                $orphans = (array) ($elementReferenceIssue['orphan_reference_ids'] ?? []);
                if ($orphans === []) {
                    continue;
                }
                $fid   = (int) ($elementReferenceIssue['form_id'] ?? 0);
                $fname = trim((string) ($elementReferenceIssue['form_name'] ?? ''));
                $refs  = array_map(static fn($o) => trim((string) ($o['reference_id'] ?? '')), array_filter($orphans, 'is_array'));
                $orphanPreviewLines[] = 'View #' . $fid . ($fname !== '' ? ' (' . $fname . ')' : '') . ': orphan reference_ids [' . implode(', ', $refs) . ']';
            }

            $prechecks['element_reference_consistency'] = [
                'count'        => $orphanFormsCount,
                'description'  => match (true) {
                    $orphanFormsCount <= 0 => 'No orphan element reference_id was detected by the last audit.',
                    $orphanFormsCount === 1 => '1 view has ' . $totalOrphanCount . ' orphan element reference_id(s) that can be removed in this step.',
                    default => $orphanFormsCount . ' views have ' . $totalOrphanCount . ' orphan element reference_id(s) that can be removed in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors'   => false,
                'details'      => $totalOrphanCount . ' orphan element mapping(s) across ' . $orphanFormsCount . ' view(s).',
                'lines'        => $orphanPreviewLines,
            ];

            $contentRecordDuplicateIssues = (array) ($auditReport['content_record_duplicate_issues'] ?? []);
            $contentRecordDuplicateGroupCount = count($contentRecordDuplicateIssues);
            $contentRecordDuplicateRowsToRemove = (int) ($auditSummary['content_record_duplicate_rows_to_remove'] ?? 0);
            $contentRecordDuplicatePreviewLines = [];
            foreach ($contentRecordDuplicateIssues as $contentRecordDuplicateIssue) {
                if (!is_array($contentRecordDuplicateIssue)) {
                    continue;
                }
                $type = trim((string) ($contentRecordDuplicateIssue['type'] ?? ''));
                $referenceId = (int) ($contentRecordDuplicateIssue['reference_id'] ?? 0);
                $recordId = (int) ($contentRecordDuplicateIssue['record_id'] ?? 0);
                $duplicateIds = array_map(static fn($id): int => (int) $id, (array) ($contentRecordDuplicateIssue['duplicate_ids'] ?? []));
                $contentRecordDuplicatePreviewLines[] = $type . '/reference_id=' . $referenceId . '/record_id=' . $recordId
                    . ': duplicate ids [' . implode(', ', $duplicateIds) . ']';
            }

            $prechecks['content_record_duplicates'] = [
                'count'        => $contentRecordDuplicateGroupCount,
                'description'  => match (true) {
                    $contentRecordDuplicateGroupCount <= 0 => 'No duplicate #__contentbuilderng_records row was detected by the last audit.',
                    $contentRecordDuplicateGroupCount === 1 => '1 record has ' . $contentRecordDuplicateRowsToRemove . ' duplicate row(s) that can be removed in this step.',
                    default => $contentRecordDuplicateGroupCount . ' records have ' . $contentRecordDuplicateRowsToRemove . ' duplicate row(s) that can be removed in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors'   => false,
                'details'      => $contentRecordDuplicateRowsToRemove . ' duplicate row(s) across ' . $contentRecordDuplicateGroupCount . ' record(s).',
                'lines'        => $contentRecordDuplicatePreviewLines,
            ];

            $bfContentRecordOrphans = (array) ($auditReport['bf_content_record_orphans'] ?? []);
            $bfContentRecordOrphanRows = (int) ($auditSummary['bf_content_record_orphan_rows'] ?? 0);
            $bfContentRecordOrphanPreviewLines = [];
            foreach ($bfContentRecordOrphans as $orphanForm) {
                if (!is_array($orphanForm)) {
                    continue;
                }
                $recordIds = array_column((array) ($orphanForm['records'] ?? []), 'record_id');
                $bfContentRecordOrphanPreviewLines[] = 'BF form #' . (int) ($orphanForm['form_id'] ?? 0)
                    . ': record ids [' . implode(', ', array_map(CastHelper::toInt(...), $recordIds)) . ']';
            }
            $prechecks['bf_content_record_orphans'] = [
                'count' => count($bfContentRecordOrphans),
                'description' => Text::sprintf(
                    'COM_CONTENTBUILDERNG_DB_REPAIR_STEP_BF_CONTENT_RECORD_ORPHANS_PRECHECK',
                    $bfContentRecordOrphanRows,
                    count($bfContentRecordOrphans)
                ),
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
                'details' => Text::sprintf(
                    'COM_CONTENTBUILDERNG_DB_REPAIR_STEP_BF_CONTENT_RECORD_ORPHANS_PRECHECK',
                    $bfContentRecordOrphanRows,
                    count($bfContentRecordOrphans)
                ),
                'lines' => $bfContentRecordOrphanPreviewLines,
            ];

            $prechecks['generated_article_categories'] = [
                'count' => count($generatedArticleCategoryIssues),
                'description' => match (true) {
                    count($generatedArticleCategoryIssues) <= 0 => 'No generated article category issue was detected by the last audit.',
                    count($generatedArticleCategoryIssues) === 1 => '1 ContentBuilder view has an invalid generated article category setup and can be repaired in this step.',
                    default => count($generatedArticleCategoryIssues) . ' ContentBuilder views have invalid generated article category setups and can be repaired in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
                'details' => $generatedArticleCategoryRows . ' generated articles currently use an invalid category.',
            ];

            $staleLanguageCount = (int) ($auditSummary['stale_language_files'] ?? 0);
            $prechecks['stale_language_files'] = [
                'count' => $staleLanguageCount,
                'description' => match (true) {
                    $staleLanguageCount <= 0 => 'No stale ContentBuilder language file found in the global language directories.',
                    $staleLanguageCount === 1 => '1 stale ContentBuilder language file was found in the global language directories and can be removed in this step.',
                    default => $staleLanguageCount . ' stale ContentBuilder language files were found in the global language directories and can be removed in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];

            $staleInstallerTempCount = (int) ($auditSummary['stale_installer_temp_dirs'] ?? 0);
            $prechecks['stale_installer_temp'] = [
                'count' => $staleInstallerTempCount,
                'description' => match (true) {
                    $staleInstallerTempCount <= 0 => 'No stale Joomla installer temporary directory was found in the installer temp locations.',
                    $staleInstallerTempCount === 1 => '1 stale Joomla installer temporary directory was found and can be removed in this step.',
                    default => $staleInstallerTempCount . ' stale Joomla installer temporary directories were found and can be removed in this step.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => false,
            ];
        } catch (\Throwable $e) {
            foreach (['duplicate_indexes', 'historical_tables', 'historical_menu_entries', 'table_encoding', 'audit_columns', 'form_audit_columns', 'plugin_duplicates', 'bf_field_sync', 'menu_view_consistency', 'frontend_permission_consistency', 'element_reference_consistency', 'content_record_duplicates', 'bf_content_record_orphans', 'generated_article_categories', 'stale_language_files', 'stale_installer_temp'] as $stepId) {
                $prechecks[$stepId] = [
                    'count' => 1,
                    'description' => 'Pre-check unavailable for this step. You can still run the repair manually.',
                    'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                    'has_errors' => true,
                ];
            }
        }

        try {
            $packedDataAudit = PackedDataMigrationHelper::auditPackedPayloadsStep($db);
            $packedDataCandidates = (int) ($packedDataAudit['candidates'] ?? 0);
            $packedDataErrors = (int) ($packedDataAudit['errors'] ?? 0);

            $prechecks['packed_data'] = [
                'count' => $packedDataCandidates,
                'description' => match (true) {
                    $packedDataErrors > 0 => 'Packed data pre-check reported ' . $packedDataErrors . ' errors. You can still run the repair manually.',
                    $packedDataCandidates <= 0 => 'No packed payload needing migration was detected by the pre-check.',
                    $packedDataCandidates === 1 => '1 packed payload needing migration was detected by the pre-check.',
                    default => $packedDataCandidates . ' packed payloads needing migration were detected by the pre-check.',
                },
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => $packedDataErrors > 0,
            ];
        } catch (\Throwable $e) {
            $prechecks['packed_data'] = [
                'count' => 1,
                'description' => 'Packed data pre-check unavailable. You can still run the repair manually.',
                'skip_summary' => Text::_('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_NOT_REQUIRED_SUMMARY'),
                'has_errors' => true,
            ];
        }

        return $prechecks;
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildDuplicateIndexStepResult(array $summary): array
    {
        $scanned = CastHelper::toInt($summary['scanned'] ?? 0);
        $issues = CastHelper::toInt($summary['issues'] ?? 0);
        $repaired = CastHelper::toInt($summary['repaired'] ?? 0);
        $unchanged = CastHelper::toInt($summary['unchanged'] ?? 0);
        $errors = CastHelper::toInt($summary['errors'] ?? 0);
        $dropped = CastHelper::toInt($summary['dropped'] ?? 0);
        $lines = [];

        foreach ((array) ($summary['groups'] ?? []) as $group) {
            if (!is_array($group)) {
                continue;
            }
            $table = trim(CastHelper::toString($group['table'] ?? ''));
            $keep = trim(CastHelper::toString($group['keep'] ?? ''));
            $drop = implode(', ', array_map(CastHelper::toString(...), (array) ($group['drop'] ?? [])));
            $removed = implode(', ', array_map(CastHelper::toString(...), (array) ($group['removed'] ?? [])));
            $status = CastHelper::toString($group['status'] ?? '');
            $error = trim(CastHelper::toString($group['error'] ?? ''));
            $line = $table . ' [' . $status . '] keep=' . $keep . ' drop=[' . $drop . ']';
            if ($removed !== '') {
                $line .= ' removed=[' . $removed . ']';
            }
            if ($error !== '') {
                $line .= ' error=' . $error;
            }
            $lines[] = $line;
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = 'Warning: ' . $warning;
            }
        }

        return [
            'level' => $errors > 0 ? 'warning' : 'message',
            'summary' => 'Duplicate index cleanup: scanned ' . $scanned . ' groups, issues ' . $issues . ', repaired ' . $repaired . ', unchanged ' . $unchanged . ', dropped indexes ' . $dropped . ', errors ' . $errors . '.',
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildHistoricalTablesStepResult(array $summary): array
    {
        $scanned = CastHelper::toInt($summary['scanned'] ?? 0);
        $issues = CastHelper::toInt($summary['issues'] ?? 0);
        $repaired = CastHelper::toInt($summary['repaired'] ?? 0);
        $unchanged = CastHelper::toInt($summary['unchanged'] ?? 0);
        $errors = CastHelper::toInt($summary['errors'] ?? 0);
        $lines = [];

        foreach ((array) ($summary['renames'] ?? []) as $rename) {
            if (!is_array($rename)) {
                continue;
            }
            $line = trim(CastHelper::toString($rename['from'] ?? '')) . ' -> ' . trim(CastHelper::toString($rename['to'] ?? '')) . ' [' . trim(CastHelper::toString($rename['status'] ?? '')) . ']';
            $error = trim(CastHelper::toString($rename['error'] ?? ''));
            if ($error !== '') {
                $line .= ' ' . $error;
            }
            $lines[] = $line;
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = 'Warning: ' . $warning;
            }
        }

        return [
            'level' => $errors > 0 ? 'warning' : 'message',
            'summary' => 'Historical table rename: scanned ' . $scanned . ' tables, issues ' . $issues . ', repaired ' . $repaired . ', unchanged ' . $unchanged . ', errors ' . $errors . '.',
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildTableEncodingStepResult(array $summary): array
    {
        $supported = (bool) ($summary['supported'] ?? false);
        $target = CastHelper::toString($summary['target_collation'] ?? 'utf8mb4_0900_ai_ci');
        $nativeTarget = 'utf8mb4_0900_ai_ci';
        $scanned = CastHelper::toInt($summary['scanned'] ?? 0);
        $issues = CastHelper::toInt($summary['issues'] ?? 0);
        $tableIssues = CastHelper::toInt($summary['table_issues'] ?? 0);
        $columnIssues = CastHelper::toInt($summary['column_issues'] ?? 0);
        $mixedCollationGroups = CastHelper::toInt($summary['mixed_collation_groups'] ?? 0);
        $converted = CastHelper::toInt($summary['converted'] ?? 0);
        $unchanged = CastHelper::toInt($summary['unchanged'] ?? 0);
        $errors = CastHelper::toInt($summary['errors'] ?? 0);
        $lines = [];

        if (!$supported) {
            $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_COLLATION_REPAIR_UNSUPPORTED', $nativeTarget, $target);
            return [
                'level' => 'warning',
                'summary' => Text::sprintf('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_ENCODING_SUMMARY_DETAIL', $scanned, $tableIssues, $columnIssues, $mixedCollationGroups, $converted, $unchanged, $errors, 'utf8mb4', $target),
                'lines' => $lines,
            ];
        }

        if ($target !== $nativeTarget) {
            $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_COLLATION_REPAIR_FALLBACK', $nativeTarget, $target);
        }

        foreach ((array) ($summary['tables'] ?? []) as $table) {
            if (!is_array($table)) {
                continue;
            }
            $from = trim(CastHelper::toString($table['from'] ?? ''));
            if ($from === '') {
                $from = Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            }
            $status = CastHelper::toString($table['status'] ?? '');
            $statusLabel = $status !== '' ? $status : 'unknown';

            if ($status === 'converted') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_COLLATION_REPAIR_TABLE_CONVERTED_DETAIL', CastHelper::toString($table['table'] ?? ''), $from, CastHelper::toString($table['to'] ?? $target), CastHelper::toInt($table['table_issues'] ?? 0), CastHelper::toInt($table['column_issues'] ?? 0));
            } elseif ($status === 'error') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_COLLATION_REPAIR_TABLE_ERROR_DETAIL', CastHelper::toString($table['table'] ?? ''), $from, CastHelper::toString($table['to'] ?? $target), CastHelper::toInt($table['table_issues'] ?? 0), CastHelper::toInt($table['column_issues'] ?? 0), CastHelper::toString($table['error'] ?? ''));
            } else {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_COLLATION_REPAIR_TABLE_STATUS_DETAIL', CastHelper::toString($table['table'] ?? ''), $from, CastHelper::toString($table['to'] ?? $target), $statusLabel, CastHelper::toInt($table['table_issues'] ?? 0), CastHelper::toInt($table['column_issues'] ?? 0));
            }
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_COLLATION_REPAIR_WARNING', $warning);
            }
        }

        return [
            'level' => $errors > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_ENCODING_SUMMARY_DETAIL', $scanned, $tableIssues, $columnIssues, $mixedCollationGroups, $converted, $unchanged, $errors, 'utf8mb4', $target),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildPackedDataStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['tables'] ?? []) as $table) {
            if (!is_array($table)) {
                continue;
            }
            $tableName = CastHelper::toString($table['table'] ?? '');
            $tableColumn = CastHelper::toString($table['column'] ?? '');
            $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_PACKED_MIGRATION_TABLE_SUMMARY', $tableName, $tableColumn, CastHelper::toInt($table['scanned'] ?? 0), CastHelper::toInt($table['candidates'] ?? 0), CastHelper::toInt($table['migrated'] ?? 0), CastHelper::toInt($table['unchanged'] ?? 0), CastHelper::toInt($table['errors'] ?? 0));

            foreach ((array) ($table['rows'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rowStatus = CastHelper::toString($row['status'] ?? '');
                $rowStatusLabelKey = match ($rowStatus) {
                    'migrated' => 'COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_ROW_STATUS_MIGRATED',
                    'unchanged' => 'COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_ROW_STATUS_UNCHANGED',
                    'error' => 'COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_ROW_STATUS_ERROR',
                    default => 'COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_ROW_STATUS_UNCHANGED',
                };
                $payloadType = CastHelper::toString($row['payload_type'] ?? '');
                $payloadTypeLabelKey = match ($payloadType) {
                    'json' => 'COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_FORMAT_JSON',
                    'legacy_php' => 'COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_FORMAT_LEGACY_PHP',
                    default => 'COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_FORMAT_INVALID',
                };
                $rowError = trim(CastHelper::toString($row['error'] ?? ''));
                $rowErrorSuffix = $rowError !== '' ? '; error=' . $rowError : '';
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_PACKED_MIGRATION_ROW_DETAIL', $tableName, $tableColumn, CastHelper::toInt($row['record_id'] ?? 0), CastHelper::toString($row['record_label'] ?? ''), CastHelper::toString($row['form_label'] ?? ''), Text::_($payloadTypeLabelKey), Text::_($rowStatusLabelKey), $rowErrorSuffix);
            }
        }

        return [
            'level' => CastHelper::toInt($summary['errors'] ?? 0) > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf('COM_CONTENTBUILDERNG_DB_REPAIR_WORKFLOW_PACKED_DATA_SUMMARY', CastHelper::toInt($summary['scanned'] ?? 0), CastHelper::toInt($summary['candidates'] ?? 0), CastHelper::toInt($summary['migrated'] ?? 0), CastHelper::toInt($summary['unchanged'] ?? 0), CastHelper::toInt($summary['errors'] ?? 0)),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildAuditColumnsStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['tables'] ?? []) as $table) {
            if (!is_array($table)) {
                continue;
            }
            $status = CastHelper::toString($table['status'] ?? '');
            $missing = array_map(CastHelper::toString(...), (array) ($table['missing'] ?? []));
            $added = array_map(CastHelper::toString(...), (array) ($table['added'] ?? []));
            $missingLabel = $missing !== [] ? implode(', ', $missing) : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            $addedLabel = $added !== [] ? implode(', ', $added) : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');

            if ($status === 'repaired') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_AUDIT_COLUMNS_REPAIR_TABLE_REPAIRED', CastHelper::toString($table['table'] ?? ''), $missingLabel, $addedLabel);
            } elseif ($status === 'partial') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_AUDIT_COLUMNS_REPAIR_TABLE_PARTIAL', CastHelper::toString($table['table'] ?? ''), $missingLabel, $addedLabel, CastHelper::toString($table['error'] ?? ''));
            } elseif ($status === 'error') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_AUDIT_COLUMNS_REPAIR_TABLE_ERROR', CastHelper::toString($table['table'] ?? ''), $missingLabel, CastHelper::toString($table['error'] ?? ''));
            }
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_AUDIT_COLUMNS_REPAIR_WARNING', $warning);
            }
        }

        return [
            'level' => CastHelper::toInt($summary['errors'] ?? 0) > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf('COM_CONTENTBUILDERNG_AUDIT_COLUMNS_REPAIR_SUMMARY', CastHelper::toInt($summary['scanned'] ?? 0), CastHelper::toInt($summary['issues'] ?? 0), CastHelper::toInt($summary['repaired'] ?? 0), CastHelper::toInt($summary['unchanged'] ?? 0), CastHelper::toInt($summary['errors'] ?? 0)),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildFormAuditColumnsStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['tables'] ?? []) as $table) {
            if (!is_array($table)) {
                continue;
            }
            $status = CastHelper::toString($table['status'] ?? '');
            $missing = array_map(CastHelper::toString(...), (array) ($table['missing'] ?? []));
            $added = array_map(CastHelper::toString(...), (array) ($table['added'] ?? []));
            $missingLabel = $missing !== [] ? implode(', ', $missing) : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            $addedLabel = $added !== [] ? implode(', ', $added) : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');

            if ($status === 'repaired') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_FORM_AUDIT_COLUMNS_REPAIR_TABLE_REPAIRED', CastHelper::toString($table['table'] ?? ''), $missingLabel, $addedLabel);
            } elseif ($status === 'partial') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_FORM_AUDIT_COLUMNS_REPAIR_TABLE_PARTIAL', CastHelper::toString($table['table'] ?? ''), $missingLabel, $addedLabel, CastHelper::toString($table['error'] ?? ''));
            } elseif ($status === 'error') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_FORM_AUDIT_COLUMNS_REPAIR_TABLE_ERROR', CastHelper::toString($table['table'] ?? ''), $missingLabel, CastHelper::toString($table['error'] ?? ''));
            }
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_FORM_AUDIT_COLUMNS_REPAIR_WARNING', $warning);
            }
        }

        return [
            'level' => CastHelper::toInt($summary['errors'] ?? 0) > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf('COM_CONTENTBUILDERNG_FORM_AUDIT_COLUMNS_REPAIR_SUMMARY', CastHelper::toInt($summary['scanned'] ?? 0), CastHelper::toInt($summary['issues'] ?? 0), CastHelper::toInt($summary['repaired'] ?? 0), CastHelper::toInt($summary['unchanged'] ?? 0), CastHelper::toInt($summary['errors'] ?? 0)),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildPluginDuplicateStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['groups'] ?? []) as $group) {
            if (!is_array($group)) {
                continue;
            }
            $canonicalFolder = trim(CastHelper::toString($group['canonical_folder'] ?? ''));
            $canonicalElement = trim(CastHelper::toString($group['canonical_element'] ?? ''));
            $canonicalLabel = $canonicalFolder !== '' || $canonicalElement !== ''
                ? $canonicalFolder . '/' . $canonicalElement
                : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            $removedIds = array_values(array_map(static fn($id): int => CastHelper::toInt($id), (array) ($group['removed_ids'] ?? [])));
            $removedLabel = $removedIds !== [] ? implode(', ', $removedIds) : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            $status = CastHelper::toString($group['status'] ?? '');

            if ($status === 'repaired') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_PLUGIN_DUPLICATES_REPAIR_GROUP_REPAIRED', $canonicalLabel, CastHelper::toInt($group['keep_id'] ?? 0), $removedLabel);
            } elseif ($status === 'error') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_PLUGIN_DUPLICATES_REPAIR_GROUP_ERROR', $canonicalLabel, CastHelper::toInt($group['keep_id'] ?? 0), $removedLabel, CastHelper::toString($group['error'] ?? ''));
            }
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_PLUGIN_DUPLICATES_REPAIR_WARNING', $warning);
            }
        }

        return [
            'level' => CastHelper::toInt($summary['errors'] ?? 0) > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf('COM_CONTENTBUILDERNG_PLUGIN_DUPLICATES_REPAIR_SUMMARY', CastHelper::toInt($summary['scanned'] ?? 0), CastHelper::toInt($summary['issues'] ?? 0), CastHelper::toInt($summary['repaired'] ?? 0), CastHelper::toInt($summary['unchanged'] ?? 0), CastHelper::toInt($summary['rows_removed'] ?? 0), CastHelper::toInt($summary['errors'] ?? 0)),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildHistoricalMenuStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['entries'] ?? []) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $oldTitle = trim(CastHelper::toString($entry['old_title'] ?? ''));
            $newTitle = trim(CastHelper::toString($entry['new_title'] ?? ''));
            $oldTitle = $oldTitle !== '' ? $oldTitle : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            $newTitle = $newTitle !== '' ? $newTitle : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            $status = CastHelper::toString($entry['status'] ?? '');

            if ($status === 'repaired') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_HISTORICAL_MENU_REPAIR_ENTRY_REPAIRED', CastHelper::toInt($entry['menu_id'] ?? 0), $oldTitle, $newTitle);
            } elseif ($status === 'error') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_HISTORICAL_MENU_REPAIR_ENTRY_ERROR', CastHelper::toInt($entry['menu_id'] ?? 0), $oldTitle, $newTitle, CastHelper::toString($entry['error'] ?? ''));
            }
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_HISTORICAL_MENU_REPAIR_WARNING', $warning);
            }
        }

        return [
            'level' => CastHelper::toInt($summary['errors'] ?? 0) > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf('COM_CONTENTBUILDERNG_HISTORICAL_MENU_REPAIR_SUMMARY', CastHelper::toInt($summary['scanned'] ?? 0), CastHelper::toInt($summary['issues'] ?? 0), CastHelper::toInt($summary['repaired'] ?? 0), CastHelper::toInt($summary['unchanged'] ?? 0), CastHelper::toInt($summary['errors'] ?? 0)),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<mixed> $repairSummary
     * @return array<string, list<string>|string>
     */
    private function buildBfFieldSyncStepResult(array $repairSummary): array
    {
        $scanned        = CastHelper::toInt($repairSummary['scanned'] ?? 0);
        $withChanges    = CastHelper::toInt($repairSummary['forms_with_changes'] ?? 0);
        $added          = CastHelper::toInt($repairSummary['fields_added'] ?? 0);
        $deleted        = CastHelper::toInt($repairSummary['orphans_deleted'] ?? 0);
        $errors         = CastHelper::toInt($repairSummary['errors'] ?? 0);
        $forms          = (array) ($repairSummary['forms'] ?? []);
        $warnings       = (array) ($repairSummary['warnings'] ?? []);

        $lines = [];

        foreach ($forms as $form) {
            if (!is_array($form)) {
                continue;
            }
            $formId   = CastHelper::toInt($form['form_id'] ?? 0);
            $formName = trim(CastHelper::toString($form['form_name'] ?? ''));
            $status   = trim(CastHelper::toString($form['status'] ?? ''));
            $addedCount = CastHelper::toInt($form['fields_added'] ?? 0);
            $removedCount = CastHelper::toInt($form['orphans_deleted'] ?? 0);
            $addedLabels = array_values(array_filter(array_map(CastHelper::toString(...), (array) ($form['added'] ?? []))));
            $removedLabels = array_values(array_filter(array_map(CastHelper::toString(...), (array) ($form['removed'] ?? []))));
            $line     = 'View #' . $formId . ($formName !== '' ? ' "' . $formName . '"' : '');
            if ($status === 'repaired') {
                $line .= ' — ' . $addedCount . ' missing source field' . ($addedCount !== 1 ? 's' : '') . ' added';
                if ($addedLabels !== []) {
                    $line .= ' (' . implode(', ', $addedLabels) . ')';
                }
                $line .= ', ' . $removedCount . ' orphan element' . ($removedCount !== 1 ? 's' : '') . ' deleted';
                if ($removedLabels !== []) {
                    $line .= ' (' . implode(', ', $removedLabels) . ')';
                }
                $line .= '.';
            } else {
                $line .= ' — error: ' . trim(CastHelper::toString($form['error'] ?? 'unknown'));
            }
            $lines[]  = $line;
        }

        foreach ($warnings as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = 'Warning: ' . $warning;
            }
        }

        if ($added === 0 && $deleted === 0 && $errors === 0) {
            $lines[] = 'No BF field synchronization issue found in CB views. Nothing to repair.';
        }

        $level = $errors > 0 ? 'warning' : 'message';
        $summary = match (true) {
            $errors > 0 => 'BF field sync repair completed with errors: ' . $added . ' missing field' . ($added !== 1 ? 's' : '') . ' added, ' . $deleted . ' orphan element' . ($deleted !== 1 ? 's' : '') . ' deleted across ' . $withChanges . ' view' . ($withChanges !== 1 ? 's' : '') . ' (' . $scanned . ' scanned, ' . $errors . ' error' . ($errors !== 1 ? 's' : '') . ').',
            $added > 0 || $deleted > 0 => 'BF field sync repair: ' . $added . ' missing field' . ($added !== 1 ? 's' : '') . ' added and ' . $deleted . ' orphan element' . ($deleted !== 1 ? 's' : '') . ' deleted across ' . $withChanges . ' view' . ($withChanges !== 1 ? 's' : '') . ' (' . $scanned . ' scanned).',
            default      => 'BF field sync: no synchronization issue found (' . $scanned . ' BF-linked view' . ($scanned !== 1 ? 's' : '') . ' scanned).',
        };

        return [
            'level'   => $level,
            'summary' => $summary,
            'lines'   => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildElementReferenceConsistencyStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['forms'] ?? []) as $form) {
            if (!is_array($form)) {
                continue;
            }

            $line = 'View #' . CastHelper::toInt($form['form_id'] ?? 0)
                . ($form['form_name'] !== '' ? ' "' . CastHelper::toString($form['form_name']) . '"' : '')
                . ' [' . CastHelper::toString($form['status'] ?? '') . ']'
                . ' orphans_deleted=' . CastHelper::toInt($form['orphans_deleted'] ?? 0);
            $error = trim(CastHelper::toString($form['error'] ?? ''));
            if ($error !== '') {
                $line .= ', error=' . $error;
            }
            $lines[] = $line;
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = 'Warning: ' . $warning;
            }
        }

        $scanned        = CastHelper::toInt($summary['scanned'] ?? 0);
        $formsRepaired  = CastHelper::toInt($summary['forms_with_orphans'] ?? 0);
        $deleted        = CastHelper::toInt($summary['orphans_deleted'] ?? 0);
        $unchanged      = CastHelper::toInt($summary['unchanged'] ?? 0);
        $errors         = CastHelper::toInt($summary['errors'] ?? 0);

        if ($scanned > 0 && $formsRepaired === 0 && $errors === 0) {
            return [
                'level'   => 'message',
                'summary' => Text::sprintf('COM_CONTENTBUILDERNG_ELEMENT_REFERENCE_REPAIR_UP_TO_DATE', $scanned),
                'lines'   => $lines,
            ];
        }

        return [
            'level'   => $errors > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf(
                'COM_CONTENTBUILDERNG_ELEMENT_REFERENCE_REPAIR_SUMMARY',
                $scanned,
                $formsRepaired,
                $deleted,
                $unchanged,
                $errors
            ),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildContentRecordDuplicatesStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['items'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $type = trim(CastHelper::toString($item['type'] ?? ''));
            $referenceLabel = $type . '/' . CastHelper::toInt($item['reference_id'] ?? 0) . '/' . CastHelper::toInt($item['record_id'] ?? 0);
            $removedIds = array_values(array_map(static fn($id): int => CastHelper::toInt($id), (array) ($item['removed_ids'] ?? [])));
            $removedLabel = $removedIds !== [] ? implode(', ', $removedIds) : Text::_('COM_CONTENTBUILDERNG_NOT_AVAILABLE');
            $status = CastHelper::toString($item['status'] ?? '');

            if ($status === 'repaired') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_CONTENT_RECORD_DUPLICATES_REPAIR_ITEM_REPAIRED', $referenceLabel, CastHelper::toInt($item['keep_id'] ?? 0), $removedLabel);
            } elseif ($status === 'error') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_CONTENT_RECORD_DUPLICATES_REPAIR_ITEM_ERROR', $referenceLabel, CastHelper::toInt($item['keep_id'] ?? 0), $removedLabel, CastHelper::toString($item['error'] ?? ''));
            }
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_CONTENT_RECORD_DUPLICATES_REPAIR_WARNING', $warning);
            }
        }

        return [
            'level' => CastHelper::toInt($summary['errors'] ?? 0) > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf(
                'COM_CONTENTBUILDERNG_CONTENT_RECORD_DUPLICATES_REPAIR_SUMMARY',
                CastHelper::toInt($summary['scanned'] ?? 0),
                CastHelper::toInt($summary['groups'] ?? 0),
                CastHelper::toInt($summary['rows_removed'] ?? 0),
                CastHelper::toInt($summary['unchanged'] ?? 0),
                CastHelper::toInt($summary['errors'] ?? 0)
            ),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildBfContentRecordOrphansStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['items'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $lines[] = Text::sprintf(
                'COM_CONTENTBUILDERNG_BF_CONTENT_RECORD_ORPHANS_REPAIR_ITEM',
                CastHelper::toInt($item['form_id'] ?? 0),
                CastHelper::toInt($item['candidates'] ?? 0),
                CastHelper::toInt($item['rows_removed'] ?? 0),
                CastHelper::toInt($item['unchanged'] ?? 0),
                trim(CastHelper::toString($item['error'] ?? ''))
            );
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            if (trim(CastHelper::toString($warning)) !== '') {
                $lines[] = Text::sprintf('COM_CONTENTBUILDERNG_BF_CONTENT_RECORD_ORPHANS_REPAIR_WARNING', $warning);
            }
        }

        return [
            'level' => CastHelper::toInt($summary['errors'] ?? 0) > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf(
                'COM_CONTENTBUILDERNG_BF_CONTENT_RECORD_ORPHANS_REPAIR_SUMMARY',
                CastHelper::toInt($summary['scanned'] ?? 0),
                CastHelper::toInt($summary['forms'] ?? 0),
                CastHelper::toInt($summary['rows_removed'] ?? 0),
                CastHelper::toInt($summary['unchanged'] ?? 0),
                CastHelper::toInt($summary['errors'] ?? 0)
            ),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildGeneratedArticleCategoryStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['forms'] ?? []) as $form) {
            if (!is_array($form)) {
                continue;
            }

            $line = 'View #' . CastHelper::toInt($form['form_id'] ?? 0)
                . ' "' . trim(CastHelper::toString($form['form_name'] ?? '')) . '"'
                . ' [' . CastHelper::toString($form['status'] ?? '') . ']'
                . ' category ' . CastHelper::toInt($form['from_category_id'] ?? 0)
                . ' -> ' . CastHelper::toInt($form['to_category_id'] ?? 0)
                . ', form_updated=' . (!empty($form['form_updated']) ? 'yes' : 'no')
                . ', articles_updated=' . CastHelper::toInt($form['articles_updated'] ?? 0)
                . ', assets_updated=' . CastHelper::toInt($form['assets_updated'] ?? 0)
                . ', workflows_updated=' . CastHelper::toInt($form['workflows_updated'] ?? 0);
            $error = trim(CastHelper::toString($form['error'] ?? ''));
            if ($error !== '') {
                $line .= ', error=' . $error;
            }
            $lines[] = $line;
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = 'Warning: ' . $warning;
            }
        }

        return [
            'level' => CastHelper::toInt($summary['errors'] ?? 0) > 0 ? 'warning' : 'message',
            'summary' => Text::sprintf(
                'COM_CONTENTBUILDERNG_GENERATED_ARTICLE_CATEGORIES_REPAIR_SUMMARY',
                CastHelper::toInt($summary['scanned'] ?? 0),
                CastHelper::toInt($summary['issues'] ?? 0),
                CastHelper::toInt($summary['repaired'] ?? 0),
                CastHelper::toInt($summary['unchanged'] ?? 0),
                CastHelper::toInt($summary['forms_updated'] ?? 0),
                CastHelper::toInt($summary['articles_updated'] ?? 0),
                CastHelper::toInt($summary['assets_updated'] ?? 0),
                CastHelper::toInt($summary['workflows_updated'] ?? 0),
                CastHelper::toInt($summary['errors'] ?? 0)
            ),
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildStaleLanguageFilesStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['removed'] ?? []) as $path) {
            $lines[] = 'Removed: ' . CastHelper::toString($path);
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = 'Warning: ' . $warning;
            }
        }

        $scanned  = CastHelper::toInt($summary['scanned'] ?? 0);
        $repaired = CastHelper::toInt($summary['repaired'] ?? 0);
        $errors   = CastHelper::toInt($summary['errors'] ?? 0);

        return [
            'level'   => $errors > 0 ? 'warning' : 'message',
            'summary' => $scanned === 0
                ? 'No stale ContentBuilder language file found.'
                : sprintf('%d stale language file(s) found, %d removed, %d error(s).', $scanned, $repaired, $errors),
            'lines'   => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     * @return array<string, list<string>|string>
     */
    private function buildStaleInstallerTempStepResult(array $summary): array
    {
        $lines = [];

        foreach ((array) ($summary['removed'] ?? []) as $path) {
            $lines[] = 'Removed: ' . CastHelper::toString($path);
        }

        foreach ((array) ($summary['warnings'] ?? []) as $warning) {
            $warning = trim(CastHelper::toString($warning));
            if ($warning !== '') {
                $lines[] = 'Warning: ' . $warning;
            }
        }

        $scanned  = CastHelper::toInt($summary['scanned'] ?? 0);
        $repaired = CastHelper::toInt($summary['repaired'] ?? 0);
        $errors   = CastHelper::toInt($summary['errors'] ?? 0);

        return [
            'level'   => $errors > 0 ? 'warning' : 'message',
            'summary' => $scanned === 0
                ? 'No stale Joomla installer temporary directory found.'
                : sprintf('%d stale installer temporary directory(ies) found, %d removed, %d error(s).', $scanned, $repaired, $errors),
            'lines'   => $lines,
        ];
    }

    /**
     * @param array<string, int|string> $context
     * @param list<string> $lines
     */
    private function logStructuredReport(string $title, array $lines, array $context = [], string $level = 'info'): void
    {
        $message = $title;

        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $message .= "\n- " . $line;
        }

        match ($level) {
            'warning', 'warn' => Logger::warning($message, $context),
            'error', 'danger' => Logger::error($message, $context),
            default => Logger::info($message, $context),
        };
    }

    /**
     * @param array<int, mixed> $items
     * @param callable(array<mixed>, int): ?string $formatter
     */
    private function logStructuredSection(string $title, array $items, callable $formatter): void
    {
        $lines = [];

        foreach (array_values($items) as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $line = $formatter($item, $index);
            if (is_string($line) && trim($line) !== '') {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            return;
        }

        $this->logStructuredReport($title, $lines);
    }

    private function localNow(): string
    {
        $offset = CastHelper::toString($this->app->get('offset', 'UTC'));

        try {
            $timezone = new \DateTimeZone($offset !== '' ? $offset : 'UTC');
        } catch (\Throwable) {
            $timezone = new \DateTimeZone('UTC');
        }

        return (new \DateTimeImmutable('now', $timezone))->format('Y-m-d H:i:s');
    }
}
