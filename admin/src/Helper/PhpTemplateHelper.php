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

class PhpTemplateHelper
{
    /**
     * Evaluate inline <?php ... ?> blocks in a string and return the result.
     * If the string does not start with <?php, it is returned unchanged.
     */
    public static function evaluate(string $result): string
    {
        if (strpos(trim($result), '<?php') !== 0) {
            return $result;
        }

        $c = '';

        foreach (self::split(trim($result)) as [$isPhp, $segment]) {
            $c .= $isPhp ? eval($segment) : $segment;
        }

        return $c;
    }

    /**
     * Split a template into literal text and PHP code, without evaluating anything,
     * so that a caller can run the code in its own variable scope.
     *
     * @return list<array{bool, string}> [is PHP code, segment] pairs, in order.
     */
    public static function split(string $code): array
    {
        $segments = [];
        $offset   = 0;
        $length   = strlen($code);

        while ($offset < $length) {
            $open       = strpos($code, '<?php', $offset);
            $open       = $open === false ? $length : $open;
            $segments[] = [false, substr($code, $offset, $open - $offset)];

            if ($open === $length) {
                break;
            }

            $start      = $open + 5;
            $close      = strpos($code, '?>', $start);
            $close      = $close === false ? $length : $close;
            $segments[] = [true, substr($code, $start, $close - $start)];
            $offset     = $close + 2;
        }

        return $segments;
    }
}
