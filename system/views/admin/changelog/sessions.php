<?php
/**
 * Claude sessions (2.17): the changes one Claude connection made in a row, each undoable as a whole.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\ChangeLog $module
 * @var string $csrf
 * @var list<array<string, mixed>> $sessions
 * @var array{changed: list<string>, blocked: list<string>, untracked: list<string>}|null $result the last undo: names of what stayed – changed (by a person since), blocked, untracked
 */
?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url()) ?>">← <?= e(t('Change log')) ?></a></p>
<p><?= e(t('Changes one Claude connection makes in a row (with less than %d minutes between them) form a session. Undo puts back everything the session changed – pages, builds and drafts, news, collection items, menus, settings, the look – as it was before. Sessions are kept %d days.', Kaleta\Core\AgentJournal::SESSION_GAP, Kaleta\Core\AgentJournal::JOURNAL_DAYS)) ?></p>
<?php if ($result !== null && array_filter($result) !== []): // 4.3.3: names of the content, never tables and keys
$list = fn (array $names): string => '<ul><li>' . implode('</li><li>', array_map(e(...), array_slice($names, 0, 20))) . '</li>' . (count($names) > 20 ? '<li>' . e(t('and %d more', count($names) - 20)) . '</li>' : '') . '</ul>'; ?>
<div class="hlaska chyba" role="alert">
<?php if ($result['changed'] !== []): ?><p data-undo="changed"><?= e(t('Left as they are, because a person or another session changed them later. Undo again with “Also overwrite later changes” to put them back too:')) ?></p>
<?= $list($result['changed']) ?><?php endif ?>
<?php if ($result['blocked'] !== []): ?><p data-undo="blocked"><?= e(t('Could not be put back, because something newer uses their address or other content depends on them. They stay as they are – check them by hand:')) ?></p>
<?= $list($result['blocked']) ?><?php endif ?>
<?php if ($result['untracked'] !== []): ?><p data-undo="untracked"><?= e(t('Not taken back – check them by hand:')) ?></p>
<?= $list($result['untracked']) ?><?php endif ?>
</div>
<?php endif ?>
<?php if ($sessions === []): // 3.50.1 (UX-l3) ?>
<?= $app->view->render('admin/empty', ['icon' => 'protokol', 'heading' => t('No Claude session yet.'), 'text' => t('When a connected Claude changes something on the site, its changes appear here as a session you can undo.'),
    'action' => [$app->url('admin.php?module=claude_settings'), t('Claude settings')]]) ?>
<?php else: ?>
<div class="tab-obal"><?php /* 3.50.1 (UX-l4): the table scrolls on its own on a phone */ ?>
<table class="vypis">
<thead><tr><th scope="col"><?= e(t('Connection')) ?></th><th scope="col"><?= e(t('When')) ?></th><th scope="col"><?= e(t('Changes')) ?></th><th scope="col"><?= e(t('Tools')) ?></th><th scope="col"></th></tr></thead>
<tbody>
<?php foreach ($sessions as $s): ?>
<tr>
	<td><?= e((string) $s['connection']) ?></td>
	<td><?= e(format_date((string) $s['started_at'], true)) ?> – <?= e(substr((string) $s['last_at'], 11, 5)) ?></td>
	<td><?= (int) $s['rows_changed'] ?><?= (int) $s['rows_untracked'] > 0 ? ' <span class="stitek" title="' . e(t('Changes that undo cannot follow')) . '">+' . (int) $s['rows_untracked'] . '</span>' : '' ?></td>
	<td class="smltxt"><?= e((string) ($s['tools'] ?? '')) ?></td>
	<td class="akce">
<?php if ($s['undone_at'] !== null): ?>
		<span class="smltxt"><?= e(t('Undone %s by %s', format_date((string) $s['undone_at'], true), (string) $s['undone_by'])) ?></span>
<?php endif ?>
<?php if ($s['undone_at'] === null ? (int) $s['rows_changed'] > 0 : (int) $s['rows_left'] > 0): // 4.1.7: what the undo left can be taken with the tick ?>
		<form class="vradku" method="post" action="<?= e($module->url('undo')) ?>" data-potvrdit="<?= e(t('Undo everything this session changed?')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
		<label class="smltxt"><input type="checkbox" name="force" value="1"<?= $s['undone_at'] !== null ? ' required' : '' ?>> <?= e(t('Also overwrite later changes')) ?></label>
		<button class="navigace nebezpecne" type="submit"><?= e(t('Undo the session')) ?></button></form>
<?php endif ?>
	</td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php endif ?>
