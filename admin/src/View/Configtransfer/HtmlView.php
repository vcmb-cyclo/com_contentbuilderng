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

namespace CB\Component\Contentbuilderng\Administrator\View\Configtransfer;

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\BreadcrumbHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;

class HtmlView extends BaseHtmlView
{
    private const CONFIG_TRANSFER_SELECTION_STATE_KEY = 'com_contentbuilderng.configtransfer.selection';
    /** @var array<string, array<string, string>> */
    protected array $configSections = [];
    /** @var array<array<mixed>> */
    protected array $forms = [];
    /** @var array<array<mixed>> */
    protected array $storages = [];
    /** @var array<mixed> */
    protected array $selectedSections = [];
    /** @var array<mixed> */
    protected array $selectedFormIds = [];
    /** @var array<mixed> */
    protected array $selectedStorageIds = [];
    /** @var array<mixed> */
    protected array $exportReport = [];
    /** @var array<mixed> */
    protected array $importReport = [];
    protected bool $exportStorageContent = false;
    protected string $mode = 'export';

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
    public function display($tpl = null)
    {
        if ($this->getLayout() === 'help') {
            parent::display($tpl);
            return;
        }

        $app = $this->getApp();
        $user = $app->getIdentity();

        if (!$user?->authorise('core.manage', 'com_contentbuilderng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        /** @var HtmlDocument $document */
        $document = $this->getDocument();
        $wa = $document->getWebAssetManager();
        $wa->registerAndUseStyle(
            'com_contentbuilderng.admin',
            'COM_CONTENTBUILDERNG/admin.css',
            [],
            ['media' => 'all']
        );

        $wa->addInlineStyle(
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

        $this->mode = $app->getInput()->getCmd('mode', 'export');
        if (!in_array($this->mode, ['export', 'import'], true)) {
            $this->mode = 'export';
        }

        $importReport = $app->getUserState('com_contentbuilderng.dashboard.import', []);
        $this->importReport = is_array($importReport) ? $importReport : [];
        $app->setUserState('com_contentbuilderng.dashboard.import', []);
        $exportReport = $app->getUserState('com_contentbuilderng.dashboard.export', []);
        $this->exportReport = is_array($exportReport) ? $exportReport : [];
        $app->setUserState('com_contentbuilderng.dashboard.export', []);

        ToolbarHelper::title(
            Text::_('COM_CONTENTBUILDERNG') . ' › ' . BreadcrumbHelper::link(Text::_('COM_CONTENTBUILDERNG_ABOUT'), 'index.php?option=com_contentbuilderng&view=dashboard') . ' › ' . Text::_('COM_CONTENTBUILDERNG_ABOUT_CONFIG_TRANSFER_TITLE'),
            'logo_left'
        );

        $this->configureToolbar($document);

        ToolbarHelper::help(
            'COM_CONTENTBUILDERNG_HELP_CONFIG_TRANSFER_TITLE',
            false,
            Uri::base() . 'index.php?option=com_contentbuilderng&view=configtransfer&layout=help&tmpl=component'
        );

        $this->configSections = [
            'forms' => [
                'label' => Text::_('COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_FORMS'),
                'description' => Text::_('COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_FORMS_DESC'),
            ],
            'storages' => [
                'label' => Text::_('COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_STORAGES'),
                'description' => Text::_('COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_STORAGES_DESC'),
            ],
        ];

        $this->forms = $this->loadForms();
        $this->storages = $this->loadStorages();
        $this->hydrateSelectionState($app);

        parent::display($tpl);
    }

    private function configureToolbar(HtmlDocument $document): void
    {
        /** @var Toolbar $toolbar */
        $toolbar = $document->getToolbar('toolbar');

        $toolbar->standardButton('configtransfer_back')
            ->task('configtransfer.back')
            ->text('COM_CONTENTBUILDERNG_ABOUT')
            ->icon('fa-solid fa-arrow-left')
            ->listCheck(false);

        $toolbar->standardButton('configtransfer_last_log')
            ->task('dashboard.showLog')
            ->text('COM_CONTENTBUILDERNG_ABOUT_LAST_LOG')
            ->icon('fa-solid fa-file-lines')
            ->listCheck(false);
    }

    /** @return array<array<mixed>> */
    private function loadForms(): array
    {
        try {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('id'),
                    $db->quoteName('name'),
                    $db->quoteName('published'),
                    $db->quoteName('type'),
                    $db->quoteName('reference_id'),
                ])
                ->from($db->quoteName('#__contentbuilderng_forms'))
                ->order($db->quoteName('name') . ' ASC, ' . $db->quoteName('id') . ' ASC');
            $db->setQuery($query);
            return $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return array<array<mixed>> */
    private function loadStorages(): array
    {
        try {
            $db = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('id'),
                    $db->quoteName('title'),
                    $db->quoteName('name'),
                    $db->quoteName('bytable'),
                ])
                ->from($db->quoteName('#__contentbuilderng_storages'))
                ->order($db->quoteName('title') . ' ASC, ' . $db->quoteName('name') . ' ASC, ' . $db->quoteName('id') . ' ASC');
            $db->setQuery($query);
            return $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function hydrateSelectionState(AdministratorApplication $app): void
    {
        $selection = (array) $app->getUserState(self::CONFIG_TRANSFER_SELECTION_STATE_KEY, []);
        $isTouched = CastHelper::toInt($selection['touched'] ?? 0) === 1;

        $allowedSections = array_keys($this->configSections);
        $allowedFormIds = array_values(array_filter(array_map(static fn(array $row): int => CastHelper::toInt($row['id'] ?? 0), $this->forms), static fn(int $id): bool => $id > 0));
        $allowedStorageIds = array_values(array_filter(array_map(static fn(array $row): int => CastHelper::toInt($row['id'] ?? 0), $this->storages), static fn(int $id): bool => $id > 0));

        $selectedSections = $this->normalizeSections((array) ($selection['sections'] ?? []), $allowedSections);
        $selectedFormIds = $this->normalizeIds((array) ($selection['form_ids'] ?? []), $allowedFormIds);
        $selectedStorageIds = $this->normalizeIds((array) ($selection['storage_ids'] ?? []), $allowedStorageIds);
        $includeStorageContent = CastHelper::toInt($selection['include_storage_content'] ?? 0) === 1;

        if (!$isTouched) {
            $selectedSections = $allowedSections;
            $selectedFormIds = $allowedFormIds;
            $selectedStorageIds = $allowedStorageIds;
        }

        $this->selectedSections = $selectedSections;
        $this->selectedFormIds = $selectedFormIds;
        $this->selectedStorageIds = $selectedStorageIds;
        $this->exportStorageContent = $includeStorageContent;
    }

    /**
     * @param list<int|string> $allowed
     * @param array<mixed> $values
     * @return list<string>
     */
    private function normalizeSections(array $values, array $allowed): array
    {
        $clean = [];

        foreach ($values as $value) {
            $key = strtolower(CastHelper::toString($value));
            $key = preg_replace('/[^a-z0-9_]/', '', $key) ?? '';
            if ($key !== '' && in_array($key, $allowed, true)) {
                $clean[] = $key;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * @param list<int> $allowed
     * @param array<mixed> $values
     * @return list<int>
     */
    private function normalizeIds(array $values, array $allowed): array
    {
        $allowedMap = array_fill_keys($allowed, true);
        $clean = [];

        foreach ($values as $value) {
            $id = CastHelper::toInt($value);
            if ($id > 0 && isset($allowedMap[$id])) {
                $clean[] = $id;
            }
        }

        return array_values(array_unique($clean));
    }
}
