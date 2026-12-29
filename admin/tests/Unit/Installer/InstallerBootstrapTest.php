<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Installer;

use PHPUnit\Framework\TestCase;

final class InstallerBootstrapTest extends TestCase
{
    public function testInstallerLoadsCastHelperWithoutComponentAutoload(): void
    {
        $root = \dirname(__DIR__, 4);
        $code = '$root = ' . var_export($root, true) . ';' . <<<'PHP'

define('_JEXEC', 1);
require $root . '/script.php';

if (!class_exists(\CB\Component\Contentbuilderng\Administrator\Helper\CastHelper::class, false)) {
    throw new \RuntimeException('The installer must load CastHelper without component autoload.');
}

$service = new \CB\Component\Contentbuilderng\Administrator\Service\PluginInstallerService(
    static fn() => throw new \LogicException('Database access is not expected.'),
    static fn() => null,
    static fn(callable $callback, mixed $fallback = null): mixed => $callback(),
    static fn() => null,
    static fn() => null
);
$parent = new class ($root) {
    public function __construct(private string $root)
    {
    }

    public function getPath(string $name): string
    {
        return $this->root;
    }
};

if ($service->resolveInstallSourcePath($parent) !== $root) {
    throw new \RuntimeException('The installer could not resolve its source directory.');
}
PHP;

        // A separate PHP runtime excludes helpers loaded by the PHPUnit bootstrap
        // or other tests, matching a first install before component registration.
        $process = proc_open([PHP_BINARY, '-r', $code], [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        self::assertSame(0, proc_close($process), $stdout . $stderr);
    }
}
