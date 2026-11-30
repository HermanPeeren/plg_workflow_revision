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
 * The alias of a draft copy.
 *
 * An alias must be unique within its category, and the copy lands in the Revision Draft
 * category, where an earlier revision of the same item (a trashed draft, one left after
 * a failure) may still have one. So: "<alias>-revision", then "<alias>-revision-2", ...
 * The original's alias is never changed, and is what the item has again after approval.
 *
 * Plain PHP, no Joomla: unit-tested on its own.
 */
final class AliasPolicy
{
	/**
	 * The alias column of #__content is varchar(400).
	 */
	public const MAX_LENGTH = 400;

	public const SUFFIX = 'revision';

	/**
	 * The pattern for a database LIKE that finds every alias this policy could produce.
	 */
	public static function likePattern(string $alias): string
	{
		$base = self::base($alias);

		return addcslashes($base, '%_\\') . '-' . self::SUFFIX . '%';
	}

	/**
	 * A unique alias for the copy.
	 *
	 * @param   string        $alias  The original's alias
	 * @param   list<string>  $taken  The aliases already used in the target category
	 */
	public static function unique(string $alias, array $taken): string
	{
		$base  = self::base($alias);
		$taken = array_flip(array_map('strval', $taken));

		for ($n = 1;; $n++) {
			$suffix    = '-' . self::SUFFIX . ($n > 1 ? '-' . $n : '');
			$candidate = self::cut($base, self::MAX_LENGTH - \strlen($suffix)) . $suffix;

			if (!isset($taken[$candidate])) {
				return $candidate;
			}
		}
	}

	/**
	 * The alias without a revision suffix of an earlier copy: a copy of a copy does not get
	 * "-revision-revision".
	 */
	private static function base(string $alias): string
	{
		$alias = trim($alias);
		$alias = (string) preg_replace('/-' . self::SUFFIX . '(-\d+)?$/', '', $alias);

		return $alias !== '' ? $alias : 'item';
	}

	/**
	 * Cut to a byte length without breaking a UTF-8 character (unicode aliases are allowed).
	 */
	private static function cut(string $text, int $bytes): string
	{
		if (\strlen($text) <= $bytes) {
			return $text;
		}

		$text = substr($text, 0, $bytes);

		// Drop a broken multi-byte sequence at the end.
		while ($text !== '' && !preg_match('//u', $text)) {
			$text = substr($text, 0, -1);
		}

		return rtrim($text, '-');
	}
}
