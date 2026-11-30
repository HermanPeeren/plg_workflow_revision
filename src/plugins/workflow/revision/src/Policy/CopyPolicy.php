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
 * Which columns the draft copy gets, and which columns go back to the original.
 *
 * Columns are named generically (published, catid, created_by, ...) and mapped to the
 * table's own names by a callable, as Joomla's Table::getColumnAlias() does: for articles
 * "published" is "state".
 *
 * The draft copy is a new, unpublished, not featured item in the Revision Draft category,
 * created by the reviser (so "edit own" lets them edit it), with an alias of its own.
 *
 * On approval only the content goes back: title, text, images, links, metadata, options,
 * note and the like. Everything about the original's place and life stays: its ID, asset,
 * alias, category, state, featured, author, dates, access, language, hits and ordering.
 *
 * Plain PHP, no Joomla: unit-tested on its own.
 */
final class CopyPolicy
{
	/**
	 * Columns of the original that are never overwritten by the copy.
	 */
	public const KEEP_ON_COPY_BACK = [
		'asset_id',
		'alias',
		'catid',
		'published',
		'created',
		'created_by',
		'created_by_alias',
		'publish_up',
		'publish_down',
		'featured',
		'featured_up',
		'featured_down',
		'hits',
		'ordering',
		'checked_out',
		'checked_out_time',
		'version',
		'access',
		'language',
		'modified',
		'modified_by',
	];

	/**
	 * @var  callable(string): string
	 */
	private $column;

	/**
	 * @param   string                          $key     The primary key column
	 * @param   (callable(string): string)|null  $column  Generic column name → the table's column name
	 */
	public function __construct(private readonly string $key = 'id', ?callable $column = null)
	{
		$this->column = $column ?? static fn (string $name): string => $name;
	}

	/**
	 * The row of the draft copy, made from the original's row.
	 *
	 * @param   array<string, mixed>  $original    The original's row
	 * @param   int                   $categoryId  The Revision Draft category
	 * @param   string                $alias       The copy's unique alias (AliasPolicy)
	 * @param   int                   $userId      The reviser
	 * @param   string                $now         SQL datetime
	 *
	 * @return  array<string, mixed>
	 */
	public function draft(array $original, int $categoryId, string $alias, int $userId, string $now): array
	{
		$row              = $original;
		$row[$this->key]  = 0;

		$set = [
			'asset_id'         => 0,
			'catid'            => $categoryId,
			'alias'            => $alias,
			'published'        => 0,
			'featured'         => 0,
			'created'          => $now,
			'created_by'       => $userId,
			'modified'         => $now,
			'modified_by'      => $userId,
			'hits'             => 0,
			'version'          => 1,
			'ordering'         => 0,
			'checked_out'      => null,
			'checked_out_time' => null,
		];

		foreach ($set as $generic => $value) {
			$column = ($this->column)($generic);

			if (\array_key_exists($column, $row)) {
				$row[$column] = $value;
			}
		}

		return $row;
	}

	/**
	 * The data to save over the original: the copy's content, the original's key and
	 * category (a save needs them), and nothing of what KEEP_ON_COPY_BACK protects.
	 *
	 * @param   array<string, mixed>  $original  The original's row
	 * @param   array<string, mixed>  $copy      The copy's row
	 *
	 * @return  array<string, mixed>
	 */
	public function copyBack(array $original, array $copy): array
	{
		$keep = [$this->key => true];

		foreach (self::KEEP_ON_COPY_BACK as $generic) {
			$keep[($this->column)($generic)] = true;
		}

		$data = [];

		foreach ($copy as $column => $value) {
			if (!isset($keep[$column]) && \array_key_exists($column, $original)) {
				$data[$column] = $value;
			}
		}

		$data[$this->key] = $original[$this->key] ?? 0;

		$catid = ($this->column)('catid');

		if (\array_key_exists($catid, $original)) {
			$data[$catid] = $original[$catid];
		}

		return $data;
	}

	/**
	 * The values that make a version of the copy (in the version history) a version of
	 * the original: restoring it must not move the original into the draft category.
	 *
	 * @param   array<string, mixed>  $original  The original's row
	 *
	 * @return  array<string, mixed>
	 */
	public function historyOverrides(array $original): array
	{
		$overrides = [];

		foreach (array_merge([$this->key], self::KEEP_ON_COPY_BACK) as $generic) {
			$column = $generic === $this->key ? $generic : ($this->column)($generic);

			// Dates and counters of the original are not what the version was about.
			if (\in_array($generic, ['modified', 'modified_by', 'version', 'hits', 'checked_out', 'checked_out_time'], true)) {
				continue;
			}

			if (\array_key_exists($column, $original)) {
				$overrides[$column] = $original[$column];
			}
		}

		return $overrides;
	}
}
