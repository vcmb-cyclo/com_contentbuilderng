<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Site\Service;

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Service\ApiFieldPermissionService;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/**
 * @phpstan-type CbStatsPayload array{
 *     records?: array{total?: int|float, ...},
 *     field?: array{requested?: string, label?: string, values?: array<int|string, int|float>, sum?: int|float|null, min?: int|float|string|null, max?: int|float|string|null, avg?: int|float|null, distinct?: int|null, ...},
 *     ...
 * }
 */
final class StatsService
{
    public const CBSTATS_ERROR_INVALID_ADD = 1001;
    public const CBSTATS_ERROR_INVALID_GROUPS = 1002;
    public const CBSTATS_ERROR_INVALID_TITLES = 1004;
    public const CBSTATS_ERROR_INVALID_LABELS = 1005;

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    private function getApiFieldPermissionService(): ApiFieldPermissionService
    {
        return new ApiFieldPermissionService($this->db);
    }

    public function isFormDebugEnabled(int $formId): bool
    {
        if ($formId < 1) {
            return false;
        }

        try {
            $query = $this->db->getQuery(true)
                ->select($this->db->quoteName('debug_mode'))
                ->from($this->db->quoteName('#__contentbuilderng_forms'))
                ->where($this->db->quoteName('id') . ' = ' . $formId);
            $this->db->setQuery($query, 0, 1);

            return (int) $this->db->loadResult() === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $options
     * @return CbStatsPayload
     */
    public function getStatsPayload(int $formId, array $options = []): array
    {
        $query = $this->db->getQuery(true)
            ->select([
                $this->db->quoteName('id'),
                $this->db->quoteName('name'),
                $this->db->quoteName('title'),
                $this->db->quoteName('type'),
                $this->db->quoteName('reference_id'),
                $this->db->quoteName('published'),
            ])
            ->from($this->db->quoteName('#__contentbuilderng_forms'))
            ->where($this->db->quoteName('id') . ' = ' . (int) $formId);
        $this->db->setQuery($query, 0, 1);
        $formRow = $this->db->loadAssoc();

        if (!is_array($formRow) || empty($formRow['type'])) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
        }

        if (empty($formRow['reference_id'])) {
            $messageKey = (string) $formRow['type'] === 'com_breezingformsng'
                ? 'COM_CONTENTBUILDERNG_BREEZINGFORMS_VIEW_NOT_FOUND'
                : 'COM_CONTENTBUILDERNG_FORM_NOT_FOUND';

            throw new \RuntimeException(Text::_($messageKey), 404);
        }

        $nowSql = (new Date())->toSql();
        $recordWhere = [
            $this->db->quoteName('type') . ' = ' . $this->db->quote((string) $formRow['type']),
            $this->db->quoteName('reference_id') . ' = ' . $this->db->quote((string) $formRow['reference_id']),
        ];
        $statsFilter = $this->getStatsFilterPayload($formId, $formRow, $options);
        $recordsTable = (string) $formRow['type'] === 'com_breezingformsng'
            ? $this->db->quoteName('#__contentbuilderng_records', 'records')
            : $this->db->quoteName('#__contentbuilderng_records');

        if ($statsFilter !== null) {
            $recordWhere[] = $statsFilter['where'];
        }

        $query = $this->db->getQuery(true)
            ->select([
                'COUNT(*) AS ' . $this->db->quoteName('total'),
                'COALESCE(SUM(CASE WHEN ' . $this->db->quoteName('published') . ' = 1 THEN 1 ELSE 0 END), 0) AS ' . $this->db->quoteName('published'),
                'COALESCE(SUM(CASE WHEN ' . $this->db->quoteName('published') . ' = 0 THEN 1 ELSE 0 END), 0) AS ' . $this->db->quoteName('unpublished'),
                'COALESCE(SUM(CASE WHEN ' . $this->db->quoteName('is_future') . ' = 1 THEN 1 ELSE 0 END), 0) AS ' . $this->db->quoteName('future'),
                'COALESCE(SUM(CASE WHEN ' . $this->db->quoteName('edited') . ' = 1 THEN 1 ELSE 0 END), 0) AS ' . $this->db->quoteName('edited'),
                'COALESCE(SUM(CASE WHEN ' . $this->db->quoteName('publish_up') . ' IS NOT NULL AND ' . $this->db->quoteName('publish_up') . ' > ' . $this->db->quote($nowSql) . ' THEN 1 ELSE 0 END), 0) AS ' . $this->db->quoteName('scheduled'),
                'COALESCE(SUM(CASE WHEN ' . $this->db->quoteName('publish_down') . ' IS NOT NULL AND ' . $this->db->quoteName('publish_down') . ' < ' . $this->db->quote($nowSql) . ' THEN 1 ELSE 0 END), 0) AS ' . $this->db->quoteName('expired'),
                'COALESCE(SUM(CASE WHEN ' . $this->db->quoteName('rating_count') . ' > 0 THEN 1 ELSE 0 END), 0) AS ' . $this->db->quoteName('rated_records'),
                'COALESCE(SUM(' . $this->db->quoteName('rating_count') . '), 0) AS ' . $this->db->quoteName('rating_count'),
                'COALESCE(SUM(' . $this->db->quoteName('rating_sum') . '), 0) AS ' . $this->db->quoteName('rating_sum'),
                'MAX(' . $this->db->quoteName('last_update') . ') AS ' . $this->db->quoteName('last_update'),
            ])
            ->from($recordsTable);
        $this->joinBreezingFormsRecords($query, $formRow);
        $query->where($recordWhere);
        $this->db->setQuery($query, 0, 1);
        $records = $this->db->loadAssoc() ?: [];

        $ratingCount = (int) ($records['rating_count'] ?? 0);
        $ratingSum = (int) ($records['rating_sum'] ?? 0);

        $query = $this->db->getQuery(true)
            ->select([
                $this->db->quoteName('lang_code'),
                'COUNT(*) AS ' . $this->db->quoteName('total'),
            ])
            ->from($recordsTable);
        $this->joinBreezingFormsRecords($query, $formRow);
        $query->where($recordWhere)
            ->group($this->db->quoteName('lang_code'))
            ->order($this->db->quoteName('lang_code'));
        $this->db->setQuery($query);
        $languageRows = $this->db->loadAssocList() ?: [];
        $languages = [];

        foreach ($languageRows as $languageRow) {
            $languages[(string) ($languageRow['lang_code'] ?? '*')] = (int) ($languageRow['total'] ?? 0);
        }

        $fieldStats = $this->getStatsFieldPayload($formId, $formRow, $options, $statsFilter['field_where'] ?? null);

        return [
            'form' => [
                'id' => (int) $formRow['id'],
                'name' => (string) ($formRow['name'] ?? ''),
                'title' => (string) ($formRow['title'] ?? ''),
            ],
            'records' => [
                'total' => (int) ($records['total'] ?? 0),
                'published' => (int) ($records['published'] ?? 0),
                'unpublished' => (int) ($records['unpublished'] ?? 0),
                'future' => (int) ($records['future'] ?? 0),
                'edited' => (int) ($records['edited'] ?? 0),
                'scheduled' => (int) ($records['scheduled'] ?? 0),
                'expired' => (int) ($records['expired'] ?? 0),
                'last_update' => (string) ($records['last_update'] ?? ''),
            ],
            'ratings' => [
                'rated_records' => (int) ($records['rated_records'] ?? 0),
                'rating_count' => $ratingCount,
                'rating_sum' => $ratingSum,
                'average' => $ratingCount > 0 ? round($ratingSum / $ratingCount, 4) : 0.0,
            ],
            'languages' => $languages,
        ] + ($statsFilter !== null ? ['filter' => $statsFilter['payload']] : []) + ($fieldStats !== null ? ['field' => $fieldStats] : []);
    }

    /** @param array<string, string|int|float|null> $formRow */
    private function joinBreezingFormsRecords(QueryInterface $query, array $formRow): void
    {
        if ((string) ($formRow['type'] ?? '') !== 'com_breezingformsng') {
            return;
        }

        $query->join(
            'INNER',
            $this->db->quoteName('#__facileforms_records', 'bf_records')
            . ' ON ' . $this->db->quoteName('bf_records.id') . ' = ' . $this->db->quoteName('records.record_id')
            . ' AND ' . $this->db->quoteName('bf_records.form') . ' = ' . $this->db->quoteName('records.reference_id')
        );
    }

    /**
     * @param array<string, string|int|float|null> $formRow
     * @param array<mixed> $options
     * @return array{where: string, field_where: string, payload: array{field: string, value: string}}|null
     */
    private function getStatsFilterPayload(int $formId, array $formRow, array $options): ?array
    {
        $filter = $this->getRequestedStatsFilter($options);

        if ($filter === null) {
            return null;
        }

        $field = $this->resolveStatsField($formId, $formRow, $filter['field']);
        if ($field === null) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_API_FIELD_NOT_ALLOWED'), 403);
        }

        return [
            'where' => $this->getStatsFilterWhere($formRow, $field, $filter['value']),
            'field_where' => $this->getStatsFilterWhere($formRow, $field, $filter['value'], 'records'),
            'payload' => [
                'field' => $filter['field'],
                'value' => implode(' | ', $filter['value']),
            ],
        ];
    }

    /**
     * @param array<mixed> $options
     * @return array{field: string, value: list<string>}|null
     */
    private function getRequestedStatsFilter(array $options): ?array
    {
        $filter = (array) ($options['filter'] ?? []);
        $field = trim(CastHelper::toString($filter['field'] ?? ''));
        $values = array_values(array_filter(
            array_map(
                static fn($value): string => trim(CastHelper::toString($value)),
                (array) ($filter['values'] ?? [$filter['value'] ?? ''])
            ),
            static fn(string $value): bool => $value !== ''
        ));

        if ($field !== '' && $values !== []) {
            return ['field' => $field, 'value' => array_values(array_unique($values))];
        }

        return null;
    }

    /**
     * @param array<string, string|int> $field
     * @param array<string, string|int|float|null> $formRow
     * @param list<string> $values
     */
    private function getStatsFilterWhere(array $formRow, array $field, array $values, string $recordAlias = ''): string
    {
        $recordIdColumn = $this->db->quoteName(($recordAlias !== '' ? $recordAlias . '.' : '') . 'record_id');

        return match ((string) $formRow['type']) {
            'com_contentbuilderng' => $this->getContentbuilderngStatsFilterWhere($formRow, $field, $values, $recordIdColumn),
            'com_breezingformsng' => $recordIdColumn . ' IN (' . $this->getBreezingFormsStatsFilterRecordQuery($formRow, $field, $values) . ')',
            default => '1 = 0',
        };
    }

    /**
     * @param array<string, string|int> $field
     * @param array<string, string|int|float|null> $formRow
     * @param list<string> $values
     */
    private function getContentbuilderngStatsFilterWhere(array $formRow, array $field, array $values, string $recordIdColumn): string
    {
        $form = FormSourceFactory::getForm((string) $formRow['type'], (string) $formRow['reference_id']);
        $properties = is_object($form) && isset($form->properties) && is_object($form->properties) ? $form->properties : null;

        if (!$properties || empty($properties->name)) {
            return '1 = 0';
        }

        $tableName = ((int) ($properties->bytable ?? 0) > 0 ? '' : '#__') . (string) $properties->name;
        $valueColumn = 'TRIM(' . $this->db->quoteName('source.' . (string) $field['name']) . ')';
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('source.id'))
            ->from($this->db->quoteName($tableName, 'source'))
            ->where($this->buildStatsValueCondition($valueColumn, $values));

        return $recordIdColumn . ' IN (' . (string) $query . ')';
    }

    /**
     * @param array<string, string|int> $field
     * @param array<string, string|int|float|null> $formRow
     * @param list<string> $values
     */
    private function getBreezingFormsStatsFilterRecordQuery(array $formRow, array $field, array $values): string
    {
        $valueColumn = $this->db->quoteName('subrecords.value');
        $query = $this->db->getQuery(true)
            ->select('DISTINCT ' . $this->db->quoteName('bf_records.id'))
            ->from($this->db->quoteName('#__facileforms_records', 'bf_records'))
            ->join('INNER', $this->db->quoteName('#__facileforms_subrecords', 'subrecords') . ' ON ' . $this->db->quoteName('subrecords.record') . ' = ' . $this->db->quoteName('bf_records.id'))
            ->where($this->db->quoteName('bf_records.form') . ' = ' . (int) $formRow['reference_id'])
            ->where('('
                . $this->db->quoteName('subrecords.element') . ' = ' . (int) $field['reference_id']
                . ' OR ' . $this->db->quoteName('subrecords.name') . ' = ' . $this->db->quote((string) $field['name'])
                . ')')
            ->where($this->buildStatsValueCondition('TRIM(' . $valueColumn . ')', $values));

        return (string) $query;
    }

    /** @param list<string> $values */
    private function buildStatsValueCondition(string $column, array $values): string
    {
        $filterValues = new StatsFilterValueService();
        $conditions = [];

        foreach ($values as $value) {
            $value = (string) $value;
            $conditions[] = $filterValues->hasWildcard($value)
                ? $column . ' LIKE ' . $this->db->quote($filterValues->toSqlLikePattern($value))
                    . ' ESCAPE ' . $this->db->quote('\\')
                : $column . ' = ' . $this->db->quote($value);
        }

        return '(' . implode(' OR ', $conditions) . ')';
    }

    /**
     * @param array<string, string|int|float|null> $formRow
     * @param array<mixed> $options
     * @return array{requested: string, reference_id: int, name: string, label: string, total: int|float, distinct: int, sum: float|null, min: float|string|null, max: float|string|null, avg: float|null, values: array<int|string, int>}|null
     */
    private function getStatsFieldPayload(int $formId, array $formRow, array $options, ?string $statsFilterWhere): ?array
    {
        $requestedField = trim(CastHelper::toString($options['field'] ?? ''));

        if ($requestedField === '') {
            return null;
        }

        $field = $this->resolveStatsField($formId, $formRow, $requestedField);
        if ($field === null) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_API_FIELD_NOT_ALLOWED'), 403);
        }

        $values = match ((string) $formRow['type']) {
            'com_contentbuilderng' => $this->getContentbuilderngStatsFieldValues($formRow, $field, $statsFilterWhere),
            'com_breezingformsng' => $this->getBreezingFormsStatsFieldValues($formRow, $field, $statsFilterWhere),
            default => [],
        };

        return [
            'requested' => $requestedField,
            'reference_id' => (int) $field['reference_id'],
            'name' => (string) $field['name'],
            'label' => (string) $field['label'],
            'total' => array_sum($values),
            'distinct' => self::countDistinctFieldValues($values),
        ] + self::computeFieldAggregates($values) + [
            'values' => $values,
        ];
    }

    /**
     * Aggregates over a value => occurrence-count map. When every distinct
     * value is numeric: count-weighted sum, average and numeric min/max. The
     * average independently ignores empty and non-numeric values. When every
     * distinct value is an ISO date (Y-m-d, optional H:i or H:i:s): earliest
     * and latest date as min/max, sum null. Other aggregates are null when
     * their existing type contract cannot be satisfied.
     *
     * @param array<int|string, int|float> $values
     * @return array{sum: float|null, min: float|string|null, max: float|string|null, avg: float|null}
     */
    public static function computeFieldAggregates(array $values): array
    {
        $none = ['sum' => null, 'min' => null, 'max' => null, 'avg' => null];

        if ($values === []) {
            return $none;
        }

        $numericSum = 0.0;
        $numericCount = 0;

        foreach ($values as $value => $count) {
            if ((string) $value === '' || !is_numeric($value) || !is_numeric($count) || (float) $count <= 0) {
                continue;
            }

            $numericSum += (float) $value * (float) $count;
            $numericCount += (int) $count;
        }

        $average = $numericCount > 0 ? $numericSum / $numericCount : null;
        $sum = 0.0;
        $min = null;
        $max = null;
        $allDates = true;

        foreach ($values as $value => $count) {
            if (!is_numeric($value)) {
                $sum = null;
                $min = null;
                $max = null;
                break;
            }

            $number = (float) $value;
            $sum += $number * $count;
            $min = $min === null ? $number : min($min, $number);
            $max = $max === null ? $number : max($max, $number);
        }

        if ($sum !== null) {
            return ['sum' => $sum, 'min' => $min, 'max' => $max, 'avg' => $average];
        }

        foreach ($values as $value => $count) {
            if (!self::isIsoDateValue((string) $value)) {
                $allDates = false;
                break;
            }
        }

        if (!$allDates) {
            return ['sum' => null, 'min' => null, 'max' => null, 'avg' => $average];
        }

        $dates = array_map('strval', array_keys($values));
        sort($dates, SORT_STRING);

        return ['sum' => null, 'min' => $dates[0], 'max' => $dates[count($dates) - 1], 'avg' => $average];
    }

    /** @param CbStatsPayload $payload */
    public static function resolveCbstatsOutput(array $payload, string $output): int|float|string
    {
        return match ($output) {
            'total' => (int) ($payload['records']['total'] ?? 0),
            'view_name' => self::resolveViewName($payload),
            'distinct' => self::countDistinctFieldValues((array) ($payload['field']['values'] ?? [])),
            'sum', 'min', 'max', 'avg' => self::resolveFieldAggregate($payload, $output),
            default => throw new \InvalidArgumentException('Unsupported CBStats scalar output.'),
        };
    }

    /** @param CbStatsPayload $payload */
    public static function resolveRemainingOutput(array $payload, int|float $target): int|float
    {
        return max(0, $target - (int) self::resolveCbstatsOutput($payload, 'total'));
    }

    /** @param CbStatsPayload $payload */
    public static function resolveProgressOutput(array $payload, int|float $target): float
    {
        $total = (int) self::resolveCbstatsOutput($payload, 'total');

        return self::percentage($total, $target);
    }

    /**
     * @param array<int|string,int|float> $values
     * @param list<string> $patterns
     */
    public static function resolvePercentageOutput(array $values, array $patterns, int|float $total): float
    {
        $selected = 0;

        foreach ($values as $value => $occurrences) {
            $value = trim((string) $value);
            if ($value === '' || !is_numeric($occurrences)) {
                continue;
            }

            foreach ($patterns as $pattern) {
                $expression = '/\A' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '\z/iu';
                if (preg_match($expression, $value) === 1) {
                    $selected += (int) $occurrences;
                    break;
                }
            }
        }

        return self::percentage($selected, $total);
    }

    private static function percentage(int|float $value, int|float $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return min(100.0, max(0.0, ($value / $total) * 100));
    }

    /** @param array<mixed> $values */
    public static function countDistinctFieldValues(array $values): int
    {
        return count(array_filter(
            array_keys($values),
            static fn(int|string $value): bool => trim((string) $value) !== ''
        ));
    }

    /** @param CbStatsPayload $payload */
    private static function resolveViewName(array $payload): string
    {
        $form = (array) ($payload['form'] ?? []);

        return trim((string) ($form['name'] ?? ''));
    }

    /** @param CbStatsPayload $payload */
    private static function resolveFieldAggregate(array $payload, string $output): int|float|string
    {
        $value = $payload['field'][$output] ?? null;

        return $value === null ? 0 : $value;
    }

    /**
     * @param array<int|string,int|float> $values
     * @param array<int|string,int> $additions
     * @param array<int|string,string> $titles
     * @return list<array{label: string, value: int|float}>
     */
    public static function normalizeFieldStats(
        array $values,
        string $sort = 'none',
        string $dir = 'asc',
        ?string $locale = null,
        array $additions = [],
        array $titles = []
    ): array {
        foreach ($additions as $label => $value) {
            $current = $values[$label] ?? 0;
            $value = (int) $value;

            if ($value > 0 && $current > PHP_INT_MAX - $value) {
                throw new \InvalidArgumentException('', self::CBSTATS_ERROR_INVALID_ADD);
            }

            $values[$label] = $current + $value;
        }

        $items = [];

        foreach ($values as $label => $value) {
            $items[] = [
                'label' => array_key_exists($label, $titles) ? $titles[$label] : (string) $label,
                'value' => $value < 0 ? 0 : $value,
            ];
        }

        $sort = strtolower(trim($sort));
        $dir = strtolower(trim($dir));
        $direction = $dir === 'desc' ? -1 : 1;

        if ($sort === 'title') {
            $collator = new \Collator($locale ?? \Locale::getDefault());
            $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
            usort(
                $items,
                static fn(array $left, array $right): int => $direction * $collator->compare($left['label'], $right['label'])
            );
        } elseif ($sort === 'value') {
            usort(
                $items,
                static fn(array $left, array $right): int => $direction * ($left['value'] <=> $right['value'])
            );
        }

        return $items;
    }

    /**
     * @return list<array{label: string, title: string|null, min: float|null, max: float|null, values: list<string>}>
     */
    public static function parseFieldStatsGroups(string $groups): array
    {
        return self::parseFieldStatsGroupDefinitions($groups, true);
    }

    /**
     * Parse selectors whose display labels are supplied separately by a group-set file.
     *
     * @return list<array{label: string, title: string|null, min: float|null, max: float|null, values: list<string>}>
     */
    public static function parseFieldStatsGroupSelectors(string $selectors): array
    {
        return self::parseFieldStatsGroupDefinitions($selectors, false);
    }

    /**
     * Count every value group independently, then preserve source values that
     * did not match any group. Overlapping intervals or explicit value lists
     * intentionally count the same source entry more than once.
     *
     * @param array<int|string,int|float> $values
     * @param list<array{label: string, title: string|null, min: float|null, max: float|null, values: list<string>}> $groups
     * @return array<string,int|float>
     */
    public static function applyFieldStatsGroups(array $values, array $groups): array
    {
        $counts = [];
        $matchedValues = [];

        foreach ($groups as $group) {
            $count = 0;

            foreach ($values as $value => $occurrences) {
                if ((string) $value === '' || !is_numeric($occurrences)) {
                    continue;
                }

                if ($group['values'] !== []) {
                    $matches = in_array((string) $value, $group['values'], true);
                } elseif (is_numeric($value)) {
                    $number = (float) $value;
                    $matches = ($group['min'] === null || $number >= $group['min'])
                        && ($group['max'] === null || $number <= $group['max']);
                } else {
                    $matches = false;
                }

                if ($matches) {
                    $count += (int) $occurrences;
                    $matchedValues[(string) $value] = true;
                }
            }

            $counts[$group['label']] = $count;
        }

        foreach ($values as $value => $occurrences) {
            $label = (string) $value;

            if ($label === '' || !is_numeric($occurrences) || isset($matchedValues[$label])) {
                continue;
            }

            $counts[$label] = $occurrences;
        }

        return $counts;
    }

    /**
     * @return list<array{label: string, title: string|null, min: float|null, max: float|null, values: list<string>}>
     */
    private static function parseFieldStatsGroupDefinitions(string $groups, bool $requireExplicitTitle): array
    {
        $groups = trim($groups);

        if ($groups === '') {
            return [];
        }

        $parsed = [];
        $number = '[+-]?(?:\d+(?:\.\d+)?|\.\d+)';

        foreach (explode(';', $groups) as $entry) {
            $entry = trim($entry);
            $selector = $entry;
            $title = null;
            $minimum = null;
            $maximum = null;
            $explicitValues = [];

            if (str_contains($entry, '=')) {
                [$selector, $title] = array_map('trim', explode('=', $entry, 2));
                if ($selector === '' || $title === '') {
                    throw new \InvalidArgumentException($entry, self::CBSTATS_ERROR_INVALID_GROUPS);
                }
            }

            if (preg_match('/^(' . $number . ')\s*-\s*(' . $number . ')$/D', $selector, $matches) === 1) {
                $minimum = (float) $matches[1];
                $maximum = (float) $matches[2];
            } elseif (preg_match('/^(' . $number . ')\s*\+$/D', $selector, $matches) === 1) {
                $minimum = (float) $matches[1];
            } elseif (preg_match('/^(' . $number . ')\s*-$/D', $selector, $matches) === 1) {
                $maximum = (float) $matches[1];
            } else {
                $explicitValues = array_map('trim', explode(',', $selector));
                if (
                    ($requireExplicitTitle && $title === null)
                    || $explicitValues === []
                    || in_array('', $explicitValues, true)
                ) {
                    throw new \InvalidArgumentException($entry, self::CBSTATS_ERROR_INVALID_GROUPS);
                }
            }

            if ($minimum !== null && $maximum !== null && $minimum > $maximum) {
                throw new \InvalidArgumentException($entry, self::CBSTATS_ERROR_INVALID_GROUPS);
            }

            $parsed[] = [
                'label' => $selector,
                'title' => $title,
                'min' => $minimum,
                'max' => $maximum,
                'values' => $explicitValues,
            ];
        }

        return $parsed;
    }

    /**
     * @return array<int|string,int>
     */
    public static function parseFieldStatsAdditions(string $add): array
    {
        $add = trim($add);

        if ($add === '') {
            return [];
        }

        $additions = [];

        foreach (explode(';', $add) as $entry) {
            $parts = explode('=', $entry, 2);
            $label = trim((string) ($parts[0] ?? ''));
            $rawValue = trim((string) ($parts[1] ?? ''));

            if ($label === '' || count($parts) !== 2 || !preg_match('/^[+-]?\d+$/D', $rawValue)) {
                throw new \InvalidArgumentException('', self::CBSTATS_ERROR_INVALID_ADD);
            }

            $negative = str_starts_with($rawValue, '-');
            $unsignedValue = ltrim($rawValue, '+-');
            $normalizedValue = ltrim($unsignedValue, '0');
            $normalizedValue = $normalizedValue === '' ? '0' : $normalizedValue;
            $maxInteger = (string) PHP_INT_MAX;

            if (
                strlen($normalizedValue) > strlen($maxInteger)
                || (strlen($normalizedValue) === strlen($maxInteger) && strcmp($normalizedValue, $maxInteger) > 0)
            ) {
                throw new \InvalidArgumentException('', self::CBSTATS_ERROR_INVALID_ADD);
            }

            $value = (int) $normalizedValue * ($negative ? -1 : 1);
            $current = (int) ($additions[$label] ?? 0);

            if (
                ($value > 0 && $current > PHP_INT_MAX - $value)
                || ($value < 0 && $current < -PHP_INT_MAX - $value)
            ) {
                throw new \InvalidArgumentException('', self::CBSTATS_ERROR_INVALID_ADD);
            }

            $additions[$label] = $current + $value;
        }

        return $additions;
    }

    /**
     * @return array<int|string,string>
     */
    public static function parseFieldStatsTitles(string $titles): array
    {
        return self::parseFieldStatsMappings($titles);
    }

    /**
     * @return array<string,string>
     */
    public static function parseFieldStatsLabels(string $labels): array
    {
        $labels = trim($labels);

        if ($labels === '') {
            return [];
        }

        $mappings = [];
        $allowed = ['title', 'category', 'value', 'total'];

        foreach (explode(';', $labels) as $entry) {
            $parts = explode('=', $entry, 2);
            $key = strtolower(trim((string) ($parts[0] ?? '')));
            $display = trim((string) ($parts[1] ?? ''));

            if (count($parts) !== 2 || !in_array($key, $allowed, true) || $display === '' || isset($mappings[$key])) {
                throw new \InvalidArgumentException(trim($entry), self::CBSTATS_ERROR_INVALID_LABELS);
            }

            $mappings[$key] = $display;
        }

        return $mappings;
    }

    /**
     * @return array<int|string,string>
     */
    private static function parseFieldStatsMappings(
        string $value,
        bool $ignoreEmptyDisplay = false,
        int $errorCode = self::CBSTATS_ERROR_INVALID_TITLES
    ): array {
        $value = trim($value);

        if ($value === '') {
            return [];
        }

        $mappings = [];

        foreach (explode(';', $value) as $entry) {
            $parts = explode('=', $entry, 2);
            $original = trim((string) ($parts[0] ?? ''));
            $display = trim((string) ($parts[1] ?? ''));

            if ($original === '' || count($parts) !== 2) {
                throw new \InvalidArgumentException('', $errorCode);
            }

            if ($display === '' && $ignoreEmptyDisplay) {
                continue;
            }

            if ($display === '') {
                throw new \InvalidArgumentException('', $errorCode);
            }

            $mappings[$original] = $display;
        }

        return $mappings;
    }

    private static function isIsoDateValue(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})( \d{2}:\d{2}(:\d{2})?)?$/', $value, $matches)) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }

    /**
     * @param array<string, string|int|float|null> $formRow
     * @return array<string, int|string>|null
     */
    private function resolveStatsField(int $formId, array $formRow, string $requestedField): ?array
    {
        $form = FormSourceFactory::getForm((string) $formRow['type'], (string) $formRow['reference_id']);
        if (!$form || !is_object($form)) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_FORM_ERROR'), 404);
        }

        $names = method_exists($form, 'getElementNames') ? (array) $form->getElementNames() : [];
        $labels = method_exists($form, 'getElementLabels') ? (array) $form->getElementLabels() : [];
        $allowedReferences = $this->getApiFieldPermissionService()->getAllowedReferenceMap($formId);

        $query = $this->db->getQuery(true)
            ->select([$this->db->quoteName('reference_id'), $this->db->quoteName('label')])
            ->from($this->db->quoteName('#__contentbuilderng_elements'))
            ->where($this->db->quoteName('form_id') . ' = ' . (int) $formId)
            ->where($this->db->quoteName('published') . ' = 1')
            ->where($this->db->quoteName('api_allowed') . ' = 1')
            ->order($this->db->quoteName('ordering'));
        $this->db->setQuery($query);
        $rows = $this->db->loadAssocList() ?: [];

        $needle = $this->normalizeStatsFieldName($requestedField);

        foreach ($rows as $row) {
            $referenceId = (string) ($row['reference_id'] ?? '');
            if ($referenceId === '' || !isset($allowedReferences[$referenceId])) {
                continue;
            }
            $name = CastHelper::toString($names[$referenceId] ?? '');
            $label = CastHelper::toString(($row['label'] ?? '') !== '' ? $row['label'] : ($labels[$referenceId] ?? ''));
            $candidates = [$referenceId, $name, $label, CastHelper::toString($labels[$referenceId] ?? '')];

            if ($label !== '' && $name !== '') {
                $candidates[] = $label . ' (' . $name . ')';
            }

            foreach ($candidates as $candidate) {
                if ($candidate !== '' && $this->normalizeStatsFieldName($candidate) === $needle) {
                    return [
                        'reference_id' => (int) $referenceId,
                        'name' => $name !== '' ? $name : $referenceId,
                        'label' => $label !== '' ? $label : ($name !== '' ? $name : $referenceId),
                    ];
                }
            }
        }

        return null;
    }

    private function normalizeStatsFieldName(string $value): string
    {
        $value = trim($value);

        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /**
     * @param array<string, string|int> $field
     * @param array<string, string|int|float|null> $formRow
     * @return array<string, int>
     */
    private function getContentbuilderngStatsFieldValues(array $formRow, array $field, ?string $statsFilterWhere): array
    {
        $form = FormSourceFactory::getForm((string) $formRow['type'], (string) $formRow['reference_id']);
        $properties = is_object($form) && isset($form->properties) && is_object($form->properties) ? $form->properties : null;

        if (!$properties || empty($properties->name)) {
            return [];
        }

        $tableName = ((int) ($properties->bytable ?? 0) > 0 ? '' : '#__') . (string) $properties->name;
        $valueColumn = $this->db->quoteName('source.' . (string) $field['name']);
        $recordWhere = $this->getStatsRecordWhere($formRow, 'records');

        if ($statsFilterWhere !== null) {
            $recordWhere[] = $statsFilterWhere;
        }

        $query = $this->db->getQuery(true)
            ->select([
                'TRIM(' . $valueColumn . ') AS ' . $this->db->quoteName('value'),
                'COUNT(DISTINCT ' . $this->db->quoteName('records.record_id') . ') AS ' . $this->db->quoteName('total'),
            ])
            ->from($this->db->quoteName('#__contentbuilderng_records', 'records'))
            ->join('INNER', $this->db->quoteName($tableName, 'source') . ' ON ' . $this->db->quoteName('source.id') . ' = ' . $this->db->quoteName('records.record_id'))
            ->where($recordWhere)
            ->where('TRIM(' . $valueColumn . ') <> ' . $this->db->quote(''))
            ->group('TRIM(' . $valueColumn . ')')
            ->order('TRIM(' . $valueColumn . ')');
        $this->db->setQuery($query);

        return $this->formatStatsFieldRows($this->db->loadAssocList() ?: []);
    }

    /**
     * @param array<string, string|int> $field
     * @param array<string, string|int|float|null> $formRow
     * @return array<string, int>
     */
    private function getBreezingFormsStatsFieldValues(array $formRow, array $field, ?string $statsFilterWhere): array
    {
        $valueColumn = $this->db->quoteName('subrecords.value');
        $recordWhere = $this->getStatsRecordWhere($formRow, 'records');

        if ($statsFilterWhere !== null) {
            $recordWhere[] = $statsFilterWhere;
        }

        $query = $this->db->getQuery(true)
            ->select([
                'TRIM(' . $valueColumn . ') AS ' . $this->db->quoteName('value'),
                'COUNT(DISTINCT ' . $this->db->quoteName('records.record_id') . ') AS ' . $this->db->quoteName('total'),
            ])
            ->from($this->db->quoteName('#__contentbuilderng_records', 'records'))
            ->join('INNER', $this->db->quoteName('#__facileforms_records', 'bf_records') . ' ON ' . $this->db->quoteName('bf_records.id') . ' = ' . $this->db->quoteName('records.record_id'))
            ->join('INNER', $this->db->quoteName('#__facileforms_subrecords', 'subrecords') . ' ON ' . $this->db->quoteName('subrecords.record') . ' = ' . $this->db->quoteName('bf_records.id'))
            ->where($recordWhere)
            ->where($this->db->quoteName('bf_records.form') . ' = ' . (int) $formRow['reference_id'])
            ->where('('
                . $this->db->quoteName('subrecords.element') . ' = ' . (int) $field['reference_id']
                . ' OR ' . $this->db->quoteName('subrecords.name') . ' = ' . $this->db->quote((string) $field['name'])
                . ')')
            ->where('TRIM(' . $valueColumn . ') <> ' . $this->db->quote(''))
            ->group('TRIM(' . $valueColumn . ')')
            ->order('TRIM(' . $valueColumn . ')');
        $this->db->setQuery($query);

        return $this->formatStatsFieldRows($this->db->loadAssocList() ?: []);
    }

    /**
     * @param array<string, string|int|float|null> $formRow
     * @return list<string>
     */
    private function getStatsRecordWhere(array $formRow, string $alias = ''): array
    {
        $prefix = $alias !== '' ? $alias . '.' : '';

        return [
            $this->db->quoteName($prefix . 'type') . ' = ' . $this->db->quote((string) $formRow['type']),
            $this->db->quoteName($prefix . 'reference_id') . ' = ' . $this->db->quote((string) $formRow['reference_id']),
        ];
    }

    /**
     * @param array<array<string, string|int|float|null>> $rows
     * @return array<string, int>
     */
    private function formatStatsFieldRows(array $rows): array
    {
        $values = [];

        foreach ($rows as $row) {
            $value = (string) ($row['value'] ?? '');
            if ($value === '') {
                continue;
            }

            $values[$value] = (int) ($row['total'] ?? 0);
        }

        return $values;
    }
}
