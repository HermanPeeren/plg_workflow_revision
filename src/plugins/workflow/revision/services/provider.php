<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Registry\Registry;
use Yepr\Plugin\Workflow\Revision\Extension\Revision;
use Yepr\Plugin\Workflow\Revision\Media\DraftMedia;
use Yepr\Plugin\Workflow\Revision\Media\ImageCopier;
use Yepr\Plugin\Workflow\Revision\Media\LocalFileStore;
use Yepr\Plugin\Workflow\Revision\Media\MediaPaths;
use Yepr\Plugin\Workflow\Revision\Media\RestrictedFsJail;
use Yepr\Plugin\Workflow\Revision\Service\RevisionService;
use Yepr\Plugin\Workflow\Revision\Service\RevisionStore;

/**
 * The composition root: the only place where the plugin's services are wired.
 *
 * The plugin is built lazily; the media services only when a revision copies media.
 */
return new class () implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->set(
			PluginInterface::class,
			$container->lazy(Revision::class, static function (Container $container): Revision {
				$app = Factory::getApplication();
				$db  = $container->get(DatabaseInterface::class);

				// The top folders of the local filesystem plugin: where media files live.
				$draftMedia = static function (): DraftMedia {
					$local       = PluginHelper::getPlugin('filesystem', 'local');
					$directories = \is_object($local) ? (new Registry($local->params ?? ''))->get('directories', []) : [];
					$roots       = [];

					foreach ((array) $directories as $directory) {
						$directory = (array) $directory;

						if (isset($directory['directory']) && \is_string($directory['directory'])) {
							$roots[] = $directory['directory'];
						}
					}

					// Only what com_media lets users upload, up to its upload size.
					$media      = ComponentHelper::getParams('com_media');
					$extensions = explode(',', (string) $media->get(
						'restrict_uploads_extensions',
						'bmp,gif,jpg,jpeg,png,webp,avif,ico,mp3,mp4,odg,odp,ods,odt,pdf,ppt,txt,xcf,xls,csv'
					));
					$maxBytes   = (int) round((float) $media->get('upload_maxsize', 10) * 1024 * 1024);

					return new DraftMedia(
						new MediaPaths($roots, Uri::root(), Uri::root(true)),
						new ImageCopier(new LocalFileStore(JPATH_ROOT, $extensions, $maxBytes))
					);
				};

				// Restricted FS's rules, when that plugin is enabled.
				$jail = static function (): ?RestrictedFsJail {
					$plugin = PluginHelper::getPlugin('system', 'restrictedfs');

					if (!\is_object($plugin)) {
						return null;
					}

					$params = new Registry($plugin->params ?? '');

					return new RestrictedFsJail(
						$params->get('jail_usergroups', []),
						(bool) $params->get('mask_usernames', 0),
						$params->get('storage_path', 'images')
					);
				};

				$service = new RevisionService($app, $db, new RevisionStore($db), $draftMedia, $jail);
				$plugin  = new Revision((array) PluginHelper::getPlugin('workflow', 'revision'), $service);
				$plugin->setApplication($app);
				$plugin->setDatabase($db);

				return $plugin;
			})
		);
	}
};
