<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Support;

use Joomla\Database\QueryInterface;

/**
 * Fluent query double that records each call as "method(args)" text.
 */
final class RecordingQuery implements QueryInterface
{
    /** @var list<string> */
    private array $parts = [];

    /** @param array<int,mixed> $arguments */
    public function __call(string $method, array $arguments): self
    {
        $this->parts[] = $method . '(' . implode(', ', array_map(
            static fn (mixed $argument): string => \is_array($argument)
                ? '[' . implode(', ', array_map('strval', $argument)) . ']'
                : (string) $argument,
            $arguments
        )) . ')';

        return $this;
    }

    public function __toString(): string
    {
        return implode(' ', $this->parts);
    }
}
