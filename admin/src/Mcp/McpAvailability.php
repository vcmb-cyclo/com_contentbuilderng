<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Mcp;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Plugin\PluginHelper;

/**
 * Whether the MCP endpoint exists: the "Enable MCP" option of ContentBuilder NG,
 * off by default. Off, the endpoint is neither routed nor answered.
 */
final class McpAvailability
{
    public const OPTION = 'mcp_enabled';

    public const ENDPOINT = 'api/index.php/v1/contentbuilderng/mcp';

    public static function isEnabled(): bool
    {
        return ComponentHelper::isEnabled('com_contentbuilderng')
            && CastHelper::toInt(ComponentHelper::getParams('com_contentbuilderng')->get(self::OPTION, 0)) === 1;
    }

    /** Whether the plugin that routes the endpoint is enabled. */
    public static function isRouted(): bool
    {
        return PluginHelper::isEnabled('webservices', 'contentbuilderng');
    }
}
