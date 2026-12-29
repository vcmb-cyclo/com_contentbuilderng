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

/**
 * Translates the storage and storage field IDs of an import file into the IDs
 * used on this site. Views reference both by numeric ID, and those IDs change
 * whenever a storage is recreated.
 */
final class StorageReferenceMap
{
    private const STORAGE_TYPE = 'com_contentbuilderng';

    /** View columns holding a storage field ID. */
    private const FORM_FIELD_COLUMNS = [
        'title_field',
        'initial_sort_order',
        'initial_sort_order2',
        'initial_sort_order3',
        'registration_username_field',
        'registration_password_field',
        'registration_password_repeat_field',
        'registration_name_field',
        'registration_email_field',
        'registration_email_repeat_field',
    ];

    /** @var array<int, string> Skipped element count is reported per view name. */
    private array $formNames = [];

    /** @var array<int, true> Source view IDs whose storage has another ID on this site. */
    private array $movedForms = [];

    /** @var array<int, true> Source view IDs backed by a resolved storage. */
    private array $resolvedForms = [];

    /** @var array<string, int> */
    private array $skippedElements = [];

    /**
     * @param array<int, int> $storageIds Source storage ID => storage ID on this site
     * @param array<int, int> $fieldIds   Source field ID => field ID on this site
     */
    public function __construct(
        private readonly array $storageIds,
        private readonly array $fieldIds
    ) {
    }

    /** @return array<int, int> Field IDs that differ between the file and this site. */
    public function changedFieldIds(): array
    {
        return array_filter(
            $this->fieldIds,
            static fn(int $targetId, int $sourceId): bool => $targetId !== $sourceId,
            ARRAY_FILTER_USE_BOTH
        );
    }

    /** @return list<int> */
    public function movedFormIds(): array
    {
        return array_keys($this->movedForms);
    }

    /** @return array<string, int> View name => number of elements without a matching field. */
    public function skippedElements(): array
    {
        return $this->skippedElements;
    }

    /**
     * @param array<mixed> $rows
     * @return list<array<mixed>>
     */
    public function remapForms(array $rows): array
    {
        $remapped = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $storageId = self::toId($row['reference_id'] ?? null);

            if (($row['type'] ?? null) === self::STORAGE_TYPE && isset($this->storageIds[$storageId])) {
                $formId = self::toId($row['id'] ?? null);
                $name = $row['name'] ?? '';
                $this->formNames[$formId] = is_string($name) ? $name : '';
                $this->resolvedForms[$formId] = true;

                if ($this->storageIds[$storageId] !== $storageId) {
                    $this->movedForms[$formId] = true;
                }

                $row['reference_id'] = $this->storageIds[$storageId];

                foreach (self::FORM_FIELD_COLUMNS as $column) {
                    $fieldId = self::toId($row[$column] ?? null);
                    if (isset($this->fieldIds[$fieldId])) {
                        $row[$column] = $this->fieldIds[$fieldId];
                    }
                }
            }

            $remapped[] = $row;
        }

        return $remapped;
    }

    /**
     * Must run after remapForms(), while form_id still holds the source view ID.
     *
     * @param array<mixed> $rows
     * @return list<array<mixed>>
     */
    public function remapElements(array $rows): array
    {
        $remapped = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $formId = self::toId($row['form_id'] ?? null);
            $fieldId = self::toId($row['reference_id'] ?? null);

            if (isset($this->resolvedForms[$formId])) {
                if (isset($this->fieldIds[$fieldId])) {
                    $row['reference_id'] = $this->fieldIds[$fieldId];
                } elseif (isset($this->movedForms[$formId])) {
                    // The old ID may belong to an unrelated field on this site.
                    $name = $this->formNames[$formId];
                    $this->skippedElements[$name] = ($this->skippedElements[$name] ?? 0) + 1;
                    continue;
                }
            }

            $remapped[] = $row;
        }

        return $remapped;
    }

    /**
     * Download counters store the source field ID in element_id.
     *
     * @param array<mixed> $rows
     * @return list<array<mixed>>
     */
    public function remapResourceAccess(array $rows): array
    {
        $remapped = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $fieldId = self::toId($row['element_id'] ?? null);

            if (isset($this->resolvedForms[self::toId($row['form_id'] ?? null)], $this->fieldIds[$fieldId])) {
                $row['element_id'] = $this->fieldIds[$fieldId];
            }

            $remapped[] = $row;
        }

        return $remapped;
    }

    public static function toId(mixed $value): int
    {
        return is_scalar($value) && ctype_digit((string) $value) ? (int) $value : 0;
    }
}
