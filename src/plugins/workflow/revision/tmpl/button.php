<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 *
 * The "Revise" button of a published article. Override it in
 * templates/<template>/html/plg_workflow_revision/button.php.
 *
 * @var  array{id: int, decision: \Yepr\Plugin\Workflow\Revision\Policy\StartDecision, copyId: int,
 *             startUrl: string, editUrl: string, returnUrl: string}  $displayData
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Yepr\Plugin\Workflow\Revision\Policy\StartDecision;

$e = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');

?>
<div class="plg-workflow-revision mb-3">
	<?php if ($displayData['decision'] === StartDecision::ContinueOwn) : ?>
		<a class="btn btn-sm btn-outline-primary plg-workflow-revision-continue"
			href="<?php echo $e($displayData['editUrl']); ?>">
			<?php echo Text::_('PLG_WORKFLOW_REVISION_BUTTON_CONTINUE'); ?>
		</a>
	<?php else : ?>
		<form action="<?php echo $e($displayData['startUrl']); ?>" method="post"
			class="d-inline plg-workflow-revision-start">
			<input type="hidden" name="task" value="start">
			<input type="hidden" name="id" value="<?php echo (int) $displayData['id']; ?>">
			<input type="hidden" name="return" value="<?php echo $e($displayData['returnUrl']); ?>">
			<?php echo HTMLHelper::_('form.token'); ?>
			<button type="submit" class="btn btn-sm btn-outline-primary"
				title="<?php echo $e(Text::_('PLG_WORKFLOW_REVISION_BUTTON_REVISE_TITLE')); ?>">
				<?php echo Text::_('PLG_WORKFLOW_REVISION_BUTTON_REVISE'); ?>
			</button>
		</form>
	<?php endif; ?>
</div>
