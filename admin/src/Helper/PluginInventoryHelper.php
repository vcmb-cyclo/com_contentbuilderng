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

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Administrator\Helper;

\defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The plugins shipped with ContentBuilder NG, as listed on the Extensions
 * screen. The screen and the task that switches a plugin on or off share
 * this filter, so the task cannot reach a plugin the screen does not show.
 */
final class PluginInventoryHelper
{
    /** SQL condition on #__extensions selecting the ContentBuilder NG plugins. */
    public static function condition(DatabaseInterface $db): string
    {
        return $db->quoteName('type') . ' = ' . $db->quote('plugin')
            . ' AND ('
            . $db->quoteName('folder') . ' LIKE ' . $db->quote('contentbuilderng_%')
            . ' OR (' . $db->quoteName('folder') . ' = ' . $db->quote('content') . ' AND ' . $db->quoteName('element') . ' LIKE ' . $db->quote('contentbuilderng_%') . ')'
            . ' OR (' . $db->quoteName('folder') . ' = ' . $db->quote('system') . ' AND ' . $db->quoteName('element') . ' = ' . $db->quote('contentbuilderng_system') . ')'
            . ' OR (' . $db->quoteName('folder') . ' = ' . $db->quote('webservices') . ' AND ' . $db->quoteName('element') . ' = ' . $db->quote('contentbuilderng') . ')'
            . ')';
    }

    public static function isListedPlugin(DatabaseInterface $db, int $extensionId): bool
    {
        if ($extensionId < 1) {
            return false;
        }

        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__extensions'))
            ->where(self::condition($db))
            ->where($db->quoteName('extension_id') . ' = :extensionId')
            ->bind(':extensionId', $extensionId, ParameterType::INTEGER);
        $db->setQuery($query);

        return (int) $db->loadResult() > 0;
    }
}
