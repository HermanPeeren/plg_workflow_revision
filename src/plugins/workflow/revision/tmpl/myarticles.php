<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 *
 * "My articles": the published articles of the logged-in user, with a button to start a
 * revision, and their revisions in progress. For a user in "May Revise Items of Others"
 * (and Super Users) also a search: any published article they may revise, by its title.
 * Override it in templates/<template>/html/plg_workflow_revision/myarticles.php.
 *
 * @var  array{guest: bool, articles: list<array<string, mixed>>, drafts: list<array<string, mixed>>,
 *             startUrl: string, returnUrl: string, reviseOthers: bool, search: string,
 *             found: list<array<string, mixed>>, more: bool}  $displayData
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Yepr\Plugin\Workflow\Revision\Policy\StartDecision;

$e = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');

/**
 * A table of articles, each with what the user can do: Revise, Continue, or why not.
 *
 * @param  list<array<string, mixed>>  $rows
 */
$articleTable = static function (array $rows, string $class) use ($displayData, $e): void {
	?>
	<table class="table table-sm <?php echo $e($class); ?>">
		<thead>
			<tr>
				<th scope="col"><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_TITLE'); ?></th>
				<th scope="col"><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_CATEGORY'); ?></th>
				<th scope="col"></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($rows as $article) : ?>
			<tr data-id="<?php echo (int) $article['id']; ?>">
				<td><a href="<?php echo $e($article['url']); ?>"><?php echo $e($article['title']); ?></a></td>
				<td><?php echo $e($article['category']); ?></td>
				<td class="text-end">
					<?php if ($article['decision'] === StartDecision::Allowed) : ?>
						<form action="<?php echo $e($displayData['startUrl']); ?>" method="post" class="d-inline">
							<input type="hidden" name="task" value="start">
							<input type="hidden" name="id" value="<?php echo (int) $article['id']; ?>">
							<input type="hidden" name="return" value="<?php echo $e($displayData['returnUrl']); ?>">
							<?php echo HTMLHelper::_('form.token'); ?>
							<button type="submit" class="btn btn-sm btn-primary">
								<?php echo Text::_('PLG_WORKFLOW_REVISION_BUTTON_REVISE'); ?></button>
						</form>
					<?php elseif ($article['decision'] === StartDecision::ContinueOwn) : ?>
						<a class="btn btn-sm btn-outline-primary"
							href="<?php echo $e($article['editUrl']); ?>"><?php echo Text::_('PLG_WORKFLOW_REVISION_BUTTON_CONTINUE'); ?></a>
					<?php elseif ($article['decision'] === StartDecision::InRevisionByOther) : ?>
						<span class="text-muted"><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_STATUS_OTHER'); ?></span>
					<?php elseif ($article['decision'] === StartDecision::OtherLanguage) : ?>
						<span class="text-muted"><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_STATUS_OTHER_LANGUAGE'); ?></span>
					<?php else : ?>
						<span class="text-muted"><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_STATUS_NONE'); ?></span>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
};

?>
<div class="plg-workflow-revision-myarticles">
	<h1><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES'); ?></h1>

	<?php if ($displayData['guest']) : ?>
		<p><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_GUEST'); ?></p>
	<?php else : ?>
		<?php if ($displayData['reviseOthers']) : ?>
			<h2><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_ANY'); ?></h2>
			<form action="<?php echo $e(Uri::base(true) . '/index.php'); ?>" method="get"
				class="mb-3 plg-workflow-revision-search" role="search">
				<input type="hidden" name="option" value="com_ajax">
				<input type="hidden" name="group" value="workflow">
				<input type="hidden" name="plugin" value="revision">
				<input type="hidden" name="format" value="html">
				<input type="hidden" name="task" value="list">
				<div class="input-group">
					<label class="visually-hidden" for="plg-workflow-revision-q">
						<?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_SEARCH_LABEL'); ?></label>
					<input type="search" class="form-control" id="plg-workflow-revision-q" name="q" maxlength="100"
						value="<?php echo $e($displayData['search']); ?>"
						placeholder="<?php echo $e(Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_SEARCH_PLACEHOLDER')); ?>">
					<button type="submit" class="btn btn-primary">
						<?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_SEARCH_BUTTON'); ?></button>
				</div>
			</form>

			<?php if ($displayData['search'] !== '' && $displayData['found'] === []) : ?>
				<p class="plg-workflow-revision-found-none">
					<?php echo Text::sprintf('PLG_WORKFLOW_REVISION_MY_ARTICLES_SEARCH_NONE', $e($displayData['search'])); ?></p>
			<?php elseif ($displayData['found'] !== []) : ?>
				<?php $articleTable($displayData['found'], 'plg-workflow-revision-found'); ?>
				<?php if ($displayData['more']) : ?>
					<p class="text-muted plg-workflow-revision-found-more">
						<?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_SEARCH_MORE'); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ($displayData['drafts'] !== []) : ?>
			<h2><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_DRAFTS'); ?></h2>
			<table class="table table-sm plg-workflow-revision-drafts">
				<tbody>
				<?php foreach ($displayData['drafts'] as $draft) : ?>
					<tr data-original="<?php echo (int) $draft['originalId']; ?>"
						data-copy="<?php echo (int) $draft['copyId']; ?>">
						<td><?php echo $e($draft['title']); ?>
							<small class="text-muted">
								<?php echo Text::sprintf('PLG_WORKFLOW_REVISION_MY_ARTICLES_OF', (int) $draft['originalId']); ?></small>
						</td>
						<td class="text-end">
							<a class="btn btn-sm btn-outline-primary"
								href="<?php echo $e($draft['editUrl']); ?>"><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_EDIT_DRAFT'); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_PUBLISHED'); ?></h2>
		<?php if ($displayData['articles'] === []) : ?>
			<p><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_NONE'); ?></p>
		<?php else : ?>
			<?php $articleTable($displayData['articles'], 'plg-workflow-revision-articles'); ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
