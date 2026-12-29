<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Service;

use CB\Component\Contentbuilderng\Administrator\Service\ListSupportService;
use CB\Component\Contentbuilderng\Tests\Unit\Support\RecordingDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__) . '/Support/RecordingQuery.php';
require_once \dirname(__DIR__) . '/Support/RecordingDatabase.php';
require_once \dirname(__DIR__, 3) . '/src/Helper/CastHelper.php';
require_once \dirname(__DIR__, 3) . '/src/Service/ListSupportService.php';

/**
 * Characterisation tests: they freeze the current behaviour, they do not judge it.
 */
final class ListSupportServiceTest extends TestCase
{
    private RecordingDatabase $db;
    private ListSupportService $service;

    protected function setUp(): void
    {
        $this->db = new RecordingDatabase();
        $this->service = new ListSupportService($this->db);
    }

    /** @return list<object> */
    private function items(mixed ...$recordIds): array
    {
        return array_map(static fn (mixed $id): object => (object) ['colRecord' => $id], $recordIds);
    }

    public function testRecordMetaWithoutRecordIdsRunsNoQuery(): void
    {
        $empty = [
            'state_ids' => [],
            'state_colors' => [],
            'state_titles' => [],
            'published_items' => [],
            'lang_codes' => [],
            'cb_record_ids' => [],
        ];

        self::assertSame($empty, $this->service->getListRecordMeta([], 15, 'com_contentbuilderng', 3));
        self::assertSame([], $this->db->queries);
    }

    public function testRecordIdsAreCollectedFromObjectsOnly(): void
    {
        $items = [
            (object) ['colRecord' => 5],
            ['colRecord' => 6],
            'seven',
            (object) ['other' => 1],
            (object) ['colRecord' => null],
            (object) ['colRecord' => ''],
            (object) ['colRecord' => 5],
            (object) ['colRecord' => 0],
            (object) ['colRecord' => 'é'],
        ];

        $this->service->getStateIds($items, 15);

        self::assertStringContainsString("`records.record_id` IN ('5','0','é')", $this->db->queries[0]);
    }

    public function testRecordMetaWithoutReferenceIdOnlyLoadsStates(): void
    {
        $this->db->queueResult([
            ['record_id' => 10, 'state_id' => '4', 'color' => '#fff', 'title' => 'Open'],
        ]);

        $meta = $this->service->getListRecordMeta($this->items(10), 15, 'com_contentbuilderng', 0);

        self::assertCount(1, $this->db->queries);
        self::assertSame(['10' => 4], $meta['state_ids']);
        self::assertSame(['10' => '#fff'], $meta['state_colors']);
        self::assertSame(['10' => 'Open'], $meta['state_titles']);
        self::assertSame([], $meta['published_items']);
        self::assertSame([], $meta['cb_record_ids']);
    }

    public function testRecordMetaWithReferenceIdAlsoLoadsPublishedLanguageAndInternalId(): void
    {
        $this->db->queueResult([]);
        $this->db->queueResult([
            ['id' => '99', 'published' => '1', 'lang_code' => 'fr-FR', 'record_id' => 10],
        ]);

        $meta = $this->service->getListRecordMeta($this->items(10), 15, 'com_contentbuilderng', 3);

        self::assertCount(2, $this->db->queries);
        self::assertSame(['10' => '1'], $meta['published_items']);
        self::assertSame(['10' => 'fr-FR'], $meta['lang_codes']);
        self::assertSame(['10' => 99], $meta['cb_record_ids']);
        self::assertStringContainsString("`reference_id` = '3'", $this->db->queries[1]);
    }

    public function testStringZeroReferenceIdIsTreatedAsMissing(): void
    {
        // CurrentBehaviour: a reference id of "0" is falsy, so no record rows are loaded.
        $this->db->queueResult([]);

        $meta = $this->service->getListRecordMeta($this->items(1), 15, 'com_contentbuilderng', '0');

        self::assertCount(1, $this->db->queries);
        self::assertSame([], $meta['cb_record_ids']);
    }

    public function testStateLookupsReturnEmptyWithoutRecordIds(): void
    {
        self::assertSame([], $this->service->getStateColors([], 1));
        self::assertSame([], $this->service->getStateIds([], 1));
        self::assertSame([], $this->service->getStateTitles([], 1));
        self::assertSame([], $this->service->getRecordsPublishInfo([], 'x', 1));
        self::assertSame([], $this->service->getRecordsLanguage([], 'x', 1));
        self::assertSame([], $this->db->queries);
    }

    public function testStateLookupsMapRecordIdsAsStringKeys(): void
    {
        $this->db->queueResult([['record_id' => 7, 'state_id' => '2', 'color' => 'red', 'title' => 'Late']]);
        self::assertSame(['7' => 2], $this->service->getStateIds($this->items(7), 15));

        $this->db->queueResult([['record_id' => 7, 'color' => 'red']]);
        self::assertSame(['7' => 'red'], $this->service->getStateColors($this->items(7), 15));

        $this->db->queueResult([['record_id' => 7, 'title' => 'Late']]);
        self::assertSame(['7' => 'Late'], $this->service->getStateTitles($this->items(7), 15));
    }

    public function testStateLookupsCastTheFormIdToInteger(): void
    {
        $this->service->getStateIds($this->items(1), 15);

        self::assertStringContainsString('`records.form_id` = 15', $this->db->queries[0]);
        self::assertStringContainsString('`states.form_id` = 15', $this->db->queries[0]);
        self::assertStringContainsString('`states.published` = 1', $this->db->queries[0]);
    }

    public function testPublishInfoNeedsAReferenceId(): void
    {
        self::assertSame([], $this->service->getRecordsPublishInfo($this->items(1), 'com_contentbuilderng', 0));
        self::assertSame([], $this->service->getRecordsPublishInfo($this->items(1), 'com_contentbuilderng', ''));
        self::assertSame([], $this->db->queries);

        $this->db->queueResult([['record_id' => 1, 'published' => '0']]);
        self::assertSame(['1' => '0'], $this->service->getRecordsPublishInfo($this->items(1), 'com_contentbuilderng', 3));
        self::assertStringContainsString("`type` = 'com_contentbuilderng'", $this->db->queries[0]);
    }

    public function testRecordsLanguageCurrentBehaviourIgnoresTheType(): void
    {
        // CurrentBehaviour (possible bug): unlike getRecordsPublishInfo(), the
        // language lookup never filters on the record type, so two sources
        // sharing a reference id would be mixed.
        $this->db->queueResult([['record_id' => 1, 'lang_code' => 'de-DE']]);

        self::assertSame(['1' => 'de-DE'], $this->service->getRecordsLanguage($this->items(1), 'com_breezingformsng', 3));
        self::assertStringNotContainsString('`type`', $this->db->queries[0]);
        self::assertStringNotContainsString('com_breezingformsng', $this->db->queries[0]);
    }

    /** @return array<string, array{0:string,1:mixed,2:mixed}> */
    public static function missingInternalIdInputs(): array
    {
        return [
            'empty type' => ['', 3, 4],
            'zero reference' => ['t', 0, 4],
            'empty reference' => ['t', '', 4],
            'string zero reference' => ['t', '0', 4],
            'null record' => ['t', 3, null],
            'empty record' => ['t', 3, ''],
        ];
    }

    #[DataProvider('missingInternalIdInputs')]
    public function testInternalRecordIdIsZeroWithoutQueryForMissingInput(string $type, mixed $reference, mixed $record): void
    {
        self::assertSame(0, $this->service->getInternalRecordId($type, $reference, $record));
        self::assertSame([], $this->db->queries);
    }

    public function testInternalRecordIdLoadsTheRowId(): void
    {
        $this->db->queueResult(['42']);

        self::assertSame(42, $this->service->getInternalRecordId('com_contentbuilderng', 3, 0));
        self::assertStringContainsString("`record_id` = '0'", $this->db->queries[0]);
    }

    public function testInternalRecordIdIsZeroWhenNoRowMatches(): void
    {
        self::assertSame(0, $this->service->getInternalRecordId('com_contentbuilderng', 3, 9));
    }

    public function testElementListsReturnReferenceIdsAsLoaded(): void
    {
        $this->db->queueResult(['1', 2]);

        self::assertSame(['1', 2], $this->service->getListSearchableElements(15));
        self::assertStringContainsString('`search_include` = 1', $this->db->queries[0]);
        self::assertStringContainsString('`reference_id` >= 0', $this->db->queries[0]);
    }

    public function testNonEditableElementsIncludeUnpublishedOnes(): void
    {
        $this->service->getListNonEditableElements(15);

        self::assertStringContainsString('(`editable` = 0 OR `published` = 0)', $this->db->queries[0]);
        self::assertStringNotContainsString('>= 0', $this->db->queries[0]);
    }

    public function testLinkableElementsDoNotRestrictToNonNegativeReferences(): void
    {
        // CurrentBehaviour: searchable/editable lists skip negative reference
        // ids (reference_id >= 0) but the linkable list does not.
        $this->service->getListLinkableElements(15);
        $this->service->getListEditableElements(15);

        self::assertStringNotContainsString('>= 0', $this->db->queries[0]);
        self::assertStringContainsString('>= 0', $this->db->queries[1]);
    }

    public function testListStatesSelectEverythingPublishedOrderedById(): void
    {
        $this->db->queueResult([['id' => 1, 'title' => 'A']]);

        self::assertSame([['id' => 1, 'title' => 'A']], $this->service->getListStates(15));
        self::assertStringContainsString('select(*)', $this->db->queries[0]);
        self::assertStringContainsString('order(`id`)', $this->db->queries[0]);
    }
}
