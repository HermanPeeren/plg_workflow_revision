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
 * Copies the media files of a draft that its reviser cannot reach into the reviser's own
 * folder, and says how the references must change.
 *
 * Which files: every local file the draft refers to that is not already inside the
 * reviser's folder, and that exists. Where to: "<user folder>/revision-<original ID>/"
 * followed by the file's path below its top folder, so files from different folders
 * never clash and their origin stays visible:
 *
 *   images/sampledata/cassiopeia/nasa1.jpg
 *   → images/users/bob/revision-12/sampledata/cassiopeia/nasa1.jpg
 *
 * A target that is already there with the same content (an earlier revision of the same
 * item) is reused; one with other content gets a number: nasa1-2.jpg.
 *
 * Plain PHP (the files behind FileStore): unit-tested on its own.
 */
final class ImageCopier
{
	public function __construct(private readonly FileStore $files)
	{
	}

	/**
	 * The folder for the copies of one revision.
	 */
	public static function revisionFolder(string $userFolder, int $originalId): string
	{
		return trim($userFolder, '/') . '/revision-' . $originalId;
	}

	/**
	 * Which files to copy where, without copying anything yet.
	 *
	 * @param   list<string>  $paths         The files the draft refers to (decoded, from the site root)
	 * @param   string        $userFolder    The folder the reviser can reach: "images/users/bob"
	 * @param   string        $targetFolder  Where the copies go: "images/users/bob/revision-12"
	 *
	 * @return  array<string, string>  Old path => new path; only files that need a copy
	 */
	public function plan(array $paths, string $userFolder, string $targetFolder): array
	{
		$plan     = [];
		$reserved = [];

		foreach ($paths as $path) {
			if (isset($plan[$path]) || MediaPaths::isInside($path, $userFolder) || !$this->files->isFile($path)) {
				continue;
			}

			// Below the top folder ("images/a/b.jpg" → "a/b.jpg").
			$parts  = explode('/', $path, 2);
			$wanted = trim($targetFolder, '/') . '/' . ($parts[1] ?? $parts[0]);
			$target = $this->freeName($path, $wanted, $reserved);

			$plan[$path]       = $target;
			$reserved[$target] = true;
		}

		return $plan;
	}

	/**
	 * Copy the files of a plan. A target that already holds the same file is kept.
	 *
	 * @param   array<string, string>  $plan  Old path => new path
	 *
	 * @return  array<string, string>  The part of the plan that succeeded
	 */
	public function copy(array $plan): array
	{
		$done = [];

		foreach ($plan as $from => $to) {
			try {
				if (!$this->files->isFile($to)) {
					$this->files->copy($from, $to);
				}

				$done[$from] = $to;
			} catch (\RuntimeException) {
				// Leave this reference as it was: the draft still shows the file.
			}
		}

		return $done;
	}

	/**
	 * The wanted name, or the first numbered one that is free or holds the same file.
	 *
	 * @param   array<string, true>  $reserved  Targets already given to other files of this plan
	 */
	private function freeName(string $source, string $wanted, array $reserved): string
	{
		$dot       = strrpos(basename($wanted), '.');
		$stem      = $dot === false ? $wanted : substr($wanted, 0, \strlen($wanted) - \strlen(basename($wanted)) + $dot);
		$extension = $dot === false ? '' : substr(basename($wanted), $dot);

		for ($n = 1;; $n++) {
			$candidate = $n === 1 ? $wanted : $stem . '-' . $n . $extension;

			if (isset($reserved[$candidate])) {
				continue;
			}

			if (!$this->files->isFile($candidate) || $this->files->sameContent($source, $candidate)) {
				return $candidate;
			}
		}
	}
}
