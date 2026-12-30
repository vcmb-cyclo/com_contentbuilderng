<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Administrator\Service;

\defined('_JEXEC') or die('Restricted access');

/**
 * The screen shown at the end of an installation or update: what is installed, what is new in
 * this version and where to start.
 */
final class InstallSummary
{
    /** Category of the release notes, with the colour of its label. */
    private const CATEGORIES = [
        'security' => 'bg-danger',
        'addition' => 'bg-success',
        'change' => 'bg-primary text-white',
        'fix' => 'bg-warning text-dark',
        'note' => 'bg-info text-dark',
    ];

    /** @return array<string, list<string>> */
    public static function packageReleaseNotes(string $source, string $version): array
    {
        $path = self::changelogPath($source);

        if ($path === null) {
            return [];
        }

        $contents = file_get_contents($path);

        return $contents === false ? [] : self::releaseNotes($contents, $version);
    }

    /**
     * A canonical local file directly inside the package, never a stream URL
     * or a symlink escaping the package directory.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     */
    private static function changelogPath(string $source): ?string
    {
        $directory = realpath($source);

        if ($directory === false || !is_dir($directory)) {
            return null;
        }

        $expected = $directory . DIRECTORY_SEPARATOR . 'com_contentbuilderng_changelog.xml';
        $path = realpath($expected);

        return $path === $expected && is_file($path) && is_readable($path) ? $path : null;
    }

    /**
     * @param string $changelog The release notes of the package, in the format of Joomla
     *
     * @return array<string, list<string>> Items by category, empty when the version has none
     */
    public static function releaseNotes(string $changelog, string $version): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($changelog, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            return [];
        }

        foreach ($xml->xpath('/changelogs/changelog') ?: [] as $entry) {
            if (trim((string) $entry->version) !== $version) {
                continue;
            }

            $notes = [];

            foreach (array_keys(self::CATEGORIES) as $category) {
                foreach ($entry->xpath($category . '/item') ?: [] as $item) {
                    $notes[$category][] = trim((string) $item);
                }
            }

            return $notes;
        }

        return [];
    }

    /**
     * @param list<array{name: string, enabled: bool}> $extensions
     * @param array<string, list<string>>              $notes
     * @param callable(string): string                 $text  Translates a key
     * @param array{logo: string, views: string, wizard: string, site: string, support: string} $links
     */
    public static function render(
        string $version,
        array $extensions,
        array $notes,
        callable $text,
        array $links
    ): string {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $t = static fn (string $key): string => $escape($text('COM_CONTENTBUILDERNG_INSTALL_SUMMARY_' . $key));

        $html = '<div class="card my-3 cbng-install-summary"><div class="card-body"><div class="row g-4">'
            . '<div class="col-md-3 text-center">'
            . '<img src="' . $escape($links['logo']) . '" alt="ContentBuilder NG" class="img-fluid" style="max-width:140px">'
            . '<p class="h5 mt-3">ContentBuilder NG<br><span class="text-nowrap">' . $escape($version) . '</span></p>'
            . '</div><div class="col-md-9">';

        if ($extensions !== []) {
            $html .= '<h2 class="h5">' . $t('EXTENSIONS') . '</h2><ul class="list-unstyled">';

            foreach ($extensions as $extension) {
                $html .= '<li class="mb-1">' . $escape($extension['name']) . ' <span class="badge '
                    . ($extension['enabled'] ? 'bg-success">' . $t('ENABLED') : 'bg-secondary">' . $t('DISABLED'))
                    . '</span></li>';
            }

            $html .= '</ul>';
        }

        if ($notes !== []) {
            $html .= '<h2 class="h5 mt-4">' . $t('NEWS') . '</h2><ul class="list-unstyled">';

            foreach (self::CATEGORIES as $category => $colour) {
                foreach ($notes[$category] ?? [] as $item) {
                    $html .= '<li class="mb-1"><span class="badge ' . $colour . ' me-2"'
                        . ($category === 'change' ? ' style="color:#fff!important;background-color:#2f70b9!important"' : '') . '>'
                        . $t(strtoupper($category)) . '</span><span lang="en">' . $escape($item) . '</span></li>';
                }
            }

            $html .= '</ul>';
        }

        // The message area of the installer colours its links: the buttons keep their own text colour.
        // It also puts an icon before an external link, which makes that button taller: one height for all.
        $button = static fn (string $url, string $label, string $class, bool $external): string =>
            '<a class="btn text-white text-decoration-none d-inline-flex align-items-center ' . $class
            . '" style="height:2rem" href="' . $escape($url) . '"'
            . ($external ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . $label . '</a>';

        return $html
            . '<div class="alert alert-info mt-4"><p class="mb-2">' . $t('WIZARD') . '</p>'
            . $button($links['wizard'], $t('WIZARD_BUTTON'), 'btn-primary btn-sm', false) . '</div>'
            . '<div class="d-flex flex-wrap gap-2">'
            . $button($links['views'], $t('VIEWS_BUTTON'), 'btn-primary btn-sm', false)
            . $button($links['site'], $t('SITE_BUTTON'), 'btn-secondary btn-sm', true)
            . $button($links['support'], $t('SUPPORT_BUTTON'), 'btn-secondary btn-sm', true)
            . '</div></div></div></div></div>';
    }
}
