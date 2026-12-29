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

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Helper\RuntimeContextHelper;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use CB\Component\Contentbuilderng\Site\Helper\MenuParamHelper;

class PublicformsModel extends ListModel
{
    /** @var array<\stdClass>|null */
    protected $_data;

    private function getComponent(): ContentbuilderngComponent
    {
        $component = RuntimeContextHelper::getApplication()->bootComponent('com_contentbuilderng');

        if (!$component instanceof ContentbuilderngComponent) {
            throw new \RuntimeException('Unexpected component instance');
        }

        return $component;
    }

    /**
     * Items total
     * @var integer
     */
    private $_total = null;

    /**
     * Pagination object
     * @var Pagination|null
     */
    private $_pagination = null;

    /** @var bool */
    private $frontend = false;

    /** @var list<int> */
    private $forms = array();

    /** @var bool */
    private $show_permissions = false;

    /** @var bool */
    private $show_permissions_new = false;

    /** @var bool */
    private $show_permissions_edit = false;

    /** @var bool */
    private $show_introtext = false;

    /** @var bool */
    private $show_tags = true;

    /** @var bool */
    private $show_id = false;

    /** @var array<\stdClass> */
    private $items = array();

    /** @var bool|int */
    private $_show_page_heading = false;

    /** @var SiteApplication */
    private SiteApplication $app;

    /** @param array<string, mixed> $config */
    public function __construct(
        array $config = [],
        ?MVCFactoryInterface $factory = null
    ) {
        // IMPORTANT : on transmet factory/app/input à BaseController
        parent::__construct($config, $factory);

        $app = $this->getComponent()->getContainer()->get(CMSApplicationInterface::class);
        if (!$app instanceof SiteApplication) {
            throw new \RuntimeException('Unexpected application instance');
        }
        $this->app = $app;
        $option = 'com_contentbuilderng';

        // Get pagination request variables
        $limit = CastHelper::toInt($app->getUserStateFromRequest('global.list.limit', 'limit', $app->get('list_limit'), 'int'));
        $limitstart = $app->getInput()->getInt('limitstart', 0);

        // In case limit has been changed, adjust it
        $limitstart = ($limit != 0 ? (int) (floor($limitstart / $limit) * $limit) : 0);

        $this->setState('limit', $limit);
        $this->setState('limitstart', $limitstart);

        $filter_order = $app->getUserStateFromRequest($option . 'forms_filter_order', 'filter_order', '`name`', 'cmd');
        $filter_order_Dir = $app->getUserStateFromRequest($option . 'forms_filter_order_Dir', 'filter_order_Dir', 'desc', 'word');

        $this->setState('forms_filter_order', $filter_order);
        $this->setState('forms_filter_order_Dir', $filter_order_Dir);

        $filter_state = $app->getUserStateFromRequest($option . 'forms_filter_state', 'filter_state', '', 'word');
        $this->setState('forms_filter_state', $filter_state);

        $filter_tag = $app->getUserStateFromRequest($option . 'forms_filter_tag', 'filter_tag', '', 'string');
        $this->setState('forms_filter_tag', $filter_tag);

        $this->frontend = $app->isClient('site');

        if ($this->frontend && $app->getInput()->getInt('Itemid', 0)) {
            // try menu item
            $forms = null;

            $menu = $app->getMenu();
            $item = $menu->getActive();
            if (is_object($item)) {
                $params = $item->getParams();

                $forms = MenuParamHelper::getMenuParam($params, 'forms', 0);
                $this->show_permissions = (bool) MenuParamHelper::getResolvedMenuToggle($params, 'cb_show_permission_column', 0);
                $this->show_permissions_new = (bool) MenuParamHelper::getResolvedMenuToggle($params, 'cb_show_permission_new_column', 0);
                $this->show_permissions_edit = (bool) MenuParamHelper::getResolvedMenuToggle($params, 'cb_show_permission_edit_column', 0);

                $resolvedMenuParams = $menu->getParams((int) $item->id);
                if ($item->getParams()->get('show_page_heading', null) !== null) {
                    $this->_show_page_heading = MenuParamHelper::resolvePageHeadingToggle(
                        $this->app,
                        $item->getParams()->get('show_page_heading', null),
                        $resolvedMenuParams?->get('show_page_heading', null),
                        $this->_show_page_heading ? 1 : 0
                    );
                }

                $this->show_introtext = (bool) MenuParamHelper::getResolvedMenuToggle($params, 'cb_show_introtext', 0);
                $this->show_tags = (bool) MenuParamHelper::getResolvedMenuToggle($params, 'cb_show_tags', 1);
                $this->show_id = (bool) MenuParamHelper::getResolvedMenuToggle($params, 'cb_show_id', 0);
            }

            if ($forms !== null) {
                if (!is_array($forms)) {
                    $forms2 = explode(',', CastHelper::toString($forms));
                } else {
                    $forms2 = $forms;
                }
                foreach ($forms2 as $form) {
                    $this->forms[] = CastHelper::toInt($form);
                }
            }
        }
    }

    /*
     *
     * MAIN LIST AREA
     *
     */

    /** @return string */
    private function buildOrderBy()
    {
        $app = $this->app;
        $option = 'com_contentbuilderng';

        $orderby = ' Order By ordering';
        $filter_order = $this->getState('forms_filter_order');
        $filter_order_Dir = $this->getState('forms_filter_order_Dir');

        /* Error handling is never a bad thing*/
        //if(!empty($filter_order) && !empty($filter_order_Dir) ) {
        //$orderby = ' ORDER BY '.$filter_order.' '.$filter_order_Dir;
        //}

        return $orderby;
    }


    /**
     * @return string The query
     */
    private function buildQuery()
    {

        $filter_state = '';

        if ($this->getState('forms_filter_tag') != '') {
            $filter_state .= ' And Lower(`tag`) Like ' . $this->getDatabase()->quote(strtolower(CastHelper::toString($this->getState('forms_filter_tag')))) . ' ';
        }

        $in = '';
        if (count($this->forms)) {
            $in = ' id In (' . implode(',', $this->forms) . ') And ';
        }

        return 'Select * From #__contentbuilderng_forms Where ' . $in . ' published = 1 ' . $filter_state . $this->buildOrderBy();
    }

    /** @return mixed */
    public function getShowPageHeading()
    {
        return $this->_show_page_heading;
    }

    /** @return mixed */
    public function getShowPermissions()
    {
        return $this->show_permissions;
    }

    /** @return mixed */
    public function getShowPermissionsNew()
    {
        return $this->show_permissions_new;
    }

    /** @return mixed */
    public function getShowPermissionsEdit()
    {
        return $this->show_permissions_edit;
    }

    /** @return mixed */
    public function getShowIntrotext()
    {
        return $this->show_introtext;
    }

    /** @return mixed */
    public function getShowTags()
    {
        return $this->show_tags;
    }

    /** @return mixed */
    public function getShowId()
    {
        return $this->show_id;
    }

    /** @return array<array<string, bool>> */
    public function getPermissions()
    {
        $perms = array();
        if ($this->show_permissions) {
            foreach ($this->items as $item) {
                $permissionService = PermissionService::createFromRuntimeContext();
                $permissionService->setPermissions($item->id, '', '_fe');
                $view = $permissionService->authorizeFe('view');
                $new = $permissionService->authorizeFe('new');
                $edit = $permissionService->authorizeFe('edit');

                $perms[$item->id] = array('view' => $view, 'new' => $new, 'edit' => $edit);
            }
        }
        return $perms;
    }

    /** @return mixed */
    public function getTags()
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('tag'))
            ->from($db->quoteName('#__contentbuilderng_forms'))
            ->where($db->quoteName('published') . ' = 1')
            ->order($db->quoteName('tag') . ' ASC');
        $db->setQuery($query);
        return $this->getDatabase()->loadObjectList();
    }

    /**
     * Gets the currencies
     * @return array<mixed> List of products
     */
    public function getData()
    {
        // Lets load the data if it doesn't already exist
        if ($this->_data === null) {
            $query = $this->buildQuery();
            $this->_data = $this->_getList($query, CastHelper::toInt($this->getState('limitstart')), CastHelper::toInt($this->getState('limit')));
        }

        $this->items = $this->_data;
        return $this->items;
    }

    #[\Override]
    public function getTotal()
    {
        // Load the content if it doesn't already exist
        if ($this->_total === null) {
            $query = $this->buildQuery();
            $this->_total = $this->_getListCount($query);
        }
        return $this->_total;
    }

    #[\Override]
    public function getPagination()
    {
        // Load the content if it doesn't already exist
        if ($this->_pagination === null) {
            $this->_pagination = new Pagination($this->getTotal(), CastHelper::toInt($this->getState('limitstart')), CastHelper::toInt($this->getState('limit')));
        }
        return $this->_pagination;
    }
}
