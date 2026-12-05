<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Policy;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Who may start a revision of an item.
 *
 * Two plugin parameters, both lists of user groups (a user's inherited groups count):
 *
 * - "may revise their own items": empty means every user who may run the transition;
 * - "may also revise items of others": empty means nobody.
 *
 * So by default only the item's author (created_by) may start a revision of it. Super
 * Users may always. On top of this the user must be allowed to run the "start revision"
 * transition (core.execute.transition), which Joomla checks itself and the caller passes
 * in for the frontend buttons.
 *
 * Plain PHP, no Joomla: unit-tested on its own.
 */
final class RevisePolicy
{
	/** @var list<int> */
	private array $ownGroups;

	/** @var list<int> */
	private array $othersGroups;

	/**
	 * @param   mixed  $ownGroups     Parameter "revise_groups"
	 * @param   mixed  $othersGroups  Parameter "revise_others_groups"
	 */
	public function __construct(mixed $ownGroups, mixed $othersGroups)
	{
		$this->ownGroups    = self::ids($ownGroups);
		$this->othersGroups = self::ids($othersGroups);
	}

	/**
	 * May this user start a revision of an item by this author?
	 *
	 * @param   int        $userId       0 for a guest
	 * @param   list<int>  $userGroups   The user's authorised (inherited) groups
	 * @param   int        $authorId     The item's created_by
	 * @param   bool       $isSuperUser  core.admin
	 */
	public function mayRevise(int $userId, array $userGroups, int $authorId, bool $isSuperUser = false): bool
	{
		return $this->reason($userId, $userGroups, $authorId, $isSuperUser) === StartDecision::Allowed;
	}

	/**
	 * May this user revise items of others (if they may see them)? Super Users may.
	 *
	 * @param   list<int>  $userGroups   The user's authorised (inherited) groups
	 * @param   bool       $isSuperUser  core.admin
	 */
	public function revisesOthers(array $userGroups, bool $isSuperUser = false): bool
	{
		return $isSuperUser || ($this->othersGroups !== [] && array_intersect(self::ids($userGroups), $this->othersGroups) !== []);
	}

	/**
	 * Why (not)?
	 *
	 * @param   int        $userId       0 for a guest
	 * @param   list<int>  $userGroups   The user's authorised (inherited) groups
	 * @param   int        $authorId     The item's created_by
	 * @param   bool       $isSuperUser  core.admin
	 */
	public function reason(int $userId, array $userGroups, int $authorId, bool $isSuperUser = false): StartDecision
	{
		if ($userId <= 0) {
			return StartDecision::Guest;
		}

		if ($isSuperUser) {
			return StartDecision::Allowed;
		}

		$groups = self::ids($userGroups);

		if ($this->othersGroups !== [] && array_intersect($groups, $this->othersGroups) !== []) {
			return StartDecision::Allowed;
		}

		if ($authorId !== $userId) {
			return StartDecision::NotAuthor;
		}

		if ($this->ownGroups !== [] && array_intersect($groups, $this->ownGroups) === []) {
			return StartDecision::NotInGroup;
		}

		return StartDecision::Allowed;
	}

	/**
	 * What the frontend offers a user for one published item.
	 *
	 * @param   int                  $userId          0 for a guest
	 * @param   list<int>            $userGroups      The user's authorised (inherited) groups
	 * @param   int                  $authorId        The item's created_by
	 * @param   bool                 $isSuperUser     core.admin
	 * @param   bool                 $hasTransition   A "start revision" transition from the item's stage, which the user may run
	 * @param   RevisionRecord|null  $running         The revision of this item that is in progress, if any
	 */
	public function decide(
		int $userId,
		array $userGroups,
		int $authorId,
		bool $isSuperUser,
		bool $hasTransition,
		?RevisionRecord $running
	): StartDecision {
		if ($userId <= 0) {
			return StartDecision::Guest;
		}

		if ($running !== null) {
			return $running->createdBy === $userId ? StartDecision::ContinueOwn : StartDecision::InRevisionByOther;
		}

		$reason = $this->reason($userId, $userGroups, $authorId, $isSuperUser);

		if ($reason !== StartDecision::Allowed) {
			return $reason;
		}

		return $hasTransition ? StartDecision::Allowed : StartDecision::NoTransition;
	}

	/**
	 * Normalise a parameter value into a list of positive, unique group IDs.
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
