<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Field;

use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A list of all workflows, of all components, for the "included / excluded workflows"
 * parameters: "Basic Workflow (Articles, 1)".
 *
 * Unpublished workflows are listed too: a plugin can be set up for a workflow before
 * it is published. Trashed ones (published = -2) are not.
 */
final class WorkflowsField extends ListField
{
	/**
	 * @var  string
	 */
	protected $type = 'Workflows';

	/**
	 * @return  array<int, object>
	 */
	protected function getOptions()
	{
		$options = [];

		try {
			$db    = $this->getDatabase();
			$query = $db->createQuery()
				->select($db->quoteName(['id', 'title', 'extension', 'published']))
				->from($db->quoteName('#__workflows'))
				->where($db->quoteName('published') . ' >= 0')
				->order($db->quoteName(['extension', 'ordering', 'title']));

			$rows = $db->setQuery($query)->loadObjectList();
		} catch (\Exception) {
			$rows = [];
		}

		foreach ($rows as $row) {
			$text = \sprintf('%s (%s, %d)', Text::_((string) $row->title), $this->extensionTitle((string) $row->extension), (int) $row->id);

			if ((int) $row->published === 0) {
				$text .= ' [' . Text::_('JUNPUBLISHED') . ']';
			}

			$options[] = HTMLHelper::_('select.option', (string) (int) $row->id, $text);
		}

		return array_merge(parent::getOptions(), $options);
	}

	/**
	 * "com_content.article" → "Articles", as the workflow component shows it.
	 */
	private function extensionTitle(string $extension): string
	{
		$parts = explode('.', $extension);
		$key   = strtoupper($parts[0]) . (isset($parts[1]) ? '_' . strtoupper($parts[1]) . 'S' : '');
		$text  = Text::_($key);

		return $text !== $key ? $text : $extension;
	}
}
