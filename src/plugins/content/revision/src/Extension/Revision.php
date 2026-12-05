<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Content.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Content\Revision\Extension;

use Joomla\CMS\Event\Content\AfterTitleEvent;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Content - Revision: the article pages' side of Workflow - Revision.
 *
 * Joomla's article, category and featured views only load content plugins; workflow
 * plugins are not loaded there. This plugin forwards two of those views' events to
 * Workflow - Revision, which decides everything:
 *
 * - onContentPrepare → onWorkflowRevisionPrepareItem: the Edit link of a published article
 *   in a workflow of Workflow - Revision is taken away (its "access-edit" is switched off
 *   for this page only; the edit form checks the user's rights on its own);
 * - onContentAfterTitle of an article page → onWorkflowRevisionButton: the Revise button.
 *
 * Without Workflow - Revision enabled it does nothing.
 */
final class Revision extends CMSPlugin implements SubscriberInterface
{
	/**
	 * The views whose Edit link is replaced.
	 */
	private const CONTEXTS = ['com_content.article', 'com_content.category', 'com_content.featured'];

	/**
	 * @param   array<string, mixed>  $config      The plugin's configuration
	 * @param   DispatcherInterface   $dispatcher  The application's dispatcher, where the article views dispatch
	 */
	public function __construct(array $config, private readonly DispatcherInterface $dispatcher)
	{
		parent::__construct($config);
	}

	/**
	 * @return  array<string, string>
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onContentPrepare'    => 'onContentPrepare',
			'onContentAfterTitle' => 'onContentAfterTitle',
		];
	}

	public function onContentPrepare(ContentPrepareEvent $event): void
	{
		if (!\in_array($event->getContext(), self::CONTEXTS, true) || !$this->onSite()) {
			return;
		}

		$this->forward('onWorkflowRevisionPrepareItem', ['item' => $event->getItem(), 'params' => $event->getParams()]);
	}

	public function onContentAfterTitle(AfterTitleEvent $event): void
	{
		if ($event->getContext() !== 'com_content.article' || !$this->onSite()) {
			return;
		}

		$html = (string) $this->forward('onWorkflowRevisionButton', ['item' => $event->getItem(), 'html' => ''])?->getArgument('html', '');

		if ($html !== '') {
			$event->addResult($html);
		}
	}

	/**
	 * Dispatch an event of Workflow - Revision, loading that plugin first.
	 *
	 * @param   array<string, mixed>  $arguments
	 */
	private function forward(string $name, array $arguments): ?Event
	{
		if (!PluginHelper::isEnabled('workflow', 'revision')) {
			return null;
		}

		PluginHelper::importPlugin('workflow', 'revision', true, $this->dispatcher);

		$event = new Event($name, $arguments);
		$this->dispatcher->dispatch($name, $event);

		return $event;
	}

	private function onSite(): bool
	{
		return $this->getApplication()?->isClient('site') ?? false;
	}
}
