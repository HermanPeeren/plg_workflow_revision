<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Policy;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Policy\RevisePolicy;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionRecord;
use Yepr\Plugin\Workflow\Revision\Policy\StartDecision;

/**
 * Who may start a revision.
 */
final class RevisePolicyTest extends TestCase
{
    private const AUTHOR    = 42;
    private const SOMEBODY  = 43;
    private const AUTHORS   = 3;
    private const EDITORS   = 4;
    private const PUBLISHER = 5;

    public function testByDefaultOnlyTheAuthor(): void
    {
        $policy = new RevisePolicy([], []);

        self::assertTrue($policy->mayRevise(self::AUTHOR, [1, 2, self::AUTHORS], self::AUTHOR));
        self::assertFalse($policy->mayRevise(self::SOMEBODY, [1, 2, self::EDITORS], self::AUTHOR));
        self::assertSame(StartDecision::NotAuthor, $policy->reason(self::SOMEBODY, [1, 2], self::AUTHOR));
    }

    public function testAGuestNever(): void
    {
        $policy = new RevisePolicy([], ['1']);

        self::assertSame(StartDecision::Guest, $policy->reason(0, [1], 0));
        self::assertFalse($policy->mayRevise(0, [1], 0), 'an item without author is not the guest\'s');
    }

    public function testSuperUsersAlways(): void
    {
        $policy = new RevisePolicy(['99'], []);

        self::assertTrue($policy->mayRevise(self::SOMEBODY, [8], self::AUTHOR, true));
    }

    public function testOwnGroupsLimitTheAuthors(): void
    {
        $policy = new RevisePolicy([(string) self::AUTHORS], []);

        self::assertTrue($policy->mayRevise(self::AUTHOR, [1, 2, self::AUTHORS], self::AUTHOR));
        self::assertSame(StartDecision::NotInGroup, $policy->reason(self::AUTHOR, [1, 2], self::AUTHOR));
    }

    public function testOthersGroupsMayReviseAnything(): void
    {
        $policy = new RevisePolicy([(string) self::AUTHORS], [(string) self::EDITORS, (string) self::PUBLISHER]);

        self::assertTrue($policy->mayRevise(self::SOMEBODY, [1, 2, self::EDITORS], self::AUTHOR));
        self::assertTrue($policy->mayRevise(self::SOMEBODY, [self::PUBLISHER], self::AUTHOR));
        // Even when they are not in an "own" group.
        self::assertTrue($policy->mayRevise(self::AUTHOR, [self::EDITORS], self::AUTHOR));
        self::assertFalse($policy->mayRevise(self::SOMEBODY, [self::AUTHORS], self::AUTHOR));
    }

    /**
     * Who gets the search for any article on My articles.
     */
    public function testWhoRevisesOthers(): void
    {
        self::assertFalse((new RevisePolicy([], []))->revisesOthers([1, 2, self::AUTHORS, self::EDITORS]), 'nobody by default');
        self::assertTrue((new RevisePolicy([], []))->revisesOthers([8], true), 'Super Users always');

        // Author chosen: the authorised groups include the parent groups, so editors are in too.
        $policy = new RevisePolicy([], [(string) self::AUTHORS]);

        self::assertTrue($policy->revisesOthers([1, 2, self::AUTHORS]));
        self::assertTrue($policy->revisesOthers([1, 2, self::AUTHORS, self::EDITORS]));
        self::assertFalse($policy->revisesOthers([1, 2]), 'a registered user');
    }

    public function testParameterValuesAreNormalised(): void
    {
        // One group as a string, junk, zero and negative IDs, duplicates.
        $policy = new RevisePolicy('3', ['', 'x', '0', '-4', 4, '4']);

        self::assertTrue($policy->mayRevise(self::AUTHOR, [3], self::AUTHOR));
        self::assertFalse($policy->mayRevise(self::AUTHOR, [2], self::AUTHOR));
        self::assertTrue($policy->mayRevise(self::SOMEBODY, [4], self::AUTHOR));
        self::assertFalse($policy->mayRevise(self::SOMEBODY, [0], self::AUTHOR));

        $empty = new RevisePolicy(null, false);
        self::assertTrue($empty->mayRevise(self::AUTHOR, [], self::AUTHOR));
    }

    public function testDecideForTheFrontend(): void
    {
        $policy  = new RevisePolicy([], []);
        $mine    = new RevisionRecord('com_content.article', 12, 34, self::AUTHOR, '2026-11-30 10:00:00', 3);
        $theirs  = new RevisionRecord('com_content.article', 12, 34, self::SOMEBODY, '2026-11-30 10:00:00', 3);

        self::assertSame(StartDecision::Allowed, $policy->decide(self::AUTHOR, [3], self::AUTHOR, false, true, null));
        self::assertSame(StartDecision::NoTransition, $policy->decide(self::AUTHOR, [3], self::AUTHOR, false, false, null));
        self::assertSame(StartDecision::ContinueOwn, $policy->decide(self::AUTHOR, [3], self::AUTHOR, false, false, $mine));
        self::assertSame(StartDecision::InRevisionByOther, $policy->decide(self::AUTHOR, [3], self::AUTHOR, false, true, $theirs));
        self::assertSame(StartDecision::NotAuthor, $policy->decide(self::SOMEBODY, [3], self::AUTHOR, false, true, null));
        self::assertSame(StartDecision::Guest, $policy->decide(0, [], self::AUTHOR, false, true, $mine));
    }

    public function testOnlyStartAndContinueShowAButton(): void
    {
        foreach (StartDecision::cases() as $decision) {
            self::assertSame(
                \in_array($decision, [StartDecision::Allowed, StartDecision::ContinueOwn], true),
                $decision->showsButton(),
                $decision->name
            );
        }
    }
}
