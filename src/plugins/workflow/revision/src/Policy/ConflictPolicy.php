<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Policy;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * What to do when the original was changed while its revision was in progress.
 *
 * The original stays published and can still be edited. When the revision is approved,
 * the copy is written over the original, so such a change would be lost (it stays in the
 * version history). The parameter "on_conflict" decides:
 *
 * - confirm (default): the first approval is refused with a message naming the change;
 *   running the transition again goes ahead, unless the original changed once more;
 * - warn: go ahead, with a warning;
 * - refuse: never copy back over a changed original (trash the draft and start again).
 *
 * Plain PHP, no Joomla: unit-tested on its own.
 */
final class ConflictPolicy
{
	public const CONFIRM = 'confirm';
	public const WARN    = 'warn';
	public const REFUSE  = 'refuse';

	private string $mode;

	public function __construct(mixed $mode)
	{
		$mode       = \is_string($mode) ? $mode : '';
		$this->mode = \in_array($mode, [self::CONFIRM, self::WARN, self::REFUSE], true) ? $mode : self::CONFIRM;
	}

	public function mode(): string
	{
		return $this->mode;
	}

	/**
	 * @param   RevisionRecord  $record           The revision
	 * @param   string|null     $currentModified  The original's "modified" now
	 */
	public function decide(RevisionRecord $record, ?string $currentModified): ConflictDecision
	{
		$recorded = RevisionRecord::dateOrNull($record->originalModified);
		$current  = RevisionRecord::dateOrNull($currentModified);

		// Without both dates there is nothing to compare: an item type without "modified".
		if ($recorded === null || $current === null || $recorded === $current) {
			return ConflictDecision::Proceed;
		}

		return match ($this->mode) {
			self::WARN   => ConflictDecision::ProceedWithWarning,
			self::REFUSE => ConflictDecision::Refuse,
			default      => $record->conflictSeen === $current ? ConflictDecision::ProceedWithWarning : ConflictDecision::AskConfirmation,
		};
	}
}
