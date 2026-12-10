<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Extension;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Categories\CategoryServiceInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Event\Model\AfterChangeStateEvent;
use Joomla\CMS\Event\Model\AfterDeleteEvent;
use Joomla\CMS\Event\Model\BeforeChangeStateEvent;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Event\Workflow\WorkflowTransitionEvent;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\Workflow\Workflow;
use Joomla\CMS\Workflow\WorkflowServiceInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use Yepr\Plugin\Workflow\Revision\Policy\ConflictDecision;
use Yepr\Plugin\Workflow\Revision\Policy\ConflictPolicy;
use Yepr\Plugin\Workflow\Revision\Policy\LanguagePolicy;
use Yepr\Plugin\Workflow\Revision\Policy\RevisePolicy;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionRecord;
use Yepr\Plugin\Workflow\Revision\Policy\RevisionStep;
use Yepr\Plugin\Workflow\Revision\Policy\StartDecision;
use Yepr\Plugin\Workflow\Revision\Service\RevisionService;
use Yepr\Plugin\Workflow\Revision\Service\StartOptions;
use Yepr\Plugin\Workflow\Revision\Workflow\WorkflowFilterTrait;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Workflow - Revision: revise a published item as a draft copy.
 *
 * Transitions get a revision action (the option `revision_category`):
 *
 * - draft: on a published original, make a draft copy in the Revision Draft category and
 *   keep the original published, in its stage; on a draft copy, move it back to that category;
 * - review: move the draft copy to the Revision Review category;
 * - approved: copy the draft back over the original (content, tags, custom fields, a new
 *   version plus the draft's versions), then delete the draft.
 *
 * Only in the workflows this plugin works in (included / excluded workflows).
 *
 * On the frontend the plugin answers com_ajax requests (group workflow, plugin revision):
 * "start" (POST, with the form token) starts a revision of an article and opens the draft
 * in the frontend editor; "list" (GET) is a "My articles" page. The "Revise" button is
 * rendered on the event onWorkflowRevisionButton, and the Edit link of a published article
 * is taken away on onWorkflowRevisionPrepareItem: Content - Revision, in the same package,
 * forwards both from the article views, where workflow plugins are not loaded (see
 * docs/selecting-articles.md).
 */
final class Revision extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;
	use WorkflowFilterTrait;

	/**
	 * The only context the frontend buttons are for.
	 */
	private const ARTICLE = 'com_content.article';

	/**
	 * At most this many articles are found by the search of My articles.
	 */
	private const SEARCH_RESULTS = 25;

	/**
	 * At most this many articles are read for the search; those that cannot be revised
	 * are left out afterwards.
	 */
	private const SEARCH_ROWS = 100;

	/**
	 * @var  boolean
	 */
	protected $autoloadLanguage = true;

	/**
	 * What onWorkflowBeforeTransition found out per item, for onWorkflowAfterTransition.
	 *
	 * "context:id" => the original's stage, state, featured and category (0: none)
	 *
	 * @var  array<string, array{stage: int, state: int|null, featured: int|null, category: int}>
	 */
	private array $starting = [];

	/**
	 * Approvals that go ahead over a changed original: they get a warning afterwards.
	 *
	 * @var  array<string, true>
	 */
	private array $approveWithWarning = [];

	/**
	 * While the plugin itself changes an original in revision (approving, or putting back
	 * what a "start revision" transition changed): its lock does not apply.
	 */
	private bool $ownChange = false;

	/**
	 * The language of an item as stored before it is saved, for a revision transition run
	 * with the save: changing the language in the same form does not let it through.
	 *
	 * @var  array<string, string>  "context:id" => language code
	 */
	private array $languageBefore = [];

	/**
	 * The articles that already got their Revise button on this page: a site that still
	 * has the article layout override of 1.2 next to Content - Revision gets it once.
	 *
	 * @var  array<int, true>
	 */
	private array $buttonShown = [];

	/**
	 * @param   array<string, mixed>  $config   The plugin's configuration
	 * @param   RevisionService       $service  The database and file work
	 */
	public function __construct(array $config, private readonly RevisionService $service)
	{
		parent::__construct($config);
	}

	/**
	 * @return  array<string, string|array{0: string, 1: int}>
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onAjaxRevision'                => 'onAjaxRevision',
			'onContentAfterDelete'          => 'onContentAfterDelete',
			'onContentBeforeChangeFeatured' => 'onContentBeforeChangeFeatured',
			'onContentBeforeChangeState'    => 'onContentBeforeChangeState',
			'onContentBeforeSave'           => 'onContentBeforeSave',
			'onContentChangeState'          => 'onContentChangeState',
			'onContentPrepareForm'          => 'onContentPrepareForm',
			'onWorkflowBeforeTransition'    => 'onWorkflowBeforeTransition',
			// Last: after the publishing and featuring plugins, whose changes to the
			// original a "start revision" transition must not keep.
			'onWorkflowAfterTransition'     => ['onWorkflowAfterTransition', Priority::MIN],
			'onWorkflowRevisionButton'      => 'onWorkflowRevisionButton',
			'onWorkflowRevisionPrepareItem' => 'onWorkflowRevisionPrepareItem',
		];
	}

	/**
	 * The transition form gets the revision action; an item's form says when the item is
	 * in revision.
	 */
	public function onContentPrepareForm(PrepareFormEvent $event): void
	{
		$form = $event->getForm();
		$data = $event->getData();
		$name = $form->getName();

		if ($name === 'com_workflow.transition') {
			$this->enhanceWorkflowTransitionForm($form, $data);

			return;
		}

		// The frontend article form is "com_content.form".
		$context = $name === 'com_content.form' ? self::ARTICLE : $name;

		if ($this->isSupported($context)) {
			$this->noticeInItemForm($form, $data, $context);
		}
	}

	/**
	 * Refuse what may not happen: a second revision of the same original, a revision by a
	 * user who may not start one, an approval over a changed original.
	 */
	public function onWorkflowBeforeTransition(WorkflowTransitionEvent $event): void
	{
		$context    = (string) $event->getArgument('extension');
		$transition = $event->getArgument('transition');
		$pks        = (array) $event->getArgument('pks');

		if (!$this->isSupported($context)) {
			return;
		}

		// In a workflow the plugin does not work in (any more), every transition is an
		// ordinary one: the lock still holds.
		$included = $this->isTransitionIncluded($transition);
		$action   = $included ? $this->action($transition) : '';
		$store    = $this->service->store();

		foreach ($pks as $pk) {
			// An original in revision only changes through its revision: no other transition.
			if ($action === '' && ($record = $this->lockedRevision($context, (int) $pk)) !== null) {
				$event->setStopTransition();
				$this->lockedMessage($record);

				return;
			}
		}

		if (!$included) {
			return;
		}

		if ($action === '') {
			// An ordinary transition must not publish a draft copy as an article of its own:
			// a draft goes back over its original with the "approved" transition.
			if ($this->publishes($transition)) {
				foreach ($pks as $pk) {
					if ($store->forCopy($context, (int) $pk) !== null) {
						$event->setStopTransition();
						$this->refuse('PLG_WORKFLOW_REVISION_MESSAGE_PUBLISH_DRAFT', (int) $pk);

						return;
					}
				}
			}

			return;
		}

		foreach ($pks as $pk) {
			$pk     = (int) $pk;
			$record = $store->forCopy($context, $pk);
			$step   = RevisionStep::resolve($action, $store->forOriginal($context, $pk), $record);
			$stop   = match ($step) {
				RevisionStep::AlreadyInRevision => $this->refuse('PLG_WORKFLOW_REVISION_MESSAGE_ALREADY_IN_REVISION', $pk),
				RevisionStep::Start             => $this->checkStart($context, $pk),
				RevisionStep::Approve           => $record !== null && $this->checkApprove($record),
				default                         => false,
			};

			if ($stop) {
				$event->setStopTransition();

				return;
			}
		}
	}

	/**
	 * Carry out the revision action.
	 */
	public function onWorkflowAfterTransition(WorkflowTransitionEvent $event): void
	{
		$context    = (string) $event->getArgument('extension');
		$transition = $event->getArgument('transition');
		$pks        = (array) $event->getArgument('pks');

		if (!$this->isSupported($context) || !$this->isTransitionIncluded($transition)) {
			return;
		}

		$action = $this->action($transition);

		if ($action === '') {
			return;
		}

		$store = $this->service->store();

		foreach ($pks as $pk) {
			$pk     = (int) $pk;
			$record = $store->forCopy($context, $pk);
			$step   = RevisionStep::resolve($action, $store->forOriginal($context, $pk), $record);

			try {
				match ($step) {
					RevisionStep::Start    => $this->start($context, $pk, (int) $transition->to_stage_id),
					RevisionStep::ToDraft  => $this->moveCopy($context, $pk, (int) $this->params->get('revision_draft_category_id', 0)),
					RevisionStep::ToReview => $this->moveCopy($context, $pk, (int) $this->params->get('revision_review_category_id', 0)),
					RevisionStep::Approve  => $record !== null ? $this->approve($record) : null,
					default                => null,
				};
			} catch (\RuntimeException $e) {
				$message = Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_FAILED', $pk) . ' ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');

				$this->app()->enqueueMessage($message, 'error');

				// A failed approval: the draft must not stay published as an article of its own
				// (the publishing plugin runs before this one).
				if ($step === RevisionStep::Approve && $this->service->stateOf($context, $pk) === 1) {
					$this->service->restoreState($context, $pk, 0);
				}
			}
		}
	}

	/**
	 * Once a draft has gone to review, its reviser cannot change it any more: what is
	 * approved is what was reviewed. A transition back to draft makes it editable again.
	 */
	public function onContentBeforeSave(BeforeSaveEvent $event): void
	{
		$table = $event->getItem();

		if ($event->getIsNew() || !$table instanceof Table || !method_exists($table, 'getTypeAlias')) {
			return;
		}

		$context = (string) $table->getTypeAlias();
		$pk      = (int) $table->{$table->getKeyName()};
		$user    = $this->app()->getIdentity();

		if ($pk <= 0 || !$this->isSupported($context)) {
			return;
		}

		if (!$this->ownChange && $this->languagePolicy()->language() !== null) {
			$this->languageBefore[$context . ':' . $pk] = $this->service->languageOf($context, $pk);
		}

		// An original in revision only changes through its revision, whoever saves it.
		if (($locked = $this->lockedRevision($context, $pk)) !== null) {
			throw new \RuntimeException($this->lockedText($locked));
		}

		if (!$user instanceof User) {
			return;
		}

		$record = $this->service->store()->forCopy($context, $pk);

		if ($record === null || $record->createdBy !== (int) $user->id || $user->authorise('core.admin')) {
			return;
		}

		$draftCategory = (int) $this->params->get('revision_draft_category_id', 0);

		if ($draftCategory <= 0 || $this->service->categoryOf($context, $pk) === $draftCategory) {
			return;
		}

		// AdminModel::save() shows the message of an exception and does not save.
		throw new \RuntimeException(Text::_('PLG_WORKFLOW_REVISION_MESSAGE_DRAFT_IN_REVIEW'));
	}

	/**
	 * Publishing, unpublishing, archiving or trashing an original in revision is refused
	 * (when Workflow - Publishing does not refuse it already).
	 */
	public function onContentBeforeChangeState(BeforeChangeStateEvent $event): void
	{
		$context = $this->itemContext($event->getContext());

		if ($context === null) {
			return;
		}

		foreach ($event->getPks() as $pk) {
			if (($record = $this->lockedRevision($context, (int) $pk)) !== null) {
				// AdminModel::publish() lets the exception through; the controller shows its message.
				throw new \RuntimeException($this->lockedText($record));
			}
		}
	}

	/**
	 * Featuring or unfeaturing an original in revision is refused (when Workflow -
	 * Featuring does not refuse it already).
	 */
	public function onContentBeforeChangeFeatured(Event $event): void
	{
		$context = $this->itemContext((string) $event->getArgument('extension', ''));

		if ($context === null) {
			return;
		}

		foreach ((array) $event->getArgument('pks', []) as $pk) {
			if (($record = $this->lockedRevision($context, (int) $pk)) !== null) {
				// ArticleModel::featured() shows the reason and changes nothing.
				$event->setArgument('abort', true);
				$event->setArgument('abortReason', $this->lockedText($record));

				return;
			}
		}
	}

	/**
	 * A deleted draft or original ends its revision.
	 */
	public function onContentAfterDelete(AfterDeleteEvent $event): void
	{
		$context = $this->itemContext($event->getContext());
		$item    = $event->getItem();

		if ($context === null || !isset($item->id)) {
			return;
		}

		$this->endRevisionOf($context, (int) $item->id);
	}

	/**
	 * A trashed draft or original ends its revision.
	 */
	public function onContentChangeState(AfterChangeStateEvent $event): void
	{
		$context = $this->itemContext($event->getContext());

		if ($context === null || $event->getValue() !== -2) {
			return;
		}

		foreach ($event->getPks() as $pk) {
			$this->endRevisionOf($context, (int) $pk);
		}
	}

	/**
	 * The "Revise" button for an article, for the article layout override.
	 *
	 * Arguments: item (the article object of the view). The button's HTML is added to the
	 * argument "html".
	 */
	public function onWorkflowRevisionButton(Event $event): void
	{
		$item = $event->getArgument('item');

		if (!\is_object($item) || !isset($item->id) || !$this->isSupported(self::ARTICLE)) {
			return;
		}

		$user = $this->app()->getIdentity();

		if (!$user instanceof User || $user->guest || (int) ($item->state ?? 0) !== 1) {
			return;
		}

		$options = $this->startOptions()->forItem(
			self::ARTICLE,
			(int) $item->id,
			(int) ($item->created_by ?? 0),
			$user,
			(string) ($item->language ?? '*')
		);

		if (!$options['decision']->showsButton() || isset($this->buttonShown[(int) $item->id])) {
			return;
		}

		$this->buttonShown[(int) $item->id] = true;

		$html = $this->render('button', [
			'id'        => (int) $item->id,
			'decision'  => $options['decision'],
			'copyId'    => $options['copy'],
			'startUrl'  => $this->ajaxUrl('raw'),
			'editUrl'   => $options['copy'] > 0 ? $this->editUrl($options['copy'], (string) Uri::getInstance()) : '',
			'returnUrl' => base64_encode((string) Uri::getInstance()),
		]);

		$event->setArgument('html', (string) $event->getArgument('html', '') . $html);
	}

	/**
	 * Take away the Edit link of a published article in a workflow of this plugin: it is
	 * changed through a revision. For the page being shown only: the article's
	 * "access-edit" is switched off in the params of the view, which decide whether the
	 * Edit link is shown. The edit form checks the user's rights itself, so a draft, or an
	 * article not yet published, is edited as before.
	 *
	 * Arguments: item (the article object of the view), params (its Registry).
	 */
	public function onWorkflowRevisionPrepareItem(Event $event): void
	{
		$item   = $event->getArgument('item');
		$params = $event->getArgument('params');

		if (
			!(bool) $this->params->get('replace_edit_link', 1)
			|| !\is_object($item)
			|| !isset($item->id)
			|| (int) ($item->state ?? 0) !== 1
			|| !$params instanceof Registry
			|| !$params->get('access-edit')
			|| !$this->isSupported(self::ARTICLE)
		) {
			return;
		}

		if ($this->inWorkflowOfThisPlugin((int) $item->id)) {
			$params->set('access-edit', false);
		}
	}

	/**
	 * com_ajax: index.php?option=com_ajax&group=workflow&plugin=revision&format=...
	 *
	 * - task=start (POST, format=raw): start a revision of article "id", then open its draft
	 * - task=list (GET, format=html): the "My articles" page
	 */
	public function onAjaxRevision(AjaxEvent $event): void
	{
		$app = $this->app();

		if (!$app->isClient('site')) {
			return;
		}

		$task = $app->getInput()->getCmd('task', 'list');

		if ($task === 'start') {
			$this->startFromFrontend();

			return;
		}

		$event->addResult($this->myArticles());
	}

	/**
	 * Does the plugin work for this context?
	 *
	 * The component must use workflows and have categories, and must be allowed by the
	 * allowedlist / forbiddenlist parameters.
	 *
	 * @param   string  $context  e.g. com_content.article
	 *
	 * @return  boolean
	 */
	protected function isSupported($context)
	{
		$context = (string) $context;

		if (!$this->checkAllowedAndForbiddenlist($context)) {
			return false;
		}

		$parts = explode('.', $context);

		if (\count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
			return false;
		}

		try {
			$component = $this->app()->bootComponent($parts[0]);
		} catch (\Exception) {
			return false;
		}

		return $component instanceof WorkflowServiceInterface
			&& $component->isWorkflowActive($context)
			&& $component instanceof CategoryServiceInterface;
	}

	/**
	 * The transition's revision action: draft, review, approved or "".
	 */
	private function action(mixed $transition): string
	{
		if (!\is_object($transition) || !isset($transition->options)) {
			return '';
		}

		$options = $transition->options instanceof Registry ? $transition->options : new Registry($transition->options);
		$action  = (string) $options->get('revision_category', '');

		return \in_array($action, [RevisionStep::ACTION_DRAFT, RevisionStep::ACTION_REVIEW, RevisionStep::ACTION_APPROVED], true) ? $action : '';
	}

	/**
	 * Before a revision starts: may this user, is the draft category set? Remembers the
	 * original's stage and state, which the transition must not change.
	 *
	 * @return  boolean  true to stop the transition
	 */
	private function checkStart(string $context, int $pk): bool
	{
		if ((int) $this->params->get('revision_draft_category_id', 0) <= 0) {
			return $this->refuse('PLG_WORKFLOW_REVISION_MESSAGE_NO_DRAFT_CATEGORY', $pk);
		}

		$user = $this->app()->getIdentity();

		if (!$user instanceof User) {
			return true;
		}

		$reason = $this->revisePolicy()->reason(
			(int) $user->id,
			array_values(array_map('intval', $user->getAuthorisedGroups())),
			$this->service->authorOf($context, $pk),
			(bool) $user->authorise('core.admin')
		);

		if ($reason !== StartDecision::Allowed) {
			return $this->refuse('PLG_WORKFLOW_REVISION_MESSAGE_MAY_NOT_REVISE', $pk);
		}

		// Only the language the others are translated from; for Super Users too.
		$languages = $this->languagePolicy();

		if (!$languages->allows($this->languageBefore[$context . ':' . $pk] ?? $this->service->languageOf($context, $pk))) {
			$language = htmlspecialchars((string) $languages->language(), ENT_QUOTES, 'UTF-8');

			$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_OTHER_LANGUAGE', $pk, $language), 'warning');

			return true;
		}

		// The reviser gets a full copy: only of an item they may see. Like core, the
		// publishing dates count for who may neither edit nor publish it.
		$asset = $context . '.' . $pk;

		if (
			!$user->authorise('core.admin')
			&& !$this->service->isViewable(
				$context,
				$pk,
				array_values(array_map('intval', $user->getAuthorisedViewLevels())),
				!$user->authorise('core.edit.state', $asset) && !$user->authorise('core.edit', $asset)
			)
		) {
			return $this->refuse('PLG_WORKFLOW_REVISION_MESSAGE_MAY_NOT_REVISE', $pk);
		}

		$this->starting[$context . ':' . $pk] = [
			'stage'    => $this->service->stageOf($context, $pk),
			'state'    => $this->service->stateOf($context, $pk),
			'featured' => $this->service->featuredOf($context, $pk),
			'category' => $this->service->categoryOf($context, $pk),
		];

		return false;
	}

	/**
	 * Before an approval: was the original changed meanwhile?
	 *
	 * @return  boolean  true to stop the transition
	 */
	private function checkApprove(RevisionRecord $record): bool
	{
		// Somebody has the original open: their save would overwrite the approved text.
		$checkedOutBy = $this->service->checkedOutBy($record->context, $record->originalId);
		$user         = $this->app()->getIdentity();

		// (With the lock on, that save is refused anyway.)
		if (!$this->locks() && $checkedOutBy > 0 && (!$user instanceof User || $checkedOutBy !== (int) $user->id)) {
			return $this->refuse('PLG_WORKFLOW_REVISION_MESSAGE_ORIGINAL_CHECKED_OUT', $record->originalId);
		}

		$current  = $this->service->modifiedOf($record->context, $record->originalId);
		$decision = (new ConflictPolicy($this->params->get('on_conflict', ConflictPolicy::CONFIRM)))->decide($record, $current);

		switch ($decision) {
			case ConflictDecision::AskConfirmation:
				$this->service->store()->markConflictSeen($record, $current);
				$this->app()->enqueueMessage(
					Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_CONFLICT_CONFIRM', $record->originalId, (string) $current, $record->created),
					'warning'
				);

				return true;

			case ConflictDecision::Refuse:
				$this->app()->enqueueMessage(
					Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_CONFLICT_REFUSED', $record->originalId, (string) $current, $record->created),
					'error'
				);

				return true;

			case ConflictDecision::ProceedWithWarning:
				$this->approveWithWarning[$record->context . ':' . $record->originalId] = true;

				return false;

			default:
				return false;
		}
	}

	/**
	 * Make the draft copy.
	 */
	private function start(string $context, int $pk, int $draftStageId): void
	{
		$key    = $context . ':' . $pk;
		$before = $this->starting[$key] ?? ['stage' => 0, 'state' => null, 'featured' => null, 'category' => 0];
		$user   = $this->app()->getIdentity();

		unset($this->starting[$key]);

		if (!$user instanceof User || $before['stage'] <= 0) {
			// onWorkflowBeforeTransition did not let this start (or did not run).
			return;
		}

		$this->ownChange = true;

		try {
			$restored = $this->startCopy($context, $pk, $draftStageId, $before, $user);
		} finally {
			$this->ownChange = false;
		}

		if (array_intersect($restored['restored'], ['state', 'featured']) !== []) {
			$this->app()->enqueueMessage(Text::_('PLG_WORKFLOW_REVISION_MESSAGE_STATE_RESTORED'), 'warning');
		}

		if (\in_array('category', $restored['restored'], true)) {
			$this->app()->enqueueMessage(Text::_('PLG_WORKFLOW_REVISION_MESSAGE_CATEGORY_RESTORED'), 'warning');
		}

		$result = $restored['result'];

		$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_STARTED', $pk, $result['record']->copyId), 'message');

		if ($result['copied'] !== []) {
			$this->app()->enqueueMessage(Text::plural('PLG_WORKFLOW_REVISION_MESSAGE_N_IMAGES_COPIED', \count($result['copied'])), 'message');
		}
	}

	/**
	 * The plugin's own changes when a revision starts: the copy, and the original put back
	 * as it was. On failure, the original goes back to how it was before the transition.
	 *
	 * @param   array{stage: int, state: int|null, featured: int|null, category: int}  $before
	 *
	 * @return  array{restored: list<string>, result: array{record: RevisionRecord, copied: array<string, string>}}
	 *
	 * @throws  \RuntimeException
	 */
	private function startCopy(string $context, int $pk, int $draftStageId, array $before, User $user): array
	{
		try {
			$result = $this->service->start(
				$context,
				$pk,
				$before['stage'],
				$draftStageId,
				(int) $this->params->get('revision_draft_category_id', 0),
				$user,
				(bool) $this->params->get('copy_restricted_images', 1)
			);
		} catch (\RuntimeException $e) {
			// No revision: the original goes back to how it was before the transition.
			$this->service->restoreStage($context, $pk, $before['stage']);
			$this->restoreOriginal($context, $pk, $before);

			throw $e;
		}

		// A "start revision" transition must leave the published original as it was.
		return ['restored' => $this->restoreOriginal($context, $pk, $before), 'result' => $result];
	}

	/**
	 * Put the original's state, featured and category back as they were before the
	 * transition (the publishing, featuring and category plugins may have changed them).
	 *
	 * @param   array{stage: int, state: int|null, featured: int|null, category: int}  $before
	 *
	 * @return  list<string>  What had to be put back: state, featured, category
	 */
	private function restoreOriginal(string $context, int $pk, array $before): array
	{
		$changed = [];

		if ($before['state'] !== null && $this->service->stateOf($context, $pk) !== $before['state']) {
			$this->service->restoreState($context, $pk, $before['state']);
			$changed[] = 'state';
		}

		if ($before['featured'] !== null && $this->service->featuredOf($context, $pk) !== $before['featured']) {
			$this->service->restoreFeatured($context, $pk, $before['featured']);
			$changed[] = 'featured';
		}

		if ($before['category'] > 0 && $this->service->categoryOf($context, $pk) !== $before['category']) {
			$this->service->restoreCategory($context, $pk, $before['category']);
			$changed[] = 'category';
		}

		return $changed;
	}

	/**
	 * Does this transition publish (Workflow - Publishing's action)?
	 */
	private function publishes(mixed $transition): bool
	{
		if (!\is_object($transition) || !isset($transition->options)) {
			return false;
		}

		$options = $transition->options instanceof Registry ? $transition->options : new Registry($transition->options);

		return (string) $options->get('publishing', '') === '1';
	}

	private function moveCopy(string $context, int $copyId, int $categoryId): void
	{
		if ($categoryId > 0) {
			$this->service->moveCopy($context, $copyId, $categoryId);
		}
	}

	/**
	 * Copy the draft back over the original.
	 */
	private function approve(RevisionRecord $record): void
	{
		$this->ownChange = true;

		try {
			$this->service->approve($record, Text::sprintf('PLG_WORKFLOW_REVISION_VERSION_NOTE', $record->copyId));
		} finally {
			$this->ownChange = false;
		}

		if (isset($this->approveWithWarning[$record->context . ':' . $record->originalId])) {
			$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_CONFLICT_OVERWRITTEN', $record->originalId), 'warning');
		}

		$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_APPROVED', $record->originalId), 'message');
	}

	/**
	 * When a draft or an original goes (trash, delete), its revision ends.
	 */
	private function endRevisionOf(string $context, int $id): void
	{
		$store = $this->service->store();

		if ($record = $store->forCopy($context, $id)) {
			$store->remove($record);
			$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_DRAFT_GONE', $record->originalId), 'notice');

			return;
		}

		if ($record = $store->forOriginal($context, $id)) {
			$store->remove($record);
			$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_ORIGINAL_GONE', $record->copyId), 'warning');
		}
	}

	/**
	 * Show the editor of an original or a draft what is going on.
	 */
	private function noticeInItemForm(Form $form, mixed $data, string $context): void
	{
		$id = 0;

		if (\is_object($data) && isset($data->id)) {
			$id = (int) $data->id;
		} elseif (\is_array($data) && isset($data['id'])) {
			$id = (int) $data['id'];
		}

		if ($id === 0) {
			$id = (int) $form->getValue('id');
		}

		$app = $this->app();

		// Once per request: the form is prepared more than once.
		if ($id <= 0 || !$app instanceof CMSWebApplicationInterface || $app->getInput()->getMethod() !== 'GET') {
			return;
		}

		$store = $this->service->store();

		if ($record = $store->forOriginal($context, $id)) {
			if ($this->locks()) {
				$app->enqueueMessage($this->lockedText($record), 'warning');
			} else {
				$app->enqueueMessage(Text::sprintf('PLG_WORKFLOW_REVISION_NOTICE_ORIGINAL', $record->copyId), 'notice');
			}
		} elseif ($record = $store->forCopy($context, $id)) {
			$app->enqueueMessage(Text::sprintf('PLG_WORKFLOW_REVISION_NOTICE_COPY', $record->originalId), 'notice');
		}
	}

	/**
	 * com_ajax task=start: start a revision of an article, then open the draft.
	 */
	private function startFromFrontend(): void
	{
		$app = $this->app();

		if ($app instanceof CMSWebApplicationInterface) {
			$app->redirect($this->startAndGetTarget($app));
		}
	}

	/**
	 * Start the revision; where to go next: the draft's edit form, or back with a message.
	 */
	private function startAndGetTarget(CMSWebApplicationInterface $app): string
	{
		$input  = $app->getInput();
		$return = $this->returnUrl((string) $input->getBase64('return', ''));

		if ($input->getMethod() !== 'POST' || !Session::checkToken('post')) {
			$app->enqueueMessage(Text::_('JINVALID_TOKEN_NOTICE'), 'error');

			return $return;
		}

		$user = $app->getIdentity();
		$id   = $input->getInt('id', 0);

		if (!$user instanceof User || $user->guest || $id <= 0 || !$this->isSupported(self::ARTICLE)) {
			$app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

			return $return;
		}

		$options = $this->startOptions()->forItem(
			self::ARTICLE,
			$id,
			$this->service->authorOf(self::ARTICLE, $id),
			$user,
			$this->service->languageOf(self::ARTICLE, $id)
		);

		if ($options['decision'] === StartDecision::ContinueOwn) {
			return $this->editUrl($options['copy'], $return);
		}

		if ($options['decision'] !== StartDecision::Allowed || $this->service->stateOf(self::ARTICLE, $id) !== 1) {
			$key = match ($options['decision']) {
				StartDecision::Guest             => 'PLG_WORKFLOW_REVISION_MESSAGE_CANNOT_START_GUEST',
				StartDecision::NotAuthor         => 'PLG_WORKFLOW_REVISION_MESSAGE_CANNOT_START_NOT_AUTHOR',
				StartDecision::NotInGroup        => 'PLG_WORKFLOW_REVISION_MESSAGE_CANNOT_START_NOT_IN_GROUP',
				StartDecision::InRevisionByOther => 'PLG_WORKFLOW_REVISION_MESSAGE_CANNOT_START_OTHER',
				StartDecision::NoTransition      => 'PLG_WORKFLOW_REVISION_MESSAGE_CANNOT_START_NO_TRANSITION',
				StartDecision::OtherLanguage     => 'PLG_WORKFLOW_REVISION_MESSAGE_CANNOT_START_OTHER_LANGUAGE',
				default                          => 'PLG_WORKFLOW_REVISION_MESSAGE_CANNOT_START_NOT_PUBLISHED',
			};

			$app->enqueueMessage(Text::_($key), 'error');

			return $return;
		}

		// Core's transition: checks the user may run it, runs the workflow plugins (this one too).
		$workflow = new Workflow(self::ARTICLE, $app);

		if (!$workflow->executeTransition([$id], $options['transition'])) {
			return $return;
		}

		$record = $this->service->store()->forOriginal(self::ARTICLE, $id);

		return $record !== null ? $this->editUrl($record->copyId, $return) : $return;
	}

	/**
	 * com_ajax task=list: the published articles of the current user, with what they can do.
	 */
	private function myArticles(): string
	{
		$app  = $this->app();
		$user = $app->getIdentity();

		if ($app instanceof CMSWebApplicationInterface) {
			$document = $app->getDocument();

			if ($document instanceof HtmlDocument) {
				$document->setTitle(Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES'));
			}
		}

		if (!$user instanceof User || $user->guest) {
			return $this->render('myarticles', [
				'guest'         => true,
				'articles'      => [],
				'drafts'        => [],
				'startUrl'      => '',
				'returnUrl'     => '',
				'reviseOthers'  => false,
				'search'        => '',
				'found'         => [],
				'more'          => false,
			]);
		}

		$self     = (string) Uri::getInstance();
		$options  = $this->startOptions();
		$articles = [];

		foreach ($this->publishedArticlesOf((int) $user->id) as $row) {
			$option = $options->forItem(self::ARTICLE, (int) $row['id'], (int) $user->id, $user, (string) $row['language']);

			$articles[] = [
				'id'       => (int) $row['id'],
				'title'    => (string) $row['title'],
				'category' => (string) $row['category'],
				'url'      => Route::_('index.php?option=com_content&view=article&id=' . (int) $row['id'] . '&catid=' . (int) $row['catid']),
				'decision' => $option['decision'],
				'editUrl'  => $option['copy'] > 0 ? $this->editUrl($option['copy'], $self) : '',
			];
		}

		$drafts = [];

		foreach ($this->service->store()->startedBy((int) $user->id, self::ARTICLE) as $record) {
			$drafts[] = [
				'originalId' => $record->originalId,
				'copyId'     => $record->copyId,
				'title'      => $this->titleOf($record->copyId),
				'created'    => $record->created,
				'editUrl'    => $this->editUrl($record->copyId, $self),
			];
		}

		// Who may revise articles of others can look for any article here.
		$reviseOthers = $this->revisePolicy()->revisesOthers(
			array_values(array_map('intval', $user->getAuthorisedGroups())),
			(bool) $user->authorise('core.admin')
		);
		$search       = $reviseOthers ? trim(mb_substr($app->getInput()->getString('q', ''), 0, 100)) : '';
		$found        = [];
		$more         = false;

		if ($search !== '') {
			$rows = $this->revisableArticles($search, $user);

			// The query stopped at its limit: there may be more than are shown.
			$more = \count($rows) >= self::SEARCH_ROWS;

			foreach ($rows as $row) {
				$option = $options->forItem(self::ARTICLE, (int) $row['id'], (int) $row['created_by'], $user, (string) $row['language']);

				if (!$option['decision']->showsButton() && $option['decision'] !== StartDecision::InRevisionByOther) {
					continue;
				}

				$found[] = [
					'id'       => (int) $row['id'],
					'title'    => (string) $row['title'],
					'category' => (string) $row['category'],
					'url'      => Route::_('index.php?option=com_content&view=article&id=' . (int) $row['id'] . '&catid=' . (int) $row['catid']),
					'decision' => $option['decision'],
					'editUrl'  => $option['copy'] > 0 ? $this->editUrl($option['copy'], $self) : '',
				];

				if (\count($found) >= self::SEARCH_RESULTS) {
					$more = true;
					break;
				}
			}
		}

		return $this->render('myarticles', [
			'guest'        => false,
			'articles'     => $articles,
			'drafts'       => $drafts,
			'startUrl'     => $this->ajaxUrl('raw'),
			'returnUrl'    => base64_encode($self),
			'reviseOthers' => $reviseOthers,
			'search'       => $search,
			'found'        => $found,
			'more'         => $more,
		]);
	}

	/**
	 * Published articles whose title contains the search text, in the workflows of this
	 * plugin, that the user may see (the article's access level and its category's), in
	 * the language that is revised; by title. Who may revise which is decided per article
	 * afterwards.
	 *
	 * @return  list<array<string, mixed>>
	 */
	private function revisableArticles(string $search, User $user): array
	{
		$db         = $this->getDatabase();
		$context    = self::ARTICLE;
		$like       = '%' . addcslashes(mb_strtolower($search), '%_\\') . '%';
		$viewLevels = array_values(array_unique(array_map('intval', $user->getAuthorisedViewLevels())));
		$query      = $db->createQuery()
			->select($db->quoteName(['a.id', 'a.title', 'a.catid', 'a.language', 'a.created_by']))
			->select($db->quoteName('c.title', 'category'))
			->from($db->quoteName('#__content', 'a'))
			->join('INNER', $db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('a.catid'))
			->join(
				'INNER',
				$db->quoteName('#__workflow_associations', 'w'),
				$db->quoteName('w.item_id') . ' = ' . $db->quoteName('a.id') . ' AND ' . $db->quoteName('w.extension') . ' = :context'
			)
			->join('INNER', $db->quoteName('#__workflow_stages', 's'), $db->quoteName('s.id') . ' = ' . $db->quoteName('w.stage_id'))
			->where($db->quoteName('a.state') . ' = 1')
			->where($db->quoteName('c.published') . ' = 1')
			// LOWER(): PostgreSQL's LIKE is case-sensitive, MySQL's (with Joomla's collation) is not.
			->where('LOWER(' . $db->quoteName('a.title') . ') LIKE :search')
			->whereIn($db->quoteName('a.access'), $viewLevels ?: [0])
			->whereIn($db->quoteName('c.access'), $viewLevels ?: [0])
			->order($db->quoteName('a.title'))
			->setLimit(self::SEARCH_ROWS)
			->bind(':context', $context)
			->bind(':search', $like);

		// Like core: who may neither edit nor publish articles sees them only within their dates.
		if (!$user->authorise('core.edit.state', 'com_content') && !$user->authorise('core.edit', 'com_content')) {
			$now = Factory::getDate()->toSql();

			$query->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= :publishUp)')
				->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' >= :publishDown)')
				->bind(':publishUp', $now)
				->bind(':publishDown', $now);
		}

		$filter = $this->getWorkflowFilter();

		if ($filter->included() !== []) {
			$query->whereIn($db->quoteName('s.workflow_id'), $filter->included());
		}

		if ($filter->excluded() !== []) {
			$query->whereNotIn($db->quoteName('s.workflow_id'), $filter->excluded());
		}

		$language = $this->languagePolicy()->language();

		if ($language !== null) {
			$query->whereIn($db->quoteName('a.language'), [$language, '*', ''], ParameterType::STRING);
		}

		return array_values($db->setQuery($query)->loadAssocList());
	}

	/**
	 * Is this article in a workflow this plugin works in?
	 */
	private function inWorkflowOfThisPlugin(int $articleId): bool
	{
		$place = $this->startOptions()->placeOf(self::ARTICLE, $articleId);

		return $place !== null && $this->getWorkflowFilter()->allows($place['workflow']);
	}

	/**
	 * The published articles of a user, newest change first (at most 100).
	 *
	 * @return  list<array<string, mixed>>
	 */
	private function publishedArticlesOf(int $userId): array
	{
		$db      = $this->getDatabase();
		$context = self::ARTICLE;
		$query   = $db->createQuery()
			->select($db->quoteName(['a.id', 'a.title', 'a.catid', 'a.language']))
			->select($db->quoteName('c.title', 'category'))
			->from($db->quoteName('#__content', 'a'))
			->join('LEFT', $db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('a.catid'))
			->join(
				'INNER',
				$db->quoteName('#__workflow_associations', 'w'),
				$db->quoteName('w.item_id') . ' = ' . $db->quoteName('a.id') . ' AND ' . $db->quoteName('w.extension') . ' = :context'
			)
			->where($db->quoteName('a.created_by') . ' = :userId')
			->where($db->quoteName('a.state') . ' = 1')
			->order($db->quoteName('a.modified') . ' DESC')
			->setLimit(100)
			->bind(':context', $context)
			->bind(':userId', $userId, ParameterType::INTEGER);

		return array_values($db->setQuery($query)->loadAssocList());
	}

	private function titleOf(int $articleId): string
	{
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName('title'))
			->from($db->quoteName('#__content'))
			->where($db->quoteName('id') . ' = :id')
			->bind(':id', $articleId, ParameterType::INTEGER);

		return (string) $db->setQuery($query)->loadResult();
	}

	private function startOptions(): StartOptions
	{
		return new StartOptions(
			$this->getDatabase(),
			$this->service->store(),
			$this->revisePolicy(),
			$this->getWorkflowFilter(),
			$this->languagePolicy()
		);
	}

	/**
	 * The language that may be revised: the parameter, or Translator Feedback's source language.
	 */
	private function languagePolicy(): LanguagePolicy
	{
		$setting = $this->params->get('revise_language', '');
		$source  = null;

		if ($setting === LanguagePolicy::TRANSLATIONS && ComponentHelper::isEnabled('com_translations')) {
			$source = (string) ComponentHelper::getParams('com_translations')->get('source_language', 'en-GB');
		}

		return LanguagePolicy::fromSetting($setting, $source);
	}

	private function revisePolicy(): RevisePolicy
	{
		return new RevisePolicy($this->params->get('revise_groups', []), $this->params->get('revise_others_groups', []));
	}

	/**
	 * Render a layout of tmpl/, which a template can override in html/plg_workflow_revision/.
	 *
	 * @param   array<string, mixed>  $displayData  The layout's data
	 */
	private function render(string $layout, array $displayData): string
	{
		$path = PluginHelper::getLayoutPath('workflow', 'revision', $layout);

		if (!is_file($path)) {
			return '';
		}

		ob_start();

		(static function (string $path, array $displayData): void {
			include $path;
		})($path, $displayData);

		return (string) ob_get_clean();
	}

	private function ajaxUrl(string $format): string
	{
		return Route::_('index.php?option=com_ajax&group=workflow&plugin=revision&format=' . $format, false);
	}

	/**
	 * The frontend edit form of a draft copy.
	 */
	private function editUrl(int $copyId, string $return): string
	{
		return Route::_('index.php?option=com_content&task=article.edit&a_id=' . $copyId . '&return=' . base64_encode($return), false);
	}

	/**
	 * Where to go back to: the given (base64) URL if it is of this site, else the home page.
	 */
	private function returnUrl(string $base64): string
	{
		$url = $base64 !== '' ? (string) base64_decode($base64, true) : '';

		return $url !== '' && Uri::isInternal($url) ? $url : Uri::root();
	}

	/**
	 * The item context of a model event: "com_content.form" is the frontend article form.
	 */
	private function itemContext(string $context): ?string
	{
		$context = $context === 'com_content.form' ? self::ARTICLE : $context;

		return $this->isSupported($context) ? $context : null;
	}

	/**
	 * Are originals locked during their revision (parameter "lock_original")?
	 */
	private function locks(): bool
	{
		return (bool) $this->params->get('lock_original', 1);
	}

	/**
	 * The revision that locks this item: it is an original in revision, the lock is on,
	 * and the change is not the plugin's own.
	 */
	private function lockedRevision(string $context, int $pk): ?RevisionRecord
	{
		if ($pk <= 0 || $this->ownChange || !$this->locks()) {
			return null;
		}

		return $this->service->store()->forOriginal($context, $pk);
	}

	private function lockedMessage(RevisionRecord $record): void
	{
		$this->app()->enqueueMessage($this->lockedText($record), 'warning');
	}

	private function lockedText(RevisionRecord $record): string
	{
		return Text::sprintf('PLG_WORKFLOW_REVISION_MESSAGE_ORIGINAL_LOCKED', $record->originalId, $record->copyId);
	}

	/**
	 * Enqueue a refusal message.
	 *
	 * @return  true
	 */
	private function refuse(string $key, int $pk): bool
	{
		$this->app()->enqueueMessage(Text::sprintf($key, $pk), 'warning');

		return true;
	}

	/**
	 * The application; the service provider always sets it.
	 */
	private function app(): CMSApplicationInterface
	{
		$app = $this->getApplication();

		if ($app === null) {
			throw new \LogicException('The Workflow - Revision plugin has no application.');
		}

		return $app;
	}
}
