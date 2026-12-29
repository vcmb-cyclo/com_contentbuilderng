<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Support;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/**
 * Minimal database double used by characterisation tests: it records every
 * query as text and replays queued result sets, without any real connection.
 */
final class RecordingDatabase implements DatabaseInterface
{
    /** @var list<string> */
    public array $queries = [];

    /** @var list<list<mixed>> */
    private array $resultSets = [];

    /** @var list<string> */
    public array $executed = [];

    /** @param list<mixed> $rows */
    public function queueResult(array $rows): void
    {
        $this->resultSets[] = $rows;
    }

    public function getQuery(bool $new = false): RecordingQuery
    {
        return new RecordingQuery();
    }

    public function getPrefix(): string
    {
        return 'jos_';
    }

    public function getTableColumns(string $table, bool $type = true): array
    {
        return [];
    }

    public function getTableList(): array
    {
        return [];
    }

    public function quoteName(array|string $name, array|string|null $as = null): array|string
    {
        if (\is_array($name)) {
            return array_map(fn (string $item): string => (string) $this->quoteName($item), $name);
        }

        $quoted = '`' . $name . '`';

        return $as === null ? $quoted : $quoted . ' AS `' . $as . '`';
    }

    public function quote(mixed $text): string
    {
        return "'" . addslashes((string) $text) . "'";
    }

    public function setQuery(QueryInterface|string $query): void
    {
        $this->queries[] = (string) $query;
    }

    public function execute(): void
    {
        $this->executed[] = (string) end($this->queries);
    }

    /** @return list<array<string,mixed>> */
    public function loadAssocList(): array
    {
        return array_shift($this->resultSets) ?? [];
    }

    /** @return list<mixed> */
    public function loadColumn(): array
    {
        return array_shift($this->resultSets) ?? [];
    }

    public function loadResult(): mixed
    {
        $rows = array_shift($this->resultSets) ?? [];

        return $rows[0] ?? null;
    }
}
