<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Media;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Media\DraftMedia;
use Yepr\Plugin\Workflow\Revision\Media\ImageCopier;
use Yepr\Plugin\Workflow\Revision\Media\MediaPaths;
use Yepr\Plugin\Workflow\Revision\Tests\Support\MemoryFileStore;

/**
 * Copying the media a jailed reviser cannot reach into their own folder.
 */
final class ImageCopierTest extends TestCase
{
    private const USER   = 'images/users/author';
    private const TARGET = 'images/users/author/revision-12';

    public function testRevisionFolder(): void
    {
        self::assertSame(self::TARGET, ImageCopier::revisionFolder('/images/users/author/', 12));
    }

    public function testPlanKeepsTheSubfolders(): void
    {
        $files = new MemoryFileStore([
            'images/a.jpg'           => 'A',
            'images/headers/b.jpg'   => 'B',
            'images/users/author/c.jpg' => 'C',
        ]);

        $plan = (new ImageCopier($files))->plan(
            ['images/a.jpg', 'images/headers/b.jpg', 'images/users/author/c.jpg', 'images/missing.jpg', 'images/a.jpg'],
            self::USER,
            self::TARGET
        );

        self::assertSame([
            'images/a.jpg'         => self::TARGET . '/a.jpg',
            'images/headers/b.jpg' => self::TARGET . '/headers/b.jpg',
        ], $plan, 'own files and missing files stay as they are');
    }

    public function testPlanReusesTheSameFileAndNumbersADifferentOne(): void
    {
        $files = new MemoryFileStore([
            'images/a.jpg'               => 'A',
            'images/b.jpg'               => 'B',
            self::TARGET . '/a.jpg'      => 'A',
            self::TARGET . '/b.jpg'      => 'other',
            self::TARGET . '/b-2.jpg'    => 'other too',
        ]);

        $plan = (new ImageCopier($files))->plan(['images/a.jpg', 'images/b.jpg'], self::USER, self::TARGET);

        self::assertSame([
            'images/a.jpg' => self::TARGET . '/a.jpg',
            'images/b.jpg' => self::TARGET . '/b-3.jpg',
        ], $plan);
    }

    public function testTwoSourcesNeverGetTheSameTarget(): void
    {
        $files = new MemoryFileStore([
            'images/x.jpg' => 'X',
            'files/x.jpg'  => 'Y',
            'images/README' => 'R',
        ]);

        $plan = (new ImageCopier($files))->plan(['images/x.jpg', 'files/x.jpg', 'images/README'], self::USER, self::TARGET);

        self::assertSame([
            'images/x.jpg'  => self::TARGET . '/x.jpg',
            'files/x.jpg'   => self::TARGET . '/x-2.jpg',
            'images/README' => self::TARGET . '/README',
        ], $plan);
    }

    public function testCopyReturnsWhatSucceeded(): void
    {
        $files = new MemoryFileStore([
            'images/a.jpg'          => 'A',
            'images/b.jpg'          => 'B',
            self::TARGET . '/c.jpg' => 'C',
            'images/c.jpg'          => 'C',
        ], [self::TARGET . '/b.jpg']);

        $copier = new ImageCopier($files);
        $done   = $copier->copy([
            'images/a.jpg' => self::TARGET . '/a.jpg',
            'images/b.jpg' => self::TARGET . '/b.jpg',
            'images/c.jpg' => self::TARGET . '/c.jpg',
        ]);

        self::assertSame([
            'images/a.jpg' => self::TARGET . '/a.jpg',
            'images/c.jpg' => self::TARGET . '/c.jpg',
        ], $done);
        self::assertSame([['images/a.jpg', self::TARGET . '/a.jpg']], $files->copies, 'an existing copy is not copied again');
    }

    public function testDraftMediaLocalisesColumns(): void
    {
        $files = new MemoryFileStore([
            'images/a.jpg'              => 'A',
            'images/headers/b.jpg'      => 'B',
            'images/users/author/own.jpg' => 'O',
        ]);
        $media = new DraftMedia(new MediaPaths(['images'], 'http://localhost/', ''), new ImageCopier($files));

        $result = $media->localise(
            [
                'images'    => '{"image_intro":"images\/headers\/b.jpg#joomlaImage:\/\/local-images\/headers\/b.jpg?width=1&height=1"}',
                'introtext' => '<img src="images/a.jpg"><img src="images/users/author/own.jpg">',
                'fulltext'  => '<p>No images</p>',
            ],
            ['images'],
            self::USER,
            self::TARGET
        );

        self::assertSame([
            'images/headers/b.jpg' => self::TARGET . '/headers/b.jpg',
            'images/a.jpg'         => self::TARGET . '/a.jpg',
        ], $result['copied']);
        self::assertSame(['images', 'introtext'], array_keys($result['columns']));
        self::assertSame('<img src="' . self::TARGET . '/a.jpg"><img src="images/users/author/own.jpg">', $result['columns']['introtext']);
        $images = json_decode($result['columns']['images'], true);
        self::assertStringContainsString('local-images/users/author/revision-12/headers/b.jpg', (string) $images['image_intro']);
        self::assertSame('A', $files->files[self::TARGET . '/a.jpg']);
    }

    public function testDraftMediaWithNothingToCopy(): void
    {
        $media = new DraftMedia(new MediaPaths(['images']), new ImageCopier(new MemoryFileStore(['images/users/author/a.jpg' => 'A'])));

        self::assertSame(
            ['columns' => [], 'copied' => []],
            $media->localise(['introtext' => '<img src="images/users/author/a.jpg"><img src="images/gone.jpg">'], [], self::USER, self::TARGET)
        );
    }
}
