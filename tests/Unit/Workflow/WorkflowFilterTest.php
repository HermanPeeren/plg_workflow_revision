<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Workflow;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Workflow\WorkflowFilter;

/**
 * Included and excluded workflows.
 */
final class WorkflowFilterTest extends TestCase
{
    public function testBothEmptyMeansAllWorkflows(): void
    {
        $filter = new WorkflowFilter([], []);

        self::assertTrue($filter->allowsAll());
        self::assertTrue($filter->allows(1));
        self::assertTrue($filter->allows(99));
    }

    public function testIncludedLimitsToThoseWorkflows(): void
    {
        $filter = new WorkflowFilter(['2', '3'], []);

        self::assertFalse($filter->allowsAll());
        self::assertFalse($filter->allows(1));
        self::assertTrue($filter->allows(2));
        self::assertTrue($filter->allows(3));
    }

    public function testExcludedLeavesTheOthers(): void
    {
        $filter = new WorkflowFilter([], ['2']);

        self::assertFalse($filter->allowsAll());
        self::assertTrue($filter->allows(1));
        self::assertFalse($filter->allows(2));
    }

    public function testAWorkflowInBothListsIsAConflictAndExcluded(): void
    {
        $filter = new WorkflowFilter(['1', '2'], ['2', '3']);

        self::assertSame([2], $filter->conflicts());
        self::assertTrue($filter->allows(1));
        self::assertFalse($filter->allows(2), 'Exclusion wins: doing nothing is the safe side.');
        self::assertFalse($filter->allows(3));
    }

    public function testNoConflictWhenTheListsDiffer(): void
    {
        self::assertSame([], (new WorkflowFilter([1], [2]))->conflicts());
        self::assertSame([], (new WorkflowFilter([], [2]))->conflicts());
        self::assertSame([], (new WorkflowFilter([1], []))->conflicts());
    }

    public function testNoWorkflowIsNeverAllowed(): void
    {
        self::assertFalse((new WorkflowFilter([], []))->allows(0));
        self::assertFalse((new WorkflowFilter([], []))->allows(-1));
    }

    /**
     * @return  iterable<string, array{mixed, list<int>}>
     */
    public static function parameterValues(): iterable
    {
        yield 'null'                 => [null, []];
        yield 'empty string'         => ['', []];
        yield 'one id as string'     => ['4', [4]];
        yield 'one id as int'        => [4, [4]];
        yield 'list of strings'      => [['1', '2'], [1, 2]];
        yield 'doubles removed'      => [['1', '1', 1], [1]];
        yield 'empty option ignored' => [['', '3'], [3]];
        yield 'nonsense ignored'     => [['abc', '-1', '0', '2.5', '5'], [5]];
    }

    /**
     * @param  list<int>  $expected
     */
    #[DataProvider('parameterValues')]
    public function testParameterValuesAreNormalised(mixed $value, array $expected): void
    {
        self::assertSame($expected, (new WorkflowFilter($value, null))->included());
        self::assertSame($expected, (new WorkflowFilter(null, $value))->excluded());
    }
}
