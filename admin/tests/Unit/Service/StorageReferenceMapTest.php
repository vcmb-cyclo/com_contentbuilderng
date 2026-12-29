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

use CB\Component\Contentbuilderng\Administrator\Service\StorageReferenceMap;
use PHPUnit\Framework\TestCase;

final class StorageReferenceMapTest extends TestCase
{
    public function testViewFollowsRecreatedStorageAndFields(): void
    {
        $map = new StorageReferenceMap([10 => 42], [100 => 500, 101 => 501]);

        [$form] = $map->remapForms([[
            'id' => 1,
            'name' => 'contact',
            'type' => 'com_contentbuilderng',
            'reference_id' => '10',
            'title_field' => 100,
            'initial_sort_order' => '101',
            'initial_sort_order2' => '-1',
            'initial_sort_order3' => 'Rand',
            'registration_email_field' => '',
        ]]);

        self::assertSame(42, $form['reference_id']);
        self::assertSame(500, $form['title_field']);
        self::assertSame(501, $form['initial_sort_order']);
        self::assertSame('-1', $form['initial_sort_order2']);
        self::assertSame('Rand', $form['initial_sort_order3']);
        self::assertSame('', $form['registration_email_field']);
        self::assertSame([1], $map->movedFormIds());

        $elements = $map->remapElements([
            ['form_id' => 1, 'reference_id' => 100],
            ['form_id' => 1, 'reference_id' => 999],
        ]);
        self::assertSame([['form_id' => 1, 'reference_id' => 500]], $elements);
        self::assertSame(['contact' => 1], $map->skippedElements());

        self::assertSame(
            [['form_id' => 1, 'element_id' => 501]],
            $map->remapResourceAccess([['form_id' => 1, 'element_id' => '101']])
        );
    }

    public function testBreezingFormsViewsKeepTheirReferences(): void
    {
        $map = new StorageReferenceMap([10 => 42], [100 => 500]);
        $forms = [['id' => 1, 'type' => 'com_breezingformsng', 'reference_id' => 10, 'title_field' => 100]];
        $elements = [['form_id' => 1, 'reference_id' => 100]];

        self::assertSame($forms, $map->remapForms($forms));
        self::assertSame($elements, $map->remapElements($elements));
        self::assertSame([], $map->movedFormIds());
    }

    public function testUnchangedStorageKeepsElementsWithUnknownFields(): void
    {
        $map = new StorageReferenceMap([10 => 10], [100 => 100]);
        $map->remapForms([['id' => 1, 'name' => 'a', 'type' => 'com_contentbuilderng', 'reference_id' => 10]]);
        $elements = [['form_id' => 1, 'reference_id' => 999]];

        self::assertSame($elements, $map->remapElements($elements));
        self::assertSame([], $map->skippedElements());
        self::assertSame([], $map->changedFieldIds());
    }
}
