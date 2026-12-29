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
use Joomla\CMS\Date\Date;

/**
 * Session state for the "Assistant" (Storage creation wizard): Storage ->
 * Fields (CSV import or manual) -> Formulaire. Mirrors the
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

    /**
     * Sub-steps walked through inside STEP_STORAGE before a storage_id is
     * settled: pick whether to resume an existing storage or start a new
     * one, then (new storage only) how it should be created, then its
     * name/title.
     */
    public const SUBSTEP_MODE = 'mode';
    public const SUBSTEP_PICK_EXISTING = 'pick_existing';
    public const SUBSTEP_CREATION_MODE = 'creation_mode';
    public const SUBSTEP_INITIALIZATION_MODE = 'initialization_mode';
    public const SUBSTEP_NAME = 'name';

    public const MODE_RESUME = 'resume';
    public const MODE_NEW = 'new';

    public const CREATION_MODE_EXISTING_TABLE = 'existing_table';
    public const CREATION_MODE_MANUAL = 'manual';
    public const CREATION_MODE_FILE = 'file';
    public const STORAGE_SOURCE_INTERNAL = 'internal';

    public const CREATION_MODES = [
        self::CREATION_MODE_EXISTING_TABLE,
        self::CREATION_MODE_MANUAL,
        self::CREATION_MODE_FILE,
    ];

    public function __construct(private readonly AdministratorApplication $app)
    {
    }

    /** @return array<string, int|string|false> */
    public function createState(): array
    {
        return [
            'started' => false,
            'current_step' => self::STEP_STORAGE,
            'storage_substep' => self::SUBSTEP_MODE,
            'storage_mode' => '',
            'storage_source' => '',
            'creation_mode' => '',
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

    public function stepIndex(string $step): int
    {
        $index = array_search($step, self::STEPS, true);

        return $index === false ? 0 : (int) $index;
    }
}
