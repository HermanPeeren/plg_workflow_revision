<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Media;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Media\RestrictedFsJail;

/**
 * Restricted FS 1.4.0: who is jailed, and in which folder.
 */
final class RestrictedFsJailTest extends TestCase
{
    public function testItsDefaultJailsRegisteredOnly(): void
    {
        // The installed default: {"jail_usergroups":"2"}.
        $jail = new RestrictedFsJail('2', false, null);

        self::assertTrue($jail->applies([2]));
        self::assertTrue($jail->applies(['2', '3']));
        // An Author is directly in group 3 only: parent groups do not count.
        self::assertFalse($jail->applies([3]));
        self::assertFalse($jail->applies([]));
    }

    public function testSeveralGroups(): void
    {
        $jail = new RestrictedFsJail(['3', '4', 'x', '0'], false, 'images');

        self::assertTrue($jail->applies([3]));
        self::assertTrue($jail->applies([4]));
        self::assertFalse($jail->applies([0]));
        self::assertFalse($jail->applies(['x']));
    }

    public function testFolder(): void
    {
        self::assertSame('images/users/author', (new RestrictedFsJail([], false, null))->folderFor('author'));
        self::assertSame('media-root/users/author', (new RestrictedFsJail([], false, '/media-root/'))->folderFor('author'));
        self::assertSame('images', (new RestrictedFsJail([], false, '../etc'))->storagePath(), 'no way out of the site');
        self::assertSame('images', (new RestrictedFsJail([], false, ''))->storagePath());
    }

    public function testUserSegmentAsRestrictedFsMakesIt(): void
    {
        self::assertSame('john_example-com', RestrictedFsJail::userSegment('john@example.com', false));
        self::assertSame('a_b_c_d_e_f', RestrictedFsJail::userSegment('a/b\\c*d?e<f', false));
        self::assertSame('Jan+de+Vries', RestrictedFsJail::userSegment('Jan de Vries', false));
        self::assertSame('%C3%A9mile', RestrictedFsJail::userSegment('émile', false));
        self::assertSame(md5('john@example.com'), RestrictedFsJail::userSegment('john@example.com', true));
        self::assertSame('images/users/' . md5('author'), (new RestrictedFsJail([], true, null))->folderFor('author'));
    }
}
