<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Administrator\Service;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Component\ComponentHelper;

\defined('_JEXEC') or die;

final class LogArchive
{
    /** @return list<string> Dated CB archives, newest first. */
    public static function files(string $directory): array
    {
        $files = [];
        foreach (glob($directory . '/com_contentbuilderng-*.log') ?: [] as $path) {
            if (
                preg_match('/^com_contentbuilderng-\d{4}-\d{2}-\d{2}(?:-\d+)?\.log$/D', basename($path))
                && !is_link($path) && is_file($path)
            ) {
                $files[] = $path;
            }
        }
        usort($files, static fn(string $a, string $b): int => strnatcmp($b, $a));

        return $files;
    }

    public static function prune(string $directory, \DateTimeZone $zone): void
    {
        $days = max(0, CastHelper::toInt(ComponentHelper::getParams('com_contentbuilderng')->get('log_retention_days', 0)));
        $cutoff = (new \DateTimeImmutable('today', $zone))->modify("-$days days")->format('Y-m-d');
        foreach (self::files($directory) as $index => $file) {
            $date = substr(basename($file), strlen('com_contentbuilderng-'), 10);
            if ($days ? $date < $cutoff : $index >= 10) {
                @unlink($file);
            }
        }
    }
}
