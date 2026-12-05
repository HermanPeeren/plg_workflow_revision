<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Install script of the package Workflow - Revision.
 *
 * Content - Revision only forwards the article page's events to Workflow - Revision, so it
 * is enabled with it: when the package brings it for the first time and Workflow -
 * Revision is already enabled (a site updating from the plugin on its own), it is enabled.
 * On a new site both stay disabled until Workflow - Revision is set up.
 */
return new class () implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->set(
			InstallerScriptInterface::class,
			static fn (): InstallerScriptInterface => new class () implements InstallerScriptInterface {
				private ?CMSApplicationInterface $app = null;

				/**
				 * Was Content - Revision installed before this package ran?
				 */
				private bool $hadContentPlugin = true;

				public function setApplication(CMSApplicationInterface $app): void
				{
					$this->app = $app;
				}

				public function install(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function update(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function uninstall(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function preflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'install' || $type === 'update' || $type === 'discover_install') {
						$this->hadContentPlugin = $this->enabledState('content') !== null;
					}

					return true;
				}

				public function postflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'uninstall' || $this->hadContentPlugin) {
						return true;
					}

					if ($this->enabledState('workflow') === 1) {
						$this->enable('content');
						$this->app?->enqueueMessage(
							'Content - Revision is installed and enabled: it shows the Revise button on articles and takes away '
							. 'the Edit link of published articles in the workflows of Workflow - Revision.',
							'notice'
						);

						return true;
					}

					$this->app?->enqueueMessage(
						'Workflow - Revision and Content - Revision are installed, not enabled. Set up Workflow - Revision '
						. '(its Revision Draft category and its workflows) first, then enable both.',
						'notice'
					);

					return true;
				}

				/**
				 * 1 or 0 for an installed plugin "revision" of this group, null if there is none.
				 */
				private function enabledState(string $group): ?int
				{
					$db      = Factory::getContainer()->get(DatabaseInterface::class);
					$type    = 'plugin';
					$element = 'revision';
					$query   = $db->createQuery()
						->select($db->quoteName('enabled'))
						->from($db->quoteName('#__extensions'))
						->where($db->quoteName('type') . ' = :type')
						->where($db->quoteName('folder') . ' = :folder')
						->where($db->quoteName('element') . ' = :element')
						->bind(':type', $type)
						->bind(':folder', $group)
						->bind(':element', $element);

					$enabled = $db->setQuery($query)->loadResult();

					return $enabled === null ? null : (int) $enabled;
				}

				private function enable(string $group): void
				{
					$db      = Factory::getContainer()->get(DatabaseInterface::class);
					$type    = 'plugin';
					$element = 'revision';
					$one     = 1;
					$query   = $db->createQuery()
						->update($db->quoteName('#__extensions'))
						->set($db->quoteName('enabled') . ' = :enabled')
						->where($db->quoteName('type') . ' = :type')
						->where($db->quoteName('folder') . ' = :folder')
						->where($db->quoteName('element') . ' = :element')
						->bind(':enabled', $one, ParameterType::INTEGER)
						->bind(':type', $type)
						->bind(':folder', $group)
						->bind(':element', $element);

					$db->setQuery($query)->execute();
				}
			}
		);
	}
};
