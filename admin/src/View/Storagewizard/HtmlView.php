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

namespace CB\Component\Contentbuilderng\Administrator\View\Storagewizard;

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Service\StorageWizardService;
use CB\Component\Contentbuilderng\Administrator\Service\ExternalTableService;
use CB\Component\Contentbuilderng\Administrator\View\Contentbuilderng\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    /** @var array<mixed> */
    public array $wizardState = [];
    /** @var list<string> */
    public array $steps = [];
    public ?object $storage = null;
    public ?object $form = null;
    public int $fieldCount = 0;
    /** @var array<mixed> */
    public array $tables = [];
    /** @var array<mixed> */
    public array $tableModes = [];
    /** @var array<mixed> */
    public array $tableSourceTypes = [];
    /** @var array<mixed> */
    public array $tableSourceLabels = [];
    /** @var array<mixed> */
    public array $existingStorages = [];

    private function getApp(): AdministratorApplication
    {
        $app = RuntimeContextHelper::getApplication();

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

    private function getDatabase(): DatabaseInterface
    {
        return $this->getComponent()->getContainer()->get(DatabaseInterface::class);
    }

    #[\Override]
    public function display($tpl = null): void
    {
        $app = $this->getApp();
        $app->getInput()->set('hidemainmenu', true);

        $wa = $this->getDocument()->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');
        $wa->useScript('com_contentbuilderng.admin-ui');

        $wizardService = new StorageWizardService($app);
        $this->wizardState = $wizardService->getState();
        $this->steps = StorageWizardService::STEPS;

        $db = $this->getDatabase();
        $storageId = CastHelper::toInt($this->wizardState['storage_id'] ?? 0);

        if ($storageId < 1) {
            // Comme sur l'écran Storage classique : ne proposer le choix
            // d'une table existante qu'à la création (étape 1 pas encore
            // franchie), pas lors d'une reprise du wizard sur un storage
            // déjà créé.
            $externalTableService = $this->getComponent()->getContainer()->get(ExternalTableService::class);
            $this->tables = $externalTableService->getSelectableTables();
            foreach ($this->tables as $tableName) {
                $this->tableModes[$tableName] = $externalTableService->getBytableMode($tableName);
                $this->tableSourceTypes[$tableName] = $externalTableService->getSourceType($tableName);
                $this->tableSourceLabels[$tableName] = $externalTableService->getSourceLabel($tableName);
            }

            $existingStoragesQuery = $db->getQuery(true)
                ->select($db->quoteName(['id', 'name', 'title']))
                ->from($db->quoteName('#__contentbuilderng_storages'))
                ->order($db->quoteName('title'));
            $db->setQuery($existingStoragesQuery);
            $this->existingStorages = $db->loadObjectList() ?: [];
        }

        if ($storageId > 0) {
            $query = $db->getQuery(true)
                ->select($db->quoteName(['id', 'name', 'title', 'bytable']))
                ->from($db->quoteName('#__contentbuilderng_storages'))
                ->where($db->quoteName('id') . ' = ' . $storageId);
            $db->setQuery($query);
            $this->storage = $db->loadObject() ?: null;

            $this->fieldCount = $wizardService->countUserFields($db, $storageId);
        }

        $formId = CastHelper::toInt($this->wizardState['form_id'] ?? 0);

        if ($formId > 0) {
            $formQuery = $db->getQuery(true)
                ->select($db->quoteName(['id', 'title']))
                ->from($db->quoteName('#__contentbuilderng_forms'))
                ->where($db->quoteName('id') . ' = ' . $formId);
            $db->setQuery($formQuery);
            $this->form = $db->loadObject() ?: null;
        }

        $this->addToolbar();
        $this->addWizardStepsStyle();

        parent::display($tpl);
    }

    /**
     * Bandeau d'étapes en chevrons (clip-path) avec icône par étape, plutôt
     * que la simple liste Bootstrap précédente.
     */
    private function addWizardStepsStyle(): void
    {
        $this->getDocument()->getWebAssetManager()->addInlineStyle(
            '.cb-wizard-steps{display:flex;list-style:none;margin:0 0 1.5rem;padding:0;flex-wrap:wrap;gap:.25rem 0}'
            . '.cb-wizard-steps li{position:relative;flex:1 1 0;min-width:8rem;display:flex;align-items:center;'
            . 'justify-content:center;gap:.4rem;padding:.65rem 1rem .65rem 1.75rem;margin-right:-14px;'
            . 'background:var(--bs-tertiary-bg,#eef1f5);color:var(--bs-body-color,#212529);'
            . 'font-family:var(--body-font-family);font-size:var(--body-font-size);'
            . 'font-weight:var(--body-font-weight);white-space:nowrap;'
            . 'clip-path:polygon(0 0,calc(100% - 14px) 0,100% 50%,calc(100% - 14px) 100%,0 100%,14px 50%)}'
            . '.cb-wizard-steps li:first-child{padding-left:1rem;'
            . 'clip-path:polygon(0 0,calc(100% - 14px) 0,100% 50%,calc(100% - 14px) 100%,0 100%)}'
            . '.cb-wizard-steps li:last-child{margin-right:0}'
            . '.cb-wizard-steps li .cb-wizard-step-num{opacity:.65}'
            . '.cb-wizard-steps li.is-done{background:var(--bs-success,#2e7d32);color:#fff}'
            . '.cb-wizard-steps li.is-active{background:var(--bs-primary,#0d6efd);color:#fff;font-weight:700;z-index:1}'
            . '.cb-wizard-option{display:grid;grid-template-columns:auto 1fr;gap:.25rem .75rem;align-items:start}'
            . '.cb-wizard-option>.form-check-input{margin-top:.25rem}'
            . '.cb-wizard-option>label{cursor:pointer}'
            . '.cb-wizard-option>.cb-wizard-option-fields{grid-column:2;margin-top:.75rem}'
            . '.cb-wizard-option>input:not(:checked)~.cb-wizard-option-fields{display:none}'
            . '.cb-wizard>.card{max-height:calc(100vh - 15rem);max-height:calc(100dvh - 15rem);overflow-y:auto}'
        );
    }

    private function addToolbar(): void
    {
        $this->getDocument()->getWebAssetManager()->addInlineStyle(
            '.icon-logo_left{
                background-image:url(' . Uri::root(true) . '/media/com_contentbuilderng/images/logo_left.png);
                background-size:contain;
                background-repeat:no-repeat;
                background-position:center;
                display:inline-block;
                width:48px;
                height:48px;
                vertical-align:middle;
            }'
        );

        ToolbarHelper::title(
            Text::_('COM_CONTENTBUILDERNG') . ' › ' . Text::_('COM_CONTENTBUILDERNG_WIZARD_TITLE')
            . ' <span class="fa-solid fa-wand-magic-sparkles ms-2" aria-hidden="true"></span>',
            'logo_left'
        );

        /** @var \Joomla\CMS\Document\HtmlDocument $document */
        $document = $this->getDocument();
        $currentStep = CastHelper::toString($this->wizardState['current_step'] ?? StorageWizardService::STEP_STORAGE);

        // Rien à recommencer tant que l'étape "Stockage" n'est pas validée.
        if ($currentStep !== StorageWizardService::STEP_STORAGE) {
            /** @var Toolbar $toolbar */
            $toolbar = $document->getToolbar('toolbar');
            $toolbar->standardButton('restart')
                ->task('storagewizard.start')
                ->text('COM_CONTENTBUILDERNG_WIZARD_RESTART')
                ->icon('fa-solid fa-rotate-left')
                ->listCheck(false);
        }

        ToolbarHelper::cancel('storagewizard.finish', 'JTOOLBAR_CLOSE');
    }
}
