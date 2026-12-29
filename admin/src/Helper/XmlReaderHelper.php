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
 * Reads XML files and strings without network access or entity expansion
 * (neither LIBXML_NOENT nor LIBXML_DTDLOAD is given), and keeps libxml errors
 * from leaking as PHP warnings. Malformed or unreadable input gives null.
 */
final class XmlReaderHelper
{
    public static function loadFile(string $path): ?\SimpleXMLElement
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        return $contents === false ? null : self::loadString($contents);
    }

    public static function loadString(string $contents): ?\SimpleXMLElement
    {
        $useInternalErrors = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($contents, \SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useInternalErrors);
        }

        return $xml instanceof \SimpleXMLElement ? $xml : null;
    }
}
