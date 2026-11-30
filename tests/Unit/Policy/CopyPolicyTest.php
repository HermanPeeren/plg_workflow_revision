<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Policy;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Policy\CopyPolicy;
use Yepr\Plugin\Workflow\Revision\Policy\HistoryData;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionRecord;

/**
 * Which columns the draft gets, and which go back to the original.
 */
final class CopyPolicyTest extends TestCase
{
    /**
     * An article row, as #__content has it.
     *
     * @return  array<string, mixed>
     */
    private static function original(): array
    {
        return [
            'id'               => 12,
            'asset_id'         => 99,
            'title'            => 'Original',
            'alias'            => 'original',
            'introtext'        => '<p>Intro</p>',
            'fulltext'         => '<p>Full</p>',
            'state'            => 1,
            'catid'            => 9,
            'created'          => '2026-01-01 00:00:00',
            'created_by'       => 42,
            'created_by_alias' => 'Ghost',
            'modified'         => '2026-02-01 00:00:00',
            'modified_by'      => 43,
            'checked_out'      => 7,
            'checked_out_time' => '2026-02-01 00:00:00',
            'publish_up'       => '2026-01-01 00:00:00',
            'publish_down'     => null,
            'images'           => '{"image_intro":"images/a.jpg"}',
            'urls'             => '{}',
            'attribs'          => '{"show_title":"1"}',
            'version'          => 5,
            'ordering'         => 3,
            'metakey'          => 'key',
            'metadesc'         => 'desc',
            'access'           => 1,
            'hits'             => 1000,
            'metadata'         => '{}',
            'featured'         => 1,
            'language'         => '*',
            'note'             => 'note',
        ];
    }

    /**
     * Articles call "published" "state".
     */
    private static function policy(): CopyPolicy
    {
        return new CopyPolicy('id', static fn (string $name): string => $name === 'published' ? 'state' : $name);
    }

    public function testTheDraftIsANewUnpublishedItemOfTheReviser(): void
    {
        $draft = self::policy()->draft(self::original(), 10, 'original-revision', 77, '2026-11-30 10:00:00');

        self::assertSame(0, $draft['id']);
        self::assertSame(0, $draft['asset_id']);
        self::assertSame(10, $draft['catid']);
        self::assertSame('original-revision', $draft['alias']);
        self::assertSame(0, $draft['state']);
        self::assertSame(0, $draft['featured']);
        self::assertSame(77, $draft['created_by']);
        self::assertSame('2026-11-30 10:00:00', $draft['created']);
        self::assertSame(77, $draft['modified_by']);
        self::assertSame(0, $draft['hits']);
        self::assertSame(1, $draft['version']);
        self::assertNull($draft['checked_out']);
        self::assertNull($draft['checked_out_time']);

        // The content is the original's.
        $content = ['title', 'introtext', 'fulltext', 'images', 'attribs', 'metadata', 'metakey', 'metadesc', 'note', 'access', 'language'];

        foreach ($content as $column) {
            self::assertSame(self::original()[$column], $draft[$column], $column);
        }

        // No column appears that the table does not have.
        self::assertSame([], array_diff(array_keys($draft), array_keys(self::original())));
    }

    public function testCopyBackOnlyTheContent(): void
    {
        $copy = array_merge(self::original(), [
            'id'          => 34,
            'asset_id'    => 100,
            'title'       => 'Revised',
            'alias'       => 'original-revision',
            'introtext'   => '<p>New intro</p>',
            'state'       => 0,
            'catid'       => 11,
            'created_by'  => 77,
            'featured'    => 0,
            'images'      => '{"image_intro":"images/users/x/a.jpg"}',
            'access'      => 3,
            'language'    => 'nl-NL',
            'hits'        => 2,
            'version'     => 3,
            'note'        => 'changed note',
        ]);

        $data = self::policy()->copyBack(self::original(), $copy);

        self::assertSame(12, $data['id']);
        self::assertSame(9, $data['catid']);
        self::assertSame('Revised', $data['title']);
        self::assertSame('<p>New intro</p>', $data['introtext']);
        self::assertSame('{"image_intro":"images/users/x/a.jpg"}', $data['images']);
        self::assertSame('changed note', $data['note']);

        foreach (CopyPolicy::KEEP_ON_COPY_BACK as $kept) {
            $column = $kept === 'published' ? 'state' : $kept;

            if ($column !== 'catid') {
                self::assertArrayNotHasKey($column, $data, $column . ' is the original\'s');
            }
        }
    }

    public function testCopyBackIgnoresColumnsTheOriginalHasNot(): void
    {
        $data = self::policy()->copyBack(self::original(), self::original() + ['tagsHelper' => 'x', 'newTags' => [1]]);

        self::assertArrayNotHasKey('tagsHelper', $data);
        self::assertArrayNotHasKey('newTags', $data);
    }

    public function testWithoutColumnAliases(): void
    {
        $policy = new CopyPolicy('pk');
        $draft  = $policy->draft(['pk' => 3, 'published' => 1, 'title' => 'x'], 5, 'x-revision', 1, 'now');

        self::assertSame(['pk' => 0, 'published' => 0, 'title' => 'x'], $draft, 'only columns that exist are set');
        self::assertSame(
            ['title' => 'y', 'pk' => 3],
            $policy->copyBack(['pk' => 3, 'published' => 1, 'title' => 'x'], ['pk' => 8, 'published' => 0, 'title' => 'y'])
        );
    }

    public function testHistoryOverridesNameTheOriginal(): void
    {
        $overrides = self::policy()->historyOverrides(self::original());

        self::assertSame(12, $overrides['id']);
        self::assertSame(9, $overrides['catid']);
        self::assertSame('original', $overrides['alias']);
        self::assertSame(42, $overrides['created_by']);
        self::assertSame(1, $overrides['state']);
        self::assertSame(1, $overrides['featured']);
        self::assertArrayNotHasKey('modified', $overrides);
        self::assertArrayNotHasKey('version', $overrides);
        self::assertArrayNotHasKey('hits', $overrides);
        self::assertArrayNotHasKey('title', $overrides, 'the content of the version is the version\'s');
    }

    public function testHistoryDataRewrite(): void
    {
        $json = '{"id":34,"catid":11,"alias":"original-revision","title":"Draft title","images":{"a":"b"}}';
        $new  = json_decode(HistoryData::rewrite($json, ['id' => 12, 'catid' => 9, 'alias' => 'original', 'state' => 1]), true);

        self::assertSame(['id' => 12, 'catid' => 9, 'alias' => 'original', 'title' => 'Draft title', 'images' => ['a' => 'b']], $new);
    }

    public function testHistoryDataLeavesWhatIsNotAnObject(): void
    {
        self::assertSame('not json', HistoryData::rewrite('not json', ['id' => 1]));
        self::assertSame('[1,2]', HistoryData::rewrite('[1,2]', ['id' => 1]));
        self::assertSame('{}', HistoryData::rewrite('{}', ['id' => 1]));
    }

    public function testHistoryItemId(): void
    {
        self::assertSame('com_content.article.12', HistoryData::itemId('com_content.article', 12));
    }

    public function testRecordRoundTrip(): void
    {
        $record = new RevisionRecord('com_content.article', 12, 34, 5, '2026-11-30 10:00:00', 3, '2026-11-01 00:00:00');
        $row    = (object) $record->toRow();

        self::assertEquals($record, RevisionRecord::fromRow($row));

        $seen = $record->withConflictSeen('2026-11-30 11:00:00');
        self::assertSame('2026-11-30 11:00:00', $seen->conflictSeen);
        self::assertSame(34, $seen->copyId);
        self::assertNull($record->withConflictSeen('0000-00-00 00:00:00')->conflictSeen);

        $fromDb = RevisionRecord::fromRow((object) ['context' => 'c', 'original_id' => '1', 'copy_id' => '2', 'created_by' => '3',
            'created' => 'now', 'original_stage_id' => '4', 'original_modified' => '', 'conflict_seen' => null]);
        self::assertSame(1, $fromDb->originalId);
        self::assertNull($fromDb->originalModified);
    }
}
