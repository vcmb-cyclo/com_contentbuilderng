<?php

/**
 * @package ContentBuilder
 * @author Markus Bopp / XDA+GIL
 * @link  https://breezingforms-ng.vcmb.fr
 * @copyright (C) 2026 XDA+GIL
 * @license GNU/GPL
 */

namespace CB\Component\Contentbuilderng\Administrator\View\Form;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\BreadcrumbHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use CB\Component\Contentbuilderng\Administrator\Service\FormVersioning;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewLinkHelper;
use CB\Component\Contentbuilderng\Administrator\Model\FormModel;
use CB\Component\Contentbuilderng\Administrator\Service\FormAuditService;
use CB\Component\Contentbuilderng\Administrator\Model\ElementsModel;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\View\Contentbuilderng\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    /** @var mixed */
    public $form;
    /** @var mixed */
    public $item;
    /** @var mixed */
    public $elements;
    /** @var mixed */
    public $all_elements;
    /** @var mixed */
    public $pagination;
    /** @var \Joomla\Registry\Registry|null */
    public $state;
    /** @var mixed */
    public $listOrder;
    /** @var mixed */
    public $listDirn;
    /** @var mixed */
    public $ordering;
    /** @var mixed */
    public $gmap;
    /** @var mixed */
    public $referencingMenuItems;
    /** @var mixed */
    public $list_states_action_plugins;
    /** @var mixed */
    public $verification_plugins;
    /** @var mixed */
    public $theme_plugins;

    /** @var array{info: array<string,string>, checks: array<int,array{status:string,message:string,reference?:string,code?:string}>, performance?:array<string,string>, data?:array<string,mixed>} */
    public array $audit = ['info' => [], 'checks' => []];

    public string $wizardReturnUrl = '';

    private function getApp(): CMSApplication
    {
        $app = RuntimeContextHelper::getApplication();

        if (!$app instanceof CMSApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }

        return $app;
    }

    private function getComponent(): ContentbuilderngComponent
    {
        $component = $this->getApp()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_COMPONENT_FACTORY_NOT_FOUND'));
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
        $app->getInput()->set('hidemainmenu', true);

        // JS
        /** @var \Joomla\CMS\Document\HtmlDocument $document */
        $document = $this->getDocument();
        $wa = $document->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');
        $wa->useScript('com_contentbuilderng.admin-ui');
        $wa->useScript('com_contentbuilderng.form-audit.js');
        Text::script('COM_CONTENTBUILDERNG_AUDIT_AJAX_REQUEST_FAILED');
        Text::script('COM_CONTENTBUILDERNG_AUDIT_REFRESH_FAILED');
        HTMLHelper::_('script', 'com_contentbuilderng/admin-ui.js', ['version' => 'auto', 'relative' => true], ['defer' => true]);
        $wa->useStyle('com_contentbuilderng.coloris.css');
        $wa->useScript('com_contentbuilderng.coloris.js');

        $wa->addInlineStyle(
            '.icon-logo_left{'
            . 'background-image:url(' . Uri::root(true) . '/media/com_contentbuilderng/images/logo_left.png);'
            . 'background-size:contain;'
            . 'background-repeat:no-repeat;'
            . 'background-position:center;'
            . 'display:inline-block;'
            . 'width:48px;'
            . 'height:48px;'
            . 'vertical-align:middle;'
            . '}'
            // The admin template adds an external-link icon to every target="_blank"
            // anchor; the Preview button already has its own eye icon for that.
            . '#toolbar-link::before{content:none;}'
        );


        // Formulaire JForm
        /** @var FormModel $model */
        $model = $this->getModel();
        $this->form = $model->getForm();

        // Données (l’item)
        $this->item = $model->getItem();

        // Chargement sécurisé des éléments
        $input = $app->getInput();
        $identity = $app->getIdentity();
        $formId = (int) ($this->item->id ?? $input->getInt('id', 0));

        $this->elements = [];
        $this->all_elements = [];
        $this->pagination = null;
        $this->state = null;

        try {
            if ($formId > 0) {
                /** @var ContentbuilderngComponent $component */
                $component = $this->getComponent();
                $factory = $component->getMVCFactory();
                /** @var ElementsModel $elementsModel */
                $elementsModel = $factory->createModel('Elements', 'Administrator');

                if (!$elementsModel) {
                    throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_ELEMENTS_MODEL_NOT_FOUND'));
                }

                // IMPORTANT : fournir le form id au ListModel
                $elementsModel->setFormId($formId);

                // Charge les items
                $this->elements   = $elementsModel->getItems();
                $this->all_elements = $elementsModel->getAllElements($formId) ?? [];
                $this->pagination = $elementsModel->getPagination();
                /** @var \Joomla\Registry\Registry $state */
                $state            = $elementsModel->getState();
                $this->state      = $state;

                if ($this->pagination) {
                    $this->pagination->setAdditionalUrlParam('option', 'com_contentbuilderng');
                    $this->pagination->setAdditionalUrlParam('view', 'form');
                    $this->pagination->setAdditionalUrlParam('layout', 'edit');
                    $this->pagination->setAdditionalUrlParam('id', (string) $formId);
                }
            }
        } catch (\Throwable $e) {
            $app->enqueueMessage(
                Text::sprintf('COM_CONTENTBUILDERNG_ELEMENTS_LOAD_ERROR', $e->getMessage()),
                'warning'
            );
        }

        if ($formId > 0) {
            try {
                $this->audit = (new FormAuditService($this->getDatabase()))->audit($formId);
            } catch (\Throwable $e) {
                $this->audit = [
                    'info' => [],
                    'checks' => [[
                        'status' => FormAuditService::STATUS_ERROR,
                        'message' => Text::sprintf('COM_CONTENTBUILDERNG_ABOUT_AUDIT_FAILED', $e->getMessage()),
                        'reference' => 'CBNG-AUDIT-FORM-EXCEPTION',
                    ]],
                ];
            }
        }

        $isNew = ($formId < 1);
        $text  = $isNew ? Text::_('COM_CONTENTBUILDERNG_NEW') : Text::_('COM_CONTENTBUILDERNG_EDIT');
        $formLabel = trim((string) ($this->item->name ?? ''));
        if ($formLabel === '') {
            $formLabel = $isNew ? Text::_('COM_CONTENTBUILDERNG_FORM') : ('#' . $formId);
        }

        $isFromWizard = $input->getBool('wizard', false);
        $breadcrumbMiddle = $isFromWizard
            ? '<a href="' . htmlspecialchars(Route::_('index.php?option=com_contentbuilderng&view=storagewizard'), ENT_QUOTES, 'UTF-8') . '">'
                . Text::_('COM_CONTENTBUILDERNG_WIZARD_TITLE') . '</a>'
            : BreadcrumbHelper::link(Text::_('COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_FORMS'), 'index.php?option=com_contentbuilderng&view=forms');

        ToolbarHelper::title(
            Text::_('COM_CONTENTBUILDERNG') . ' › ' . $breadcrumbMiddle . ' › ' . htmlspecialchars($formLabel, ENT_QUOTES, 'UTF-8')
                . ' <small><small>[ ' . $text . ' ]</small></small>',
            'logo_left'
        );

        // Le retour au fil de l'assistant (bouton "Fermer"/"Enregistrer")
        // doit continuer sur l'assistant plutôt que sur la liste Forms.
        $this->wizardReturnUrl = $isFromWizard
            ? base64_encode('index.php?option=com_contentbuilderng&view=storagewizard')
            : '';

        ToolbarHelper::saveGroup(
            [
                ['apply', 'form.apply', 'JTOOLBAR_APPLY'],
                ['save', 'form.save', 'JTOOLBAR_SAVE'],
                ['save2new', 'form.save2new', 'JTOOLBAR_SAVE_AND_NEW'],
            ],
            'btn-success'
        );

        if ($formId > 0 && FormVersioning::isEnabled()) {
            ToolbarHelper::versions(FormVersioning::TYPE_ALIAS, $formId);
        }

        /** @var \Joomla\CMS\Toolbar\Toolbar $toolbar */
        $toolbar = $document->getToolbar('toolbar');

        $statusDropdown = $toolbar->dropdownButton('form-status-group');
        $statusDropdown->text(Text::_('COM_CONTENTBUILDERNG_TOOLBAR_ACTIONS'));
        $statusDropdown->toggleSplit(false);
        $statusDropdown->icon('fa-solid fa-ellipsis');
        $statusDropdown->buttonClass('btn btn-action');
        $statusDropdown->listCheck(true);
        $statusDropdown->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_TOOLBAR_ACTIONS_TIP')]);

        $statusChildToolbar = $statusDropdown->getChildToolbar();
        $statusChildToolbar->standardButton('list_include')
            ->task('form.list_include')
            ->text('COM_CONTENTBUILDERNG_LIST_INCLUDE')
            ->icon('fa-solid fa-list text-success')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_LIST_INCLUDE_TIP')]);
        $statusChildToolbar->standardButton('no_list_include')
            ->task('form.no_list_include')
            ->text('COM_CONTENTBUILDERNG_NO_LIST_INCLUDE')
            ->icon('fa-solid fa-list text-danger')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_NO_LIST_INCLUDE_TIP')]);
        $statusChildToolbar->standardButton('search_include')
            ->task('form.search_include')
            ->text('COM_CONTENTBUILDERNG_SEARCH_INCLUDE')
            ->icon('fa-solid fa-search text-success')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_SEARCH_INCLUDE_TIP')]);
        $statusChildToolbar->standardButton('no_search_include')
            ->task('form.no_search_include')
            ->text('COM_CONTENTBUILDERNG_NO_SEARCH_INCLUDE')
            ->icon('fa-solid fa-search text-danger')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_NO_SEARCH_INCLUDE_TIP')]);
        $statusChildToolbar->standardButton('linkable')
            ->task('form.linkable')
            ->text('COM_CONTENTBUILDERNG_LINKABLE')
            ->icon('fa-solid fa-link text-success')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_LINKABLE_TIP')]);
        $statusChildToolbar->standardButton('not_linkable')
            ->task('form.not_linkable')
            ->text('COM_CONTENTBUILDERNG_NOT_LINKABLE')
            ->icon('fa-solid fa-link text-danger')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_NOT_LINKABLE_TIP')]);
        $statusChildToolbar->standardButton('detail_include')
            ->task('form.detail_include')
            ->text('COM_CONTENTBUILDERNG_DETAIL_INCLUDE')
            ->icon('fa-solid fa-eye text-success')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_DETAIL_INCLUDE_TIP')]);
        $statusChildToolbar->standardButton('no_detail_include')
            ->task('form.no_detail_include')
            ->text('COM_CONTENTBUILDERNG_NO_DETAIL_INCLUDE')
            ->icon('fa-solid fa-eye text-danger')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_NO_DETAIL_INCLUDE_TIP')]);
        $statusChildToolbar->standardButton('api_allowed')
            ->task('form.api_allowed')
            ->text('COM_CONTENTBUILDERNG_API_ALLOWED')
            ->icon('fa-solid fa-plug text-success')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_API_ALLOWED_TIP')]);
        $statusChildToolbar->standardButton('not_api_allowed')
            ->task('form.not_api_allowed')
            ->text('COM_CONTENTBUILDERNG_NOT_API_ALLOWED')
            ->icon('fa-solid fa-plug text-danger')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_NOT_API_ALLOWED_TIP')]);
        $statusChildToolbar->standardButton('editable')
            ->task('form.editable')
            ->text('COM_CONTENTBUILDERNG_EDITABLE')
            ->icon('fa-solid fa-pen text-success')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_EDITABLE_TIP')]);
        $statusChildToolbar->standardButton('not_editable')
            ->task('form.not_editable')
            ->text('COM_CONTENTBUILDERNG_NOT_EDITABLE')
            ->icon('fa-solid fa-pen text-danger')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_NOT_EDITABLE_TIP')]);
        $statusChildToolbar->standardButton('export_include')
            ->task('form.export_include')
            ->text('COM_CONTENTBUILDERNG_EXPORT_INCLUDE')
            ->icon('fa-solid fa-file-export text-success')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_EXPORT_INCLUDE_TIP')]);
        $statusChildToolbar->standardButton('no_export_include')
            ->task('form.no_export_include')
            ->text('COM_CONTENTBUILDERNG_NO_EXPORT_INCLUDE')
            ->icon('fa-solid fa-file-export text-danger')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_NO_EXPORT_INCLUDE_TIP')]);
        $statusChildToolbar->publish('form.publish')
            ->icon('fa-solid fa-check text-success')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_PUBLISH_ELEMENTS_TIP')]);
        $statusChildToolbar->unpublish('form.unpublish')
            ->icon('fa-solid fa-circle-xmark text-danger')
            ->listCheck(true)
            ->attributes(['title' => Text::_('COM_CONTENTBUILDERNG_UNPUBLISH_ELEMENTS_TIP')]);

        $stateResetActions = [
            ['state_reset_inactive', 'inactive', 'COM_CONTENTBUILDERNG_LIST_STATES_RESET_INACTIVE', 'fa-solid fa-broom'],
            ['state_reset_palette', 'palette', 'COM_CONTENTBUILDERNG_LIST_STATES_RESET_PALETTE', 'fa-solid fa-palette'],
            ['state_reset_disable', 'disable', 'COM_CONTENTBUILDERNG_LIST_STATES_RESET_DISABLE', 'fa-solid fa-ban'],
        ];

        if ($identity && !empty($this->item->debug_mode) && $identity->authorise('core.admin')) {
            $stateResetActions[] = [
                'state_reset_full',
                'full',
                'COM_CONTENTBUILDERNG_LIST_STATES_RESET_FULL',
                'fa-solid fa-triangle-exclamation text-danger',
            ];
        }

        foreach ($stateResetActions as [$buttonName, $resetAction, $textKey, $icon]) {
            $statusChildToolbar->standardButton($buttonName)
                ->task('')
                ->text($textKey)
                ->icon($icon)
                ->listCheck(false)
                ->attributes([
                    'data-cb-actions-context' => 'states',
                    'data-cb-list-states-reset' => $resetAction,
                ]);
        }

        $detailsTemplateActionKey = trim((string) ($this->item->details_template ?? '')) === ''
            ? 'COM_CONTENTBUILDERNG_CREATE_TEMPLATE'
            : 'COM_CONTENTBUILDERNG_DETAILS_ACTION_REGENERATE';
        $editTemplateActionKey = trim((string) ($this->item->editable_template ?? '')) === ''
            ? 'COM_CONTENTBUILDERNG_CREATE_TEMPLATE'
            : 'COM_CONTENTBUILDERNG_EDIT_ACTION_REGENERATE';
        $templateActions = [
            'details' => [
                ['details_reset_display', 'display', 'COM_CONTENTBUILDERNG_DETAILS_ACTION_RESET_DISPLAY', 'fa-solid fa-rotate-left'],
                ['details_regenerate_template', 'regenerate', $detailsTemplateActionKey, 'fa-solid fa-wand-magic-sparkles'],
                ['details_disable', 'disable', 'COM_CONTENTBUILDERNG_DETAILS_ACTION_DISABLE', 'fa-solid fa-ban'],
            ],
            'edit' => [
                ['edit_reset_display', 'display', 'COM_CONTENTBUILDERNG_EDIT_ACTION_RESET_DISPLAY', 'fa-solid fa-rotate-left'],
                ['edit_regenerate_template', 'regenerate', $editTemplateActionKey, 'fa-solid fa-wand-magic-sparkles'],
                ['edit_disable', 'disable', 'COM_CONTENTBUILDERNG_EDIT_ACTION_DISABLE', 'fa-solid fa-ban'],
            ],
        ];

        if ($identity && !empty($this->item->debug_mode) && $identity->authorise('core.admin')) {
            $templateActions['details'][] = ['details_reset_full', 'full', 'COM_CONTENTBUILDERNG_DETAILS_ACTION_RESET_FULL', 'fa-solid fa-triangle-exclamation text-danger'];
            $templateActions['edit'][] = ['edit_reset_full', 'full', 'COM_CONTENTBUILDERNG_EDIT_ACTION_RESET_FULL', 'fa-solid fa-triangle-exclamation text-danger'];
        }

        foreach ($templateActions as $context => $actions) {
            foreach ($actions as [$buttonName, $action, $textKey, $icon]) {
                $statusChildToolbar->standardButton($buttonName)
                    ->task('')
                    ->text($textKey)
                    ->icon($icon)
                    ->listCheck(false)
                    ->attributes([
                        'data-cb-actions-context' => $context,
                        'data-cb-template-action' => $context . ':' . $action,
                    ]);
            }
        }

        $contentResetActions = [
            ['intro_reset', 'intro', 'COM_CONTENTBUILDERNG_ACTION_RESET_INTRO'],
            ['article_reset', 'article', 'COM_CONTENTBUILDERNG_ACTION_RESET_ARTICLE'],
        ];
        foreach ($contentResetActions as [$buttonName, $context, $textKey]) {
            $statusChildToolbar->standardButton($buttonName)
                ->task('')
                ->text($textKey)
                ->icon('fa-solid fa-rotate-left')
                ->listCheck(false)
                ->attributes([
                    'data-cb-actions-context' => $context,
                    'data-cb-content-reset' => $context,
                ]);
        }

        if ($formId > 0) {
            $previewUntil = time() + 600;
            $previewActorId = (int) ($identity->id ?? 0);
            $previewActorName = trim((string) ($identity->name ?? ''));
            if ($previewActorName === '') {
                $previewActorName = trim((string) ($identity->username ?? ''));
            }
            if ($previewActorName === '') {
                $previewActorName = 'administrator';
            }
            $previewUserId = (int) ($identity->id ?? 0);
            $previewPayload = PreviewLinkHelper::buildPayload((string) $formId, $previewUntil, $previewActorId, $previewActorName, $previewUserId);
            $previewSig = hash_hmac('sha256', $previewPayload, CastHelper::toString($app->get('secret')));
            $previewUrl = Route::link(
                'site',
                'index.php?option=com_contentbuilderng&view=list&id=' . $formId
                    . '&cb_preview=1'
                    . '&cb_preview_until=' . $previewUntil
                    . '&cb_preview_actor_id=' . $previewActorId
                    . '&cb_preview_actor_name=' . rawurlencode($previewActorName)
                    . '&cb_preview_user_id=' . $previewUserId
                    . '&cb_preview_sig=' . $previewSig,
                false,
                Route::TLS_IGNORE,
                true
            );
            $toolbar->link(Text::_('COM_CONTENTBUILDERNG_PREVIEW'), $previewUrl)
                ->target('_blank')
                ->icon('icon-eye')
                ->attributes([
                    'title' => Text::_('COM_CONTENTBUILDERNG_PREVIEW_TIP'),
                    'data-cb-open-preview' => 'true',
                ]);
        }

        ToolbarHelper::cancel('form.cancel', 'JTOOLBAR_CLOSE');

        ToolbarHelper::help(
            'COM_CONTENTBUILDERNG_HELP_VIEWS_TITLE',
            false,
            Uri::base() . 'index.php?option=com_contentbuilderng&view=form&layout=help&tmpl=component'
        );

        // Compat template / listes
        $this->listOrder = CastHelper::toString($this->state?->get('list.ordering', 'ordering'));
        $this->listDirn  = CastHelper::toString($this->state?->get('list.direction', 'ASC'));

        $lists['order']     = $this->listOrder;
        $lists['order_Dir'] = $this->listDirn;

        // ordering actif seulement si tri par ordering
        $this->ordering = ($this->listOrder === 'ordering');


        // Données additionnelles
        $db = $this->getDatabase();
        $q = $db->getQuery(true)
            ->select([
                'node.title AS ' . $db->quoteName('text'),
                'node.id AS ' . $db->quoteName('value'),
                'node.title AS ' . $db->quoteName('title'),
                '(COUNT(parent.id) - 1) AS ' . $db->quoteName('depth'),
                "GROUP_CONCAT(parent.title ORDER BY parent.lft SEPARATOR ' / ') AS " . $db->quoteName('path'),
            ])
            ->from($db->quoteName('#__usergroups', 'node'))
            ->from($db->quoteName('#__usergroups', 'parent'))
            ->where('node.lft BETWEEN parent.lft AND parent.rgt')
            ->group('node.id')
            ->order('node.lft');

        $db->setQuery($q);
        $this->gmap = $db->loadObjectList() ?? [];
        $this->referencingMenuItems = $this->getReferencingMenuItems($formId);


        if ($this->item) {
            $config = PackedDataHelper::decodePackedData($this->item->config ?? null, null, true);
            $this->item->config = is_array($config) ? $config : null;
        }

        $this->list_states_action_plugins = $model->getListStatesActionPlugins();
        $this->verification_plugins       = $model->getVerificationPlugins();
        $this->theme_plugins              = $model->getThemePlugins();

        $document->getWebAssetManager()->useScript('keepalive');
        $this->setLayout('edit');
        parent::display($tpl);
    }

    /** @return list<array<string, int|string>> */
    private function getReferencingMenuItems(int $formId): array
    {
        if ($formId < 1) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('id'),
                $db->quoteName('title'),
                $db->quoteName('menutype'),
                $db->quoteName('link'),
                $db->quoteName('params'),
                $db->quoteName('published'),
            ])
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('link') . ' LIKE ' . $db->quote('index.php?option=com_contentbuilderng%'))
            ->order($db->quoteName('menutype') . ' ASC')
            ->order($db->quoteName('title') . ' ASC');
        $db->setQuery($query);

        $rows = (array) $db->loadObjectList();
        $items = [];

        foreach ($rows as $row) {
            if (!is_object($row)) {
                continue;
            }

            $menuFormId = $this->extractMenuFormId((string) ($row->params ?? ''), (string) ($row->link ?? ''));

            if ($menuFormId !== $formId) {
                continue;
            }

            $menuId = (int) ($row->id ?? 0);
            $items[] = [
                'id' => $menuId,
                'title' => trim((string) ($row->title ?? '')) ?: ('#' . $menuId),
                'menutype' => (string) ($row->menutype ?? ''),
                'link' => (string) ($row->link ?? ''),
                'published' => (int) ($row->published ?? 0),
                'edit_link' => $menuId > 0
                    ? Route::_('index.php?option=com_menus&view=item&client_id=0&layout=edit&id=' . $menuId, false)
                    : '',
            ];
        }

        return $items;
    }

    private function extractMenuFormId(string $paramsJson, string $link): int
    {
        if ($link !== '') {
            $queryString = parse_url($link, PHP_URL_QUERY);

            if (is_string($queryString)) {
                parse_str($queryString, $queryParams);

                if (!empty($queryParams['id'])) {
                    return (int) $queryParams['id'];
                }
            }
        }

        if ($paramsJson === '') {
            return 0;
        }

        $registry = new Registry();
        $registry->loadString($paramsJson);
        $formId = CastHelper::toInt($registry->get('form_id', 0));

        if ($formId > 0) {
            return $formId;
        }

        $settings = $registry->get('settings');

        if (is_object($settings) && method_exists($settings, 'get')) {
            return (int) $settings->get('form_id', 0);
        }

        if (is_array($settings) && array_key_exists('form_id', $settings)) {
            return (int) $settings['form_id'];
        }

        if (is_object($settings) && isset($settings->form_id)) {
            return (int) $settings->form_id;
        }

        return CastHelper::toInt($registry->get('settings.form_id', 0));
    }
}
