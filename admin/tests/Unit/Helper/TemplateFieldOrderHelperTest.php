<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Helper;

use CB\Component\Contentbuilderng\Administrator\Helper\TemplateFieldOrderHelper;
use CB\Component\Contentbuilderng\Tests\Unit\Support\RecordingDatabase;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__) . '/Support/RecordingQuery.php';
require_once \dirname(__DIR__) . '/Support/RecordingDatabase.php';
require_once \dirname(__DIR__, 3) . '/src/Helper/TemplateFieldOrderHelper.php';

/**
 * Characterisation tests: they freeze the current behaviour, they do not judge it.
 */
final class TemplateFieldOrderHelperTest extends TestCase
{
    /** @param array<int|string,string> $names */
    private function form(array $names): object
    {
        return new class ($names) {
            /** @param array<int|string,string> $names */
            public function __construct(private array $names)
            {
            }

            /** @return array<int|string,string> */
            public function getElementNames(): array
            {
                return $this->names;
            }
        };
    }

    public function testReturnsSourceNamesInPublishedElementOrder(): void
    {
        $db = new RecordingDatabase();
        $db->queueResult(['b', 'a']);

        self::assertSame(
            ['b' => 'Beta', 'a' => 'Alpha'],
            TemplateFieldOrderHelper::getOrderedNames($db, 7, $this->form(['a' => 'Alpha', 'b' => 'Beta', 'c' => 'Gamma']))
        );
    }

    public function testQueryFiltersPublishedElementsOfTheFormAndOrdersThem(): void
    {
        $db = new RecordingDatabase();
        TemplateFieldOrderHelper::getOrderedNames($db, 7, $this->form([]));

        self::assertSame(
            ['select(`reference_id`) from(`#__contentbuilderng_elements`) where(`published` = 1)'
            . ' where(`form_id` = 7) order(`ordering` ASC, `id` ASC)'],
            $db->queries
        );
    }

    public function testElementsMissingFromTheSourceAreDropped(): void
    {
        $db = new RecordingDatabase();
        $db->queueResult(['gone', 'a']);

        self::assertSame(['a' => 'Alpha'], TemplateFieldOrderHelper::getOrderedNames($db, 1, $this->form(['a' => 'Alpha'])));
    }

    public function testSourceFieldsWithoutAnElementRowAreDropped(): void
    {
        $db = new RecordingDatabase();

        self::assertSame([], TemplateFieldOrderHelper::getOrderedNames($db, 1, $this->form(['a' => 'Alpha'])));
    }

    public function testNumericReferenceIdsAreMatchedAsStringKeys(): void
    {
        $db = new RecordingDatabase();
        $db->queueResult([12, '3']);

        $names = TemplateFieldOrderHelper::getOrderedNames($db, 1, $this->form([3 => 'Trois', 12 => 'Douze']));

        // PHP turns the numeric string keys back into integers.
        self::assertSame([12 => 'Douze', 3 => 'Trois'], $names);
    }

    public function testDuplicateReferenceIdsCollapseToTheFirstPosition(): void
    {
        $db = new RecordingDatabase();
        $db->queueResult(['a', 'b', 'a']);

        self::assertSame(
            ['a' => 'Alpha', 'b' => 'Beta'],
            TemplateFieldOrderHelper::getOrderedNames($db, 1, $this->form(['a' => 'Alpha', 'b' => 'Beta']))
        );
    }

    public function testUnicodeReferenceIdsAreKept(): void
    {
        $db = new RecordingDatabase();
        $db->queueResult(['prénom']);

        self::assertSame(['prénom' => 'Prénom'], TemplateFieldOrderHelper::getOrderedNames($db, 1, $this->form(['prénom' => 'Prénom'])));
    }

    public function testReferenceIdMatchingIsCaseSensitive(): void
    {
        $db = new RecordingDatabase();
        $db->queueResult(['A']);

        self::assertSame([], TemplateFieldOrderHelper::getOrderedNames($db, 1, $this->form(['a' => 'Alpha'])));
    }
}
