<?php
/**
 * Positions of collection items from their addresses (4.0.14, Admin\PositionActions, Builder\Geocoding): the counts, the
 * notice of what leaves the server, the run (while it runs, the form submits itself – data-auto-odeslat in image/admin.js,
 * each submission is one batch) and the review table, where a typed position is saved as checked by hand.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Collections $module
 * @var string $csrf
 * @var array<string, mixed> $k
 * @var array{address: string, location: string}|null $fields
 * @var list<array{id: int, name: string, language: string, address: string, location: string, accuracy: string}> $rows at most 500
 * @var int $total items with an address
 * @var array{missing: int, left: int, send: int, requests: int, not_found: list<array{id: int, name: string, address: string}>, not_found_count: int} $plan
 * @var array{found: int, approximate: list<array<string, mixed>>, not_found: list<array<string, mixed>>, left: int, requests: int, stopped: ?string, field: string}|null $result the batch that just ran
 * @var string|null $refusal why this person may not run the search (English, shown through t())
 * @var bool $running the page submits itself for the next batch
 * @var bool $canSave the person may save positions (Auth::canPublish) – without it the table is read-only
 * @var string $clearing what a cleared position does: stays (empty, checked) | later (looked up again; the first run adds the
 *      accuracy field) | never (looked up again – 30 fields or the key location_accuracy taken, no accuracy is stored)
 */
$labels = Kaleta\Builder\Geocoding::ACCURACY_LABELS;
$located = $total - $plan['missing'];
?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url('items', ['id' => $k['idk']])) ?>"><?= e(t('Show items')) ?></a></p>
<?php if ($fields === null): ?>
<?= $app->view->render('admin/empty', ['icon' => 'kolekce', 'heading' => t('No positions to find here'), 'text' => t(Kaleta\Builder\Geocoding::NO_FIELDS)]) ?>
<?php elseif ($total === 0): ?>
<?= $app->view->render('admin/empty', ['icon' => 'kolekce', 'heading' => t('No item has an address yet'), 'text' => t('Positions are found from the addresses of items. Add items with an address first, or import them from CSV or JSON.'), 'action' => [$module->url('import', ['id' => $k['idk']]), t('Import from CSV or JSON')]]) ?>
<?php else: ?>
<div class="dlazdice">
	<div class="dlazdice-polozka"><strong><?= (int) $located ?></strong><span><?= e(t('With a position')) ?></span></div>
	<div class="dlazdice-polozka"><strong><?= (int) $plan['left'] ?></strong><span><?= e(t('To look up')) ?></span></div>
	<div class="dlazdice-polozka"><strong><?= (int) $plan['not_found_count'] ?></strong><span><?= e(t('Not found on the map')) ?></span></div>
</div>
<?php if ($result !== null && $result['stopped'] !== null): ?>
<p class="hlaska hlaska-chyba" role="alert" id="pozice-zastaveno"><?= e(t($result['stopped'])) ?></p>
<?php endif ?>
<?php if ($result !== null && $result['field'] === 'added'): ?>
<p class="hlaska"><?= e(t('The collection has a new field Location accuracy: exact address, street, town only, or checked by hand.')) ?></p>
<?php elseif ($result !== null && $result['field'] === 'full'): ?>
<p class="hlaska hlaska-varovani"><?= e(t('The collection already has 30 fields, so the accuracy of the positions is not stored – check the positions in the table below.')) ?></p>
<?php elseif ($result !== null && $result['field'] === 'taken'): ?>
<p class="hlaska hlaska-varovani"><?= e(t('The collection has a field with the key location_accuracy that is not a choice, so the accuracy of the positions is not stored – check the positions in the table below.')) ?></p>
<?php endif ?>
<?php if ($running): ?>
<p class="hlaska" role="status"><?= e(t('Finding positions – items left: %s of %s. Keep this page open, it continues by itself.', (int) $plan['left'], (int) $total)) ?></p>
<progress class="prenos-prubeh" max="<?= max(1, (int) $total) ?>" value="<?= (int) ($total - $plan['left']) ?>"></progress>
<form method="post" action="<?= e($module->url('positions_run')) ?>" data-auto-odeslat="400"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>">
	<p><button class="tl" type="submit"><?= e(t('Continue')) ?></button></p></form>
<?php elseif ($plan['left'] > 0 && $refusal !== null): ?>
<p class="hlaska hlaska-varovani" id="pozice-odmitnuto"><strong><?= e(t($refusal)) ?></strong></p>
<?php elseif ($plan['left'] > 0): ?>
<div class="hlaska hlaska-varovani" id="pozice-upozorneni">
<?php if ($plan['send'] > 0): ?>
	<p><?= e(t('Addresses of items to send from this server to OpenStreetMap Nominatim (OpenStreetMap Foundation): %d – with this site\'s address as the referrer, one per second, about %d minutes. Use it for addresses of businesses, never of private persons. No visitor data is sent.', (int) $plan['send'], max(1, (int) ceil($plan['requests'] * 2.2 / 60)))) ?>
<?php if ($app->settings()->get('company_country') !== ''): ?> <?= e(t('Only addresses in the company\'s country (%s) are searched.', strtoupper($app->settings()->get('company_country')))) ?><?php endif ?></p>
<?php else: ?>
	<p><?= e(t('Positions already found on this server and not filled in yet: %d. Nothing is sent.', (int) $plan['left'])) ?></p>
<?php endif ?>
	<form method="post" action="<?= e($module->url('positions_run')) ?>"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>">
		<p><button class="tl" type="submit"><?= e(t('Find positions')) ?></button></p></form>
</div>
<?php elseif ($result !== null): ?>
<p class="hlaska hlaska-ok" id="pozice-hotovo"><?= e(t('The search is finished. Check the positions marked Town only or Street, and the items not found.')) ?></p>
<?php endif ?>
<?php if ($canSave): ?>
<form method="post" action="<?= e($module->url('positions_save')) ?>"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>">
<?php endif ?>
<div class="tab-obal">
<table class="vypis">
<thead><tr><th scope="col"><?= e(t('Name')) ?></th><th scope="col"><?= e(t('Address')) ?></th><th scope="col"><?= e(t('Position')) ?></th><th scope="col"><?= e(t('Location accuracy')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr></thead>
<tbody>
<?php foreach ($rows as $r): [$lat, $lng] = array_map('trim', explode(',', $r['location'] . ',')); ?>
<tr<?= $r['location'] === '' ? ' class="nevydany"' : '' ?>>
	<td class="vypis-nazev"><a href="<?= e($module->url('item', ['id' => $k['idk'], 'item' => $r['id']])) ?>"><?= e($r['name']) ?></a><?= $r['language'] !== '' ? ' <span class="stitek">' . e(strtoupper($r['language'])) . '</span>' : '' ?></td>
	<td><?= e($r['address']) ?></td>
<?php if ($canSave): ?>
	<td><input class="textpole" name="poloha[<?= (int) $r['id'] ?>]" value="<?= e($r['location']) ?>" maxlength="40" placeholder="50.0875, 14.4214" inputmode="decimal" aria-label="<?= e(t('Position of %s', $r['name'])) ?>"></td>
<?php else: ?>
	<td><?= e($r['location']) ?></td>
<?php endif ?>
	<td><?= $r['location'] === '' ? '<span class="stitek stitek-koncept">' . e(t('No position')) . '</span>' : ($r['accuracy'] !== '' ? '<span class="stitek' . (in_array($r['accuracy'], ['town', 'street'], true) ? ' stitek-koncept' : '') . '">' . e(t($labels[$r['accuracy']] ?? $r['accuracy'])) . '</span>' : '') ?></td>
	<td class="akce"><?php if ($r['location'] !== ''): ?><a href="<?= e('https://www.openstreetmap.org/?mlat=' . rawurlencode($lat) . '&mlon=' . rawurlencode($lng) . '#map=18/' . rawurlencode($lat) . '/' . rawurlencode($lng)) ?>" target="_blank" rel="noopener"><?= e(t('Check on map')) ?></a><?php endif ?></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php if ($total > count($rows)): ?><p class="napoveda"><?= e(t('The first %d of %d items with an address are shown.', count($rows), $total)) ?></p><?php endif ?>
<p class="napoveda"><?= e(t('Positions found by OpenStreetMap Nominatim:')) ?> <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap contributors</a>, ODbL.</p>
<?php if ($canSave): ?>
<input type="hidden" name="puvodni" value="<?= e((string) json_encode(array_column($rows, 'location', 'id'), JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE)) ?>">
<p><button class="tl" type="submit"><?= e(t('Save positions')) ?></button> <span class="napoveda"><?= e(match ($clearing) {
	'stays' => t('A position you change here is marked checked by hand; a position you clear stays empty.'),
	'later' => t('A position you change here is saved as you type it; a position you clear is looked up again by the next search.'),
	default => t('A position you change here is saved as you type it; a position you clear is looked up again by the next search – to keep it empty, remove the item\'s address.'),
}) ?></span></p>
</form>
<?php endif ?>
<?php endif ?>
