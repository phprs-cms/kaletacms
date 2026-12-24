<?php
/**
 * The command palette (Ctrl/⌘+K, image/admin.js): only where the signed-in user may go – the module list already follows
 * permissions. In the admin frame (layout.php) and, since 4.3, in the builder (pages/builder.php).
 *
 * @var Kaleta\Core\App $app  a signed-in person past the two-factor gate
 * @var array<string, class-string<Kaleta\Admin\Module>> $modules  what the person may open (Admin\Kernel::modules)
 * @var list<array{id: int, name: string}> $collections  every collection (Modules\Collections::menuCollections), [] without the section
 * @var bool $builder  4.3: in the builder pages open in the builder and image/stavitel.js saves the draft before leaving
 * @var array{n: string, u: string, b: string}|null $page  4.3: the page open in the builder (name, settings, builder); null = another target

 * 4.6.0: the last row of the list is "Ask Claude: <the typed text>" for whoever has the requests (data-paleta-ask, the icon in the template)
 */
$inBuilder = $builder ?? false;
$statements = [];
$adminUrl = fn (string $query = ''): string => $app->url('admin.php' . ($query !== '' ? '?' . $query : ''));
$statements[] = ['n' => t('Dashboard'), 'u' => $adminUrl(), 's' => ''];
foreach ($modules as $ident => $class) {
    $statements[] = ['n' => t($class::NAME), 'u' => $adminUrl('module=' . $ident), 's' => t($class::GROUP)];
}
// 3.45 (U70): the quick actions live in Admin\Palette – per section, some for administrators only; "New quote" is a POST
foreach (Kaleta\Admin\Palette::quick(array_keys($modules), $app->auth()->isAdmin(), $app->auth()->canPublish()) as [$name, $query, $ident, $post]) {
    $statements[] = ['n' => t($name), 'u' => $adminUrl($query), 's' => t($modules[$ident]::NAME)] + ($post ? ['p' => 1] : []);
}
// every collection's items by its name (3.18.3) – also those left out of the menu
foreach ($collections as $collection) {
    $statements[] = ['n' => $collection['name'], 'u' => $adminUrl('module=collections&action=items&id=' . $collection['id']), 's' => t('Collections')];
}
// 3.23 (C8): the console tab only where the Settings row shows it (a named agency or a pairing)
foreach (isset($modules['settings']) ? array_intersect_key(Kaleta\Admin\Modules\Settings::TABS, Kaleta\Admin\Modules\Settings::visibleTabs($app->settings()) + Kaleta\Admin\Modules\Settings::MOVED_TABS) : [] as $key => $name) {
    $statements[] = ['n' => t('Settings') . ' → ' . t($name), 'u' => $adminUrl('module=settings&tab=' . $key), 's' => t('Settings')];
}
// 3.52 (A4): pages, news and every other record are searched on the server (Admin\Palette::search) – none embedded here
// My account and its tabs, Notifications (3.26) and the guide (3.45) – every signed-in user; a chapter of the guide per section the person may open
foreach (Kaleta\Admin\Palette::EVERYONE as [$name, $query]) {
    $statements[] = ['n' => t($name), 'u' => $adminUrl($query), 's' => ''];
}
foreach (Kaleta\Admin\Guide::chaptersFor(array_keys($modules)) as $chapterKey) {
    $statements[] = ['n' => t(Kaleta\Admin\Guide::CHAPTERS[$chapterKey]['title']), 'u' => $adminUrl('action=guide&chapter=' . $chapterKey), 's' => t('Guide')];
}
$statements[] = ['n' => t('View site'), 'u' => $app->url(''), 's' => ''];
// 4.3: in the builder also the header and the footer of the site ('c': their own group while nothing is typed)
if ($inBuilder && isset($modules['parts'])) {
    foreach (Kaleta\Admin\Palette::parts($app->db()) as [$name, $query]) {
        $statements[] = ['n' => $name, 'u' => $adminUrl($query), 's' => t('Site parts'), 'c' => 1];
    }
}
// 3.52 (A9): the keywords of a section or a settings tab (Admin\Palette::KEYWORDS) – searched, translated and in English, never shown
foreach ($statements as &$statement) {
    $query = (string) parse_url($statement['u'], PHP_URL_QUERY);
    if (isset(Kaleta\Admin\Palette::KEYWORDS[$query])) {
        $statement['k'] = t(Kaleta\Admin\Palette::KEYWORDS[$query]) . ' ' . Kaleta\Admin\Palette::KEYWORDS[$query];
    }
}
unset($statement);
?>
<dialog class="paleta" id="paleta" aria-label="<?= e(t('Quick search and commands')) ?>" data-csrf="<?= e($app->session->csrfToken()) ?>" data-paleta-hledat="<?= e($app->url('admin.php?action=palette_search')) /* 3.52 (A4): every kind of record in one answer */ ?>" data-paleta-prihlaseni="<?= (int) $app->auth()->id() ?>:<?= (int) $app->session->get('login_at', 0) /* 3.52 review: "Recently opened" belongs to this account and sign-in */ ?>"<?= $inBuilder ? ' data-paleta-builder="' . e((string) json_encode($page ?? new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"' : '' ?><?= Kaleta\Admin\MenuRequests::shown($modules) ? ' data-paleta-ask="' . e($adminUrl('module=requests&action=new')) . '"' : '' ?>>
	<input class="paleta-pole" type="search" autocomplete="off" spellcheck="false" placeholder="<?= e(t('Where do you want to go? Type the name of a section, action, page or news item…')) ?>" aria-label="<?= e(t('Quick search and commands')) ?>" aria-controls="paleta-seznam">
	<ul class="paleta-seznam" id="paleta-seznam" role="listbox" aria-label="<?= e(t('Quick search and commands')) ?>"></ul>
	<p class="paleta-napoveda"><kbd>↑</kbd> <kbd>↓</kbd> <?= e(t('select')) ?> · <kbd>Enter</kbd> <?= e(t('open')) ?><?php if ($inBuilder): ?> · <kbd>Shift</kbd> <kbd>Enter</kbd> <?= e(t('Page settings')) ?><?php endif ?> · <kbd>Esc</kbd> <?= e(t('close')) ?></p>
	<template><?= (require __DIR__ . '/icons.php')('komentare') ?></template>
	<script type="application/json" id="paleta-data"><?= json_encode($statements, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</dialog>
