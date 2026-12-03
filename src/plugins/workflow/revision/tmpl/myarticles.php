<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 *
 * "My articles": the published articles of the logged-in user, with a button to start a
 * revision, and their revisions in progress. Override it in
 * templates/<template>/html/plg_workflow_revision/myarticles.php.
 *
 * @var  array{guest: bool, articles: list<array<string, mixed>>, drafts: list<array<string, mixed>>,
 *             startUrl: string, returnUrl: string}  $displayData
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Yepr\Plugin\Workflow\Revision\Policy\StartDecision;

$e = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');

?>
<div class="plg-workflow-revision-myarticles">
	<h1><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES'); ?></h1>

	<?php if ($displayData['guest']) : ?>
		<p><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_GUEST'); ?></p>
	<?php else : ?>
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
			<table class="table table-sm plg-workflow-revision-articles">
				<thead>
					<tr>
						<th scope="col"><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_TITLE'); ?></th>
						<th scope="col"><?php echo Text::_('PLG_WORKFLOW_REVISION_MY_ARTICLES_CATEGORY'); ?></th>
						<th scope="col"></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ($displayData['articles'] as $article) : ?>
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
		<?php endif; ?>
	<?php endif; ?>
</div>
