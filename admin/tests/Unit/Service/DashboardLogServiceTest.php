<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Service;

use CB\Component\Contentbuilderng\Administrator\Service\DashboardLogService;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/src/Helper/CastHelper.php';
require_once dirname(__DIR__, 3) . '/src/Service/LogArchive.php';
require_once dirname(__DIR__, 3) . '/src/Service/DashboardLogService.php';

final class DashboardLogServiceTest extends TestCase
{
    private string $directory;
    private DashboardLogService $logs;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/cb-logs-' . bin2hex(random_bytes(8));
        mkdir($this->directory);
        $this->logs = new DashboardLogService($this->directory, new \DateTimeImmutable('2027-01-02 12:00:00 UTC'));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testSourcesDatesAndRedaction(): void
    {
        $old = "2027-01-01 09:00:00 WARNING cb.admin\tForm::save\tMissing token=PRIVATE | {\"userId\":8,\"form_id\":15,\"password\":\"PRIVATE\"}\n";
        foreach (['com_contentbuilderng-2027-01-01.log', 'com_contentbuilderng-other.log', 'joomla.log', 'breezingforms_install.log'] as $name) {
            file_put_contents($this->directory . '/' . $name, $old);
        }
        file_put_contents($this->directory . '/com_contentbuilderng.log',
            "2027-01-02 08:00:00 INFO [OK] Installed\n2027-01-02 09:00:00 ERROR [ERROR] Failure\n"
            . "2027-01-02 11:00:00 INFO cb.site\tXLSX generated | {\"userId\":8,\"view\":15,\"rows\":3}\n"
        );
        $all = $this->logs->report([]);
        self::assertSame(3, $all['total']);
        self::assertSame(['error' => 1, 'warning' => 0], $this->logs->recentIssues());
        self::assertSame(['export', 'install', 'admin'], array_column($all['rows'], 'source'));
        self::assertStringNotContainsString('PRIVATE', json_encode($all, JSON_THROW_ON_ERROR));
        self::assertSame(2, $this->logs->report(['period' => '24h'])['total']);
        self::assertSame(4, $this->logs->report(['success' => '1'])['total']);
        self::assertSame(1, $this->logs->report(['user' => '8', 'view' => '15', 'search' => 'missing', 'level' => 'warning'])['total']);
        self::assertSame(1, $this->logs->report(['period' => 'custom', 'to' => '2027-01-01'])['total']);
    }

    public function testReversePagesAcrossBlockBoundary(): void
    {
        self::assertSame(0, $this->logs->report([])['total']);
        $lines = '';
        for ($i = 1; $i <= 105; ++$i) {
            $lines .= "2027-01-02 11:00:00 INFO cb.site\tEvent $i | " . json_encode(['payload' => str_repeat('x', 800)]) . "\r\n";
        }
        file_put_contents($this->directory . '/com_contentbuilderng.log', rtrim($lines));
        $page = $this->logs->report([], 2);
        self::assertSame(105, $page['total']);
        self::assertCount(50, $page['rows']);
        self::assertSame('Event 55', $page['rows'][0]['message']);
        self::assertSame('Event 6', $page['rows'][49]['message']);
    }
}
