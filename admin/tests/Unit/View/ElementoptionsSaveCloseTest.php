<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

final class ElementoptionsSaveCloseTest extends TestCase
{
    private static function read(string $path): string
    {
        $contents = \file_get_contents(\dirname(__DIR__, 4) . '/' . $path);
        self::assertIsString($contents);

        return $contents;
    }

    public function testApplyKeepsWindowOpenAndSaveClosesIt(): void
    {
        $controller = self::read('admin/src/Controller/ElementoptionsController.php');

        self::assertMatchesRegularExpression('/public function apply\(\)\s*\{\s*\$this->storeAndRedirect\(false\);/', $controller);
        self::assertMatchesRegularExpression('/public function save\(\)\s*\{\s*\$this->storeAndRedirect\(true\);/', $controller);
        self::assertMatchesRegularExpression('/function storeAndRedirect\(bool \$closeWindow\): void\s*\{\s*\$this->checkToken\(\);/', $controller);
        self::assertStringContainsString("\$closeWindow && \$saved ? '&close=1' : ''", $controller);
        self::assertStringContainsString('use ComponentAccessTrait;', $controller);
    }

    public function testTemplateOffersNativeSaveAndSaveCloseButtons(): void
    {
        $template = self::read('admin/tmpl/elementoptions/default.php');

        self::assertStringContainsString("value='elementoptions.apply';", $template);
        self::assertStringContainsString("Text::_('JTOOLBAR_APPLY')", $template);
        self::assertStringContainsString("value='elementoptions.save';", $template);
        self::assertStringContainsString("Text::_('JTOOLBAR_SAVE')", $template);
        self::assertStringContainsString("taskField.value = 'elementoptions.apply';", $template);
        self::assertStringContainsString("HTMLHelper::_('form.token')", $template);
        self::assertMatchesRegularExpression(
            "/if \(\\\$this->closeWindow\) \{\s*\\\$wa->useScript\('com_contentbuilderng.elementoptions-close'\);/",
            $template
        );
    }

    public function testCloseScriptIsRegisteredAndUsesModalDismissButton(): void
    {
        $assets = \json_decode(self::read('media/joomla.asset.json'), true, 512, JSON_THROW_ON_ERROR);
        $uris = [];

        foreach ($assets['assets'] as $asset) {
            $uris[$asset['name'] . ':' . $asset['type']] = $asset['uri'];
        }

        self::assertSame(
            'com_contentbuilderng/elementoptions-close.js',
            $uris['com_contentbuilderng.elementoptions-close:script'] ?? null
        );

        $script = self::read('media/js/elementoptions-close.js');
        self::assertStringContainsString("frame.closest('.modal')", $script);
        self::assertStringContainsString('[data-bs-dismiss="modal"]', $script);
        self::assertStringNotContainsString('jQuery', $script);
    }
}
