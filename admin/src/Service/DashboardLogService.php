<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Administrator\Service;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

final class DashboardLogService
{
    public const LEVELS = ['error', 'warning', 'info', 'debug'];
    public const SOURCES = ['admin', 'site', 'install', 'api', 'mcp', 'export'];
    public const PERIODS = ['all', 'today', '24h', '7d', '30d', 'custom'];
    public const LIMIT = 50;

    public function __construct(private string $directory, private \DateTimeImmutable $now)
    {
    }

    public static function forAdmin(CMSApplicationInterface $app): self
    {
        if (!$app->isClient('administrator') || !$app->getIdentity()?->authorise('core.admin', 'com_contentbuilderng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        return new self(
            LogTailService::directory(CastHelper::toString($app->get('log_path', ''))),
            new \DateTimeImmutable('now', new \DateTimeZone(CastHelper::toString($app->get('offset', 'UTC'))))
        );
    }

    /** @return array<string,string> */
    public static function filters(CMSApplicationInterface $app): array
    {
        $input = $app->getInput();
        $filters = [];
        foreach (['source', 'level', 'period', 'from', 'to', 'user', 'view', 'search', 'success'] as $key) {
            $filters[$key] = mb_substr(trim((string) $input->getString('log_' . $key, '')), 0, 150);
        }
        return $filters;
    }

    /** @return \Generator<int,string> Read backwards without loading a complete file. */
    private function lines(string $path): \Generator
    {
        if (is_link($path) || !is_file($path)) {
            return;
        }
        $stream = @fopen($path, 'rb');
        if (!$stream) {
            throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_LOG_UNREADABLE'));
        }
        try {
            $stat = fstat($stream);
            if ($stat === false) {
                throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_LOG_UNREADABLE'));
            }
            $offset = $stat['size'];
            $carry = '';
            while ($offset > 0) {
                $size = min(65536, $offset);
                $offset -= $size;
                if (fseek($stream, $offset) !== 0 || ($chunk = fread($stream, $size)) === false) {
                    throw new \RuntimeException(Text::_('COM_CONTENTBUILDERNG_LOG_UNREADABLE'));
                }
                $parts = explode("\n", $chunk . $carry);
                $carry = substr($parts[0], 0, 65536);
                for ($i = count($parts) - 1; $i > 0; --$i) {
                    yield rtrim($parts[$i]);
                }
            }
            yield rtrim($carry);
        } finally {
            fclose($stream);
        }
    }

    public static function clean(string $message): string
    {
        $message = strip_tags($message);
        $message = preg_replace('~https?://\S+|\b[\w.+-]+@[\w.-]+\.\w+~i', '[…]', $message);
        return (string) preg_replace(
            '~\b(?:authorization|bearer|password|passwd|secret|cookie|token|api[_-]?key|signature|sig|session|payload|sql|query)\b["\x27]?\s*[:= ]\s*.*$~i',
            '[…]',
            (string) $message
        );
    }

    /** @return array<string,string>|null */
    public static function parse(string $line): ?array
    {
        if (!preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\s+([A-Z]+)\s+(.*)$/D', $line, $m)) {
            return null;
        }
        $date = $m[1];
        $level = match ($m[2]) {
            'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY' => 'error',
            'WARNING', 'WARN' => 'warning',
            'DEBUG' => 'debug',
            default => 'info',
        };
        $source = 'install';
        $message = $m[3];
        $where = '';
        $context = [];
        if (preg_match('/^cb\.(admin|site|api|mcp|export)\s+(.*)$/D', $message, $parts)) {
            $source = $parts[1];
            $message = $parts[2];
            $split = strpos($message, ' | {');
            if ($split !== false) {
                $context = (array) json_decode(substr($message, $split + 3), true);
                $message = substr($message, 0, $split);
            }
            if (str_contains($message, "\t")) {
                [$where, $message] = explode("\t", $message, 2);
            }
            if (str_starts_with($message, 'XLSX ') || str_contains($where, 'ExportController')) {
                $source = 'export';
            } elseif (str_contains($where, 'ApiController') || str_starts_with($message, 'API ')) {
                $source = 'api';
            } elseif (str_starts_with($message, 'MCP ')) {
                $source = 'mcp';
            }
        } elseif (str_starts_with($message, '[ERROR]')) {
            $level = 'error';
        } elseif (str_starts_with($message, '[WARNING]')) {
            $level = 'warning';
        }
        // Never expose arbitrary context, request data, SQL or stack traces.
        $safe = [];
        foreach (['client', 'task', 'view', 'form_id', 'action', 'status', 'rows', 'exception', 'class', 'line', 'context', 'code'] as $key) {
            if (isset($context[$key]) && is_scalar($context[$key])) {
                $safe[$key] = self::clean((string) $context[$key]);
            }
        }
        if (isset($context['file']) && is_string($context['file'])) {
            $safe['file'] = basename(str_replace('\\', '/', $context['file']));
        }
        $user = isset($context['userId']) ? (string) CastHelper::toInt($context['userId']) : '';
        $view = !empty($safe['form_id']) ? $safe['form_id'] : ($safe['view'] ?? '');
        $message = self::clean($message);
        $details = trim(self::clean($where) . "\n" . ($safe ? json_encode($safe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : ''));

        return compact('date', 'level', 'source', 'message', 'user', 'view', 'details');
    }

    /** @param array<string,string> $filters
     *  @return \Generator<int,array<string,string>>
     */
    public function events(array $filters, bool $issuesOnly = false): \Generator
    {
        $period = $filters['period'] ?? '';
        $start = match ($period) {
            'today' => $this->now->format('Y-m-d'),
            '24h' => $this->now->sub(new \DateInterval('PT24H'))->format('Y-m-d H:i:s'),
            '7d', '30d' => $this->now->modify('-' . (int) $period . ' days')->format('Y-m-d H:i:s'),
            'custom' => $filters['from'] ?? '',
            default => '',
        };
        $end = $period === 'custom' ? ($filters['to'] ?? '') : '';
        $paths = LogArchive::files($this->directory);
        array_unshift($paths, $this->directory . '/com_contentbuilderng.log');
        foreach ($paths as $path) {
            if ($start !== '' && preg_match('/-(\d{4}-\d\d-\d\d)/', basename($path), $date) && $date[1] < substr($start, 0, 10)) {
                continue;
            }
            foreach ($this->lines($path) as $line) {
                if (substr($line, 0, 19) < $start || ($end !== '' && substr($line, 0, 10) > $end)) {
                    continue;
                }
                if ($issuesOnly && !preg_match('/^.{19}\s+(?:ERROR|WARNING|WARN|ALERT|EMERGENCY|CRITICAL|INFO\s+\[(?:WARNING|ERROR)\])/', $line)) {
                    continue;
                }
                $entry = self::parse($line);
                if (!$entry) {
                    continue;
                }
                if (
                    $entry['source'] === 'install' && !in_array($entry['level'], ['warning', 'error'], true)
                    && empty($filters['success']) && ($filters['source'] ?? '') !== 'install'
                ) {
                    continue;
                }
                foreach (['level', 'source', 'user', 'view'] as $field) {
                    if (($filters[$field] ?? '') !== '' && $entry[$field] !== $filters[$field]) {
                        continue 2;
                    }
                }
                $entry['file'] = basename($path);
                if (($filters['search'] ?? '') !== '' && mb_stripos(implode(' ', $entry), $filters['search']) === false) {
                    continue;
                }
                yield $entry;
            }
        }
    }

    /** @return array{error:int,warning:int} */
    public function recentIssues(): array
    {
        $counts = ['error' => 0, 'warning' => 0];
        foreach ($this->events(['period' => '24h'], true) as $entry) {
            if (isset($counts[$entry['level']])) {
                ++$counts[$entry['level']];
            }
        }
        return $counts;
    }

    /** @param array<string,string> $filters
     *  @return array{counts:array<string,int>,rows:list<array<string,string>>,total:int,page:int}
     */
    public function report(array $filters, int $page = 1): array
    {
        $page = max(1, $page);
        $counts = array_fill_keys(self::LEVELS, 0);
        $rows = [];
        $total = 0;
        foreach ($this->events($filters) as $entry) {
            ++$counts[$entry['level']];
            if (++$total > ($page - 1) * self::LIMIT && count($rows) < self::LIMIT) {
                $rows[] = $entry;
            }
        }
        return compact('counts', 'rows', 'total', 'page');
    }
}
