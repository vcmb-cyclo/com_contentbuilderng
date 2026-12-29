<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Helper;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3) . '/src/Helper/CastHelper.php';

final class CastHelperTest extends TestCase
{
    public function testScalarsAreCastLikePhp(): void
    {
        self::assertSame('12', CastHelper::toString(12));
        self::assertSame('1', CastHelper::toString(true));
        self::assertSame(12, CastHelper::toInt('12abc'));
        self::assertSame(1, CastHelper::toInt(true));
        self::assertSame(3, CastHelper::toInt(3.9));
    }

    public function testStringableObjectsAreConverted(): void
    {
        self::assertSame('<a/>', CastHelper::toString(new class () {
            public function __toString(): string
            {
                return '<a/>';
            }
        }));
    }

    public function testValuesWithoutScalarFormAreEmpty(): void
    {
        foreach ([null, [], ['a'], new \stdClass()] as $value) {
            self::assertSame('', CastHelper::toString($value));
            self::assertSame(0, CastHelper::toInt($value));
        }
    }
}
