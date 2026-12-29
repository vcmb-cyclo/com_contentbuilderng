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

/**
 * Converts untyped input (request, parameters, decoded data) to a scalar.
 * Arrays and other values without a scalar form give an empty string or zero.
 */
final class CastHelper
{
    public static function toString(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    public static function toInt(mixed $value): int
    {
        return is_scalar($value) ? (int) $value : 0;
    }
}
