<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Joomla has not registered the component namespace while the installer script
 * runs, so script.php must load every helper its services rely on.
 */
final class InstallerScriptClassLoadingTest extends TestCase
{
    public function testInstallerServicesOnlyUseLoadedComponentClasses(): void
    {
        $root = \dirname(__DIR__, 3);
        preg_match_all(
            '#require_once \$(helper|service)BasePath \. \'/(\w+)\.php\'#',
            (string) file_get_contents($root . '/script.php'),
            $matches,
            PREG_SET_ORDER
        );
        self::assertNotEmpty($matches);

        $loaded = array_column($matches, 2);

        foreach ($matches as [, $kind, $class]) {
            if ($kind !== 'service') {
                continue;
            }

            $source = (string) file_get_contents($root . '/admin/src/Service/' . $class . '.php');
            preg_match_all('#^use CB\\\\[\w\\\\]+\\\\(\w+);#m', $source, $imports);
            preg_match_all('#require_once __DIR__ \. \'[/.\w]*/(\w+)\.php\'#', $source, $ownRequires);

            self::assertSame(
                [],
                array_values(array_diff($imports[1], $loaded, $ownRequires[1])),
                $class . ' uses classes that are not loaded during installation.'
            );
        }
    }
}
