<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Site;

use PHPUnit\Framework\TestCase;

final class ListModelFilterRequestTest extends TestCase
{
    public function testMalformedFilterIsRefusedBeforeItReachesTheSession(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 4) . '/site/src/Model/ListModel.php');
        $guard = strpos($source, 'array_filter($filters, is_scalar(...)) !== $filters');
        $store = strpos($source, "set('com_contentbuilderng.filter.' . \$this->_id, \$filters)");

        self::assertIsInt($guard);
        self::assertIsInt($store);
        self::assertLessThan($store, $guard);
    }
}
