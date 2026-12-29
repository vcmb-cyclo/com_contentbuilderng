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
 * Decides whether a stored file path may be attached to an e-mail or served
 * as a download.
 *
 * Paths come from record data, which a visitor can influence, so a path
 * inside the site is not enough: configuration.php is inside the site too.
 * Only plain documents and media are delivered.
 */
final class DeliverableFileHelper
{
    /**
     * svg is absent on purpose: it can carry script.
     *
     * @var list<string>
     */
    public const array EXTENSIONS = [
        'pdf', 'txt', 'csv', 'rtf',
        'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'tif', 'tiff',
        'zip', 'gz', 'rar', '7z',
        'mp3', 'mp4', 'ogg', 'webm', 'wav',
    ];

    /**
     * A name segment that a server may execute, whatever its position
     * ("shell.php.pdf" runs on some configurations).
     *
     * @var list<string>
     */
    private const array EXECUTABLE_SEGMENTS = [
        'php', 'phtml', 'pht', 'phps', 'phpt', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar',
        'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'exe', 'bat', 'cmd', 'htaccess',
    ];

    /**
     * True when the file name is a visible file with a delivered extension and
     * no server-executable segment ("shell.php.pdf" is refused).
     */
    public static function hasDeliverableName(string $path): bool
    {
        $name = basename(str_replace('\\', '/', trim($path)));

        if ($name === '' || $name[0] === '.') {
            return false;
        }

        $segments = array_map('strtolower', array_slice(explode('.', $name), 1));

        if ($segments === []) {
            return false;
        }

        if (array_intersect($segments, self::EXECUTABLE_SEGMENTS) !== []) {
            return false;
        }

        return \in_array(end($segments), self::EXTENSIONS, true);
    }

    /**
     * True when the path is an existing file inside the site with a delivered name.
     */
    public static function isDeliverable(string $path): bool
    {
        $path = trim($path);

        return self::hasDeliverableName($path)
            && ContentbuilderngHelper::is_internal_path($path)
            && is_file($path);
    }
}
