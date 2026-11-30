<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Policy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionRecord;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionStep;

/**
 * What a revision transition does to an item.
 */
final class RevisionStepTest extends TestCase
{
    private static function record(): RevisionRecord
    {
        return new RevisionRecord('com_content.article', 12, 34, 5, '2026-11-30 10:00:00', 3);
    }

    /**
     * @return  iterable<string, array{string, bool, bool, RevisionStep}>
     */
    public static function cases(): iterable
    {
        // action, item is an original in revision, item is a copy, step
        yield 'draft on a published item starts a revision' => ['draft', false, false, RevisionStep::Start];
        yield 'draft on an original in revision is refused' => ['draft', true, false, RevisionStep::AlreadyInRevision];
        yield 'draft on a copy moves it back to draft' => ['draft', false, true, RevisionStep::ToDraft];
        yield 'review on a copy moves it to review' => ['review', false, true, RevisionStep::ToReview];
        yield 'review on an ordinary item does nothing' => ['review', false, false, RevisionStep::None];
        yield 'review on an original in revision is refused' => ['review', true, false, RevisionStep::AlreadyInRevision];
        yield 'approved on a copy approves' => ['approved', false, true, RevisionStep::Approve];
        yield 'approved on an ordinary item does nothing' => ['approved', false, false, RevisionStep::None];
        yield 'approved on an original in revision is refused' => ['approved', true, false, RevisionStep::AlreadyInRevision];
        yield 'no action' => ['', false, true, RevisionStep::None];
        yield 'the old "0" for no action' => ['0', true, false, RevisionStep::None];
        yield 'an unknown action' => ['publish', false, false, RevisionStep::None];
        yield 'case matters' => ['Draft', false, false, RevisionStep::None];
    }

    #[DataProvider('cases')]
    public function testResolve(string $action, bool $isOriginal, bool $isCopy, RevisionStep $expected): void
    {
        $step = RevisionStep::resolve($action, $isOriginal ? self::record() : null, $isCopy ? self::record() : null);

        self::assertSame($expected, $step);
    }

    public function testOnlyAlreadyInRevisionStopsTheTransition(): void
    {
        foreach (RevisionStep::cases() as $step) {
            self::assertSame($step === RevisionStep::AlreadyInRevision, $step->stopsTransition(), $step->name);
        }
    }

    public function testACopyOfARevisionIsTreatedAsTheCopyEvenIfAlsoAnOriginal(): void
    {
        // A draft that someone tried to revise itself: the copy role wins, nothing is copied twice.
        self::assertSame(RevisionStep::ToDraft, RevisionStep::resolve('draft', self::record(), self::record()));
    }
}
