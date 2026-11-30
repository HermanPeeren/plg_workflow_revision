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
 * Give a draft copy its own copies of the media files its reviser cannot reach.
 *
 * Takes the draft's text columns (the images JSON and the HTML columns), finds the local
 * files they refer to, copies the ones outside the reviser's folder into it (ImageCopier)
 * and rewrites the references to the copies. Files that could not be copied keep their
 * old reference.
 *
 * Plain PHP: unit-tested with an in-memory FileStore.
 */
final class DraftMedia
{
	public function __construct(private readonly MediaPaths $paths, private readonly ImageCopier $copier)
	{
	}

	/**
	 * @param   array<string, string>  $columns       Column => value: the HTML columns and the images JSON
	 * @param   list<string>           $jsonColumns   Which of them hold media field JSON ("images")
	 * @param   string                 $userFolder    The folder the reviser can reach
	 * @param   string                 $targetFolder  Where the copies go
	 *
	 * @return  array{columns: array<string, string>, copied: array<string, string>}
	 *          The columns that changed, and old path => new path of what was copied
	 */
	public function localise(array $columns, array $jsonColumns, string $userFolder, string $targetFolder): array
	{
		$references = [];

		foreach ($columns as $column => $value) {
			$found = \in_array($column, $jsonColumns, true)
				? $this->paths->referencesInImages($value)
				: $this->paths->referencesInHtml($value);

			foreach ($found as $path) {
				$references[$path] = $path;
			}
		}

		$copied = $this->copier->copy($this->copier->plan(array_values($references), $userFolder, $targetFolder));

		if ($copied === []) {
			return ['columns' => [], 'copied' => []];
		}

		$changed = [];

		foreach ($columns as $column => $value) {
			$new = \in_array($column, $jsonColumns, true)
				? $this->paths->rewriteImages($value, $copied)
				: $this->paths->rewriteHtml($value, $copied);

			if ($new !== $value) {
				$changed[$column] = $new;
			}
		}

		return ['columns' => $changed, 'copied' => $copied];
	}
}
