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

namespace CB\Component\Contentbuilderng\Administrator\Controller;

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Model\StorageModel;
use CB\Component\Contentbuilderng\Administrator\Service\DirectStorageFormProvisioningService;
use CB\Component\Contentbuilderng\Administrator\Service\StorageWizardService;
use CB\Component\Contentbuilderng\Administrator\Service\ExternalTableService;

use CB\Component\Contentbuilderng\Administrator\Controller\Traits\ComponentAccessTrait;
use CB\Component\Contentbuilderng\Administrator\Controller\Traits\SafeErrorMessageTrait;
/**
 * "Assistant" wizard: guides the admin from a blank Storage through fields
 * (CSV import or manual, reusing the existing Storage edit screen), a
 * consultation form — in three guided steps.
 *
 * The wizard is a thin orchestrator: it owns only the state (session) and
 * the storage-creation / form-creation / menu-creation actions that don't
 * already exist elsewhere. Field management (CSV import, manual add,
 * reorder) is not reimplemented — the wizard links out to the existing,
 * fully-functional Storage edit screen for that step.
 */
final class StoragewizardController extends BaseController
{
    use ComponentAccessTrait;
    use SafeErrorMessageTrait;

    protected $default_view = 'storagewizard';

    private function getApp(): AdministratorApplication
    {
        $app = $this->app;

        if (!$app instanceof AdministratorApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    private function getComponent(): ContentbuilderngComponent
    {
        $component = $this->getApp()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    private function getWizardService(): StorageWizardService
    {
        return new StorageWizardService($this->getApp());
    }

    private function requireManagePermission(): void
    {
        if (!$this->getApp()->getIdentity()?->authorise('core.manage', 'com_contentbuilderng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    private function redirectToWizard(string $msg = '', string $type = 'message'): void
    {
        $link = Route::_('index.php?option=com_contentbuilderng&view=storagewizard', false);
        $this->setRedirect($link, $msg, $type);
    }

    /**
     * Task: storagewizard.back — revient à l'étape précédente. Depuis
     * "fields", le storage déjà créé reste en base (jamais supprimé) mais
     * l'assistant le « lâche » : il est repris via « Reprendre un stockage
     * existant », ce qui évite de créer un doublon en revalidant l'étape 1.
     */
    public function back(): void
    {
        $this->checkToken();
        $this->requireManagePermission();

        $wizardService = $this->getWizardService();
        $state = $wizardService->getState();
        $currentStep = CastHelper::toString($state['current_step'] ?? StorageWizardService::STEP_STORAGE);
        $currentIndex = $wizardService->stepIndex($currentStep);
        $message = '';

        if ($currentIndex === 1) {
            $state['storage_id'] = 0;
            $state['form_id'] = 0;
            $message = Text::_('COM_CONTENTBUILDERNG_WIZARD_BACK_STORAGE_NOTE');
        }

        if ($currentIndex > 0) {
            $state = $wizardService->advanceTo($state, StorageWizardService::STEPS[$currentIndex - 1]);
            $wizardService->saveState($state);
        }

        $this->redirectToWizard($message);
    }

    /**
     * Task: storagewizard.start — (re)starts the wizard from a clean state.
     */
    public function start(): void
    {
        $this->checkToken();
        $this->requireManagePermission();

        $this->getWizardService()->reset();

        $this->redirectToWizard();
    }

    /**
     * Task: storagewizard.begin — starts the guided setup from its welcome page.
     */
    public function begin(): void
    {
        $this->checkToken();
        $this->requireManagePermission();

        $wizardService = $this->getWizardService();
        $state = $wizardService->getState();
        $state['started'] = true;
        $wizardService->saveState($state);

        $this->redirectToWizard();
    }

    /**
     * Task: storagewizard.saveStorage — unique validation de l'étape
     * "Stockage" : créer une nouvelle table, utiliser une table existante ou
     * reprendre un storage déjà créé, puis passer aux champs.
     */
    public function saveStorage(): void
    {
        $this->checkToken();
        $this->requireManagePermission();

        $source = trim((string) $this->input->post->getCmd('storage_source', ''));

        if (!in_array($source, StorageWizardService::SOURCES, true)) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_CREATION_MODE_REQUIRED'), 'error');

            return;
        }

        if ($source === StorageWizardService::SOURCE_RESUME) {
            $this->resumeStorage((int) $this->input->post->getInt('existing_storage_id', 0));

            return;
        }

        $wizardService = $this->getWizardService();
        $fieldsMode = StorageWizardService::FIELDS_MANUAL;
        $bytable = '';

        if ($source === StorageWizardService::SOURCE_EXISTING_TABLE) {
            $title = trim((string) $this->input->post->getString('existing_title', ''));
            $bytable = trim((string) $this->input->post->getString('bytable', ''));
            $name = '';

            if ($bytable === '') {
                $this->rememberStorageInput($wizardService, $source, $name, $title, $bytable);
                $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_TABLE_REQUIRED'), 'error');

                return;
            }
        } else {
            $title = trim((string) $this->input->post->getString('title', ''));
            $name = trim((string) $this->input->post->getString('name', ''));

            if (trim((string) $this->input->post->getCmd('fields_mode', '')) === StorageWizardService::FIELDS_FILE) {
                $fieldsMode = StorageWizardService::FIELDS_FILE;
            }
        }

        $input = $this->prepareStorageInput($wizardService, $source, $name, $title, $bytable, $fieldsMode);

        if ($input === null) {
            return;
        }

        $this->createStorage($input['name'], $input['title'], $input['bytable'], $source, $fieldsMode);
    }

    /**
     * Reprend un storage déjà créé et saute directement à l'étape "fields".
     */
    private function resumeStorage(int $storageId): void
    {
        if ($storageId < 1) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_PICK_EXISTING_STORAGE_REQUIRED'), 'error');

            return;
        }

        $db = $this->getComponent()->getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('id') . ' = :storageId')
            ->bind(':storageId', $storageId, ParameterType::INTEGER);
        $db->setQuery($query);

        if ((int) $db->loadResult() < 1) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_RESUME_INVALID_STORAGE'), 'error');

            return;
        }

        $wizardService = $this->getWizardService();
        $state = $wizardService->getState();
        $state['storage_id'] = $storageId;
        $state['form_id'] = 0;
        unset($state['pending_storage_input']);
        $state = $wizardService->advanceTo($state, StorageWizardService::STEP_FIELDS);
        $wizardService->saveState($state);

        $this->redirectToWizard();
    }

    /**
     * Validates and normalizes the storage details collected by the wizard.
     *
     * @return array{name:string,title:string,bytable:string}|null
     */
    private function prepareStorageInput(
        StorageWizardService $wizardService,
        string $source,
        string $name,
        string $title,
        string $bytable,
        string $fieldsMode
    ): ?array {
        $db = $this->getComponent()->getContainer()->get(DatabaseInterface::class);

        if (
            $bytable !== ''
            && !$this->getComponent()->getContainer()->get(ExternalTableService::class)->isSelectable($bytable)
        ) {
            $this->rememberStorageInput($wizardService, $source, $name, $title, '', $fieldsMode);
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_TABLE_REQUIRED'), 'error');

            return null;
        }

        // Comme sur l'écran Storage classique : le nom est facultatif quand
        // une table existante est choisie, StorageModel::prepareTable() le
        // reprend depuis "bytable". Pour une nouvelle table, à défaut de nom
        // on reprend le titre.
        if ($name === '') {
            $name = $bytable !== '' ? $bytable : $title;
        }

        if ($name === '') {
            $this->rememberStorageInput($wizardService, $source, $name, $title, $bytable, $fieldsMode);
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_STORAGE_FIELDS_REQUIRED'), 'error');

            return null;
        }

        // Le titre est facultatif : à défaut, on reprend le nom.
        if ($title === '') {
            $title = $name;
        }

        // MySQL/MariaDB limite le nom de table physique à 64 caractères.
        if ($bytable === '') {
            $maxNameLength = 64 - strlen($db->getPrefix());

            if (strlen(StorageModel::normalizeStorageName($name)) > $maxNameLength) {
                $this->rememberStorageInput($wizardService, $source, $name, $title, $bytable, $fieldsMode);
                $this->redirectToWizard(
                    Text::sprintf('COM_CONTENTBUILDERNG_STORAGE_NAME_TOO_LONG', $maxNameLength),
                    'error'
                );

                return null;
            }
        }

        return ['name' => $name, 'title' => $title, 'bytable' => $bytable];
    }

    private function createStorage(
        string $name,
        string $title,
        string $bytable,
        string $source,
        string $fieldsMode
    ): void {
        $wizardService = $this->getWizardService();
        $db = $this->getComponent()->getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select($db->quoteName('title'))
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':name', $name, ParameterType::STRING);
        $db->setQuery($query);

        $duplicateStorageTitle = $db->loadResult();

        if ($duplicateStorageTitle !== null) {
            $duplicateStorageTitle = trim((string) $duplicateStorageTitle);
            $this->rememberStorageInput($wizardService, $source, $name, $title, $bytable, $fieldsMode);
            $this->redirectToWizard(
                Text::sprintf(
                    'COM_CONTENTBUILDERNG_WIZARD_STORAGE_NAME_DUPLICATE',
                    $name,
                    $duplicateStorageTitle !== '' ? $duplicateStorageTitle : $name
                ),
                'error'
            );

            return;
        }

        /** @var StorageModel|null $model */
        $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);

        if (!$model) {
            throw new \RuntimeException('StorageModel introuvable');
        }

        $data = [
            'id' => 0,
            'name' => $name,
            'title' => $title,
            'bytable' => $bytable,
            'published' => 1,
            'ordering' => 0,
        ];

        if (!$model->save($data)) {
            $error = (string) ($model->getError() ?: Text::_('COM_CONTENTBUILDERNG_ERROR'));

            if (str_contains($error, 'Duplicate entry')) {
                $error = Text::sprintf('COM_CONTENTBUILDERNG_WIZARD_STORAGE_NAME_DUPLICATE', $name, $name);
            }

            $this->rememberStorageInput($wizardService, $source, $name, $title, $bytable, $fieldsMode);
            $this->redirectToWizard($error, 'error');

            return;
        }

        $storageId = CastHelper::toInt($model->getState($model->getName() . '.id', 0));

        if (!$storageId) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_ERROR'), 'error');

            return;
        }

        $model->ensureDataTable($storageId, true, null);

        $state = $wizardService->getState();
        $state['storage_id'] = $storageId;
        $state['form_id'] = 0;
        unset($state['pending_storage_input']);
        $state = $wizardService->advanceTo($state, StorageWizardService::STEP_FIELDS);
        $wizardService->saveState($state);

        if ($source === StorageWizardService::SOURCE_NEW && $fieldsMode === StorageWizardService::FIELDS_FILE) {
            $this->setRedirect(
                Route::_(
                    'index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . $storageId
                    . '&wizard=1&tabStartOffset=tab1&csv_import=1',
                    false
                ),
                Text::_('COM_CONTENTBUILDERNG_WIZARD_STORAGE_CREATED')
            );

            return;
        }

        $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_STORAGE_CREATED'));
    }

    /**
     * Conserve la saisie en session pour repeupler l'écran après un redirect
     * d'erreur (titre requis, doublon, etc.), au lieu de l'effacer.
     */
    private function rememberStorageInput(
        StorageWizardService $wizardService,
        string $source,
        string $name,
        string $title,
        string $bytable = '',
        string $fieldsMode = StorageWizardService::FIELDS_MANUAL
    ): void {
        $state = $wizardService->getState();
        $state['pending_storage_input'] = [
            'source' => $source,
            'name' => $name,
            'title' => $title,
            'bytable' => $bytable,
            'fields_mode' => $fieldsMode,
        ];
        $wizardService->saveState($state);
    }

    /**
     * Task: storagewizard.confirmFields — étape 2, l'admin a géré les champs
     * sur l'écran Storage (CSV ou manuel) puis revient confirmer.
     */
    public function confirmFields(): void
    {
        $this->checkToken();
        $this->requireManagePermission();

        $wizardService = $this->getWizardService();
        $state = $wizardService->getState();
        $storageId = CastHelper::toInt($state['storage_id'] ?? 0);

        if (!$storageId) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_NO_STORAGE'), 'error');

            return;
        }

        $db = $this->getComponent()->getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . (int) $storageId);
        $db->setQuery($query);
        $fieldCount = (int) $db->loadResult();

        if ($fieldCount < 1) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_NO_FIELDS'), 'error');

            return;
        }

        $state = $wizardService->advanceTo($state, StorageWizardService::STEP_FORM);
        $wizardService->saveState($state);

        $this->redirectToWizard();
    }

    /**
     * Task: storagewizard.createForm — étape 3, provisionne (ou réutilise)
     * le #__contentbuilderng_forms du storage via le même service que le
     * mode "storage direct" côté site.
     */
    public function createForm(): void
    {
        $this->checkToken();
        $this->requireManagePermission();

        $wizardService = $this->getWizardService();
        $state = $wizardService->getState();
        $storageId = CastHelper::toInt($state['storage_id'] ?? 0);

        if (!$storageId) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_NO_STORAGE'), 'error');

            return;
        }

        try {
            $formId = $this->getComponent()->getContainer()
                ->get(DirectStorageFormProvisioningService::class)
                ->resolveOrCreateFormId($storageId, 'thoth', true);
        } catch (\Throwable $e) {
            Logger::exception($e);
            $this->redirectToWizard($this->safeErrorMessage($e), 'error');

            return;
        }

        if (!$formId) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_ERROR'), 'error');

            return;
        }

        // On reste sur l'étape "form" (pas d'avance automatique) : l'utilisateur
        // peut maintenant ouvrir l'écran Formulaire pour le personnaliser avant
        // de passer à l'étape menu, comme pour l'étape "fields"/Storage.
        $state['form_id'] = $formId;
        $wizardService->saveState($state);

        $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_FORM_CREATED'));
    }

    /**
     * Task: storagewizard.confirmForm — étape 3 → 4, valide qu'un formulaire
     * a bien été créé et passe à l'étape finale.
     */
    public function confirmForm(): void
    {
        $this->checkToken();
        $this->requireManagePermission();

        $wizardService = $this->getWizardService();
        $state = $wizardService->getState();

        if (CastHelper::toInt($state['form_id'] ?? 0) < 1) {
            $this->redirectToWizard(Text::_('COM_CONTENTBUILDERNG_WIZARD_NO_FORM'), 'error');

            return;
        }

        $state = $wizardService->advanceTo($state, StorageWizardService::STEP_DONE);
        $wizardService->saveState($state);

        $this->redirectToWizard();
    }

    /**
     * Task: storagewizard.finish — termine l'assistant et revient à la liste
     * des storages.
     */
    public function finish(): void
    {
        $this->checkToken();
        $this->requireManagePermission();

        $this->getWizardService()->reset();

        $this->setRedirect(Route::_('index.php?option=com_contentbuilderng&view=storages', false));
    }
}
