<?php

/**
 * ContentBuilder NG - versions of a view.
 *
 * @package     ContentBuilder NG
 * @author      Xavier DANO
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Model\FormModel;
use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\ContentHistory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Versions of a view, kept in the Joomla content history: each save gives the
 * view its next version number and stores a copy of its row, of its elements
 * and of its list states, which can be restored later.
 *
 * The history is the Joomla 6 version history of models: FormModel uses
 * VersionableModelTrait, as the article model does.
 */
final class FormVersioning
{
    public const TYPE_ALIAS = 'com_contentbuilderng.form';

    /** Names of the related rows in the version data: not columns of the view. */
    public const ELEMENTS = 'cb_elements';
    public const LIST_STATES = 'cb_list_states';

    /**
     * Columns a restore leaves as they are: identity, data source,
     * publication and audit.
     */
    private const KEPT_COLUMNS = [
        'id', 'type', 'reference_id', 'published', 'version',
        'created', 'created_by', 'modified', 'modified_by',
    ];

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly FormModel $forms
    ) {
    }

    public static function isEnabled(): bool
    {
        return (bool) ComponentHelper::getParams('com_contentbuilderng')->get('save_history', 0);
    }

    /**
     * Gives the saved view its next version number, as ArticleModel does at
     * each save, and keeps it in the history.
     *
     * All or nothing: a failure leaves neither a new number nor a history row.
     *
     * With $keepForever, the version it stores is marked "keep forever".
     *
     * @return int The new version number
     */
    public function record(int $formId, string $note = '', bool $keepForever = false): int
    {
        $db = $this->db;
        // A savepoint inside the transaction of a restore, a transaction on
        // its own: a plain start would commit the restore's open transaction.
        $db->transactionStart(true);

        try {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__contentbuilderng_forms'))
                    ->set($db->quoteName('version') . ' = ' . $db->quoteName('version') . ' + 1')
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $formId, ParameterType::INTEGER)
            )->execute();

            $version = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('version'))
                    ->from($db->quoteName('#__contentbuilderng_forms'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $formId, ParameterType::INTEGER)
            )->loadResult();

            if (self::isEnabled()) {
                $this->forms->setState($this->forms->getName() . '.id', $formId);
                $itemId = self::TYPE_ALIAS . '.' . $formId;
                $lastVersion = $this->lastHistoryId($itemId);

                // Saved without its note: given a note, Joomla rewrites the note and
                // the date of a version already holding the same content.
                if (!$this->forms->storeVersion([], self::TYPE_ALIAS)) {
                    throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_FORM_VERSION_NOT_STORED'));
                }

                $newVersion = $this->lastHistoryId($itemId);

                if ($note !== '' && $newVersion > $lastVersion) {
                    // The note column of the history holds 255 characters.
                    $note = mb_substr($note, 0, 255);
                    $db->setQuery(
                        $db->getQuery(true)
                            ->update($db->quoteName('#__history'))
                            ->set($db->quoteName('version_note') . ' = :note')
                            ->where($db->quoteName('version_id') . ' = :versionId')
                            ->bind(':note', $note)
                            ->bind(':versionId', $newVersion, ParameterType::INTEGER)
                    )->execute();
                }

                if ($keepForever && $newVersion > $lastVersion) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->update($db->quoteName('#__history'))
                            ->set($db->quoteName('keep_forever') . ' = 1')
                            ->where($db->quoteName('version_id') . ' = :keepVersionId')
                            ->bind(':keepVersionId', $newVersion, ParameterType::INTEGER)
                    )->execute();
                }
            }

            $db->transactionCommit(true);
        } catch (\Throwable $e) {
            $db->transactionRollback(true);

            throw $e;
        }

        return $version;
    }

    /**
     * Stores the current state of the view as its version of origin, kept
     * forever, when it has no version yet: a view at version 0 goes to 1.
     */
    public function keepOrigin(int $formId, string $note = ''): void
    {
        if (!self::isEnabled() || $formId <= 0 || $this->hasHistory($formId)) {
            return;
        }

        $this->record($formId, $note !== '' ? $note : Text::_('COM_CONTENTBUILDERNG_FORM_VERSION_NOTE_ORIGIN'), true);
    }

    /**
     * Reads a version of a view from the history.
     *
     * @return array{versionId: int, formId: int, saveDate: string, note: string, columns: array<string, mixed>, elements: list<array<string, mixed>>, listStates: list<array<string, mixed>>}
     */
    public function load(int $versionId): array
    {
        $history = new ContentHistory($this->db);
        $prefix = self::TYPE_ALIAS . '.';

        if ($versionId <= 0 || !$history->load($versionId) || !str_starts_with((string) $history->item_id, $prefix)) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_FORM_VERSION_NOT_FOUND'));
        }

        $formId = (int) substr((string) $history->item_id, \strlen($prefix));
        $columns = json_decode((string) $history->version_data, true);

        if ($formId <= 0 || !\is_array($columns) || !\is_array($columns[self::ELEMENTS] ?? null) || !\is_array($columns[self::LIST_STATES] ?? null)) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_FORM_VERSION_NOT_FOUND'));
        }

        $elements = array_values(array_filter($columns[self::ELEMENTS], \is_array(...)));
        $listStates = array_values(array_filter($columns[self::LIST_STATES], \is_array(...)));
        unset($columns[self::ELEMENTS], $columns[self::LIST_STATES]);

        /** @var array<string, mixed> $columns */
        /** @var list<array<string, mixed>> $elements */
        /** @var list<array<string, mixed>> $listStates */
        return [
            'versionId' => $versionId,
            'formId' => $formId,
            'saveDate' => (string) $history->save_date,
            'note' => (string) $history->version_note,
            'columns' => $columns,
            'elements' => $elements,
            'listStates' => $listStates,
        ];
    }

    /**
     * Puts back what a version holds: the options of the view, its elements
     * and its list states, for the columns the tables still have. The caller
     * wraps it in a transaction.
     *
     * @param array{formId: int, columns: array<string, mixed>, elements: list<array<string, mixed>>, listStates: list<array<string, mixed>>} $version
     */
    public function restore(array $version): void
    {
        $formId = $version['formId'];

        $this->restoreOptions($formId, $version['columns']);
        $this->restoreElements($formId, $version['elements']);
        $this->restoreListStates($formId, $version['listStates']);
    }

    /** @param array<string, mixed> $columns */
    private function restoreOptions(int $formId, array $columns): void
    {
        $db = $this->db;
        $existing = $db->getTableColumns('#__contentbuilderng_forms');
        $query = $db->getQuery(true)->update($db->quoteName('#__contentbuilderng_forms'));
        $set = 0;

        foreach ($columns as $column => $value) {
            if (\in_array($column, self::KEPT_COLUMNS, true) || !isset($existing[$column]) || \is_array($value)) {
                continue;
            }

            $query->set($db->quoteName($column) . ' = ' . ($value === null ? 'NULL' : $db->quote(CastHelper::toString($value))));
            $set++;
        }

        if ($set === 0) {
            return;
        }

        $query->where($db->quoteName('id') . ' = :id')->bind(':id', $formId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * Elements of the version are updated, or created again when deleted since;
     * elements added since are removed.
     *
     * @param list<array<string, mixed>> $elements
     */
    private function restoreElements(int $formId, array $elements): void
    {
        $db = $this->db;
        $existing = $db->getTableColumns('#__contentbuilderng_elements');
        $current = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__contentbuilderng_elements'))
                ->where($db->quoteName('form_id') . ' = :form')
                ->bind(':form', $formId, ParameterType::INTEGER)
        )->loadColumn());
        $kept = [];

        foreach ($elements as $element) {
            $row = (object) array_intersect_key($element, $existing);
            $row->form_id = $formId;
            $id = (int) ($row->id ?? 0);
            $kept[] = $id;

            if ($id > 0 && \in_array($id, $current, true)) {
                $db->updateObject('#__contentbuilderng_elements', $row, 'id', true);
            } else {
                $db->insertObject('#__contentbuilderng_elements', $row);
            }
        }

        $removed = array_values(array_diff($current, $kept));

        if ($removed !== []) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName('#__contentbuilderng_elements'))
                    ->whereIn($db->quoteName('id'), $removed)
            )->execute();
        }
    }

    /** @param list<array<string, mixed>> $states */
    private function restoreListStates(int $formId, array $states): void
    {
        $db = $this->db;
        $existing = $db->getTableColumns('#__contentbuilderng_list_states');

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName('#__contentbuilderng_list_states'))
                ->where($db->quoteName('form_id') . ' = :form')
                ->bind(':form', $formId, ParameterType::INTEGER)
        )->execute();

        foreach ($states as $state) {
            $row = (object) array_intersect_key($state, $existing);
            $row->form_id = $formId;
            $db->insertObject('#__contentbuilderng_list_states', $row);
        }
    }

    /** Whether the view already has a version in the history. */
    private function hasHistory(int $formId): bool
    {
        return $this->lastHistoryId(self::TYPE_ALIAS . '.' . $formId) > 0;
    }

    /** The latest history row of the item, 0 when it has none. */
    private function lastHistoryId(string $itemId): int
    {
        return (int) $this->db->setQuery(
            $this->db->getQuery(true)
                ->select('MAX(' . $this->db->quoteName('version_id') . ')')
                ->from($this->db->quoteName('#__history'))
                ->where($this->db->quoteName('item_id') . ' = :itemId')
                ->bind(':itemId', $itemId)
        )->loadResult();
    }

    /** Removes the history of deleted views. */
    public static function deleteHistory(DatabaseInterface $db, int $formId): void
    {
        $itemId = self::TYPE_ALIAS . '.' . $formId;
        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName('#__history'))
                ->where($db->quoteName('item_id') . ' = :itemId')
                ->bind(':itemId', $itemId)
        )->execute();
    }
}
