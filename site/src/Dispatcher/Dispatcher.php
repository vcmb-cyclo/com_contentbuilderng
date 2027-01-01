<?php

namespace CB\Component\Contentbuilderng\Site\Dispatcher;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuListConfigurationHelper;
use CB\Component\Contentbuilderng\Site\Helper\MenuViewDefaultsHelper;
use CB\Component\Contentbuilderng\Site\Helper\PreviewLinkHelper;
use CB\Component\Contentbuilderng\Site\Service\MenuDataFilterService;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Dispatcher\ComponentDispatcher;
use Joomla\CMS\Language\Text;

class Dispatcher extends ComponentDispatcher
{
    /**
     * Menu params whose request-provided value must survive the
     * menuParamDefaults reset below, so a URL override is still visible to
     * MenuParamHelper::resolveInputOrMenuToggle() once the menu item's own
     * value is injected.
     */
    private const REQUEST_OVERRIDABLE_MENU_PARAMS = [
        'cb_show_author',
        'cb_show_top_bar',
        'cb_show_details_top_bar',
        'cb_show_bottom_bar',
        'cb_show_details_bottom_bar',
        'cb_show_details_back_button',
        'cb_filter_in_title',
        'cb_prefix_in_title',
    ];

    #[\Override]
    public function dispatch(): void
    {
        $input = $this->input;
        /** @var \Joomla\CMS\Application\SiteApplication $app */
        $app = $this->app;
        $storageId = $input->getInt('storage_id', 0);

        // Raw storage access is exclusively an administrative preview.
        // Check before resolving menus, provisioning a form or dispatching any task.
        if (
            $storageId > 0
            && (
                $input->getInt('id', 0) > 0
                || !$input->getBool('cb_preview', false)
                || !PreviewLinkHelper::isValidStoragePreview(
                    $storageId,
                    $input->getInt('cb_preview_until', 0),
                    $input->getInt('cb_preview_actor_id', 0),
                    trim($input->getString('cb_preview_actor_name', '')),
                    $input->getInt('cb_preview_user_id', 0),
                    $input->getString('cb_preview_sig', ''),
                    CastHelper::toString($app->get('secret'))
                )
            )
        ) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $session = $app->getSession();
        $menu = $app->getMenu();
        $requestListLimitSubmitted = MenuParamHelper::hasExplicitListLimitRequest($app);

        $requestedMenuOverrides = [];
        foreach (self::REQUEST_OVERRIDABLE_MENU_PARAMS as $overridableKey) {
            $overrideValue = $input->get($overridableKey, null, 'raw');
            if ($overrideValue !== null && $overrideValue !== '') {
                $requestedMenuOverrides[$overridableKey] = $overrideValue;
            }
        }

        $menuParamDefaults = [
            'cb_controller' => null,
            'cb_category_id' => null,
            MenuDataFilterService::INPUT_NAME => null,
            'cb_show_author' => null,
            'cb_show_top_bar' => null,
            'cb_show_details_top_bar' => null,
            'cb_show_bottom_bar' => null,
            'cb_show_details_bottom_bar' => null,
            'cb_latest' => null,
            'cb_show_details_back_button' => null,
            'cb_list_limit' => null,
            'cb_filter_in_title' => null,
            'cb_prefix_in_title' => null,
            'force_menu_item_id' => null,
            'cb_category_menu_filter' => null,
            'cb_theme_plugin' => null,
            'cb_menu_search_fields' => null,
            'cb_menu_link_fields' => null,
            'cb_menu_detail_fields' => null,
            'cb_menu_edit_fields' => null,
            'cb_menu_export_fields' => null,
            'cb_menu_published_fields' => null,
            'cb_new_list_menu' => null,
            'cb_new_show_export' => null,
            'cb_new_show_search' => null,
            'cb_new_show_list_edit' => null,
            'cb_new_show_limit_selector' => null,
            'cb_export_filename_mode' => null,
            'cb_export_filename' => null,
        ];

        foreach ($menuParamDefaults as $key => $default) {
            $input->set($key, $default);
        }

        $itemId = $input->getInt('Itemid', 0);
        $item = $itemId > 0 ? $menu->getItem($itemId) : $menu->getActive();

        if ($itemId === 0 && is_object($item)) {
            $itemId = (int) $item->id;
            $input->set('Itemid', $itemId);
        }

        if ($itemId > 0) {
            $layout = $input->getString('layout', '');
            $layoutStateKey = 'com_contentbuilderng.layout.' . $itemId . $layout;

            if ($layout !== '') {
                $session->set($layoutStateKey, $layout);
            }

            $storedLayout = $session->get($layoutStateKey, null);
            if ($storedLayout !== null) {
                $input->set('layout', $storedLayout);
            }
        }

        if (is_object($item) && method_exists($item, 'getParams')) {
            $params = $item->getParams();
            $queryView = (string) ($item->query['view'] ?? '');
            $requestView = $input->getCmd('view', '');
            $requestTask = $input->getCmd('task', '');
            $requestFormId = $input->getInt('id', 0);
            $requestRecordId = $input->getString('record_id', '');
            $hasRequestView = $requestView !== '';
            $hasRequestTask = $requestTask !== '';
            $hasRequestRecordId = $requestRecordId !== '';

            $formId = CastHelper::toInt(MenuParamHelper::getMenuParam($params, 'form_id', 0));
            if ($storageId <= 0 && $requestFormId <= 0 && $formId > 0) {
                $input->set('id', $formId);
            }

            $menuRecordId = MenuParamHelper::getMenuParam($params, 'record_id', null);
            if ($menuRecordId !== null && $queryView === 'details') {
                $input->set('record_id', $menuRecordId);
                $input->set('controller', $hasRequestView ? 'edit' : 'details');
            }

            if ($queryView === 'latest' && !$hasRequestView && !$hasRequestTask) {
                $input->set('view', 'latest');

                if ($requestView === 'edit' && $hasRequestRecordId) {
                    $input->set('record_id', $requestRecordId);
                    $input->set('controller', 'edit');
                } else {
                    $input->set('controller', 'details');
                }
            }

            $input->set('cb_category_id', CastHelper::toInt(MenuParamHelper::getMenuParam($params, 'cb_category_id', 0)));
            $input->set('cb_controller', MenuParamHelper::getMenuParam($params, 'cb_controller', null));
            if (MenuListConfigurationHelper::isNewListMenu($item)) {
                $newListConfig = MenuListConfigurationHelper::decode(
                    MenuParamHelper::getMenuParam($params, 'cb_new_config', '{}')
                );
                $viewDefaults = MenuViewDefaultsHelper::get($formId);
                $newListRequestParameters = MenuListConfigurationHelper::requestParameters(
                    $newListConfig,
                    CastHelper::toInt($viewDefaults['cb_maximum_records'] ?? 0)
                );
            } else {
                $newListRequestParameters = [];
            }
            foreach (self::REQUEST_OVERRIDABLE_MENU_PARAMS as $overridableKey) {
                $input->set(
                    $overridableKey,
                    array_key_exists($overridableKey, $requestedMenuOverrides)
                        ? $requestedMenuOverrides[$overridableKey]
                        : MenuParamHelper::getMenuParam($params, $overridableKey, null)
                );
            }
            foreach ($newListRequestParameters as $key => $value) {
                $input->set($key, $value);
            }
            $input->set('cb_list_limit', MenuParamHelper::getMenuParam($params, 'cb_list_limit', null));
            $input->set('force_menu_item_id', MenuParamHelper::getMenuParam($params, 'force_menu_item_id', 0));
            $input->set('cb_category_menu_filter', MenuParamHelper::getMenuParam($params, 'cb_category_menu_filter', 0));
            $input->set('cb_theme_plugin', MenuParamHelper::getMenuParam($params, 'cb_theme_plugin', ''));

            $list = (array) $input->get('list', [], 'array');
            $menuListLimitRaw = MenuParamHelper::getMenuParam($params, 'cb_list_limit', null);
            $menuListLimit = CastHelper::toInt($menuListLimitRaw);
            $currentListLimit = array_key_exists('limit', $list) ? (int) $list['limit'] : 0;
            if (
                !$requestListLimitSubmitted
                && $menuListLimitRaw !== null
                && $menuListLimitRaw !== ''
                && $menuListLimit >= 0
                && $currentListLimit !== $menuListLimit
            ) {
                $list['limit'] = $menuListLimit;
                if (!isset($list['start'])) {
                    $list['start'] = 0;
                }
                $input->set('list', $list);
            }
        }

        $view = $input->getCmd('view', '');
        $task = $input->getCmd('task', '');
        $requestedView = strtolower($view);
        $requestedTask = strtolower($task);

        if (
            $input->getInt('id', 0) <= 0
            && $input->getInt('storage_id', 0) <= 0
            && ($requestedView === 'list' || $requestedTask === 'list.display')
        ) {
            $input->set('controller', 'publicforms');
            $input->set('view', 'publicforms');
            $input->set('task', 'publicforms.display');
        }

        $controller = trim($input->getWord('controller', ''));
        $view = $input->getCmd('view', '');
        $task = $input->getCmd('task', '');
        $taskController = '';

        if ($task !== '') {
            $dotPos = strpos($task, '.');
            if ($dotPos !== false) {
                $taskController = substr($task, 0, $dotPos);
            }
        }

        if (in_array($view, ['export', 'verify'], true)) {
            $controller = $view;
        } elseif ($view === 'details' || ($view === 'latest' && $input->getCmd('controller', '') === '')) {
            $controller = 'details';
        }

        $cbController = $input->getString('cb_controller', '');
        if ($cbController === 'edit') {
            $controller = 'edit';
        } elseif ($cbController === 'publicforms' && $input->getInt('id', 0) <= 0) {
            $controller = 'publicforms';
        }

        if ($controller === '') {
            $controller = 'list';
        }

        if ($taskController !== '') {
            $controller = $taskController;
            $input->set('controller', $taskController);
            $input->set('view', $taskController);
        }

        if ($task === '') {
            $input->set('view', $controller);
            $input->set('task', $controller . '.display');
        }

        if ($task !== '' && $taskController === '') {
            $input->set('controller', $controller);
            $input->set('view', $controller);
            $input->set('task', $controller . '.' . $task);
        }

        try {
            parent::dispatch();
        } finally {
            \CB\Component\Contentbuilderng\Administrator\Service\PreviewContext::set(null);
        }
    }
}
