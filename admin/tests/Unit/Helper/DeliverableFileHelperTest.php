<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Helper;

use CB\Component\Contentbuilderng\Administrator\Helper\DeliverableFileHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3) . '/src/Helper/DeliverableFileHelper.php';

final class DeliverableFileHelperTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function names(): iterable
    {
        yield 'pdf' => ['/site/uploads/report.pdf', true];
        yield 'upper case extension' => ['/site/uploads/Photo.JPG', true];
        yield 'configuration' => ['/site/configuration.php', false];
        yield 'executable behind a document extension' => ['/site/uploads/shell.php.pdf', false];
        yield 'document behind an executable extension' => ['/site/uploads/report.pdf.php', false];
        yield 'phar' => ['/site/uploads/tool.phar', false];
        yield 'htaccess' => ['/site/uploads/.htaccess', false];
        yield 'hidden document' => ['/site/uploads/.report.pdf', false];
        yield 'no extension' => ['/site/uploads/README', false];
        yield 'svg can carry script' => ['/site/uploads/logo.svg', false];
        yield 'html' => ['/site/uploads/page.html', false];
        yield 'windows separator' => ['C:\\site\\uploads\\report.pdf', true];
        yield 'empty' => ['', false];
    }

    #[DataProvider('names')]
    public function testOnlyPlainDocumentsAndMediaAreDeliverable(string $path, bool $expected): void
    {
        self::assertSame($expected, DeliverableFileHelper::hasDeliverableName($path));
    }

    public function testMailAttachmentsAndDownloadsUseTheSameCheck(): void
    {
        $root = \dirname(__DIR__, 4);

        foreach (['site/src/Model/EditModel.php', 'plugins/content/contentbuilderng_download/src/Extension/ContentbuilderngDownload.php'] as $file) {
            $source = \file_get_contents($root . '/' . $file);
            self::assertIsString($source);
            self::assertStringContainsString('DeliverableFileHelper::isDeliverable(', $source, $file);
        }

        $editModel = (string) \file_get_contents($root . '/site/src/Model/EditModel.php');
        self::assertStringNotContainsString('file_exists(trim($att', $editModel);
    }
}
