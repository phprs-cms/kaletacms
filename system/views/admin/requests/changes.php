<?php
/**
 * What Claude changed for a request (4.4.0, Admin\RequestChanges), under its last note: what is on the website already, and the
 * drafts with a tick. Without JavaScript the ticked drafts are published the same way; the button then does not count them.
 * Without any change only a sentence about an old record is printed, or nothing.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Requests $module
 * @var string $csrf
 * @var array<string, mixed> $r the request
 * @var array{scope: 'request'|'session'|'none', public: list<array<string, mixed>>, drafts: list<array<string, mixed>>, note: list<string>, sessions: list<int>} $changes
 * @var array{frames: array<string, array{title: string, draft: string, now: string, edit: string}>, chosen: string, view: 'draft'|'now', look: bool}|null $preview
 * @var array{sessions: string, question: string, shown: string}|null $undo sessions '' = everything stays
 */
$id = (int) $r['id'];
if ($changes['public'] === [] && $changes['drafts'] === []) {
    foreach (array_slice($changes['note'], $changes['scope'] === 'none' ? 1 : 2) as $note) { // without a list its two general sentences have nothing to say
        echo '<p class="smltxt" data-changes-note>' . e($note) . '</p>';
    }

    return;
}
// who reviews what this person may not publish: by the section of the four kinds, an administrator for the rest
$sections = ['page' => 'Pages', 'news' => 'News', 'item' => 'Collections', 'hours' => 'Business details'];
$reviewer = fn (array $row): string => isset($sections[$row['kind']]) ? t('An editor or administrator with access to %s reviews it.', t($sections[$row['kind']])) : t('An administrator reviews it.');
$does = fn (array $row): string => match ($row['does']) {
    'live' => t('Goes on the website.'),
    'hidden' => $row['fingerprint'] !== null ? t('The layout is published, the page itself stays hidden.') : t('The page is hidden – show it on the site in its settings.'),
    'scheduled' => $row['kind'] === 'item' && $row['fingerprint'] !== null ? t('Appears by itself on %s. Publishing it here shows it at once.', format_date($row['at'], true))
        : ($row['waits'] ? t('Scheduled for %s.', format_date($row['at'], true)) : t('Appears by itself on %s.', format_date($row['at'], true))),
    'elsewhere' => t('Published on its own screen.'),
    default => '',
};
$values = function (array $row): string { // a short value stays on one line, texts have a line each
    if ($row['before'] === '' && $row['after'] === '') {
        return '';
    }
    $long = mb_strlen($row['before'] . $row['after']) > 70 || str_contains($row['before'] . $row['after'], "\n");

    return '<p class="zmena-hodnoty' . ($long ? ' zmena-dlouha' : '') . '">'
        . ($row['before'] !== '' ? '<del><span class="navod-skryte">' . e(t('Before:')) . ' </span>' . nl2br(e($row['before'])) . '</del> ' : '')
        . ($row['after'] !== '' ? '<ins><span class="navod-skryte">' . e(t('After:')) . ' </span>' . nl2br(e($row['after'])) . '</ins>' : '') . '</p>';
};
$type = fn (array $row): string => $row['name'] !== '' && $row['type'] !== '' ? ' <span class="smltxt">' . e($row['type']) . '</span>' : '';
$ticks = array_filter($changes['drafts'], fn (array $row): bool => $row['may_publish']);
$takesBack = $undo !== null && $undo['sessions'] !== '';
?>
<section class="zmeny" aria-labelledby="request-changes" data-changes>
<h2 id="request-changes"><?= e($changes['scope'] === 'request' ? t('Changes') : t('Changes from this Claude session')) ?></h2>
<div class="zmeny-karta">
<?php if ($changes['public'] !== []): ?>
<h3><?= e(t('On the website already')) ?></h3>
<ul>
<?php foreach ($changes['public'] as $row): ?>
	<li class="zmena" data-change="public"><div class="zmena-telo">
		<p class="zmena-nazev"><strong><?= e($row['name'] ?: $row['title']) ?></strong><?= $type($row) ?><?php $what = match ($row['what']) { 'deleted' => t('deleted'), 'trashed' => t('in the trash'), 'address' => t('new address'), 'created' => t('new'), default => '' }; ?><?= $what !== '' ? ' <span class="smltxt">· ' . e($what) . '</span>' : '' ?></p>
		<?= $values($row) ?>
		<p class="zmena-info"><?= $row['since'] ? e(t('Somebody has edited it since.')) . ' ' : '' ?><?php if ($row['live'] !== null): ?><a href="<?= e($row['live']) ?>" target="_blank" rel="noopener"><?= e(t('Open on the website')) ?></a><?= $row['edit'] !== '' ? ' · ' : '' ?><?php endif ?>
<?php if ($row['edit'] !== ''): ?><a href="<?= e($app->url($row['edit'])) ?>"><?= e($row['what'] === 'trashed' ? t('Restore from the trash') : t('Edit')) ?></a><?php elseif (!$row['may_open']): ?><span data-change-review><?= e($reviewer($row)) ?></span><?php endif ?></p>
	</div></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($changes['drafts'] !== []): ?>
<form method="post" action="<?= e($module->url('publish')) ?>" data-publish-changes>
<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
<h3><?= e(t('Drafts')) ?></h3>
<ul>
<?php foreach ($changes['drafts'] as $n => $row): $key = $row['kind'] . '-' . $row['id']; $frame = $preview['frames'][$key] ?? null;
    $now = $row['kind'] === 'item' && $row['does'] === 'scheduled' && $row['may_publish']; // publishing would drop its date, so nobody does it by accident ?>
	<li class="zmena<?= $frame !== null ? ' zmena-s-nahledem' : '' ?>"<?= $frame !== null && $key === $preview['chosen'] ? ' data-chosen' : '' ?>>
<?php if ($row['may_publish']): ?>
		<label class="zmena-volba"><input type="checkbox" name="items[]" value="<?= e($row['kind'] . ':' . $row['id'] . ':' . $row['fingerprint'] . $row['state']) ?>"<?= $now ? '' : ' checked' ?>><span class="navod-skryte"><?= e(t('Publish: %s', $row['title'])) ?></span></label>
<?php else: ?>
		<span class="zmena-volba" aria-hidden="true"></span>
<?php endif ?>
		<div class="zmena-telo">
<?php if ($frame !== null): ?>
			<p class="zmena-nazev"><a href="<?= e($module->url('detail', ['id' => $id, 'change' => $key])) ?>#request-preview" data-change-frame data-title="<?= e($frame['title']) ?>" data-draft="<?= e($frame['draft']) ?>" data-now="<?= e($frame['now']) ?>" data-edit="<?= e($app->url($frame['edit'])) ?>"<?= $key === $preview['chosen'] ? ' aria-current="true"' : '' ?>><strong><?= e($row['name'] ?: $row['title']) ?></strong><span class="navod-skryte"> – <?= e(t('show the preview')) ?></span></a><?= $type($row) ?></p>
<?php else: ?>
			<p class="zmena-nazev"><strong><?= e($row['name'] ?: $row['title']) ?></strong><?= $type($row) ?></p>
<?php endif ?>
			<?= $values($row) ?>
			<p class="zmena-info"><span data-does="<?= e($now ? 'scheduled-now' : $row['does']) ?>"><?= e($does($row)) ?></span><?= $row['shows'] !== [] ? ' ' . e(t('It also shows the hidden category: %s.', implode(', ', $row['shows']))) : '' ?><?= $row['older'] ? ' ' . e(t('It already held unpublished changes before this request – they go out with it.')) : '' ?><?= $row['since'] ? ' ' . e(t('Somebody has edited it since.')) : '' ?>
<?php if (!$row['may_publish']): ?><?php if ($row['edit'] !== ''): ?> <a href="<?= e($app->url($row['edit'])) ?>"><?= e(t('Open')) ?></a><?php endif ?><?php endif ?>
<?php if ($row['waits'] && (!$row['may_open'] || ($row['fingerprint'] !== null && !$row['may_publish']))): // it waits for somebody else ?> <span data-change-review><?= e($reviewer($row)) ?></span><?php endif ?></p>
		</div>
	</li>
<?php endforeach ?>
</ul>
<?php if ($ticks !== [] || $takesBack): ?>
<p class="zmeny-tlacitka">
<?php if ($ticks !== []): ?><button class="tl" type="submit" data-publish-button data-one="<?= e(t('Publish 1 change')) ?>" data-many="<?= e(t('Publish %d changes')) ?>"><?= e(t('Publish the ticked changes')) ?></button><?php endif ?>
<?php if ($takesBack): ?> <button class="navigace" type="submit" form="request-undo"><?= e(t('Take back')) ?></button><?php endif ?>
</p>
<?php endif ?>
</form>
<?php elseif ($takesBack): ?>
<p class="zmeny-tlacitka"><button class="navigace" type="submit" form="request-undo"><?= e(t('Take back')) ?></button></p>
<?php endif ?>
</div>
<p class="smltxt"><?= e(implode(' ', $changes['note'])) ?></p>
<?php if ($undo !== null && !$takesBack): ?>
<p class="smltxt" data-undo-none><?= e(t('Everything here was published or edited since, so there is nothing left to take back. What a page said before is in its versions.')) ?></p>
<?php endif ?>
<?php if ($takesBack): // outside the form of the list – a form may not stand in a form ?>
<form id="request-undo" method="post" action="<?= e($module->url('undo')) ?>" data-potvrdit="<?= e($undo['question']) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="sessions" value="<?= e($undo['sessions']) ?>"><input type="hidden" name="shown" value="<?= e($undo['shown']) ?>"></form>
<?php endif ?>
</section>
