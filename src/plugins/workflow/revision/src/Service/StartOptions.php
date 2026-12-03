<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Service;

use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use Yepr\Plugin\Workflow\Revision\Policy\LanguagePolicy;
use Yepr\Plugin\Workflow\Revision\Policy\RevisePolicy;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionStep;
use Yepr\Plugin\Workflow\Revision\Policy\StartDecision;
use Yepr\Plugin\Workflow\Revision\Workflow\WorkflowFilter;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * What a user may do with a published item on the frontend: start a revision (with which
 * transition), continue their own, or nothing. Used by the "Revise" button, the "My
 * articles" page and the request that starts a revision.
 */
final class StartOptions
{
	public function __construct(
		private readonly DatabaseInterface $db,
		private readonly RevisionStore $store,
		private readonly RevisePolicy $policy,
		private readonly WorkflowFilter $filter,
		private readonly LanguagePolicy $languages,
	) {
	}

	/**
	 * @param   string  $context   e.g. com_content.article
	 * @param   int     $itemId    The item
	 * @param   int     $authorId  Its created_by
	 * @param   User    $user      The current user
	 * @param   string  $language  Its language code ('*' for all)
	 *
	 * @return  array{decision: StartDecision, transition: int, copy: int}
	 *          The transition to start with (0 if none), the copy to continue (0 if none)
	 */
	public function forItem(string $context, int $itemId, int $authorId, User $user, string $language): array
	{
		$running = $this->store->forOriginal($context, $itemId);
		$place   = $this->placeOf($context, $itemId);

		if ($place === null || !$this->filter->allows($place['workflow'])) {
			return ['decision' => StartDecision::NoTransition, 'transition' => 0, 'copy' => 0];
		}

		// A translation is not revised; a revision started before that was set may be finished.
		if ($running === null && !$this->languages->allows($language)) {
			return ['decision' => $user->guest ? StartDecision::Guest : StartDecision::OtherLanguage, 'transition' => 0, 'copy' => 0];
		}

		$transition = $running === null ? $this->startTransition($context, $place['workflow'], $place['stage'], $user) : 0;
		$decision   = $this->policy->decide(
			(int) $user->id,
			array_values(array_map('intval', $user->getAuthorisedGroups())),
			$authorId,
			(bool) $user->authorise('core.admin'),
			$transition > 0,
			$running
		);

		return [
			'decision'   => $decision,
			'transition' => $decision === StartDecision::Allowed ? $transition : 0,
			'copy'       => $decision === StartDecision::ContinueOwn && $running !== null ? $running->copyId : 0,
		];
	}

	/**
	 * The item's workflow and stage.
	 *
	 * @return  array{workflow: int, stage: int}|null
	 */
	public function placeOf(string $context, int $itemId): ?array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName(['a.stage_id', 's.workflow_id']))
			->from($db->quoteName('#__workflow_associations', 'a'))
			->join('INNER', $db->quoteName('#__workflow_stages', 's'), $db->quoteName('s.id') . ' = ' . $db->quoteName('a.stage_id'))
			->where($db->quoteName('a.extension') . ' = :context')
			->where($db->quoteName('a.item_id') . ' = :itemId')
			->bind(':context', $context)
			->bind(':itemId', $itemId, ParameterType::INTEGER);

		$row = $db->setQuery($query)->loadAssoc();

		return \is_array($row) ? ['workflow' => (int) $row['workflow_id'], 'stage' => (int) $row['stage_id']] : null;
	}

	/**
	 * The first published "start revision" transition from this stage that the user may run.
	 */
	public function startTransition(string $context, int $workflowId, int $stageId, User $user): int
	{
		$db     = $this->db;
		$any    = -1;
		$query  = $db->createQuery()
			->select($db->quoteName(['id', 'options']))
			->from($db->quoteName('#__workflow_transitions'))
			->where($db->quoteName('workflow_id') . ' = :workflowId')
			->where($db->quoteName('published') . ' = 1')
			->where('(' . $db->quoteName('from_stage_id') . ' = :stageId OR ' . $db->quoteName('from_stage_id') . ' = :any)')
			->order($db->quoteName('ordering'))
			->bind(':workflowId', $workflowId, ParameterType::INTEGER)
			->bind(':stageId', $stageId, ParameterType::INTEGER)
			->bind(':any', $any, ParameterType::INTEGER);

		$option = explode('.', $context)[0];

		foreach ($db->setQuery($query)->loadObjectList() as $transition) {
			$options = new Registry((string) $transition->options);

			if ((string) $options->get('revision_category', '') !== RevisionStep::ACTION_DRAFT) {
				continue;
			}

			if ($user->authorise('core.execute.transition', $option . '.transition.' . (int) $transition->id)) {
				return (int) $transition->id;
			}
		}

		return 0;
	}
}
