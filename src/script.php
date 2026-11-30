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
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Install script for the Workflow - Revision plugin, as a service provider.
 *
 * Refuses a site it cannot run on. The plugin is NOT enabled on install: it needs its
 * Revision Draft category and the workflows it works in first, so it is enabled by hand.
 */
return new class () implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->set(
			InstallerScriptInterface::class,
			static fn (): InstallerScriptInterface => new class () implements InstallerScriptInterface {
				/**
				 * The oldest Joomla this runs on: the provider uses lazy plugin loading
				 * ($container->lazy()), which came in Joomla 6.1.
				 */
				private const MINIMUM_JOOMLA = '6.1';

				private const MINIMUM_PHP = '8.3';

				private ?CMSApplicationInterface $app = null;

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
					if ($type === 'uninstall') {
						return true;
					}

					if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<')) {
						$this->app?->enqueueMessage(
							\sprintf('The Workflow - Revision plugin needs PHP %s or later.', self::MINIMUM_PHP),
							'error'
						);

						return false;
					}

					if (version_compare(JVERSION, self::MINIMUM_JOOMLA, '<')) {
						$this->app?->enqueueMessage(
							\sprintf('The Workflow - Revision plugin needs Joomla %s or later.', self::MINIMUM_JOOMLA),
							'error'
						);

						return false;
					}

					return true;
				}

				public function postflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'install') {
						$this->app?->enqueueMessage(
							'Workflow - Revision is installed, not enabled. Set its Revision Draft category and its workflows first, '
							. 'then enable it.',
							'notice'
						);
					}

					return true;
				}
			}
		);
	}
};
