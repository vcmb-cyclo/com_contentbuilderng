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

namespace CB\Component\Contentbuilderng\Administrator\Helper\Audit;

\defined('_JEXEC') or die('Restricted access');

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper;
use CB\Component\Contentbuilderng\Administrator\Service\PathService;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;

/**
 * Reports upload destinations that sit inside the web root without an
 * execution guard, and can drop a hardening .htaccess into them on request.
 *
 * A destination directory can be shared with other software, so a .htaccess
 * that ContentBuilder NG did not write is never overwritten. When the view
 * asks for upload protection, the guard also denies direct web access.
 */
final class UploadDirectoryProtectionAuditHelper
{
    private const GUARD_FILENAME = '.htaccess';

    /** Every guard written by ContentBuilder NG starts with this comment. */
    private const GUARD_MARKER = '# Added by ContentBuilder NG';

    private const GUARD_HEADER = self::GUARD_MARKER . " (upload directory protection).\n"
        . "# Safe to remove if this directory is not served by Apache, or if access\n"
        . "# and execution are blocked elsewhere.\n";

    private const EXECUTION_GUARD = "php_flag engine off\n"
        . "RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .cgi .pl .py\n"
        . "RemoveType .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .cgi .pl .py\n"
        . "<IfModule mod_headers.c>\n"
        . "    Header set X-Content-Type-Options nosniff\n"
        . "</IfModule>\n";

    /**
     * The guard written by ContentBuilder NG: execution blocking, preceded by
     * the direct access denial when the view protects its uploads.
     */
    public static function guardContents(bool $denyAccess): string
    {
        return self::GUARD_HEADER
            . ($denyAccess ? PathService::HTACCESS_DENY_ALL : '')
            . self::EXECUTION_GUARD;
    }

    /**
     * Collect configured upload destinations that are unprotected: no
     * .htaccess at all, or a ContentBuilder NG guard that does not deny
     * direct access although the view asks for it.
     *
     * @return array{0: array<int, array{path: string, source: string, form_id: int, protect: bool}>, 1: array<int, string>}
     */
    public static function inspect(DatabaseInterface $db): array
    {
        $found  = [];
        $errors = [];

        foreach (self::collectExistingDirectories($db, $errors) as $entry) {
            $path = $entry['path'];

            if (!self::isInsideWebRoot($path) || !self::needsGuard($path, $entry['protect'])) {
                continue;
            }

            $found[] = $entry;
        }

        return [$found, $errors];
    }

    /**
     * Update step: create the access denial guard in every existing upload
     * destination of a protected view that has no .htaccess yet. An existing
     * .htaccess is never touched.
     *
     * @return array{created: array<int, string>, warnings: array<int, string>}
     */
    public static function protectMissingGuards(DatabaseInterface $db): array
    {
        $errors  = [];
        $created = [];

        foreach (self::collectExistingDirectories($db, $errors) as $entry) {
            $target = $entry['path'] . '/' . self::GUARD_FILENAME;

            if (!$entry['protect'] || file_exists($target)) {
                continue;
            }

            try {
                if (is_writable($entry['path']) && File::write($target, self::guardContents(true))) {
                    $created[] = $target;
                } else {
                    $errors[] = 'Could not write: ' . $target;
                }
            } catch (\Throwable $e) {
                $errors[] = 'Error writing ' . $target . ': ' . $e->getMessage();
            }
        }

        return ['created' => $created, 'warnings' => $errors];
    }

    /**
     * Configured destinations that exist inside the site, one entry per
     * resolved directory. A directory shared by several configurations is
     * protected as soon as one of them asks for it.
     *
     * @param array<int, string> $errors
     *
     * @return array<int, array{path: string, source: string, form_id: int, protect: bool}>
     */
    private static function collectExistingDirectories(DatabaseInterface $db, array &$errors): array
    {
        $directories = [];

        foreach (self::collectConfiguredDirectories($db, $errors) as $entry) {
            $path = self::resolvePath($entry['path']);

            // A token-only destination can resolve to the site root. Never
            // install a directory guard there: it would deny the entire site.
            $root = rtrim(str_replace('\\', '/', realpath(JPATH_SITE) ?: JPATH_SITE), '/');
            if ($path === '' || $path === $root) {
                continue;
            }

            if (isset($directories[$path])) {
                $directories[$path]['protect'] = $directories[$path]['protect'] || $entry['protect'];
                continue;
            }

            if (!is_dir($path) || !ContentbuilderngHelper::is_internal_path($path)) {
                continue;
            }

            $directories[$path] = [
                'path'    => $path,
                'source'  => $entry['source'],
                'form_id' => $entry['form_id'],
                'protect' => $entry['protect'],
            ];
        }

        return array_values($directories);
    }

    /**
     * Write the guard into every unprotected upload destination: execution
     * blocking, plus the direct access denial for protected views.
     *
     * @return array{scanned: int, issues: int, repaired: int, unchanged: int, errors: int, protected: array<string>, warnings: array<string>}
     */
    public static function repair(DatabaseInterface $db): array
    {
        [$found, $inspectErrors] = self::inspect($db);

        $scanned    = count($found);
        $repaired   = 0;
        $unchanged  = 0;
        $errorCount = count($inspectErrors);
        $guarded    = [];
        $warnings   = $inspectErrors;

        foreach ($found as $entry) {
            $path = (string) $entry['path'];
            $target = $path . '/' . self::GUARD_FILENAME;

            if (!is_dir($path) || !is_writable($path)) {
                $warnings[] = 'Not writable, skipped: ' . $path;
                $unchanged++;
                $errorCount++;
                continue;
            }

            // Checked again right before writing: a .htaccess that
            // ContentBuilder NG did not write must never be overwritten.
            if (file_exists($target) && !self::isOwnGuard($target)) {
                $unchanged++;
                continue;
            }

            try {
                if (File::write($target, self::guardContents($entry['protect']))) {
                    $guarded[] = $target;
                    $repaired++;
                } else {
                    $warnings[] = 'Could not write: ' . $target;
                    $unchanged++;
                    $errorCount++;
                }
            } catch (\Throwable $e) {
                $warnings[] = 'Error writing ' . $target . ': ' . $e->getMessage();
                $unchanged++;
                $errorCount++;
            }
        }

        return [
            'scanned'   => $scanned,
            'issues'    => $scanned,
            'repaired'  => $repaired,
            'unchanged' => $unchanged,
            'errors'    => $errorCount,
            'protected' => $guarded,
            'warnings'  => $warnings,
        ];
    }

    /**
     * Form-level and element-level upload destinations, as configured.
     *
     * @param array<int, string> $errors
     *
     * @return array<int, array{path: string, source: string, form_id: int, protect: bool}>
     */
    private static function collectConfiguredDirectories(DatabaseInterface $db, array &$errors): array
    {
        $entries   = [];
        $protected = [];

        try {
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('id'),
                    $db->quoteName('upload_directory'),
                    $db->quoteName('protect_upload_directory'),
                ])
                ->from($db->quoteName('#__contentbuilderng_forms'));
            $db->setQuery($query);

            foreach ($db->loadAssocList() ?: [] as $row) {
                $formId    = (int) ($row['id'] ?? 0);
                $directory = trim((string) ($row['upload_directory'] ?? ''));

                $protected[$formId] = (int) ($row['protect_upload_directory'] ?? 0) === 1;

                if ($directory !== '') {
                    $entries[] = [
                        'path'    => $directory,
                        'source'  => 'form',
                        'form_id' => $formId,
                        'protect' => $protected[$formId],
                    ];
                }
            }
        } catch (\Throwable $e) {
            $errors[] = 'Failed to read form upload directories: ' . $e->getMessage();
        }

        try {
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('form_id'),
                    $db->quoteName('options'),
                ])
                ->from($db->quoteName('#__contentbuilderng_elements'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('upload'));
            $db->setQuery($query);

            foreach ($db->loadAssocList() ?: [] as $row) {
                $options = PackedDataHelper::decodePackedData($row['options'] ?? '', [], true);
                $directory = '';

                if (is_array($options)) {
                    $directory = trim(CastHelper::toString($options['upload_directory'] ?? ''));
                } elseif (is_object($options)) {
                    $directory = trim((string) ($options->upload_directory ?? ''));
                }

                // A field folder follows the protection setting of its view.
                if ($directory !== '') {
                    $formId = (int) ($row['form_id'] ?? 0);

                    $entries[] = [
                        'path'    => $directory,
                        'source'  => 'element',
                        'form_id' => $formId,
                        'protect' => $protected[$formId] ?? false,
                    ];
                }
            }
        } catch (\Throwable $e) {
            $errors[] = 'Failed to read element upload directories: ' . $e->getMessage();
        }

        return $entries;
    }

    /**
     * Expand the {cbsite} token and strip the per-record path tokens, keeping
     * the deepest static ancestor: token segments only ever create
     * subdirectories of it.
     *
     * The result is a realpath(): an existing local directory, never a URL or
     * stream wrapper. Callers confine it to the site before writing to it.
     *
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_scheme
     * @psalm-taint-escape file
     */
    private static function resolvePath(string $configured): string
    {
        $path = str_replace('|', '/', $configured);
        $path = str_replace(['{CBSite}', '{cbsite}'], JPATH_SITE, $path);
        $path = str_replace('\\', '/', $path);

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if (str_contains($segment, '{')) {
                break;
            }

            $segments[] = $segment;
        }

        $path = rtrim(implode('/', $segments), '/');

        if ($path === '') {
            return '';
        }

        if (!str_starts_with($path, '/') && !preg_match('#^[A-Za-z]:/#', $path)) {
            $path = rtrim(str_replace('\\', '/', JPATH_SITE), '/') . '/' . ltrim($path, '/');
        }

        $real = @realpath($path);

        return $real === false ? '' : rtrim(str_replace('\\', '/', $real), '/');
    }

    private static function isInsideWebRoot(string $path): bool
    {
        $root = realpath(JPATH_SITE) ?: JPATH_SITE;
        $root = rtrim(str_replace('\\', '/', $root), '/');

        return $path === $root || str_starts_with($path, $root . '/');
    }

    /**
     * A missing .htaccess needs a guard; an existing one only when it is a
     * ContentBuilder NG guard that lacks the access denial the view asks for.
     */
    private static function needsGuard(string $path, bool $protect): bool
    {
        $target = $path . '/' . self::GUARD_FILENAME;

        if (!file_exists($target)) {
            return !is_link($target);
        }

        if (!$protect || !self::isOwnGuard($target)) {
            return false;
        }

        $localTarget = self::localGuardPath($target);

        return $localTarget !== null
            && !str_contains((string) file_get_contents($localTarget), 'Require all denied');
    }

    private static function isOwnGuard(string $target): bool
    {
        $localTarget = self::localGuardPath($target);

        if ($localTarget === null) {
            return false;
        }

        $head = file_get_contents($localTarget, false, null, 0, strlen(self::GUARD_MARKER));

        return $head === self::GUARD_MARKER;
    }

    /**
     * Canonical local file checked immediately before reading. In particular,
     * a .htaccess symlink must not point outside the installed site.
     *
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_scheme
     * @psalm-taint-escape file
     */
    private static function localGuardPath(string $target): ?string
    {
        $real = realpath($target);

        if ($real === false || !is_file($real)) {
            return null;
        }

        $real = str_replace('\\', '/', $real);

        return self::isInsideWebRoot($real) ? $real : null;
    }
}
