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
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\XmlReaderHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

class ConfigImportService
{
    public const MODE_MERGE = 'merge';
    public const MODE_REPLACE = 'replace';

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly CMSApplicationInterface $app,
        private readonly DatatableService $datatableService
    ) {
    }

    /**
     * Names of the options declared in the component's config.xml.
     *
     * @return list<string>
     */
    public static function componentParamKeys(string $configFile): array
    {
        if (!is_file($configFile)) {
            return [];
        }

        $xml = XmlReaderHelper::loadFile($configFile);

        if ($xml === null) {
            return [];
        }

        $keys = [];

        foreach ($xml->xpath('//field[@name]') ?: [] as $field) {
            $name = (string) $field['name'];

            if ($name !== '' && $name !== 'rules') {
                $keys[] = $name;
            }
        }

        return array_values(array_unique($keys));
    }

    /** @return array<mixed> */
    private function sectionList(mixed $section, string $key): array
    {
        return is_array($section) && is_array($section[$key] ?? null) ? $section[$key] : [];
    }

    /**
     * @param array<mixed> $payload
     * @param array<mixed> $selectedFormNames
     * @param array<mixed> $selectedSections
     * @param array<mixed> $selectedStorageContentNames
     * @param array<mixed> $selectedStorageNames
     * @return array<mixed>
     */
    public function filterPayload(
        array $payload,
        array $selectedSections,
        array $selectedFormNames,
        array $selectedStorageNames,
        array $selectedStorageContentNames = []
    ): array {
        $dataSections = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        if (in_array('forms', $selectedSections, true) && $selectedFormNames !== []) {
            $formRows = $this->sectionList($dataSections['forms'] ?? null, 'rows');
            $selectedFormMap = array_fill_keys(array_map(CastHelper::toString(...), $selectedFormNames), true);
            $selectedFormIds = [];
            $filteredFormRows = [];

            foreach ($formRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $formName = trim(CastHelper::toString($row['name'] ?? ''));
                if ($formName === '' || !isset($selectedFormMap[$formName])) {
                    continue;
                }
                $filteredFormRows[] = $row;
                $rowId = CastHelper::toInt($row['id'] ?? 0);
                if ($rowId > 0) {
                    $selectedFormIds[$rowId] = true;
                }
            }

            if (isset($dataSections['forms']) && is_array($dataSections['forms'])) {
                $dataSections['forms']['rows'] = $filteredFormRows;
                $dataSections['forms']['row_count'] = count($filteredFormRows);
            }

            $sourceFormIds = array_keys($selectedFormIds);
            foreach (ConfigExportService::FORM_DEPENDENT_SECTIONS as $sectionKey) {
                $rows = $this->sectionList($dataSections[$sectionKey] ?? null, 'rows');
                $filteredRows = [];
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $formId = CastHelper::toInt($row['form_id'] ?? 0);
                    if ($formId > 0 && isset($selectedFormIds[$formId])) {
                        $filteredRows[] = $row;
                    }
                }
                if (isset($dataSections[$sectionKey]) && is_array($dataSections[$sectionKey])) {
                    $dataSections[$sectionKey]['rows'] = $filteredRows;
                    $dataSections[$sectionKey]['row_count'] = count($filteredRows);
                }
            }

            if (isset($payload['filters']) && is_array($payload['filters'])) {
                $payload['filters']['form_ids'] = array_map('intval', $sourceFormIds);
            }
        }

        if (in_array('storages', $selectedSections, true) && $selectedStorageNames !== []) {
            // Views may use a storage that is left out of the import: keep the
            // names needed to find it on this site.
            $payload['storage_references'] = [
                'storages' => $dataSections['storages'] ?? null,
                'storage_fields' => $dataSections['storage_fields'] ?? null,
            ];

            $storageRows = $this->sectionList($dataSections['storages'] ?? null, 'rows');
            $selectedStorageMap = array_fill_keys(array_map(CastHelper::toString(...), $selectedStorageNames), true);
            $selectedStorageIds = [];
            $filteredStorageRows = [];

            foreach ($storageRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $storageName = trim(CastHelper::toString($row['name'] ?? ''));
                if ($storageName === '' || !isset($selectedStorageMap[$storageName])) {
                    continue;
                }
                $filteredStorageRows[] = $row;
                $rowId = CastHelper::toInt($row['id'] ?? 0);
                if ($rowId > 0) {
                    $selectedStorageIds[$rowId] = true;
                }
            }

            if (isset($dataSections['storages']) && is_array($dataSections['storages'])) {
                $dataSections['storages']['rows'] = $filteredStorageRows;
                $dataSections['storages']['row_count'] = count($filteredStorageRows);
            }

            $storageFieldRows = $this->sectionList($dataSections['storage_fields'] ?? null, 'rows');
            $filteredFieldRows = [];
            foreach ($storageFieldRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $storageId = CastHelper::toInt($row['storage_id'] ?? 0);
                if ($storageId > 0 && isset($selectedStorageIds[$storageId])) {
                    $filteredFieldRows[] = $row;
                }
            }

            if (isset($dataSections['storage_fields']) && is_array($dataSections['storage_fields'])) {
                $dataSections['storage_fields']['rows'] = $filteredFieldRows;
                $dataSections['storage_fields']['row_count'] = count($filteredFieldRows);
            }

            if (isset($payload['filters']) && is_array($payload['filters'])) {
                $payload['filters']['storage_ids'] = array_map('intval', array_keys($selectedStorageIds));
            }

            $storageContentStorages = $this->sectionList($dataSections['storage_content'] ?? null, 'storages');
            $filteredContentStorages = [];
            foreach ($storageContentStorages as $storageContentEntry) {
                if (!is_array($storageContentEntry)) {
                    continue;
                }
                $storageId = CastHelper::toInt($storageContentEntry['storage_id'] ?? 0);
                if ($storageId > 0 && isset($selectedStorageIds[$storageId])) {
                    $filteredContentStorages[] = $storageContentEntry;
                }
            }

            if (isset($dataSections['storage_content']) && is_array($dataSections['storage_content'])) {
                if ($selectedStorageContentNames !== []) {
                    $selectedStorageContentMap = array_fill_keys(array_map(CastHelper::toString(...), $selectedStorageContentNames), true);
                    $filteredContentStorages = array_values(array_filter(
                        $filteredContentStorages,
                        static fn(array $entry): bool => isset($selectedStorageContentMap[(string) ($entry['storage_name'] ?? '')])
                    ));
                } else {
                    $filteredContentStorages = [];
                }

                $dataSections['storage_content']['storages'] = $filteredContentStorages;
                $dataSections['storage_content']['row_count'] = array_sum(array_map(
                    static fn(array $entry): int => (int) ($entry['row_count'] ?? 0),
                    $filteredContentStorages
                ));
            }
        }

        $payload['data'] = $dataSections;
        return $payload;
    }

    /**
     * @param array<mixed> $payload
     * @param array<mixed> $selectedSections
     * @return array{status: string, tables: int, rows: int, details: list<string>, highlights: list<string>, warnings: list<string>}
     */
    public function applyPayload(array $payload, array $selectedSections, string $importMode): array
    {
        $db = $this->db;
        $tableRowsImported = 0;
        $tablesImported = 0;
        $details = [];
        $warnings = [];
        $incompleteStorages = [];

        // Views reference storages by ID, so storages must be resolved first.
        if (in_array('storages', $selectedSections, true)) {
            $selectedSections = array_values(array_unique(array_merge(['storages'], array_map(CastHelper::toString(...), $selectedSections))));
        }

        $dataSections = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        // Backward compatibility with older export format.
        if ($dataSections === []) {
            if (isset($payload['component_params']) && is_array($payload['component_params'])) {
                $dataSections['component_params'] = [
                    'type' => 'component_params',
                    'params' => $payload['component_params'],
                ];
            }

            $legacyTables = is_array($payload['tables'] ?? null) ? $payload['tables'] : [];
            foreach ($legacyTables as $tableEntry) {
                if (!is_array($tableEntry)) {
                    continue;
                }
                $legacyTableAlias = CastHelper::toString($tableEntry['table'] ?? '');
                $legacyRows = is_array($tableEntry['rows'] ?? null) ? $tableEntry['rows'] : [];
                foreach (ConfigExportService::EXPORT_SECTIONS as $sectionKey => $sectionConfig) {
                    if ($sectionConfig['type'] !== 'table') {
                        continue;
                    }
                    if ((string) ($sectionConfig['table'] ?? '') === $legacyTableAlias) {
                        $dataSections[$sectionKey] = [
                            'type' => 'table',
                            'table' => $legacyTableAlias,
                            'rows' => $legacyRows,
                        ];
                    }
                }
            }
        }

        $db->transactionStart();

        try {
            foreach ($selectedSections as $sectionKey) {
                if ($sectionKey === 'component_params') {
                    $sectionPayload = $dataSections['component_params'] ?? null;
                    if (!is_array($sectionPayload)) {
                        $details[] = Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_SECTION_MISSING', 'component_params');
                        continue;
                    }

                    // Only the options the component declares are imported.
                    $params = array_intersect_key(
                        is_array($sectionPayload['params'] ?? null) ? $sectionPayload['params'] : [],
                        array_flip(self::componentParamKeys(JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/config.xml'))
                    );
                    $query = $db->getQuery(true)
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params)))
                        ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                        ->where($db->quoteName('element') . ' = ' . $db->quote('com_contentbuilderng'));
                    $db->setQuery($query);
                    $db->execute();
                    $details[] = Text::_('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_PARAMS_UPDATED');
                    continue;
                }

                if ($sectionKey === 'forms') {
                    $references = is_array($payload['storage_references'] ?? null)
                        ? $payload['storage_references']
                        : $dataSections;
                    $summary = $this->importFormsConfiguration($db, $dataSections, $references, $importMode);
                    $tableRowsImported += $summary['rows'];
                    $tablesImported += $summary['tables'];
                    $details = array_merge($details, $summary['details']);
                    $warnings = array_merge($warnings, $summary['warnings']);
                    continue;
                }

                if ($sectionKey === 'storages') {
                    $summary = $this->importStoragesConfiguration($db, $dataSections, $importMode);
                    $tableRowsImported += $summary['rows'];
                    $tablesImported += $summary['tables'];
                    $details = array_merge($details, $summary['details']);
                    $incompleteStorages = $summary['incomplete'];
                }
            }

            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();
            throw $e;
        }

        // MySQL commits implicitly on CREATE/ALTER TABLE, so missing tables and
        // columns are only added once the configuration itself is saved.
        foreach ($incompleteStorages as $storageId => $storageName) {
            $contentImported = $this->restoreStorageTable($db, $storageId, $storageName, $dataSections, $importMode);
            if ($contentImported > 0) {
                $tableRowsImported += $contentImported;
                $details[] = Text::plural('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TABLE_IMPORTED', $contentImported, 'storage_content (' . $storageName . ')');
            }
        }

        $details = array_merge($details, $warnings);

        return [
            'status' => 'ok',
            'tables' => $tablesImported,
            'rows' => $tableRowsImported,
            'details' => $details,
            'highlights' => array_values(array_filter(
                $details,
                static fn(string $detail): bool => str_starts_with($detail, '[UPDATED] ')
            )),
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<mixed> $selectedSections
     * @param array<mixed> $summary
     */
    public function logReport(array $summary, array $selectedSections, string $importMode): void
    {
        $details = array_values(array_filter(
            array_map(CastHelper::toString(...), (array) ($summary['details'] ?? [])),
            static fn(string $detail): bool => trim($detail) !== ''
        ));

        Logger::info('Configuration import completed', [
            'mode' => $importMode,
            'status' => CastHelper::toString($summary['status'] ?? 'ok'),
            'sections' => array_values($selectedSections),
            'tables' => CastHelper::toInt($summary['tables'] ?? 0),
            'rows' => CastHelper::toInt($summary['rows'] ?? 0),
            'details_count' => count($details),
            'highlights_count' => count((array) ($summary['highlights'] ?? [])),
        ]);

        foreach ($details as $detail) {
            Logger::info('Configuration import detail', [
                'mode' => $importMode,
                'detail' => $detail,
            ]);
        }

        foreach ((array) ($summary['highlights'] ?? []) as $highlight) {
            $highlight = trim(CastHelper::toString($highlight));
            if ($highlight === '') {
                continue;
            }
            Logger::warning('Configuration import updated template/script', [
                'mode' => $importMode,
                'detail' => $highlight,
            ]);
        }
    }

    /**
     * @param array<mixed> $dataSections
     * @param array<mixed> $references Storage sections of the file, before any selection
     * @return array{tables: int, rows: int, details: list<string>, warnings: list<string>}
     */
    private function importFormsConfiguration(DatabaseInterface $db, array $dataSections, array $references, string $importMode): array
    {
        $details = [];
        $tables = 0;
        $rows = 0;

        $formsPayload = $dataSections['forms'] ?? null;
        if (!is_array($formsPayload)) {
            return [
                'tables' => 0,
                'rows' => 0,
                'details' => [Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_SECTION_MISSING', 'forms')],
                'warnings' => [],
            ];
        }

        $formRows = is_array($formsPayload['rows'] ?? null) ? $formsPayload['rows'] : [];
        $sourceStorageNames = $this->indexNames($references['storages'] ?? null);
        $storageIds = $this->findStorageIds($db, $sourceStorageNames);
        $referenceMap = new StorageReferenceMap(
            $storageIds,
            $this->findStorageFieldIds($db, $references['storage_fields'] ?? null, $storageIds)
        );
        $warnings = $this->findUnresolvedStorages($db, $formRows, $sourceStorageNames, $storageIds);
        $formRows = $referenceMap->remapForms($formRows);
        $formRows = (new FormCategoryService($db))->remapImportedForms($formRows);
        [$formIdMap, $formsImported, $formHighlights] = $this->importRowsByNaturalKey($db, '#__contentbuilderng_forms', $formRows, ['name'], [], $importMode, true);
        $tables++;
        $rows += $formsImported;
        $details[] = Text::plural('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TABLE_IMPORTED', $formsImported, '#__contentbuilderng_forms');
        foreach ($formHighlights as $formHighlight) {
            $details[] = CastHelper::toString($formHighlight);
        }

        if ($formIdMap === []) {
            return ['tables' => $tables, 'rows' => $rows, 'details' => $details, 'warnings' => $warnings];
        }

        $targetFormIds = array_values(array_unique(array_map(CastHelper::toInt(...), array_values($formIdMap))));
        if ($importMode === self::MODE_REPLACE && $targetFormIds !== []) {
            $this->deleteRowsByIds($db, '#__contentbuilderng_elements', 'form_id', $targetFormIds);
            $this->deleteRowsByIds($db, '#__contentbuilderng_list_states', 'form_id', $targetFormIds);
            $this->deleteRowsByIds($db, '#__contentbuilderng_resource_access', 'form_id', $targetFormIds);
        } else {
            $movedFormIds = array_intersect_key($formIdMap, array_flip($referenceMap->movedFormIds()));
            $this->repointOrphanElements($db, array_map(CastHelper::toInt(...), array_values($movedFormIds)), $referenceMap->changedFieldIds());
        }

        $elementsPayload = $dataSections['elements'] ?? null;
        if (is_array($elementsPayload)) {
            $elementRows = $this->remapRowsForeignKey(
                $referenceMap->remapElements(is_array($elementsPayload['rows'] ?? null) ? $elementsPayload['rows'] : []),
                'form_id',
                $formIdMap
            );
            [, $elementsImported] = $this->importRowsByNaturalKey($db, '#__contentbuilderng_elements', $elementRows, ['form_id', 'reference_id'], [], $importMode, false);
            $tables++;
            $rows += $elementsImported;
            $details[] = Text::plural('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TABLE_IMPORTED', $elementsImported, '#__contentbuilderng_elements');
            foreach ($referenceMap->skippedElements() as $formName => $skippedCount) {
                $warnings[] = Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_WARNING_FIELDS_SKIPPED', $formName, $skippedCount);
            }
        } else {
            $details[] = Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_SECTION_MISSING', 'elements');
        }

        $listStatesPayload = $dataSections['list_states'] ?? null;
        if (is_array($listStatesPayload)) {
            $listStateRows = $this->remapRowsForeignKey(
                is_array($listStatesPayload['rows'] ?? null) ? $listStatesPayload['rows'] : [],
                'form_id',
                $formIdMap
            );
            [, $listStatesImported] = $this->importRowsByNaturalKey($db, '#__contentbuilderng_list_states', $listStateRows, ['form_id', 'title'], [], $importMode, true);
            $tables++;
            $rows += $listStatesImported;
            $details[] = Text::plural('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TABLE_IMPORTED', $listStatesImported, '#__contentbuilderng_list_states');
        } else {
            $details[] = Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_SECTION_MISSING', 'list_states');
        }

        $resourceAccessPayload = $dataSections['resource_access'] ?? null;
        if (is_array($resourceAccessPayload)) {
            $resourceRows = $this->remapRowsForeignKey(
                $referenceMap->remapResourceAccess(is_array($resourceAccessPayload['rows'] ?? null) ? $resourceAccessPayload['rows'] : []),
                'form_id',
                $formIdMap
            );
            [, $resourceImported] = $this->importRowsByNaturalKey($db, '#__contentbuilderng_resource_access', $resourceRows, ['type', 'element_id', 'resource_id'], ['form_id', 'hits'], $importMode, false);
            $tables++;
            $rows += $resourceImported;
            $details[] = Text::plural('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TABLE_IMPORTED', $resourceImported, '#__contentbuilderng_resource_access');
        } else {
            $details[] = Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_SECTION_MISSING', 'resource_access');
        }

        return ['tables' => $tables, 'rows' => $rows, 'details' => $details, 'warnings' => $warnings];
    }

    /**
     * @param array<mixed> $dataSections
     * @return array{tables: int, rows: int, details: list<string>, incomplete: array<int, string>}
     */
    private function importStoragesConfiguration(DatabaseInterface $db, array $dataSections, string $importMode): array
    {
        $details = [];
        $tables = 0;
        $rows = 0;

        $storagesPayload = $dataSections['storages'] ?? null;
        if (!is_array($storagesPayload)) {
            return [
                'tables' => 0,
                'rows' => 0,
                'details' => [Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_SECTION_MISSING', 'storages')],
                'incomplete' => [],
            ];
        }

        $storageRows = is_array($storagesPayload['rows'] ?? null) ? $storagesPayload['rows'] : [];
        [$storageIdMap, $storagesImported] = $this->importRowsByNaturalKey($db, '#__contentbuilderng_storages', $storageRows, ['name'], [], $importMode, true);
        $tables++;
        $rows += $storagesImported;
        $details[] = Text::plural('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TABLE_IMPORTED', $storagesImported, '#__contentbuilderng_storages');

        if ($storageIdMap === []) {
            return ['tables' => $tables, 'rows' => $rows, 'details' => $details, 'incomplete' => []];
        }

        $targetStorageIds = array_values(array_unique(array_map(CastHelper::toInt(...), array_values($storageIdMap))));
        $storageFieldsPayload = $dataSections['storage_fields'] ?? null;
        if (is_array($storageFieldsPayload)) {
            $fieldRows = $this->remapRowsForeignKey(
                is_array($storageFieldsPayload['rows'] ?? null) ? $storageFieldsPayload['rows'] : [],
                'storage_id',
                $storageIdMap
            );
            if ($importMode === self::MODE_REPLACE) {
                $this->deleteAbsentStorageFields($db, $targetStorageIds, $fieldRows);
            }
            [, $fieldsImported] = $this->importRowsByNaturalKey($db, '#__contentbuilderng_storage_fields', $fieldRows, ['storage_id', 'name'], [], $importMode, true);
            $tables++;
            $rows += $fieldsImported;
            $details[] = Text::plural('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TABLE_IMPORTED', $fieldsImported, '#__contentbuilderng_storage_fields');
        } else {
            $details[] = Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_SECTION_MISSING', 'storage_fields');
        }

        $incomplete = $this->findIncompleteStorages($db, $targetStorageIds);
        $storageContentPayload = $dataSections['storage_content'] ?? null;
        if (is_array($storageContentPayload)) {
            $contentImported = $this->importStorageContent($db, $storageContentPayload, $importMode, excludedNames: array_values($incomplete));
            $rows += $contentImported;
            $details[] = Text::plural('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TABLE_IMPORTED', $contentImported, 'storage_content');
        }

        return ['tables' => $tables, 'rows' => $rows, 'details' => $details, 'incomplete' => $incomplete];
    }

    /**
     * Creates the missing data table or columns of an imported storage, then
     * restores its content.
     *
     * @param array<mixed> $dataSections
     */
    private function restoreStorageTable(DatabaseInterface $db, int $storageId, string $storageName, array $dataSections, string $importMode): int
    {
        try {
            $this->datatableService->createForStorage($storageId);
            $this->datatableService->syncColumnsFromFields($storageId);

            $storageContentPayload = $dataSections['storage_content'] ?? null;
            if (!is_array($storageContentPayload)) {
                return 0;
            }

            $db->transactionStart();
            try {
                $imported = $this->importStorageContent($db, $storageContentPayload, $importMode, onlyName: $storageName);
                $db->transactionCommit();
            } catch (\Throwable $e) {
                $db->transactionRollback();
                throw $e;
            }

            return $imported;
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_STORAGE_RESTORE_FAILED', $storageName, $e->getMessage()),
                0,
                $e
            );
        }
    }

    /**
     * Internal storages whose data table, or one of its field columns, is missing.
     *
     * @param list<int> $storageIds
     * @return array<int, string>
     */
    private function findIncompleteStorages(DatabaseInterface $db, array $storageIds): array
    {
        if ($storageIds === []) {
            return [];
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'name']))
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('id') . ' IN (' . implode(',', $storageIds) . ')')
            ->where($db->quoteName('bytable') . ' = 0');
        $db->setQuery($query);
        $storages = $this->indexNames(['rows' => $db->loadAssocList()]);

        $existingTables = array_map('strtolower', (array) $db->getTableList());
        $exportService = new ConfigExportService($db);
        $incomplete = [];

        foreach ($storages as $storageId => $storageName) {
            $tableAlias = $exportService->resolveStorageTableAlias($db, $existingTables, $storageName);
            if ($tableAlias === null) {
                $incomplete[$storageId] = $storageName;
                continue;
            }

            $columns = array_map('strtolower', array_map('strval', array_keys((array) $db->getTableColumns($tableAlias, false))));
            $query = $db->getQuery(true)
                ->select($db->quoteName('name'))
                ->from($db->quoteName('#__contentbuilderng_storage_fields'))
                ->where($db->quoteName('storage_id') . ' = ' . $storageId);
            $db->setQuery($query);
            $fieldNames = array_map('strtolower', array_map(CastHelper::toString(...), (array) $db->loadColumn()));

            if (array_diff($fieldNames, $columns) !== []) {
                $incomplete[$storageId] = $storageName;
            }
        }

        return $incomplete;
    }

    /**
     * Removes the fields missing from the file. The others keep their ID, which
     * the views of this site refer to.
     *
     * @param list<int> $storageIds
     * @param list<array<mixed>> $fieldRows
     */
    private function deleteAbsentStorageFields(DatabaseInterface $db, array $storageIds, array $fieldRows): void
    {
        $keptNames = [];
        foreach ($fieldRows as $row) {
            $name = $row['name'] ?? null;
            if (is_string($name) && $name !== '') {
                $keptNames[StorageReferenceMap::toId($row['storage_id'] ?? null)][] = (string) $db->quote($name);
            }
        }

        foreach ($storageIds as $storageId) {
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__contentbuilderng_storage_fields'))
                ->where($db->quoteName('storage_id') . ' = ' . $storageId);
            if (isset($keptNames[$storageId])) {
                $query->where($db->quoteName('name') . ' NOT IN (' . implode(',', $keptNames[$storageId]) . ')');
            }
            $db->setQuery($query);
            $db->execute();
        }
    }

    /** @return array<int, string> Name of each row of a file section, by ID */
    private function indexNames(mixed $section): array
    {
        $rows = is_array($section) && is_array($section['rows'] ?? null) ? $section['rows'] : [];
        $names = [];

        foreach ($rows as $row) {
            $id = is_array($row) ? StorageReferenceMap::toId($row['id'] ?? null) : 0;
            $name = is_array($row) ? ($row['name'] ?? null) : null;
            if ($id > 0 && is_string($name) && trim($name) !== '') {
                $names[$id] = trim($name);
            }
        }

        return $names;
    }

    /**
     * @param array<int, string> $sourceNames
     * @return array<int, int> Source storage ID => storage ID on this site
     */
    private function findStorageIds(DatabaseInterface $db, array $sourceNames): array
    {
        $ids = [];
        foreach ($sourceNames as $sourceId => $name) {
            $targetId = $this->findRowIdByColumns($db, '#__contentbuilderng_storages', ['name' => $name]);
            if ($targetId > 0) {
                $ids[$sourceId] = $targetId;
            }
        }

        return $ids;
    }

    /**
     * @param array<int, int> $storageIds
     * @return array<int, int> Source field ID => field ID on this site
     */
    private function findStorageFieldIds(DatabaseInterface $db, mixed $section, array $storageIds): array
    {
        $rows = is_array($section) && is_array($section['rows'] ?? null) ? $section['rows'] : [];
        $names = $this->indexNames($section);
        $ids = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $sourceId = StorageReferenceMap::toId($row['id'] ?? null);
            $storageId = $storageIds[StorageReferenceMap::toId($row['storage_id'] ?? null)] ?? 0;
            if ($storageId === 0 || !isset($names[$sourceId])) {
                continue;
            }

            $targetId = $this->findRowIdByColumns(
                $db,
                '#__contentbuilderng_storage_fields',
                ['storage_id' => $storageId, 'name' => $names[$sourceId]]
            );
            if ($targetId > 0) {
                $ids[$sourceId] = $targetId;
            }
        }

        return $ids;
    }

    /**
     * @param array<mixed> $formRows
     * @param array<int, string> $sourceStorageNames
     * @param array<int, int> $storageIds
     * @return list<string> One warning per view whose storage is not on this site
     */
    private function findUnresolvedStorages(DatabaseInterface $db, array $formRows, array $sourceStorageNames, array $storageIds): array
    {
        $warnings = [];

        foreach ($formRows as $row) {
            if (!is_array($row) || ($row['type'] ?? null) !== 'com_contentbuilderng') {
                continue;
            }

            $storageId = StorageReferenceMap::toId($row['reference_id'] ?? null);
            if ($storageId === 0 || isset($storageIds[$storageId])) {
                continue;
            }

            // The file names a storage this site does not have, or gives no name
            // and the ID is unknown here.
            if (
                isset($sourceStorageNames[$storageId])
                || $this->findRowIdByColumns($db, '#__contentbuilderng_storages', ['id' => $storageId]) === 0
            ) {
                $formName = $row['name'] ?? '';
                $warnings[] = Text::sprintf(
                    'COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_WARNING_STORAGE_MISSING',
                    is_string($formName) ? $formName : '',
                    $sourceStorageNames[$storageId] ?? '#' . $storageId
                );
            }
        }

        return $warnings;
    }

    /**
     * Existing view elements still pointing to a deleted field follow the field
     * that replaces it, instead of staying next to a second imported copy.
     *
     * @param list<int> $formIds
     * @param array<int, int> $fieldIds
     */
    private function repointOrphanElements(DatabaseInterface $db, array $formIds, array $fieldIds): void
    {
        foreach ($fieldIds as $oldId => $newId) {
            if ($this->findRowIdByColumns($db, '#__contentbuilderng_storage_fields', ['id' => $oldId]) > 0) {
                continue;
            }

            foreach ($formIds as $formId) {
                $elementId = $this->findRowIdByColumns($db, '#__contentbuilderng_elements', ['form_id' => $formId, 'reference_id' => $oldId]);
                if (
                    $elementId > 0
                    && $this->findRowIdByColumns($db, '#__contentbuilderng_elements', ['form_id' => $formId, 'reference_id' => $newId]) === 0
                ) {
                    $this->updateRowById($db, '#__contentbuilderng_elements', $elementId, ['reference_id' => $newId]);
                }
            }
        }
    }

    /**
     * @param array<mixed> $storageContentPayload
     * @param list<string> $excludedNames
     */
    private function importStorageContent(
        DatabaseInterface $db,
        array $storageContentPayload,
        string $importMode,
        array $excludedNames = [],
        ?string $onlyName = null
    ): int {
        $entries = is_array($storageContentPayload['storages'] ?? null) ? $storageContentPayload['storages'] : [];
        $imported = 0;
        $existingTables = array_map('strtolower', (array) $db->getTableList());
        $exportService = new ConfigExportService($this->db);

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $sourceStorageName = trim(CastHelper::toString($entry['storage_name'] ?? ''));
            if ($sourceStorageName === '') {
                continue;
            }

            $query = $db->getQuery(true)
                ->select([$db->quoteName('id'), $db->quoteName('name'), $db->quoteName('bytable')])
                ->from($db->quoteName('#__contentbuilderng_storages'))
                ->where($db->quoteName('name') . ' = ' . $db->quote($sourceStorageName))
                ->setLimit(1);
            $db->setQuery($query);
            $storage = (array) $db->loadAssoc();

            $storageName = trim((string) ($storage['name'] ?? ''));
            $isBytable = (int) ($storage['bytable'] ?? 0) > 0;
            if ($storageName === '' || $isBytable) {
                continue;
            }

            if (in_array($storageName, $excludedNames, true) || ($onlyName !== null && $storageName !== $onlyName)) {
                continue;
            }

            $tableAlias = $exportService->resolveStorageTableAlias($db, $existingTables, $storageName);
            if ($tableAlias === null) {
                continue;
            }

            $rows = is_array($entry['rows'] ?? null) ? $entry['rows'] : [];
            if ($rows === []) {
                continue;
            }

            $imported += $this->importConfigTableRows($db, $tableAlias, $rows, $importMode, (int) ($storage['id'] ?? 0));
        }

        return $imported;
    }

    /** @param array<mixed> $rows */
    private function importConfigTableRows(DatabaseInterface $db, string $tableAlias, array $rows, string $importMode, int $storageId): int
    {
        $columns = array_keys((array) $db->getTableColumns($tableAlias, false));
        if ($columns === []) {
            return 0;
        }

        if ($importMode === self::MODE_REPLACE) {
            $deleteQuery = $db->getQuery(true)->delete($db->quoteName($tableAlias));
            $db->setQuery($deleteQuery);
            $db->execute();
        }

        $imported = 0;
        $hasIdColumn = in_array('id', $columns, true);

        foreach ($rows as $rowIndex => $row) {
            if (!is_array($row)) {
                continue;
            }

            // MySQL column names are case-insensitive, array keys are not.
            $row = array_change_key_case($row, CASE_LOWER);
            $filtered = [];
            foreach ($columns as $columnName) {
                $key = strtolower((string) $columnName);
                if (array_key_exists($key, $row)) {
                    $filtered[$columnName] = $row[$key];
                }
            }

            if ($filtered === []) {
                continue;
            }

            if (array_key_exists('storage_id', $filtered)) {
                $filtered['storage_id'] = $storageId;
            }

            try {
                if ($importMode === self::MODE_MERGE && $hasIdColumn && array_key_exists('id', $filtered)) {
                    $rowId = (int) $filtered['id'];
                    if ($rowId > 0) {
                        $existsQuery = $db->getQuery(true)
                            ->select('1')
                            ->from($db->quoteName($tableAlias))
                            ->where($db->quoteName('id') . ' = ' . $rowId)
                            ->setLimit(1);
                        $db->setQuery($existsQuery);
                        $exists = (int) $db->loadResult() === 1;

                        if ($exists) {
                            $updateQuery = $db->getQuery(true)->update($db->quoteName($tableAlias));
                            $setCount = 0;
                            foreach ($filtered as $columnName => $value) {
                                if ($columnName === 'id') {
                                    continue;
                                }
                                $updateQuery->set($db->quoteName($columnName) . ' = ' . ($value === null ? 'NULL' : $db->quote((string) $value)));
                                $setCount++;
                            }
                            if ($setCount > 0) {
                                $updateQuery->where($db->quoteName('id') . ' = ' . $rowId);
                                $db->setQuery($updateQuery);
                                $db->execute();
                            }
                            $imported++;
                            continue;
                        }
                    }
                }

                $insertQuery = $db->getQuery(true)
                    ->insert($db->quoteName($tableAlias))
                    ->columns(array_map([$db, 'quoteName'], array_keys($filtered)));
                $values = [];
                foreach ($filtered as $value) {
                    $values[] = $value === null ? 'NULL' : $db->quote((string) $value);
                }
                $insertQuery->values(implode(',', $values));
                $db->setQuery($insertQuery);
                $db->execute();
                $imported++;
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_ROW_ERROR', $tableAlias, ((int) $rowIndex) + 1, $e->getMessage())
                );
            }
        }

        return $imported;
    }

    /**
     * @param list<string> $extraUpdateColumns
     * @param list<string> $keyColumns
     * @param array<mixed> $rows
     * @return array{array<int, mixed>, int, list<mixed>}
     */
    private function importRowsByNaturalKey(
        DatabaseInterface $db,
        string $tableAlias,
        array $rows,
        array $keyColumns,
        array $extraUpdateColumns,
        string $importMode,
        bool $trackSourceIds
    ): array {
        $columns = array_keys((array) $db->getTableColumns($tableAlias, false));
        if ($columns === []) {
            return [[], 0, []];
        }

        $trackedIds = [];
        $imported = 0;
        $highlights = [];
        $hasIdColumn = in_array('id', $columns, true);

        foreach ($rows as $rowIndex => $row) {
            if (!is_array($row)) {
                continue;
            }

            $filtered = [];
            foreach ($columns as $columnName) {
                if (array_key_exists($columnName, $row)) {
                    $filtered[$columnName] = $row[$columnName];
                }
            }

            if ($filtered === []) {
                continue;
            }

            $keyValues = [];
            foreach ($keyColumns as $keyColumn) {
                $keyValue = $filtered[$keyColumn] ?? null;
                if ($keyValue === null || $keyValue === '') {
                    throw new \RuntimeException(
                        Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_ROW_ERROR', $tableAlias, ((int) $rowIndex) + 1, 'Missing natural key "' . $keyColumn . '"')
                    );
                }
                $keyValues[$keyColumn] = $keyValue;
            }

            try {
                $existingRow = $this->findRowByColumns($db, $tableAlias, $keyValues);
                $existingId = $this->findRowIdByColumns($db, $tableAlias, $keyValues);
                $sourceId = CastHelper::toInt($filtered['id'] ?? 0);

                if ($existingId > 0) {
                    $updateData = $filtered;
                    unset($updateData['id']);
                    $updateData = $this->stripManagedAuditColumns($tableAlias, $updateData);

                    if ($importMode === self::MODE_MERGE && $extraUpdateColumns !== []) {
                        $allowedUpdateColumns = array_fill_keys(array_merge($keyColumns, $extraUpdateColumns), true);
                        $updateData = array_intersect_key($updateData, $allowedUpdateColumns);
                    }

                    if ($trackSourceIds && $sourceId > 0 && $hasIdColumn) {
                        $trackedIds[$sourceId] = $existingId;
                    }

                    if ($this->rowHasDifferences($existingRow, $updateData)) {
                        $rowHighlights = $this->collectTemplateScriptHighlights($tableAlias, $existingRow, $updateData, $keyValues);
                        $updateData = $this->applyAuditColumns($tableAlias, $updateData, false);
                        if ($hasIdColumn) {
                            $this->updateRowById($db, $tableAlias, $existingId, $updateData);
                        } else {
                            $this->updateRowByColumns($db, $tableAlias, $keyValues, $updateData);
                        }
                        $imported++;
                        foreach ($rowHighlights as $rowHighlight) {
                            $highlights[] = $rowHighlight;
                        }
                    }

                    continue;
                }

                unset($filtered['id']);
                $filtered = $this->stripManagedAuditColumns($tableAlias, $filtered);
                $filtered = $this->applyAuditColumns($tableAlias, $filtered, true);
                $insertedId = $this->insertRow($db, $tableAlias, $filtered);
                if ($trackSourceIds && $sourceId > 0 && $insertedId > 0) {
                    $trackedIds[$sourceId] = $insertedId;
                }
                $imported++;
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_ROW_ERROR', $tableAlias, ((int) $rowIndex) + 1, $e->getMessage())
                );
            }
        }

        return [$trackedIds, $imported, array_values(array_unique($highlights))];
    }

    /**
     * @param array<mixed> $existingRow
     * @param array<mixed> $incomingRow
     * @param array<mixed> $keyValues
     * @return list<string>
     */
    private function collectTemplateScriptHighlights(string $tableAlias, array $existingRow, array $incomingRow, array $keyValues): array
    {
        $trackedColumns = $this->getTrackedTemplateScriptColumns($tableAlias);
        if ($trackedColumns === []) {
            return [];
        }

        $entityLabel = $this->buildTrackedEntityLabel($tableAlias, $keyValues, $incomingRow, $existingRow);
        if ($entityLabel === '') {
            $entityLabel = $tableAlias;
        }

        $highlights = [];
        foreach ($trackedColumns as $columnName => $labelKey) {
            if (!array_key_exists($columnName, $incomingRow)) {
                continue;
            }
            $existingValue = $existingRow[$columnName] ?? null;
            $incomingValue = $incomingRow[$columnName] ?? null;
            $normalizedExisting = $existingValue === null ? '' : trim(CastHelper::toString($existingValue));
            $normalizedIncoming = $incomingValue === null ? '' : trim(CastHelper::toString($incomingValue));

            if ($normalizedExisting === $normalizedIncoming) {
                continue;
            }

            $highlights[] = '[UPDATED] ' . Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_IMPORT_CONFIGURATION_DETAIL_TEMPLATE_SCRIPT_UPDATED', $entityLabel, Text::_($labelKey));
        }

        return $highlights;
    }

    /** @return array<string, string> */
    private function getTrackedTemplateScriptColumns(string $tableAlias): array
    {
        if ($tableAlias !== '#__contentbuilderng_forms') {
            return [];
        }

        return [
            'intro_text'          => 'COM_CONTENTBUILDERNG_IMPORT_TRACKED_FIELD_INTRO_TEXT',
            'details_template'    => 'COM_CONTENTBUILDERNG_IMPORT_TRACKED_FIELD_DETAILS_TEMPLATE',
            'details_prepare'     => 'COM_CONTENTBUILDERNG_IMPORT_TRACKED_FIELD_DETAILS_PREPARE',
            'editable_template'   => 'COM_CONTENTBUILDERNG_IMPORT_TRACKED_FIELD_EDITABLE_TEMPLATE',
            'editable_prepare'    => 'COM_CONTENTBUILDERNG_IMPORT_TRACKED_FIELD_EDITABLE_PREPARE',
            'email_admin_template' => 'COM_CONTENTBUILDERNG_IMPORT_TRACKED_FIELD_EMAIL_ADMIN_TEMPLATE',
            'email_template'      => 'COM_CONTENTBUILDERNG_IMPORT_TRACKED_FIELD_EMAIL_TEMPLATE',
        ];
    }

    /**
     * @param array<mixed> $existingRow
     * @param array<mixed> $incomingRow
     * @param array<mixed> $keyValues
     */
    private function buildTrackedEntityLabel(string $tableAlias, array $keyValues, array $incomingRow, array $existingRow): string
    {
        if ($tableAlias === '#__contentbuilderng_forms') {
            $name = trim(CastHelper::toString($keyValues['name'] ?? $incomingRow['name'] ?? $existingRow['name'] ?? ''));
            return $name !== '' ? $name : '#form';
        }

        if ($tableAlias === '#__contentbuilderng_storages') {
            $name = trim(CastHelper::toString($keyValues['name'] ?? $incomingRow['name'] ?? $existingRow['name'] ?? ''));
            return $name !== '' ? $name : '#storage';
        }

        return trim(CastHelper::toString($keyValues['name'] ?? ''));
    }

    /**
     * @param array<mixed> $idMap
     * @param array<mixed> $rows
     * @return list<array<mixed>>
     */
    private function remapRowsForeignKey(array $rows, string $columnName, array $idMap): array
    {
        $remapped = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (array_key_exists($columnName, $row)) {
                $sourceId = CastHelper::toInt($row[$columnName]);
                if ($sourceId > 0 && isset($idMap[$sourceId])) {
                    $row[$columnName] = CastHelper::toInt($idMap[$sourceId]);
                }
            }
            $remapped[] = $row;
        }
        return $remapped;
    }

    /** @param list<int> $ids */
    private function deleteRowsByIds(DatabaseInterface $db, string $tableAlias, string $columnName, array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return;
        }
        $query = $db->getQuery(true)
            ->delete($db->quoteName($tableAlias))
            ->where($db->quoteName($columnName) . ' IN (' . implode(',', $ids) . ')');
        $db->setQuery($query);
        $db->execute();
    }

    /** @param array<mixed> $columnValues */
    private function findRowIdByColumns(DatabaseInterface $db, string $tableAlias, array $columnValues): int
    {
        $columns = array_keys((array) $db->getTableColumns($tableAlias, false));
        $query = $db->getQuery(true)
            ->select(in_array('id', $columns, true) ? $db->quoteName('id') : '1')
            ->from($db->quoteName($tableAlias));
        foreach ($columnValues as $columnName => $value) {
            $query->where($db->quoteName($columnName) . ' = ' . ($value === null ? 'NULL' : $db->quote(CastHelper::toString($value))));
        }
        $query->setLimit(1);
        $db->setQuery($query);
        return (int) $db->loadResult();
    }

    /**
     * @param array<mixed> $columnValues
     * @return array<mixed>
     */
    private function findRowByColumns(DatabaseInterface $db, string $tableAlias, array $columnValues): array
    {
        $query = $db->getQuery(true)->select('*')->from($db->quoteName($tableAlias));
        foreach ($columnValues as $columnName => $value) {
            $query->where($db->quoteName($columnName) . ' = ' . ($value === null ? 'NULL' : $db->quote(CastHelper::toString($value))));
        }
        $query->setLimit(1);
        $db->setQuery($query);
        $row = $db->loadAssoc();
        return is_array($row) ? $row : [];
    }

    /**
     * @param array<mixed> $existingRow
     * @param array<mixed> $updateData
     */
    private function rowHasDifferences(array $existingRow, array $updateData): bool
    {
        foreach ($updateData as $columnName => $value) {
            $existingValue = $existingRow[$columnName] ?? null;
            $normalizedExisting = $existingValue === null ? null : CastHelper::toString($existingValue);
            $normalizedIncoming = $value === null ? null : CastHelper::toString($value);
            if ($normalizedExisting !== $normalizedIncoming) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<mixed> $row
     * @return array<mixed>
     */
    private function stripManagedAuditColumns(string $tableAlias, array $row): array
    {
        foreach ($this->getManagedAuditColumns($tableAlias) as $columnName) {
            unset($row[$columnName]);
        }
        return $row;
    }

    /**
     * @param array<mixed> $row
     * @return array<mixed>
     */
    private function applyAuditColumns(string $tableAlias, array $row, bool $isNew): array
    {
        $now = (new Date())->toSql();
        $user = $this->app->getIdentity();

        if ($tableAlias === '#__contentbuilderng_forms') {
            if ($isNew) {
                if (empty($row['created']) || str_starts_with(CastHelper::toString($row['created']), '0000-00-00')) {
                    $row['created'] = $now;
                }
                if (empty($row['created_by'])) {
                    $row['created_by'] = (int) ($user->id ?? 0);
                }
            }
            $row['modified'] = $now;
            $row['modified_by'] = (int) ($user->id ?? 0);
            $row['last_update'] = $now;
            return $row;
        }

        if ($tableAlias === '#__contentbuilderng_storages') {
            $actor = trim((string) (($user->username ?? '') !== '' ? $user?->username : ($user->name ?? '')));
            if ($actor === '') {
                $actor = 'system';
            }
            if ($isNew) {
                if (empty($row['created']) || str_starts_with(CastHelper::toString($row['created']), '0000-00-00')) {
                    $row['created'] = $now;
                }
                if (trim(CastHelper::toString($row['created_by'] ?? '')) === '') {
                    $row['created_by'] = $actor;
                }
            }
            $row['modified'] = $now;
            $row['modified_by'] = $actor;
        }

        return $row;
    }

    /** @return list<string> */
    private function getManagedAuditColumns(string $tableAlias): array
    {
        if ($tableAlias === '#__contentbuilderng_forms') {
            return ['modified', 'modified_by', 'last_update'];
        }
        if ($tableAlias === '#__contentbuilderng_storages') {
            return ['modified', 'modified_by'];
        }
        return [];
    }

    /** @param array<mixed> $row */
    private function updateRowById(DatabaseInterface $db, string $tableAlias, int $id, array $row): void
    {
        if ($id <= 0 || $row === []) {
            return;
        }
        $query = $db->getQuery(true)->update($db->quoteName($tableAlias));
        foreach ($row as $columnName => $value) {
            $query->set($db->quoteName($columnName) . ' = ' . ($value === null ? 'NULL' : $db->quote(CastHelper::toString($value))));
        }
        $query->where($db->quoteName('id') . ' = ' . $id);
        $db->setQuery($query);
        $db->execute();
    }

    /**
     * @param array<mixed> $columnValues
     * @param array<mixed> $row
     */
    private function updateRowByColumns(DatabaseInterface $db, string $tableAlias, array $columnValues, array $row): void
    {
        if ($columnValues === [] || $row === []) {
            return;
        }
        $query = $db->getQuery(true)->update($db->quoteName($tableAlias));
        foreach ($row as $columnName => $value) {
            $query->set($db->quoteName($columnName) . ' = ' . ($value === null ? 'NULL' : $db->quote(CastHelper::toString($value))));
        }
        foreach ($columnValues as $columnName => $value) {
            $query->where($db->quoteName($columnName) . ' = ' . ($value === null ? 'NULL' : $db->quote(CastHelper::toString($value))));
        }
        $db->setQuery($query);
        $db->execute();
    }

    /** @param array<mixed> $row */
    private function insertRow(DatabaseInterface $db, string $tableAlias, array $row): int
    {
        if ($row === []) {
            return 0;
        }
        $query = $db->getQuery(true)
            ->insert($db->quoteName($tableAlias))
            ->columns(array_map([$db, 'quoteName'], array_keys($row)));
        $values = [];
        foreach ($row as $value) {
            $values[] = $value === null ? 'NULL' : $db->quote(CastHelper::toString($value));
        }
        $query->values(implode(',', $values));
        $db->setQuery($query);
        $db->execute();
        return CastHelper::toInt($db->insertid());
    }
}
