<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Rule;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Registry\Registry;
use Yepr\Plugin\Workflow\Revision\Workflow\WorkflowFilter;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A workflow cannot be both included and excluded.
 *
 * Set on the `workflows_included` and `workflows_excluded` parameters:
 *
 *   validate="Workflowlists" message="PLG_..._WORKFLOWS_CONFLICT"
 *
 * The message gets the titles of the conflicting workflows (%s).
 */
final class WorkflowlistsRule extends FormRule implements DatabaseAwareInterface
{
	use DatabaseAwareTrait;

	/**
	 * @param   \SimpleXMLElement  $element  The field
	 * @param   mixed              $value    The field's value
	 * @param   ?string            $group    The field's group (params)
	 * @param   ?Registry          $input    All the submitted data
	 * @param   ?Form              $form     The form
	 *
	 * @return  boolean
	 *
	 * @throws  \UnexpectedValueException  With the message, naming the workflows in both lists
	 */
	public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
	{
		if ($input === null) {
			return true;
		}

		$prefix = $group ? $group . '.' : '';
		$filter = new WorkflowFilter(
			$input->get($prefix . 'workflows_included', []),
			$input->get($prefix . 'workflows_excluded', [])
		);

		$conflicts = $filter->conflicts();

		if ($conflicts === []) {
			return true;
		}

		$message = (string) ($element['message'] ?? '');
		$message = $message !== '' ? $message : 'JLIB_FORM_VALIDATE_FIELD_INVALID';

		throw new \UnexpectedValueException(Text::sprintf($message, implode(', ', $this->titles($conflicts))));
	}

	/**
	 * The translated titles of these workflows, for the message.
	 *
	 * @param   list<int>  $ids  Workflow IDs
	 *
	 * @return  list<string>
	 */
	private function titles(array $ids): array
	{
		try {
			$db    = $this->getDatabase();
			$query = $db->createQuery()
				->select($db->quoteName(['id', 'title']))
				->from($db->quoteName('#__workflows'))
				->whereIn($db->quoteName('id'), $ids);

			$titles = [];

			foreach ($db->setQuery($query)->loadObjectList() as $row) {
				// Joomla shows messages as HTML; a workflow title has no filter of its own.
				$titles[] = htmlspecialchars(Text::_((string) $row->title), ENT_QUOTES, 'UTF-8') . ' (' . (int) $row->id . ')';
			}

			return $titles !== [] ? $titles : array_map('strval', $ids);
		} catch (\Exception) {
			return array_map('strval', $ids);
		}
	}
}
