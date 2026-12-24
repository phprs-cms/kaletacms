<?php
/**
 * A request to Claude (2.15; 4.4.0: the conversation, the changes and their preview on one screen): what the person asked for,
 * Claude's notes and the replies, under Claude's last note the changes to publish (requests/changes.php), the reply box always in
 * view and the preview beside it from 1100 px (requests/preview.php) – below that two tabs (admin.js), without JavaScript one
 * under the other. Without a preview the conversation has the whole width.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Requests $module
 * @var string $csrf
 * @var array<string, mixed> $r the request with 'author' and decoded 'attachments'
 * @var array{words: string, reason: string} $words the state in words (Admin\RequestState)
 * @var array{type: string, id: ?int, title: string, url: string}|null $about
 * @var list<array{id: int, name: string, url: string, size: string, image: bool}> $attachments
 * @var list<array{index: int, name: string, size: string, image: bool, media: int}> $files private attachments (3.46)
 * @var list<array{id: int, sender: string, sender_name: string, text: string, links: list<array{label: string, url: string}>, created_at: string}> $messages
 * @var bool $mine the signed-in user wrote it
 * @var string $me the signed-in person's name in the conversation
 * @var array{state: string, last_call: ?string, pickup: ?string, stalled_since: ?string} $claude whether requests reach Claude now (3.18)
 * @var array{cadence: string, day: int, time: string, next_due: ?string}|null $routine the scheduled run that picks requests up
 * @var array{name: string, at: string}|null $reviewed who confirmed or closed it (4.3.3)
 * @var string|null $prompt the sentence that asks Claude for this new request (4.3.3) – null when a scheduled run picks it up or nothing is connected
 * @var array{scope: 'request'|'session'|'none', public: list<array<string, mixed>>, drafts: list<array<string, mixed>>, note: list<string>, sessions: list<int>} $changes Admin\RequestChanges::of()
 * @var array{frames: array<string, array{title: string, draft: string, now: string, edit: string}>, chosen: string, view: 'draft'|'now', look: bool}|null $preview
 * @var array{sessions: string, question: string}|null $undo what an administrator may take back
 * @var array{changed: list<string>, blocked: list<string>, untracked: list<string>}|null $undoResult what the last taking back left
 */
use Kaleta\Core\Requests;

$id = (int) $r['id'];
$moves = $r['state'] === 'undone' ? [] : (Requests::TRANSITIONS[$r['status']] ?? []);
$ended = in_array($r['state'], Requests::ENDED, true); // 4.6.1: the reply box sends it to Claude again
$hasChanges = $changes['public'] !== [] || $changes['drafts'] !== [];
// the changes stand under Claude's last note; a reply written after it follows them
$last = null;
foreach ($messages as $i => $m) {
    $last = $m['sender'] === 'claude' ? $i : $last;
}
$changesHtml = $app->view->render('admin/requests/changes', ['app' => $app, 'module' => $module, 'csrf' => $csrf, 'r' => $r, 'changes' => $changes, 'preview' => $preview, 'undo' => $undo]);
?>
<div class="zadost<?= $preview !== null ? ' zadost-s-nahledem' : '' ?>" data-request-screen>
<div class="zadost-lista">
	<a class="navigace" href="<?= e($module->url()) ?>">←<span class="zadost-zpet"> <?= e(t('All requests')) ?></span></a>
<?php if ($preview !== null): ?>
	<div class="zadost-zalozky" role="tablist" aria-label="<?= e(t('What to show')) ?>" data-request-tabs hidden>
		<button type="button" role="tab" id="request-tab-conversation" aria-controls="request-conversation" aria-selected="true"><?= e(t('Request')) ?></button>
		<button type="button" role="tab" id="request-tab-preview" aria-controls="request-preview" aria-selected="false" tabindex="-1"><?= e(t('Preview')) ?></button>
	</div>
<?php endif ?>
	<?= $app->view->render('admin/requests/state', ['state' => (string) $r['state'], 'words' => $words['words']]) ?>
</div>
<?= $app->view->render('admin/undo_result', ['result' => $undoResult, 'sessionsUrl' => $app->url('admin.php?module=changelog&action=sessions')]) ?>
<?php if ($undoResult !== null && $undoResult['changed'] === [] && array_filter($undoResult) !== [] && $app->auth()->isAdmin()): ?>
<p><a href="<?= e($app->url('admin.php?module=changelog&action=sessions')) ?>"><?= e(t('Claude sessions')) ?></a></p>
<?php endif ?>
<div class="zadost-rozlozeni">
<section class="zadost-rozhovor" id="request-conversation" aria-label="<?= e(t('Conversation')) ?>">
<details class="zadost-udaje">
	<summary><?= e(t('Request #%d', $id)) ?> · <?= e((string) $r['author']) ?></summary>
	<dl class="poptavka">
		<dt><?= e(t('Title')) ?></dt><dd><?= bdi((string) $r['title']) ?></dd>
		<dt><?= e(t('Author')) ?></dt><dd><?= e((string) $r['author']) ?> · <span class="smltxt"><?= e(format_date((string) $r['created_at'], true)) ?></span></dd>
		<dt><?= e(t('Status')) ?></dt><dd><?= e($words['words']) ?><?= $r['done_at'] !== null ? ' <span class="smltxt">' . e(format_date((string) $r['done_at'], true)) . '</span>' : '' ?>
<?php if ($r['state'] === 'done' && $reviewed !== null && $reviewed['name'] !== ''): ?> <span class="smltxt">· <?= e(t('confirmed by %s on %s', $reviewed['name'], format_date($reviewed['at'], true))) ?></span><?php endif ?></dd>
	</dl>
<?php if ($moves !== []): ?>
	<form method="post" action="<?= e($module->url('status')) ?>">
		<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
		<label for="req-status"><?= e(t('Change the status')) ?></label> <select id="req-status" name="status" required>
			<option value="" selected disabled><?= e(t('— choose —')) ?></option>
<?php foreach ($moves as $key): ?>
			<option value="<?= e($key) ?>"><?= e(t(Requests::STATUSES[$key])) ?></option>
<?php endforeach ?>
		</select> <button class="navigace" type="submit"><?= e(t('Save')) ?></button>
		<p class="smltxt"><?= e(t('Done = the result is reviewed and nothing more is needed. Declined = it will not be done. In progress = Claude takes the request up again.')) ?></p>
	</form>
<?php endif ?>
</details>
<div class="zadost-zpravy">
<article class="zadost-zprava zadost-clovek">
	<p class="zadost-kdo"><strong><?= e($mine ? t('You') : (string) $r['author']) ?></strong> <time class="smltxt" datetime="<?= e(str_replace(' ', 'T', (string) $r['created_at'])) ?>"><?= e(format_date((string) $r['created_at'], true)) ?></time></p>
	<p><?= nl2br(e((string) $r['text'])) ?></p>
<?php if ($about !== null): ?>
	<p class="smltxt"><?= e(t('It is about')) ?>: <?= $about['url'] !== '' ? '<a href="' . e($about['url']) . '" target="_blank" rel="noopener">' . e($about['title']) . '</a>' : e($about['title']) ?><?= $about['type'] !== 'url' ? ' (' . e(t(match ($about['type']) { 'page' => 'page', 'news' => 'news item', default => 'collection item' })) . ')' : '' ?></p>
<?php endif ?>
<?php if ($files !== []): // 3.46: private and encrypted until Claude places one on the site ?>
	<p class="smltxt"><?= e(t('Attachments')) ?>: <?php foreach ($files as $i => $f): ?><?= $i > 0 ? ' · ' : '' ?><a href="<?= e($module->url('file', ['id' => $id, 'index' => $f['index']])) ?>"><?= e($f['name']) ?></a> (<?= e($f['size']) ?>)<?php endforeach ?><br><?= e(t('Kept private and encrypted – Claude puts a file into Media only when it places it on the site.')) ?></p>
<?php endif ?>
<?php if ($attachments !== []): ?>
	<p class="smltxt"><?= e($files !== [] ? t('In Media') : t('Attachments')) ?>: <?php foreach ($attachments as $i => $a): ?><?= $i > 0 ? ' · ' : '' ?><a href="<?= e($a['url']) ?>" target="_blank" rel="noopener"><?= e($a['name']) ?></a> (<?= e($a['size']) ?>)<?php endforeach ?><br><?= e(t('Saved in Media – Claude places them on the site from there.')) ?></p>
<?php endif ?>
</article>
<?php foreach ($messages as $i => $m): $isClaude = $m['sender'] === 'claude'; $isNote = in_array($m['sender'], ['undo', 'session', 'again'], true); ?>
<article class="zadost-zprava <?= $isClaude ? 'zadost-claude' : ($isNote ? 'zadost-zaznam' : 'zadost-clovek') ?>">
	<p class="zadost-kdo"><strong><?= e($isClaude ? 'Claude' : ($m['sender_name'] === '' ? t('Colleague') : ($m['sender_name'] === $me ? t('You') : $m['sender_name']))) ?></strong> <time class="smltxt" datetime="<?= e(str_replace(' ', 'T', $m['created_at'])) ?>"><?= e(format_date($m['created_at'], true)) ?></time><?= $isClaude && !in_array($m['sender_name'], ['', 'Claude'], true) ? ' <span class="smltxt">· ' . e($m['sender_name']) . '</span>' : '' ?></p>
<?php if ($m['text'] !== ''): ?>
	<p><?= nl2br(e($m['text'])) ?></p>
<?php endif ?>
<?php if ($m['links'] !== []): ?>
	<p class="smltxt"><?= e(t('Drafts:')) ?> <?php foreach ($m['links'] as $j => $l): ?><?= $j > 0 ? ' · ' : '' ?><?= $l['url'] !== '' ? '<a href="' . e($l['url']) . '" target="_blank" rel="noopener">' . e($l['label'] !== '' ? $l['label'] : $l['url']) . '</a>' : e($l['label']) ?><?php endforeach ?></p>
<?php endif ?>
</article>
<?= $i === $last ? $changesHtml : '' ?>
<?php endforeach ?>
<?= $last === null ? $changesHtml : '' ?>
<?php if ($r['status'] === 'new'): // 3.18, 4.3.3: a new request says who picks it up and when ?>
<?= $app->view->render('admin/claude_notice', ['app' => $app, 'claude' => $claude, 'routine' => $routine]) ?>
<?php if ($prompt !== null): ?>
<p class="hlaska"><?= $app->view->render('admin/open_claude', ['id' => $id, 'prompt' => $prompt]) ?></p>
<?php endif ?>
<?php endif ?>
<?php if ($r['state'] === 'review'): // 4.3.3: Claude finished it, a person ends it
$waiting = array_filter($changes['drafts'], fn (array $row): bool => $row['waits']);
// it ends by itself only by publishing here: not with a draft of another screen, nor with a page that stays hidden
$elsewhere = array_filter($waiting, fn (array $row): bool => !$row['may_publish'] || $row['does'] === 'hidden'); ?>
<form class="zadost-konec" method="post" action="<?= e($module->url('reviewed')) ?>">
	<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
	<p><?= e($elsewhere !== [] ? t('Publish the rest on its own screens, then confirm the request here.') : ($waiting !== [] ? t('When every draft is published, the request is done by itself. If nothing more is needed, confirm it here.') : t('Claude finished this request. When you have checked the result, confirm it and it is done.'))) ?></p>
	<button class="<?= $waiting !== [] ? 'navigace' : 'tl' ?>" type="submit"><?= e(t('Mark as reviewed')) ?></button>
</form>
<?php endif ?>
<?php if ($r['state'] === 'undone' || ($r['state'] === 'declined' && $reviewed === null)): // it ended without a result; the reply box sends it again (4.6.1) ?>
<form class="zadost-konec" method="post" action="<?= e($module->url('reviewed')) ?>">
	<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
	<p><?= e($r['state'] === 'undone' ? t('The changes made for this request were taken back. Write below what should be different and send it to Claude again, or close it.') : t('Claude did not do this request. Write below what should be different and send it to Claude again, or close it.')) ?></p>
	<button class="navigace" type="submit"><?= e(t('Close the request')) ?></button>
</form>
<?php endif ?>
</div>
<form class="zadost-odpoved<?= $ended ? ' zadost-odpoved-znovu' : '' ?>" method="post" action="<?= e($module->url($ended ? 'again' : 'reply')) ?>" data-unsaved="text" data-keep-text="request-<?= $id ?>-reply">
	<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
	<div class="zadost-odpoved-pole">
	<label class="navod-skryte" for="req-reply"><?= e(t('Reply to Claude')) ?></label>
	<textarea id="req-reply" name="text" rows="2" maxlength="<?= Requests::MAX_MESSAGE ?>" placeholder="<?= e(t('Reply to Claude')) ?>" aria-describedby="req-reply-help"<?= $ended ? '' : ' required' ?>></textarea>
	<div><p class="smltxt" id="req-reply-help"><?= e($ended ? t('Claude takes the request up again and reads what you write here.') : t('Claude reads the reply with the request the next time it works on the site.')) ?></p> <button class="<?= $hasChanges ? 'navigace' : 'tl' ?>" type="submit"><?= e($ended ? t('Send to Claude again') : t('Send')) ?></button></div>
	</div>
</form>
</section>
<?php if ($preview !== null): ?>
<?= $app->view->render('admin/requests/preview', ['app' => $app, 'module' => $module, 'preview' => $preview, 'id' => $id]) ?>
<?php endif ?>
</div>
</div>
