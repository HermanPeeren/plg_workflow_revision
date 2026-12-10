<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Service;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Tag\TaggableTableInterface;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Yepr\Plugin\Workflow\Revision\Media\DraftMedia;
use Yepr\Plugin\Workflow\Revision\Media\ImageCopier;
use Yepr\Plugin\Workflow\Revision\Media\RestrictedFsJail;
use Yepr\Plugin\Workflow\Revision\Policy\AliasPolicy;
use Yepr\Plugin\Workflow\Revision\Policy\CopyPolicy;
use Yepr\Plugin\Workflow\Revision\Policy\HistoryData;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionRecord;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The database and file work of a revision: making the draft copy, moving it between the
 * revision categories, and copying it back over the original.
 *
 * The decisions are made by the plain classes in Policy/ and Media/; this class carries
 * them out on Joomla's tables and models.
 */
final class RevisionService
{
	/**
	 * Columns with HTML that may refer to media files.
	 */
	private const HTML_COLUMNS = ['introtext', 'fulltext', 'description'];

	/**
	 * Columns with media field JSON.
	 */
	private const JSON_COLUMNS = ['images'];

	/**
	 * @param   CMSApplicationInterface              $app         The application
	 * @param   DatabaseInterface                    $db          The database
	 * @param   RevisionStore                        $store       The revisions in progress
	 * @param   \Closure(): DraftMedia               $draftMedia  Makes the media copier (only when needed)
	 * @param   \Closure(): ?RestrictedFsJail        $jail        Restricted FS's rules, or null when it is not enabled
	 */
	public function __construct(
		private readonly CMSApplicationInterface $app,
		private readonly DatabaseInterface $db,
		private readonly RevisionStore $store,
		private readonly \Closure $draftMedia,
		private readonly \Closure $jail,
	) {
	}

	public function store(): RevisionStore
	{
		return $this->store;
	}

	/**
	 * Make the draft copy of a published original and record the revision.
	 *
	 * Runs after the "start revision" transition moved the original to the draft stage:
	 * the original goes back to the stage it was in, the copy gets the draft stage.
	 *
	 * @param   string  $context          e.g. com_content.article
	 * @param   int     $originalId       The original
	 * @param   int     $originalStageId  The original's stage before the transition
	 * @param   int     $draftStageId     The transition's target stage
	 * @param   int     $categoryId       The Revision Draft category
	 * @param   User    $user             The reviser
	 * @param   bool    $copyImages       Copy media files the reviser cannot reach (Restricted FS)
	 *
	 * @return  array{record: RevisionRecord, copied: array<string, string>}
	 *
	 * @throws  \RuntimeException
	 */
	public function start(
		string $context,
		int $originalId,
		int $originalStageId,
		int $draftStageId,
		int $categoryId,
		User $user,
		bool $copyImages
	): array {
		$original = $this->loadTable($context, $originalId);
		$row      = $this->rowOf($original);
		$policy   = $this->copyPolicy($original);
		$now      = Factory::getDate()->toSql();

		$aliasColumn = $original->getColumnAlias('alias');
		$oldAlias    = (string) ($row[$aliasColumn] ?? '');
		$alias       = AliasPolicy::unique($oldAlias, $this->aliasesIn($original, $categoryId, $oldAlias));
		$draft       = $policy->draft($row, $categoryId, $alias, (int) $user->id, $now);

		$copied = [];

		if ($copyImages) {
			[$draft, $copied] = $this->localiseMedia($draft, $user, $originalId);
		}

		$copy = $this->createTable($context);
		$copy->reset();

		// Tags go with the copy, through the Taggable behaviour.
		if ($copy instanceof TaggableTableInterface) {
			$copy->newTags = $this->tagIds($context, $originalId);
		}

		if (!$copy->bind($draft) || !$copy->check() || !$copy->store()) {
			throw new \RuntimeException('The draft copy could not be stored (is its alias free in the Revision Draft category?).');
		}

		$copyId = (int) $copy->{$copy->getKeyName()};

		$this->setStage($context, $originalId, $originalStageId);
		$this->createAssociation($context, $copyId, $draftStageId);
		$this->copyFieldValues($context, $originalId, $copyId);

		$modifiedColumn = $original->getColumnAlias('modified');

		$record = new RevisionRecord(
			$context,
			$originalId,
			$copyId,
			(int) $user->id,
			$now,
			$originalStageId,
			RevisionRecord::dateOrNull($row[$modifiedColumn] ?? null)
		);

		$this->store->add($record);

		return ['record' => $record, 'copied' => $copied];
	}

	/**
	 * Move the draft copy to a revision category, keeping its alias unique there.
	 *
	 * @throws  \RuntimeException
	 */
	public function moveCopy(string $context, int $copyId, int $categoryId): void
	{
		$copy      = $this->loadTable($context, $copyId);
		$catColumn = $copy->getColumnAlias('catid');

		if ((int) $copy->{$catColumn} === $categoryId) {
			return;
		}

		$aliasColumn = $copy->getColumnAlias('alias');
		$alias       = (string) $copy->{$aliasColumn};

		$copy->{$catColumn}   = $categoryId;
		$copy->{$aliasColumn} = AliasPolicy::unique($alias, $this->aliasesIn($copy, $categoryId, $alias));

		// Storing a taggable table without its tags removes them (Taggable behaviour).
		if ($copy instanceof TaggableTableInterface) {
			$copy->newTags = $this->tagIds($context, $copyId);
		}

		if (!$copy->check() || !$copy->store()) {
			throw new \RuntimeException('The draft copy could not be moved.');
		}
	}

	/**
	 * Copy the approved draft back over the original, move its version history to the
	 * original, delete the draft and end the revision.
	 *
	 * @param   string  $versionNote  The note of the original's new version
	 *
	 * @throws  \RuntimeException
	 */
	public function approve(RevisionRecord $record, string $versionNote): void
	{
		$context  = $record->context;
		$original = $this->loadTable($context, $record->originalId);
		$copy     = $this->loadTable($context, $record->copyId);
		$policy   = $this->copyPolicy($original);

		$originalRow = $this->rowOf($original);
		$copyRow     = $this->rowOf($copy);

		// 1. Custom fields: the draft's values replace the original's, before the save, so
		//    the new version has them. Kept, to put back when the save fails.
		$originalValues = $this->fieldValuesOf($context, $record->originalId);
		$this->replaceFieldValues($context, $record->copyId, $record->originalId);

		// 2. The content, through the component's model: tags, a new version, Smart Search,
		//    the cache and the save events, as for any edit.
		$data                 = $policy->copyBack($originalRow, $copyRow);
		$data['tags']         = $this->tagIds($context, $record->copyId);
		$data['version_note'] = $versionNote;

		$model = $this->createModel($context);

		if (!$model->save($data)) {
			$this->deleteFieldValues($context, $record->originalId);

			foreach ($originalValues as $row) {
				$this->db->insertObject('#__fields_values', $row);
			}

			throw new \RuntimeException('The original could not be saved.');
		}

		// 3. Only now: the draft's versions become versions of the original.
		$this->moveHistory($context, $record->copyId, $record->originalId, $policy->historyOverrides($originalRow));

		// 4. The draft is done.
		$this->deleteCopy($context, $record->copyId);
		$this->store->remove($record);
	}

	/**
	 * The original's "modified" as it is now.
	 */
	public function modifiedOf(string $context, int $id): ?string
	{
		try {
			$table = $this->loadTable($context, $id);
		} catch (\RuntimeException) {
			return null;
		}

		$column = $table->getColumnAlias('modified');

		return $table->hasField($column) ? RevisionRecord::dateOrNull((string) $table->{$column}) : null;
	}

	/**
	 * The stage an item is in, or 0.
	 */
	public function stageOf(string $context, int $id): int
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName('stage_id'))
			->from($db->quoteName('#__workflow_associations'))
			->where($db->quoteName('extension') . ' = :context')
			->where($db->quoteName('item_id') . ' = :id')
			->bind(':context', $context)
			->bind(':id', $id, ParameterType::INTEGER);

		return (int) $db->setQuery($query)->loadResult();
	}

	/**
	 * An item's state ("published" column), or null when the item type has none.
	 */
	public function stateOf(string $context, int $id): ?int
	{
		try {
			$table = $this->loadTable($context, $id);
		} catch (\RuntimeException) {
			return null;
		}

		$column = $table->getColumnAlias('published');

		return $table->hasField($column) ? (int) $table->{$column} : null;
	}

	/**
	 * Put an item's state back, without the state-change events: only used to undo a
	 * state change of the original that a "start revision" transition should not make.
	 */
	public function restoreState(string $context, int $id, int $state): void
	{
		$table  = $this->createTable($context);
		$column = $table->getColumnAlias('published');

		$db    = $this->db;
		$query = $db->createQuery()
			->update($db->quoteName($table->getTableName()))
			->set($db->quoteName($column) . ' = :state')
			->where($db->quoteName($table->getKeyName()) . ' = :id')
			->bind(':state', $state, ParameterType::INTEGER)
			->bind(':id', $id, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
	}

	/**
	 * Put an item's category back, without events: only used to undo a move of the
	 * original that a "start revision" transition should not make (Workflow - Category
	 * moves the item of a transition with a category to that category; on a "start
	 * revision" transition that would move the published original into Revision Draft).
	 */
	public function restoreCategory(string $context, int $id, int $categoryId): void
	{
		$table  = $this->createTable($context);
		$column = $table->getColumnAlias('catid');

		$db    = $this->db;
		$query = $db->createQuery()
			->update($db->quoteName($table->getTableName()))
			->set($db->quoteName($column) . ' = :catid')
			->where($db->quoteName($table->getKeyName()) . ' = :id')
			->bind(':catid', $categoryId, ParameterType::INTEGER)
			->bind(':id', $id, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
	}

	/**
	 * An item's "featured", or null when the item type has none.
	 */
	public function featuredOf(string $context, int $id): ?int
	{
		try {
			$table = $this->loadTable($context, $id);
		} catch (\RuntimeException) {
			return null;
		}

		return $table->hasField('featured') ? (int) $table->featured : null;
	}

	/**
	 * Put an item's "featured" back, through the component's model (com_content also keeps
	 * the featured table), with a before-event nobody listens to, as core's Featuring plugin
	 * does: only used to undo a change of the original that a "start revision" transition
	 * should not make.
	 */
	public function restoreFeatured(string $context, int $id, int $featured): void
	{
		$model = $this->createModel($context, ['event_before_change_featured' => 'onWorkflowRevisionRestoreFeatured']);

		if (method_exists($model, 'featured')) {
			$model->featured([$id], $featured);
		}
	}

	/**
	 * May this user see the item on the site: its access level is one of theirs, its
	 * category is published, and (unless $withinDates is false) it is within its publishing
	 * dates? (A reviser gets a full copy of the item.)
	 *
	 * @param   list<int>  $viewLevels   The user's view levels
	 * @param   bool       $withinDates  Check Start Publishing and Finish Publishing, as core
	 *                                   does for users who may not edit or publish the item
	 */
	public function isViewable(string $context, int $id, array $viewLevels, bool $withinDates = true): bool
	{
		try {
			$table = $this->loadTable($context, $id);
		} catch (\RuntimeException) {
			return false;
		}

		$access = $table->getColumnAlias('access');

		if ($table->hasField($access) && !\in_array((int) $table->{$access}, $viewLevels, true)) {
			return false;
		}

		if ($withinDates && !self::withinDates($table, Factory::getDate()->toSql())) {
			return false;
		}

		$catColumn = $table->getColumnAlias('catid');

		if (!$table->hasField($catColumn)) {
			return true;
		}

		$catId = (int) $table->{$catColumn};
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName(['published', 'access']))
			->from($db->quoteName('#__categories'))
			->where($db->quoteName('id') . ' = :id')
			->bind(':id', $catId, ParameterType::INTEGER);

		$category = $db->setQuery($query)->loadAssoc();

		return \is_array($category)
			&& (int) ($category['published'] ?? 0) === 1
			&& \in_array((int) ($category['access'] ?? 0), $viewLevels, true);
	}

	/**
	 * Is the item within its publishing dates (an empty date: no limit)?
	 *
	 * @param   string  $now  UTC, Y-m-d H:i:s, as the dates are stored
	 */
	private static function withinDates(Table $table, string $now): bool
	{
		$up   = $table->getColumnAlias('publish_up');
		$down = $table->getColumnAlias('publish_down');
		$from = $table->hasField($up) ? (string) $table->{$up} : '';
		$to   = $table->hasField($down) ? (string) $table->{$down} : '';

		return ($from === '' || $from <= $now) && ($to === '' || $to >= $now);
	}

	/**
	 * Who has the item open in an edit form, or 0.
	 */
	public function checkedOutBy(string $context, int $id): int
	{
		try {
			$table = $this->loadTable($context, $id);
		} catch (\RuntimeException) {
			return 0;
		}

		$column = $table->getColumnAlias('checked_out');

		return $table->hasField($column) ? (int) $table->{$column} : 0;
	}

	/**
	 * Put an item back in a stage, after a revision that could not start.
	 */
	public function restoreStage(string $context, int $id, int $stageId): void
	{
		if ($stageId > 0) {
			$this->setStage($context, $id, $stageId);
		}
	}

	/**
	 * The category an item is in, or 0.
	 */
	public function categoryOf(string $context, int $id): int
	{
		try {
			$table = $this->loadTable($context, $id);
		} catch (\RuntimeException) {
			return 0;
		}

		$column = $table->getColumnAlias('catid');

		return $table->hasField($column) ? (int) $table->{$column} : 0;
	}

	/**
	 * The author (created_by) of an item, or 0.
	 */
	public function authorOf(string $context, int $id): int
	{
		try {
			$table = $this->loadTable($context, $id);
		} catch (\RuntimeException) {
			return 0;
		}

		$column = $table->getColumnAlias('created_by');

		return $table->hasField($column) ? (int) $table->{$column} : 0;
	}

	/**
	 * The item's language code; '*' (all languages) when it has none.
	 *
	 * An item that cannot be loaded also gives '*': no transition can run on it anyway.
	 */
	public function languageOf(string $context, int $id): string
	{
		try {
			$table = $this->loadTable($context, $id);
		} catch (\RuntimeException) {
			return '*';
		}

		$column = $table->getColumnAlias('language');

		return $table->hasField($column) && (string) $table->{$column} !== '' ? (string) $table->{$column} : '*';
	}

	/**
	 * The table of the items in this context: com_content.article → Article.
	 *
	 * @throws  \RuntimeException
	 */
	public function createTable(string $context): Table
	{
		[$option, $name] = array_pad(explode('.', $context, 2), 2, '');

		$component = $this->app->bootComponent($option);

		if (!$component instanceof MVCFactoryServiceInterface) {
			throw new \RuntimeException('No tables for ' . $context);
		}

		$table = $component->getMVCFactory()->createTable(ucfirst($name), 'Administrator');

		if (!$table instanceof Table) {
			throw new \RuntimeException('No table for ' . $context);
		}

		return $table;
	}

	/**
	 * @throws  \RuntimeException
	 */
	private function loadTable(string $context, int $id): Table
	{
		$table = $this->createTable($context);

		if ($id <= 0 || !$table->load($id)) {
			throw new \RuntimeException(\sprintf('Item %d of %s not found.', $id, $context));
		}

		return $table;
	}

	/**
	 * The component's admin model for the items, for the copy back.
	 *
	 * @throws  \RuntimeException
	 */
	/**
	 * @param   array<string, mixed>  $config  More model configuration
	 */
	private function createModel(string $context, array $config = []): AdminModel
	{
		[$option, $name] = array_pad(explode('.', $context, 2), 2, '');

		$component = $this->app->bootComponent($option);

		if (!$component instanceof MVCFactoryServiceInterface) {
			throw new \RuntimeException('No model for ' . $context);
		}

		$model = $component->getMVCFactory()->createModel(ucfirst($name), 'Administrator', ['ignore_request' => true] + $config);

		if (!$model instanceof AdminModel) {
			throw new \RuntimeException('No model for ' . $context);
		}

		return $model;
	}

	/**
	 * The column values of a loaded table.
	 *
	 * @return  array<string, mixed>
	 */
	private function rowOf(Table $table): array
	{
		$row = [];

		foreach (array_keys($table->getFields()) as $column) {
			$row[(string) $column] = $table->{$column} ?? null;
		}

		return $row;
	}

	private function copyPolicy(Table $table): CopyPolicy
	{
		return new CopyPolicy($table->getKeyName(), static fn (string $name): string => $table->getColumnAlias($name));
	}

	/**
	 * The aliases in a category that a revision alias of this alias could clash with.
	 *
	 * @return  list<string>
	 */
	private function aliasesIn(Table $table, int $categoryId, string $alias): array
	{
		$db      = $this->db;
		$column  = $table->getColumnAlias('alias');
		$catid   = $table->getColumnAlias('catid');
		$pattern = AliasPolicy::likePattern($alias);
		$query   = $db->createQuery()
			->select($db->quoteName($column))
			->from($db->quoteName($table->getTableName()))
			->where($db->quoteName($catid) . ' = :catid')
			->where($db->quoteName($column) . ' LIKE :pattern')
			->bind(':catid', $categoryId, ParameterType::INTEGER)
			->bind(':pattern', $pattern);

		return array_values(array_map('strval', $db->setQuery($query)->loadColumn()));
	}

	/**
	 * Copy the media files the reviser cannot reach and point the draft to the copies.
	 *
	 * @param   array<string, mixed>  $draft  The draft's row
	 *
	 * @return  array{0: array<string, mixed>, 1: array<string, string>}  The row, and what was copied
	 */
	private function localiseMedia(array $draft, User $user, int $originalId): array
	{
		$jail = ($this->jail)();

		if (!$jail instanceof RestrictedFsJail || !$jail->applies((array) $user->groups)) {
			return [$draft, []];
		}

		$columns = [];

		foreach (array_merge(self::HTML_COLUMNS, self::JSON_COLUMNS) as $column) {
			if (isset($draft[$column]) && \is_string($draft[$column]) && $draft[$column] !== '') {
				$columns[$column] = $draft[$column];
			}
		}

		if ($columns === []) {
			return [$draft, []];
		}

		$userFolder = $jail->folderFor((string) $user->username);
		$result     = ($this->draftMedia)()->localise(
			$columns,
			self::JSON_COLUMNS,
			$userFolder,
			ImageCopier::revisionFolder($userFolder, $originalId)
		);

		foreach ($result['columns'] as $column => $value) {
			$draft[$column] = $value;
		}

		return [$draft, $result['copied']];
	}

	/**
	 * @return  list<int>
	 */
	private function tagIds(string $context, int $id): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName('tag_id'))
			->from($db->quoteName('#__contentitem_tag_map'))
			->where($db->quoteName('type_alias') . ' = :context')
			->where($db->quoteName('content_item_id') . ' = :id')
			->bind(':context', $context)
			->bind(':id', $id, ParameterType::INTEGER);

		return array_values(array_map('intval', $db->setQuery($query)->loadColumn()));
	}

	private function setStage(string $context, int $id, int $stageId): void
	{
		if ($stageId <= 0) {
			return;
		}

		$db    = $this->db;
		$query = $db->createQuery()
			->update($db->quoteName('#__workflow_associations'))
			->set($db->quoteName('stage_id') . ' = :stageId')
			->where($db->quoteName('extension') . ' = :context')
			->where($db->quoteName('item_id') . ' = :id')
			->bind(':stageId', $stageId, ParameterType::INTEGER)
			->bind(':context', $context)
			->bind(':id', $id, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
	}

	private function createAssociation(string $context, int $id, int $stageId): void
	{
		$this->deleteAssociation($context, $id);

		$row = (object) ['item_id' => $id, 'stage_id' => $stageId, 'extension' => $context];

		$this->db->insertObject('#__workflow_associations', $row);
	}

	private function deleteAssociation(string $context, int $id): void
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->delete($db->quoteName('#__workflow_associations'))
			->where($db->quoteName('extension') . ' = :context')
			->where($db->quoteName('item_id') . ' = :id')
			->bind(':context', $context)
			->bind(':id', $id, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
	}

	/**
	 * The IDs of the custom fields of this context.
	 *
	 * @return  list<int>
	 */
	private function fieldIds(string $context): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName('id'))
			->from($db->quoteName('#__fields'))
			->where($db->quoteName('context') . ' = :context')
			->bind(':context', $context);

		return array_values(array_map('intval', $db->setQuery($query)->loadColumn()));
	}

	private function copyFieldValues(string $context, int $fromId, int $toId): void
	{
		$fields = $this->fieldIds($context);

		if ($fields === []) {
			return;
		}

		$db     = $this->db;
		$fromKey = (string) $fromId;
		$query  = $db->createQuery()
			->select($db->quoteName(['field_id', 'value']))
			->from($db->quoteName('#__fields_values'))
			->whereIn($db->quoteName('field_id'), $fields)
			->where($db->quoteName('item_id') . ' = :itemId')
			->bind(':itemId', $fromKey);

		foreach ($db->setQuery($query)->loadObjectList() as $value) {
			$row = (object) ['field_id' => (int) $value->field_id, 'item_id' => (string) $toId, 'value' => $value->value];
			$db->insertObject('#__fields_values', $row);
		}
	}

	private function deleteFieldValues(string $context, int $id): void
	{
		$fields = $this->fieldIds($context);

		if ($fields === []) {
			return;
		}

		$db     = $this->db;
		$itemId = (string) $id;
		$query  = $db->createQuery()
			->delete($db->quoteName('#__fields_values'))
			->whereIn($db->quoteName('field_id'), $fields)
			->where($db->quoteName('item_id') . ' = :itemId')
			->bind(':itemId', $itemId);

		$db->setQuery($query)->execute();
	}

	/**
	 * An item's custom field values, as rows of #__fields_values.
	 *
	 * @return  list<object{field_id: int, item_id: string, value: mixed}>
	 */
	private function fieldValuesOf(string $context, int $id): array
	{
		$fields = $this->fieldIds($context);

		if ($fields === []) {
			return [];
		}

		$db    = $this->db;
		$key   = (string) $id;
		$query = $db->createQuery()
			->select($db->quoteName(['field_id', 'value']))
			->from($db->quoteName('#__fields_values'))
			->whereIn($db->quoteName('field_id'), $fields)
			->where($db->quoteName('item_id') . ' = :itemId')
			->bind(':itemId', $key);

		$rows = [];

		foreach ($db->setQuery($query)->loadObjectList() as $value) {
			$rows[] = (object) ['field_id' => (int) $value->field_id, 'item_id' => $key, 'value' => $value->value];
		}

		return $rows;
	}

	private function replaceFieldValues(string $context, int $fromId, int $toId): void
	{
		$this->deleteFieldValues($context, $toId);
		$this->copyFieldValues($context, $fromId, $toId);
	}

	/**
	 * The draft's versions become the original's: item_id, and the values that would
	 * move the original when such a version is restored.
	 *
	 * @param   array<string, mixed>  $overrides  Column => the original's value
	 */
	private function moveHistory(string $context, int $copyId, int $originalId, array $overrides): void
	{
		$db       = $this->db;
		$copyItem = HistoryData::itemId($context, $copyId);
		$origItem = HistoryData::itemId($context, $originalId);
		$query    = $db->createQuery()
			->select($db->quoteName(['version_id', 'version_data']))
			->from($db->quoteName('#__history'))
			->where($db->quoteName('item_id') . ' = :itemId')
			->bind(':itemId', $copyItem);

		foreach ($db->setQuery($query)->loadObjectList() as $version) {
			$versionId = (int) $version->version_id;
			$data      = HistoryData::rewrite((string) $version->version_data, $overrides);
			$update    = $db->createQuery()
				->update($db->quoteName('#__history'))
				->set($db->quoteName('item_id') . ' = :itemId')
				->set($db->quoteName('version_data') . ' = :data')
				->set($db->quoteName('is_current') . ' = 0')
				->where($db->quoteName('version_id') . ' = :versionId')
				->bind(':itemId', $origItem)
				->bind(':data', $data)
				->bind(':versionId', $versionId, ParameterType::INTEGER);

			$db->setQuery($update)->execute();
		}
	}

	/**
	 * Delete the draft copy with everything that hangs on it.
	 */
	private function deleteCopy(string $context, int $copyId): void
	{
		$this->deleteFieldValues($context, $copyId);
		$this->deleteAssociation($context, $copyId);

		$table = $this->createTable($context);

		// The Taggable and Versionable behaviours clean up tags and (no longer present) versions.
		if ($table->load($copyId) && !$table->delete($copyId)) {
			throw new \RuntimeException('The draft copy could not be deleted.');
		}
	}
}
