<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Policy;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Policy\HistoryData;

/**
 * Rewriting a draft's version as a version of the original.
 */
final class HistoryDataTest extends TestCase
{
    public function testTheItemId(): void
    {
        self::assertSame('com_content.article.12', HistoryData::itemId('com_content.article', 12));
    }

    public function testTheOverriddenColumnsGetTheOriginalsValues(): void
    {
        $json = '{"id":77,"catid":9,"alias":"page-revision","title":"Revised","created_by":5}';
        $data = json_decode(HistoryData::rewrite($json, ['id' => 12, 'catid' => 3, 'alias' => 'page', 'created_by' => 4]), true);

        self::assertSame(['id' => 12, 'catid' => 3, 'alias' => 'page', 'title' => 'Revised', 'created_by' => 4], $data);
    }

    public function testAColumnTheVersionDoesNotHaveIsNotAdded(): void
    {
        $data = json_decode(HistoryData::rewrite('{"id":77,"title":"T"}', ['id' => 12, 'catid' => 3]), true);

        self::assertSame(['id' => 12, 'title' => 'T'], $data);
    }

    /**
     * Core writes an empty tag list and empty field groups as {}. Written back as [], the
     * version history screen fails (str_starts_with() on an array in decodeFields()).
     */
    public function testEmptyObjectsStayObjects(): void
    {
        $json = '{"id":77,"tags":{},"com_fields":{"folder":"reference","authors-editors":[]},"com_translations":{}}';

        self::assertSame(
            '{"id":12,"tags":{},"com_fields":{"folder":"reference","authors-editors":[]},"com_translations":{}}',
            HistoryData::rewrite($json, ['id' => 12])
        );
    }

    public function testObjectsWithNumberKeysStayObjects(): void
    {
        $rewritten = HistoryData::rewrite('{"id":77,"tags":{"0":"2","1":"5"},"list":["a","b"]}', ['id' => 12]);

        self::assertSame('{"id":12,"tags":{"0":"2","1":"5"},"list":["a","b"]}', $rewritten);
    }

    public function testTheTextIsKeptAsCoreEncodesIt(): void
    {
        $json = json_encode(['id' => 77, 'introtext' => "<p>Caf\u{e9} \"quoted\" a/b</p>"]);

        self::assertIsString($json);
        self::assertSame(
            json_encode(['id' => 12, 'introtext' => "<p>Caf\u{e9} \"quoted\" a/b</p>"]),
            HistoryData::rewrite($json, ['id' => 12])
        );
    }

    public function testWhatIsNotAJsonObjectIsLeftAsItIs(): void
    {
        foreach (['', 'not json', '[]', '[1,2]', '"text"', '{}'] as $json) {
            self::assertSame($json, HistoryData::rewrite($json, ['id' => 12]), $json);
        }
    }
}
