<?php

/**
 * ContentBuilder NG Storage controller.
 *
 * Handles actions for storage in the admin interface.
 *
 * @package     ContentBuilderNG
 * @subpackage  Administrator.Controller
 * @author      Xavier DANO
 * @copyright   Copyright © 2024–2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Controller;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\MVC\Controller\FormController as BaseFormController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Utilities\ArrayHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\Logger;
use CB\Component\Contentbuilderng\Administrator\Helper\StorageColumnTypeHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\StorageSystemFieldHelper;
use CB\Component\Contentbuilderng\Administrator\Model\StorageModel;
use CB\Component\Contentbuilderng\Administrator\Model\StoragefieldsModel;

use CB\Component\Contentbuilderng\Administrator\Controller\Traits\ComponentAccessTrait;
use CB\Component\Contentbuilderng\Administrator\Controller\Traits\SafeErrorMessageTrait;

class StorageController extends BaseFormController
{
    use ComponentAccessTrait;
    use SafeErrorMessageTrait;

    /**
     * Vue item et vue liste utilisées par les redirects du core
     */
    protected $view_list = 'storages';
    protected $view_item = 'storage';

    /** @return \Joomla\CMS\Application\CMSWebApplicationInterface */
    private function getApp()
    {
        $app = $this->app;

        if (!$app instanceof CMSApplicationInterface) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    private function getDatabase(): DatabaseInterface
    {
        return $this->getApp()->bootComponent('com_contentbuilderng')->getContainer()->get(DatabaseInterface::class);
    }

    private function closeApp(): void
    {
        $this->getApp()->close();
    }

    /**
     * @throws NotAllowed
     */
    private function assertStorageEditAccess(): void
    {
        if (!$this->getApp()->getIdentity()?->authorise('core.edit', 'com_contentbuilderng')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    /**
     * Lien direct vers l'écran d'édition d'un storage — pas task=storage.edit,
     * qui passe par le hop de checkout de FormController::edit() (reconstruit
     * l'URL depuis zéro et perdrait wizard=1). Préserve le contexte assistant
     * si actif.
     */
    private function storageEditLink(int $storageId): string
    {
        $wizardParam = $this->input->getBool('wizard', false) ? '&wizard=1' : '';

        return Route::_('index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . $storageId . $wizardParam, false);
    }

    private function forwardPostedReturn(): void
    {
        $return = $this->input->post->get('return', null, 'base64');

        if ($return !== null) {
            $this->input->set('return', $return);
        }
    }

    #[\Override]
    public function cancel($key = null)
    {
        $this->forwardPostedReturn();

        return parent::cancel($key);
    }

    private function externalStorageTableExists(string $tableName): bool
    {
        $tableName = trim($tableName);

        if ($tableName === '') {
            return false;
        }

        $db = $this->getDatabase();
        $tableList = array_map('strtolower', (array) $db->getTableList());
        $resolvedName = strtolower($db->replacePrefix($tableName));

        return in_array($resolvedName, $tableList, true);
    }

    #[\Override]
    public function edit($key = null, $urlVar = null)
    {
        try {
            $input = $this->input;

            // Remap cid[] -> id si besoin
            if (!$input->getInt('id')) {
                $cid = (array) $input->get('cid', [], 'array');
                if (!empty($cid)) {
                    $input->set('id', CastHelper::toInt($cid[0]));
                }
            }

            return parent::edit($key, $urlVar);
        } catch (\Throwable $e) {
            $this->setMessage($this->safeErrorMessage($e), 'warning');
            $this->setRedirect(Route::_('index.php?option=com_contentbuilderng&task=storages.display', false));
            return false;
        }
    }

    /**
     * Surcharge save pour appeler les méthodes spécifiques du modèle (save/storeCsv).
     * Task: storage.save / storage.apply
     */
    #[\Override]
    public function save($key = null, $urlVar = null)
    {
        $this->forwardPostedReturn();

        $this->checkToken();

        $file = $this->input->files->get('csv_file', null, 'array');

        // Ensure required fields exist when using bytable (name/title may be disabled in the form).
        $data = (array) $this->input->post->get('jform', [], 'array');
        if (!empty($data['bytable'])) {
            if (empty($data['name'])) {
                $data['name'] = $data['bytable'];
            }
            if (empty($data['title'])) {
                $data['title'] = $data['bytable'];
            }
            $this->input->post->set('jform', $data);
        }

        $postedName = trim(CastHelper::toString($data['name'] ?? ''));
        $postedId = CastHelper::toInt($data['id'] ?? 0);

        // La table physique est "<préfixe><name>" : MySQL/MariaDB limite un
        // identifiant à 64 caractères, tout dépassement échoue à la création
        // (ou plus tard, silencieusement lors d'un simple audit). Ne s'applique
        // pas à une table externe déjà existante (bytable) : son nom réel est
        // déjà valide puisque la table existe en base.
        // La mesure porte sur le nom normalisé, seul persisté : la
        // normalisation peut allonger la saisie (préfixe "field" devant un nom
        // commençant par un chiffre).
        if ($postedName !== '' && empty($data['bytable'])) {
            $db = $this->getDatabase();
            $maxNameLength = 64 - strlen($db->getPrefix());

            if (strlen(StorageModel::normalizeStorageName($postedName)) > $maxNameLength) {
                $this->setRedirect(
                    $this->storageEditLink($postedId),
                    Text::sprintf('COM_CONTENTBUILDERNG_STORAGE_NAME_TOO_LONG', $maxNameLength),
                    'error'
                );

                return false;
            }
        }

        if ($postedName !== '') {
            $db = $this->getDatabase();
            $duplicateQuery = $db->getQuery(true)
                ->select($db->quoteName('title'))
                ->from($db->quoteName('#__contentbuilderng_storages'))
                ->where($db->quoteName('name') . ' = ' . $db->quote($postedName));

            if ($postedId > 0) {
                $duplicateQuery->where($db->quoteName('id') . ' != ' . $postedId);
            }

            $db->setQuery($duplicateQuery);

            $duplicateStorageTitle = $db->loadResult();

            if ($duplicateStorageTitle !== null) {
                $duplicateStorageTitle = trim((string) $duplicateStorageTitle);
                $this->setRedirect(
                    $this->storageEditLink($postedId),
                    Text::sprintf(
                        'COM_CONTENTBUILDERNG_STORAGE_NAME_DUPLICATE',
                        $postedName,
                        $duplicateStorageTitle !== '' ? $duplicateStorageTitle : $postedName
                    ),
                    'error'
                );

                return false;
            }
        }

        // Pas de CSV → core
        if (!is_array($file) || empty($file['name']) || CastHelper::toInt($file['size'] ?? 0) <= 0) {
            $isNew = empty($data['id']);
            /** @var \CB\Component\Contentbuilderng\Administrator\Model\StorageModel $model */
            $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);

            // Conserver le nom de la table data existante pour permettre un RENAME lors d'un changement de nom.
            $oldName = null;
            if (!$isNew && $model) {
                $existing = $model->getItem(CastHelper::toInt($data['id']));
                if ($existing && (int) ($existing->bytable ?? 0) === 0) {
                    $oldName = (string) ($existing->name ?? '');
                }
            }

            $result = parent::save($key, $urlVar);
            if ($result === false) {
                return false;
            }

            // Récupère l'id réellement sauvegardé (création: id n'est pas dans le POST initial).
            $id = 0;
            if ($model) {
                $id = CastHelper::toInt($model->getState($model->getName() . '.id', 0));
            }
            if (!$id) {
                $jform = (array) $this->input->post->get('jform', [], 'array');
                $id = CastHelper::toInt($jform['id'] ?? 0);
            }
            if (!$id) {
                $id = (int) $this->input->getInt('id');
            }
            if (!$id) {
                try {
                    $redirect = (string) $this->redirect;
                    $query = parse_url($redirect, PHP_URL_QUERY);
                    if (is_string($query) && $query !== '') {
                        parse_str($query, $queryVars);
                        $id = (int) ($queryVars['id'] ?? 0);
                    }
                } catch (\Throwable $e) {
                    Logger::exception($e);
                }
            }
            if (!$id) {
                try {
                    $lookupName = '';
                    $lookupBytable = null;

                    if (!empty($data['bytable'])) {
                        $lookupName = CastHelper::toString($data['bytable']);
                        $lookupBytable = 1;
                    } elseif (!empty($data['name'])) {
                        $lookupName = CastHelper::toString($data['name']);
                        $lookupBytable = 0;
                    }

                    if ($lookupName !== '') {
                        $db = $this->getDatabase();
                        $query = $db->getQuery(true)
                            ->select($db->quoteName('id'))
                            ->from($db->quoteName('#__contentbuilderng_storages'))
                            ->where($db->quoteName('name') . ' = ' . $db->quote($lookupName));

                        if ($lookupBytable !== null) {
                            $query->where($db->quoteName('bytable') . ' = ' . (int) $lookupBytable);
                        }

                        $query->order($db->quoteName('id') . ' DESC');
                        $db->setQuery($query, 0, 1);
                        $id = (int) $db->loadResult();
                    }
                } catch (\Throwable $e) {
                    Logger::exception($e);
                }
            }

            if ($id && $model) {
                try {
                    $model->ensureDataTable($id, $isNew, $oldName);
                } catch (\Throwable $e) {
                    Logger::exception($e);
                    $this->setRedirect(
                        $this->storageEditLink($id),
                        $this->safeErrorMessage($e),
                        'error'
                    );

                    return false;
                }

                // syncEditedFields()/ensureMissingColumnsFromFields() remontent
                // désormais leurs échecs DDL (renommage de colonne, colonne
                // manquante) au lieu de les avaler : sans ce garde, l'exception
                // remonterait jusqu'à Joomla et afficherait une page d'erreur
                // au lieu du message d'erreur attendu sur l'écran Storage.
                try {
                    $model->syncEditedFieldsFromRequest($id);
                } catch (\Throwable $e) {
                    Logger::exception($e);
                    $this->setRedirect(
                        $this->storageEditLink($id),
                        $this->safeErrorMessage($e),
                        'error'
                    );

                    return false;
                }

                $renameInfo = $model->getLastDataTableRename();
                if (is_array($renameInfo) && !empty($renameInfo['from']) && !empty($renameInfo['to'])) {
                    $renameMessage = Text::sprintf(
                        'COM_CONTENTBUILDERNG_STORAGE_TABLE_RENAMED',
                        '#__' . (string) $renameInfo['from'],
                        '#__' . (string) $renameInfo['to']
                    );

                    $currentMessage = trim((string) $this->message);
                    $this->setMessage(
                        $currentMessage !== '' ? ($currentMessage . ' ' . $renameMessage) : $renameMessage
                    );
                }
            }

            if (!empty($data['bytable'])) {
                $externalTableName = trim(CastHelper::toString($data['name'] ?? ''));

                if ($externalTableName !== '') {
                    try {
                        if (!$this->externalStorageTableExists($externalTableName)) {
                            $db = $this->getDatabase();
                            $missingTableMessage = Text::sprintf(
                                'COM_CONTENTBUILDERNG_STORAGE_SAVE_EXTERNAL_TABLE_MISSING',
                                $db->replacePrefix($externalTableName)
                            );
                            $this->getApp()->enqueueMessage($missingTableMessage, 'warning');
                        }
                    } catch (\Throwable $e) {
                        Logger::exception($e);
                    }
                }
            }

            if ($this->input->getBool('wizard', false) && $this->getTask() === 'save') {
                $message = trim((string) $this->message);
                $this->setRedirect(
                    Route::_('index.php?option=com_contentbuilderng&view=storagewizard', false),
                    $message !== '' ? $message : Text::_('COM_CONTENTBUILDERNG_SAVED')
                );
            }

            return $result;
        }

        // File import (CSV/Excel) → 1) core save storage, 2) import
        $file['name'] = File::makeSafe(CastHelper::toString($file['name']));

        try {
            // (A) Sauver l'item via le core (ça gère jform + table + hooks)
            $data  = (array) $this->input->post->get('jform', [], 'array');
            /** @var StorageModel $model */
            $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);
            if (!$model) {
                throw new \RuntimeException('StorageModel introuvable');
            }

            Logger::info('Controller got model class', ['class' => get_class($model)]);
            $saved = $model->save($data);
            if (!$saved) {
                    $this->setRedirect(
                        $this->storageEditLink(CastHelper::toInt($data['id'] ?? 0)),
                        Text::_('COM_CONTENTBUILDERNG_SAVE_FAILED'),
                        'error'
                    );
                return false;
            }

            // IMPORTANT: AdminModel::save() returns bool, not the saved id.
            // Resolve the effective storage id to avoid importing into an unrelated row (e.g. id=1).
            $id = CastHelper::toInt($model->getState($model->getName() . '.id', 0));
            if (!$id) {
                $id = CastHelper::toInt($data['id'] ?? 0);
            }
            if (!$id) {
                $id = (int) $this->input->getInt('id');
            }
            if (!$id) {
                try {
                    $lookupName = '';
                    $lookupBytable = null;

                    if (!empty($data['bytable'])) {
                        $lookupName = CastHelper::toString($data['bytable']);
                        $lookupBytable = 1;
                    } elseif (!empty($data['name'])) {
                        $lookupName = CastHelper::toString($data['name']);
                        $lookupBytable = 0;
                    }

                    if ($lookupName !== '') {
                        $db = $this->getDatabase();
                        $query = $db->getQuery(true)
                            ->select($db->quoteName('id'))
                            ->from($db->quoteName('#__contentbuilderng_storages'))
                            ->where($db->quoteName('name') . ' = ' . $db->quote($lookupName));

                        if ($lookupBytable !== null) {
                            $query->where($db->quoteName('bytable') . ' = ' . (int) $lookupBytable);
                        }

                        $query->order($db->quoteName('id') . ' DESC');
                        $db->setQuery($query, 0, 1);
                        $id = (int) $db->loadResult();
                    }
                } catch (\Throwable $e) {
                    Logger::exception($e);
                }
            }

            if (!$id) {
                $this->setRedirect(
                    Route::_('index.php?option=com_contentbuilderng&task=storages.display', false),
                    'Save succeeded but storage id could not be resolved',
                    'error'
                );
                return false;
            }

            // (B) Ensure the internal data table exists before the import
            // creates its columns and inserts records.
            $model->ensureDataTable($id, empty($data['id']), null);

            // (C) Import file (CSV/Excel)
                $ok = $model->storeCsv($file, (int) $id);
            if (!$ok) {
                $error = trim((string) $model->getError());
                if ($error === '') {
                    $error = Text::_('COM_CONTENTBUILDERNG_SAVE_FAILED');
                }
                $this->setRedirect(
                    $this->storageEditLink((int) $id),
                    $error,
                    'error'
                );
                return false;
            }

            $importSummary = $model->getLastImportSummary();
            if (!empty($importSummary)) {
                $summaryParts = [];
                $summaryParts[] = Text::sprintf(
                    'COM_CONTENTBUILDERNG_STORAGE_IMPORT_SUMMARY',
                    CastHelper::toInt($importSummary['rows_imported'] ?? 0),
                    CastHelper::toInt($importSummary['rows_read'] ?? 0),
                    CastHelper::toInt($importSummary['columns'] ?? 0),
                    CastHelper::toString($importSummary['file_format'] ?? 'CSV')
                );

                if (!empty($importSummary['drop_records'])) {
                    $summaryParts[] = Text::sprintf(
                        'COM_CONTENTBUILDERNG_STORAGE_IMPORT_SUMMARY_DROPPED',
                        CastHelper::toInt($importSummary['dropped_data_records'] ?? 0),
                        CastHelper::toInt($importSummary['dropped_meta_records'] ?? 0),
                        CastHelper::toInt($importSummary['dropped_article_links'] ?? 0)
                    );
                }

                if (!empty($importSummary['rows_skipped_empty'])) {
                    $summaryParts[] = Text::plural(
                        'COM_CONTENTBUILDERNG_STORAGE_IMPORT_SUMMARY_SKIPPED_EMPTY',
                        CastHelper::toInt($importSummary['rows_skipped_empty'])
                    );
                }

                if (!empty($importSummary['duration_ms'])) {
                    $summaryParts[] = Text::sprintf(
                        'COM_CONTENTBUILDERNG_STORAGE_IMPORT_SUMMARY_DURATION',
                        CastHelper::toInt($importSummary['duration_ms'])
                    );
                }

                $this->setMessage(implode(' ', $summaryParts));
            }
        } catch (\Throwable $e) {
            Logger::exception($e);
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storages.display', false),
                $this->safeErrorMessage($e),
                'error'
            );
            return false;
        }

        // Redirect apply/save
        $task = $this->getTask();

        if ($task === 'apply') {
            $link = $this->storageEditLink((int) $id);
        } elseif ($this->input->getBool('wizard', false) && $task === 'save') {
            // Même règle que le chemin sans CSV : "Enregistrer" depuis
            // l'assistant doit y revenir, pas retomber sur la liste Storages.
            $link = Route::_('index.php?option=com_contentbuilderng&view=storagewizard', false);
        } else {
            $return = $this->input->get('return', null, 'base64');
            $link = (!is_null($return) && Uri::isInternal(base64_decode(CastHelper::toString($return))))
                ? Route::_(base64_decode(CastHelper::toString($return)), false)
                : Route::_('index.php?option=com_contentbuilderng&task=storages.display', false);
        }

        $message = trim((string) $this->message);
        if ($message === '') {
            $message = Text::_('COM_CONTENTBUILDERNG_SAVED');
        }
        $this->setRedirect($link, $message);
        return true;
    }

    /**
     * Force apply task through this controller custom save flow.
     * @param string|null $key
     * @param string|null $urlVar
     * @return bool
     */
    public function apply($key = null, $urlVar = null)
    {
        return $this->save($key, $urlVar);
    }

    /**
     * Ajax: preview CSV/XLSX headers to create storage fields.
     */
    public function previewHeaders(): void
    {
        $this->checkToken('post');

        $file = $this->input->files->get('csv_file', null, 'array');
        $delimiter = $this->input->post->getString('csv_delimiter', ',');
        $repairEncoding = $this->input->post->getString('csv_repair_encoding', '');

        /** @var StorageModel $model */
        $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);
        $headers = [];

        if ($model && is_array($file) && !empty($file['name'])) {
            $headers = $model->extractHeaderColumnsFromUpload($file, $delimiter, $repairEncoding);
        }

        echo new JsonResponse($headers);
        $this->closeApp();
    }

    /**
     * Ajax (GET) : renvoie les colonnes système absentes d'une table existante
     * choisie pour un storage « table existante ». Permet de n'afficher
     * l'avertissement COM_CONTENTBUILDERNG_CUSTOM_STORAGE_MSG que lorsque
     * ContentBuilder NG ajouterait réellement au moins une colonne.
     */
    public function checkExistingTableColumns(): void
    {
        if (!$this->getApp()->getIdentity()?->authorise('core.manage', 'com_contentbuilderng')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $table = trim((string) $this->input->getString('table', ''));
        $missing = [];
        $known = false;

        try {
            if ($table !== '') {
                $db = $this->getDatabase();
                $resolved = strtolower($db->replacePrefix($table));
                $tableList = array_map('strtolower', (array) $db->getTableList());

                if (in_array($resolved, $tableList, true)) {
                    $known = true;
                    $columns = array_change_key_case((array) $db->getTableColumns($table, false), CASE_LOWER);

                    foreach (array_keys(StorageSystemFieldHelper::definitions()) as $systemColumn) {
                        if (!\array_key_exists(strtolower($systemColumn), $columns)) {
                            $missing[] = $systemColumn;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $missing = [];
            $known = false;
        }

        echo new JsonResponse(['known' => $known, 'missing' => $missing]);
        $this->closeApp();
    }

    /**
     * Task storage.deleteRecord — supprime un ou plusieurs enregistrements de la
     * table physique d'un storage depuis l'onglet « Données ». Réservé aux
     * storages gérés/externes en écriture (jamais bytable=2) et gardé par
     * l'accès d'édition du composant (l'écran d'édition du storage l'exige
     * déjà). Nettoie les fichiers d'upload liés (via la source de formulaire)
     * puis les métadonnées record (#__contentbuilderng_records / _list_records
     * / _articles).
     */
    public function deleteRecord(): void
    {
        $this->checkToken();

        $storageId = (int) $this->input->getInt('id', 0);
        $recordIds = array_values(array_unique(array_filter(
            array_map(CastHelper::toInt(...), (array) $this->input->get('cid', [], 'array')),
            static fn (int $v): bool => $v > 0
        )));

        $redirect = Route::_(
            'index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . $storageId
            . '&tabStartOffset=tabData#tabData',
            false
        );

        try {
            if (!$this->getApp()->getIdentity()?->authorise('core.edit', 'com_contentbuilderng')) {
                throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }

            if ($storageId <= 0 || $recordIds === []) {
                throw new \RuntimeException(Text::_('JERROR_NO_ITEMS_SELECTED'));
            }

            $db = $this->getDatabase();

            $storageQuery = $db->getQuery(true)
                ->select($db->quoteName(['name', 'bytable']))
                ->from($db->quoteName('#__contentbuilderng_storages'))
                ->where($db->quoteName('id') . ' = ' . $storageId);
            $db->setQuery($storageQuery);
            $storage = $db->loadAssoc();

            if (!is_array($storage)) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_ERROR'));
            }

            if ((int) ($storage['bytable'] ?? 0) === 2) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_READONLY_EXTERNAL_STORAGE_MSG'));
            }

            $formQuery = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__contentbuilderng_forms'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('com_contentbuilderng'))
                ->where($db->quoteName('reference_id') . ' = ' . $storageId);
            $db->setQuery($formQuery);
            $formId = (int) $db->loadResult();

            $source = \CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory::getForm(
                'com_contentbuilderng',
                $storageId
            );

            if (!is_object($source) || !method_exists($source, 'delete')) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_ERROR'));
            }

            // Supprime les lignes physiques (+ fichiers d'upload référencés).
            $source->delete($recordIds, $formId);

            // Métadonnées record éventuelles (formulaires/listes bâtis dessus).
            $stringIds = array_map('strval', $recordIds);

            $cleanupListRecords = $db->getQuery(true)
                ->delete($db->quoteName('#__contentbuilderng_list_records'))
                ->where($db->quoteName('form_id') . ' = ' . $formId)
                ->whereIn($db->quoteName('record_id'), $stringIds, \Joomla\Database\ParameterType::STRING);
            $db->setQuery($cleanupListRecords)->execute();

            $cleanupRecords = $db->getQuery(true)
                ->delete($db->quoteName('#__contentbuilderng_records'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('com_contentbuilderng'))
                ->where($db->quoteName('reference_id') . ' = ' . $db->quote((string) $storageId))
                ->whereIn($db->quoteName('record_id'), $stringIds, \Joomla\Database\ParameterType::STRING);
            $db->setQuery($cleanupRecords)->execute();

            $cleanupArticles = $db->getQuery(true)
                ->delete($db->quoteName('#__contentbuilderng_articles'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('com_contentbuilderng'))
                ->where($db->quoteName('reference_id') . ' = ' . $db->quote((string) $storageId))
                ->whereIn($db->quoteName('record_id'), $stringIds, \Joomla\Database\ParameterType::STRING);
            $db->setQuery($cleanupArticles)->execute();

            $this->setRedirect(
                $redirect,
                Text::plural('COM_CONTENTBUILDERNG_N_ITEMS_DELETED', count($recordIds))
            );
        } catch (\Throwable $e) {
            $this->setRedirect($redirect, $this->safeErrorMessage($e), 'error');
        }
    }


    public function addfield(): bool
    {
        $this->checkToken();

        $jform = (array) $this->input->post->get('jform', [], 'array');
        $storageId = CastHelper::toInt($jform['id'] ?? $this->input->getInt('id'));

        /** @var \CB\Component\Contentbuilderng\Administrator\Model\StorageModel $model */
        $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);

        if (!$model) {
            throw new \RuntimeException('StorageModel not found');
        }

        $ok = $model->addFieldFromRequest($storageId);

        $msg = $ok
            ? Text::_('COM_CONTENTBUILDERNG_FIELD_ADDED')
            : Text::_('COM_CONTENTBUILDERNG_FIELD_ADD_FAILED');

        $type = $ok ? 'message' : 'warning';

        // Redirect vers l'édition du storage — lien direct vers la vue (pas
        // task=storage.edit, qui reconstruit l'URL via le hop de checkout et
        // perdrait wizard=1) pour rester dans le contexte assistant si actif.
        $wizardParam = $this->input->getBool('wizard', false) ? '&wizard=1' : '';
        $this->setRedirect(
            Route::_('index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . (int) $storageId . $wizardParam, false),
            $msg,
            $type
        );

        return $ok;
    }


    public function addindex(): bool
    {
        $this->checkToken();

        $jform = (array) $this->input->post->get('jform', [], 'array');
        $storageId = CastHelper::toInt($jform['id'] ?? $this->input->getInt('id'));
        $column = trim(CastHelper::toString($jform['index_column'] ?? ''));

        /** @var \CB\Component\Contentbuilderng\Administrator\Model\StorageModel $model */
        $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);

        if (!$model) {
            throw new \RuntimeException('StorageModel not found');
        }

        $wizardParam = $this->input->getBool('wizard', false) ? '&wizard=1' : '';
        $redirect = Route::_('index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . (int) $storageId . $wizardParam, false);

        try {
            $model->addIndexFromRequest($storageId);
            $this->setRedirect($redirect, Text::sprintf('COM_CONTENTBUILDERNG_INDEX_ADDED', $column !== '' ? $column : '?'));

            return true;
        } catch (\Throwable $e) {
            $this->setRedirect($redirect, $this->safeErrorMessage($e), 'warning');

            return false;
        }
    }

    public function deleteindex(): bool
    {
        $this->checkToken();

        $storageId = (int) $this->input->getInt('id');
        $indexName = trim((string) $this->input->getString('index_name', ''));

        /** @var \CB\Component\Contentbuilderng\Administrator\Model\StorageModel $model */
        $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);

        if (!$model) {
            throw new \RuntimeException('StorageModel not found');
        }

        $wizardParam = $this->input->getBool('wizard', false) ? '&wizard=1' : '';
        $redirect = Route::_('index.php?option=com_contentbuilderng&view=storage&layout=edit&id=' . $storageId . $wizardParam, false);

        try {
            $model->deleteIndex($storageId, $indexName);
            $this->setRedirect($redirect, Text::sprintf('COM_CONTENTBUILDERNG_INDEX_DELETED', $indexName !== '' ? $indexName : '?'));

            return true;
        } catch (\Throwable $e) {
            $this->setRedirect($redirect, $this->safeErrorMessage($e), 'warning');

            return false;
        }
    }

    #[\Override]
    protected function getRedirectToItemAppend($recordId = null, $urlVar = 'id')
    {
        // Si le core ne passe pas l'id, on tente de le retrouver
        if (!$recordId) {
            // 1) depuis jform (POST)
            $jform = (array) $this->input->post->get('jform', [], 'array');
            $recordId = CastHelper::toInt($jform[$urlVar] ?? 0);

            // 2) depuis l'input (GET/POST)
            if (!$recordId) {
                $recordId = (int) $this->input->getInt($urlVar, 0);
            }

            // 3) depuis le model state (si dispo)
            if (!$recordId) {
                $model = $this->getModel($this->view_item, '', ['ignore_request' => true]);
                if ($model) {
                    $recordId = CastHelper::toInt($model->getState($model->getName() . '.id', 0));
                }
            }
        }

        // Appel au core pour conserver tmpl, return, etc.
        $append = parent::getRedirectToItemAppend($recordId, $urlVar);

        // Filet de sécurité : si le parent n’a pas ajouté id=...
        if ($recordId && strpos($append, $urlVar . '=') === false) {
            $append .= '&' . $urlVar . '=' . (int) $recordId;
        }

        // Le core ne reprend pas ce paramètre : sans cela, « Enregistrer »
        // (apply) depuis l'assistant fait retomber l'écran hors de son fil.
        if ($this->input->getBool('wizard', false)) {
            $append .= '&wizard=1';
        }

        return $append;
    }



    /**
     * Task: storage.delete (au lieu de remove)
     * Joomla va passer cid[] dans l’input.
     * @return bool
     */
    public function delete()
    {
        $this->checkToken();
        $this->assertComponentPermission('core.delete');

        $input = $this->getApp()->getInput();

        $cid = array_values(array_filter(array_map(CastHelper::toInt(...), (array) $input->get('cid', [], 'array'))));

        if (!$cid) {
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storages.display', false),
                Text::_('JERROR_NO_ITEMS_SELECTED'),
                'warning'
            );
            return false;
        }

        /** @var \CB\Component\Contentbuilderng\Administrator\Model\StorageModel $model */
        $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true])
            ?: $this->getModel('Storage', 'Contentbuilderng', ['ignore_request' => true]);
        if (!$model) {
            throw new \RuntimeException('StorageModel not found');
        }

        // The model delete() consumes selected primary keys from the request payload.
        try {
            $ok = $model->delete($cid);
            if (!$ok) {
                $this->setRedirect(
                    Route::_('index.php?option=com_contentbuilderng&task=storages.display', false),
                    Text::_('COM_CONTENTBUILDERNG_ERROR'),
                    'error'
                );
                return false;
            }
        } catch (\Throwable $e) {
            // Cas typique : les métadonnées ont bien été supprimées mais le
            // DROP TABLE a échoué, laissant une table orpheline. On revient
            // donc à la liste comme dans les branches voisines, avec un
            // avertissement plutôt qu'une erreur : la suppression demandée a
            // eu lieu, seul le nettoyage physique est incomplet.
            Logger::exception($e);
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storages.display', false),
                $this->safeErrorMessage($e),
                'warning'
            );

            return false;
        }

        $this->setRedirect(
            Route::_('index.php?option=com_contentbuilderng&task=storages.display', false),
            Text::plural('COM_CONTENTBUILDERNG_N_ITEMS_DELETED', count((array) $cid)),
            'message'
        );

        return $ok;
    }

    /** @return bool */
    public function save2new()
    {
        /** @var StorageModel|null $model */
        $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true])
            ?: $this->getModel('Storage', 'Contentbuilderng', ['ignore_request' => true]);
        if (!$model) {
            throw new \RuntimeException('StorageModel not found');
        }
        $model->save((array) $this->input->post->get('jform', [], 'array'));

        $this->setRedirect('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=0');
        return true;
    }


    #[\Override]
    public function add()
    {
        $this->setRedirect('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=0');
        return true;
    }

    public function orderup(): bool
    {
        return $this->moveStorageField(-1);
    }

    public function orderdown(): bool
    {
        return $this->moveStorageField(1);
    }

    public function saveorder(): bool
    {
        $this->checkToken();

        $storageId = (int) $this->input->getInt('id', 0);
        if ($storageId <= 0) {
            $jform = (array) $this->input->post->get('jform', [], 'array');
            $storageId = CastHelper::toInt($jform['id'] ?? 0);
        }

        $tabStartOffset = trim((string) $this->input->getString('tabStartOffset', 'tab0'));
        if ($tabStartOffset === '') {
            $tabStartOffset = 'tab0';
        }

        try {
            if ($storageId <= 0) {
                throw new \RuntimeException(Text::_('JERROR_NO_ITEMS_SELECTED'));
            }

            $pks   = (array) $this->input->get('cid', [], 'array');
            $order = (array) $this->input->get('order', [], 'array');
            ArrayHelper::toInteger($pks);
            ArrayHelper::toInteger($order);

            if (empty($pks)) {
                throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'));
            }

            /** @var StorageModel|null $storageModel */
            $storageModel = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);
            if ($storageModel && method_exists($storageModel, 'syncEditedFieldsFromRequest')) {
                $storageModel->syncEditedFieldsFromRequest($storageId);
            }

            /** @var StoragefieldsModel|null $model */
            $model = $this->getModel('Storagefields', 'Administrator', ['ignore_request' => true]);
            if (!$model) {
                throw new \RuntimeException('StoragefieldsModel introuvable');
            }

            $model->setStorageId($storageId);

            if (!$model->saveorder($pks, $order)) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_FIELD_REORDER_FAILED'));
            }

            $this->setMessage(Text::_('JLIB_APPLICATION_SAVE_SUCCESS'));
            $this->setRedirect(
                Route::_(
                    'index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id='
                    . $storageId
                    . '&tabStartOffset=' . rawurlencode($tabStartOffset)
                    . '#' . rawurlencode($tabStartOffset),
                    false
                )
            );

            return true;
        } catch (\Throwable $e) {
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=' . max(0, $storageId), false),
                $this->safeErrorMessage($e),
                'error'
            );

            return false;
        }
    }

    /**
     * Task: storage.listDelete — supprime les champs sélectionnés dans l'écran
     * d'édition d'un storage (bouton "Supprimer champ"). Distinct de delete()
     * qui supprime des storages entiers depuis l'écran Storages.
     */
    public function listDelete(): bool
    {
        $this->checkToken();
        $this->assertComponentPermission('core.delete');

        $cids = array_values(array_filter(array_map(CastHelper::toInt(...), (array) $this->input->get('cid', [], 'array'))));

        $storageId = (int) $this->input->getInt('id');

        if (empty($cids)) {
            $error = Text::_('JERROR_NO_ITEMS_SELECTED');
            $this->setMessage($error, 'error');
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=' . $storageId, false)
            );

            return false;
        }

        /** @var StoragefieldsModel|null $model */
        $model = $this->getModel('Storagefields', 'Administrator', ['ignore_request' => true]);
        if (!$model) {
            throw new \RuntimeException('StoragefieldsModel introuvable');
        }

        $model->setStorageId($storageId);

        try {
            $deleted = $model->delete($cids);
        } catch (\Throwable $e) {
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=' . $storageId, false),
                $this->safeErrorMessage($e),
                'error'
            );

            return false;
        }

        $this->setRedirect(
            Route::_('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=' . $storageId, false),
            $deleted > 0
                ? Text::plural('COM_CONTENTBUILDERNG_N_ITEMS_DELETED', $deleted)
                : Text::_('COM_CONTENTBUILDERNG_DELETE_FIELDS_PROTECTED'),
            $deleted > 0 ? 'message' : 'warning'
        );

        return true;
    }

    public function publish(): bool
    {
        return $this->storagesPublish(1, 'COM_CONTENTBUILDERNG_PUBLISHED');
    }

    public function unpublish(): bool
    {
        return $this->storagesPublish(0, 'COM_CONTENTBUILDERNG_UNPUBLISHED');
    }

    public function publishItem(): bool
    {
        return $this->setStorageItemPublished(1, 'COM_CONTENTBUILDERNG_PUBLISHED');
    }

    public function unpublishItem(): bool
    {
        return $this->setStorageItemPublished(0, 'COM_CONTENTBUILDERNG_UNPUBLISHED');
    }

    // Passe par le modèle.
    /** @return bool */
    private function storagesPublish(int $state, string $successMsgKey)
    {
        $this->checkToken();

        try {
            $cids = array_values(array_filter(array_map(CastHelper::toInt(...), (array) $this->input->get('cid', [], 'array'))));

            $storageId = (int) $this->input->getInt('id');

            if (empty($cids)) {
                $error = Text::_('JERROR_NO_ITEMS_SELECTED');
                $this->setMessage($error, 'error');
                if ($this->isAjaxCall()) {
                    $this->respondAjax(false, $error);
                } else {
                    $this->setRedirect(Route::_('index.php?option=com_contentbuilderng&task=storage.display' . '&id=' . $storageId, false));
                }
                return false;
            }

            if ($storageId > 0) {
                /** @var StorageModel|null $storageModel */
                $storageModel = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);
                if ($storageModel && method_exists($storageModel, 'syncEditedFieldsFromRequest')) {
                    $storageModel->syncEditedFieldsFromRequest($storageId);
                }
            }

            /** @var StoragefieldsModel|null $model */
            $model = $this->getModel('Storagefields', 'Administrator', ['ignore_request' => true]);
            if (!$model) {
                throw new \RuntimeException('StoragefieldsModel introuvable');
            }
                $model->setStorageId($storageId);
            if (!$model->publish($cids, $state)) {
                $error = Text::_('COM_CONTENTBUILDERNG_SAVE_FAILED');
                $this->setMessage($error, 'error');
                if ($this->isAjaxCall()) {
                    $this->respondAjax(false, $error);
                } else {
                    $this->setRedirect(
                        Route::_('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=' . $storageId, false),
                        $error,
                        'error'
                    );
                }
                return false;
            }

            if ($this->isAjaxCall()) {
                $this->respondAjax(true, Text::_($successMsgKey));
                return true;
            }

            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=' . $storageId, false),
                Text::_($successMsgKey)
            );

            return true;
        } catch (\Throwable $e) {
            $this->setMessage($this->safeErrorMessage($e), 'warning');
            if ($this->isAjaxCall()) {
                $this->respondAjax(false, $this->safeErrorMessage($e));
            } else {
                $this->setRedirect(Route::_('index.php?option=com_contentbuilderng&task=storage.display', false));
            }
            return false;
        }
    }

    private function moveStorageField(int $direction): bool
    {
        $this->checkToken();

        $storageId = (int) $this->input->getInt('id', 0);
        if ($storageId <= 0) {
            $jform = (array) $this->input->post->get('jform', [], 'array');
            $storageId = CastHelper::toInt($jform['id'] ?? 0);
        }

        $tabStartOffset = trim((string) $this->input->getString('tabStartOffset', 'tab0'));
        if ($tabStartOffset === '') {
            $tabStartOffset = 'tab0';
        }

        try {
            if ($storageId <= 0) {
                throw new \RuntimeException(Text::_('JERROR_NO_ITEMS_SELECTED'));
            }

            $cids = array_values(array_filter(array_map(CastHelper::toInt(...), (array) $this->input->get('cid', [], 'array'))));

            if (empty($cids)) {
                throw new \RuntimeException(Text::_('JERROR_NO_ITEMS_SELECTED'));
            }

            /** @var StorageModel|null $storageModel */
            $storageModel = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);
            if ($storageModel && method_exists($storageModel, 'syncEditedFieldsFromRequest')) {
                $storageModel->syncEditedFieldsFromRequest($storageId);
            }

            /** @var StoragefieldsModel|null $model */
            $model = $this->getModel('Storagefields', 'Administrator', ['ignore_request' => true]);
            if (!$model) {
                throw new \RuntimeException('StoragefieldsModel introuvable');
            }

            $model->setStorageId($storageId);
            if (!$model->move($direction)) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_FIELD_REORDER_FAILED'));
            }

            $this->setRedirect(
                Route::_(
                    'index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id='
                    . $storageId
                    . '&tabStartOffset=' . rawurlencode($tabStartOffset)
                    . '#' . rawurlencode($tabStartOffset),
                    false
                )
            );

            return true;
        } catch (\Throwable $e) {
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=' . max(0, $storageId), false),
                $this->safeErrorMessage($e),
                'error'
            );

            return false;
        }
    }

    private function setStorageItemPublished(int $state, string $successMsgKey): bool
    {
        $this->checkToken();

        try {
            $storageId = (int) $this->input->getInt('id', 0);

            if ($storageId <= 0) {
                $jform = (array) $this->input->post->get('jform', [], 'array');
                $storageId = CastHelper::toInt($jform['id'] ?? 0);
            }

            if ($storageId <= 0) {
                $cids = array_values(array_filter(array_map(CastHelper::toInt(...), (array) $this->input->get('cid', [], 'array'))));
                $storageId = CastHelper::toInt($cids[0] ?? 0);
            }

            if ($storageId <= 0) {
                throw new \RuntimeException(Text::_('JERROR_NO_ITEMS_SELECTED'));
            }

            if (!$this->getApp()->getIdentity()?->authorise('core.edit.state', 'com_contentbuilderng')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_storages'))
                ->set($db->quoteName('published') . ' = ' . (int) $state)
                ->where($db->quoteName('id') . ' = ' . (int) $storageId);
            $db->setQuery($query);
            $db->execute();

            $tabStartOffset = trim((string) $this->input->getString('tabStartOffset', 'tab1'));
            if ($tabStartOffset === '') {
                $tabStartOffset = 'tab1';
            }
            $this->getApp()->getSession()->set('com_contentbuilderng.tabStartOffset', $tabStartOffset);

            $wizardParam = $this->input->getBool('wizard', false) ? '&wizard=1' : '';
            $this->setRedirect(
                Route::_(
                    'index.php?option=com_contentbuilderng&view=storage&layout=edit&id='
                    . $storageId
                    . '&tabStartOffset=' . rawurlencode($tabStartOffset)
                    . $wizardParam
                    . '#' . rawurlencode($tabStartOffset),
                    false
                ),
                Text::_($successMsgKey),
                'message'
            );

            return true;
        } catch (\Throwable $e) {
            $this->setRedirect(
                Route::_('index.php?option=com_contentbuilderng&task=storage.display&layout=edit&id=' . (int) $this->input->getInt('id', 0), false),
                $this->safeErrorMessage($e),
                'error'
            );

            return false;
        }
    }

    private function isAjaxCall(): bool
    {
        return (bool) $this->input->getInt('cb_ajax', 0);
    }

    private function respondAjax(bool $success, string $message = ''): void
    {
        echo new JsonResponse(['ok' => $success], $message, !$success);
        $this->closeApp();
    }

    /** @param array<string, string> $data */
    private function respondAjaxData(bool $success, string $message, array $data): void
    {
        echo new JsonResponse(array_merge(['ok' => $success], $data), $message, !$success);
        $this->closeApp();
    }

    /**
     * Task: storage.ajax_addfield — mécanisme moderne d'ajout de champ :
     * soumis depuis la ligne éditable insérée en tête du tableau des champs
     * (bouton "+"), au lieu de l'ancien mini-formulaire séparé sous le
     * bouton "Add Field".
     */
    public function ajax_addfield(): void
    {
        $this->checkToken();
        $this->assertStorageEditAccess();

        $jform = (array) $this->input->post->get('jform', [], 'array');
        $storageId = CastHelper::toInt($jform['id'] ?? $this->input->getInt('id'));

        try {
            /** @var StorageModel|null $model */
            $model = $this->getModel('Storage', 'Administrator', ['ignore_request' => true]);

            if (!$model) {
                throw new \RuntimeException('StorageModel introuvable');
            }

            if (!$model->addFieldFromRequest($storageId)) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_FIELD_ADD_FAILED'));
            }

            $this->respondAjax(true, Text::_('COM_CONTENTBUILDERNG_FIELD_ADDED'));
        } catch (\Throwable $e) {
            $this->respondAjax(false, $this->safeErrorMessage($e));
        }
    }

    /**
     * Task: storage.ajax_update_field_type — change le type SQL d'un champ
     * existant depuis la liste déroulante en ligne. Réservé aux storages
     * internes (!bytable) sans le moindre enregistrement (ALTER TABLE sûr
     * tant que la table est vide) et jamais pour un champ système (son type
     * physique est fixe, cf. StorageSystemFieldHelper).
     */
    public function ajax_update_field_type(): void
    {
        $this->checkToken();
        $this->assertStorageEditAccess();

        $storageId = (int) $this->input->getInt('id');
        $fieldId = (int) $this->input->getInt('field_id', 0);
        $sqlType = StorageColumnTypeHelper::normalize($this->input->getString('sql_type', ''));
        $fieldSize = StorageColumnTypeHelper::normalizeSize($sqlType, $this->input->getInt('field_size', 0));

        try {
            if ($storageId <= 0 || $fieldId <= 0) {
                throw new \RuntimeException(Text::_('JERROR_NO_ITEMS_SELECTED'));
            }

            $db = $this->getDatabase();

            $storageQuery = $db->getQuery(true)
                ->select($db->quoteName(['name', 'bytable']))
                ->from($db->quoteName('#__contentbuilderng_storages'))
                ->where($db->quoteName('id') . ' = ' . $storageId);
            $db->setQuery($storageQuery);
            $storage = $db->loadAssoc();

            if (!is_array($storage)) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_ERROR'));
            }

            if ((int) ($storage['bytable'] ?? 0) > 0) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_STORAGE_SQL_TYPE_CREATE_ONLY_HINT'));
            }

            $fieldQuery = $db->getQuery(true)
                ->select($db->quoteName(['name', 'sql_type', 'required']))
                ->from($db->quoteName('#__contentbuilderng_storage_fields'))
                ->where($db->quoteName('id') . ' = ' . $fieldId)
                ->where($db->quoteName('storage_id') . ' = ' . $storageId);
            $db->setQuery($fieldQuery);
            $field = $db->loadAssoc();
            $fieldName = is_array($field) ? (string) ($field['name'] ?? '') : '';

            if ($fieldName === '' || StorageSystemFieldHelper::isSystemFieldName($fieldName)) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_STORAGE_SYSTEM_FIELD_SELECT_REQUIRED'));
            }

            $currentSqlType = StorageColumnTypeHelper::normalize((string) ($field['sql_type'] ?? ''));
            if ($currentSqlType !== $sqlType) {
                $countQuery = $db->getQuery(true)
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__' . (string) $storage['name']));
                $db->setQuery($countQuery);

                if ((int) $db->loadResult() > 0) {
                    throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_STORAGE_SQL_TYPE_CREATE_ONLY_HINT'));
                }
            }

            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName('#__' . (string) $storage['name'])
                . ' MODIFY ' . $db->quoteName($fieldName) . ' '
                . StorageColumnTypeHelper::sqlDefinition($sqlType, $fieldSize, !empty($field['required']))
            );
            $db->execute();

            $updateFieldQuery = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_storage_fields'))
                ->set($db->quoteName('sql_type') . ' = ' . $db->quote($sqlType))
                ->set($db->quoteName('field_size') . ' = ' . ($fieldSize === null ? 'NULL' : (int) $fieldSize))
                ->where($db->quoteName('id') . ' = ' . $fieldId)
                ->where($db->quoteName('storage_id') . ' = ' . $storageId);
            $db->setQuery($updateFieldQuery);
            $db->execute();

            $this->respondAjaxData(true, Text::_('COM_CONTENTBUILDERNG_SAVED'), [
                'sql_type_definition' => StorageColumnTypeHelper::sqlDefinition($sqlType, $fieldSize, !empty($field['required'])),
            ]);
        } catch (\Throwable $e) {
            $this->respondAjax(false, $this->safeErrorMessage($e));
        }
    }

    /**
     * Task: storage.ajax_update_field_required — bascule le caractère
     * obligatoire (NOT NULL) d'un champ existant depuis la grille. À la
     * différence du changement de type SQL, ceci reste sûr même sur une
     * table déjà peuplée : les valeurs NULL existantes sont comblées avant
     * de poser la contrainte (StorageColumnTypeHelper::enforceRequired()),
     * donc aucune restriction "table vide" n'est nécessaire ici. Réservé aux
     * storages internes (!bytable) et jamais pour un champ système (son
     * caractère obligatoire est fixe, cf. StorageSystemFieldHelper).
     */
    public function ajax_update_field_required(): void
    {
        $this->checkToken();
        $this->assertStorageEditAccess();

        $storageId = (int) $this->input->getInt('id');
        $fieldId = (int) $this->input->getInt('field_id', 0);
        $required = $this->input->getBool('required', false);

        try {
            if ($storageId <= 0 || $fieldId <= 0) {
                throw new \RuntimeException(Text::_('JERROR_NO_ITEMS_SELECTED'));
            }

            $db = $this->getDatabase();

            $storageQuery = $db->getQuery(true)
                ->select($db->quoteName(['name', 'bytable']))
                ->from($db->quoteName('#__contentbuilderng_storages'))
                ->where($db->quoteName('id') . ' = ' . $storageId);
            $db->setQuery($storageQuery);
            $storage = $db->loadAssoc();

            if (!is_array($storage)) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_ERROR'));
            }

            if ((int) ($storage['bytable'] ?? 0) > 0) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_STORAGE_REQUIRED_FOREIGN_TABLE_HINT'));
            }

            $fieldQuery = $db->getQuery(true)
                ->select($db->quoteName(['name', 'sql_type', 'field_size']))
                ->from($db->quoteName('#__contentbuilderng_storage_fields'))
                ->where($db->quoteName('id') . ' = ' . $fieldId)
                ->where($db->quoteName('storage_id') . ' = ' . $storageId);
            $db->setQuery($fieldQuery);
            $field = $db->loadAssoc();

            $fieldName = is_array($field) ? (string) ($field['name'] ?? '') : '';

            if ($fieldName === '' || StorageSystemFieldHelper::isSystemFieldName($fieldName)) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_STORAGE_SYSTEM_FIELD_SELECT_REQUIRED'));
            }

            $sqlType = StorageColumnTypeHelper::normalize((string) ($field['sql_type'] ?? StorageColumnTypeHelper::DEFAULT_TYPE));
            $fieldSize = StorageColumnTypeHelper::normalizeSize($sqlType, $field['field_size'] ?? null);

            $quotedTable = $db->quoteName('#__' . (string) $storage['name']);
            $quotedColumn = $db->quoteName($fieldName);

            if ($required) {
                StorageColumnTypeHelper::enforceRequired($db, $quotedTable, $quotedColumn, $sqlType, $fieldSize);
            } else {
                $db->setQuery(
                    'ALTER TABLE ' . $quotedTable
                    . ' MODIFY ' . $quotedColumn . ' ' . StorageColumnTypeHelper::sqlDefinition($sqlType, $fieldSize, false)
                );
                $db->execute();
            }

            // Persist the metadata only after the physical DDL succeeds. If
            // MySQL rejects the ALTER, the declared required state remains
            // aligned with the actual column nullability.
            $updateFieldQuery = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_storage_fields'))
                ->set($db->quoteName('required') . ' = ' . (int) $required)
                ->where($db->quoteName('id') . ' = ' . $fieldId)
                ->where($db->quoteName('storage_id') . ' = ' . $storageId);
            $db->setQuery($updateFieldQuery);
            $db->execute();

            $this->respondAjax(true, Text::_('COM_CONTENTBUILDERNG_SAVED'));
        } catch (\Throwable $e) {
            $this->respondAjax(false, $this->safeErrorMessage($e));
        }
    }

    /**
     * Updates the display title of a storage field without touching the
     * physical data table.
     */
    public function ajax_update_field_title(): void
    {
        $this->checkToken();
        $this->assertStorageEditAccess();

        $storageId = (int) $this->input->getInt('id');
        $fieldId = (int) $this->input->getInt('field_id', 0);
        $title = trim($this->input->getString('title', ''));

        try {
            if ($storageId <= 0 || $fieldId <= 0) {
                throw new \RuntimeException(Text::_('JERROR_NO_ITEMS_SELECTED'));
            }

            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__contentbuilderng_storage_fields'))
                ->set($db->quoteName('title') . ' = ' . $db->quote($title))
                ->where($db->quoteName('id') . ' = ' . $fieldId)
                ->where($db->quoteName('storage_id') . ' = ' . $storageId);
            $db->setQuery($query);
            $db->execute();

            $this->respondAjax(true, Text::_('COM_CONTENTBUILDERNG_SAVED'));
        } catch (\Throwable $e) {
            $this->respondAjax(false, $this->safeErrorMessage($e));
        }
    }
}
