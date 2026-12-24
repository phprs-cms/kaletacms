<?php
/**
 * Collection items.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Collections $module
 * @var string $csrf
 * @var array<string, mixed> $k
 * @var list<array<string, mixed>> $items
 * @var list<string> $languages other languages of the site (a detail template for each one separately)
 * @var list<string> $siteLanguages all languages of the site for the filter (empty = a single language)
 * @var string $language language selected in the filter ('' = all)
 * @var list<array{id: int, parent_id: ?int, name: string, visible: bool}> $categories categories of the collection for the filter (3.18.3)
 * @var int $category category selected in the filter (0 = all; a top-level one includes its subcategories)
 * @var list<array<string, mixed>> $choiceFields the choice fields of the collection – each one is a filter
 * @var array<string, string> $fieldFilter field key => selected option
 * @var bool $filtered some filter is on
 * @var bool $orderFiltered a filter leaves out rows of the order (4.3.1: a language does not – it is an order of its own)
 * @var bool $numberable more than a page of items, some with the same order number, and the person may number them (4.3.2)
 * @var string $search words searched in the name, the address and the fields (3.52, A6)
 * @var int $total items that match the filter, on all pages
 * @var int $pageNumber
 * @var int $pageCount pages of 100 items (Collections::ITEMS_PER_PAGE)
 * @var bool $trash the trash is shown
 * @var bool $noticeBoard an official notice board (2.11): its notices are never deleted
 * @var int $inTrash items in the trash
 * @var bool $mine the Mine tab is open (3.24): the items the signed-in person is responsible for
 * @var int $mineCount items the signed-in person is responsible for, outside the trash
 * @var bool $staffSignatures a people collection with at least one user linked to a record (3.14)
 * @var array<int, array{0: int, 1: int}>|null $downloads  document library (2.11): idp => [downloads in 30 days, total]; null = not a library
 * @var array<int, array{0: int, 1: int}>|null $applicationCounts  a jobs collection (3.34 B): idp => [new applications, all]; null = not shown
 * @var array{id: int, title: string, path: string, url: string, visible: bool, in_menu: ?bool}|null $listingPage the page that lists the collection (3.20, C5); null = none, or no right to pages
 * @var array<string, class-string<Kaleta\Admin\Module>> $modules what the person may open (4.6.0, ask_link.php)
 */
?>
<p class="navigace-radek"><a class="tl" href="<?= e($module->url('item', array_filter(['id' => $k['idk'], 'language' => $language]))) ?>"><?= e(t('Add item')) ?></a>
	<a class="navigace" href="<?= e($module->url('import', ['id' => $k['idk']])) ?>"><?= e(t('Import from CSV or JSON')) ?></a>
<?php if (Kaleta\Builder\Geocoding::fields($k) !== null): /* 4.0.14: positions from the addresses */ ?>
	<a class="navigace" href="<?= e($module->url('positions', ['id' => $k['idk']])) ?>"><?= e(t('Positions from addresses')) ?></a>
<?php endif ?>
	<a class="navigace" href="<?= e($module->url()) ?>"><?= e(t('All collections')) ?></a>
	<a class="navigace" href="<?= e($module->url('categories', ['id' => $k['idk']])) ?>"><?= e(t('Categories')) ?></a>
<?php if ($app->auth()->isAdmin()): ?>
	<a class="navigace" href="<?= e($module->url('edit', ['id' => $k['idk']])) ?>"><?= e(t('Fields and settings')) ?></a>
<?php if ($k['detail']): ?>
	<a class="navigace" href="<?= e($module->url('builder', ['id' => $k['idk']])) ?>"><?= e(t('Detail template')) ?></a>
<?php foreach ($languages as $templateLanguage): /* not $language – that is the filter choice the language filter below shows */ ?>
	<a class="navigace" href="<?= e($module->url('builder', ['id' => $k['idk'], 'language' => $templateLanguage])) ?>"><?= e(t('Detail template (%s)', strtoupper($templateLanguage))) ?></a>
<?php endforeach ?>
<?php endif ?>
<?php endif ?></p>
<?php if ($listingPage !== null && !$trash): /* 3.20 (C5): the hidden page a preset made was unreachable from here – its state, builder, publishing and the menu in one line */ ?>
<div class="vypis-stranka" data-listing-page><?= e(t('Listing page:')) ?> <a href="<?= e($listingPage['url']) ?>" target="_blank" rel="noopener"><?= e($listingPage['path']) ?></a> – <?= e(t($listingPage['visible'] ? 'published' : 'hidden')) ?>
	· <a href="<?= e($app->url('admin.php?module=pages&action=builder&id=' . $listingPage['id'])) ?>"><?= e(t('Edit in the builder')) ?></a>
<?php if (!$listingPage['visible'] && $app->auth()->canPublish()): ?>
	· <form class="vradku" method="post" action="<?= e($module->url('publish_page')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $k['idk'] ?>"><button class="navigace" type="submit"><?= e(t('Publish')) ?></button></form>
<?php endif ?>
<?php if ($app->auth()->isAdmin()): ?>
	· <?= $listingPage['in_menu'] ? '<a href="' . e($app->url('admin.php?module=menu')) . '">' . e(t('In the menu')) . '</a>' : '<a href="' . e($app->url('admin.php?module=menu')) . '">' . e(t('Add to the menu')) . '</a>' ?>
<?php endif ?></div>
<?php endif ?>
<?php if ($staffSignatures ?? false): ?>
<p class="napoveda"><?= e(t('Staff can copy their own signature in My account.')) ?></p>
<?php endif ?>
<?php if ($inTrash > 0 || $trash || $mineCount > 0 || $mine): /* 3.24: Mine – the items I am the responsible person for */ ?>
<nav class="zalozky" aria-label="<?= e(t('Items')) ?>">
	<a href="<?= e($module->url('items', ['id' => $k['idk']])) ?>"<?= $trash || $mine ? '' : ' class="aktivni" aria-current="true"' ?>><?= e(t('Všechny')) ?></a>
<?php if ($mineCount > 0 || $mine): ?>
	<a href="<?= e($module->url('items', ['id' => $k['idk'], 'status' => 'mine'])) ?>"<?= $mine ? ' class="aktivni" aria-current="true"' : '' ?>><?= e(t('Mine')) ?> (<?= $mineCount ?>)</a>
<?php endif ?>
<?php if ($inTrash > 0 || $trash): ?>
	<a href="<?= e($module->url('items', ['id' => $k['idk'], 'status' => 'kos'])) ?>"<?= $trash ? ' class="aktivni" aria-current="true"' : '' ?>><?= e(t('Trash')) ?> (<?= $inTrash ?>)</a>
<?php endif ?>
</nav>
<?php endif ?>
<?php if ($trash): ?>
<?php if ($items === []): ?>
<?= $app->view->render('admin/empty', ['icon' => 'kolekce', 'heading' => t('The trash is empty.'), 'text' => t('Deleted items stay here for 30 days, then they are deleted permanently.'), 'action' => [$module->url('items', ['id' => $k['idk']]), t('Back to items')]]) ?>
<?php else: ?>
<p class="smltxt"><?= e(t('Items in the trash are not on the site. A restored item comes back hidden; after 30 days it is permanently deleted from the trash.')) ?></p>
<div class="tab-obal">
<table class="vypis">
<thead><tr><th scope="col"><?= e(t('Název')) ?></th><th scope="col"><?= e(t('In trash since')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr></thead>
<tbody>
<?php foreach ($items as $p): ?>
<tr class="nevydany">
	<td class="vypis-nazev"><?= e($p['nazev']) ?><?= $p['jazyk'] !== '' ? ' <span class="stitek">' . e(strtoupper($p['jazyk'])) . '</span>' : '' ?></td>
	<td class="cislo"><?= e(format_date((string) $p['smazano'], true)) ?></td>
	<td class="akce">
		<form class="vradku" method="post" action="<?= e($module->url('restore_item')) ?>"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>"><input type="hidden" name="idp" value="<?= (int) $p['idp'] ?>"><button class="navigace" type="submit"><?= e(t('Restore')) ?></button></form> ·
<?php if ($app->auth()->canPublish()): // 3.35 (N107): never undone – an editor or administrator ?>
		<form class="vradku" method="post" action="<?= e($module->url('delete_item_permanently')) ?>" data-potvrdit="<?= e(t('Delete the item permanently? This cannot be undone.')) ?>"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>"><input type="hidden" name="idp" value="<?= (int) $p['idp'] ?>"><button class="navigace nebezpecne" type="submit"><?= e(t('Delete permanently')) ?></button></form>
<?php endif ?>
	</td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?= $app->view->render('admin/paging', ['module' => $module, 'action' => 'items', 'query' => ['id' => (int) $k['idk'], 'status' => 'kos'], 'page' => $pageNumber, 'pages' => $pageCount]) ?>
<?php endif ?>
<?php else: ?>
<form method="get" action="<?= e($app->url('admin.php')) ?>" class="stred smltxt"><input type="hidden" name="module" value="collections"><input type="hidden" name="action" value="items"><input type="hidden" name="id" value="<?= (int) $k['idk'] ?>"><?= $mine ? '<input type="hidden" name="status" value="mine">' : '' ?>
<?= $app->view->render('admin/language_filter', ['siteLanguages' => $siteLanguages, 'language' => $language, 'submitOnChange' => true]) ?>
<?php if ($categories !== []): ?>
	<label><?= e(t('Category:')) ?>
		<select name="category" data-odeslat-pri-zmene>
			<option value=""><?= e(t('všechny')) ?></option>
<?php foreach ($categories as $c): ?>
			<option value="<?= (int) $c['id'] ?>"<?= $category === (int) $c['id'] ? ' selected' : '' ?>><?= ($c['parent_id'] !== null ? '– ' : '') . e($c['name']) ?></option>
<?php endforeach ?>
		</select>
	</label>
<?php endif ?>
<?php foreach ($choiceFields as $f): ?>
	<label><?= e($f['popisek']) ?>:
		<select name="field_<?= e($f['klic']) ?>" data-odeslat-pri-zmene>
			<option value=""><?= e(t('všechny')) ?></option>
<?php foreach ($f['moznosti'] as $option): ?>
			<option value="<?= e($option) ?>"<?= ($fieldFilter[$f['klic']] ?? null) === $option ? ' selected' : '' ?>><?= e($option) ?></option>
<?php endforeach ?>
		</select>
	</label>
<?php endforeach ?>
	<label><?= e(t('Search:')) ?> <input class="textpole" type="search" name="search" value="<?= e($search) ?>" size="24"></label>
	<button class="navigace" type="submit"><?= e(t('Filter')) ?></button>
<?php if ($filtered): ?>
	<span data-found><?= e(t('Found: %s', format_count($total))) ?></span>
	<a href="<?= e($module->url('items', ['id' => $k['idk']])) ?>"><?= e(t('Clear filter')) ?></a>
<?php endif ?>
</form>
<?php if ($items === [] && !$filtered): ?>
<?= $app->view->render('admin/empty', ['icon' => 'kolekce', 'heading' => t('The collection is empty.'),
    // 3.20 (C5): with a listing page the advice is to fill and publish that page, not to build a second list
    'text' => $listingPage !== null ? t('Add the first item – the page %s lists the items; publish it when they are ready.', $listingPage['path']) : t('Add the first item – then put it on the site with the Collection list element in the builder.'),
    'action' => [$module->url('item', array_filter(['id' => $k['idk'], 'language' => $language])), t('Add item')]]) ?>
<?php elseif ($items === []): ?>
<?= $app->view->render('admin/empty', ['icon' => 'kolekce', 'heading' => t('Nothing matches the filter.'), 'text' => t('Try another word or clear the filter.'), 'action' => [$module->url('items', ['id' => $k['idk']]), t('Clear filter')]]) ?>
<?php else:
    // the address of this list with its filter – for the paging and for the way back after Save order
    $listQuery = array_filter(['id' => (int) $k['idk'], 'status' => $mine ? 'mine' : null, 'language' => $language, 'category' => $category ?: null, 'search' => $search]
        + array_combine(array_map(fn (string $key): string => 'field_' . $key, array_keys($fieldFilter)), array_values($fieldFilter)), static fn (mixed $v): bool => $v !== null && $v !== '');
    $mayPublish = $app->auth()->canPublish(); // 3.35 (N107): a role that does not publish moves hidden items only
    $orderFields = 0;
    $ask = (require dirname(__DIR__) . '/ask_link.php')($app, $modules); // 4.6.0
    ?>
<div class="tab-obal">
<table class="vypis vypis-strucny">
<thead><tr><th scope="col"><input type="checkbox" data-vybrat-vse="hromadne" aria-label="<?= e(t('Select all')) ?>"></th><th scope="col"><?= e(t('Název')) ?></th><th scope="col"><?= e(t('Order')) ?></th><?php if ($downloads !== null): ?><th scope="col" title="<?= e(t('Downloads of the stable address /…/latest: the last 30 days / total. Bots are not counted.')) ?>"><?= e(t('Downloads (30 days / total)')) ?></th><?php endif ?><?php if ($applicationCounts !== null): ?><th scope="col"><?= e(t('Applications (new / all)')) ?></th><?php endif ?><th scope="col"><?= e(t('Status')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr></thead>
<tbody>
<?php foreach ($items as $p):
    $itemUrl = $k['detail'] && $p['zobrazit'] ? $app->url(($p['jazyk'] !== '' ? $p['jazyk'] . '/' : '') . $k['seo_link'] . '/' . $p['seo_link']) : null; ?>
<tr<?= $p['zobrazit'] ? '' : ' class="nevydany"' ?> data-reorder-group="<?= e($p['jazyk']) ?>">
	<td><input type="checkbox" name="oznacene[]" value="<?= (int) $p['idp'] ?>" form="hromadne" aria-label="<?= e(t('Select %s', $p['nazev'])) ?>"></td>
	<td class="vypis-nazev"><a href="<?= e($module->url('item', ['id' => $k['idk'], 'item' => $p['idp']])) ?>"><?= mark_words((string) $p['nazev'], $search) ?></a><?= $p['jazyk'] !== '' ? ' <span class="stitek">' . e(strtoupper($p['jazyk'])) . '</span>' : '' ?><?= $p['valid_until'] ? ' <span class="stitek stitek-koncept" title="' . e(t('Hides itself the day after.')) . '">' . e(t('true until %s', format_date($p['valid_until']))) . '</span>' : '' ?><?= $p['review_by'] ? ' <span class="stitek stitek-koncept" title="' . e(t('Asks for a review on this day.')) . '">' . e(t('review by %s', format_date($p['review_by']))) . '</span>' : '' ?></td>
	<td class="vypis-poradi"><?php if ($mayPublish || Kaleta\Admin\Modules\Collections::isDraft($p)): $orderFields++; ?><input class="textpole cislo-poradi" type="number" name="poradi[<?= (int) $p['idp'] ?>]" value="<?= (int) $p['poradi'] ?>" min="-9999" max="9999" form="poradi-polozek" aria-label="<?= e(t('Order of %s', $p['nazev'])) ?>"><?php else: ?><?= (int) $p['poradi'] ?><?php endif ?></td>
<?php if ($downloads !== null): ?>
	<td class="cislo stazeni"><?= (int) ($downloads[(int) $p['idp']][0] ?? 0) ?> / <?= (int) ($downloads[(int) $p['idp']][1] ?? 0) ?></td>
<?php endif ?>
<?php if ($applicationCounts !== null): $jobCounts = $applicationCounts[(int) $p['idp']] ?? [0, 0]; ?>
	<td class="cislo" data-job-applications="<?= (int) $p['idp'] ?>"><?= $jobCounts[1] > 0 ? '<a href="' . e($app->url('admin.php?module=applications&status=&job=' . (int) $p['idp'])) . '">' . format_count($jobCounts[0]) . ' / ' . format_count($jobCounts[1]) . '</a>' : '0' ?></td>
<?php endif ?>
	<td class="vypis-stav"><span class="stitek stitek-<?= $p['zobrazit'] ? 'vydano' : 'koncept' ?>"><?= e(t($p['zobrazit'] ? 'zveřejněná' : 'skrytá')) ?></span></td>
	<td class="akce"><?php // 4.2: one visible action, the rest under ⋯; 4.6.0: before it Ask Claude ?>
		<?= $ask('item:' . (int) $p['idp'], (string) $p['nazev']) ?>

<?php if ($itemUrl !== null): ?>
		<a href="<?= e($itemUrl) ?>" target="_blank" rel="noopener"><?= e(t('View')) ?></a>
<?php endif ?>
		<button class="radek-vice" type="button" popovertarget="vice-polozka-<?= (int) $p['idp'] ?>" aria-label="<?= e(t('More actions for %s', $p['nazev'])) ?>">⋯</button>
		<div class="radek-vice-menu" id="vice-polozka-<?= (int) $p['idp'] ?>" popover>
			<?= $ask('item:' . (int) $p['idp'], (string) $p['nazev'], 'zeptat-se') ?>

<?php if ($downloads !== null && $itemUrl !== null): ?>
			<a href="<?= e($itemUrl . '/latest') ?>" title="<?= e(t('The stable address of the current file – it stays the same when a new version replaces the file.')) ?>"><?= e(t('Download')) ?></a>
<?php endif ?>
			<form method="post" action="<?= e($module->url('duplicate_item')) ?>"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>"><input type="hidden" name="idp" value="<?= (int) $p['idp'] ?>"><button type="submit"><?= e(t('Duplicate')) ?></button></form>
<?php if (!empty($noticeBoard)): ?>
			<span class="napoveda" title="<?= e(t('Notices stay in the archive – change the takedown date instead.')) ?>"><?= e(t('kept in the archive')) ?></span>
<?php else: ?>
			<form method="post" action="<?= e($module->url('delete_item')) ?>" data-potvrdit="<?= e(t('Move the item to the trash? It disappears from the site; you can restore it for 30 days.')) ?>"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>"><input type="hidden" name="idp" value="<?= (int) $p['idp'] ?>"><button class="nebezpecne" type="submit"><?= e(t('Move to trash')) ?></button></form>
<?php endif ?>
		</div></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php if ($orderFields > 0): /* 4.0.1: the fields of the Order column carry form="poradi-polozek", so the rows keep their own small forms; 4.3: data-reorder – handles for dragging (image/admin.js), whole = every item is on this page, or every item of the language chosen (4.3.1) */ ?>
<form id="poradi-polozek" class="hromadne" method="post" action="<?= e($module->url('save_order', $listQuery + ($pageNumber > 1 ? ['page' => $pageNumber] : []))) ?>" data-unsaved data-reorder="<?= $orderFiltered ? 'filtered' : ($pageCount > 1 ? 'paged' : 'whole') ?>"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>">
	<button class="navigace" type="submit"><?= e(t('Save order')) ?></button> <span class="napoveda"><?= e(t('Smaller number = earlier in the list.')) ?></span><?php if ($numberable): ?> <button class="navigace" type="submit" form="ocislovat"><?= e(t('Number the items in this order')) ?></button><?php endif ?></form>
<?php if ($numberable): /* 4.3.2: a form of its own – typed numbers that are not saved yet are asked about */ ?>
<form id="ocislovat" method="post" action="<?= e($module->url('number_items', $listQuery + ($pageNumber > 1 ? ['page' => $pageNumber] : []))) ?>" data-potvrdit="<?= e(t('All items get their own number: 10, 20, 30… The order on the site stays as it is. A new item then goes to the end of the list, no longer to its place by name.')) ?>"><?= $csrf ?><input type="hidden" name="idk" value="<?= (int) $k['idk'] ?>"></form>
<?php endif ?>
<?php endif ?>
<?= $app->view->render('admin/paging', ['module' => $module, 'action' => 'items', 'page' => $pageNumber, 'pages' => $pageCount, 'query' => $listQuery]) ?>
<?= $app->view->render('admin/bulk_actions', ['csrf' => $csrf, 'action' => $module->url('bulk_items'), 'siteLanguages' => $siteLanguages, 'hidden' => ['idk' => (string) (int) $k['idk']],
    // 3.35 (N107): a role that does not publish only hides and trashes its hidden items
    'actions' => ($app->auth()->canPublish() ? ['zobrazit' => t('Publish')] : []) + ['skryt' => t('Hide')] + (empty($noticeBoard) ? ['kos' => t('Move to trash')] : [])]) ?>
<?php endif ?>
<?php endif ?>
