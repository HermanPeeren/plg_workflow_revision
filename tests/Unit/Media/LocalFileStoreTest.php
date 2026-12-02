<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Media;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Media\LocalFileStore;

/**
 * Files below a site root, in a temporary folder.
 */
final class LocalFileStoreTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/plg-workflow-revision-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/site/images/sub', 0777, true);
        file_put_contents($this->root . '/site/images/a.jpg', 'A');
        file_put_contents($this->root . '/site/images/sub/b.jpg', 'B');
        file_put_contents($this->root . '/site/images/a-same.jpg', 'A');
        file_put_contents($this->root . '/secret.txt', 'S');
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->remove($path . '/' . $entry);
                }
            }

            rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }

    private function store(): LocalFileStore
    {
        return new LocalFileStore($this->root . '/site');
    }

    public function testANonExistingRoot(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocalFileStore($this->root . '/nowhere');
    }

    public function testIsFile(): void
    {
        $store = $this->store();

        self::assertTrue($store->isFile('images/a.jpg'));
        self::assertTrue($store->isFile('images/sub/b.jpg'));
        self::assertFalse($store->isFile('images/sub'), 'a folder');
        self::assertFalse($store->isFile('images/none.jpg'));
        self::assertFalse($store->isFile('../secret.txt'));
        self::assertFalse($store->isFile('images/../../secret.txt'));
        self::assertFalse($store->isFile($this->root . '/secret.txt'), 'absolute');
        self::assertFalse($store->isFile(''));
    }

    public function testSameContent(): void
    {
        $store = $this->store();

        self::assertTrue($store->sameContent('images/a.jpg', 'images/a-same.jpg'));
        self::assertFalse($store->sameContent('images/a.jpg', 'images/sub/b.jpg'));
        self::assertFalse($store->sameContent('images/a.jpg', 'images/none.jpg'));
    }

    public function testCopyMakesTheFolders(): void
    {
        $this->store()->copy('images/sub/b.jpg', 'images/users/author/revision-1/sub/b.jpg');

        self::assertSame('B', file_get_contents($this->root . '/site/images/users/author/revision-1/sub/b.jpg'));
    }

    public function testCopyNeverOverwrites(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->store()->copy('images/sub/b.jpg', 'images/a.jpg');
    }

    public function testCopyStaysInTheSite(): void
    {
        $store = $this->store();

        foreach ([['../secret.txt', 'images/s.txt'], ['images/a.jpg', '../a.jpg'], ['images/none.jpg', 'images/n.jpg']] as [$from, $to]) {
            try {
                $store->copy($from, $to);
                self::fail('copied ' . $from . ' to ' . $to);
            } catch (\RuntimeException) {
                self::assertFileDoesNotExist($this->root . '/a.jpg');
                self::assertFileDoesNotExist($this->root . '/site/images/s.txt');
            }
        }
    }

    public function testOnlyMediaFileTypesAreCopied(): void
    {
        file_put_contents($this->root . '/site/images/evil.php', '<?php');
        $store = new LocalFileStore($this->root . '/site', ['jpg', '.PNG']);

        $store->copy('images/a.jpg', 'images/users/author/a.jpg');
        self::assertFileExists($this->root . '/site/images/users/author/a.jpg');

        $this->expectException(\RuntimeException::class);
        $store->copy('images/evil.php', 'images/users/author/evil.php');
    }

    public function testFilesAboveTheSizeAreNotCopied(): void
    {
        file_put_contents($this->root . '/site/images/big.jpg', str_repeat('x', 11));
        $store = new LocalFileStore($this->root . '/site', [], 10);

        $store->copy('images/a.jpg', 'images/users/author/a.jpg');
        self::assertFileExists($this->root . '/site/images/users/author/a.jpg');

        $this->expectException(\RuntimeException::class);
        $store->copy('images/big.jpg', 'images/users/author/big.jpg');
    }

    public function testASymlinkInAMediaFolderIsNotFollowedOutOfIt(): void
    {
        file_put_contents($this->root . '/site/configuration.php', '<?php // secret');

        if (!@symlink($this->root . '/site/configuration.php', $this->root . '/site/images/config.jpg')) {
            self::markTestSkipped('This system cannot make a symlink.');
        }

        try {
            $this->store()->copy('images/config.jpg', 'images/users/author/config.jpg');
            self::fail('copied a file outside the media folder');
        } catch (\RuntimeException) {
            self::assertFileDoesNotExist($this->root . '/site/images/users/author/config.jpg');
        }
    }

    public function testADanglingSymlinkTargetIsNotWrittenThrough(): void
    {
        mkdir($this->root . '/site/images/users/author', 0777, true);

        if (!@symlink($this->root . '/outside.jpg', $this->root . '/site/images/users/author/a.jpg')) {
            self::markTestSkipped('This system cannot make a symlink.');
        }

        try {
            $this->store()->copy('images/a.jpg', 'images/users/author/a.jpg');
            self::fail('wrote through a dangling symlink');
        } catch (\RuntimeException) {
            self::assertFileDoesNotExist($this->root . '/outside.jpg');
        }
    }

    public function testCopyMakesNoFoldersThroughASymlinkOutOfTheSite(): void
    {
        mkdir($this->root . '/outside');

        if (!@symlink($this->root . '/outside', $this->root . '/site/images/users')) {
            self::markTestSkipped('This system cannot make a symlink.');
        }

        try {
            $this->store()->copy('images/a.jpg', 'images/users/author/revision-1/a.jpg');
            self::fail('copied through the symlink');
        } catch (\RuntimeException) {
            self::assertDirectoryDoesNotExist($this->root . '/outside/author');
        }
    }
}
