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
 * One revision in progress: a row of #__workflow_revisions.
 *
 * The original stays published; the copy is the draft that is edited and reviewed.
 */
final class RevisionRecord
{
	/**
	 * @param   string       $context           e.g. com_content.article
	 * @param   int          $originalId        The published item
	 * @param   int          $copyId            The draft copy
	 * @param   int          $createdBy         The user who started the revision
	 * @param   string       $created           When the revision started (SQL datetime, UTC)
	 * @param   int          $originalStageId   The stage of the original when the revision started
	 * @param   string|null  $originalModified  The original's "modified" when the revision started
	 * @param   string|null  $conflictSeen      The original's "modified" a reviewer was already warned about
	 */
	public function __construct(
		public readonly string $context,
		public readonly int $originalId,
		public readonly int $copyId,
		public readonly int $createdBy,
		public readonly string $created,
		public readonly int $originalStageId,
		public readonly ?string $originalModified = null,
		public readonly ?string $conflictSeen = null,
	) {
	}

	/**
	 * A record from a database row (an object with the column names as properties).
	 */
	public static function fromRow(object $row): self
	{
		$vars = get_object_vars($row);

		return new self(
			(string) ($vars['context'] ?? ''),
			(int) ($vars['original_id'] ?? 0),
			(int) ($vars['copy_id'] ?? 0),
			(int) ($vars['created_by'] ?? 0),
			(string) ($vars['created'] ?? ''),
			(int) ($vars['original_stage_id'] ?? 0),
			self::dateOrNull($vars['original_modified'] ?? null),
			self::dateOrNull($vars['conflict_seen'] ?? null),
		);
	}

	/**
	 * The record as a database row.
	 *
	 * @return  array<string, int|string|null>
	 */
	public function toRow(): array
	{
		return [
			'context'           => $this->context,
			'original_id'       => $this->originalId,
			'copy_id'           => $this->copyId,
			'created_by'        => $this->createdBy,
			'created'           => $this->created,
			'original_stage_id' => $this->originalStageId,
			'original_modified' => $this->originalModified,
			'conflict_seen'     => $this->conflictSeen,
		];
	}

	/**
	 * The same record, with the original's "modified" a reviewer has now been warned about.
	 */
	public function withConflictSeen(?string $modified): self
	{
		return new self(
			$this->context,
			$this->originalId,
			$this->copyId,
			$this->createdBy,
			$this->created,
			$this->originalStageId,
			$this->originalModified,
			self::dateOrNull($modified),
		);
	}

	/**
	 * An empty or "zero" date is no date.
	 */
	public static function dateOrNull(mixed $value): ?string
	{
		if (!\is_string($value)) {
			return null;
		}

		$value = trim($value);

		if ($value === '' || str_starts_with($value, '0000-00-00')) {
			return null;
		}

		return $value;
	}
}
