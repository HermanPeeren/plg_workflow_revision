<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Support;

use Yepr\Plugin\Workflow\Revision\Media\FileStore;

/**
 * Files in memory: path => content. Paths that are in $broken cannot be copied to.
 */
final class MemoryFileStore implements FileStore
{
    /** @var list<array{string, string}> */
    public array $copies = [];

    /**
     * @param  array<string, string>  $files
     * @param  list<string>           $broken
     */
    public function __construct(public array $files = [], private readonly array $broken = [])
    {
    }

    public function isFile(string $path): bool
    {
        return isset($this->files[$path]);
    }

    public function sameContent(string $a, string $b): bool
    {
        return isset($this->files[$a], $this->files[$b]) && $this->files[$a] === $this->files[$b];
    }

    public function copy(string $from, string $to): void
    {
        if (!isset($this->files[$from]) || isset($this->files[$to]) || \in_array($to, $this->broken, true)) {
            throw new \RuntimeException('Cannot copy ' . $from);
        }

        $this->files[$to] = $this->files[$from];
        $this->copies[]   = [$from, $to];
    }
}
