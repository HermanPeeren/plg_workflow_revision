<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Policy;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Policy\AliasPolicy;

/**
 * The alias of a draft copy is unique in its category.
 */
final class AliasPolicyTest extends TestCase
{
    public function testFirstChoice(): void
    {
        self::assertSame('my-article-revision', AliasPolicy::unique('my-article', []));
        self::assertSame('my-article-revision', AliasPolicy::unique('my-article', ['my-article', 'other-revision']));
    }

    public function testNumbersWhenTaken(): void
    {
        self::assertSame('my-article-revision-2', AliasPolicy::unique('my-article', ['my-article-revision']));
        self::assertSame(
            'my-article-revision-4',
            AliasPolicy::unique('my-article', ['my-article-revision', 'my-article-revision-2', 'my-article-revision-3'])
        );
        // A gap is used.
        self::assertSame('my-article-revision-2', AliasPolicy::unique('my-article', ['my-article-revision', 'my-article-revision-3']));
    }

    public function testNoRevisionOfARevision(): void
    {
        self::assertSame('my-article-revision', AliasPolicy::unique('my-article-revision', []));
        self::assertSame('my-article-revision', AliasPolicy::unique('my-article-revision-7', []));
        self::assertSame('my-article-revision-2', AliasPolicy::unique('my-article-revision', ['my-article-revision']));
    }

    public function testEmptyAlias(): void
    {
        self::assertSame('item-revision', AliasPolicy::unique('', []));
        self::assertSame('item-revision', AliasPolicy::unique('  ', []));
    }

    public function testStaysWithinTheColumn(): void
    {
        $long  = str_repeat('a', 500);
        $alias = AliasPolicy::unique($long, []);

        self::assertLessThanOrEqual(AliasPolicy::MAX_LENGTH, \strlen($alias));
        self::assertStringEndsWith('-revision', $alias);

        $taken = [$alias];
        $next  = AliasPolicy::unique($long, $taken);

        self::assertLessThanOrEqual(AliasPolicy::MAX_LENGTH, \strlen($next));
        self::assertStringEndsWith('-revision-2', $next);
    }

    public function testDoesNotBreakAUnicodeAlias(): void
    {
        $alias = AliasPolicy::unique(str_repeat('é', 300), []);

        self::assertLessThanOrEqual(AliasPolicy::MAX_LENGTH, \strlen($alias));
        self::assertSame(1, preg_match('//u', $alias), 'valid UTF-8');
    }

    public function testLikePatternEscapesWildcards(): void
    {
        self::assertSame('my-article-revision%', AliasPolicy::likePattern('my-article'));
        self::assertSame('100\%\_done-revision%', AliasPolicy::likePattern('100%_done'));
        self::assertSame('my-article-revision%', AliasPolicy::likePattern('my-article-revision-3'));
    }
}
