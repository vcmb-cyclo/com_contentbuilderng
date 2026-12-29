<?php

declare(strict_types=1);

namespace Joomla\Filesystem {
    if (!\class_exists(File::class, false)) {
        class File
        {
            public static function write(string $file, string $buffer): bool
            {
                return \file_put_contents($file, $buffer) !== false;
            }
        }
    }
}

namespace CB\Component\Contentbuilderng\Tests\Unit\Helper {
    use CB\Component\Contentbuilderng\Administrator\Helper\Audit\UploadDirectoryProtectionAuditHelper;
    use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper;
    use CB\Component\Contentbuilderng\Administrator\Service\PathService;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Database\QueryInterface;
    use PHPUnit\Framework\TestCase;

    if (!\defined('JPATH_SITE')) {
        \define('JPATH_SITE', \sys_get_temp_dir() . '/cbng-upload-protection-site-' . \getmypid());
    }

    require_once \dirname(__DIR__, 3) . '/src/Helper/CastHelper.php';
    require_once \dirname(__DIR__, 3) . '/src/Helper/PackedDataHelper.php';
    require_once \dirname(__DIR__, 3) . '/src/Helper/ContentbuilderngHelper.php';
    require_once \dirname(__DIR__, 3) . '/src/Service/PathService.php';
    require_once \dirname(__DIR__, 3) . '/src/Helper/Audit/UploadDirectoryProtectionAuditHelper.php';

    final class UploadDirectoryProtectionAuditHelperTest extends TestCase
    {
        private string $base = '';

        protected function setUp(): void
        {
            $this->base = 'cbng-upload-test-' . \bin2hex(\random_bytes(4));
            \mkdir(JPATH_SITE . '/' . $this->base, 0777, true);
        }

        protected function tearDown(): void
        {
            $this->removeTree(JPATH_SITE . '/' . $this->base);
        }

        public function testRepairDeniesAccessAndBlocksExecutionForAProtectedView(): void
        {
            $dir = $this->makeDir('protected');

            $summary = UploadDirectoryProtectionAuditHelper::repair(
                $this->database([$this->form(1, '{CBSite}/' . $this->base . '/protected|{userid}', 1)])
            );

            self::assertSame(1, $summary['repaired']);
            $contents = (string) \file_get_contents($dir . '/.htaccess');
            self::assertStringStartsWith('# Added by ContentBuilder NG', $contents);
            self::assertStringContainsString(PathService::HTACCESS_DENY_ALL, $contents);
            self::assertStringContainsString('php_flag engine off', $contents);
        }

        public function testRepairOnlyBlocksExecutionWhenTheViewDoesNotProtectUploads(): void
        {
            $dir = $this->makeDir('open');

            UploadDirectoryProtectionAuditHelper::repair(
                $this->database([$this->form(1, '{CBSite}/' . $this->base . '/open', 0)])
            );

            $contents = (string) \file_get_contents($dir . '/.htaccess');
            self::assertStringContainsString('php_flag engine off', $contents);
            self::assertStringNotContainsString('Require all denied', $contents);
        }

        public function testRepairNeverOverwritesAForeignHtaccess(): void
        {
            $dir = $this->makeDir('foreign');
            \file_put_contents($dir . '/.htaccess', "Options -Indexes\n");
            $db = $this->database([$this->form(1, '{CBSite}/' . $this->base . '/foreign', 1)]);

            [$issues] = UploadDirectoryProtectionAuditHelper::inspect($db);
            $summary = UploadDirectoryProtectionAuditHelper::repair($db);

            self::assertSame([], $issues);
            self::assertSame(0, $summary['repaired']);
            self::assertSame("Options -Indexes\n", \file_get_contents($dir . '/.htaccess'));
        }

        public function testRepairUpgradesAnOwnGuardThatLacksTheAccessDenial(): void
        {
            $dir = $this->makeDir('legacy');
            \file_put_contents($dir . '/.htaccess', UploadDirectoryProtectionAuditHelper::guardContents(false));
            $db = $this->database([$this->form(1, '{CBSite}/' . $this->base . '/legacy', 1)]);

            [$issues] = UploadDirectoryProtectionAuditHelper::inspect($db);
            UploadDirectoryProtectionAuditHelper::repair($db);

            self::assertCount(1, $issues);
            self::assertStringContainsString('Require all denied', (string) \file_get_contents($dir . '/.htaccess'));
        }

        public function testRepairDoesNotFollowAGuardSymlinkOutsideTheSite(): void
        {
            $dir = $this->makeDir('symlink');
            $outside = \tempnam(\sys_get_temp_dir(), 'cbng-guard-');
            self::assertIsString($outside);
            $contents = UploadDirectoryProtectionAuditHelper::guardContents(false);
            \file_put_contents($outside, $contents);

            try {
                self::assertTrue(\symlink($outside, $dir . '/.htaccess'));
                $db = $this->database([$this->form(15, $dir, 1)]);
                $summary = UploadDirectoryProtectionAuditHelper::repair($db);

                self::assertSame(0, $summary['repaired']);
                self::assertSame($contents, \file_get_contents($outside));
            } finally {
                \unlink($outside);
            }
        }

        public function testFieldFolderFollowsTheProtectionOfItsView(): void
        {
            $dir = $this->makeDir('field');
            $options = PackedDataHelper::encodePackedData(['upload_directory' => '{CBSite}/' . $this->base . '/field']);

            UploadDirectoryProtectionAuditHelper::repair(
                $this->database([$this->form(7, '', 1)], [['form_id' => 7, 'options' => $options]])
            );

            self::assertStringContainsString('Require all denied', (string) \file_get_contents($dir . '/.htaccess'));
        }

        public function testUpdateCreatesOnlyMissingGuardsOfProtectedViews(): void
        {
            $missing = $this->makeDir('missing');
            $existing = $this->makeDir('existing');
            $open = $this->makeDir('unprotected');
            \file_put_contents($existing . '/.htaccess', "Options -Indexes\n");

            $result = UploadDirectoryProtectionAuditHelper::protectMissingGuards($this->database([
                $this->form(1, '{CBSite}/' . $this->base . '/missing|{userid}', 1),
                $this->form(2, '{CBSite}/' . $this->base . '/existing', 1),
                $this->form(3, '{CBSite}/' . $this->base . '/unprotected', 0),
                $this->form(4, '{CBSite}/' . $this->base . '/absent', 1),
            ]));

            self::assertSame([$missing . '/.htaccess'], $result['created']);
            self::assertSame([], $result['warnings']);
            self::assertStringContainsString('Require all denied', (string) \file_get_contents($missing . '/.htaccess'));
            self::assertSame("Options -Indexes\n", \file_get_contents($existing . '/.htaccess'));
            self::assertFileDoesNotExist($open . '/.htaccess');
            self::assertDirectoryDoesNotExist(JPATH_SITE . '/' . $this->base . '/absent');
        }

        public function testUpdateIgnoresFoldersOutsideTheSite(): void
        {
            $outside = \sys_get_temp_dir() . '/cbng-outside-' . \bin2hex(\random_bytes(4));
            \mkdir($outside);

            try {
                $result = UploadDirectoryProtectionAuditHelper::protectMissingGuards(
                    $this->database([$this->form(1, $outside, 1)])
                );

                self::assertSame([], $result['created']);
                self::assertFileDoesNotExist($outside . '/.htaccess');
            } finally {
                $this->removeTree($outside);
            }
        }

        public function testNeitherUpdateNorRepairWritesAGuardAtTheSiteRoot(): void
        {
            $target = JPATH_SITE . '/.htaccess';
            $original = \is_file($target) ? \file_get_contents($target) : false;

            foreach (['{CBSite}', '{CBSite}/{userid}', '{CBSite}|{userid}', '{CBSite}/' . $this->base . '/..'] as $directory) {
                $db = $this->database([$this->form(15, $directory, 1)]);
                $result = UploadDirectoryProtectionAuditHelper::protectMissingGuards($db);
                $repair = UploadDirectoryProtectionAuditHelper::repair($db);

                self::assertSame([], $result['created'], $directory);
                self::assertSame(0, $repair['repaired'], $directory);
                self::assertSame(0, $repair['issues'], $directory);
            }

            self::assertSame($original, \is_file($target) ? \file_get_contents($target) : false);
        }

        public function testUpdateReportsADatabaseFailureWithoutThrowing(): void
        {
            $result = UploadDirectoryProtectionAuditHelper::protectMissingGuards(new UploadProtectionDatabase([], [], true));

            self::assertSame([], $result['created']);
            self::assertNotEmpty($result['warnings']);
        }

        public function testInstallerRunsTheUpdateStepAndReportsFailuresAsWarnings(): void
        {
            $script = (string) \file_get_contents(\dirname(__DIR__, 4) . '/script.php');

            self::assertStringContainsString("require_once \$helperBasePath . '/Audit/UploadDirectoryProtectionAuditHelper.php'", $script);
            self::assertStringContainsString("require_once \$helperBasePath . '/ContentbuilderngHelper.php'", $script);
            self::assertStringContainsString("require_once \$serviceBasePath . '/PathService.php'", $script);
            self::assertMatchesRegularExpression(
                '/if \(\$type === \'update\'\) \{.*?\$this->protectExistingUploadDirectories\(\);\s*\}/s',
                $script
            );
            self::assertMatchesRegularExpression(
                '/INSTALLER_UPLOAD_PROTECTION_FAILED.*?Log::WARNING/s',
                $script
            );
        }

        /** @return array<string, int|string> */
        private function form(int $id, string $directory, int $protect): array
        {
            return ['id' => $id, 'upload_directory' => $directory, 'protect_upload_directory' => $protect];
        }

        /**
         * @param array<int, array<string, int|string>> $forms
         * @param array<int, array<string, int|string>> $elements
         */
        private function database(array $forms, array $elements = []): UploadProtectionDatabase
        {
            return new UploadProtectionDatabase($forms, $elements);
        }

        private function makeDir(string $name): string
        {
            $path = JPATH_SITE . '/' . $this->base . '/' . $name;
            \mkdir($path, 0777, true);

            return (string) \realpath($path);
        }

        private function removeTree(string $path): void
        {
            if (!\is_dir($path)) {
                return;
            }

            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($items as $item) {
                $item->isDir() ? \rmdir($item->getPathname()) : \unlink($item->getPathname());
            }

            \rmdir($path);
        }
    }

    final class UploadProtectionDatabase implements DatabaseInterface
    {
        private string $table = '';

        /**
         * @param array<int, array<string, int|string>> $forms
         * @param array<int, array<string, int|string>> $elements
         */
        public function __construct(
            private readonly array $forms,
            private readonly array $elements,
            private readonly bool $failRead = false
        ) {
        }

        public function getQuery(bool $new = false): UploadProtectionQuery
        {
            return new UploadProtectionQuery();
        }

        public function getPrefix(): string
        {
            return 'joom_';
        }

        public function getTableColumns(string $table, bool $type = true): array
        {
            return [];
        }

        public function getTableList(): array
        {
            return [];
        }

        public function quoteName(array|string $name, array|string|null $as = null): array|string
        {
            if (\is_array($name)) {
                return \array_map(fn(string $item): string => (string) $this->quoteName($item), $name);
            }

            return '`' . $name . '`';
        }

        public function quote(mixed $value): string
        {
            return "'" . (string) $value . "'";
        }

        public function setQuery(QueryInterface|string $query): self
        {
            $this->table = $query instanceof UploadProtectionQuery ? $query->table : '';

            return $this;
        }

        public function execute(): void
        {
        }

        /** @return array<int, array<string, int|string>> */
        public function loadAssocList(): array
        {
            if ($this->failRead) {
                throw new \RuntimeException('Database unavailable');
            }

            return \str_contains($this->table, 'elements') ? $this->elements : $this->forms;
        }
    }

    final class UploadProtectionQuery implements QueryInterface
    {
        public string $table = '';

        public function select(array|string $columns): self
        {
            return $this;
        }

        public function from(string $table): self
        {
            $this->table = $table;

            return $this;
        }

        public function where(string $condition): self
        {
            return $this;
        }
    }
}
