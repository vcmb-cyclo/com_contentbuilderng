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

/**
 * Checks the arguments of a tool call against the schema of the tool, and
 * returns them with the defaults of the schema filled in.
 *
 * It knows the subset of JSON Schema the tools use: objects with nested
 * properties, strings, integers, booleans and arrays, with required, enum,
 * minimum, maximum, minLength, maxLength, maxItems and default.
 */
final class ArgumentValidator
{
    /**
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     * @throws \InvalidArgumentException naming the first argument that does not match.
     */
    public static function validate(mixed $arguments, array $schema): array
    {
        $arguments ??= [];
        if (!is_array($arguments) || (array_is_list($arguments) && $arguments !== [])) {
            throw new \InvalidArgumentException('The arguments must be an object.');
        }

        /** @var array<string, array<string, mixed>> $properties */
        $properties = $schema['properties'] ?? [];
        foreach (array_keys($arguments) as $name) {
            if (!isset($properties[$name])) {
                throw new \InvalidArgumentException(sprintf('Unknown argument "%s".', $name));
            }
        }

        foreach ((array) ($schema['required'] ?? []) as $required) {
            $name = CastHelper::toString($required);
            if (!array_key_exists($name, $arguments)) {
                throw new \InvalidArgumentException(sprintf('The argument "%s" is required.', $name));
            }
        }

        $values = [];
        foreach ($properties as $name => $property) {
            if (array_key_exists($name, $arguments)) {
                $values[$name] = self::value($name, $arguments[$name], $property);
            } elseif (array_key_exists('default', $property)) {
                $values[$name] = $property['default'];
            }
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $property
     */
    private static function value(string $name, mixed $value, array $property): mixed
    {
        $type = $property['type'] ?? null;
        $valid = match ($type) {
            'string' => is_string($value),
            // A JSON number without a fraction, as 5 or 5.0.
            'integer' => is_int($value) || (is_float($value) && floor($value) === $value && abs($value) <= PHP_INT_MAX),
            'boolean' => is_bool($value),
            'array' => is_array($value) && array_is_list($value),
            'object' => is_array($value) && ($value === [] || !array_is_list($value)),
            default => false,
        };
        if (!$valid) {
            throw new \InvalidArgumentException(sprintf('The argument "%s" must be of type %s.', $name, CastHelper::toString($type)));
        }

        if ($type === 'integer') {
            $value = CastHelper::toInt($value);
            if (isset($property['minimum']) && $value < CastHelper::toInt($property['minimum'])) {
                throw new \InvalidArgumentException(sprintf('The argument "%s" must be at least %d.', $name, CastHelper::toInt($property['minimum'])));
            }
            if (isset($property['maximum']) && $value > CastHelper::toInt($property['maximum'])) {
                throw new \InvalidArgumentException(sprintf('The argument "%s" must be at most %d.', $name, CastHelper::toInt($property['maximum'])));
            }
        }

        if ($type === 'string') {
            if (!mb_check_encoding(CastHelper::toString($value), 'UTF-8')) {
                throw new \InvalidArgumentException(sprintf('The argument "%s" must be UTF-8 text.', $name));
            }
            $length = mb_strlen(CastHelper::toString($value));
            if (isset($property['minLength']) && $length < $property['minLength']) {
                throw new \InvalidArgumentException(sprintf('The argument "%s" must have at least %d characters.', $name, CastHelper::toInt($property['minLength'])));
            }
            if (isset($property['maxLength']) && $length > $property['maxLength']) {
                throw new \InvalidArgumentException(sprintf('The argument "%s" must have at most %d characters.', $name, CastHelper::toInt($property['maxLength'])));
            }
        }

        if (isset($property['enum']) && !in_array($value, (array) $property['enum'], true)) {
            throw new \InvalidArgumentException(sprintf('The argument "%s" must be one of: %s.', $name, implode(', ', array_map(CastHelper::toString(...), (array) $property['enum']))));
        }

        if ($type === 'array') {
            $list = (array) $value;
            if (isset($property['maxItems']) && count($list) > $property['maxItems']) {
                throw new \InvalidArgumentException(sprintf('The argument "%s" must have at most %d items.', $name, CastHelper::toInt($property['maxItems'])));
            }
            /** @var array<string, mixed> $items */
            $items = $property['items'] ?? [];
            foreach ($list as $index => $item) {
                $list[$index] = self::value($name . '[' . CastHelper::toString($index) . ']', $item, $items);
            }
            $value = $list;
        }

        if ($type === 'object') {
            try {
                $value = self::validate($value, $property);
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException(sprintf('The argument "%s" is invalid: %s', $name, $e->getMessage()), 0, $e);
            }
        }

        return $value;
    }
}
