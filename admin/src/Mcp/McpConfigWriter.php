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
use CB\Component\Contentbuilderng\Administrator\Model\FormModel;
use CB\Component\Contentbuilderng\Administrator\Model\StorageModel;
use CB\Component\Contentbuilderng\Administrator\Service\DirectStorageFormProvisioningService;
use CB\Component\Contentbuilderng\Administrator\Service\FormVersioning;
use CB\Component\Contentbuilderng\Administrator\Service\StorageFieldService;
use Joomla\CMS\Date\Date;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Changes the configuration of ContentBuilder NG for the MCP tools, through
 * the same services as the storage wizard and with the version history of
 * the views.
 */
final class McpConfigWriter
{
    /** The note of the versions a change through MCP stores. */
    public const VERSION_NOTE = 'Changed through MCP';

    /**
     * @param \Closure(): StorageModel $storageModel A new storage model for each storage created.
     */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly McpCatalog $catalog,
        private readonly \Closure $storageModel,
        private readonly StorageFieldService $fields,
        private readonly DirectStorageFormProvisioningService $provisioning,
        private readonly FormModel $forms
    ) {
    }

    /**
     * Creates a storage with its database table and its fields.
     *
     * @param list<array<string, mixed>> $fields
     * @return int The id of the storage
     */
    public function createStorage(string $name, string $title, array $fields): int
    {
        $name = StorageModel::normalizeStorageName($name);
        $maxLength = 64 - strlen($this->db->getPrefix());

        if ($name === '') {
            throw new ToolException('The storage name must contain letters, digits or underscores.');
        }
        if (strlen($name) > $maxLength) {
            throw new ToolException(sprintf('The storage name must have at most %d characters.', $maxLength));
        }
        if ($this->catalog->storageNameExists($name) || in_array($this->db->getPrefix() . $name, $this->db->getTableList(), true)) {
            throw new ToolException(sprintf('A storage or a table named "%s" already exists.', $name));
        }
        $this->checkFieldNames($fields);

        $model = ($this->storageModel)();
        $data = ['id' => 0, 'name' => $name, 'title' => $title, 'bytable' => '', 'published' => 1, 'ordering' => 0];

        if (!$model->save($data)) {
            throw new ToolException('The storage could not be created.');
        }

        $storageId = CastHelper::toInt($model->getState($model->getName() . '.id', 0));

        if ($storageId < 1) {
            throw new ToolException('The storage could not be created.');
        }

        $model->ensureDataTable($storageId, true, null);
        $this->addFields($storageId, $fields);

        return $storageId;
    }

    /**
     * Adds fields, and their columns, to a storage of its own table.
     *
     * @param list<array<string, mixed>> $fields
     * @return list<string> The names of the fields of the storage after the change
     */
    public function addFields(int $storageId, array $fields): array
    {
        $this->checkFieldNames($fields);
        $storage = $this->catalog->storageRow($storageId);

        if ($storage === null) {
            throw new ToolException(sprintf('No storage has the id %d.', $storageId));
        }
        if (CastHelper::toInt($storage['bytable']) > 0) {
            throw new ToolException('The fields of a storage on an external table come from the columns of that table: they cannot be added here.');
        }
        foreach ($fields as $field) {
            $this->fields->addField($storageId, [
                'name' => CastHelper::toString($field['name']),
                'title' => CastHelper::toString($field['title'] ?? ''),
                'sql_type' => CastHelper::toString($field['sql_type'] ?? 'text'),
                'field_size' => isset($field['field_size']) ? CastHelper::toInt($field['field_size']) : '',
            ]);
        }

        $storage = $this->catalog->getStorage($storageId) ?? [];

        /** @var list<array{name: string}> $current */
        $current = $storage['fields'] ?? [];

        return array_column($current, 'name');
    }

    /**
     * Creates the view of a storage, or adds the new fields of the storage to its existing view.
     *
     * @return array{id: int, created: bool}
     */
    public function provisionView(int $storageId): array
    {
        if ($this->catalog->storageRow($storageId) === null) {
            throw new ToolException(sprintf('No storage has the id %d.', $storageId));
        }

        $existing = $this->catalog->storageViewIds($storageId);
        $db = $this->db;
        $versioning = new FormVersioning($db, $this->forms);
        $existingId = $existing[0] ?? 0;
        $db->transactionStart();

        try {
            if ($existingId > 0) {
                $versioning->keepOrigin($existingId);
            }

            $before = $existingId > 0 ? $this->viewSnapshot($existingId) : null;
            $viewId = $this->provisioning->resolveOrCreateFormId($storageId, 'thoth', true);

            if ($viewId < 1) {
                throw new ToolException('The view could not be created.');
            }

            if ($existingId === 0 && FormVersioning::isEnabled()) {
                $versioning->keepOrigin($viewId, self::VERSION_NOTE);
            } elseif ($before === null || $before !== $this->viewSnapshot($viewId)) {
                $versioning->record($viewId, self::VERSION_NOTE);
            }

            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();

            throw $e;
        }

        return ['id' => $viewId, 'created' => !in_array($viewId, $existing, true)];
    }

    /** @return array{view: array<string, mixed>|null, elements: list<array<string, mixed>>} */
    private function viewSnapshot(int $viewId): array
    {
        $db = $this->db;
        $view = $db->setQuery(
            $db->getQuery(true)->select('*')->from($db->quoteName('#__contentbuilderng_forms'))
                ->where($db->quoteName('id') . ' = ' . $viewId)
        )->loadAssoc();
        $elements = $db->setQuery(
            $db->getQuery(true)->select('*')->from($db->quoteName('#__contentbuilderng_elements'))
                ->where($db->quoteName('form_id') . ' = ' . $viewId)->order($db->quoteName('id'))
        )->loadAssocList();

        return ['view' => is_array($view) ? $view : null, 'elements' => array_values($elements ?: [])];
    }

    /**
     * Changes settings of a view and of its elements, and stores the new version of the view.
     *
     * @param array<string, mixed>       $settings Checked against McpViewSettings::VIEW
     * @param list<array<string, mixed>> $elements Each with its id, checked against McpViewSettings::ELEMENT
     * @return int The new version number of the view
     */
    public function updateView(int $viewId, array $settings, array $elements, User $user): int
    {
        $db = $this->db;
        $ids = $this->catalog->elementIds($viewId);

        foreach ($elements as $element) {
            $elementId = CastHelper::toInt($element['id']);
            if (!in_array($elementId, $ids, true)) {
                throw new ToolException(sprintf('The view %d has no element with the id %d.', $viewId, $elementId));
            }
        }
        if (isset($settings['catid']) && CastHelper::toInt($settings['catid']) > 0 && !$this->categoryExists(CastHelper::toInt($settings['catid']))) {
            throw new ToolException(sprintf('No ContentBuilder NG category has the id %d.', CastHelper::toInt($settings['catid'])));
        }

        $versioning = new FormVersioning($db, $this->forms);
        // The state of the view before its first change is kept as its version of origin.
        $versioning->keepOrigin($viewId);

        $db->transactionStart();

        try {
            $columns = McpViewSettings::toColumns($settings);
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_forms'))
                ->set($db->quoteName('modified') . ' = ' . $db->quote((new Date())->toSql()))
                // modified_by is a varchar column, as FormModel::prepareTable() writes it.
                ->set($db->quoteName('modified_by') . ' = ' . $db->quote((string) (int) $user->id))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $viewId, ParameterType::INTEGER);
            foreach ($columns as $column => $value) {
                $query->set($db->quoteName($column) . ' = ' . (is_int($value) ? $value : $db->quote($value)));
            }
            $db->setQuery($query)->execute();

            foreach ($elements as $element) {
                $elementId = CastHelper::toInt($element['id']);
                unset($element['id']);
                $values = McpViewSettings::toColumns($element);

                if ($values === []) {
                    continue;
                }

                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__contentbuilderng_elements'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->where($db->quoteName('form_id') . ' = :view')
                    ->bind(':id', $elementId, ParameterType::INTEGER)
                    ->bind(':view', $viewId, ParameterType::INTEGER);
                foreach ($values as $column => $value) {
                    $query->set($db->quoteName($column) . ' = ' . (is_int($value) ? $value : $db->quote($value)));
                }
                $db->setQuery($query)->execute();
            }

            $version = $versioning->record($viewId, self::VERSION_NOTE);
            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();

            throw $e;
        }

        return $version;
    }

    /**
     * @param list<array<string, mixed>> $fields
     */
    private function checkFieldNames(array $fields): void
    {
        $names = [];

        foreach ($fields as $field) {
            $name = CastHelper::toString($field['name']);
            // Accept identifiers that StorageFieldService will store unchanged.
            if (preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]{0,63}\z/D', $name) !== 1) {
                throw new ToolException('Field names must start with a letter or underscore and contain only letters, digits and underscores (64 characters maximum).');
            }
            $name = strtolower($name);
            if (in_array($name, StorageModel::SYSTEM_FIELD_NAMES, true)) {
                throw new ToolException(sprintf('"%s" is a system field of every storage: choose another name.', $name));
            }
            if (in_array($name, $names, true)) {
                throw new ToolException(sprintf('The field "%s" is given twice.', $name));
            }
            $names[] = $name;
        }
    }

    private function categoryExists(int $categoryId): bool
    {
        $db = $this->db;
        $extension = 'com_contentbuilderng';
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('extension') . ' = :extension')
            ->bind(':id', $categoryId, ParameterType::INTEGER)
            ->bind(':extension', $extension);

        return (int) $db->setQuery($query)->loadResult() > 0;
    }
}
