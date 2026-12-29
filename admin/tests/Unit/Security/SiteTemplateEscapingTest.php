<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;

/**
 * Source checks: frontend templates escape request values and plain-text titles they print.
 */
final class SiteTemplateEscapingTest extends TestCase
{
    private const TMPL_INPUT = "\\CB\\Component\\Contentbuilderng\\Administrator\\Helper\\RuntimeContextHelper::getApplication()->getInput()->get('tmpl', '', 'string')";

    private static function source(string $relativePath): string
    {
        $source = \file_get_contents(\dirname(__DIR__, 4) . '/' . $relativePath);
        self::assertIsString($source, 'Unable to read ' . $relativePath);

        return $source;
    }

    /** @return iterable<string, array{string, int}> */
    public static function tmplHiddenFieldFiles(): iterable
    {
        yield 'edit' => ['site/tmpl/edit/default.php', 3];
        yield 'list' => ['site/tmpl/list/default.php', 1];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tmplHiddenFieldFiles')]
    public function testTmplHiddenFieldIsEscaped(string $file, int $expected): void
    {
        $source = self::source($file);

        self::assertStringNotContainsString('value="<?php echo ' . self::TMPL_INPUT . '; ?>"', $source);
        self::assertSame(
            $expected,
            \substr_count($source, 'value="<?php echo htmlspecialchars(' . self::TMPL_INPUT . ", ENT_QUOTES, 'UTF-8'); ?>\"")
        );
    }

    /** @return iterable<string, array{string}> */
    public static function previewTemplates(): iterable
    {
        yield 'details' => ['site/tmpl/details/default.php'];
        yield 'edit' => ['site/tmpl/edit/default.php'];
        yield 'list' => ['site/tmpl/list/default.php'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('previewTemplates')]
    public function testAdminReturnLinkIsEscaped(string $file): void
    {
        $source = self::source($file);

        self::assertStringNotContainsString('href="<?php echo $adminReturnUrl; ?>"', $source);
        self::assertStringContainsString("href=\"<?php echo htmlspecialchars(\$adminReturnUrl, ENT_QUOTES, 'UTF-8'); ?>\"", $source);
    }

    public function testPrintLayoutEscapesTitleAndAuthors(): void
    {
        $source = self::source('site/tmpl/details/print.php');

        foreach (['page_title', 'created_by', 'modified_by'] as $property) {
            self::assertStringNotContainsString('<?php echo $this->' . $property . '; ?>', $source);
            self::assertStringContainsString('<?php echo $this->escape((string) $this->' . $property . '); ?>', $source);
        }
    }

    public function testPublicFormsEscapesTheDocumentTitle(): void
    {
        $source = self::source('site/tmpl/publicforms/default.php');

        self::assertStringNotContainsString('echo $app->getDocument()->getTitle();', $source);
        self::assertStringNotContainsString('echo $document->getTitle();', $source);
        self::assertStringContainsString('echo $this->escape((string) $document->getTitle());', $source);
    }
}
