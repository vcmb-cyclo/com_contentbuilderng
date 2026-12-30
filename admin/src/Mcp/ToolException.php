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

/**
 * A tool that could not do what was asked, for a reason the model can read
 * and act on: its message is returned to the client, so it never holds
 * internal details.
 */
final class ToolException extends \RuntimeException
{
}
