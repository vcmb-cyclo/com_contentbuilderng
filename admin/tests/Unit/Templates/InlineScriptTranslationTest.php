<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;

/**
 * A translation echoed raw inside inline JavaScript breaks the script as soon
 * as it contains a quote (French: « l'enregistrement »). Inside <script>
 * blocks, translations must come from Joomla.Text._() (registered with
 * Text::script()) or be passed through json_encode().
 */
final class InlineScriptTranslationTest extends TestCase
{
    private const DIRECTORIES = ['admin/tmpl', 'site/tmpl'];

    private const FIXED_TEMPLATES = [
        'site/tmpl/details/default.php' => ['COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE'],
        'site/tmpl/edit/default.php' => ['COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE'],
        'admin/tmpl/list/default.php' => ['COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE'],
        'admin/tmpl/list/select.php' => ['COM_CONTENTBUILDERNG_CONFIRM_DELETE_MESSAGE'],
        'admin/tmpl/configtransfer/default.php' => [
            'COM_CONTENTBUILDERNG_NOT_AVAILABLE',
            'COM_CONTENTBUILDERNG_ABOUT_IMPORT_STORAGE_CONTENT',
            'COM_CONTENTBUILDERNG_ABOUT_IMPORT_STORAGE_CONTENT_NOT_AVAILABLE',
            'COM_CONTENTBUILDERNG_ABOUT_IMPORT_STORAGE_CONTENT_NOT_AVAILABLE_EXTERNAL',
        ],
    ];

    private string $root;

    protected function setUp(): void
    {
        $this->root = \dirname(__DIR__, 4);
    }

    public function testInlineScriptsDoNotEchoRawTranslations(): void
    {
        $violations = [];

        foreach (self::DIRECTORIES as $directory) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->root . '/' . $directory, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }

                $relative = substr($file->getPathname(), \strlen($this->root) + 1);
                $source = (string) file_get_contents($file->getPathname());

                foreach ($this->rawTranslationsInScripts($source) as $line => $expression) {
                    $violations[] = $relative . ':' . $line . ' ' . $expression;
                }
            }
        }

        self::assertSame([], $violations, "Raw translations echoed inside inline JavaScript:\n" . implode("\n", $violations));
    }

    public function testFixedTemplatesRegisterTheirScriptTranslations(): void
    {
        foreach (self::FIXED_TEMPLATES as $relative => $keys) {
            $source = (string) file_get_contents($this->root . '/' . $relative);

            foreach ($keys as $key) {
                self::assertStringContainsString("Text::script('" . $key . "');", $source, $relative);
                self::assertStringContainsString("Joomla.Text._('" . $key . "')", $source, $relative);
            }
        }

        $edit = (string) file_get_contents($this->root . '/site/tmpl/edit/default.php');
        self::assertStringContainsString("\$wa->useScript('core');", $edit);
    }

    /**
     * @return array<int, string> Line number => offending PHP expression.
     */
    private function rawTranslationsInScripts(string $source): array
    {
        $found = [];

        preg_match_all('#<script\b[^>]*>(.*?)</script>#si', $source, $scripts, PREG_OFFSET_CAPTURE);

        foreach ($scripts[1] as [$body, $offset]) {
            preg_match_all('#<\?(?:php\s+echo|=)\s*([^?]*?Text::[^?]*?)\?>#', $body, $echoes, PREG_OFFSET_CAPTURE);

            foreach ($echoes[1] as [$expression, $position]) {
                $expression = trim($expression);

                if (str_starts_with($expression, 'json_encode(') || str_starts_with($expression, 'addslashes(')) {
                    continue;
                }

                $line = substr_count($source, "\n", 0, $offset + $position) + 1;
                $found[$line] = $expression;
            }
        }

        return $found;
    }
}
