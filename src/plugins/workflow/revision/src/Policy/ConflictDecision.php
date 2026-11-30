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
 * The outcome of ConflictPolicy::decide().
 */
enum ConflictDecision: string
{
	/** The original was not changed: copy back. */
	case Proceed = 'proceed';

	/** The original was changed: copy back anyway, and say so. */
	case ProceedWithWarning = 'warn';

	/** The original was changed: refuse this time, and remember the warning was given. */
	case AskConfirmation = 'confirm';

	/** The original was changed: refuse. */
	case Refuse = 'refuse';

	public function stopsTransition(): bool
	{
		return $this === self::AskConfirmation || $this === self::Refuse;
	}
}
