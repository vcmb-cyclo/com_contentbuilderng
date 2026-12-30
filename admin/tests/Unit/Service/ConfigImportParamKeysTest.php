<?php

/**
 * @package     ContentBuilderNG
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Service;

use CB\Component\Contentbuilderng\Administrator\Service\ConfigImportService;
use PHPUnit\Framework\TestCase;

/**
 * A configuration import replaces only the options the component declares,
 * and refuses a file that does not say it is a ContentBuilder NG export.
 */
final class ConfigImportParamKeysTest extends TestCase
{
    public function testImportedComponentOptionsAreLimitedToTheDeclaredFields(): void
    {
        $keys = ConfigImportService::componentParamKeys(\dirname(__DIR__, 3) . '/config.xml');

        self::assertContains('default_list_limit', $keys);
        self::assertContains('enable_validations', $keys);
        self::assertNotContains('rules', $keys);
        self::assertNotContains('general', $keys, 'Fieldset names are not options.');
    }

    public function testMissingConfigFileGivesNoImportableOption(): void
    {
        self::assertSame([], ConfigImportService::componentParamKeys('/nonexistent/config.xml'));
    }

    public function testImportFiltersParamsAndRequiresTheExportFormat(): void
    {
        $root = \dirname(__DIR__, 4);
        $service = (string) \file_get_contents($root . '/admin/src/Service/ConfigImportService.php');
        $controller = (string) \file_get_contents($root . '/admin/src/Controller/DashboardController.php');

        self::assertStringContainsString('array_flip(self::componentParamKeys(', $service);
        self::assertStringContainsString("if (\$format !== 'cbng-config-export-v1') {", $controller);
        self::assertStringNotContainsString("\$format !== '' && \$format !== 'cbng-config-export-v1'", $controller);
    }
}
