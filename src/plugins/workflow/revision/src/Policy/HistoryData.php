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
 * The versions of the draft copy become versions of the original.
 *
 * A version is the JSON of the item as it was saved (#__history.version_data). The
 * copy's versions name the copy's ID, the draft category, the copy's alias and the
 * reviser as author; restoring one of them on the original would move the original into
 * the draft category. So those values are replaced by the original's.
 *
 * Plain PHP, no Joomla: unit-tested on its own.
 */
final class HistoryData
{
	/**
	 * The history item_id of an item: "com_content.article.12".
	 */
	public static function itemId(string $context, int $id): string
	{
		return $context . '.' . $id;
	}

	/**
	 * @param   string                $json       The version's data
	 * @param   array<string, mixed>  $overrides  Column => the original's value
	 *
	 * @return  string  The rewritten JSON; the input unchanged if it is not a JSON object
	 */
	public static function rewrite(string $json, array $overrides): string
	{
		// Decoded into objects, not arrays: an empty object such as "tags":{} must stay an
		// object. As an array it would be written back as [], and Joomla's version history
		// (ContenthistoryHelper::decodeFields()) fails on a top-level array.
		$data = json_decode($json);

		// Not an object with columns: nothing to rewrite.
		if (!$data instanceof \stdClass) {
			return $json;
		}

		foreach ($overrides as $column => $value) {
			// Only what the version has: a version without a column stays without it.
			if (property_exists($data, $column)) {
				$data->{$column} = $value;
			}
		}

		$encoded = json_encode($data);

		return $encoded === false ? $json : $encoded;
	}
}
