<?php
/**
 * A request to Claude (2.15): the request itself, its attachments, the conversation – Claude's notes with links to the
 * drafts it made and the person's replies – and the status.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Requests $module
 * @var string $csrf
 * @var array<string, mixed> $r the request with 'author' and decoded 'attachments'
 * @var array{type: string, id: ?int, title: string, url: string}|null $about
 * @var list<array{id: int, name: string, url: string, size: string, image: bool}> $attachments
 * @var list<array{index: int, name: string, size: string, image: bool, media: int}> $files private attachments (3.46)
 * @var list<array{id: int, sender: string, sender_name: string, text: string, links: list<array{label: string, url: string}>, created_at: string}> $messages
 * @var bool $mine the signed-in user wrote it
 * @var array{state: string, last_call: ?string, pickup: ?string, stalled_since: ?string} $claude whether requests reach Claude now (3.18)
 * @var array{cadence: string, day: int, time: string, next_due: ?string}|null $routine the scheduled run that picks requests up
 * @var array{name: string, at: string}|null $reviewed who confirmed or closed it (4.3.3)
 * @var string|null $prompt the sentence that asks Claude for this new request (4.3.3) – null when a scheduled run picks it up or nothing is connected
 */
use Kaleta\Core\Requests;

$moves = Requests::TRANSITIONS[$r['status']] ?? [];
?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url()) ?>">← <?= e(t('All requests')) ?></a></p>
<?php if ($r['status'] === 'new'): // 3.18, 4.3.3: a new request says who picks it up and when ?>
<?= $app->view->render('admin/claude_notice', ['app' => $app, 'claude' => $claude, 'routine' => $routine]) ?>
<?php if ($prompt !== null): ?>
<p class="hlaska"><?= $app->view->render('admin/open_claude', ['id' => (int) $r['id'], 'prompt' => $prompt]) ?></p>
<?php endif ?>
<?php endif ?>
<?php if ($r['state'] === 'review'): // 4.3.3: Claude finished it, a person ends it ?>
<form class="hlaska hlaska-akce" method="post" action="<?= e($module->url('reviewed')) ?>">
	<?= $csrf ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
	<p><?= e(t('Claude finished this request. Read its note below, check and publish the drafts – then confirm the request and it is done.')) ?></p>
	<p class="navigace-radek"><button class="tl" type="submit"><?= e(t('Mark as reviewed')) ?></button></p>
</form>
<?php endif ?>
<?php if ($r['state'] === 'undone'): // 4.3.3: the session that answered it was undone ?>
<form class="hlaska hlaska-akce" method="post" action="<?= e($module->url('again')) ?>">
	<?= $csrf ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
	<p><?= e(t('The changes made for this request were taken back. Claude does not pick it up again by itself – first add a reply below saying what should be different, then send it again.')) ?></p>
	<p class="navigace-radek"><button class="tl" type="submit"><?= e(t('Send to Claude again')) ?></button> <button class="navigace" type="submit" formaction="<?= e($module->url('reviewed')) ?>"><?= e(t('Close the request')) ?></button></p>
</form>
<?php endif ?>
<div class="formular">
<dl class="poptavka">
	<dt><?= e(t('Request')) ?></dt><dd><strong><?= e((string) $r['title']) ?></strong></dd>
	<dt><?= e(t('Author')) ?></dt><dd><?= e((string) $r['author']) ?> · <span class="smltxt"><?= e(format_date((string) $r['created_at'], true)) ?></span></dd>
	<dt><?= e(t('Status')) ?></dt><dd><?= $app->view->render('admin/requests/state', ['state' => (string) $r['state']]) ?><?= $r['done_at'] !== null ? ' <span class="smltxt">' . e(format_date((string) $r['done_at'], true)) . '</span>' : '' ?>
<?php if ($r['state'] === 'done' && $reviewed !== null && $reviewed['name'] !== ''): ?> <span class="smltxt">· <?= e(t('confirmed by %s on %s', $reviewed['name'], format_date($reviewed['at'], true))) ?></span><?php endif ?></dd>
<?php if ($about !== null): ?>
	<dt><?= e(t('It is about')) ?></dt><dd><?= $about['url'] !== '' ? '<a href="' . e($about['url']) . '" target="_blank" rel="noopener">' . e($about['title']) . '</a>' : e($about['title']) ?><?= $about['type'] !== 'url' ? ' <span class="smltxt">(' . e(t(match ($about['type']) { 'page' => 'page', 'news' => 'news item', default => 'collection item' })) . ')</span>' : '' ?></dd>
<?php endif ?>
	<dt><?= e(t('Text')) ?></dt><dd><?= nl2br(e((string) $r['text'])) ?></dd>
<?php if ($files !== []): // 3.46: private and encrypted until Claude places one on the site ?>
	<dt><?= e(t('Attachments')) ?></dt><dd><?php foreach ($files as $f): ?><a href="<?= e($module->url('file', ['id' => (int) $r['id'], 'index' => $f['index']])) ?>"><?= e($f['name']) ?></a> <span class="smltxt">(<?= e($f['size']) ?>)</span><br><?php endforeach ?>
	<span class="napoveda"><?= e(t('Kept private and encrypted – Claude puts a file into Media only when it places it on the site.')) ?></span></dd>
<?php endif ?>
<?php if ($attachments !== []): ?>
	<dt><?= e($files !== [] ? t('In Media') : t('Attachments')) ?></dt><dd><?php foreach ($attachments as $a): ?><a href="<?= e($a['url']) ?>" target="_blank" rel="noopener"><?= e($a['name']) ?></a> <span class="smltxt">(<?= e($a['size']) ?>)</span><br><?php endforeach ?>
	<span class="napoveda"><?= e(t('Saved in Media – Claude places them on the site from there.')) ?></span></dd>
<?php endif ?>
</dl>
<h2><?= e(t('Conversation')) ?></h2>
<?php if ($messages === []): ?>
<p class="smltxt"><?= e(t('No notes yet. Claude writes here what it did and where the drafts are; you can reply below.')) ?></p>
<?php else: ?>
<?php foreach ($messages as $m): ?>
<p><strong><?= e($m['sender'] === 'claude' ? ($m['sender_name'] !== '' ? t('Claude (%s)', $m['sender_name']) : 'Claude') : ($m['sender_name'] !== '' ? $m['sender_name'] : t('Colleague'))) ?></strong> · <span class="smltxt"><?= e(format_date($m['created_at'], true)) ?></span><?= $m['text'] !== '' ? '<br>' . nl2br(e($m['text'])) : '' ?>
<?php if ($m['links'] !== []): ?><br><span class="smltxt"><?= e(t('Drafts:')) ?></span> <?php foreach ($m['links'] as $i => $l): ?><?= $i > 0 ? ' · ' : '' ?><?= $l['url'] !== '' ? '<a href="' . e($l['url']) . '" target="_blank" rel="noopener">' . e($l['label'] !== '' ? $l['label'] : $l['url']) . '</a>' : e($l['label']) ?><?php endforeach ?><?php endif ?></p>
<?php endforeach ?>
<?php endif ?>
<form method="post" action="<?= e($module->url('reply')) ?>" data-unsaved="text" data-keep-text="request-<?= (int) $r['id'] ?>-reply">
	<?= $csrf ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
	<div class="radek"><label for="req-reply"><?= e(t('Reply')) ?></label><div><textarea class="textbox nizky" id="req-reply" name="text" rows="4" maxlength="<?= Requests::MAX_MESSAGE ?>" required></textarea>
		<span class="napoveda"><?= e(t('Claude reads the reply with the request the next time it works on the site.')) ?></span></div></div>
	<p class="tlacitka"><button class="tl" type="submit"><?= e(t('Add the reply')) ?></button></p>
</form>
<?php if ($moves !== [] && $r['state'] !== 'undone'): ?>
<form class="vradku" method="post" action="<?= e($module->url('status')) ?>">
	<?= $csrf ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
	<label for="req-status"><?= e(t('Status')) ?></label> <select id="req-status" name="status" required>
		<option value="" selected disabled><?= e(t('— choose —')) ?></option>
<?php foreach ($moves as $key): ?>
		<option value="<?= e($key) ?>"><?= e(t(Requests::STATUSES[$key])) ?></option>
<?php endforeach ?>
	</select> <button class="navigace" type="submit"><?= e(t('Change the status')) ?></button>
	<span class="napoveda"><?= e(t('Done = the result is reviewed and nothing more is needed. Declined = it will not be done. In progress = Claude takes the request up again.')) ?></span>
</form>
<?php endif ?>
</div>
