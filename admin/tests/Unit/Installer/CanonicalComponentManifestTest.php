<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Installer;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CanonicalComponentManifestTest extends TestCase
{
    public function testLatestDatabaseSchemaMarkerMatchesTheComponentVersion(): void
    {
        $root = \dirname(__DIR__, 4);
        $manifest = simplexml_load_file($root . '/contentbuilderng.xml');
        $schemaFiles = glob($root . '/admin/sql/updates/mysql/*.sql');

        self::assertInstanceOf(\SimpleXMLElement::class, $manifest);
        self::assertIsArray($schemaFiles);
        self::assertNotEmpty($schemaFiles);

        $versions = array_map(
            static fn (string $path): string => pathinfo($path, PATHINFO_FILENAME),
            $schemaFiles
        );
        usort($versions, 'version_compare');

        $this->assertSchemaVersionCompatible((string) $manifest->version, (string) end($versions));

        // Joomla ChangeSet uses the final naturally sorted filename, including its extension.
        sort($schemaFiles, SORT_NATURAL | SORT_FLAG_CASE);
        $this->assertSchemaVersionCompatible((string) $manifest->version, pathinfo(end($schemaFiles), PATHINFO_FILENAME));
    }

    private function assertSchemaVersionCompatible(string $manifest, string $schema): void
    {
        [$status, $output] = $this->checkSchemaVersion($manifest, $schema);
        self::assertSame(0, $status, $output);

        if ($output !== '') {
            fwrite(STDERR, $output . "\n");
        }
    }

    /** @return array{int, string} */
    private function checkSchemaVersion(string $manifest, string $schema): array
    {
        $command = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg(\dirname(__DIR__, 4) . '/scripts/check-schema-version.php') . ' '
            . escapeshellarg($manifest) . ' ' . escapeshellarg($schema) . ' 2>&1';
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }

    #[DataProvider('schemaVersionProvider')]
    public function testSchemaVersionTolerance(string $manifest, string $schema, int $status, string $message): void
    {
        [$actualStatus, $output] = $this->checkSchemaVersion($manifest, $schema);
        self::assertSame($status, $actualStatus, $output);

        if ($message === '') {
            self::assertSame('', $output);
        } else {
            self::assertStringContainsString($message, $output);
        }
    }

    /** @return array<string, array{string, string, int, string}> */
    public static function schemaVersionProvider(): array
    {
        return [
            'same stable' => ['6.1.23', '6.1.23', 0, ''],
            'same RC' => ['6.1.24-RC1', '6.1.24-RC1', 0, ''],
            'target stable schema' => ['6.1.24-RC1', '6.1.24', 0, '::warning::'],
            'later RC' => ['6.1.24-RC2', '6.1.24', 0, '::warning::'],
            'previous stable schema' => ['6.1.24-RC1', '6.1.23', 1, 'does not match'],
            'next stable schema' => ['6.1.24-RC1', '6.1.25', 1, 'does not match'],
            'different RC' => ['6.1.24-RC1', '6.1.24-RC2', 1, 'does not match'],
            'stable mismatch' => ['6.1.24', '6.1.23', 1, 'does not match'],
            'missing schema' => ['6.1.24-RC1', '', 1, 'missing'],
            'missing manifest' => ['', '6.1.24', 1, 'missing'],
        ];
    }

    public function testPackageShipsTheManifestFilenameExpectedByJoomla(): void
    {
        $root = \dirname(__DIR__, 4);
        $source = (string) file_get_contents($root . '/script.php');

        self::assertFileExists($root . '/contentbuilderng.xml');
        self::assertFileDoesNotExist($root . '/com_contentbuilderng.xml');
        self::assertStringContainsString('$this->removeLegacyNamedComponentManifest();', $source);
        self::assertStringContainsString(
            "\$legacyManifest = JPATH_ADMINISTRATOR . '/components/com_contentbuilderng/com_contentbuilderng.xml';",
            $source
        );
        self::assertStringContainsString('File::delete($legacyManifest);', $source);
        self::assertStringContainsString(
            '$manifestPath = JPATH_ADMINISTRATOR . \'/components/com_contentbuilderng/contentbuilderng.xml\';',
            $source
        );
    }

    public function testSmokeTestRunsJoomlaDatabaseMaintenance(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 4) . '/scripts/joomla-install-smoke.sh');

        self::assertStringContainsString('joomla:6.2.2-php8.4-apache', $source);
        self::assertStringContainsString('maintenance:database', $source);
        self::assertStringContainsString('All database table structures are up to date.', $source);
        self::assertStringContainsString('check-schema-version.php', $source);
        self::assertStringContainsString("grep -Fq 'Warning:'", $source);
    }
}
