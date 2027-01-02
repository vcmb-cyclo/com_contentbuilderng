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

namespace CB\Component\Contentbuilderng\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/**
 * Links an intermediate level of the "ContentBuilder NG › Section › Item"
 * page title back to its screen.
 */
final class BreadcrumbHelper
{
    public static function root(): string
    {
        return self::link(Text::_('COM_CONTENTBUILDERNG'), 'index.php?option=com_contentbuilderng&view=dashboard');
    }

    public static function link(string $label, string $url): string
    {
        // Route::_() already HTML-encodes the URL (xhtml=true); do not re-escape it.
        return '<a href="' . Route::_($url) . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
    }
}
