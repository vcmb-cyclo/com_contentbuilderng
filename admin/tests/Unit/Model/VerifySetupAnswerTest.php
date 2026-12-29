<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;

final class VerifySetupAnswerTest extends TestCase
{
    public function testStructuredSetupAnswerStaysAFailure(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/Model/VerifyModel.php');
        $start = strpos($source, '$setup_result = array_map(');
        self::assertIsInt($start);

        $block = substr($source, $start, 400);
        self::assertStringContainsString('is_array($answer) || is_object($answer)', $block);
        self::assertStringContainsString('json_encode($answer)', $block);
    }
}
