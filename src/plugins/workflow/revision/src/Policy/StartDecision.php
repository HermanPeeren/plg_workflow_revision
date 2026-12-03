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
 * Whether a user may start a revision of an item, and if not, why not.
 */
enum StartDecision: string
{
	/** The user may start a revision. */
	case Allowed = 'allowed';

	/** The user already revises this item: continue with the draft. */
	case ContinueOwn = 'continue';

	/** Somebody else revises this item now. */
	case InRevisionByOther = 'other';

	/** Not logged in. */
	case Guest = 'guest';

	/** Not the item's author, and not in a group that may revise items of others. */
	case NotAuthor = 'not_author';

	/** The author, but not in a group that may revise their own items. */
	case NotInGroup = 'not_in_group';

	/** No "start revision" transition from the item's stage that the user may run. */
	case NoTransition = 'no_transition';

	/** The item is not in the language that may be revised: it is a translation. */
	case OtherLanguage = 'other_language';

	/**
	 * Does the frontend show a button for this?
	 */
	public function showsButton(): bool
	{
		return $this === self::Allowed || $this === self::ContinueOwn;
	}
}
