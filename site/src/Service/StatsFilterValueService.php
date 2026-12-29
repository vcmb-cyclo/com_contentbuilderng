<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Site\Service;

\defined('_JEXEC') or die('Restricted access');

final class StatsFilterValueService
{
    /**
     * A list sent as filter[field] or filter[value] must be refused: ignoring it
     * would return statistics for all records.
     *
     * @param array<mixed> $filter
     */
    public function hasScalarParts(array $filter): bool
    {
        return is_scalar($filter['field'] ?? '') && is_scalar($filter['value'] ?? '');
    }

    /**
     * @return list<string>
     */
    public function parseAlternatives(string $value): array
    {
        $values = [];

        foreach (explode('|', $value) as $alternative) {
            $alternative = trim($alternative);
            if ($alternative !== '') {
                $values[$alternative] = true;
            }
        }

        return array_keys($values);
    }

    public function hasWildcard(string $value): bool
    {
        return str_contains($value, '*');
    }

    public function toSqlLikePattern(string $value): string
    {
        return str_replace(
            ['\\', '%', '_', '*'],
            ['\\\\', '\\%', '\\_', '%'],
            $value
        );
    }
}
