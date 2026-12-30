<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Installer;

use CB\Component\Contentbuilderng\Administrator\Service\InstallSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The screen shown at the end of an installation or update.
 */
final class InstallSummaryScreenTest extends TestCase
{
    private const LINKS = [
        'logo' => '/media/com_contentbuilderng/images/piranha_50x500_blanc.png',
        'views' => 'index.php?option=com_contentbuilderng&view=forms',
        'wizard' => 'index.php?option=com_contentbuilderng&view=storagewizard',
        'site' => 'https://breezingforms-ng.vcmb.fr',
        'support' => 'https://github.com/vcmb-cyclo/com_contentbuilderng/issues',
    ];

    private static function root(): string
    {
        return \dirname(__DIR__, 4);
    }

    public function testTheNotesOfTheInstalledVersionComeFromTheShippedReleaseNotes(): void
    {
        $changelog = '<changelogs><changelog><version>2.0.0</version><fix><item>Newer.</item></fix></changelog>'
            . '<changelog><version>1.0.0</version><addition><item> One. </item><item>Two.</item></addition>'
            . '<note><item>Read.</item></note><security><item>Safe.</item></security></changelog></changelogs>';

        self::assertSame(
            ['security' => ['Safe.'], 'addition' => ['One.', 'Two.'], 'note' => ['Read.']],
            InstallSummary::releaseNotes($changelog, '1.0.0')
        );
        self::assertSame([], InstallSummary::releaseNotes($changelog, '3.0.0'));
        self::assertSame([], InstallSummary::releaseNotes('not xml', '1.0.0'));
        self::assertSame([], InstallSummary::releaseNotes('<changelogs/>', '1.0.0'));
        self::assertSame([], InstallSummary::releaseNotes('<other/>', '1.0.0'));
    }

    public function testPackageNotesStayInsideTheLocalPackage(): void
    {
        $directory = sys_get_temp_dir() . '/cbng-notes-' . bin2hex(random_bytes(6));
        mkdir($directory);
        mkdir($directory . '/package');
        $notes = $directory . '/package/com_contentbuilderng_changelog.xml';
        $outside = $directory . '/outside.xml';
        $xml = '<changelogs><changelog><version>1.0.0</version><fix><item>Fixed.</item></fix></changelog></changelogs>';

        try {
            file_put_contents($notes, $xml);
            self::assertSame(['fix' => ['Fixed.']], InstallSummary::packageReleaseNotes($directory . '/package', '1.0.0'));
            unlink($notes);
            self::assertSame([], InstallSummary::packageReleaseNotes($directory . '/package', '1.0.0'));
            file_put_contents($outside, $xml);
            symlink($outside, $notes);
            self::assertSame([], InstallSummary::packageReleaseNotes($directory . '/package', '1.0.0'));
            self::assertSame([], InstallSummary::packageReleaseNotes('https://example.invalid/package', '1.0.0'));
        } finally {
            if (is_link($notes) || is_file($notes)) {
                unlink($notes);
            }
            if (is_file($outside)) {
                unlink($outside);
            }
            rmdir($directory . '/package');
            rmdir($directory);
        }
    }

    public function testTheReleaseNotesOfTheProjectCanBeRead(): void
    {
        $changelog = file_get_contents(self::root() . '/com_contentbuilderng_changelog.xml');
        self::assertIsString($changelog);
        self::assertNotEmpty(InstallSummary::releaseNotes($changelog, '6.1.23'));
    }

    public function testTheScreenShowsStatesWizardAndButtonsEscaped(): void
    {
        $html = InstallSummary::render(
            '1.0.0 <x>',
            [['name' => 'Plugin <b>', 'enabled' => true], ['name' => 'Other', 'enabled' => false]],
            ['fix' => ['Fixed <script>.'], 'change' => ['Changed.']],
            static fn (string $key): string => $key,
            self::LINKS
        );

        self::assertStringContainsString('piranha_50x500_blanc.png', $html);
        self::assertStringContainsString('1.0.0 &lt;x&gt;', $html);
        self::assertStringContainsString('Plugin &lt;b&gt;', $html);
        self::assertStringContainsString('bg-success">COM_CONTENTBUILDERNG_INSTALL_SUMMARY_ENABLED', $html);
        self::assertStringContainsString('bg-secondary">COM_CONTENTBUILDERNG_INSTALL_SUMMARY_DISABLED', $html);
        self::assertStringContainsString('Fixed &lt;script&gt;.', $html);
        self::assertStringContainsString('style="color:#fff!important;background-color:#2f70b9!important"', $html);
        self::assertStringContainsString('INSTALL_SUMMARY_WIZARD<', $html);
        self::assertStringContainsString('view=storagewizard"', $html);
        self::assertStringContainsString('view=forms"', $html);
        self::assertSame(2, substr_count($html, 'rel="noopener noreferrer"'));
        // Readable in the message area of the installer, which colours its links.
        self::assertSame(4, substr_count($html, '<a class="btn text-white '));
        self::assertSame(substr_count($html, '<div'), substr_count($html, '</div>'));
    }

    public function testWithoutNotesNorPluginsTheirTitlesAreLeftOut(): void
    {
        $html = InstallSummary::render('1.0.0', [], [], static fn (string $key): string => $key, self::LINKS);

        self::assertStringNotContainsString('INSTALL_SUMMARY_NEWS', $html);
        self::assertStringNotContainsString('INSTALL_SUMMARY_EXTENSIONS', $html);
        self::assertStringContainsString('INSTALL_SUMMARY_WIZARD', $html);
    }

    public function testTheInstallerShowsItAfterASuccessAndThePackageShipsTheNotes(): void
    {
        $script = file_get_contents(self::root() . '/script.php');
        self::assertIsString($script);
        // After the failure branch, which throws; never for an uninstallation nor outside the administrator.
        $failure = strpos($script, "'COM_CONTENTBUILDERNG_INSTALLER_ERROR_POSTFLIGHT_FAILED'");
        $call = strpos($script, "\$this->showInstallSummary(\$parent);");
        self::assertIsInt($failure);
        self::assertIsInt($call);
        self::assertGreaterThan($failure, $call);
        self::assertStringContainsString(
            "if (in_array(\$type, ['install', 'update', 'discover_install'], true)) {\n                    \$this->showInstallSummary(\$parent);",
            $script
        );

        $method = substr($script, (int) strpos($script, 'private function showInstallSummary'), 2500);
        self::assertStringContainsString("isClient('administrator')", $method);
        self::assertStringContainsString('catch (\\Throwable $e)', $method);
        self::assertStringContainsString("require_once \$serviceBasePath . '/InstallSummary.php';", $script);

        $build = file_get_contents(self::root() . '/scripts/build-package.sh');
        self::assertIsString($build);
        self::assertStringContainsString('cp "${root_dir}/com_contentbuilderng_changelog.xml" "${package_dir}/"', $build);
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        foreach (['de-DE', 'en-GB', 'fr-FR'] as $tag) {
            yield $tag => [$tag];
        }
    }

    #[DataProvider('languages')]
    public function testTheTextsAreTranslated(string $tag): void
    {
        $strings = parse_ini_file(self::root() . '/admin/language/' . $tag . '/com_contentbuilderng.ini');
        self::assertIsArray($strings);

        $keys = [
            'EXTENSIONS', 'ENABLED', 'DISABLED', 'NEWS', 'SECURITY', 'ADDITION', 'CHANGE', 'FIX', 'NOTE',
            'WIZARD', 'WIZARD_BUTTON', 'VIEWS_BUTTON', 'SITE_BUTTON', 'SUPPORT_BUTTON', 'UNAVAILABLE',
        ];

        foreach ($keys as $key) {
            self::assertNotEmpty($strings['COM_CONTENTBUILDERNG_INSTALL_SUMMARY_' . $key] ?? '', $key);
        }
    }
}
