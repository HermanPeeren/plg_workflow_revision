<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Media;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Media\MediaPaths;

/**
 * Finding and rewriting the local media an article refers to.
 */
final class MediaPathsTest extends TestCase
{
    private const MAP = ['images/a.jpg' => 'images/users/x/revision-1/a.jpg'];

    private static function paths(): MediaPaths
    {
        return new MediaPaths(['images', 'files'], 'http://localhost/site/', '/site');
    }

    /**
     * @return  iterable<string, array{string, ?string}>
     */
    public static function references(): iterable
    {
        yield 'relative' => ['images/a.jpg', 'images/a.jpg'];
        yield 'second root' => ['files/doc.pdf', 'files/doc.pdf'];
        yield 'from the site root' => ['/site/images/a.jpg', 'images/a.jpg'];
        yield 'full URL of the site' => ['http://localhost/site/images/a.jpg', 'images/a.jpg'];
        yield 'host in other case' => ['HTTP://LOCALHOST/site/images/a.jpg', 'images/a.jpg'];
        yield 'encoded' => ['images/my%20photo.jpg', 'images/my photo.jpg'];
        yield 'query is ignored' => ['images/a.jpg?v=2', 'images/a.jpg'];
        yield 'dot segments' => ['images/./b/a.jpg', 'images/b/a.jpg'];
        yield 'another site' => ['https://example.com/images/a.jpg', null];
        yield 'protocol relative' => ['//example.com/images/a.jpg', null];
        yield 'a path of another site on this host' => ['/other/images/a.jpg', null];
        yield 'data URI' => ['data:image/png;base64,AAAA', null];
        yield 'javascript' => ['javascript:alert(1)', null];
        yield 'outside the roots' => ['templates/x.jpg', null];
        yield 'the root folder itself' => ['images', null];
        yield 'climbing out' => ['images/../configuration.php', null];
        yield 'encoded climbing out' => ['images/%2e%2e/configuration.php', null];
        yield 'backslash' => ['images\\a.jpg', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('references')]
    public function testLocalPath(string $reference, ?string $expected): void
    {
        self::assertSame($expected, self::paths()->localPath($reference));
    }

    public function testAtTheTopOfTheHost(): void
    {
        $paths = new MediaPaths(['images'], 'http://localhost/', '');

        self::assertSame('images/a.jpg', $paths->localPath('/images/a.jpg'));
        self::assertSame('images/a.jpg', $paths->localPath('http://localhost/images/a.jpg'));
    }

    public function testRootsAreCleanedAndDefaultToImages(): void
    {
        self::assertSame('images/a.jpg', (new MediaPaths([], ''))->localPath('images/a.jpg'));
        self::assertNull((new MediaPaths(['../x'], ''))->localPath('../x/a.jpg'));
        self::assertSame('media/a.jpg', (new MediaPaths(['/media/'], ''))->localPath('media/a.jpg'));
    }

    public function testIsInside(): void
    {
        self::assertTrue(MediaPaths::isInside('images/users/x/a.jpg', 'images/users/x'));
        self::assertTrue(MediaPaths::isInside('images/users/x', 'images/users/x/'));
        self::assertFalse(MediaPaths::isInside('images/users/xy/a.jpg', 'images/users/x'));
        self::assertFalse(MediaPaths::isInside('images/a.jpg', ''));
    }

    public function testReferencesInImages(): void
    {
        $json = json_encode([
            'image_intro'            => 'images/a.jpg#joomlaImage://local-images/a.jpg?width=700&height=180',
            'image_intro_alt'        => 'A picture',
            'float_intro'            => '',
            'image_fulltext'         => 'images/b%20c.jpg',
            'image_fulltext_caption' => 'https://example.com/x.jpg',
        ]);

        self::assertSame(['images/a.jpg', 'images/b c.jpg'], self::paths()->referencesInImages((string) $json));
        self::assertSame([], self::paths()->referencesInImages('not json'));
        self::assertSame([], self::paths()->referencesInImages(''));
    }

    public function testReferencesInHtml(): void
    {
        $html = '<p><img src="images/a.jpg" data-path="local-images:/b.jpg" alt="images/z.jpg">'
            . '<a href="/site/files/doc.pdf">doc</a> <a href="https://example.com/images/x.jpg">x</a>'
            . "<img srcset='images/s1.jpg 1x, images/s2.jpg 2x'>"
            . '<video poster="images/p.jpg"></video><object data="images/o.svg"></object>'
            . '<img src="images/a.jpg"><img data-path="local-other:/q.jpg"></p>';

        self::assertSame(
            ['images/a.jpg', 'images/b.jpg', 'files/doc.pdf', 'images/s1.jpg', 'images/s2.jpg', 'images/p.jpg', 'images/o.svg'],
            self::paths()->referencesInHtml($html)
        );
        self::assertSame([], self::paths()->referencesInHtml(''));
        self::assertSame([], self::paths()->referencesInHtml('<p>images/a.jpg</p>'), 'text is not a reference');
    }

    public function testRewriteMediaValueAlsoRewritesTheHash(): void
    {
        $paths = self::paths();

        self::assertSame(
            'images/users/x/revision-1/a.jpg#joomlaImage://local-images/users/x/revision-1/a.jpg?width=700&height=180',
            $paths->rewriteMediaValue('images/a.jpg#joomlaImage://local-images/a.jpg?width=700&height=180', self::MAP)
        );
        self::assertSame('images/users/x/revision-1/a.jpg', $paths->rewriteMediaValue('images/a.jpg', self::MAP));
        self::assertSame('/site/images/users/x/revision-1/a.jpg', $paths->rewriteMediaValue('/site/images/a.jpg', self::MAP));
        self::assertSame(
            'http://localhost/site/images/users/x/revision-1/a.jpg',
            $paths->rewriteMediaValue('http://localhost/site/images/a.jpg', self::MAP)
        );
        self::assertSame('images/b.jpg', $paths->rewriteMediaValue('images/b.jpg', self::MAP), 'not in the map');
        self::assertSame('images/a.jpg#top', $paths->rewriteMediaValue('images/a.jpg#top', []));
        self::assertSame('images/users/x/revision-1/a.jpg#top', $paths->rewriteMediaValue('images/a.jpg#top', self::MAP));
    }

    public function testRewriteKeepsTheEncoding(): void
    {
        $map = ['images/my photo.jpg' => 'images/users/x/my photo.jpg'];

        self::assertSame('images/users/x/my%20photo.jpg', self::paths()->rewriteMediaValue('images/my%20photo.jpg', $map));
        self::assertSame('images/users/x/my photo.jpg', self::paths()->rewriteMediaValue('images/my photo.jpg', $map));
    }

    public function testRewriteImages(): void
    {
        $json = '{"image_intro":"images\/a.jpg#joomlaImage:\/\/local-images\/a.jpg?width=1&height=2",'
            . '"image_intro_alt":"","image_fulltext":"images\/b.jpg"}';
        $new  = json_decode(self::paths()->rewriteImages($json, self::MAP), true);

        self::assertSame('images/users/x/revision-1/a.jpg#joomlaImage://local-images/users/x/revision-1/a.jpg?width=1&height=2', $new['image_intro']);
        self::assertSame('images/b.jpg', $new['image_fulltext']);
        self::assertSame('', $new['image_intro_alt']);

        // Unchanged input comes back byte for byte.
        self::assertSame($json, self::paths()->rewriteImages($json, ['images/z.jpg' => 'images/y.jpg']));
        self::assertSame($json, self::paths()->rewriteImages($json, []));
        self::assertSame('nonsense', self::paths()->rewriteImages('nonsense', self::MAP));
    }

    public function testRewriteHtmlChangesOnlyTheAttributes(): void
    {
        $html = "<p class=\"x\">See images/a.jpg <img src=\"images/a.jpg\" alt='images/a.jpg' data-path=\"local-images:/a.jpg\">"
            . "<img SRC='/site/images/a.jpg'><img srcset=\"images/a.jpg 1x, images/b.jpg 2x\"><a href=\"images/a.jpg?dl=1\">x</a></p>";

        $expected = "<p class=\"x\">See images/a.jpg <img src=\"images/users/x/revision-1/a.jpg\" alt='images/a.jpg'"
            . " data-path=\"local-images:/users/x/revision-1/a.jpg\">"
            . "<img SRC='/site/images/users/x/revision-1/a.jpg'><img srcset=\"images/users/x/revision-1/a.jpg 1x, images/b.jpg 2x\">"
            . '<a href="images/users/x/revision-1/a.jpg?dl=1">x</a></p>';

        self::assertSame($expected, self::paths()->rewriteHtml($html, self::MAP));
        self::assertSame($html, self::paths()->rewriteHtml($html, []));
        self::assertSame('', self::paths()->rewriteHtml('', self::MAP));
    }

    public function testRewriteHtmlEscapesTheNewValue(): void
    {
        $map = ['images/a.jpg' => 'images/users/o"neil/a.jpg'];

        self::assertSame('<img src="images/users/o&quot;neil/a.jpg">', self::paths()->rewriteHtml('<img src="images/a.jpg">', $map));
    }

    public function testEntitiesInAttributesAreDecodedFirst(): void
    {
        $map  = ['images/a&b.jpg' => 'images/users/x/a&b.jpg'];
        $html = '<img src="images/a&amp;b.jpg">';

        self::assertSame(['images/a&b.jpg'], self::paths()->referencesInHtml($html));
        self::assertSame('<img src="images/users/x/a&amp;b.jpg">', self::paths()->rewriteHtml($html, $map));
    }
}
