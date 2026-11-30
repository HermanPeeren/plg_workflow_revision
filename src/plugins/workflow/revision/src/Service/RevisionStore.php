<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Service;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionRecord;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The revisions in progress: the table #__workflow_revisions.
 */
final class RevisionStore
{
	private const TABLE = '#__workflow_revisions';

	/**
	 * Records read in this request, by "context:o:id" and "context:c:id".
	 *
	 * @var  array<string, RevisionRecord|null>
	 */
	private array $cache = [];

	public function __construct(private readonly DatabaseInterface $db)
	{
	}

	/**
	 * The revision of which this item is the original.
	 */
	public function forOriginal(string $context, int $originalId): ?RevisionRecord
	{
		return $this->find($context, 'original_id', $originalId);
	}

	/**
	 * The revision of which this item is the draft copy.
	 */
	public function forCopy(string $context, int $copyId): ?RevisionRecord
	{
		return $this->find($context, 'copy_id', $copyId);
	}

	/**
	 * The revisions a user started.
	 *
	 * @return  list<RevisionRecord>
	 */
	public function startedBy(int $userId, string $context): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName(self::TABLE))
			->where($db->quoteName('created_by') . ' = :userId')
			->where($db->quoteName('context') . ' = :context')
			->order($db->quoteName('created') . ' DESC')
			->bind(':userId', $userId, ParameterType::INTEGER)
			->bind(':context', $context);

		$records = [];

		foreach ($db->setQuery($query)->loadObjectList() as $row) {
			$records[] = RevisionRecord::fromRow($row);
		}

		return $records;
	}

	public function add(RevisionRecord $record): void
	{
		$row = (object) $record->toRow();

		$this->db->insertObject(self::TABLE, $row);
		$this->cache = [];
	}

	/**
	 * Remember that a reviewer was warned about this change of the original.
	 */
	public function markConflictSeen(RevisionRecord $record, ?string $modified): void
	{
		$db         = $this->db;
		$context    = $record->context;
		$originalId = $record->originalId;
		$query      = $db->createQuery()
			->update($db->quoteName(self::TABLE))
			->set($db->quoteName('conflict_seen') . ' = :seen')
			->where($db->quoteName('context') . ' = :context')
			->where($db->quoteName('original_id') . ' = :originalId')
			->bind(':seen', $modified, $modified === null ? ParameterType::NULL : ParameterType::STRING)
			->bind(':context', $context)
			->bind(':originalId', $originalId, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
		$this->cache = [];
	}

	/**
	 * The revision has ended (approved, or its draft or original is gone).
	 */
	public function remove(RevisionRecord $record): void
	{
		$db         = $this->db;
		$context    = $record->context;
		$originalId = $record->originalId;
		$query      = $db->createQuery()
			->delete($db->quoteName(self::TABLE))
			->where($db->quoteName('context') . ' = :context')
			->where($db->quoteName('original_id') . ' = :originalId')
			->bind(':context', $context)
			->bind(':originalId', $originalId, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
		$this->cache = [];
	}

	private function find(string $context, string $column, int $id): ?RevisionRecord
	{
		if ($id <= 0) {
			return null;
		}

		$key = $context . ':' . $column . ':' . $id;

		if (!\array_key_exists($key, $this->cache)) {
			$db    = $this->db;
			$query = $db->createQuery()
				->select('*')
				->from($db->quoteName(self::TABLE))
				->where($db->quoteName('context') . ' = :context')
				->where($db->quoteName($column) . ' = :id')
				->bind(':context', $context)
				->bind(':id', $id, ParameterType::INTEGER);

			$row               = $db->setQuery($query)->loadObject();
			$this->cache[$key] = \is_object($row) ? RevisionRecord::fromRow($row) : null;
		}

		return $this->cache[$key];
	}
}
