<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Policy;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Policy\ConflictDecision;
use Yepr\Plugin\Workflow\Revision\Policy\ConflictPolicy;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionRecord;

/**
 * The original was changed while its revision was in progress.
 */
final class ConflictPolicyTest extends TestCase
{
    private const STARTED = '2026-11-30 10:00:00';
    private const CHANGED = '2026-11-30 11:00:00';

    private static function record(?string $originalModified = self::STARTED, ?string $seen = null): RevisionRecord
    {
        return new RevisionRecord('com_content.article', 12, 34, 5, self::STARTED, 3, $originalModified, $seen);
    }

    public function testUnchangedProceeds(): void
    {
        foreach ([ConflictPolicy::CONFIRM, ConflictPolicy::WARN, ConflictPolicy::REFUSE] as $mode) {
            self::assertSame(ConflictDecision::Proceed, (new ConflictPolicy($mode))->decide(self::record(), self::STARTED), $mode);
        }
    }

    public function testConfirmRefusesOnceThenProceeds(): void
    {
        $policy = new ConflictPolicy(ConflictPolicy::CONFIRM);

        self::assertSame(ConflictDecision::AskConfirmation, $policy->decide(self::record(), self::CHANGED));
        self::assertSame(ConflictDecision::ProceedWithWarning, $policy->decide(self::record(self::STARTED, self::CHANGED), self::CHANGED));
    }

    public function testConfirmAsksAgainWhenChangedOnceMore(): void
    {
        $policy = new ConflictPolicy(ConflictPolicy::CONFIRM);

        self::assertSame(
            ConflictDecision::AskConfirmation,
            $policy->decide(self::record(self::STARTED, self::CHANGED), '2026-11-30 12:00:00')
        );
    }

    public function testWarnAndRefuse(): void
    {
        self::assertSame(ConflictDecision::ProceedWithWarning, (new ConflictPolicy('warn'))->decide(self::record(), self::CHANGED));
        self::assertSame(ConflictDecision::Refuse, (new ConflictPolicy('refuse'))->decide(self::record(), self::CHANGED));
        self::assertSame(ConflictDecision::Refuse, (new ConflictPolicy('refuse'))->decide(self::record(self::STARTED, self::CHANGED), self::CHANGED));
    }

    public function testUnknownModeIsConfirm(): void
    {
        self::assertSame(ConflictPolicy::CONFIRM, (new ConflictPolicy('overwrite'))->mode());
        self::assertSame(ConflictPolicy::CONFIRM, (new ConflictPolicy(null))->mode());
        self::assertSame(ConflictPolicy::CONFIRM, (new ConflictPolicy(['warn']))->mode());
    }

    public function testWithoutDatesThereIsNothingToCompare(): void
    {
        $policy = new ConflictPolicy(ConflictPolicy::REFUSE);

        self::assertSame(ConflictDecision::Proceed, $policy->decide(self::record(null), self::CHANGED));
        self::assertSame(ConflictDecision::Proceed, $policy->decide(self::record(), null));
        self::assertSame(ConflictDecision::Proceed, $policy->decide(self::record('0000-00-00 00:00:00'), self::CHANGED));
    }

    public function testWhichDecisionsStop(): void
    {
        self::assertTrue(ConflictDecision::AskConfirmation->stopsTransition());
        self::assertTrue(ConflictDecision::Refuse->stopsTransition());
        self::assertFalse(ConflictDecision::Proceed->stopsTransition());
        self::assertFalse(ConflictDecision::ProceedWithWarning->stopsTransition());
    }
}
