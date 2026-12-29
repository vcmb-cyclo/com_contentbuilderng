<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2024-2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Site\Model;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel as BaseListModel;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ListLimitHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuListConfigurationHelper;
use CB\Component\Contentbuilderng\Site\Helper\PublishedRecordVisibilityHelper;
use CB\Component\Contentbuilderng\Site\Service\EmbeddedListFieldFilterService;
use CB\Component\Contentbuilderng\Site\Service\MenuDataFilterService;
use CB\Component\Contentbuilderng\Administrator\Service\FormSupportService;
use CB\Component\Contentbuilderng\Administrator\Service\RuntimeUtilityService;
use CB\Component\Contentbuilderng\Administrator\Service\ListSupportService;
use CB\Component\Contentbuilderng\Administrator\Service\TemplateRenderService;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;

class ListModel extends BaseListModel
{
    private readonly bool $embeddedValueOutput;
    private readonly ListSupportService $listSupportService;
    private readonly RuntimeUtilityService $runtimeUtilityService;
    private readonly TemplateRenderService $templateRenderService;

    protected int $_id = 0;

    /** @var array<\stdClass>|null */
    protected ?array $_data = null; // si tu veux être propre avec _data aussi

    protected bool $directStorageMode = false;

    protected int $directStorageId = 0;

    /**
     * Items total
     * @var integer
     */
    private $_total = null;

    /** @var bool */
    private $_menu_item = false;

    /** @var bool */
    private $frontend = true;

    /** @var array<int|string, list<string>> */
    private array $recordFilters = [];

    /** @var array<string, int|string> */
    private array $recordFilterOrder = [];

    /** @var bool|int */
    private $_show_page_heading = true;

    /** @var mixed */
    private $_page_class = '';

    /** @var string */
    private $_page_title = '';

    /** @var string */
    private $_page_heading = '';

    private AdministratorApplication|SiteApplication $app;

    /** @param array<string, mixed> $config */
    public function __construct(
        array $config = [],
        ?MVCFactoryInterface $factory = null
    )
    {
        $this->embeddedValueOutput = ($config['embedded_value_output'] ?? false) === true;
        parent::__construct($config, $factory);

        $container = $this->getComponent()->getContainer();
        $app = $container->get(CMSApplicationInterface::class);
        if (!$app instanceof AdministratorApplication && !$app instanceof SiteApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }
        $this->app = $app;
        $this->listSupportService = $container->get(ListSupportService::class);
        $this->runtimeUtilityService = new RuntimeUtilityService($app);
        $this->templateRenderService = $container->get(TemplateRenderService::class);

        $this->frontend = $app->isClient('site');
        $option = 'com_contentbuilderng';

        if ($this->frontend) {
            $wa = $app->getDocument()->getWebAssetManager();

            // Charge le manifeste joomla.asset.json du composant
            $wa->getRegistry()->addExtensionRegistryFile('com_contentbuilderng');

            // Utilise la feuille de style déclarée
            $wa->useStyle('com_contentbuilderng.system');
        }

        if ($app->getInput()->getInt('Itemid', 0)) {
            $this->_menu_item = true;
        }

        $id = $app->getInput()->getInt('id', 0);
        $this->directStorageId = max(0, $app->getInput()->getInt('storage_id', 0));

        if (!$id && $this->directStorageId === 0 && $this->frontend) {
            $menu = $app->getMenu();
            $item = $menu->getActive();

            if ($item) {
                $id = CastHelper::toInt(MenuParamHelper::getMenuParam($item->getParams(), 'form_id', 0));
            }
        }

        $this->setId($id);
        $this->directStorageMode = $this->_id <= 0 && $this->directStorageId > 0;

        if (!$this->_id && !$this->directStorageMode) {
            throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
        }

        $list = (array) $app->getInput()->get('list', [], 'array');
        $listOrdering = isset($list['ordering']) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', CastHelper::toString($list['ordering'])) : '';
        $listDirection = isset($list['direction']) ? self::normalizeSortDirection(CastHelper::toString($list['direction'])) : '';
        $listFullordering = isset($list['fullordering']) ? trim(CastHelper::toString($list['fullordering'])) : '';

        // Joomla native fullordering takes precedence when present.
        if ($listFullordering !== '' && $listOrdering === '') {
            $parts = preg_split('/\s+/', $listFullordering);
            $listOrdering = isset($parts[0]) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', (string) $parts[0]) : '';
            $listDirection = isset($parts[1]) ? self::normalizeSortDirection($parts[1]) : $listDirection;
        }

        $previousScreenKey = CastHelper::toString($app->getSession()->get($option . 'formsd_screen', ''));
        $currentScreenKey = $this->getCurrentListScreenKey();
        $screenSwitched = $previousScreenKey !== '' && $previousScreenKey !== $currentScreenKey;
        $filterLanguageStateKey = $this->getScopedListStateKey('filter_language');

        // Hard reset when moving from one CB list screen/menu to another.
        // This avoids bringing back prior filter/sort state that would mask
        // menu-specific settings such as hidden filters or initial limits.
        if ($screenSwitched) {
            $this->resetStateOnFormSwitch();
        }

        if (!$screenSwitched) {
            $filter_order     = CastHelper::toString($app->getUserState($option . 'formsd_filter_order', ''));
            $filter_order_Dir = self::normalizeSortDirection(CastHelper::toString($app->getUserState($option . 'formsd_filter_order_Dir', '')));
            $filter           = $app->getUserStateFromRequest($option . 'formsd_filter', 'filter', '', 'string');
            $filter_state     = $app->getUserStateFromRequest($option . 'formsd_filter_state', 'list_state_filter', 0, 'int');
            $filter_publish   = $app->getUserStateFromRequest($option . 'formsd_filter_publish', 'list_publish_filter', -1, 'int');
            $filter_language  = $app->getUserStateFromRequest($option . 'formsd_filter_language', 'list_language_filter', '', 'cmd');
        } else {
            $filter_order     = $listOrdering;
            $filter_order_Dir = $listDirection;
            $filter           = $app->getInput()->getString('filter', '');
            $filter_state     = $app->getInput()->getInt('list_state_filter', 0);
            $filter_publish   = $app->getInput()->getInt('list_publish_filter', -1);
            $filter_language  = $app->getInput()->getCmd('list_language_filter', '');
        }

        // Keep language filter state per FE screen (form/layout/menu item).
        // This avoids leaking language selection between different list screens.
        if ($app->getInput()->get('list_language_filter', null) === null) {
            $filter_language = CastHelper::toString($app->getUserState($filterLanguageStateKey, CastHelper::toString($filter_language)));
        }

        // Joomla 6 native list state takes precedence when present.
        if ($listOrdering !== '') {
            $filter_order = $listOrdering;
            $app->setUserState($option . 'formsd_filter_order', $filter_order);
        }
        if ($listDirection !== '') {
            $filter_order_Dir = $listDirection;
            $app->setUserState($option . 'formsd_filter_order_Dir', $filter_order_Dir);
        }

        // Keep list state keys aligned when switching views/forms.
        // Without this, a previous form filter can be restored on pagination.
        $app->setUserState($option . 'formsd_filter', CastHelper::toString($filter));
        $app->setUserState($option . 'formsd_filter_state', CastHelper::toInt($filter_state));
        $app->setUserState($option . 'formsd_filter_publish', CastHelper::toInt($filter_publish));
        $app->setUserState($option . 'formsd_filter_language', CastHelper::toString($filter_language));
        $app->setUserState($filterLanguageStateKey, CastHelper::toString($filter_language));
        $app->setUserState($option . 'formsd_filter_order', (string) $filter_order);
        $app->setUserState($option . 'formsd_filter_order_Dir', (string) $filter_order_Dir);

        $this->setState('formsd_filter_state', $filter_state);
        $this->setState('formsd_filter_publish', $filter_publish);
        $this->setState('formsd_filter_language', empty($filter_language) ? null : $filter_language);
        $this->setState('formsd_filter', $filter);
        $this->setState('formsd_filter_order', $filter_order);
        $this->setState('formsd_filter_order_Dir', $filter_order_Dir);

        if ($this->frontend && $app->getInput()->getInt('Itemid', 0)) {

            // try menu item
            $menu = $app->getMenu();
            $item = $menu->getActive();
            if (is_object($item)) {
                $resolvedMenuParams = $menu->getParams((int) $item->id);
                $rawShowPageHeading = $item->getParams()->get('show_page_heading', null);
                $menuShowPageHeading = $resolvedMenuParams?->get('show_page_heading', null);
                // Only the site application exposes merged page parameters.
                $resolvedShowPageHeading = method_exists($app, 'getParams')
                    ? $app->getParams()->get('show_page_heading', $menuShowPageHeading)
                    : $menuShowPageHeading;
                $this->_show_page_heading = MenuParamHelper::resolvePageHeadingToggle(
                    $app,
                    $rawShowPageHeading ?? '',
                    $resolvedShowPageHeading,
                    $this->_show_page_heading ? 1 : 0
                );
                if ($item->getParams()->get('page_title', null) !== null) {
                    $this->_page_title = CastHelper::toString($item->getParams()->get('page_title', null));
                }
                if ($item->getParams()->get('page_heading', null) !== null) {
                    $this->_page_heading = CastHelper::toString($item->getParams()->get('page_heading', null));
                }
                if ($item->getParams()->get('pageclass_sfx', null) !== null) {
                    $this->_page_class = $item->getParams()->get('pageclass_sfx', null);
                }
            }
        }

        $this->recordFilters = MenuDataFilterService::decode(
            $app->getInput()->get(MenuDataFilterService::INPUT_NAME, '', 'raw'),
            $this->runtimeUtilityService
        );

        $app->getSession()->set($option . 'formsd_id', $this->directStorageMode ? 0 : $this->_id);
        $app->getSession()->set($option . 'formsd_screen', $currentScreenKey);
    }

    private function getComponent(): ContentbuilderngComponent
    {
        $component = RuntimeContextHelper::getApplication()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    public function setId(int $id): void
    {
        // Set id and wipe data
        $this->_id      = $id;
        $this->_data    = null;
    }

    protected function isDirectStorageMode(): bool
    {
        return $this->directStorageMode && $this->directStorageId > 0;
    }

    protected function getDirectStorageId(): int
    {
        return $this->directStorageId;
    }

    /**
     * The sort direction is stored in the state and printed in the list form:
     * anything but asc/desc is dropped.
     */
    public static function normalizeSortDirection(string $direction): string
    {
        $direction = strtolower(trim($direction));

        return $direction === 'asc' || $direction === 'desc' ? $direction : '';
    }

    #[\Override]
    protected function populateState($ordering = null, $direction = null)
    {
        /** @var AdministratorApplication|SiteApplication $app */
        $app = $this->app;
        parent::populateState($ordering, $direction);

        $list = (array) $app->getInput()->get('list', [], 'array');
        $paginationStateKey = $this->getPaginationStateKeyPrefix();
        $limitKey = $paginationStateKey . '.limit';
        $startKey = $paginationStateKey . '.start';
        $configuredLimit = $this->getConfiguredListLimit();
        $explicitLimitRequest = MenuParamHelper::hasExplicitListLimitRequest($app);

        $limit = $explicitLimitRequest && array_key_exists('limit', $list)
            ? ListLimitHelper::normalizeRuntimeValue($list['limit'], $configuredLimit)
            : $configuredLimit;

        if ($explicitLimitRequest && array_key_exists('start', $list)) {
            $start = max(0, (int) $list['start']);
        } else {
            $start = 0;
        }

        $embeddedResultLimit = $this->getEmbeddedResultLimit();
        if ($embeddedResultLimit !== null && $start >= $embeddedResultLimit) {
            $start = 0;
        }

        // ✅ RESET page si on change un filtre (ou clique Search/Reset)
        if (
            !$this->embeddedValueOutput
            && (
                $app->getInput()->get('filter', null) !== null
                || $app->getInput()->get('list_state_filter', null) !== null
                || $app->getInput()->get('list_publish_filter', null) !== null
                || $app->getInput()->get('list_language_filter', null) !== null
                || $app->getInput()->getBool('filter_reset', false)
            )
        ) {
            $start = 0;
        }

        // Persist pagination state across bulk actions and redirects.
        $app->setUserState($limitKey, (int) $limit);
        $app->setUserState($startKey, (int) $start);

        $this->setState('list.limit', (int) $limit);
        $this->setState('list.start', (int) $start);
    }

    private function getConfiguredListLimit(): int
    {
        return MenuParamHelper::getConfiguredListLimit($this->app, $this->_id);
    }

    private function getEmbeddedResultLimit(): ?int
    {
        $input = $this->app->getInput();
        if (!EmbeddedListFieldFilterService::isEmbeddedRequest($input->getCmd('cblist_embed', ''))) {
            return null;
        }

        $limit = $input->getInt('cblist_limit', 0);

        return $limit >= 1 && $limit <= 5000 ? $limit : null;
    }

    /**
     * @param array<int, object> $items
     * @return array<int, object>
     */
    private function applyEmbeddedResultLimit(array $items): array
    {
        $limit = $this->getEmbeddedResultLimit();
        if ($limit === null) {
            return $items;
        }

        $this->_total = min((int) $this->_total, $limit);
        $remaining = max(0, $limit - CastHelper::toInt($this->getState('list.start')));

        return array_slice($items, 0, $remaining);
    }

    private function getPaginationStateKeyPrefix(): string
    {
        /** @var AdministratorApplication|SiteApplication $app */
        $app = $this->app;
        $option = 'com_contentbuilderng';

        $formId = (int) $this->_id;
        if ($this->isDirectStorageMode()) {
            $formId = (int) $this->directStorageId;
        }
        if ($formId < 1) {
            $formId = (int) $app->getInput()->getInt('id', 0);
        }

        if ($formId < 1 && $app->isClient('site')) {
            $menu = $app->getMenu()->getActive();
            if ($menu) {
                $formId = CastHelper::toInt(MenuParamHelper::getMenuParam($menu->getParams(), 'form_id', 0));
            }
        }

        $layout = (string) $app->getInput()->getCmd('layout', 'default');
        if ($layout === '') {
            $layout = 'default';
        }

        $itemId = (int) $app->getInput()->getInt('Itemid', 0);

        $scope = $this->isDirectStorageMode() ? ('storage.' . $formId) : (string) $formId;

        return $option . '.liststate.' . $scope . '.' . $layout . '.' . $itemId;
    }

    private function getCurrentListScreenKey(): string
    {
        /** @var AdministratorApplication|SiteApplication $app */
        $app = $this->app;

        $scope = $this->isDirectStorageMode()
            ? 'storage.' . (int) $this->directStorageId
            : 'form.' . (int) $this->_id;
        $layout = (string) $app->getInput()->getCmd('layout', 'default');
        $itemId = (int) $app->getInput()->getInt('Itemid', 0);

        return $scope . '.' . $layout . '.' . $itemId;
    }

    private function getMenuToggle(string $key, int $default = 0): int
    {
        return MenuParamHelper::resolveInputOrMenuToggle($this->app, $key, $default);
    }

    private function getScopedListStateKey(string $suffix): string
    {
        return $this->getPaginationStateKeyPrefix() . '.' . $suffix;
    }

    private function resetStateOnFormSwitch(): void
    {
        $app = $this->app;
        $session = $app->getSession();
        $option = 'com_contentbuilderng';
        $paginationStateKey = $this->getPaginationStateKeyPrefix();

        // Reset list state keys.
        $app->setUserState($option . 'formsd_filter', '');
        $app->setUserState($option . 'formsd_filter_state', 0);
        $app->setUserState($option . 'formsd_filter_publish', -1);
        $app->setUserState($option . 'formsd_filter_language', '');
        $app->setUserState($option . 'formsd_filter_order', '');
        $app->setUserState($option . 'formsd_filter_order_Dir', '');
        $app->setUserState($paginationStateKey . '.limit', 0);
        $app->setUserState($paginationStateKey . '.start', 0);

        // Reset current form external filter state.
        $session->remove('com_contentbuilderng.filter_signal.' . $this->_id);
        $session->remove('com_contentbuilderng.filter.' . $this->_id);
        $session->remove('com_contentbuilderng.calendar_filter_from.' . $this->_id);
        $session->remove('com_contentbuilderng.calendar_filter_to.' . $this->_id);
        $session->remove('com_contentbuilderng.filter_keywords.' . $this->_id);
        $session->remove('com_contentbuilderng.filter_article_categories.' . $this->_id);
    }

    /** @return \stdClass */
    protected function loadDirectStorageDefinition(): object
    {
        $storageId = $this->getDirectStorageId();
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('title'),
                $db->quoteName('bytable'),
                $db->quoteName('published'),
            ])
            ->from($db->quoteName('#__contentbuilderng_storages'))
            ->where($db->quoteName('id') . ' = ' . (int) $storageId);
        $query->setLimit(1);
        $db->setQuery($query);
        $storage = $db->loadObject();

        if (!$storage) {
            throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
        }

        $storage->form = FormSourceFactory::getForm('com_contentbuilderng', $storageId);
        if ((!$storage->form || !$storage->form->exists) && class_exists('CB\\Component\\Contentbuilderng\\Administrator\\types\\contentbuilderng_com_contentbuilderng')) {
            $storage->form = new \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng($storageId, false);
        }
        if (!$storage->form || !$storage->form->exists) {
            throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
        }

        if (method_exists($storage->form, 'synchRecords')) {
            $storage->form->synchRecords();
        }

        $fieldQuery = $db->getQuery(true)
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('title'),
            ])
            ->from($db->quoteName('#__contentbuilderng_storage_fields'))
            ->where($db->quoteName('storage_id') . ' = ' . (int) $storageId)
            ->where('COALESCE(' . $db->quoteName('published') . ', 1) = 1')
            ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC');
        $db->setQuery($fieldQuery);
        $storage->fieldRows = (array) $db->loadAssocList();

        return $storage;
    }

    /** @return \stdClass */
    protected function getDirectStorageListSubject(): object
    {
        $app = $this->app;
        $option = 'com_contentbuilderng';
        $storage = $this->loadDirectStorageDefinition();
        $ids = [];
        $labels = [];
        $orderTypes = [];

        foreach ($storage->fieldRows as $fieldRow) {
            $fieldId = (int) ($fieldRow['id'] ?? 0);
            if ($fieldId <= 0) {
                continue;
            }

            $ids[] = $fieldId;
            $labels[$fieldId] = (string) (($fieldRow['title'] ?? '') !== '' ? $fieldRow['title'] : ($fieldRow['name'] ?? $fieldId));
            $orderTypes['col' . $fieldId] = 'CHAR';
        }

        $data = (object) [
            'type' => 'com_contentbuilderng',
            'reference_id' => (int) $storage->id,
            'theme_plugin' => 'thoth',
            'show_filter' => 1,
            'show_records_per_page' => 1,
            'button_bar_sticky' => 0,
            'list_header_sticky' => 0,
            'show_preview_link' => 1,
            'show_page_heading' => $this->_show_page_heading,
            'page_class' => $this->_page_class,
            'name' => (string) ($storage->title ?: $storage->name),
            'slug' => (string) ($storage->title ?: $storage->name),
            'slug2' => '',
            'form_id' => 0,
            'direct_storage_mode' => 1,
            'direct_storage_id' => (int) $storage->id,
            'direct_storage_read_only' => (int) ($storage->bytable ?? 0) === 2 ? 1 : 0,
            'direct_storage_unpublished' => (int) ($storage->published ?? 0) === 0 ? 1 : 0,
            'labels' => $labels,
            'visible_cols' => $ids,
            'linkable_elements' => [],
            'show_id_column' => 1,
            'page_title' => (string) (($this->_page_title !== '' && $this->_show_page_heading) ? $this->_page_title : ($storage->title ?: $storage->name)),
            'intro_text' => '',
            'export_xls' => 0,
            'display_filter' => !empty($ids),
            'edit_button' => (int) ($storage->bytable ?? 0) === 2 ? 0 : 1,
            'new_button' => (int) ($storage->bytable ?? 0) === 2 ? 0 : 1,
            'select_column' => 0,
            'states' => [],
            'list_state' => 0,
            'list_state_bulk' => 0,
            'list_publish' => 0,
            'list_language' => 0,
            'list_article' => 0,
            'list_author' => 0,
            'list_last_modification' => 0,
            'list_rating' => 0,
            'rating_slots' => 0,
            'state_colors' => [],
            'state_titles' => [],
            'published_items' => [],
            'languages' => [],
            'lang_codes' => [],
            'title_field' => $ids[0] ?? 0,
            'preview_no_list_fields' => empty($ids),
            'own_only' => 0,
            'own_only_fe' => 0,
            'form' => $storage->form,
            'items' => [],
            'published_only' => 0,
            'show_all_languages_fe' => 1,
        ];

        $list = (array) $app->getInput()->get('list', [], 'array');
        $ordering = isset($list['ordering']) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', CastHelper::toString($list['ordering'])) : '';
        $direction = isset($list['direction']) ? self::normalizeSortDirection(CastHelper::toString($list['direction'])) : '';
        if ($ordering === '' && isset($list['fullordering'])) {
            $parts = preg_split('/\s+/', trim(CastHelper::toString($list['fullordering'])));
            $ordering = isset($parts[0]) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', (string) $parts[0]) : '';
            $direction = isset($parts[1]) ? self::normalizeSortDirection($parts[1]) : $direction;
        }
        if ($ordering === '') {
            $ordering = CastHelper::toString($this->getState('formsd_filter_order'));
        } else {
            $app->setUserState($option . 'formsd_filter_order', $ordering);
        }
        if ($direction === '') {
            $direction = $this->getState('formsd_filter_order_Dir')
                ? CastHelper::toString($this->getState('formsd_filter_order_Dir'))
                : 'asc';
        } else {
            $app->setUserState($option . 'formsd_filter_order_Dir', $direction);
        }
        if ($direction !== 'asc' && $direction !== 'desc') {
            $direction = 'asc';
        }
        if ($ordering !== '' && !isset($orderTypes[$ordering]) && $ordering !== 'colRecord') {
            $ordering = '';
        }

        $searchableElements = $ids;
        if ($ids !== []) {
            $data->items = $storage->form->getListRecords(
                $ids,
                $this->getState('formsd_filter'),
                $searchableElements,
                $this->getState('list.start'),
                $this->getState('list.limit'),
                $ordering,
                $orderTypes,
                $direction,
                0,
                false,
                -1,
                0,
                -1,
                -1,
                -1,
                -1,
                [],
                true,
                null,
                [],
                $data,
                -1
            );
            $this->_total = $storage->form->getListRecordsTotal($ids, $this->getState('formsd_filter'), $searchableElements);
            $data->items = $this->applyEmbeddedResultLimit((array) $data->items);
            $recordMeta = $this->listSupportService->getListRecordMeta($data->items, (int) $storage->id, (string) $data->type, $data->reference_id);
            $data->published_items = $recordMeta['published_items'];
            $data->cb_record_ids = $recordMeta['cb_record_ids'];
        } else {
            $data->items = [];
            $this->_total = 0;
        }

        return $data;
    }



    /*
     *
     * MAIN LIST AREA
     * 
     */



    /**
     * @return \Joomla\Database\QueryInterface The query
     */
    private function _buildQuery()
    {
        $app = $this->app;
        $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__contentbuilderng_forms'))
            ->where($db->quoteName('id') . ' = ' . (int) $this->_id);

        if (!$isAdminPreview) {
            $query->where($db->quoteName('published') . ' = 1');
        }

        return $query;
    }

    /**
     * Gets the currencies
     * @return \stdClass|null
     */
    function getData()
    {
        $app = $this->app;
        $option = 'com_contentbuilderng';

        if ($this->isDirectStorageMode()) {
            return $this->getDirectStorageListSubject();
        }

        // Lets load the data if it doesn't already exist
        if (empty($this->_data)) {
            $query = $this->_buildQuery();
            $this->_data = $this->_getList($query, 0, 1);

            if (!count($this->_data)) {
                throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
            }

            foreach ($this->_data as $data) {
                MenuListConfigurationHelper::applyDisplayActionOverrides($data, [
                    'export' => $app->getInput()->getCmd('cb_new_show_export', 'default'),
                    'print' => $app->getInput()->getCmd('cb_new_show_print', 'default'),
                    'rating' => $app->getInput()->getCmd('cb_new_show_rating', 'default'),
                ]);
                $data->items = [];
                $data->published_items = [];
                $data->states = [];
                $data->state_colors = [];
                $data->state_titles = [];
                $data->languages = [];
                $data->lang_codes = [];
                $data->labels = [];
                $data->visible_cols = [];
                $data->linkable_elements = [];
                $data->preview_no_list_fields = false;
                $data->invalid_list_setup = false;
                $data->list_header_sticky = (int) ($data->list_header_sticky ?? 0);
                $menuLimitSelector = (string) $app->getInput()->getCmd('cb_new_show_limit_selector', 'default');
                if ($menuLimitSelector === 'yes') {
                    $data->show_records_per_page = 1;
                } elseif ($menuLimitSelector === 'no') {
                    $data->show_records_per_page = 0;
                }
                $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();

                if (!$isAdminPreview) {
                    if (!$this->frontend) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
                    }
                }

                // filter by category if requested by menu item
                if ($app->getInput()->getInt('cb_category_menu_filter', 0) === 1) {
                    if ($app->getInput()->getInt('cb_category_id', -1) > -2) {
                        $this->setState('article_category_filter', $app->getInput()->getInt('cb_category_id', -1));
                    } else {
                        $this->setState('article_category_filter', $data->default_category);
                    }
                }

                $data->show_page_heading = $this->_show_page_heading;
                $data->page_class = $this->_page_class;
                $data->form_id = $this->_id;
                if ($data->type && $data->reference_id) {
                    $data->form = FormSourceFactory::getForm($data->type, $data->reference_id);
                    if (!$data->form?->exists) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
                    }
                    $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
                    $data->preview_no_list_fields = false;
                    if ($isAdminPreview && method_exists($data->form, 'synchRecords')) {
                        $data->form->synchRecords((int) $this->_id);
                    }
                    $prefixInTitle = $this->getMenuToggle('cb_prefix_in_title', (int) ($data->cb_prefix_in_title ?? 0));
                    $filterInTitle = $this->getMenuToggle('cb_filter_in_title', (int) ($data->cb_filter_in_title ?? 0));
                    $baseTitle = '';
                    if ($this->_show_page_heading && $this->_page_title !== '') {
                        $baseTitle = (string) $this->_page_title;
                    } elseif ($this->_menu_item) {
                        $baseTitle = (string) $app->getDocument()->getTitle();
                    } else {
                        $baseTitle = (string) $data->form->getPageTitle();
                    }

                    $viewTitle = $data->use_view_name_as_title ? (string) $data->name : $baseTitle;
                    $data->page_title = $viewTitle;
                    if ($prefixInTitle === 1 && $data->use_view_name_as_title && $baseTitle !== '') {
                        $data->page_title = trim($viewTitle . ' - ' . $baseTitle);
                    }

                    // enables the record randomizer
                    $now = (new Date());
                    $data->rand_update = intval($data->rand_update);
                    if ($data->rand_update < 1) {
                        $data->rand_update = 86400;
                    }
                    $___now = $now->toSql();

                    if (
                        $data->initial_sort_order == 'Rand' &&
                        (empty($data->rand_date_update) || $now->toUnix() - strtotime($data->rand_date_update) >= $data->rand_update)
                    ) {
                        $db = $this->getDatabase();
                        $randQuery = $db->getQuery(true)
                            ->update($db->quoteName('#__contentbuilderng_records'))
                            ->set($db->quoteName('rand_date') . " = " . $db->quote($___now) . " + interval rand()*10000 day")
                            ->where($db->quoteName('type') . ' = ' . $db->quote($data->type))
                            ->where($db->quoteName('reference_id') . ' = ' . $db->quote($data->reference_id));
                        $db->setQuery($randQuery);
                        $db->execute();
                        $randDateQuery = $db->getQuery(true)
                            ->update($db->quoteName('#__contentbuilderng_forms'))
                            ->set($db->quoteName('rand_date_update') . ' = ' . $db->quote($___now));
                        $db->setQuery($randDateQuery);
                        $db->execute();
                    }

                    $data->labels = $data->form->getElementLabels();

                    if ($app->getInput()->getBool('filter_reset', false)) {

                        $app->getSession()->remove('com_contentbuilderng.filter_signal.' . $this->_id);
                        $app->getSession()->remove('com_contentbuilderng.filter.' . $this->_id);
                        $app->getSession()->remove('com_contentbuilderng.calendar_filter_from.' . $this->_id);
                        $app->getSession()->remove('com_contentbuilderng.calendar_filter_to.' . $this->_id);
                        $app->getSession()->remove('com_contentbuilderng.filter_keywords.' . $this->_id);
                        $app->getSession()->remove('com_contentbuilderng.filter_article_categories.' . $this->_id);
                    } else if (
                        (
                            $app->getSession()->get('com_contentbuilderng.filter_signal.' . $this->_id, false)
                            ||
                            $app->getInput()->getBool('contentbuilderng_filter_signal', false)
                        )
                        && $data->allow_external_filter
                    ) {

                        $orders = array();
                        $filters = array();
                        $filters_from = array();
                        $filters_to = array();

                        // renew on request
                        if ($app->getInput()->getBool('contentbuilderng_filter_signal', false)) {

                            if ($app->getInput()->getString('cbListFilterKeywords', '')) {
                                $this->setState('formsd_filter', $app->getInput()->getString('cbListFilterKeywords', ''));
                            }

                            if ($app->getInput()->get('cbListFilterArticleCategories', -1, 'string') > -1) {
                                $this->setState('article_category_filter', $app->getInput()->getInt('cbListFilterArticleCategories', -1));
                            }

                            $filters = (array) $app->getInput()->post->get('cb_filter', [], 'array');

                            if (array_filter($filters, is_scalar(...)) !== $filters) {
                                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_API_ERROR_INVALID_REQUEST'), 400);
                            }

                            $filters_from = $app->getInput()->post->get('cbListFilterCalendarFrom', [], 'array');
                            $filters_to = $app->getInput()->post->get('cbListFilterCalendarTo', [], 'array');

                            $app->getSession()->set('com_contentbuilderng.filter_signal.' . $this->_id, true);
                            $app->getSession()->set('com_contentbuilderng.filter.' . $this->_id, $filters);
                            $app->getSession()->set('com_contentbuilderng.filter_keywords.' . $this->_id, $app->getInput()->getString('cbListFilterKeywords', ''));
                            $app->getSession()->set('com_contentbuilderng.filter_article_categories.' . $this->_id, $app->getInput()->getInt('cbListFilterArticleCategories', -1));
                            $app->getSession()->set('com_contentbuilderng.calendar_filter_from.' . $this->_id, $filters_from);
                            $app->getSession()->set('com_contentbuilderng.calendar_filter_to.' . $this->_id, $filters_to);

                            // else pick from session
                        } else if ($app->getSession()->get('com_contentbuilderng.filter_signal.' . $this->_id, false)) {

                            $filters = (array) $app->getSession()->get('com_contentbuilderng.filter.' . $this->_id, array());
                            $filters_from = $app->getSession()->get('com_contentbuilderng.calendar_filter_from.' . $this->_id, array());
                            $filters_to = $app->getSession()->get('com_contentbuilderng.calendar_filter_to.' . $this->_id, array());
                            $filter_keywords = $app->getSession()->get('com_contentbuilderng.filter_keywords.' . $this->_id, '');
                            $filter_cats = $app->getSession()->get('com_contentbuilderng.filter_article_categories.' . $this->_id, -1);

                            if ($filter_keywords != '') {
                                $this->setState('formsd_filter', $filter_keywords);
                            }

                            if ($filter_cats != -1) {
                                $this->setState('article_category_filter', $filter_cats);
                            }
                        }

                        $new_filters = array();
                        $i = 1;
                        foreach ($filters as $filter_key => $filter) {
                            $filter = CastHelper::toString($filter);
                            if ($filter !== '') {
                                $orders[$filter_key] = $i;
                                $new_filters[$filter_key] = explode('|', $filter);
                            }
                            $i++;
                        }

                        foreach ($new_filters as $filterKey => $filterTerms) {
                            $this->recordFilters[$filterKey] = $filterTerms;
                        }

                        foreach ($orders as $filterKey => $orderValue) {
                            $this->recordFilterOrder[$filterKey] = $orderValue;
                        }
                    }

                    $ordered_extra_title = '';
                    foreach ($this->recordFilterOrder as $order_key => $order) {
                        if (isset($this->recordFilters[$order_key])) {
                            // range test
                            $is_range = strstr(strtolower(implode(',', $this->recordFilters[$order_key])), '@range') !== false;
                            $is_match = strstr(strtolower(implode(',', $this->recordFilters[$order_key])), '@match') !== false;
                            if ($is_range) {
                                $ex = explode('/', implode(', ', $this->recordFilters[$order_key]));
                                if (count($ex) == 3) {
                                    $ex2 = explode('to', trim($ex[2]));
                                    $out = '';
                                    $val = $ex2[0];
                                    $val2 = '';
                                    if (isset($ex2[1])) {
                                        $val2 = $ex2[1];
                                    }
                                    if (strtolower(trim($ex[1])) == 'date') {
                                        $val = CastHelper::toString(HTMLHelper::_('date', $ex2[0], Text::_('DATE_FORMAT_LC5')));
                                        if (isset($ex2[1])) {
                                            $val2 = CastHelper::toString(HTMLHelper::_('date', $ex2[1], Text::_('DATE_FORMAT_LC5')));
                                        }
                                    }
                                    if (count($ex2) == 2) {
                                        $out = (trim($ex2[0]) ? Text::_('COM_CONTENTBUILDERNG_FROM') . ' ' . trim($val) : '') . ' ' . Text::_('COM_CONTENTBUILDERNG_TO') . ' ' . trim($val2);
                                    } else if (count($ex2) > 0) {
                                        $out = Text::_('COM_CONTENTBUILDERNG_FROM2') . ' ' . trim($val);
                                    }
                                    if ($out) {
                                        $this->recordFilters[$order_key] = $ex;
                                        $ordered_extra_title .= ' &raquo; ' . htmlspecialchars(CastHelper::toString($data->labels[$order_key]), ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars($out, ENT_QUOTES, 'UTF-8');
                                    }
                                }
                            } else if ($is_match) {
                                $ex = explode('/', implode(', ', $this->recordFilters[$order_key]));
                                if (count($ex) == 2) {
                                    $ex2 = explode(';', trim($ex[1]));
                                    $out = '';
                                    $size = count($ex2);
                                    $i = 0;
                                    foreach ($ex2 as $val) {
                                        if ($i + 1 < $size) {
                                            $out .= trim($val) . ' ' . Text::_('COM_CONTENTBUILDERNG_AND') . ' ';
                                        } else {
                                            $out .= trim($val);
                                        }
                                        $i++;
                                    }
                                    if ($out) {
                                        $this->recordFilters[$order_key] = $ex;
                                        $ordered_extra_title .= ' &raquo; ' . htmlspecialchars(CastHelper::toString($data->labels[$order_key]), ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars($out, ENT_QUOTES, 'UTF-8');
                                    }
                                }
                            } else {
                                $ordered_extra_title .= ' &raquo; ' . htmlspecialchars(CastHelper::toString($data->labels[$order_key]), ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars(implode(', ', $this->recordFilters[$order_key]), ENT_QUOTES, 'UTF-8');
                            }
                        }
                    }

                    $data->slug = $data->page_title;
                    $data->slug2 = '';

                    // "buddy quaid hack", should be an option in future versions

                    $custom_page_heading = '';

                    if (!$app->isClient('administrator')) {
                        $prefixTitle = (string) $data->page_title;
                        $menuTitle = '';

                        if ($this->_show_page_heading && $this->_page_heading != '') {
                            $menuTitle = (string) $this->_page_heading;
                        } elseif ($this->_show_page_heading && $this->_page_title != '') {
                            $menuTitle = (string) $this->_page_title;
                        } elseif ($this->_page_title != '') {
                            $menuTitle = (string) $this->_page_title;
                        }

                        if ($prefixInTitle === 1) {
                            if ($prefixTitle !== '' && $menuTitle !== '') {
                                $data->page_title = trim($prefixTitle . ' ' . $menuTitle);
                            } else {
                                $data->page_title = $prefixTitle !== '' ? $prefixTitle : $menuTitle;
                            }
                        } else {
                            $data->page_title = $menuTitle !== '' ? $menuTitle : $prefixTitle;
                        }

                        if ($filterInTitle === 1 && $ordered_extra_title !== '') {
                            $normalizedExtraTitle = ltrim(preg_replace('/^(?:\s*&raquo;\s*)+/', '', $ordered_extra_title) ?? '', ' ');
                            $normalizedExtraTitle = preg_replace('/\s*:\s*/', ' : ', $normalizedExtraTitle) ?? $normalizedExtraTitle;
                            $data->slug2 = str_replace(' &raquo; ', '', $ordered_extra_title);
                            $data->page_title .= ($data->page_title !== '' ? ' ' : '') . $normalizedExtraTitle;
                        }
                    }

                    $ids = array();
                    foreach ($data->labels as $reference_id => $label) {
                        $ids[] = $this->getDatabase()->quote($reference_id);
                    }
                    $newMenuCustomColumns = $app->getInput()->getInt('cb_new_list_menu', 0) === 1;
                    if ($newMenuCustomColumns) {
                        $ids = array_map(
                            [$this->getDatabase(), 'quote'],
                            $this->getMenuElements(
                                (string) $app->getInput()->getString('cblist_fields', ''),
                                'list_include',
                                (string) $app->getInput()->getString('cb_menu_published_fields', '')
                            )
                        );
                    }
                    $menuSearchVisibility = (string) $app->getInput()->getCmd('cb_new_show_search', 'default');
                    if ($menuSearchVisibility === 'yes') {
                        $data->show_filter = 1;
                    } elseif ($menuSearchVisibility === 'no') {
                        $data->show_filter = 0;
                    }

                    $searchable_elements = $newMenuCustomColumns
                        ? $this->getMenuElements(
                            (string) $app->getInput()->getString('cb_menu_search_fields', ''),
                            'search_include',
                            (string) $app->getInput()->getString('cb_menu_published_fields', '')
                        )
                        : MenuListConfigurationHelper::filterSearchableElements(
                            $this->listSupportService->getListSearchableElements($this->_id),
                            (string) $app->getInput()->getString('cb_menu_search_fields', '')
                        );
                    $data->display_filter = count($searchable_elements) && $data->show_filter;
                    $data->linkable_elements = $newMenuCustomColumns
                        ? $this->getMenuElements(
                            (string) $app->getInput()->getString('cb_menu_link_fields', ''),
                            'linkable',
                            (string) $app->getInput()->getString('cb_menu_published_fields', '')
                        )
                        : $this->listSupportService->getListLinkableElements($this->_id);
                    $data->labels = array();
                    $order_types = array();
                    if (count($ids)) {
                        $db = $this->getDatabase();
                        $elemQuery = $db->getQuery(true)
                            ->select('DISTINCT ' . implode(', ', [
                                $db->quoteName('id'),
                                $db->quoteName('label'),
                                $db->quoteName('reference_id'),
                                $db->quoteName('order_type'),
                            ]))
                            ->from($db->quoteName('#__contentbuilderng_elements'))
                            ->where($db->quoteName('form_id') . ' = ' . (int) $this->_id)
                            ->where($db->quoteName('reference_id') . ' IN (' . implode(',', $ids) . ')')
                            ->where($db->quoteName('published') . ' = 1')
                            ->order($db->quoteName('ordering'));
                        if (!$newMenuCustomColumns && !$this->embeddedValueOutput) {
                            $elemQuery->where($db->quoteName('list_include') . ' = 1');
                        }
                        $db->setQuery($elemQuery);
                        $rows = $db->loadAssocList();
                        $ids = array();
                        foreach ($rows as $row) {
                            // cleaned up, in desired order
                            $data->labels[(string) $row['reference_id']] = $row['label'];
                            $ids[] = $row['reference_id'];
                            $order_types['col' . $row['reference_id']] = $row['order_type'];
                        }

                        if ($isAdminPreview && !count($rows)) {
                            $data->preview_no_list_fields = true;
                        }
                    }
                    // Allow sorting on the published state column.
                    $order_types['colPublished'] = 'UNSIGNED';
                    // Allow sorting on the list state title column.
                    $order_types['colState'] = 'CHAR';
                    // Allow sorting on the language code column.
                    $order_types['colLanguage'] = 'CHAR';

                    if ($newMenuCustomColumns) {
                        $order_types += MenuListConfigurationHelper::getMenuSortTypes(
                            $this->getDatabase(),
                            (int) $this->_id,
                            (string) $app->getInput()->getString('cb_menu_published_fields', '')
                        );
                    }
                    $act_as_registration = array();

                    if (
                        $data->act_as_registration &&
                        $data->registration_username_field &&
                        $data->registration_name_field &&
                        $data->registration_email_field &&
                        $data->registration_email_repeat_field &&
                        $data->registration_password_field &&
                        $data->registration_password_repeat_field
                    ) {
                        $act_as_registration[$data->registration_username_field] = 'registration_username_field';
                        $act_as_registration[$data->registration_name_field] = 'registration_name_field';
                        $act_as_registration[$data->registration_email_field] = 'registration_email_field';
                    }

                    // Derive ordering directly from the request to stay Joomla 6-native.
                    $list = (array) $app->getInput()->get('list', [], 'array');
                    $ordering = isset($list['ordering']) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', CastHelper::toString($list['ordering'])) : '';
                    $direction = isset($list['direction']) ? self::normalizeSortDirection(CastHelper::toString($list['direction'])) : '';
                    if ($ordering === '' && isset($list['fullordering'])) {
                        $parts = preg_split('/\s+/', trim(CastHelper::toString($list['fullordering'])));
                        $ordering = isset($parts[0]) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', (string) $parts[0]) : '';
                        $direction = isset($parts[1]) ? self::normalizeSortDirection($parts[1]) : $direction;
                    }
                    if ($ordering === '') {
                        $ordering = CastHelper::toString($this->getState('formsd_filter_order'));
                    } else {
                        $app->setUserState($option . 'formsd_filter_order', $ordering);
                    }
                    if ($direction === '') {
                        $direction = $this->getState('formsd_filter_order_Dir')
                            ? CastHelper::toString($this->getState('formsd_filter_order_Dir'))
                            : $data->initial_order_dir;
                    } else {
                        $app->setUserState($option . 'formsd_filter_order_Dir', $direction);
                    }
                    if ($direction !== 'asc' && $direction !== 'desc') {
                        $direction = 'asc';
                    }
                    $embeddedSort = '';
                    $embeddedDirection = '';
                    $isEmbeddedList = EmbeddedListFieldFilterService::isEmbeddedRequest($app->getInput()->getCmd('cblist_embed', ''));
                    if ($isEmbeddedList) {
                        $embeddedSort = trim((string) $app->getInput()->getString('cblist_sort', ''));
                        // getCmd() strips '|', which would collapse the
                        // per-column directions of a multi-column sort into a
                        // single meaningless token ("asc|desc" -> "ascdesc").
                        $embeddedDirection = strtolower(trim((string) $app->getInput()->getString('cblist_dir', 'asc')));
                    }

                    // Guard against ordering by a column that is not part of the SELECT.
                    $knownOrderKeys = ['colRecord', 'colState', 'colPublished', 'colLanguage', 'colRating', 'colArticleId', 'colAuthor'];
                    if ($ordering !== '' && !isset($order_types[$ordering]) && !in_array($ordering, $knownOrderKeys, true)) {
                        $ordering = '';
                    }
                    // Presence is not intent: the pagination links serialise
                    // list[ordering] even when no column sort is active, and
                    // isset() is true for that empty string. Testing isset()
                    // here discarded the {CBList sort="..."} order on every
                    // page change, so only a non-empty value counts as the
                    // visitor having chosen a column to sort on.
                    $requestedOrdering = is_array($list['ordering'] ?? null)
                        ? ''
                        : trim(CastHelper::toString($list['ordering'] ?? ''));
                    $requestedFullordering = is_array($list['fullordering'] ?? null)
                        ? ''
                        : trim(CastHelper::toString($list['fullordering'] ?? ''));
                    if ($isEmbeddedList && $embeddedSort !== '' && $requestedOrdering === '' && $requestedFullordering === '') {
                        try {
                            $elementNames = is_object($data->form) && method_exists($data->form, 'getElementNames')
                                ? (array) $data->form->getElementNames()
                                : [];
                            $sortColumns = [];
                            $unknownSortFields = [];
                            foreach (EmbeddedListFieldFilterService::parseSelectors($embeddedSort) as $selector) {
                                if (strcasecmp($selector, 'ID') === 0) {
                                    $sortColumns[] = 'Record';
                                    continue;
                                }
                                $match = EmbeddedListFieldFilterService::matchSelectors(
                                    $newMenuCustomColumns
                                        ? array_map(static fn(string $key): string => substr($key, 3), array_keys($order_types))
                                        : array_keys($data->labels),
                                    $elementNames,
                                    $selector
                                );
                                if ($match['unknown'] !== [] || $match['columns'] === []) {
                                    $unknownSortFields[] = $selector;
                                    continue;
                                }
                                $sortColumns[] = (string) $match['columns'][0];
                            }

                            if ($unknownSortFields !== []) {
                                foreach ($unknownSortFields as $unknownSortField) {
                                    $data->embedded_list_validation_errors[] = [
                                        'parameter' => 'sort',
                                        'value' => $unknownSortField,
                                    ];
                                }
                            } else {
                                $sortDirections = explode('|', $embeddedDirection);
                                $sortOrdering = [];
                                $sortDirectionValues = [];
                                foreach ($sortColumns as $index => $sortColumn) {
                                    $sortDirection = strtolower(trim((string) ($sortDirections[$index] ?? '')));
                                    $sortOrdering[] = 'col' . $sortColumn;
                                    $sortDirectionValues[] = $sortDirection === 'desc' ? 'desc' : 'asc';
                                }
                                $ordering = implode('|', $sortOrdering);
                                $direction = implode('|', $sortDirectionValues);
                            }
                        } catch (\InvalidArgumentException) {
                            $data->embedded_list_validation_errors[] = [
                                'parameter' => 'sort',
                                'value' => $embeddedSort,
                            ];
                        }
                    }

                    $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
                    $publishedOnly = PublishedRecordVisibilityHelper::shouldRestrictToPublishedOnly($data, $isAdminPreview);
                    $ownerFilterUserId = $isAdminPreview
                        ? -1
                        : ($this->frontend
                            ? ($data->own_only_fe ? (int) ($app->getIdentity()->id ?? 0) : -1)
                            : ($data->own_only ? (int) ($app->getIdentity()->id ?? 0) : -1));
                    $showAllLanguages = $isAdminPreview ? true : ($this->frontend ? $data->show_all_languages_fe : true);

                    $initialSortOrder = (isset($data->initial_sort_order) && (string) $data->initial_sort_order !== '' && (string) $data->initial_sort_order !== '-1' && ctype_digit((string) $data->initial_sort_order))
                        ? 'col' . $data->initial_sort_order
                        : -1;
                    $initialSortOrder2 = (isset($data->initial_sort_order2) && (string) $data->initial_sort_order2 !== '' && (string) $data->initial_sort_order2 !== '-1' && ctype_digit((string) $data->initial_sort_order2))
                        ? ((string) $data->initial_sort_order2 === '0' ? 'colRecord' : 'col' . $data->initial_sort_order2)
                        : -1;
                    $initialSortOrder3 = (isset($data->initial_sort_order3) && (string) $data->initial_sort_order3 !== '' && (string) $data->initial_sort_order3 !== '-1' && ctype_digit((string) $data->initial_sort_order3))
                        ? ((string) $data->initial_sort_order3 === '0' ? 'colRecord' : 'col' . $data->initial_sort_order3)
                        : -1;

                    $filterLanguage = $this->getState('formsd_filter_language');
                    $data->items = $data->form->getListRecords(
                        $ids,
                        CastHelper::toString($this->getState('formsd_filter')),
                        $searchable_elements,
                        CastHelper::toInt($this->getState('list.start')),
                        CastHelper::toInt($this->getState('list.limit')),
                        (string) $ordering,
                        $order_types,
                        $direction,
                        0,
                        $publishedOnly,
                        $ownerFilterUserId,
                        CastHelper::toInt($this->getState('formsd_filter_state')),
                        CastHelper::toInt($this->getState('formsd_filter_publish')),
                        $initialSortOrder,
                        $initialSortOrder2,
                        $initialSortOrder3,
                        $this->recordFilters,
                        $showAllLanguages,
                        $filterLanguage === null ? null : CastHelper::toString($filterLanguage),
                        $act_as_registration,
                        $data,
                        CastHelper::toInt($this->getState('article_category_filter', -1))
                    );

                    if ($data->items === null) {
                        $app->setUserState($option . 'formsd_filter_order', '');
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_STALE_LIST_SETUP_RELOAD'), 500);
                    }
                    $data->items = $this->templateRenderService->applyItemWrappers($this->_id, $data->items, $data);
                    $this->_total = $data->form->getListRecordsTotal($ids, $this->getState('formsd_filter'), $searchable_elements);
                    /** @var array<int, object> $limitedItems */
                    $limitedItems = (array) $data->items;
                    $data->items = $this->applyEmbeddedResultLimit($limitedItems);
                    $data->visible_cols = $ids;

                    $data->states = array();
                    $data->state_colors = array();
                    $data->state_titles = array();
                    $data->published_items = array();
                    $data->states = $this->listSupportService->getListStates($this->_id);
                    $recordMeta = $this->listSupportService->getListRecordMeta($data->items, $this->_id, (string) $data->type, $data->reference_id);
                    $data->cb_record_ids = $recordMeta['cb_record_ids'];
                    if ($data->list_state) {
                        $data->state_colors = $recordMeta['state_colors'];
                        $data->state_titles = $recordMeta['state_titles'];
                    }
                    if ($data->list_publish) {
                        $data->published_items = $recordMeta['published_items'];
                    }
                    $data->lang_codes = array();
                    if ($data->list_language) {
                        $data->lang_codes = $recordMeta['lang_codes'];
                    }
                    $data->languages = $this->getComponent()
                        ->getContainer()
                        ->get(FormSupportService::class)
                        ->getLanguageCodes();

                    // Search for the {readmore} tag and split the text up accordingly.
                    $pattern = '#<hr\s+id=("|\')system-readmore("|\')\s*\/*>#i';
                    $data->intro_text = (string) ($data->intro_text ?? '');
                    $tagPos = preg_match($pattern, $data->intro_text);

                    $fulltext = '';

                    if ($tagPos == 0) {
                        $introtext = $data->intro_text;
                    } else {
                        list($introtext, $fulltext) = preg_split($pattern, $data->intro_text, 2) ?: [$data->intro_text, ''];
                    }

                    $data->intro_text = $introtext . ($fulltext ? '<br/><br/>' . $fulltext : '');

                    // Plugin call
                    $limitstart = CastHelper::toInt($this->getState('list.start'));
                    $start      = $app->getInput()->getInt('start', 0);
                    $table = new \Joomla\CMS\Table\Content($this->getDatabase());
                    $registry = new Registry;
                    $registry->loadString($table->attribs ?? '');
                    PluginHelper::importPlugin('content');
                    $table->text = $data->intro_text;
                    $table->text .= "<!-- workaround for J! pagebreak bug: class=\"system-pagebreak\" -->\n";

                    $dispatcher = $app->getDispatcher();
                    $dispatcher->dispatch('onContentPrepare', new ContentPrepareEvent('onContentPrepare', array('com_content.article', &$table, &$registry, $limitstart ? $limitstart : $start)));

                    $data->intro_text = $table->text;

                    if (
                        $app->isClient('administrator')
                        && strpos($data->intro_text, '[[hide-admin-title]]') !== false
                    ) {

                        $data->page_title = '';
                    }
                } else {
                    $data->invalid_list_setup = true;
                    $data->preview_no_list_fields = true;
                    $this->_total = 0;
                }

                return $data;
            }
        }
        return null;
    }

    #[\Override]
    public function getItems()
    {
        $data = $this->getData();

        if (is_array($data)) {
            return $data['items'] ?? [];
        }

        return $data->items ?? [];
    }

    #[\Override]
    public function getTotal()
    {
        // soit tu fais calculer $_total dans getData() comme actuellement
        $this->getData();
        return (int) $this->_total;
    }

    #[\Override]
    public function getPagination()
    {
        return parent::getPagination();
    }

    /** @return list<int> */
    private function getMenuElements(string $rawReferences, string $capability, string $rawPublishedReferences = ''): array
    {
        if (!in_array($capability, ['list_include', 'search_include', 'linkable'], true)) {
            return [];
        }

        $references = array_values(array_filter(
            EmbeddedListFieldFilterService::parseSelectors($rawReferences),
            static fn(string $reference): bool => ctype_digit($reference)
        ));
        if ($rawPublishedReferences !== '') {
            $publishedByMenu = array_fill_keys(array_filter(
                EmbeddedListFieldFilterService::parseSelectors($rawPublishedReferences),
                static fn(string $reference): bool => ctype_digit($reference)
            ), true);
            $references = array_values(array_filter(
                $references,
                static fn(string $reference): bool => isset($publishedByMenu[$reference])
            ));
        }
        if ($references === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('reference_id'))
            ->from($db->quoteName('#__contentbuilderng_elements'))
            ->where($db->quoteName('form_id') . ' = ' . (int) $this->_id)
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName($capability) . ' = 1')
            ->whereIn($db->quoteName('reference_id'), array_map('intval', $references));
        $db->setQuery($query);
        $published = array_fill_keys(array_map('strval', (array) $db->loadColumn()), true);

        return array_values(array_map(
            'intval',
            array_filter($references, static fn(string $reference): bool => isset($published[$reference]))
        ));
    }

}
