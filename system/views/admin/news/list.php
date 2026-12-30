<?php
/**
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\News $module
 * @var string $csrf
 * @var list<array<string, mixed>> $news
 * @var int $total
 * @var int $pageNumber
 * @var int $pageCount
 * @var list<array<string, mixed>> $category
 * @var array{category:int, language:string, search:string, status:string} $filter
 * @var list<string> $siteLanguages  language versions of the site (empty = the site has only one language)
 * @var int $inTrash  number of news items in the trash (within the signed-in user's scope)
 * @var int $toPublish  authors' drafts waiting to be published (seen by editors and administrators)
 * @var array<string, class-string<Kaleta\Admin\Module>> $modules what the person may open (4.6.0, ask_link.php)
 */
$trash = $filter['status'] === 'kos';
?>
<p class="navigace-radek"><a class="tl" href="<?= e($module->url('new')) ?>"><?= e(t('New news item')) ?></a>
<?php if ($app->auth()->hasModule('categories')): ?>
	<a class="navigace" href="<?= e($app->url('admin.php?module=categories')) ?>"><?= e(t('Categories')) ?></a>
<?php endif ?>
<?php if ($app->auth()->hasModule('tags')): ?>
	<a class="navigace" href="<?= e($app->url('admin.php?module=tags')) ?>"><?= e(t('Tags')) ?></a>
<?php endif ?>
	<a class="navigace" href="<?= e($module->url('links')) ?>"><?= e(t('Broken links')) ?></a></p>

<nav class="zalozky" aria-label="<?= e(t('News status')) ?>">
<?php foreach (['' => 'Všechny', 'vydane' => 'Vydané', 'plan' => 'Scheduled', 'koncepty' => 'Drafts'] as $key => $name): ?>
	<a href="<?= e($module->url('', array_filter(['status' => $key, 'search' => $filter['search']]))) ?>"<?= $filter['status'] === $key ? ' class="aktivni" aria-current="true"' : '' ?>><?= e(t($name)) ?> (<?= $counts[$key ?: 'all'] ?>)</a>
<?php endforeach ?>
<?php if ($toPublish > 0 || $filter['status'] === 'ke_vydani'): ?>
	<a href="<?= e($module->url('', array_filter(['status' => 'ke_vydani', 'search' => $filter['search']]))) ?>"<?= $filter['status'] === 'ke_vydani' ? ' class="aktivni" aria-current="true"' : '' ?>><?= e(t('Awaiting publication')) ?> (<?= $toPublish ?>)</a>
<?php endif ?>
<?php if ($inTrash > 0 || $trash): ?>
	<a href="<?= e($module->url('', array_filter(['status' => 'kos', 'search' => $filter['search']]))) ?>"<?= $trash ? ' class="aktivni" aria-current="true"' : '' ?>><?= e(t('Trash')) ?> (<?= $inTrash ?>)</a>
<?php endif ?>
</nav>
<form method="get" action="<?= e($app->url('admin.php')) ?>" class="stred smltxt">
	<input type="hidden" name="module" value="news">
	<input type="hidden" name="status" value="<?= e($filter['status']) ?>">
<?php if (count($category) > 1): ?>
	<label><?= e(t('Category:')) ?>
		<select name="category" data-odeslat-pri-zmene>
			<option value="0"><?= e(t('všechny')) ?></option>
<?php foreach ($category as $k): ?>
			<option value="<?= (int) $k['idt'] ?>"<?= $filter['category'] === (int) $k['idt'] ? ' selected' : '' ?>><?= e($k['nazev']) ?></option>
<?php endforeach ?>
		</select>
	</label>
<?php endif ?>
<?php if ($siteLanguages !== []): ?>
	<label><?= e(t('Language:')) ?>
		<select name="language" data-odeslat-pri-zmene>
			<option value=""><?= e(t('všechny')) ?></option>
<?php foreach ($siteLanguages as $code): ?>
			<option value="<?= e($code) ?>"<?= $filter['language'] === $code ? ' selected' : '' ?>><?= e(\Kaleta\Core\Language::AVAILABLE[$code][0]) ?></option>
<?php endforeach ?>
		</select>
	</label>
<?php endif ?>
	<label><?= e(t('Search:')) ?> <input class="textpole" type="search" name="search" value="<?= e($filter['search']) ?>" size="20"></label>
	<button class="navigace" type="submit"><?= e(t('Filter')) ?></button>
	<?= $filter['search'] !== '' ? '<span data-found>' . e(t('Found: %s', format_count($total))) . '</span>' : '(' . e(t('Total:')) . ' ' . format_count($total) . ')' ?>
</form>
<br>

<?php if ($news === [] && $trash): ?>
<?= $app->view->render('admin/empty', ['icon' => 'clanek', 'heading' => t('The trash is empty.'), 'text' => t('Deleted news items stay here for 30 days, then they are deleted permanently.'), 'action' => [$module->url(), t('Back to news')]]) ?>
<?php elseif ($news === []): ?>
<?php if (array_filter($filter) !== []): ?>
<?= $app->view->render('admin/empty', ['icon' => 'clanek', 'heading' => t('No news item matches the filter.'), 'text' => t('Try another word, category or status.'), 'action' => [$module->url(), t('Clear filter')]]) ?>
<?php else: ?>
<?= $app->view->render('admin/empty', ['icon' => 'clanek', 'heading' => t('There are no news items yet.'), 'text' => t('Until you publish a news item, it stays a draft that nobody sees on the site.'), 'action' => [$module->url('new'), t('Write the first news item')]]) ?>
<?php endif ?>
<?php elseif ($trash): ?>
<p class="smltxt"><?= e(t('News items in the trash are not on the site. A restored news item comes back as a draft; after 30 days it is permanently deleted from the trash.')) ?></p>
<form method="post" id="obnov-jeden" action="<?= e($module->url('restore')) ?>"><?= $csrf ?></form>
<form method="post" action="<?= e($module->url('restore')) ?>">
<?= $csrf ?>
<div class="tab-obal">
<table class="vypis">
<thead>
<tr><th scope="col"><?= e(t('Headline')) ?></th><th scope="col"><?= e(t('Categories')) ?></th><th scope="col"><?= e(t('In trash since')) ?></th><th scope="col"><?= e(t('Actions')) ?></th><th scope="col" class="stred"><?= e(t('Select')) ?></th></tr>
</thead>
<tbody>
<?php foreach ($news as $c): ?>
<tr class="nevydany">
	<td class="vypis-nazev"><bdi><?= mark_words((string) $c['titulek'], $filter['search']) ?></bdi></td>
	<td><?= bdi($c['tema_jm']) ?></td>
	<td class="cislo"><?= e(format_date($c['smazano'], true)) ?></td>
	<td class="akce"><button class="navigace" type="submit" form="obnov-jeden" name="smaz[]" value="<?= (int) $c['idc'] ?>"><?= e(t('Restore')) ?></button></td>
	<td class="stred"><input type="checkbox" name="smaz[]" value="<?= (int) $c['idc'] ?>" aria-label="<?= e(t('Select')) ?>: <?= e($c['titulek']) ?>"></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<p class="media-hromadne">
	<?= e(t('With selected:')) ?>
	<input class="tl" type="submit" value="<?= e(t('Restore')) ?>">
<?php if ($app->auth()->canPublish()): ?>
	<button class="navigace nebezpecne" type="submit" formaction="<?= e($module->url('delete_permanently')) ?>" data-potvrdit="<?= e(t('Delete the selected news items permanently? This cannot be undone.')) ?>" data-needs-selection><?= e(t('Delete permanently')) ?></button>
<?php endif ?>
</p>
</form>
<?php else: $ask = (require dirname(__DIR__) . '/ask_link.php')($app, $modules); // 4.6.0 ?>
<div class="tab-obal">
<table class="vypis vypis-strucny">
<thead>
<tr><th scope="col"><input type="checkbox" data-vybrat-vse="hromadne" aria-label="<?= e(t('Select all')) ?>"></th><th scope="col"><?= e(t('Headline')) ?></th><th scope="col"><?= e(t('Categories')) ?></th><th scope="col" class="vypis-navic"><?= e(t('Author')) ?></th><th scope="col"><?= e(t('Publish date')) ?></th><th scope="col"><?= e(t('Status')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr>
</thead>
<tbody>
<?php foreach ($news as $c):
    $live = $c['visible'] && strtotime($c['datum']) <= time(); ?>
<tr<?= $c['visible'] ? '' : ' class="nevydany"' ?>>
	<td><input type="checkbox" name="oznacene[]" value="<?= (int) $c['idc'] ?>" form="hromadne" aria-label="<?= e(t('Select %s', $c['titulek'])) ?>"></td>
	<td class="vypis-nazev"><a href="<?= e($module->url('edit', ['id' => $c['idc']])) ?>"><bdi><?= mark_words((string) $c['titulek'], $filter['search']) ?></bdi></a><?= $c['valid_until'] ? ' <span class="stitek stitek-koncept" title="' . e(t('Hides itself the day after.')) . '">' . e(t('true until %s', format_date($c['valid_until']))) . '</span>' : '' ?><?= $c['review_by'] ? ' <span class="stitek stitek-koncept" title="' . e(t('Asks for a review on this day.')) . '">' . e(t('review by %s', format_date($c['review_by']))) . '</span>' : '' ?></td>
	<td class="vypis-tema"><?= bdi($c['tema_jm']) ?></td>
	<td class="vypis-navic"><?= bdi($c['autor_jm'] ?: $c['autor_login']) ?></td>
	<td class="cislo vypis-kdy"><?= e(format_date($c['datum'], true)) ?></td>
<?php if (!$c['visible'] && (int) $c['autor_uroven'] === 0 && $app->auth()->canPublish()): // an author's draft: waiting for an editor to publish it ?>
	<td class="vypis-stav"><span class="stitek stitek-ceka" title="<?= e(t('News authors cannot publish – review this news item and publish it.')) ?>"><?= e(t('awaiting publication')) ?></span></td>
<?php else: ?>
	<td class="vypis-stav"><span class="stitek stitek-<?= !$c['visible'] ? 'koncept' : ($live ? 'vydano' : 'plan') ?>"><?= e(t(!$c['visible'] ? 'koncept' : ($live ? 'vydáno' : 'naplánováno'))) ?></span></td>
<?php endif ?>
	<td class="akce"><?php // 4.2: the headline opens the editor, one visible action leads to the site, the rest is under ⋯; 4.6.0: before it Ask Claude ?>
		<?= $ask('news:' . (int) $c['idc'], (string) $c['titulek']) ?>

		<a href="<?= e($app->newsItemUrl((string) $c['seo_link'], (string) $c['jazyk']) . ($live ? '' : '?preview=1')) ?>" target="_blank" rel="noopener"><?= e(t($live ? 'View' : 'Preview')) ?></a>
		<button class="radek-vice" type="button" popovertarget="vice-novinka-<?= (int) $c['idc'] ?>" aria-label="<?= e(t('More actions for %s', $c['titulek'])) ?>">⋯</button>
		<div class="radek-vice-menu" id="vice-novinka-<?= (int) $c['idc'] ?>" popover>
			<?= $ask('news:' . (int) $c['idc'], (string) $c['titulek'], 'zeptat-se') ?>

<?php if ((int) $c['social_open'] > 0): // social post drafts not posted yet (2.13) ?>
			<a href="<?= e($module->url('edit', ['id' => $c['idc']])) ?>#social-posts" title="<?= e(t('Social post drafts waiting to be posted')) ?>"><?= e(t('Social posts')) ?> (<?= (int) $c['social_open'] ?>)</a>
<?php endif ?>
			<form method="post" action="<?= e($module->url('duplicate')) ?>"><?= $csrf ?><input type="hidden" name="idc" value="<?= (int) $c['idc'] ?>"><button type="submit"><?= e(t('Duplicate')) ?></button></form>
<?php if (!$c['visible'] || $app->auth()->canPublish()): // 4.7.0: as in Pages; an author only an item that is not published ?>
			<form method="post" action="<?= e($module->url('delete')) ?>" data-potvrdit="<?= e(t($live ? 'Move the news item to the trash? It disappears from the site; you can restore it for 30 days, as a draft.' : 'Move the news item to the trash? You can restore it for 30 days, as a draft.')) ?>"><?= $csrf ?><input type="hidden" name="smaz[]" value="<?= (int) $c['idc'] ?>"><button class="nebezpecne" type="submit"><?= e(t('Move to trash')) ?></button></form>
<?php endif ?>
		</div></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php
$categories = [];
foreach ($category as $k) {
    $categories[(int) $k['idt']] = $k['nazev'] . ($k['jazyk'] !== '' ? ' (' . strtoupper($k['jazyk']) . ')' : '');
}
?>
<?= $app->view->render('admin/bulk_actions', ['csrf' => $csrf, 'action' => $module->url('bulk'), 'siteLanguages' => [], 'categories' => $categories,
    'actions' => ($app->auth()->canPublish() ? ['vydat' => t('Publish')] : []) + ['koncept' => t('Back to draft'), 'kos' => t('Move to trash')],
    'confirm' => ['kos' => t('Move the selected news items to the trash? They disappear from the site; you can restore them for 30 days, as drafts.')]]) ?>

<?= $app->view->render('admin/paging', ['module' => $module, 'query' => ['category' => $filter['category'] ?: null] + $filter, 'page' => $pageNumber, 'pages' => $pageCount]) ?>
<?php endif ?>
