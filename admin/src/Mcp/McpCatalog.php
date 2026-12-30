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
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use Joomla\Database\ParameterType;

/** Reads the views and the storages of the site for the MCP tools. */
final class McpCatalog
{
    /** The source type of a view showing a ContentBuilder NG storage. */
    public const STORAGE_TYPE = 'com_contentbuilderng';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * @return array{total: int, views: list<array<string, mixed>>}
     */
    public function listViews(string $search, ?bool $published, int $limit, int $offset): array
    {
        $db = $this->db;
        $filter = function (QueryInterface $query) use ($db, $search, $published): void {
            $query->from($db->quoteName('#__contentbuilderng_forms', 'f'));
            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where('(' . $db->quoteName('f.name') . ' LIKE :search1 OR ' . $db->quoteName('f.title') . ' LIKE :search2)')
                    ->bind(':search1', $like)
                    ->bind(':search2', $like);
            }
            if ($published !== null) {
                $state = (int) $published;
                $query->where($db->quoteName('f.published') . ' = :published')->bind(':published', $state, ParameterType::INTEGER);
            }
        };

        $count = $db->getQuery(true)->select('COUNT(*)');
        $filter($count);
        $total = (int) $db->setQuery($count)->loadResult();

        $elements = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__contentbuilderng_elements', 'e'))
            ->where($db->quoteName('e.form_id') . ' = ' . $db->quoteName('f.id'));

        $query = $db->getQuery(true)
            ->select($db->quoteName(['f.id', 'f.name', 'f.title', 'f.type', 'f.reference_id', 'f.published', 'f.catid']))
            ->select($db->quoteName('c.title', 'category'))
            ->select('(' . $elements . ') AS ' . $db->quoteName('element_count'))
            ->join('LEFT', $db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('f.catid'))
            ->order($db->quoteName('f.ordering') . ' ASC, ' . $db->quoteName('f.id') . ' ASC');
        $filter($query);

        $views = [];
        foreach ($db->setQuery($query, $offset, $limit)->loadAssocList() ?: [] as $row) {
            $views[] = $this->viewSummary($row) + ['element_count' => CastHelper::toInt($row['element_count'])];
        }

        return ['total' => $total, 'views' => $views];
    }

    /**
     * @return array<string, mixed>|null The view with its settings and its elements, or null when it does not exist.
     */
    public function getView(int $viewId): ?array
    {
        $db = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(array_merge(['f.id', 'f.name', 'f.type', 'f.reference_id', 'f.version', 'f.modified'], array_map(
                static fn (string $column): string => 'f.' . $column,
                array_keys(McpViewSettings::VIEW)
            ))))
            ->select($db->quoteName('c.title', 'category'))
            ->from($db->quoteName('#__contentbuilderng_forms', 'f'))
            ->join('LEFT', $db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('f.catid'))
            ->where($db->quoteName('f.id') . ' = :id')
            ->bind(':id', $viewId, ParameterType::INTEGER);
        $row = $db->setQuery($query)->loadAssoc();

        if (!is_array($row)) {
            return null;
        }

        $view = $this->viewSummary($row);
        unset($view['published'], $view['title']);
        $view['version'] = CastHelper::toInt($row['version']);
        $view['modified'] = CastHelper::toString($row['modified']);
        $view['settings'] = McpViewSettings::read(McpViewSettings::VIEW, $row);
        $view['elements'] = $this->elements($viewId);

        return $view;
    }

    /** @return list<int> */
    public function elementIds(int $viewId): array
    {
        $db = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__contentbuilderng_elements'))
            ->where($db->quoteName('form_id') . ' = :id')
            ->bind(':id', $viewId, ParameterType::INTEGER);

        return array_map(CastHelper::toInt(...), $db->setQuery($query)->loadColumn() ?: []);
    }

    /**
     * @return array{total: int, storages: list<array<string, mixed>>}
     */
    public function listStorages(string $search, int $limit, int $offset): array
    {
        $db = $this->db;
        $filter = function (QueryInterface $query) use ($db, $search): void {
            $query->from($db->quoteName('#__contentbuilderng_storages', 's'));
            if ($search !== '') {
                $like = '%' . $search . '%';
                $query->where('(' . $db->quoteName('s.name') . ' LIKE :search1 OR ' . $db->quoteName('s.title') . ' LIKE :search2)')
                    ->bind(':search1', $like)
                    ->bind(':search2', $like);
            }
        };

        $count = $db->getQuery(true)->select('COUNT(*)');
        $filter($count);
        $total = (int) $db->setQuery($count)->loadResult();

        $fields = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__contentbuilderng_storage_fields', 'sf'))
            ->where($db->quoteName('sf.storage_id') . ' = ' . $db->quoteName('s.id'));

        $query = $db->getQuery(true)
            ->select($db->quoteName(['s.id', 's.name', 's.title', 's.bytable', 's.published']))
            ->select('(' . $fields . ') AS ' . $db->quoteName('field_count'))
            ->order($db->quoteName('s.ordering') . ' ASC, ' . $db->quoteName('s.id') . ' ASC');
        $filter($query);

        $storages = [];
        foreach ($db->setQuery($query, $offset, $limit)->loadAssocList() ?: [] as $row) {
            $storages[] = $this->storageSummary($row) + ['field_count' => CastHelper::toInt($row['field_count'])];
        }

        return ['total' => $total, 'storages' => $storages];
    }

    /**
     * @return array<string, mixed>|null The storage with its fields and its views, or null when it does not exist.
     */
    public function getStorage(int $storageId): ?array
    {
        $row = $this->storageRow($storageId);

        if ($row === null) {
            return null;
        }

        $db = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'name', 'title', 'sql_type', 'field_size', 'required', 'published', 'ordering']))
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = :id')
            ->bind(':id', $storageId, ParameterType::INTEGER)
            ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC');

        $fields = [];
        foreach ($db->setQuery($query)->loadAssocList() ?: [] as $field) {
            $fields[] = [
                'id' => CastHelper::toInt($field['id']),
                'name' => CastHelper::toString($field['name']),
                'title' => CastHelper::toString($field['title']),
                'sql_type' => CastHelper::toString($field['sql_type']),
                'field_size' => $field['field_size'] === null ? null : CastHelper::toInt($field['field_size']),
                'required' => CastHelper::toInt($field['required']) === 1,
                'published' => CastHelper::toInt($field['published']) === 1,
                'ordering' => CastHelper::toInt($field['ordering']),
            ];
        }

        return $this->storageSummary($row) + ['fields' => $fields, 'view_ids' => $this->storageViewIds($storageId)];
    }

    /** @return array<string, mixed>|null */
    public function storageRow(int $storageId): ?array
    {
        $db = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'name', 'title', 'bytable', 'published']))
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $storageId, ParameterType::INTEGER);
        $row = $db->setQuery($query)->loadAssoc();

        return is_array($row) ? $row : null;
    }

    public function storageNameExists(string $name): bool
    {
        $db = $this->db;
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':name', $name);

        return (int) $db->setQuery($query)->loadResult() > 0;
    }

    /** @return list<int> */
    public function storageViewIds(int $storageId): array
    {
        $db = $this->db;
        $type = self::STORAGE_TYPE;
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__contentbuilderng_forms'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('reference_id') . ' = :id')
            ->bind(':type', $type)
            ->bind(':id', $storageId, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' ASC');

        return array_map(CastHelper::toInt(...), $db->setQuery($query)->loadColumn() ?: []);
    }

    /** @return list<array<string, mixed>> */
    private function elements(int $viewId): array
    {
        $db = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(array_merge(['id', 'reference_id', 'type'], array_keys(McpViewSettings::ELEMENT))))
            ->from($db->quoteName('#__contentbuilderng_elements'))
            ->where($db->quoteName('form_id') . ' = :id')
            ->bind(':id', $viewId, ParameterType::INTEGER)
            ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC');

        $elements = [];
        foreach ($db->setQuery($query)->loadAssocList() ?: [] as $row) {
            $elements[] = [
                'id' => CastHelper::toInt($row['id']),
                'source_field_id' => CastHelper::toString($row['reference_id']),
                'type' => CastHelper::toString($row['type']),
            ] + McpViewSettings::read(McpViewSettings::ELEMENT, $row);
        }

        return $elements;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function viewSummary(array $row): array
    {
        $type = CastHelper::toString($row['type']);

        return [
            'id' => CastHelper::toInt($row['id']),
            'name' => CastHelper::toString($row['name']),
            'title' => CastHelper::toString($row['title']),
            'source' => match ($type) {
                self::STORAGE_TYPE => 'storage',
                'com_breezingformsng' => 'breezingforms',
                default => $type,
            },
            'source_id' => CastHelper::toInt($row['reference_id']),
            'published' => CastHelper::toInt($row['published']) === 1,
            'category_id' => CastHelper::toInt($row['catid']),
            'category' => CastHelper::toString($row['category'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function storageSummary(array $row): array
    {
        return [
            'id' => CastHelper::toInt($row['id']),
            'name' => CastHelper::toString($row['name']),
            'title' => CastHelper::toString($row['title']),
            // An external table is read from the database; its fields come from its columns.
            'external_table' => CastHelper::toInt($row['bytable']) > 0,
            'published' => CastHelper::toInt($row['published']) === 1,
        ];
    }
}
