<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

final class AdminBreadcrumbLinksTest extends TestCase
{
    public function testIntermediateTitleLevelsLinkBackToTheirScreen(): void
    {
        $root = \dirname(__DIR__, 4) . '/admin/src/View/';
        $links = [
            'Form' => ["'COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_FORMS'), 'index.php?option=com_contentbuilderng&view=forms'"],
            'Storage' => ["'COM_CONTENTBUILDERNG_STORAGES'), 'index.php?option=com_contentbuilderng&view=storages'"],
            'Users' => [
                "'COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_FORMS'), 'index.php?option=com_contentbuilderng&view=forms'",
                "'index.php?option=com_contentbuilderng&task=form.edit&id=' . \$formId",
            ],
            'User' => [
                "'COM_CONTENTBUILDERNG_ABOUT_CONFIG_SECTION_FORMS'), 'index.php?option=com_contentbuilderng&view=forms'",
                "'index.php?option=com_contentbuilderng&task=form.edit&id=' . \$formId",
                "'index.php?option=com_contentbuilderng&view=users'",
            ],
            'Dashboard' => ["'COM_CONTENTBUILDERNG_ABOUT'), 'index.php?option=com_contentbuilderng&view=dashboard'"],
            'Titleset' => ["'COM_CONTENTBUILDERNG_ABOUT'), 'index.php?option=com_contentbuilderng&view=dashboard'"],
            'Titlesets' => ["'COM_CONTENTBUILDERNG_ABOUT'), 'index.php?option=com_contentbuilderng&view=dashboard'"],
            'Configtransfer' => ["'COM_CONTENTBUILDERNG_ABOUT'), 'index.php?option=com_contentbuilderng&view=dashboard'"],
        ];

        foreach ($links as $view => $expectedLinks) {
            $source = (string) \file_get_contents($root . $view . '/HtmlView.php');
            foreach ($expectedLinks as $expected) {
                self::assertStringContainsString($expected, $source, $view);
            }
        }
    }

    public function testRootLevelLinksToTheDashboardOnEveryScreen(): void
    {
        $root = \dirname(__DIR__, 4) . '/admin/';

        foreach (\glob($root . 'src/View/*/HtmlView.php') ?: [] as $file) {
            self::assertStringNotContainsString("Text::_('COM_CONTENTBUILDERNG') . ' › '", (string) \file_get_contents($file), $file);
        }

        foreach (['en-GB', 'fr-FR', 'de-DE'] as $language) {
            $ini = (string) \file_get_contents($root . 'language/' . $language . '/com_contentbuilderng.ini');
            self::assertMatchesRegularExpression(
                '/^COM_CONTENTBUILDERNG_CATEGORIES_TITLE="<a href=\'index\.php\?option=com_contentbuilderng&amp;view=dashboard\'>ContentBuilder NG<\/a> ›/m',
                $ini,
                $language
            );
        }
    }
}
