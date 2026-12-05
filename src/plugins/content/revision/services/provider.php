<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Content.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Yepr\Plugin\Content\Revision\Extension\Revision;

/**
 * The composition root of Content - Revision.
 */
return new class () implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->set(
			PluginInterface::class,
			$container->lazy(Revision::class, static function (Container $container): Revision {
				$plugin = new Revision(
					(array) PluginHelper::getPlugin('content', 'revision'),
					$container->get(DispatcherInterface::class)
				);
				$plugin->setApplication(Factory::getApplication());

				return $plugin;
			})
		);
	}
};
