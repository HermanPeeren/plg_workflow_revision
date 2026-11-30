<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Media;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Which media folder the "System - Restricted FS" plugin (Dimitris Grammatikogiannis,
 * JED) jails a user to, with the same rules as that plugin (version 1.4.0):
 *
 * - a user is jailed when one of the groups they are *directly* in (User::$groups, not
 *   the inherited groups) is in its parameter "jail_usergroups";
 * - the folder is "<storage_path>/users/<name>", storage_path defaulting to "images";
 * - <name> is md5(username) with "mask_usernames", else the username with @ . \ / * ? < >
 *   replaced (. by -, the others by _) and then urlencode()d.
 *
 * Only in com_media requests (the media manager and the media field's modal) and in
 * TinyMCE's drag-and-drop upload: the jailed user's media manager then has only the
 * Restricted FS adapter, rooted at that folder.
 *
 * Plain PHP, no Joomla: unit-tested on its own.
 */
final class RestrictedFsJail
{
	/** @var list<int> */
	private array $jailGroups;

	private string $storagePath;

	/**
	 * @param   mixed  $jailGroups   Parameter "jail_usergroups": a list of IDs or one ID
	 * @param   bool   $masked       Parameter "mask_usernames"
	 * @param   mixed  $storagePath  Parameter "storage_path" (a top folder of the local filesystem plugin)
	 */
	public function __construct(mixed $jailGroups, private readonly bool $masked, mixed $storagePath)
	{
		$groups = \is_array($jailGroups) ? $jailGroups : ($jailGroups === null || $jailGroups === '' ? [] : [$jailGroups]);
		$ids    = [];

		foreach ($groups as $group) {
			if (is_numeric($group) && (int) $group > 0) {
				$ids[(int) $group] = (int) $group;
			}
		}

		$this->jailGroups = array_values($ids);

		$path              = \is_string($storagePath) ? trim(str_replace('\\', '/', $storagePath), '/') : '';
		$this->storagePath = $path !== '' && !str_contains('/' . $path . '/', '/../') ? $path : 'images';
	}

	/**
	 * Is a user in these groups jailed?
	 *
	 * @param   array<mixed>  $directGroups  The groups the user is directly in (User::$groups)
	 */
	public function applies(array $directGroups): bool
	{
		foreach ($directGroups as $group) {
			if (is_numeric($group) && \in_array((int) $group, $this->jailGroups, true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The user's own folder, relative to the site root: "images/users/john-doe".
	 */
	public function folderFor(string $username): string
	{
		return $this->storagePath . '/users/' . self::userSegment($username, $this->masked);
	}

	public function storagePath(): string
	{
		return $this->storagePath;
	}

	/**
	 * The user's folder name, as Restricted FS makes it.
	 */
	public static function userSegment(string $username, bool $masked): string
	{
		if ($masked) {
			return md5($username);
		}

		return urlencode(str_replace(['@', '.', '\\', '/', '*', '?', '<', '>'], ['_', '-', '_', '_', '_', '_', '_', '_'], $username));
	}
}
