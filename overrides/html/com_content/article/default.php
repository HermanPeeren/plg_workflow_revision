<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 *
 * Article layout override: the "Revise" button of Workflow - Revision above the article,
 * then Joomla's own article layout, unchanged.
 *
 * Copy to templates/<your template>/html/com_content/article/default.php. If the template
 * already has an article override, put the first block below at its top instead of the
 * require at the end.
 *
 * Why an override: workflow plugins are not loaded when an article is shown, so the
 * plugin cannot add the button through onContentAfterTitle (see docs/selecting-articles.md).
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Event;

if (PluginHelper::isEnabled('workflow', 'revision')) {
    PluginHelper::importPlugin('workflow', 'revision');

    $revisionEvent = new Event('onWorkflowRevisionButton', ['item' => $this->item, 'html' => '']);

    Factory::getApplication()->getDispatcher()->dispatch('onWorkflowRevisionButton', $revisionEvent);

    echo $revisionEvent->getArgument('html', '');
}

require JPATH_SITE . '/components/com_content/tmpl/article/default.php';
