<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\View;

use PHPUnit\Framework\TestCase;

final class FormEditorAssetGraphTest extends TestCase
{
    public function testTheEditorDependencyGraphIsAcyclicAndRegistersItsImports(): void
    {
        $registry = json_decode((string) file_get_contents(\dirname(__DIR__, 4) . '/media/joomla.asset.json'), true, 512, JSON_THROW_ON_ERROR);
        $assets = [];

        foreach ($registry['assets'] as $asset) {
            if ($asset['type'] === 'script') {
                $assets[$asset['name']] = $asset;
            }
        }

        $visited = [];
        $active = [];
        $visit = function (string $name) use (&$visit, &$visited, &$active, $assets): void {
            self::assertArrayNotHasKey($name, $active, 'Circular Web Asset Manager dependency at ' . $name);
            if (isset($visited[$name]) || !isset($assets[$name])) {
                return;
            }

            $active[$name] = true;
            foreach ($assets[$name]['dependencies'] ?? [] as $dependency) {
                $visit($dependency);
            }
            unset($active[$name]);
            $visited[$name] = true;
        };
        $visit('com_contentbuilderng.form-edit-init');

        foreach ($assets as $name => $asset) {
            if (str_starts_with($name, 'com_contentbuilderng.form-edit-') && !empty($asset['importmap'])) {
                self::assertArrayHasKey($name, $visited, 'Missing import-map registration for ' . $name);
            }
        }
    }
}
