<?php
/**
 * "Ask Claude" on the dashboard (3.1, Core\AskClaude): one box whose text becomes a request for Claude (Requests), with
 * attachments; example requests that fill the box (admin.js); whether a scheduled run picks requests up. For a text
 * nobody wants to save as a request a link copies it with the site's address and opens Claude.
 *
 * 3.18: how a request written now reaches Claude (Core\ClaudeConnection, views/admin/claude_notice.php). 4.2: shown only with
 * a connection – a request that waits for one is written in Requests.
 *
 * @var Kaleta\Core\App $app
 * @var array{status: array<string, mixed>, examples: array<string, string>, routine: ?array{cadence: string, day: int, time: string, next_due: ?string}, prompt: string, admin: bool} $ask
 */
use Kaleta\Core\Requests;
?>
<section class="ask-claude" aria-labelledby="ask-claude-nadpis">
	<h2 id="ask-claude-nadpis"><?= e(t('Ask Claude')) ?></h2>
	<form method="post" action="<?= e($app->url('admin.php?module=requests&action=save')) ?>" enctype="multipart/form-data">
		<?= $app->session->csrfField() ?>
		<input type="hidden" name="quick" value="1">
		<input type="hidden" name="from" value="dashboard">
		<label class="navod-skryte" for="ask-claude-text"><?= e(t('What should Claude do?')) ?></label>
		<textarea class="textbox" id="ask-claude-text" name="text" rows="3" required maxlength="<?= Requests::MAX_TEXT ?>" placeholder="<?= e(t('e.g. Add the new opening hours to the contact page')) ?>"></textarea>
		<div class="ask-claude-tlacitka">
			<label class="navigace ask-claude-soubory"><?= e(t('Attach files')) ?><input class="navod-skryte" type="file" name="prilohy[]" multiple></label>
			<output class="ask-claude-vybrane"></output><?php /* the names of the chosen files (admin.js) */ ?>

			<button class="tl" type="submit"><?= e(t('Send to Claude')) ?></button>
		</div>
	</form>
<?php $claude = $ask['status']; $next = $ask['routine']['next_due'] ?? null; // 4.5.0: one quiet line; a frame only when requests would wait
if ($claude['pickup'] === 'manual' || ($claude['pickup'] === 'automatic' && $next !== null)): ?>
	<p class="smltxt ask-claude-kdy"><?= e(t('Claude prepares drafts for you to check.')) ?>
<?php if ($next !== null): ?>
		<?= e(t('It starts by itself in a scheduled run, next %s.', format_date($next, true))) ?></p>
<?php else: ?>
		<?= e(t('It starts when someone asks it in the Claude app.')) ?><?php if ($app->auth()->hasModule('schedules')): ?> <a href="<?= e($app->url('admin.php?module=schedules')) ?>"><?= e(t('Set up a scheduled run')) ?></a><?php endif ?></p>
<?php endif ?>
<?php else: ?>
<?= $app->view->render('admin/claude_notice', ['app' => $app, 'claude' => $claude, 'routine' => $ask['routine'], 'class' => 'ask-claude-kdy']) ?>
<?php endif ?>
	<details class="ask-claude-priklady-obal"><summary><?= e($ask['examples'] !== [] ? t('Examples and other ways') : t('Other ways')) ?></summary>
<?php if ($ask['examples'] !== []): ?>
	<p class="smltxt ask-claude-zkuste"><?= e(t('For example – click one, change it and send:')) ?></p>
	<ul class="ask-claude-priklady">
<?php foreach ($ask['examples'] as $key => $text): ?>
		<li><button type="button" class="ask-claude-priklad" data-ask-claude-example="<?= e($key) ?>"><?= e(t($text)) ?></button></li>
<?php endforeach ?>
	</ul>
<?php endif ?>
	<p class="ask-claude-odkazy"><a href="https://claude.ai/new" target="_blank" rel="noopener" data-ask-claude-copy data-prompt="<?= e($ask['prompt']) ?>" data-copied="<?= e(t('Copied – paste it into Claude')) ?>"><?= e(t('Copy the text and open Claude, without saving')) ?></a></p>
	</details>
</section>
