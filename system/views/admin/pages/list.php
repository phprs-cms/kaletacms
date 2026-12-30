<?php
/**
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Pages $module
 * @var string $csrf
 * @var list<array<string, mixed>> $pages
 * @var bool $trash     the trash is shown
 * @var string $status  the status tab (3.20, C1): '' = all, mine, published, hidden, draft (unpublished changes), layout (3.33: layout not rebuilt), sample (4.7.0), kos (trash)
 * @var array<string, int> $counts  pages per tab, '' = all pages outside the trash
 * @var array<int, string> $editors  names of the people who edited last, by user id (3.20, C11)
 * @var string $search
 * @var int $inTrash    number of pages in the trash
 * @var array<int, int> $comments  unresolved comments from shared previews per page id (2.15)
 * @var array<int, array{by: string, at: string}> $drafts  who made each draft and when (3.24, N-U6, Core\DraftAttribution)
 * @var array<int, true> $waiting  imported pages whose build is still the imported text (3.33, Core\ImportLayout)
 * @var array<string, class-string<Kaleta\Admin\Module>> $modules what the person may open (4.6.0, ask_link.php)
 */
$home = $app->settings()->int('home_page');
$defaultLanguage = \Kaleta\Core\Language::defaults($app->settings());
$languageName = fn (string $code): string => \Kaleta\Core\Language::AVAILABLE[$code === '' ? $defaultLanguage : $code][0] ?? $code;
$url = fn (array $s): string => ($s['jazyk'] !== '' ? $s['jazyk'] . '/' : '') . ((int) $s['ids'] === $home ? '' : $s['seo_link']);
?>
<div class="navigace-radek"><a class="tl" href="<?= e($module->url('new')) ?>"><?= e(t('New page')) ?></a>
	<form class="vradku" method="post" action="<?= e($module->url('import')) ?>" enctype="multipart/form-data"><?= $csrf ?>
		<label class="navigace"><?= e(t('Import page (JSON)')) ?> <input type="file" name="soubor" accept="application/json,.json" data-odeslat-pri-zmene></label></form>
<?php if ($siteLanguages !== []): ?>
	<a class="navigace" href="<?= e($module->url('translations')) ?>"><?= e(t('Translations')) ?></a>
<?php endif ?></div>
<?php
// status tabs (3.20, C1) like the News list: a tab only when it has rows or is open – "Všechny" (All) on its own makes no sense
// 3.24: Mine – the pages the signed-in person is responsible for
$tabs = array_filter(['mine' => 'Mine'] + ['published' => 'Published', 'hidden' => 'Hidden', 'draft' => 'Unpublished changes', 'layout' => 'Layout not rebuilt' /* 3.33 */, 'sample' => 'Sample texts' /* 4.7.0 */, 'kos' => 'Trash'], fn (string $key): bool => ($counts[$key] ?? 0) > 0 || $status === $key, ARRAY_FILTER_USE_KEY);
if ($tabs !== []): ?>
<nav class="zalozky" aria-label="<?= e(t('Pages')) ?>">
<?php foreach (['' => 'Všechny'] + $tabs as $key => $name): ?>
	<a href="<?= e($module->url('', array_filter(['status' => $key, 'search' => $search]))) ?>"<?= $status === $key ? ' class="aktivni" aria-current="true"' : '' ?>><?= e(t($name)) ?> (<?= (int) ($counts[$key] ?? 0) ?>)</a>
<?php endforeach ?>
</nav>
<?php endif ?>
<?php if ($status === 'sample' && $pages !== []): // on a phone the rows have "Change the texts" everywhere ?>
<p class="smltxt jen-pocitac"><?= e(t('“Change the texts” lists the sample texts of a page at the top, with links to their fields. Write your own in their place or delete them, then publish. A page without this link has “Edit text”.')) ?></p>
<?php endif ?>
<?php if (!$trash && ($pages !== [] || $search !== '' || $language !== '' || $status !== '')): ?>
<form method="get" action="<?= e($app->url('admin.php')) ?>" class="stred smltxt">
	<input type="hidden" name="module" value="pages">
<?php if ($status !== ''): ?>
	<input type="hidden" name="status" value="<?= e($status) ?>">
<?php endif ?>
<?= $app->view->render('admin/language_filter', ['siteLanguages' => $siteLanguages, 'language' => $language, 'submitOnChange' => true]) ?>
	<label><?= e(t('Search:')) ?> <input class="textpole" type="search" name="search" value="<?= e($search) ?>" size="20"></label>
	<button class="navigace" type="submit"><?= e(t('Filter')) ?></button>
<?php if ($search !== ''): /* 3.52 (A8): the name, address, SEO title or text matched */ ?>
	<span data-found><?= e(t('Found: %s', format_count(count($pages)))) ?></span> <a href="<?= e($module->url('', array_filter(['status' => $status, 'language' => $language]))) ?>"><?= e(t('Clear filter')) ?></a>
<?php endif ?>
</form>
<br>
<?php endif ?>
<?php if ($pages === [] && $trash): ?>
<?= $app->view->render('admin/empty', ['icon' => 'stranky', 'heading' => t('The trash is empty.'), 'text' => t('Deleted pages stay here for 30 days, then they are deleted permanently.'), 'action' => [$module->url(), t('Back to pages')]]) ?>
<?php elseif ($pages === [] && $search !== ''): ?>
<?= $app->view->render('admin/empty', ['icon' => 'stranky', 'heading' => t('No page matches the search.'), 'text' => t('Try another word.'), 'action' => [$module->url(), t('Clear search')]]) ?>
<?php elseif ($pages === [] && ($status !== '' || $language !== '')): // a tab or language without rows (3.20, C1) ?>
<?= $app->view->render('admin/empty', ['icon' => 'stranky', 'heading' => t('No page matches this filter.'), 'text' => t(($siteLanguages ?? []) === [] ? 'Try another tab.' : 'Try another tab or language.') /* 3.23.1 (N-C15) */, 'action' => [$module->url(), t('All pages')]]) ?>
<?php elseif ($pages === []): ?>
<?= $app->view->render('admin/empty', ['icon' => 'stranky', 'heading' => t('No pages yet.'), 'text' => t('A business website usually consists of Home, About us, Services and Contact.'), 'action' => [$module->url('new'), t('Create the first page')]]) ?>
<?php elseif ($trash): ?>
<p class="smltxt"><?= e(t('Pages in the trash are not on the site. A restored page comes back hidden; after 30 days it is permanently deleted from the trash.')) ?></p>
<div class="tab-obal">
<table class="vypis">
<thead><tr><th scope="col"><?= e(t('Název')) ?></th><th scope="col"><?= e(t('URL')) ?></th><th scope="col"><?= e(t('In trash since')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr></thead>
<tbody>
<?php foreach ($pages as $s): ?>
<tr class="nevydany">
	<td class="vypis-nazev"><?= bdi($s['titulek']) ?></td>
	<td class="vypis-adresa">/<?= e($s['seo_link']) ?></td>
	<td class="cislo"><?= e(format_date($s['smazano'], true)) ?></td>
	<td class="akce">
		<form class="vradku" method="post" action="<?= e($module->url('restore')) ?>"><?= $csrf ?><input type="hidden" name="ids" value="<?= (int) $s['ids'] ?>"><input type="hidden" name="titulek" value="<?= e($s['titulek']) ?>"><button class="navigace" type="submit"><?= e(t('Restore')) ?></button></form> ·
		<form class="vradku" method="post" action="<?= e($module->url('delete_permanently')) ?>" data-potvrdit="<?= e(t('Delete the page permanently? This cannot be undone.')) ?>"><?= $csrf ?><input type="hidden" name="ids" value="<?= (int) $s['ids'] ?>"><input type="hidden" name="titulek" value="<?= e($s['titulek']) ?>"><button class="navigace nebezpecne" type="submit"><?= e(t('Delete permanently')) ?></button></form>
	</td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php else: $ask = (require dirname(__DIR__) . '/ask_link.php')($app, $modules); // 4.6.0 ?>
<div class="tab-obal">
<table class="vypis vypis-strucny<?= $status === 'sample' ? ' vypis-ukazky' : '' ?>">
<thead><tr><th scope="col"><input type="checkbox" data-vybrat-vse="hromadne" aria-label="<?= e(t('Select all')) ?>"></th><th scope="col"><?= e(t('Název')) ?></th><th scope="col" class="vypis-adresa"><?= e(t('URL')) ?></th><?= $siteLanguages !== [] ? '<th scope="col" class="vypis-jazyk">' . e(t('Language')) . '</th>' : '' ?><th scope="col"><?= e(t('Status')) ?></th><th scope="col" class="vypis-navic"><?= e(t('In navigation')) ?></th><th scope="col" class="vypis-kdy"><?= e(t('Edited')) ?></th><th scope="col"><?= e(t('Actions')) ?></th></tr></thead>
<tbody>
<?php foreach ($pages as $s):
    $built = $s['stavba'] !== null || $s['stavba_koncept'] !== null;
    $siteUrl = $app->url($url($s)) . ($s['zobrazit'] ? '' : '?build=koncept'); ?>
<tr<?= $s['zobrazit'] ? '' : ' class="nevydany"' ?>>
	<td><input type="checkbox" name="oznacene[]" value="<?= (int) $s['ids'] . (isset($s['verze']) ? ':' . e($s['verze']) : '') /* 4.3.3: the draft that is shown */ ?>" form="hromadne" aria-label="<?= e(t('Select %s', $s['titulek'])) ?>"></td>
	<td class="vypis-nazev"><?= !empty($s['uroven']) ? '<span class="odsazeni-stromu" style="padding-inline-start:' . ((int) $s['uroven'] - 1) * 1.2 . 'em">↳ </span>' : '' ?><a href="<?= e($module->url('edit', ['id' => $s['ids']])) ?>"><bdi><?= mark_words((string) $s['titulek'], $search) ?></bdi></a><?= (int) $s['ids'] === $home ? ' <span class="stitek">' . e(t('home')) . '</span>' : '' ?><?php $changed = $s['stavba_koncept'] !== null && !in_array((int) $s['ids'], $untouched, true); // 4.6.1: one label – unpublished changes are the builder's ?><?= $built && !$changed ? ' <span class="stitek stitek-vydano">' . e(t('builder')) . '</span>' : '' ?><?= $changed ? ' <span class="stitek stitek-koncept" title="' . e(t('The builder has changes that are not on the site yet.')) . '">' . e(t('unpublished changes')) . '</span>' : '' ?><?= isset($waiting[(int) $s['ids']]) ? ' <span class="stitek stitek-koncept" data-layout-not-rebuilt="' . (int) $s['ids'] . '" title="' . e(t('An imported page: its build is still the imported text. Rebuild its layout in the builder or ask Claude – the label goes with the first change.')) . '">' . e(t('layout not rebuilt yet')) . '</span>' : '' /* 3.33 */ ?><?= $s['noindex'] ? ' <span class="stitek">noindex</span>' : '' ?><?= $s['zverejnit_od'] ? ' <span class="stitek stitek-koncept" title="' . e(t('Publishes automatically')) . '">' . e(t('from %s', format_date($s['zverejnit_od'], true))) . '</span>' : '' ?><?= $s['valid_until'] ? ' <span class="stitek stitek-koncept" title="' . e(t('Hides itself the day after.')) . '">' . e(t('true until %s', format_date($s['valid_until']))) . '</span>' : '' ?><?= $s['review_by'] ? ' <span class="stitek stitek-koncept" title="' . e(t('Asks for a review on this day.')) . '">' . e(t('review by %s', format_date($s['review_by']))) . '</span>' : '' ?><?= !empty($comments[(int) $s['ids']]) ? ' <a class="stitek stitek-koncept" href="' . e($module->url('builder', ['id' => $s['ids']])) . '" title="' . e(t('Comments from people with a preview link, waiting in the builder.')) . '">' . e(t('Comments: %d', $comments[(int) $s['ids']])) . '</a>' : '' ?></td>
	<td class="vypis-adresa"><a href="<?= e($siteUrl) ?>" target="_blank" rel="noopener" title="/<?= e($url($s)) . ($s['zobrazit'] ? '' : ' – ' . e(t('Preview hidden page'))) /* 4.6.1: a long address is cut to one line */ ?>">/<?= e($url($s)) ?></a></td>
<?php if ($siteLanguages !== []): // language version (3.20, C11) ?>
	<td class="vypis-jazyk"><?= e($languageName((string) $s['jazyk'])) ?></td>
<?php endif ?>
	<td class="vypis-stav"><span class="stitek stitek-<?= $s['zobrazit'] ? 'vydano' : 'koncept' ?>"<?= !empty($s['show_on_publish']) ? ' title="' . e(t('Hidden until it has content: it goes on the site, and into the navigation, when you publish it in the builder or add text.')) . '"' : '' ?>><?= e(t($s['zobrazit'] ? 'zveřejněná' : (!empty($s['show_on_publish']) ? 'hidden until published' : 'skrytá'))) ?></span></td>
	<td class="vypis-navic"><?= e(t($s['v_menu'] ? 'Yes' : 'No')) ?></td>
<?php // when and who edited last (3.20, C11), empty = never; 4.6.1: a page with a draft says who made the draft (3.24, N-U6) in its place – beside the name it made rows three lines high
    $editor = $editors[(int) $s['zmenil']] ?? '';
    $draftBy = isset($drafts[(int) $s['ids']]) ? Kaleta\Core\DraftAttribution::label($drafts[(int) $s['ids']]) : ''; ?>
	<td class="cislo vypis-kdy"<?= $draftBy !== '' ? ' title="' . e($draftBy . ($editor !== '' ? ' · ' . t('Edited') . ': ' . $editor : '')) . '"' : '' ?>><?= $s['zmeneno'] ? e(format_date($s['zmeneno'], true)) : '' ?><?= $draftBy !== '' ? '<br><span class="smltxt" data-draft-by>' . e(Kaleta\Core\DraftAttribution::shortLabel($drafts[(int) $s['ids']])) . '</span>' : ($s['zmeneno'] && $editor !== '' ? '<br><span class="smltxt">' . bdi($editor) . '</span>' : '') ?></td>
	<td class="akce"><?php // 4.2: one visible action, the rest under ⋯ – a row is one line; 4.6.0: before it Ask Claude ?>
		<?= $ask('page:' . (int) $s['ids'], (string) $s['titulek']) ?>

<?php if ($built): // 4.0.7: on a phone the builder has no room, the texts have their form; 4.7.0: it names every sample text, so their tab leads to it on a computer too ?>
		<a<?= $status === 'sample' ? '' : ' class="jen-telefon"' ?> href="<?= e($module->url('texts', ['id' => $s['ids']])) ?>"><?= e(t('Change the texts')) ?></a><?= $status === 'sample' ? '<span class="jen-pocitac"> ·</span>' : '' ?>

		<a class="jen-pocitac" href="<?= e($module->url('builder', ['id' => $s['ids']])) ?>"><?= e(t('Builder')) ?></a>
<?php else: ?>
		<a href="<?= e($module->url('edit', ['id' => $s['ids']])) ?>"><?= e(t('Edit text')) ?></a>
<?php endif ?>
		<button class="radek-vice" type="button" popovertarget="vice-stranka-<?= (int) $s['ids'] ?>" aria-label="<?= e(t('More actions for %s', $s['titulek'])) ?>">⋯</button>
		<div class="radek-vice-menu" id="vice-stranka-<?= (int) $s['ids'] ?>" popover>
			<?= $ask('page:' . (int) $s['ids'], (string) $s['titulek'], 'zeptat-se') ?>

			<a href="<?= e($siteUrl) ?>" target="_blank" rel="noopener"><?= e(t($s['zobrazit'] ? 'View on site' : 'Preview')) ?></a>
<?php if ($built): ?>
			<a href="<?= e($module->url('edit', ['id' => $s['ids']])) ?>"><?= e(t('Settings')) ?></a>
<?php else: // "Edit text" opens the form with the settings – the menu leads to the builder instead ?>
			<a class="jen-pocitac" href="<?= e($module->url('builder', ['id' => $s['ids']])) ?>"><?= e(t('Builder')) ?></a>
<?php endif ?>
			<a href="<?= e($module->url('new', ['parent' => $s['ids']])) ?>" title="<?= e(t('New page under this one')) ?>"><?= e(t('Add subpage')) ?></a>
			<form method="post" action="<?= e($module->url('duplicate')) ?>"><?= $csrf ?><input type="hidden" name="ids" value="<?= (int) $s['ids'] ?>"><input type="hidden" name="titulek" value="<?= e($s['titulek']) ?>"><button type="submit"><?= e(t('Duplicate')) ?></button></form>
<?php if (isset($waiting[(int) $s['ids']])): // 3.36: the layout is fine as it is – off the queue of a move, nothing on the page changes ?>
			<form method="post" action="<?= e($module->url('bulk')) ?>"><?= $csrf ?><input type="hidden" name="provest" value="<?= e($module::REBUILT) ?>"><input type="hidden" name="oznacene[]" value="<?= (int) $s['ids'] ?>"><button type="submit" data-layout-done="<?= (int) $s['ids'] ?>" title="<?= e(t('Takes the page off the list of layouts to rebuild – nothing on the page changes.')) ?>"><?= e(t('Layout done')) ?></button></form>
<?php endif ?>
<?php if ((int) $s['ids'] !== $home): ?>
			<form method="post" action="<?= e($module->url('delete')) ?>" data-potvrdit="<?= e(t($s['zobrazit'] ? 'Move the page to the trash? It disappears from the site; you can restore it for 30 days, it comes back hidden.' : 'Move the page to the trash? You can restore it for 30 days, it comes back hidden.')) ?>"><?= $csrf ?><input type="hidden" name="ids" value="<?= (int) $s['ids'] ?>"><input type="hidden" name="titulek" value="<?= e($s['titulek']) ?>"><button class="nebezpecne" type="submit"><?= e(t('Move to trash')) ?></button></form>
<?php endif ?>
		</div></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php
// 4.3.3: publishing the changes and making a hidden page visible are two things – each tab offers the one it is about, and only to those who may publish
$publish = !$app->auth()->canPublish() ? [] : ($status === 'draft' ? [$module::PUBLISH_CHANGES => t('Publish the changes')] : ['zobrazit' => t('Show on the site')]);
?>
<?= $app->view->render('admin/bulk_actions', ['csrf' => $csrf, 'action' => $module->url('bulk'), 'siteLanguages' => $siteLanguages, 'actions' => $publish + ['skryt' => t('Hide'), 'kos' => t('Move to trash')] + ($waiting !== [] ? [$module::REBUILT => t('Layout done')] : []),
    'confirm' => [
        $module::PUBLISH_CHANGES => t('Publish the changes of the selected pages? Visitors see them right away. The version that is on the site now stays in the versions of the page.'),
        'zobrazit' => t('Make the selected hidden pages visible on the site? Unpublished changes stay unpublished.'),
    ]]) ?>
<?php endif ?>
