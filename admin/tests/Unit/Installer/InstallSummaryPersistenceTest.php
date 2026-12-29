<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Installer;

use PHPUnit\Framework\TestCase;

final class InstallSummaryPersistenceTest extends TestCase
{
    private string $source;

    protected function setUp(): void
    {
        $source = \file_get_contents(\dirname(__DIR__, 4) . '/script.php');
        self::assertIsString($source);
        $this->source = $source;
    }

    public function testInstallerNeverEchoesItsSummary(): void
    {
        self::assertDoesNotMatchRegularExpression('/^\s*(echo|print)\b/m', $this->source);
    }

    public function testSummaryIsQueuedInTheSessionBackedMessageQueue(): void
    {
        self::assertMatchesRegularExpression('/function log\(.*?enqueueMessage\(/s', $this->source);
    }

    public function testSummaryIsOnlyQueuedForAdministratorHtmlRequests(): void
    {
        self::assertMatchesRegularExpression(
            "/function log\(.*?isClient\('administrator'\).*?getCmd\('format', 'html'\) !== 'html'.*?return;.*?enqueueMessage\(/s",
            $this->source
        );
    }
}
