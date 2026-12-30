<?php
/**
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\ChangeLog $module
 * @var list<array<string, mixed>> $records
 * @var array<int, string> $users
 * @var int $who
 * @var string $by  people | claude | '' (everyone)
 * @var string $whereParts
 * @var string $search
 * @var array<string, list<string>> $modules  name of an area => its codes in the log
 * @var array<int, array<string, mixed>> $twins  idp of a row => the row of Claude's tool folded into it (4.7.0)
 * @var array<int, array{url: string, versions: string, name: string}> $links  idp of a row => its record and versions (4.7.0)
 * @var int $folded
 * @var int $pageNumber
 * @var int $pageCount
 * @var int $total
 */
use Kaleta\Admin\LogNames;
?>
<p><a class="navigace" href="<?= e($module->url('sessions')) ?>"><?= e(t('Claude sessions')) ?></a> – <?= e(t('undo everything one Claude session changed')) ?></p>
<form method="get" action="<?= e($app->url('admin.php')) ?>" class="stred smltxt">
	<input type="hidden" name="module" value="changelog">
	<label><?= e(t('User:')) ?> <select name="user" data-odeslat-pri-zmene><option value="0"><?= e(t('všichni')) ?></option>
<?php foreach ($users as $userId => $displayName): ?>
		<option value="<?= (int) $userId ?>"<?= $who === (int) $userId ? ' selected' : '' ?>><?= e($displayName) ?></option>
<?php endforeach ?>
	</select></label>
	<label><?= e(t('Made by:')) ?> <select name="by" data-odeslat-pri-zmene><option value=""><?= e(t('people and Claude')) ?></option>
		<option value="people"<?= $by === 'people' ? ' selected' : '' ?>><?= e(t('people in the admin')) ?></option>
		<option value="claude"<?= $by === 'claude' ? ' selected' : '' ?>><?= e(t('Claude')) ?></option>
	</select></label>
	<label><?= e(t('Where:')) ?> <select name="area" data-odeslat-pri-zmene><option value=""><?= e(t('everywhere')) ?></option>
<?php foreach ($modules as $name => $codes): ?>
		<option value="<?= e($codes[0]) ?>"<?= in_array($whereParts, $codes, true) ? ' selected' : '' ?>><?= e((string) $name) ?></option>
<?php endforeach ?>
	</select></label>
	<label><?= e(t('Search:')) ?> <input class="textpole" type="search" name="search" value="<?= e($search) ?>" size="18"></label>
	<button class="navigace" type="submit"><?= e(t('Filter')) ?></button>
	<?= $search !== '' ? '<span data-found>' . e(t('Found: %s', format_count($total))) . '</span>' : '(' . e(t('Total:')) . ' ' . format_count($total) . ')' ?>
</form>
<?php if ($folded > 0): // 4.7.0: nothing is left out without a word ?>
<p class="smltxt" data-folded="<?= $folded ?>"><?= e(t('What Claude changed is one row. Its technical entry opens in that row and is not in the count (%s here).', format_count($folded))) ?></p>
<?php endif ?>
<?php if ($records === []): // 3.50.1 (UX-l3): an empty state – nothing matches the filter, or nothing logged yet ?>
<?php $filtered = $who !== 0 || $by !== '' || $whereParts !== '' || $search !== ''; ?>
<?= $app->view->render('admin/empty', ['icon' => 'protokol', 'heading' => $filtered ? t('Nothing matches the filter.') : t('Nothing logged yet.'),
    'text' => $filtered ? t('Change or clear the filter to see more of the log.') : t('Every change in the administration and over the Claude connection will be listed here.'),
    'action' => $filtered ? [$module->url(), t('Show the whole log')] : null]) ?>
<?php else: ?>
<div class="tab-obal">
<table class="vypis vypis-zaznam">
<thead><tr><th scope="col"><?= e(t('When')) ?></th><th scope="col"><?= e(t('Who')) ?></th><th scope="col"><?= e(t('Where')) ?></th><th scope="col"><?= e(t('What')) ?></th><th scope="col"><?= e(t('Detail')) ?></th></tr></thead>
<tbody>
<?php foreach ($records as $z): ?>
<?php $link = $links[(int) $z['idp']] ?? null; $twin = $twins[(int) $z['idp']] ?? null; $why = ($z['duvod'] ?? '') !== '' ? (string) $z['duvod'] : (string) ($twin['duvod'] ?? ''); ?>
<?php $when = $twin !== null && $z['akce'] === \Kaleta\Core\DraftAttribution::ACTION ? $twin['cas'] : $z['cas']; // every later save of the draft within the hour moves the time of this row, but it speaks of the first change; the later ones have rows of their own ?>
<tr<?= $z['akce'] === 'neuspech' ? ' class="nevydany"' : '' ?>>
	<td class="cislo"><?= e(format_date($when, true)) ?></td>
	<td><bdi><?= mark_words($z['jmeno'] !== '' ? (string) $z['jmeno'] : '–', $search) ?></bdi><?php if (($z['via'] ?? '') !== ''): ?> <span class="stitek" title="<?= e(t('Made by Claude through the connection %s', $z['via'])) ?>"><?= e(t('Claude: %s', $z['via'])) ?></span><?php endif ?></td>
	<td><?= e(LogNames::area((string) $z['modul'])) ?></td>
	<td><?= e(LogNames::action((string) $z['modul'], (string) $z['akce'])) ?></td>
	<td class="zaznam-detail">
<?php $detail = mark_words(LogNames::detail((string) $z['modul'], (string) $z['popis']), $search); if ($link !== null && $z['modul'] === 'claude' && ctype_digit((string) $z['popis'])): // a tool of Claude wrote only the number of the record ?>
<?php $detail = '#' . $detail . ($link['name'] !== '' ? ' ' . e($link['name']) : ''); ?>
<?php endif ?>
		<bdi><?= $link !== null ? '<a href="' . e($link['url']) . '">' . $detail . '</a>' : $detail ?></bdi>
<?php if (($link['versions'] ?? '') !== ''): ?>
		<a class="zaznam-verze" href="<?= e($link['versions']) ?>"><?= e(t('Versions')) ?></a>
<?php endif ?>
<?php if ($why !== ''): ?>
		<div class="smltxt"><?= e(t('Why:')) ?> <?= mark_words($why, $search) ?></div>
<?php endif ?>
<?php if ($twin !== null): ?>
		<details class="zaznam-dvojce smltxt"><summary><?= e(t('Technical entry')) ?></summary><?= e(format_date($twin['cas'], true)) ?> · <?= e(LogNames::action('claude', (string) $twin['akce'])) ?> (<code><?= e((string) $twin['akce']) ?></code>)<?= $twin['popis'] !== '' ? ' · <bdi>' . mark_words((string) $twin['popis'], $search) . '</bdi>' : '' ?></details>
<?php endif ?>
	</td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php endif ?>
<?= $app->view->render('admin/paging', ['module' => $module, 'query' => ['user' => $who ?: null, 'by' => $by, 'area' => $whereParts, 'search' => $search], 'page' => $pageNumber, 'pages' => $pageCount]) ?>
<p class="smltxt"><?= e(t('The log is kept for six months.')) ?></p>
