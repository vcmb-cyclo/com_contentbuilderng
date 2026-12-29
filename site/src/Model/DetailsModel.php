<?php

/**
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Site\Model;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;
use CB\Component\Contentbuilderng\Administrator\Service\ListSupportService;
use CB\Component\Contentbuilderng\Administrator\Service\RuntimeUtilityService;
use CB\Component\Contentbuilderng\Administrator\Service\TemplateRenderService;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuListConfigurationHelper;
use CB\Component\Contentbuilderng\Site\Helper\PublishedRecordVisibilityHelper;
use CB\Component\Contentbuilderng\Site\Service\MenuDataFilterService;
class DetailsModel extends ListModel
{
    /** @var int */
    protected $_id;
    /** @var mixed */
    protected $_data;

    private function getComponent(): ContentbuilderngComponent
    {
        $component = RuntimeContextHelper::getApplication()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    private readonly TemplateRenderService $templateRenderService;
    private readonly RuntimeUtilityService $runtimeUtilityService;
    private readonly ListSupportService $listSupportService;
    /** @var int|string */
    private $_record_id = 0;

    /** @var bool */
    private $frontend = false;

    /** @var bool */
    private $_show_back_button = true;

    /** @var bool */
    private $_menu_item = false;

    /** @var bool|int */
    private $_show_page_heading = true;

    /** @var array<int|string, list<string>> */
    private array $recordFilters = [];

    /** @var array<string, int|string> */
    private array $recordFilterOrder = [];

    /** @var mixed */
    private $_latest = false;

    /** @var string */
    private $_page_title = '';

    private SiteApplication $app;
    private int $directStorageId = 0;

    /** @param array<string, mixed> $config */
    public function __construct(
        array $config = [],
        ?MVCFactoryInterface $factory = null
    ) {
        // IMPORTANT : on transmet factory/app/input à ListModel
        parent::__construct($config, $factory);

        $container = $this->getComponent()->getContainer();
        $app = $container->get(CMSApplicationInterface::class);
        if (!$app instanceof SiteApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }
        $this->app = $app;
        $this->runtimeUtilityService = new RuntimeUtilityService($app);
        $this->templateRenderService = $container->get(TemplateRenderService::class);
        $this->listSupportService = $container->get(ListSupportService::class);
        $option = 'com_contentbuilderng';
        $this->frontend = $app->isClient('site');
        $this->directStorageId = max(0, $app->getInput()->getInt('storage_id', 0));

        // ATTTENTION: ALSO DEFINED IN DETAILS CONTROLLER!
        if ($this->frontend && $app->getInput()->getInt('Itemid', 0)) {
            $menu = $app->getMenu();
            $item = $menu->getActive();
            if (is_object($item) && ($item->query['option'] ?? '') === $option) {
                $this->_menu_item = true;
                $params = $item->getParams();
                $this->_show_back_button = MenuParamHelper::getResolvedMenuToggle(
                    $params,
                    'cb_show_details_back_button',
                    1
                ) === 1;
                $menuRecordId = MenuParamHelper::getMenuParam($params, 'record_id', null);

                if ($menuRecordId !== null) {
                    $app->getInput()->set('record_id', $menuRecordId);
                }

                if (MenuParamHelper::getMenuParam($params, 'cb_latest', null) !== null) {
                    $this->_latest = MenuParamHelper::getMenuParam($params, 'cb_latest', null);
                }
                $resolvedMenuParams = $menu->getParams((int) $item->id);
                if ($item->getParams()->get('show_page_heading', null) !== null) {
                    $this->_show_page_heading = MenuParamHelper::resolvePageHeadingToggle(
                        $this->app,
                        $item->getParams()->get('show_page_heading', null),
                        $resolvedMenuParams?->get('show_page_heading', null),
                        $this->_show_page_heading ? 1 : 0
                    );
                }
                if ($item->getParams()->get('page_title', null) !== null) {
                    $this->_page_title = CastHelper::toString($item->getParams()->get('page_title', null));
                }
            }
        }

        $this->recordFilters = MenuDataFilterService::decode(
            $app->getInput()->get(MenuDataFilterService::INPUT_NAME, '', 'raw'),
            $this->runtimeUtilityService
        );
        $this->setIds($app->getInput()->getInt('id', 0), $app->getInput()->getCmd('record_id', ''));
    }

    /*
     * MAIN DETAILS AREA
     */

    public function setIds(int $id, int|string $recordId): void
    {
        // Set id and wipe data
        $this->_id = $id;
        $this->_record_id = $recordId;
        $this->_data = null;
    }

    private function isDirectStorageMode(): bool
    {
        return $this->directStorageId > 0 && (int) $this->_id <= 0;
    }

    private function getDirectStorageId(): int
    {
        return $this->directStorageId;
    }

    private function getMenuToggle(string $key, int $default = 0): int
    {
        return MenuParamHelper::resolveInputOrMenuToggle($this->app, $key, $default);
    }

    /**
     * @param \stdClass $data
     * @return \stdClass
     */
    private function appendListStateData(object $data): object
    {
        $data->cb_record_id = $this->listSupportService->getInternalRecordId(
            (string) ($data->type ?? ''),
            $data->reference_id ?? 0,
            $this->_record_id
        );
        $data->list_state = (int) ($data->list_state ?? 0);
        $data->states = [];
        $data->state_ids = [];
        $data->state_titles = [];
        $data->state_colors = [];

        if ($data->list_state !== 1 || (int) $this->_id <= 0 || (int) $this->_record_id <= 0) {
            return $data;
        }

        $data->states = $this->listSupportService->getListStates((int) $this->_id);
        $recordItems = [(object) ['colRecord' => (int) $this->_record_id]];
        $data->state_ids = $this->listSupportService->getStateIds($recordItems, (int) $this->_id);
        $data->state_titles = $this->listSupportService->getStateTitles($recordItems, (int) $this->_id);
        $data->state_colors = $this->listSupportService->getStateColors($recordItems, (int) $this->_id);

        return $data;
    }

    /**
     * @param \stdClass $data
     * @return \stdClass
     */
    private function appendRatingData(object $data): object
    {
        $data->list_rating = (int) ($data->list_rating ?? 0);
        $data->rating_slots = (int) ($data->rating_slots ?? 0);
        $data->rating = 0.0;
        $data->rating_count = 0;
        $data->rating_sum = 0;

        if ($data->list_rating !== 1 || (int) $this->_id <= 0 || (int) $this->_record_id <= 0) {
            return $data;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('rating_count'),
                $db->quoteName('rating_sum'),
            ])
            ->from($db->quoteName('#__contentbuilderng_records'))
            ->where($db->quoteName('record_id') . ' = ' . $db->quote((string) $this->_record_id));

        if (isset($data->type) && (string) $data->type !== '') {
            $query->where($db->quoteName('type') . ' = ' . $db->quote((string) $data->type));
        }

        if (isset($data->reference_id) && (string) $data->reference_id !== '') {
            $query->where($db->quoteName('reference_id') . ' = ' . $db->quote((string) $data->reference_id));
        }

        $query->setLimit(1);
        $db->setQuery($query);
        $ratingRow = $db->loadAssoc();

        if (!$ratingRow) {
            return $data;
        }

        $data->rating_count = (int) ($ratingRow['rating_count'] ?? 0);
        $data->rating_sum = (int) ($ratingRow['rating_sum'] ?? 0);
        $data->rating = $data->rating_count > 0 ? ($data->rating_sum / $data->rating_count) : 0.0;

        return $data;
    }

    /** @return \stdClass */
    private function loadDirectStorageDefinition(): object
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

        return $storage;
    }

    /** @return \Joomla\Database\QueryInterface|string */
    private function buildQuery()
    {
        if ($this->isDirectStorageMode()) {
            return '';
        }

        $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__contentbuilderng_forms'))
            ->where($db->quoteName('id') . ' = ' . (int)$this->_id);

        if (!$isAdminPreview) {
            $query->where($db->quoteName('published') . ' = 1');
        }

        return $query;
    }

    /** @param \stdClass $data */
    private function shouldRestrictToPublishedOnly(object $data, bool $isAdminPreview): bool
    {
        return PublishedRecordVisibilityHelper::shouldRestrictToPublishedOnly($data, $isAdminPreview);
    }

    /**
     * Gets the currencies
     * @return \stdClass|null
     */
    public function getData()
    {
        $app = $this->app;

        if ($this->isDirectStorageMode()) {
            $storage = $this->loadDirectStorageDefinition();
            $recordId = (int) $this->_record_id;

            if ($recordId <= 0) {
                throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
            }

            $items = $storage->form->getRecord($recordId, false, -1, true);
            if (!is_array($items) || count($items) === 0) {
                throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
            }

            $metadata = $storage->form->getRecordMetadata($recordId);

            return (object) [
                'type' => 'com_contentbuilderng',
                'reference_id' => (int) $storage->id,
                'theme_plugin' => 'thoth',
                'form_id' => 0,
                'direct_storage_mode' => 1,
                'direct_storage_id' => (int) $storage->id,
                'direct_storage_read_only' => (int) ($storage->bytable ?? 0) === 2 ? 1 : 0,
                'direct_storage_unpublished' => (int) ($storage->published ?? 0) === 0 ? 1 : 0,
                'record_id' => $recordId,
                'show_page_heading' => $this->_show_page_heading,
                'show_back_button' => $this->_show_back_button,
                'name' => (string) ($storage->title ?: $storage->name),
                'page_title' => (string) (($this->_page_title !== '' && $this->_show_page_heading) ? $this->_page_title : ($storage->title ?: $storage->name)),
                'items' => $items,
                'template' => $this->buildDirectStorageDetailsTemplate($items),
                'created' => (string) ($metadata->created ?? ''),
                'created_by' => (string) ($metadata->created_by ?? ''),
                'modified' => (string) ($metadata->modified ?? ''),
                'modified_by' => (string) ($metadata->modified_by ?? ''),
                'metadesc' => (string) ($metadata->metadesc ?? ''),
                'metakey' => (string) ($metadata->metakey ?? ''),
                'author' => (string) ($metadata->author ?? ''),
                'rights' => (string) ($metadata->rights ?? ''),
                'robots' => (string) ($metadata->robots ?? ''),
                'xreference' => (string) ($metadata->xreference ?? ''),
                'print_button' => 0,
                'show_id_column' => 1,
                'published_only' => 0,
            ];
        }

        // Lets load the data if it doesn't already exist
        if (empty($this->_data)) {
            $query = $this->buildQuery();
            $this->_data = $this->_getList($query, 0, 1);

            if (!count($this->_data)) {
                throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
            }

            foreach ($this->_data as $data) {
                $prefixInTitle = $this->getMenuToggle('cb_prefix_in_title', (int) ($data->cb_prefix_in_title ?? 0));
                MenuListConfigurationHelper::applyDisplayActionOverrides($data, [
                    'export' => $app->getInput()->getCmd('cb_new_show_export', 'default'),
                    'print' => $app->getInput()->getCmd('cb_new_show_print', 'default'),
                    'rating' => $app->getInput()->getCmd('cb_new_show_rating', 'default'),
                ]);
                $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();

                if (!$isAdminPreview) {
                    if (!$this->frontend) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                    }
                }

                $data->form_id = $this->_id;
                $data->record_id = $this->_record_id;

                if ($data->type && $data->reference_id) {
                    $data->form = \CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory::getForm($data->type, $data->reference_id);

                    if (!$data->form) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
                    }

                    $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
                    if ($isAdminPreview && method_exists($data->form, 'synchRecords')) {
                        $data->form->synchRecords((int) $this->_id);
                    }

                    $data->labels = $data->form->getElementLabels();
                    $ids = array();
                    foreach ($data->labels as $reference_id => $label) {
                        $ids[] = $this->getDatabase()->quote($reference_id);
                    }

                    if (count($ids)) {
                        $db = $this->getDatabase();
                        $query = $db->getQuery(true)
                            ->select([$db->quoteName('label'), $db->quoteName('reference_id'), $db->quoteName('detail_include')])
                            ->from($db->quoteName('#__contentbuilderng_elements'))
                            ->where($db->quoteName('form_id') . ' = ' . (int)$this->_id)
                            ->where($db->quoteName('reference_id') . ' IN (' . implode(',', $ids) . ')')
                            ->where($db->quoteName('published') . ' = 1')
                            ->order($db->quoteName('ordering'));
                        $db->setQuery($query);
                        /** @var array<array{reference_id: int|string, detail_include: int|string, ...}> $rows */
                        $rows = $db->loadAssocList();
                        $filterElementIds = array();
                        $ids = array();
                        foreach ($rows as $row) {
                            $filterElementIds[] = $row['reference_id'];
                            if ((int) $row['detail_include'] === 1) {
                                $ids[] = $row['reference_id'];
                            }
                        }
                        $filterElementIds = MenuListConfigurationHelper::filterSearchableElements(
                            $filterElementIds,
                            (string) $app->getInput()->getString('cb_menu_published_fields', '')
                        );
                        $ids = MenuListConfigurationHelper::filterSearchableElements(
                            $ids,
                            (string) $app->getInput()->getString('cb_menu_published_fields', '')
                        );
                        $ids = MenuListConfigurationHelper::filterSearchableElements(
                            $ids,
                            (string) $app->getInput()->getString('cb_menu_detail_fields', '')
                        );
                    }

                    if ($this->_latest) {
                        $rec = $data->form->getListRecords(
                            $ids,
                            '',
                            array(),
                            0,
                            1,
                            '',
                            array(),
                            'desc',
                            0,
                            false,
                            (int) ($app->getIdentity()->id ?? 0),
                            0,
                            -1,
                            -1,
                            -1,
                            -1,
                            $this->recordFilters,
                            true,
                            null,
                            [],
                            null,
                            false
                        );

                        if (count($rec) > 0) {
                            $rec = $rec[0];
                            $rec2 = $data->form->getRecord($rec->colRecord, false, -1, true);

                            $data->record_id = $rec->colRecord;
                            $app->getInput()->set('record_id', $data->record_id);
                            $this->_record_id = $rec->colRecord;
                        } else {
                            $app->getInput()->set('cbIsNew', 1);
                            (PermissionService::createFromRuntimeContext())->setPermissions($app->getInput()->getInt('id', 0), 0, $this->frontend ? '_fe' : '');
                            $auth = $this->frontend ? (PermissionService::createFromRuntimeContext())->authorizeFe('new') : (PermissionService::createFromRuntimeContext())->authorize('new');

                            if ($auth) {
                                $state = $this->resolveListState();
                                $listQuery = http_build_query(['list' => [
                                    'limit' => $state['limit'],
                                    'start' => $state['start'],
                                    'ordering' => $state['ordering'],
                                    'direction' => $state['direction'],
                                ]]);

                                $app->redirect(Route::_('index.php?option=com_contentbuilderng&task=edit.display&latest=1&backtolist=' . $app->getInput()->getInt('backtolist', 0) . '&id=' . $this->_id . '&record_id=' . ($listQuery !== '' ? '' : '') . ($listQuery !== '' ? '&' . $listQuery : ''), false));
                            } else {
                                $app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_ADD_ENTRY_FIRST'));
                                $app->redirect('index.php');
                            }
                        }
                    }

                    $data->show_page_heading = $this->_show_page_heading;
                    if (!$data->form->exists) {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_FORM_NOT_FOUND'), 404);
                    }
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
                    if ($this->frontend) {
                        $document = $app->getDocument();
                        $document->setTitle($data->page_title);
                    }
                    $this->_show_back_button = MenuParamHelper::resolveInputOrMenuToggle(
                        $app,
                        'cb_show_details_back_button',
                        (int) ($data->show_back_button ?? 1)
                    ) === 1;
                    $data->show_back_button = $this->_show_back_button;

                    if (isset($rec2) && count($rec2)) {
                        $data->items = $rec2;
                    } else {
                        $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
                        $publishedOnly = $this->shouldRestrictToPublishedOnly($data, $isAdminPreview);
                        $ownerFilterUserId = $isAdminPreview
                            ? -1
                            : ($this->frontend
                                ? ($data->own_only_fe ? (int) ($app->getIdentity()->id ?? 0) : -1)
                                : ($data->own_only ? (int) ($app->getIdentity()->id ?? 0) : -1));
                        $showAllLanguages = $isAdminPreview ? true : ($this->frontend ? $data->show_all_languages_fe : true);

                        if (!$this->isRecordAllowedByMenuFilter($data, $filterElementIds ?? $ids)) {
                            throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                        }

                        $data->items = $data->form->getRecord($this->_record_id, $publishedOnly, $ownerFilterUserId, $showAllLanguages);
                    }

                    if (count($data->items)) {
                        $user = null;

                        $metadata = null;
                        if ($data->act_as_registration) {
                            $metadata = $data->form->getRecordMetadata($this->_record_id);
                            $db = $this->getDatabase();
                            $query = $db->getQuery(true)
                                ->select('*')
                                ->from($db->quoteName('#__users'))
                                ->where($db->quoteName('id') . ' = ' . (int)$metadata->created_id);
                            $db->setQuery($query);
                            $user = $db->loadObject();
                        }

                        $label = '';
                        foreach ($data->items as $rec) {
                            if ($rec->recElementId == $data->title_field) {
                                if ($data->act_as_registration && $user !== null) {
                                    if ($data->registration_name_field == $rec->recElementId) {
                                        $rec->recValue = $user->name;
                                    } elseif ($data->registration_username_field == $rec->recElementId) {
                                        $rec->recValue = $user->username;
                                    } elseif ($data->registration_email_field == $rec->recElementId) {
                                        $rec->recValue = $user->email;
                                    } elseif ($data->registration_email_repeat_field == $rec->recElementId) {
                                        $rec->recValue = $user->email;
                                    }
                                }
                                $label = ContentbuilderngHelper::cbinternal($rec->recValue);
                                break;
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
                                        } elseif (count($ex2) > 0) {
                                            $out = Text::_('COM_CONTENTBUILDERNG_FROM') . ' ' . trim($val);
                                        }
                                        if ($out) {
                                            $this->recordFilters[$order_key] = $ex;
                                            $ordered_extra_title .= ' &raquo; ' . htmlspecialchars(CastHelper::toString($data->labels[$order_key]), ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars($out, ENT_QUOTES, 'UTF-8');
                                        }
                                    }
                                } elseif ($is_match) {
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

                        // Preserve the computed CB title when Prefix In Title is enabled.
                        // Fall back to the Joomla menu title only when no CB title was built.
                        $prefixTitle = (string) $data->page_title;
                        if ($prefixTitle === '' && $this->_show_page_heading && $this->_page_title !== '') {
                            $data->page_title = (string) $this->_page_title;
                        }

                        if ($this->frontend) {
                            $document = $app->getDocument();
                            $document->setTitle(html_entity_decode($data->page_title, ENT_QUOTES, 'UTF-8'));
                        }

                        $data->template = $this->templateRenderService->getTemplate($this->_id, $this->_record_id, $data->items, $ids, true);

                        if (
                            $app->isClient('administrator')
                            && strpos($data->template, '[[hide-admin-title]]') !== false
                        ) {
                            $data->page_title = '';
                        }

                        $metadata ??= $data->form->getRecordMetadata($this->_record_id);
                        if ($metadata instanceof \stdClass && $data->metadata) {
                            $data->created = $metadata->created ? $metadata->created : '';
                            $data->created_by = $metadata->created_by ? $metadata->created_by : '';
                            $data->modified = $metadata->modified ? $metadata->modified : '';
                            $data->modified_by = $metadata->modified_by ? $metadata->modified_by : '';
                            $data->metadesc = $metadata->metadesc;
                            $data->metakey = $metadata->metakey;
                            $data->author = $metadata->author;
                            $data->rights = $metadata->rights;
                            $data->robots = $metadata->robots;
                            $data->xreference = $metadata->xreference;
                        } else {
                            $data->created = '';
                            $data->created_by = '';
                            $data->modified = '';
                            $data->modified_by = '';
                            $data->metadesc = '';
                            $data->metakey = '';
                            $data->author = '';
                            $data->rights = '';
                            $data->robots = '';
                            $data->xreference = '';
                        }
                    } else {
                        throw new \Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                    }
                }
                $data = $this->appendListStateData($data);
                return $this->appendRatingData($data);
            }
        }
        return null;
    }

    /** @param array<mixed> $items */
    private function buildDirectStorageDetailsTemplate(array $items): string
    {
        $html = '<ul class="category list-striped list-condensed">';

        foreach ($items as $item) {
            if (!is_object($item)) {
                continue;
            }

            $title = htmlspecialchars((string) ($item->recTitle ?? ''), ENT_QUOTES, 'UTF-8');
            $value = (string) ($item->recValue ?? '');
            if (trim(strip_tags($value)) === '') {
                $value = '&nbsp;';
            }

            $html .= '<li><strong class="list-title">' . $title . '</strong><div>' . $value . '</div></li>';
        }

        $html .= '</ul>';

        return $html;
    }

    /** @return array<string, int|string> */
    private function resolveListState(): array
    {
        /** @var SiteApplication $app */
        $app = $this->app;
        $option = 'com_contentbuilderng';
        $list = (array) $app->getInput()->get('list', [], 'array');
        $stateKeyPrefix = $this->getPaginationStateKeyPrefix();
        $limitKey = $stateKeyPrefix . '.limit';
        $startKey = $stateKeyPrefix . '.start';
        $configuredLimit = MenuParamHelper::getConfiguredListLimit($app, (int) $app->getInput()->getInt('id', 0));
        $explicitLimitRequest = MenuParamHelper::hasExplicitListLimitRequest($app);

        $limit = $explicitLimitRequest && isset($list['limit']) ? CastHelper::toInt($list['limit']) : 0;
        if ($limit === 0) {
            $limit = $configuredLimit;
        }
        if ($limit === 0) {
            $limit = CastHelper::toInt($app->getUserState($limitKey, 0));
        }
        if ($limit === 0) {
            $limit = CastHelper::toInt($app->get('list_limit'));
        }
        if ($limit < 1) {
            $limit = 20;
        }

        if ($explicitLimitRequest && array_key_exists('start', $list)) {
            $start = max(0, (int) $list['start']);
        } elseif ($configuredLimit > 0) {
            $start = 0;
        } else {
            $start = CastHelper::toInt($app->getUserState($startKey, 0));
        }

        $ordering = isset($list['ordering']) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', CastHelper::toString($list['ordering'])) : CastHelper::toString($app->getUserState($option . 'formsd_filter_order', ''));
        $direction = isset($list['direction']) ? strtolower(CastHelper::toString($list['direction'])) : CastHelper::toString($app->getUserState($option . 'formsd_filter_order_Dir', ''));
        if ($ordering === '' && isset($list['fullordering'])) {
            $parts = preg_split('/\s+/', trim(CastHelper::toString($list['fullordering'])));
            $ordering = isset($parts[0]) ? preg_replace('/[^A-Za-z0-9_\\.]/', '', (string) $parts[0]) : '';
            $direction = isset($parts[1]) ? strtolower((string) $parts[1]) : $direction;
        }

        return [
            'limit' => (int) $limit,
            'start' => (int) $start,
            'ordering' => (string) $ordering,
            'direction' => (string) $direction,
        ];
    }

    private function getPaginationStateKeyPrefix(): string
    {
        /** @var SiteApplication $app */
        $app = $this->app;
        $option = 'com_contentbuilderng';

        $formId = (int) $this->_id;
        if ($this->isDirectStorageMode()) {
            $formId = (int) $this->getDirectStorageId();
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

    /**
     * @param array<mixed> $ids
     * @param \stdClass $data
     */
    private function isRecordAllowedByMenuFilter(object $data, array $ids): bool
    {
        if ((int) $this->_record_id <= 0 || empty($this->recordFilters)) {
            return true;
        }

        $isAdminPreview = \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::active();
        $publishedOnly = $this->shouldRestrictToPublishedOnly($data, $isAdminPreview);
        $ownerFilterUserId = $isAdminPreview
            ? -1
            : ($this->frontend
                ? (!empty($data->own_only_fe) ? (int) ($this->app->getIdentity()->id ?? 0) : -1)
                : (!empty($data->own_only) ? (int) ($this->app->getIdentity()->id ?? 0) : -1));
        $showAllLanguages = $isAdminPreview ? true : ($this->frontend ? (bool) ($data->show_all_languages_fe ?? false) : true);

        $matches = $data->form->getListRecords(
            $ids,
            '',
            [],
            0,
            1,
            '',
            [],
            'desc',
            (int) $this->_record_id,
            $publishedOnly,
            $ownerFilterUserId,
            0,
            -1,
            -1,
            -1,
            -1,
            $this->recordFilters,
            $showAllLanguages,
            null,
            [],
            null,
            false
        );

        return is_array($matches) && count($matches) > 0;
    }
}
