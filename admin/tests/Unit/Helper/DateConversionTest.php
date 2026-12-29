<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Helper;

use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use PHPUnit\Framework\TestCase;

final class DateConversionTest extends TestCase
{
    public function testDateWithoutSeparatorIsRejectedInsteadOfFailing(): void
    {
        self::assertFalse(ContentbuilderngHelper::isValidDate('20240131', 'dd.mm.yyyy'));
    }

    public function testDateWithoutSeparatorIsKeptUnchangedOnConversion(): void
    {
        self::assertSame('20240131', ContentbuilderngHelper::convertDate('20240131', 'dd.mm.yyyy', 'yyyy-mm-dd'));
    }

    public function testDateWithSeparatorIsStillValidatedAndConverted(): void
    {
        self::assertTrue(ContentbuilderngHelper::isValidDate('31.01.2024', 'dd.mm.yyyy'));
        self::assertFalse(ContentbuilderngHelper::isValidDate('31.02.2024', 'dd.mm.yyyy'));
        self::assertSame('2024-01-31', ContentbuilderngHelper::convertDate('31.01.2024', 'dd.mm.yyyy', 'yyyy-mm-dd'));
    }

    public function testValueSeparatorMayDifferFromTheSourceFormatSeparator(): void
    {
        self::assertSame('2024-01-31', ContentbuilderngHelper::convertDate('31/01/2024', 'dd.mm.yyyy', 'yyyy-mm-dd'));
        self::assertSame('31.01.2024', ContentbuilderngHelper::convertDate('2024-01-31', 'yyyy/mm/dd', 'dd.mm.yyyy'));
    }

    public function testSourceFormatWithoutSeparatorLeavesTheValueUnchanged(): void
    {
        self::assertSame('31/01/2024', ContentbuilderngHelper::convertDate('31/01/2024', 'ddmmyyyy', 'yyyy-mm-dd'));
    }
}
