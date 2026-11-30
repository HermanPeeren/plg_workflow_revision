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
 * What a transition does to one item, given the transition's revision action and
 * whether the item is an original in revision, a draft copy, or neither.
 *
 * The transition option keeps the name and values of the first version of this plugin
 * (`revision_category`: draft, review, approved), so existing transitions keep working.
 */
enum RevisionStep: string
{
	/** Not a revision transition, or nothing to do for this item. */
	case None = 'none';

	/** Copy the published original to a new draft. */
	case Start = 'start';

	/** The original is already in revision: the transition is refused. */
	case AlreadyInRevision = 'already';

	/** Move the copy (back) to the Revision Draft category. */
	case ToDraft = 'draft';

	/** Move the copy to the Revision Review category. */
	case ToReview = 'review';

	/** Copy the approved copy back over the original, then delete the copy. */
	case Approve = 'approve';

	public const ACTION_DRAFT    = 'draft';
	public const ACTION_REVIEW   = 'review';
	public const ACTION_APPROVED = 'approved';

	/**
	 * @param   string               $action      The transition's `revision_category` option
	 * @param   RevisionRecord|null  $asOriginal  The revision of which this item is the original
	 * @param   RevisionRecord|null  $asCopy      The revision of which this item is the copy
	 */
	public static function resolve(string $action, ?RevisionRecord $asOriginal, ?RevisionRecord $asCopy): self
	{
		if (!\in_array($action, [self::ACTION_DRAFT, self::ACTION_REVIEW, self::ACTION_APPROVED], true)) {
			return self::None;
		}

		if ($asCopy !== null) {
			return match ($action) {
				self::ACTION_DRAFT    => self::ToDraft,
				self::ACTION_REVIEW   => self::ToReview,
				self::ACTION_APPROVED => self::Approve,
			};
		}

		// The published original of a running revision stays where it is.
		if ($asOriginal !== null) {
			return self::AlreadyInRevision;
		}

		return $action === self::ACTION_DRAFT ? self::Start : self::None;
	}

	/**
	 * Does this step stop the whole transition?
	 */
	public function stopsTransition(): bool
	{
		return $this === self::AlreadyInRevision;
	}
}
