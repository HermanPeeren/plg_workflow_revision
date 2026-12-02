<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Media;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The site's files on the local disk, below the site root.
 *
 * Every path is checked to stay below the root (no "..", no absolute paths, no symlink
 * out of the site), so a reference in an article cannot make the plugin read or write
 * anywhere else. Files are copied on disk, never read into memory as a whole.
 */
final class LocalFileStore implements FileStore
{
	private string $root;

	/**
	 * @param   string  $root  The site root (JPATH_ROOT)
	 */
	public function __construct(string $root)
	{
		$real = realpath($root);

		if ($real === false) {
			throw new \InvalidArgumentException('The site root does not exist.');
		}

		$this->root = rtrim(str_replace('\\', '/', $real), '/');
	}

	public function isFile(string $path): bool
	{
		$full = $this->existing($path);

		return $full !== null && is_file($full);
	}

	public function sameContent(string $a, string $b): bool
	{
		$fullA = $this->existing($a);
		$fullB = $this->existing($b);

		if ($fullA === null || $fullB === null || !is_file($fullA) || !is_file($fullB)) {
			return false;
		}

		return filesize($fullA) === filesize($fullB) && hash_file('sha256', $fullA) === hash_file('sha256', $fullB);
	}

	public function copy(string $from, string $to): void
	{
		$source = $this->existing($from);
		$target = $this->full($to);

		if ($source === null || !is_file($source) || $target === null) {
			throw new \RuntimeException('Cannot copy ' . $from);
		}

		if (file_exists($target)) {
			throw new \RuntimeException('Will not overwrite ' . $to);
		}

		$folder = \dirname($target);

		// Before creating folders: the part that exists may be a symlink out of the site.
		$existing = $folder;

		while (!is_dir($existing) && \dirname($existing) !== $existing) {
			$existing = \dirname($existing);
		}

		$realExisting = realpath($existing);

		if ($realExisting === false || !$this->isBelowRoot(str_replace('\\', '/', $realExisting) . '/')) {
			throw new \RuntimeException('Not below the site root: ' . $to);
		}

		if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
			throw new \RuntimeException('Cannot create the folder for ' . $to);
		}

		// The folder may be a symlink out of the site: check where it really is.
		$realFolder = realpath($folder);

		if ($realFolder === false || !$this->isBelowRoot(str_replace('\\', '/', $realFolder))) {
			throw new \RuntimeException('Not below the site root: ' . $to);
		}

		if (!copy($source, $target)) {
			throw new \RuntimeException('Cannot copy ' . $from . ' to ' . $to);
		}
	}

	/**
	 * The full path of an existing file or folder below the root, or null.
	 */
	private function existing(string $path): ?string
	{
		$full = $this->full($path);

		if ($full === null) {
			return null;
		}

		$real = realpath($full);

		if ($real === false) {
			return null;
		}

		$real = str_replace('\\', '/', $real);

		return $this->isBelowRoot($real) ? $real : null;
	}

	/**
	 * The full path below the root, or null for a path that tries to leave it.
	 */
	private function full(string $path): ?string
	{
		$path = str_replace('\\', '/', $path);

		if ($path === '' || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('#^[a-z]:#i', $path)) {
			return null;
		}

		foreach (explode('/', $path) as $segment) {
			if ($segment === '..') {
				return null;
			}
		}

		return $this->root . '/' . ltrim($path, '/');
	}

	private function isBelowRoot(string $real): bool
	{
		return str_starts_with($real, $this->root . '/');
	}
}
