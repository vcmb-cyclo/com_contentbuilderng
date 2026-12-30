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

use Joomla\CMS\Application\AdministratorApplication;
use CB\Component\Contentbuilderng\Administrator\Model\StorageModel;
use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Date\Date;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Session state for the "Assistant": one Storage screen (new table, existing
 * table or resume) -> Fields (CSV import or manual) -> Formulaire. Mirrors the
 * getUserState()/setUserState() pattern already used by
 * RepairWorkflowService, but for a simple linear flow instead of an
 * audit/repair checklist.
 */
class StorageWizardService
{
    public const STATE_KEY = 'com_contentbuilderng.storagewizard';

    public const STEP_STORAGE = 'storage';
    public const STEP_FIELDS = 'fields';
    public const STEP_FORM = 'form';
    public const STEP_DONE = 'done';

    public const STEPS = [
        self::STEP_STORAGE,
        self::STEP_FIELDS,
        self::STEP_FORM,
        self::STEP_DONE,
    ];

    /** Source choices offered on the single "storage" screen. */
    public const string SOURCE_NEW = 'new';
    public const string SOURCE_EXISTING_TABLE = 'existing_table';
    public const string SOURCE_RESUME = 'resume';

    public const array SOURCES = [
        self::SOURCE_NEW,
        self::SOURCE_EXISTING_TABLE,
        self::SOURCE_RESUME,
    ];

    /** How the columns of a new internal table are created. */
    public const string FIELDS_MANUAL = 'manual';
    public const string FIELDS_FILE = 'file';

    public function __construct(private readonly AdministratorApplication $app)
    {
    }

    /** @return array<string, int|string|false> */
    public function createState(): array
    {
        return [
            'started' => false,
            'current_step' => self::STEP_STORAGE,
            'storage_id' => 0,
            'form_id' => 0,
            'started_at' => (new Date())->toSql(),
        ];
    }

    /** @return array<mixed> */
    public function getState(): array
    {
        $state = $this->app->getUserState(self::STATE_KEY, []);

        if (!is_array($state) || $state === [] || !isset($state['current_step'])) {
            return $this->createState();
        }

        return $state;
    }

    /** @param array<mixed> $state */
    public function saveState(array $state): void
    {
        $this->app->setUserState(self::STATE_KEY, $state);
    }

    public function reset(): void
    {
        $this->app->setUserState(self::STATE_KEY, $this->createState());
    }

    /**
     * @param array<mixed> $state
     * @return array<mixed>
     */
    public function advanceTo(array $state, string $step): array
    {
        $state['current_step'] = in_array($step, self::STEPS, true) ? $step : self::STEP_STORAGE;

        return $state;
    }

    /**
     * @param array<mixed> $state
     * @return array<mixed>
     */
    public function returnToStorage(array $state): array
    {
        $state['pending_storage_input'] = [
            'source' => self::SOURCE_RESUME,
            'existing_storage_id' => CastHelper::toInt($state['storage_id'] ?? 0),
        ];
        $state['storage_id'] = 0;
        $state['form_id'] = 0;

        return $this->advanceTo($state, self::STEP_STORAGE);
    }

    public function stepIndex(string $step): int
    {
        $index = array_search($step, self::STEPS, true);

        return $index === false ? 0 : (int) $index;
    }

    /**
     * Number of user-defined fields of a storage. The system columns created
     * with every table (id, created, ...) do not count: a storage that only
     * has them is still empty and cannot produce an editable form.
     */
    public function countUserFields(DatabaseInterface $db, int $storageId): int
    {
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . $storageId)
            ->whereNotIn($db->quoteName('name'), StorageModel::SYSTEM_FIELD_NAMES, ParameterType::STRING);
        $db->setQuery($query);

        return (int) $db->loadResult();
    }
}
