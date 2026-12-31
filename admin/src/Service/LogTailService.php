<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die;

/** Reads the end of the ContentBuilder NG log file, for the Log screen of the dashboard and the MCP tool. */
final class LogTailService
{
    public const FILES = ['com_contentbuilderng.log'];

    public const TAIL_BYTES = 262144;

    /**
     * The log folder of the site: the one set in the Joomla configuration, else logs/ at its root.
     * It never comes from a request: no tool or screen lets the caller choose it.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_scheme
     */
    public static function directory(string $configuredPath): string
    {
        $configuredPath = trim($configuredPath);

        return rtrim($configuredPath === '' ? JPATH_ROOT . '/logs' : $configuredPath, '/\\');
    }

    public function __construct(private readonly string $logDirectory)
    {
    }

    /**
     * @return array{file: string, path: string, size: int, content: string, truncated: int, tail_bytes: int}|null Null when there is no log file
     */
    public function read(): ?array
    {
        $logFile = $this->resolveFile();

        if ($logFile === null) {
            return null;
        }

        $truncated = false;
        $content = $this->readTail($logFile, self::TAIL_BYTES, $truncated);

        return [
            'file' => basename($logFile),
            'path' => $logFile,
            'size' => max(0, (int) @filesize($logFile)),
            'content' => $content,
            'truncated' => $truncated ? 1 : 0,
            'tail_bytes' => self::TAIL_BYTES,
        ];
    }

    private function resolveFile(): ?string
    {
        foreach (self::FILES as $fileName) {
            $path = $this->logDirectory . '/' . $fileName;
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    private function readTail(string $logFile, int $tailBytes, bool &$truncated): string
    {
        $truncated = false;
        $size = (int) @filesize($logFile);
        $tailBytes = max(1, $tailBytes);
        $handle = @fopen($logFile, 'rb');

        if (!is_resource($handle)) {
            throw new \RuntimeException('Unable to open log file for reading.');
        }

        try {
            if ($size > $tailBytes) {
                $truncated = true;
                fseek($handle, -$tailBytes, SEEK_END);
            }
            $data = stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        if (!is_string($data)) {
            throw new \RuntimeException('Unable to read log file content.');
        }

        if ($truncated) {
            $lineBreakPosition = strpos($data, "\n");
            if ($lineBreakPosition !== false) {
                $data = substr($data, $lineBreakPosition + 1);
            }
        }

        return trim($data);
    }
}
