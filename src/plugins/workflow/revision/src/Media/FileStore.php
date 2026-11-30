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
 * The site's files, by paths relative to the site root ("images/a.jpg").
 *
 * Behind an interface so the image copier is tested without a file system.
 */
interface FileStore
{
	public function isFile(string $path): bool;

	/**
	 * Are both files there with the same content?
	 */
	public function sameContent(string $a, string $b): bool;

	/**
	 * Copy a file, making the target's folders; overwrites nothing.
	 *
	 * @throws  \RuntimeException  When the copy fails
	 */
	public function copy(string $from, string $to): void;
}
