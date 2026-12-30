<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

final class AboutImportSelectionTest extends TestCase
{
    public function testMalformedImportNameIsRefusedInsteadOfWideningTheImport(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/Controller/DashboardController.php');
        $start = strpos($source, 'private function getSelectedConfigImportNames(');
        self::assertIsInt($start);

        $method = substr($source, $start, (int) strpos($source, "\n    }\n", $start) - $start);
        self::assertStringContainsString('if (!is_scalar($selectedName)) {', $method);
        self::assertStringContainsString('throw new \RuntimeException(', $method);
    }
}
