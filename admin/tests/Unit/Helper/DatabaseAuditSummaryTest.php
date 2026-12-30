<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Helper;

use CB\Component\Contentbuilderng\Administrator\Helper\Audit\DatabaseAuditReportBuilder;
use CB\Component\Contentbuilderng\Administrator\Helper\DatabaseAuditHelper;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3) . '/src/Helper/CastHelper.php';
require_once \dirname(__DIR__, 3) . '/src/Helper/Audit/DatabaseAuditReportBuilder.php';
require_once \dirname(__DIR__, 3) . '/src/Helper/DatabaseAuditHelper.php';

final class DatabaseAuditSummaryTest extends TestCase
{
    public function testCompleteAuditWithoutIssuesReturnsZero(): void
    {
        $report = DatabaseAuditReportBuilder::build(
            ['packed_data_audit' => ['errors' => 0]],
            static fn(string $table, string $prefix): string => $table
        );

        self::assertSame(0, DatabaseAuditHelper::completeIssueCount($report));
    }

    public function testCompleteAuditReturnsDetectedIssues(): void
    {
        $report = DatabaseAuditReportBuilder::build(
            ['historical_tables' => ['jos_contentbuilder_forms'], 'packed_data_audit' => ['errors' => 0]],
            static fn(string $table, string $prefix): string => $table
        );

        self::assertSame(1, DatabaseAuditHelper::completeIssueCount($report));
    }

    public function testFailedCheckCannotProduceACleanCount(): void
    {
        $report = DatabaseAuditReportBuilder::build(
            ['errors' => ['Could not inspect tables'], 'packed_data_audit' => ['errors' => 0]],
            static fn(string $table, string $prefix): string => $table
        );

        self::assertSame(0, $report['summary']['issues_total']);
        self::assertNull(DatabaseAuditHelper::completeIssueCount($report));
    }

    public function testFailedPackedDataCheckCannotProduceACleanCount(): void
    {
        $report = DatabaseAuditReportBuilder::build(
            ['packed_data_audit' => ['errors' => 1]],
            static fn(string $table, string $prefix): string => $table
        );

        self::assertSame([], $report['errors']);
        self::assertSame(0, $report['summary']['issues_total']);
        self::assertNull(DatabaseAuditHelper::completeIssueCount($report));
    }
}
