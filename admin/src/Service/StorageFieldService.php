<?php

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\StorageColumnTypeHelper;

class StorageFieldService
{
    public function __construct(
        private readonly DatabaseInterface $db
    ) {
    }

    /** @param array<string, int|string> $fieldData */
    public function addField(int $storageId, array $fieldData): void
    {
        Logger::info("Demande d'ajout du champ " . json_encode($fieldData) . " dont la table a un storageId $storageId.");

        $db = $this->db;

        // 1) Charger le storage
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'name', 'bytable']))
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('id') . ' = ' . (int) $storageId);
        $db->setQuery($query);
        $storage = $db->loadObject();

        if (!$storage) {
            throw new \RuntimeException('Storage not found: ' . $storageId);
        }

        if ((int) $storage->bytable > 0) {
            throw new \RuntimeException('bytable=1 : ajoute les champs via la synch bytable, pas via addField');
        }

        $storageName = trim((string) $storage->name);
        if ($storageName === '') {
            throw new \RuntimeException('Storage name vide : impossible de créer la colonne');
        }

        // 2) Normalize the field name using the established storage format
        $rawName = trim((string) ($fieldData['name'] ?? ''));
        $name = (string) preg_replace("/[^a-zA-Z0-9_\s]/isU", "_", $rawName);
        $name = str_replace([' ', "\n", "\r", "\t"], ['_'], $name);
        $name = (string) preg_replace("/^([0-9\s])/isU", "field$1$2", $name);
        $name = $name === '' ? ('field' . mt_rand(0, mt_getrandmax())) : $name;

        $title = trim((string) ($fieldData['title'] ?? ''));
        $title = ($title !== '') ? $title : $name;
        $sqlType = StorageColumnTypeHelper::normalize((string) ($fieldData['sql_type'] ?? StorageColumnTypeHelper::DEFAULT_TYPE));
        $fieldSize = StorageColumnTypeHelper::normalizeSize($sqlType, $fieldData['field_size'] ?? null);

        $isGroup  = (int) ($fieldData['is_group'] ?? 0);
        $groupDef = (string) ($fieldData['group_definition'] ?? '');

        // 3) Idempotent : si le champ existe déjà dans storage_fields -> stop
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . (int) $storageId)
            ->where($db->quoteName('name') . ' = ' . $db->quote($name));
        $db->setQuery($query);
        $existingId = (int) $db->loadResult();

        if ($existingId > 0) {
            return;
        }

        // 4) Calcul ordering (max+1)
        $query = $db->getQuery(true)
            ->select('COALESCE(MAX(' . $db->quoteName('ordering') . '), 0) + 1')
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . (int) $storageId);
        $db->setQuery($query);
        $ordering = (int) $db->loadResult();

        // 5) Insert storage_fields
        $query = $db->getQuery(true)
            ->insert($db->quoteName('#__contentbuilderng_storage_fields'))
            ->columns($db->quoteName(['ordering', 'storage_id', 'name', 'title', 'sql_type', 'field_size', 'is_group', 'group_definition', 'published']))
            ->values(
                (int) $ordering . ', '
                . (int) $storageId . ', '
                . $db->quote($name) . ', '
                . $db->quote($title) . ', '
                . $db->quote($sqlType) . ', '
                . ($fieldSize === null ? 'NULL' : (int) $fieldSize) . ', '
                . (int) $isGroup . ', '
                . $db->quote($groupDef) . ', '
                . '1'
            );
        $db->setQuery($query);
        $db->execute();

        // 6) Ajouter la colonne dans la table data, UNIQUEMENT si la table existe
        $prefixedTable = $db->getPrefix() . $storageName;
        $tables = $db->getTableList();

        if (!in_array($prefixedTable, $tables, true)) {
            // Table pas encore créée : on laisse le champ en metadata,
            // et on pourra créer les colonnes plus tard (via une commande "sync" si tu veux).
            return;
        }

        // 7) Idempotent : si la colonne existe déjà -> stop
        $cols = $db->getTableColumns($prefixedTable, true);
        if (isset($cols[$name])) {
            return;
        }

        $db->setQuery('ALTER TABLE ' . $db->quoteName('#__' . $storageName) . ' ADD ' . $db->quoteName($name) . ' ' . StorageColumnTypeHelper::sqlDefinition($sqlType, $fieldSize));
        $db->execute();
    }
}
