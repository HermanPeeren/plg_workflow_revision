<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Workflow;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Which workflows a workflow plugin works in.
 *
 * Two plugin parameters, both lists of workflow IDs:
 *
 * - included: if not empty, the plugin works only in these workflows;
 * - excluded: the plugin never works in these workflows.
 *
 * Both empty means: all workflows, as before these parameters existed. A workflow in
 * both lists is a configuration error; the plugin form refuses to save it, and if it
 * gets into the parameters anyway, exclusion wins: doing nothing is the safe side.
 *
 * Plain PHP, no Joomla: the decision is unit-tested on its own.
 *
 * This class is the same in every Yepr workflow plugin (only the namespace differs),
 * until Joomla's WorkflowPluginTrait offers it itself.
 */
final class WorkflowFilter
{
	/** @var list<int> */
	private array $included;

	/** @var list<int> */
	private array $excluded;

	/**
	 * @param   mixed  $included  The "included workflows" parameter: a list of IDs, one ID, or empty.
	 * @param   mixed  $excluded  The "excluded workflows" parameter: a list of IDs, one ID, or empty.
	 */
	public function __construct(mixed $included, mixed $excluded)
	{
		$this->included = self::ids($included);
		$this->excluded = self::ids($excluded);
	}

	/**
	 * Does the plugin work in this workflow?
	 */
	public function allows(int $workflowId): bool
	{
		if ($workflowId <= 0) {
			return false;
		}

		if (\in_array($workflowId, $this->excluded, true)) {
			return false;
		}

		return $this->included === [] || \in_array($workflowId, $this->included, true);
	}

	/**
	 * Does the plugin work in every workflow (no workflow limits set)?
	 */
	public function allowsAll(): bool
	{
		return $this->included === [] && $this->excluded === [];
	}

	/**
	 * The workflows that are both included and excluded: a configuration error.
	 *
	 * @return  list<int>
	 */
	public function conflicts(): array
	{
		return array_values(array_intersect($this->included, $this->excluded));
	}

	/**
	 * @return  list<int>
	 */
	public function included(): array
	{
		return $this->included;
	}

	/**
	 * @return  list<int>
	 */
	public function excluded(): array
	{
		return $this->excluded;
	}

	/**
	 * Normalise a parameter value into a list of positive, unique workflow IDs.
	 *
	 * @return  list<int>
	 */
	private static function ids(mixed $value): array
	{
		if ($value === null || $value === '' || $value === false) {
			return [];
		}

		if (!\is_array($value)) {
			$value = [$value];
		}

		$ids = [];

		foreach ($value as $id) {
			if (\is_int($id) || (\is_string($id) && ctype_digit($id))) {
				$id = (int) $id;

				if ($id > 0) {
					$ids[$id] = $id;
				}
			}
		}

		return array_values($ids);
	}
}
