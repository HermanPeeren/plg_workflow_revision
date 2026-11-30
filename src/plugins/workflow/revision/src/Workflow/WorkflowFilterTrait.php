<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Workflow;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Workflow\WorkflowPluginTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Joomla's WorkflowPluginTrait, extended with "included workflows" and "excluded workflows".
 *
 * Core's trait lets a workflow plugin be limited to components (the allowedlist and
 * forbiddenlist parameters). This trait adds the same for workflows: the parameters
 * `workflows_included` and `workflows_excluded` (see WorkflowFilter for their meaning).
 *
 * - The transition form only gets the plugin's actions (forms/action.xml) in a workflow
 *   the plugin works in.
 * - isWorkflowIncluded(), isTransitionIncluded() and isItemInIncludedWorkflow() are for
 *   the plugin's event handlers: a transition's actions or an item's form are only
 *   touched in a workflow the plugin works in.
 *
 * The plugin class must use DatabaseAwareTrait (for getDatabase()) and give the two
 * parameters in its manifest, with the Workflows field and the WorkflowLists rule.
 *
 * Meant as a proposal for Joomla core; until then every Yepr workflow plugin carries
 * its own copy, in its own namespace.
 */
trait WorkflowFilterTrait
{
	use WorkflowPluginTrait {
		enhanceWorkflowTransitionForm as private enhanceWorkflowTransitionFormInAnyWorkflow;
	}

	/**
	 * The workflow filter, made once from the parameters.
	 */
	private ?WorkflowFilter $workflowFilter = null;

	/**
	 * Workflow IDs per "context:item id", cached for one request.
	 *
	 * @var  array<string, int>
	 */
	private array $itemWorkflowIds = [];

	/**
	 * The database; given by DatabaseAwareTrait in the plugin class.
	 */
	abstract protected function getDatabase(): DatabaseInterface;

	/**
	 * Add the plugin's actions to the transition form, if the plugin works in its workflow.
	 *
	 * @param   Form   $form  The transition form
	 * @param   mixed  $data  The form data (object or array)
	 *
	 * @return  boolean|\stdClass  The workflow, or false when the plugin does nothing here
	 */
	protected function enhanceWorkflowTransitionForm(Form $form, $data)
	{
		$workflowId = 0;

		if (\is_object($data) && isset($data->workflow_id)) {
			$workflowId = (int) $data->workflow_id;
		} elseif (\is_array($data) && isset($data['workflow_id'])) {
			$workflowId = (int) $data['workflow_id'];
		}

		if ($workflowId === 0) {
			$workflowId = (int) $form->getValue('workflow_id');
		}

		if ($workflowId === 0) {
			$workflowId = (int) $this->getApplication()?->getInput()->getInt('workflow_id', 0);
		}

		if (!$this->isWorkflowIncluded($workflowId)) {
			return false;
		}

		return $this->enhanceWorkflowTransitionFormInAnyWorkflow($form, $data);
	}

	/**
	 * The filter from this plugin's parameters.
	 */
	protected function getWorkflowFilter(): WorkflowFilter
	{
		return $this->workflowFilter ??= new WorkflowFilter(
			$this->params->get('workflows_included', []),
			$this->params->get('workflows_excluded', [])
		);
	}

	/**
	 * Does the plugin work in this workflow?
	 */
	protected function isWorkflowIncluded(int $workflowId): bool
	{
		return $this->getWorkflowFilter()->allows($workflowId);
	}

	/**
	 * Does the plugin work in the workflow of this transition?
	 *
	 * @param   mixed  $transition  The transition object of a WorkflowTransitionEvent
	 */
	protected function isTransitionIncluded(mixed $transition): bool
	{
		return \is_object($transition)
			&& isset($transition->workflow_id)
			&& $this->isWorkflowIncluded((int) $transition->workflow_id);
	}

	/**
	 * Does the plugin work in the workflow the item is in?
	 *
	 * An item that is in no workflow yet (a new one) is not.
	 *
	 * @param   string  $context  e.g. com_content.article
	 * @param   int     $itemId   The item's ID
	 */
	protected function isItemInIncludedWorkflow(string $context, int $itemId): bool
	{
		$workflowId = $this->getItemWorkflowId($context, $itemId);

		return $workflowId !== null && $this->isWorkflowIncluded($workflowId);
	}

	/**
	 * The workflow an item is in, through its stage.
	 *
	 * @param   string  $context  e.g. com_content.article
	 * @param   int     $itemId   The item's ID
	 *
	 * @return  int|null  null when the item is in no workflow
	 */
	protected function getItemWorkflowId(string $context, int $itemId): ?int
	{
		if ($itemId <= 0) {
			return null;
		}

		$key = $context . ':' . $itemId;

		if (!\array_key_exists($key, $this->itemWorkflowIds)) {
			$db    = $this->getDatabase();
			$query = $db->createQuery()
				->select($db->quoteName('s.workflow_id'))
				->from($db->quoteName('#__workflow_associations', 'a'))
				->join('INNER', $db->quoteName('#__workflow_stages', 's'), $db->quoteName('s.id') . ' = ' . $db->quoteName('a.stage_id'))
				->where($db->quoteName('a.extension') . ' = :context')
				->where($db->quoteName('a.item_id') . ' = :itemId')
				->bind(':context', $context)
				->bind(':itemId', $itemId, ParameterType::INTEGER);

			$this->itemWorkflowIds[$key] = (int) $db->setQuery($query)->loadResult();
		}

		return $this->itemWorkflowIds[$key] > 0 ? $this->itemWorkflowIds[$key] : null;
	}
}
