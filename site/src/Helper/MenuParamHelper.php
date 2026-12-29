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

namespace CB\Component\Contentbuilderng\Site\Helper;

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ListLimitHelper;
use Joomla\Database\DatabaseInterface;

final class MenuParamHelper
{
    /** @var array<int, int> */
    private static array $formInitialListLimitCache = [];

    /**
     * @param int|string|null $default
     * @param \Joomla\Registry\Registry $params
     * @return mixed
     */
    public static function getMenuParam($params, string $key, $default = null)
    {
        $value = $params->get($key, null);

        if ($value !== null) {
            return $value;
        }

        $settings = $params->get('settings', null);

        if (is_array($settings) && array_key_exists($key, $settings)) {
            return $settings[$key];
        }

        if (is_object($settings) && method_exists($settings, 'get')) {
            $value = $settings->get($key, null);

            if ($value !== null) {
                return $value;
            }
        }

        if (is_object($settings) && isset($settings->$key)) {
            return $settings->$key;
        }

        $value = $params->get('settings.' . $key, null);

        if ($value !== null) {
            return $value;
        }

        return $default;
    }

    /** @param \Joomla\CMS\Application\AdministratorApplication|\Joomla\CMS\Application\CMSApplication|\Joomla\CMS\Application\SiteApplication $app */
    public static function getConfiguredListLimit($app, int $formId = 0): int
    {
        $inputLimit = $app->getInput()->get('cb_list_limit', null, 'raw');

        if ($inputLimit !== null && $inputLimit !== '' && CastHelper::toInt($inputLimit) >= ListLimitHelper::ALL) {
            return CastHelper::toInt($inputLimit);
        }

        if (!$app->isClient('site')) {
            return self::getFormInitialListLimit($app, $formId);
        }

        $itemId = (int) $app->getInput()->getInt('Itemid', 0);
        $menu = $app->getMenu();
        $item = $itemId > 0 ? $menu->getItem($itemId) : $menu->getActive();

        if (!$item) {
            return self::getFormInitialListLimit($app, $formId);
        }

        $menuLimit = self::getMenuParam($item->getParams(), 'cb_list_limit', null);

        if ($menuLimit !== null && $menuLimit !== '' && CastHelper::toInt($menuLimit) >= ListLimitHelper::ALL) {
            return CastHelper::toInt($menuLimit);
        }

        return self::getFormInitialListLimit($app, $formId);
    }

    /** @param \Joomla\CMS\Application\CMSApplication $app */
    public static function hasExplicitListLimitRequest($app): bool
    {
        $input = $app->getInput();
        $getList = (array) $input->get->get('list', [], 'array');
        $postList = (array) $input->post->get('list', [], 'array');
        return array_key_exists('limit', $getList) || array_key_exists('limit', $postList);
    }

    /** @param \Joomla\CMS\Application\CMSApplication $app */
    private static function getFormInitialListLimit($app, int $formId): int
    {
        if ($formId < 1) {
            return ListLimitHelper::getGlobalDefault();
        }

        if (array_key_exists($formId, self::$formInitialListLimitCache)) {
            return self::$formInitialListLimitCache[$formId];
        }

        try {
            /** @var DatabaseInterface $db */
            $db = $app->bootComponent('com_contentbuilderng')->getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName('initial_list_limit'))
                ->from($db->quoteName('#__contentbuilderng_forms'))
                ->where($db->quoteName('id') . ' = ' . (int) $formId);

            $db->setQuery($query, 0, 1);
            $limit = ListLimitHelper::resolveViewValue($db->loadResult());
        } catch (\Throwable) {
            $limit = ListLimitHelper::getGlobalDefault();
        }

        self::$formInitialListLimitCache[$formId] = $limit;

        return $limit;
    }

    /** @param mixed $value */
    public static function resolveToggleValue($value, int $default = 0): int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $intValue = CastHelper::toInt($value);

        if ($intValue < 0) {
            return $default;
        }

        return $intValue === 1 ? 1 : 0;
    }

    /**
     * @param \Joomla\CMS\Application\AdministratorApplication|\Joomla\CMS\Application\SiteApplication $app
     * @param mixed $value
     */
    public static function resolvePageHeadingToggle($app, $value, mixed $globalValue = null, int $default = 1): int
    {
        if ($value === null) {
            return $default;
        }

        if ($value === '') {
            // Only the site application exposes merged page parameters.
            $globalValue = method_exists($app, 'getParams')
                ? $app->getParams()->get('show_page_heading', $globalValue ?? $default)
                : ($globalValue ?? $default);

            return self::resolveToggleValue($globalValue, $default);
        }

        return self::resolveToggleValue($value, $default);
    }

    /** @param \Joomla\Registry\Registry $params */
    public static function getResolvedMenuToggle($params, string $key, int $default = 0): int
    {
        $value = self::getMenuParam($params, $key, null);

        return self::resolveToggleValue($value, $default);
    }

    /** @param \Joomla\CMS\Application\AdministratorApplication|\Joomla\CMS\Application\SiteApplication $app */
    public static function resolveInputOrMenuToggle($app, string $key, int $default = 0): int
    {
        $raw = $app->getInput()->get($key, null, 'raw');

        if ($raw !== null && $raw !== '') {
            return self::resolveToggleValue($raw, $default);
        }

        if ($app->isClient('site')) {
            $menu = $app->getMenu()->getActive();

            if ($menu) {
                return self::getResolvedMenuToggle($menu->getParams(), $key, $default);
            }
        }

        return $default;
    }
}
