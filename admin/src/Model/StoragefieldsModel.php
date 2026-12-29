<?php

/**
 * ContentBuilder NG Storage fields list model.
 *
 * @package     ContentBuilderNG
 * @subpackage  Administrator.Model
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2024–2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Model;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\QueryInterface;
use Joomla\Database\ParameterType;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Table\StorageFieldsTable;

class StoragefieldsModel extends ListModel
{
    /**
     * Storage id to filter on.
     *
     * @var int
     */
    private int $storageId = 0;

    private function getComponent(): ContentbuilderngComponent
    {
        $component = RuntimeContextHelper::getApplication()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    private function getApp(): CMSApplication
    {
        $app = $this->getComponent()->getContainer()->get(CMSApplicationInterface::class);

        if (!$app instanceof CMSApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    /** @param array<string, mixed> $config */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $this->filter_fields = [
            'id',
            'name',
            'title',
            'sql_type',
            'field_size',
            'required',
            'group_definition',
            'published',
            'ordering'
        ];

        parent::__construct($config, $factory);
    }

    public function setStorageId(int $storageId): void
    {
        $this->storageId = $storageId;
        $this->setState('storage.id', $storageId);
    }

    /**
     * @return array<int,string>
     */
    public function getFieldNames(): array
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('name'))
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . CastHelper::toInt($this->getState('storage.id', $this->storageId)));

        $db->setQuery($query);

        return array_map('strval', $db->loadColumn());
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    protected function populateState($ordering = 'ordering', $direction = 'asc'): void
    {
        $app = $this->getApp();
        $context = $this->context ?: 'com_contentbuilderng.storagefields';
        $storageId = (int) $this->storageId;

        if (!$storageId) {
            $storageId = $app->getInput()->getInt('id', 0);
            if (!$storageId) {
                $jform = (array) $app->getInput()->post->get('jform', [], 'array');
                $storageId = CastHelper::toInt($jform['id'] ?? 0);
            }
        }

        $this->storageId = $storageId;
        $this->setState('storage.id', $storageId);

        $published = $app->getUserStateFromRequest(
            'com_contentbuilderng.storagefields.filter.published',
            'filter_published',
            '',
            'string'
        );
        $this->setState('filter.published', $published);

        parent::populateState($ordering, $direction);

        // Joomla core may reset list.start to 0 when list[] exists without list[limit].
        // Re-apply a consistent pagination state for this screen.
        $listInput = (array) $app->getInput()->get('list', [], 'array');
        if (array_key_exists('limit', $listInput)) {
            $effectiveLimit = (int) $listInput['limit'];
        } elseif ($app->getInput()->get('limit', null, 'raw') !== null) {
            $effectiveLimit = CastHelper::toInt($app->getInput()->getInt('limit', CastHelper::toInt($app->get('list_limit'))));
        } else {
            $effectiveLimit = CastHelper::toInt($app->getUserState($context . '.list.limit', CastHelper::toInt($app->get('list_limit'))));
        }
        $effectiveLimit = max(0, $effectiveLimit);

        // Joomla admin pagination links set "limitstart"; prefer it over stale list[start].
        if ($app->getInput()->get('limitstart', null, 'raw') !== null) {
            $requestedStart = (int) $app->getInput()->getInt('limitstart', 0);
        } elseif (array_key_exists('start', $listInput)) {
            $requestedStart = (int) $listInput['start'];
        } elseif ($app->getInput()->get('start', null, 'raw') !== null) {
            $requestedStart = (int) $app->getInput()->getInt('start', 0);
        } else {
            $requestedStart = CastHelper::toInt($app->getUserState($context . '.list.start', 0));
        }

        $effectiveStart = ($effectiveLimit !== 0) ? (int) (floor($requestedStart / $effectiveLimit) * $effectiveLimit) : 0;
        $effectiveStart = max(0, $effectiveStart);

        $this->setState('list.limit', $effectiveLimit);
        $this->setState('list.start', $effectiveStart);
        // Keep alias fields in sync for consumers still reading these keys.
        $this->setState('limit', $effectiveLimit);
        $this->setState('limitstart', $effectiveStart);

        $app->setUserState($context . '.list.limit', $effectiveLimit);
        $app->setUserState($context . '.list.start', $effectiveStart);
        $app->setUserState($context . '.limitstart', $effectiveStart);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    protected function getListQuery(): QueryInterface
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select(array_map([$db, 'quoteName'], [
            'id',
            'storage_id',
            'name',
            'title',
            'sql_type',
            'field_size',
            'required',
            'is_group',
            'group_definition',
            'ordering',
            'published'
        ]))
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . CastHelper::toInt($this->getState('storage.id', 0)));

        $published = $this->getState('filter.published');
        if (is_numeric($published)) {
            $query->where($db->quoteName('published') . ' = ' . (int) $published);
        }

        $orderCol  = CastHelper::toString($this->getState('list.ordering', ''));
        $orderDirn = strtolower(CastHelper::toString($this->getState('list.direction', '')));

        $input = $this->getApp()->getInput();
        $list = (array) $input->get('list', [], 'array');
        $requestedOrder = isset($list['ordering']) ? preg_replace('/[^a-zA-Z0-9_\\.]/', '', CastHelper::toString($list['ordering'])) : '';
        $requestedDir = strtolower(CastHelper::toString($list['direction'] ?? ''));

        if ($requestedOrder !== '') {
            $orderCol = $requestedOrder;
            $this->setState('list.ordering', $orderCol);
        }

        if ($requestedDir === 'asc' || $requestedDir === 'desc') {
            $orderDirn = $requestedDir;
            $this->setState('list.direction', $orderDirn);
        }

        $orderCol  = $orderCol ?: 'ordering';
        $orderDirn = $orderDirn ?: 'asc';

        $query->order($db->escape($orderCol) . ' ' . $db->escape($orderDirn));

        return $query;
    }

    /** @param array<mixed> $options */
    #[\Override]
    public function getTable($name = 'StorageFields', $prefix = 'CB\\Component\\Contentbuilderng\\Administrator\\Table\\', $options = [])
    {
        if ($name === 'StorageFields') {
            return new StorageFieldsTable($this->getDatabase());
        }

        return parent::getTable($name, $prefix, $options);
    }

    public function move(int $direction): bool
    {
        $storageId = CastHelper::toInt($this->getState('storage.id', 0));
        if (!$storageId) {
            return false;
        }

        $cid = array_map(CastHelper::toInt(...), (array) $this->getApp()->getInput()->post->get('cid', [], 'array'));
        $pk = CastHelper::toInt($cid[0] ?? 0);

        if (!$pk) {
            return false;
        }

        $table = $this->getTable();
        if (!$table->load($pk)) {
            return false;
        }

        return (bool) $table->move($direction, 'storage_id = ' . $storageId);
    }

    /**
     * @param array<mixed> $order
     * @param array<mixed> $pks
     */
    public function saveorder(?array $pks = null, ?array $order = null): bool
    {
        $storageId = CastHelper::toInt($this->getState('storage.id', 0));
        if (!$storageId) {
            return false;
        }

        $pks = array_values((array) ($pks ?? []));
        $order = array_values((array) ($order ?? []));

        if (empty($pks) || empty($order)) {
            return false;
        }

        $table = $this->getTable();

        try {
            foreach ($pks as $i => $pk) {
                if (!$table->load(CastHelper::toInt($pk))) {
                    return false;
                }
                $table->ordering = CastHelper::toInt($order[$i] ?? 0);
                if (!$table->store()) {
                    return false;
                }
            }

            $table->reorder('storage_id = ' . $storageId);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /** @param array<mixed> $pks */
    public function publish(array $pks, int $value = 1): bool
    {
        $pks = (array) $pks;

        if (empty($pks)) {
            throw new \RuntimeException(Text::_('JLIB_DATABASE_ERROR_NO_ROWS_SELECTED'));
        }

        $pks = array_values(array_filter(array_map(CastHelper::toInt(...), $pks)));

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__contentbuilderng_storage_fields'))
            ->set($db->quoteName('published') . ' = ' . (int) $value)
            ->where($db->quoteName('id') . ' IN (' . implode(',', $pks) . ')');

        $db->setQuery($query);

        try {
            $db->execute();
        } catch (\Throwable $e) {
            throw new \RuntimeException($e->getMessage(), 0, $e);
        }

        return true;
    }

    /**
     * Deletes the given storage_fields rows (scoped to the current storage,
     * system fields excluded) and, for a component-managed table
     * (bytable=0), drops the matching physical column. External tables
     * (bytable=1) only get their CB-side metadata removed.
     *
     * @param array<mixed> $pks
     * @return int Number of fields actually deleted.
     */
    public function delete(array $pks): int
    {
        $pks = (array) $pks;

        if (empty($pks)) {
            throw new \RuntimeException(Text::_('JLIB_DATABASE_ERROR_NO_ROWS_SELECTED'));
        }

        $pks = array_values(array_filter(array_map(CastHelper::toInt(...), $pks)));

        if (empty($pks)) {
            throw new \RuntimeException(Text::_('JLIB_DATABASE_ERROR_NO_ROWS_SELECTED'));
        }

        $storageId = CastHelper::toInt($this->getState('storage.id', 0));

        if (!$storageId) {
            throw new \RuntimeException(Text::_('JLIB_DATABASE_ERROR_NO_ROWS_SELECTED'));
        }

        $db = $this->getDatabase();

        $storageQuery = $db->getQuery(true)
            ->select($db->quoteName(['name', 'bytable']))
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('id') . ' = :storageId')
            ->bind(':storageId', $storageId, ParameterType::INTEGER);
        $db->setQuery($storageQuery);
        $storage = $db->loadAssoc();

        if (!is_array($storage)) {
            throw new \RuntimeException('Storage introuvable.');
        }

        if ((int) ($storage['bytable'] ?? 0) === 2) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_READONLY_EXTERNAL_STORAGE_MSG'));
        }

        $systemFields = ['id', 'storage_id', 'user_id', 'created', 'created_by', 'modified_user_id', 'modified', 'modified_by'];

        $fieldsQuery = $db->getQuery(true)
            ->select($db->quoteName(['id', 'name']))
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('id') . ' IN (' . implode(',', $pks) . ')')
            ->where($db->quoteName('storage_id') . ' = :storageId2')
            ->bind(':storageId2', $storageId, ParameterType::INTEGER);
        $db->setQuery($fieldsQuery);
        $fields = $db->loadAssocList() ?: [];

        $fields = array_values(array_filter(
            $fields,
            static fn (array $field): bool => !in_array((string) $field['name'], $systemFields, true)
        ));

        if (empty($fields)) {
            return 0;
        }

        $isExternalTable = ((int) ($storage['bytable'] ?? 0) > 0);

        if (!$isExternalTable) {
            $storageName = trim((string) $storage['name']);
            $prefixedTable = $db->getPrefix() . $storageName;
            $tables = $db->getTableList();

            if ($storageName !== '' && in_array($prefixedTable, $tables, true)) {
                $cols = $db->getTableColumns($prefixedTable, true);

                foreach ($fields as $field) {
                    $columnName = (string) $field['name'];

                    if (isset($cols[$columnName])) {
                        $db->setQuery(
                            'ALTER TABLE ' . $db->quoteName('#__' . $storageName)
                            . ' DROP COLUMN ' . $db->quoteName($columnName)
                        );
                        $db->execute();
                    }
                }
            }
        }

        $ids = array_map(static fn (array $field): int => (int) $field['id'], $fields);

        $deleteQuery = $db->getQuery(true)
            ->delete($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('id') . ' IN (' . implode(',', $ids) . ')');
        $db->setQuery($deleteQuery);
        $db->execute();

        return count($ids);
    }
}
