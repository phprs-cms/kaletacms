<?php
/**
 * The admin frame: the left menu, one bar with the heading of the screen and the tools (4.5.0), messages, content.
 *
 * @var Kaleta\Core\App $app
 * @var string $heading
 * @var string $record  4.0.1: the open record for the browser tab, before the heading ('' = none)
 * @var string $content  ready-made HTML of the module
 * @var array<string, class-string<Kaleta\Admin\Module>> $modules
 * @var string $active
 * @var array<string, mixed>|null $user
 * @var list<array{typ:string, text:string, request?:int}> $flashes
 * @var list<array<string, mixed>>|null $waitingRequests  4.5.0: the waiting requests when the dashboard has read them, else null
 * @var bool $gated  3.19: the user is held at the required two-factor gate (no menu, no palette)
 */
$icon = require __DIR__ . '/icons.php';
$onDashboard = $active === '' && (string) $app->request->get('action') === ''; // My account (akce=ucet) is not the Dashboard

// 3.18.3 (owner's request): a collection can have its own menu item – a direct link to its items, right under Collections,
// for whoever may open Collections (no per-collection permissions exist). At most Collections::MENU_LIMIT of them, by name;
// the item is current on every screen of that collection (its items, an item, its settings…) instead of Collections.
$collections = $user !== null && isset($modules['collections']) ? Kaleta\Admin\Modules\Collections::menuCollections($app) : [];
// 3.25: at most MENU_LIMIT (5) of them, then "More…" to the list of collections
$wantMenu = array_values(array_filter($collections, static fn (array $c): bool => $c['menu']));
$menuCollections = array_slice($wantMenu, 0, Kaleta\Admin\Modules\Collections::MENU_LIMIT);
$moreCollections = count($wantMenu) > count($menuCollections);
$currentCollection = $active === 'collections' && !in_array((string) $app->request->get('action'), ['', 'list', 'new', 'preset'], true)
    && in_array($app->request->getInt('id'), array_column($menuCollections, 'id'), true) ? $app->request->getInt('id') : 0;

$hasPalette = $user !== null && empty($gated); // the command palette (views/admin/palette.php); 3.19 (N3183-2): nothing to search at the two-factor gate
// 3.26: the bell – unread notifications of the signed-in person (Core\Inbox, one COUNT over its key); not at the two-factor gate
$bell = $user !== null && empty($gated) ? Kaleta\Core\Inbox::unreadCount($app->db(), (int) $user['idu']) : null;
$onAccount = $active === '' && (string) $app->request->get('action') === 'account';
$onInbox = $active === '' && (string) $app->request->get('action') === 'inbox';
$onGuide = $active === '' && (string) $app->request->get('action') === 'guide'; // 3.45: the guide itself needs no guide link
// 3.18: whether Claude is connected (Core\ClaudeConnection) – for whoever may use Ask Claude or the Claude settings, with the
// Claude connection on and not in the public demo (as Ask Claude on the dashboard); it never breaks the frame
$claudeChip = null;
if ($user !== null && (isset($modules['requests']) || isset($modules['claude_settings'])) && Kaleta\Core\Extensions::isEnabled($app->settings(), 'claude') && !Kaleta\Core\Demo::active()) {
    try {
        $claudeChip = ['claude' => Kaleta\Core\ClaudeConnection::status($app->db(), $app->settings()), 'url' => $app->url('admin.php?module=' . (isset($modules['claude_settings']) ? 'claude_settings' : 'requests'))];
    } catch (\Throwable) {
        $claudeChip = null;
    }
}
// 4.5.0: the requests to Claude in the menu (Admin\MenuRequests); an error leaves the section with its links only
$menuRequests = null;
if (Kaleta\Admin\MenuRequests::shown($modules)) {
    try { $menuRequests = Kaleta\Admin\MenuRequests::read($app->db(), (int) ($user['idu'] ?? 0), $waitingRequests ?? null); } catch (\Throwable $e) {
        Kaleta\Core\ErrorLog::write(Kaleta\Core\ErrorLog::exception($e));
        $menuRequests = ['items' => [], 'waiting' => 0];
    }
}
// the way to the guide's page about this screen, beside the heading
$guide = $user !== null && $heading !== '' && !$onInbox && !$onGuide ? Kaleta\Admin\Guide::forScreen($onAccount ? 'account' : $active, '', (string) $app->request->get('tab'), Kaleta\Core\Language::code()) : null;
?>
<!doctype html>
<html lang="<?= e(Kaleta\Core\Language::code()) ?>" data-pasmo="<?= e(date_default_timezone_get()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<script src="<?= e($app->url('image/tema.js')) ?>?v=<?= e(KALETA_VERSION) ?>"></script>
<title><?= $record !== '' ? e($record) . ' · ' : '' ?><?= $heading !== '' ? e($heading) . ' – ' : '' ?><?= e($app->siteTitle()) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e($app->url('')) ?>image/kaleta-znacka.svg">
<link rel="alternate icon" type="image/png" sizes="32x32" href="<?= e($app->url('')) ?>image/kaleta-znacka-32.png">
<link rel="apple-touch-icon" href="<?= e($app->url('')) ?>image/kaleta-znacka-180.png">
<link rel="stylesheet" href="<?= e($app->url('image/pismo.css')) ?>?v=<?= e(KALETA_VERSION) ?>">
<link rel="stylesheet" href="<?= e($app->url('image/admin.css')) ?>?v=<?= e(KALETA_VERSION) ?>">
<link rel="stylesheet" href="<?= e($app->url('image/editor.css')) ?>?v=<?= e(KALETA_VERSION) ?>">
</head>
<body>
<?php if ($user !== null): ?>
<a class="preskocit" href="#obsah"><?= e(t('Skip to content')) ?></a>
<nav class="menu-obal" aria-label="<?= e(t('Main menu')) ?>">
	<div class="menu-hlava">
		<a class="znacka" href="<?= e($app->url('admin.php')) ?>" aria-label="Kaleta – <?= e(t('Dashboard')) ?>"><?= $app->view->render('admin/logo', ['height' => 24]) ?></a>
		<button class="menu-zavrit" type="button" aria-label="<?= e(t('Close')) ?>"><?= $icon('zavrit') ?></button>
	</div>
	<ul class="menu" id="menu">
<?php
// 3.24: My work is the first item for everyone but administrators, who keep the Dashboard first and have My work right after it
$somethingWaits = ($menuRequests['waiting'] ?? 0) > 0; // any count in the menu – on a phone the Menu button says so
$myWorkItem = '';
if (isset($modules['my_work'])) {
    try { $myWorkBadge = $modules['my_work']::badge($app); } catch (\Throwable) { $myWorkBadge = 0; }
    $somethingWaits = $somethingWaits || $myWorkBadge > 0;
    $myWorkItem = '<li class="menu-moje' . ($active === 'my_work' ? ' aktivni' : '') . '"><a href="' . e($app->url('admin.php?module=my_work')) . '"' . ($active === 'my_work' ? ' aria-current="page"' : '') . '>' . $icon($modules['my_work']::ICON) . e(t($modules['my_work']::NAME))
        . ($myWorkBadge > 0 ? ' <span class="menu-pocet" aria-hidden="true">' . ($myWorkBadge > 99 ? '99+' : $myWorkBadge) . '</span><span class="navod-skryte"> – ' . e(t('%d assigned to you', $myWorkBadge)) . '</span>' : '') . '</a></li>' . "\n";
}
$myWorkFirst = !$app->auth()->isAdmin();
?>
<?= $myWorkFirst ? $myWorkItem : '' ?>
		<li class="menu-prehled<?= $onDashboard ? ' aktivni' : '' ?>"><a href="<?= e($app->url('admin.php')) ?>"<?= $onDashboard ? ' aria-current="page"' : '' ?>><?= $icon('prehled') ?><?= e(t('Dashboard')) ?></a></li>
<?= $myWorkFirst ? '' : $myWorkItem ?>
<?php if ($hasPalette): ?>
		<li class="menu-hledat"><button type="button" data-paleta title="<?= e(t('Quick search and commands')) ?>"><?= $icon('hledat') ?><?= e(t('Search…')) ?> <kbd>Ctrl K</kbd></button></li>
<?php endif ?>
<?php if ($menuRequests !== null): // 4.5.0: Ask Claude – the list of requests, a new one and the requests that wait for a person
    $onRequests = $active === 'requests';
    $requestAction = (string) $app->request->get('action');
    $openRequest = $onRequests && $requestAction === 'detail' ? $app->request->getInt('id') : 0;
    $openInMenu = in_array($openRequest, array_column($menuRequests['items'], 'id'), true);
    $requestsUrl = $app->url('admin.php?module=requests'); ?>
		<li class="menu-claude">
		<div class="menu-claude-hlava"><a href="<?= e($requestsUrl) ?>"><?= e(t('Ask Claude')) ?><?php if ($menuRequests['waiting'] > 0): ?> <span class="menu-pocet" aria-hidden="true"><?= $menuRequests['waiting'] > 99 ? '99+' : $menuRequests['waiting'] ?></span><span class="navod-skryte"> – <?= e(t('%d waiting for you', $menuRequests['waiting'])) ?></span><?php endif ?></a>
			<a class="menu-novy" href="<?= e($requestsUrl) ?>&amp;action=new"<?= $onRequests && $requestAction === 'new' ? ' aria-current="page"' : '' ?>><?= e(t('New request')) ?></a></div>
		<ul class="menu-cast">
<?php foreach ($menuRequests['items'] as $r): ?>
			<li class="menu-pozadavek<?= $r['id'] === $openRequest ? ' aktivni' : '' ?>"><a href="<?= e($requestsUrl . '&action=detail&id=' . $r['id']) ?>" title="<?= e($r['title'] . ' – ' . $r['words']) ?>"<?= $r['id'] === $openRequest ? ' aria-current="page"' : '' ?>><span class="menu-tecka<?= $r['waiting'] ? ' menu-tecka-ceka' : '' ?>" aria-hidden="true"></span><span class="menu-pozadavek-nazev"><?= e($r['title']) ?></span><span class="navod-skryte"> – <?= e($r['words']) ?></span></a></li>
<?php endforeach ?>
<?php $listHere = $onRequests && $requestAction !== 'new' && !$openInMenu; ?>
			<li<?= $listHere ? ' class="aktivni"' : '' ?>><a href="<?= e($requestsUrl) ?>"<?= $listHere ? ' aria-current="' . ($openRequest > 0 ? 'true' : 'page') . '"' : '' ?>><?= $icon('komentare') ?><?= e(t('All requests')) ?></a></li>
		</ul></li>
<?php endif ?>
<?php
// 3.25: the items by group (Admin\MenuGroups) – each group a collapsible <details>, the one with the current screen open;
// eight items or fewer in all make a flat list without group headers. A parent stands for its hidden screens only when
// the person sees it (Subscribers without Newsletters is its own item).
$inMenu = isset($modules[$active]) && $modules[$active]::PARENT !== '' && isset($modules[$modules[$active]::PARENT]) ? $modules[$active]::PARENT : $active;
$menuFlat = Kaleta\Admin\MenuGroups::flat($modules);
$menuItem = function (string $ident, int &$badge) use ($modules, $app, $icon, $inMenu, $currentCollection, $menuCollections, $moreCollections): string {
    $class = $modules[$ident];
    $badge = 0;
    foreach (Kaleta\Admin\MenuGroups::members($modules, $ident) as $member) { // 3.48: an item of a hub counts the screens under it too
        try { $badge += $modules[$member]::badge($app); } catch (\Throwable) {} // 3.15: a count never breaks the menu
    }
    $here = $ident === $inMenu && !($ident === 'collections' && $currentCollection > 0);
    $html = '<li' . ($here ? ' class="aktivni"' : '') . '><a href="' . e($app->url('admin.php?module=' . $ident)) . '"' . ($here ? ' aria-current="page"' : '') . '>' . $icon($class::ICON) . e(t($class::menuName($modules)))
        . ($badge > 0 ? ' <span class="menu-pocet" aria-hidden="true">' . ($badge > 99 ? '99+' : $badge) . '</span><span class="navod-skryte"> – ' . e(t('%d new', $badge)) . '</span>' : '') . '</a></li>' . "\n";
    foreach ($ident === 'collections' ? $menuCollections : [] as $collection) {
        $here = $collection['id'] === $currentCollection;
        $html .= '<li class="menu-kolekce' . ($here ? ' aktivni' : '') . '"><a href="' . e($app->url('admin.php?module=collections&action=items&id=' . $collection['id'])) . '"' . ($here ? ' aria-current="page"' : '') . '>'
            . ($collection['icon'] !== null ? Kaleta\Builder\Icons::svg($collection['icon'], 'ikona') : $icon('polozky')) . '<span>' . e($collection['name']) . '</span></a></li>' . "\n";
    }
    if ($ident === 'collections' && $moreCollections) {
        $html .= '<li class="menu-kolekce menu-kolekce-dalsi"><a href="' . e($app->url('admin.php?module=collections')) . '">' . $icon('polozky') . '<span>' . e(t('More…')) . '</span></a></li>' . "\n";
    }

    return $html;
};
foreach (Kaleta\Admin\MenuGroups::groups($menuRequests !== null ? array_diff_key($modules, ['requests' => 1]) : $modules) as $menuGroup): // the requests have their own section
    $groupHtml = '';
    $groupBadge = 0;
    foreach ($menuGroup['items'] as $ident) {
        $badge = 0;
        $groupHtml .= $menuItem($ident, $badge);
        $groupBadge += $badge;
    }
    $somethingWaits = $somethingWaits || $groupBadge > 0;
    if ($menuFlat): ?>
<?= $groupHtml ?>
<?php else: $groupHere = in_array($inMenu, $menuGroup['items'], true); ?>
		<li class="menu-sekce"><details class="menu-skupiny" data-menu-skupina="<?= e(Kaleta\Admin\MenuGroups::key($menuGroup['group'])) ?>"<?= $groupHere ? ' data-aktualni' : '' ?><?= $menuGroup['group'] === Kaleta\Admin\MenuGroups::OPEN_AT_SIGN_IN ? ' data-menu-vychozi' : '' ?> open><summary class="menu-skupina"><span><?= e(t($menuGroup['group'])) ?></span><?php if ($groupBadge > 0): ?><span class="menu-skupina-pocet"><span class="menu-pocet" aria-hidden="true"><?= $groupBadge > 99 ? '99+' : $groupBadge ?></span><span class="navod-skryte"> – <?= e(t('%d new', $groupBadge)) ?></span></span><?php endif ?></summary>
		<ul class="menu-cast">
<?= $groupHtml ?>
		</ul></details></li>
<?php endif ?>
<?php endforeach ?>
	</ul>
	<ul class="menu menu-pata"><?php // always in view, however long the menu is ?>
		<li class="menu-web"><a href="<?= e($app->url('')) ?>" target="_blank" rel="noopener"><?= $icon('web') ?><?= e(t('View site')) ?></a></li>
		<li class="menu-ucet<?= $onAccount ? ' aktivni' : '' ?>"><a href="<?= e($app->url('admin.php?action=account')) ?>"<?= $onAccount ? ' aria-current="page"' : '' ?>><?= $icon('ucet') ?><span><?= e(t('My account')) ?><small><?= e($user['jmeno'] ?: $user['user']) ?></small></span></a></li>
		<li class="menu-logout"><form method="post" action="<?= e($app->url('admin.php?action=logout')) ?>"><?= $app->session->csrfField() ?><button type="submit"><?= $icon('odhlasit') ?><?= e(t('Sign out')) ?></button></form></li>
	</ul>
<?php if (!$menuFlat): // 3.25: before the first paint – the groups this browser closed stay closed (no jump after the page loads)
    // 3.29.1: the sign-in this page belongs to (its start, Core\Auth) – a new one starts the menu again with only Content open ?>
	<script src="<?= e($app->url('image/admin-menu.js')) ?>?v=<?= e(KALETA_VERSION) ?>" data-menu-prihlaseni="<?= (int) $app->session->get('login_at', 0) ?>"></script>
<?php endif ?>
</nav>
<header class="horni-lista">
	<button class="menu-prepinac<?= $somethingWaits ? ' menu-prepinac-ceka' : '' ?>" type="button" aria-expanded="false" aria-controls="menu" aria-label="<?= e($somethingWaits ? t('Menu – something is waiting for you') : t('Menu')) ?>"><?= $icon('nabidka') ?></button>
<?php if ($heading !== ''): ?>
	<h1><?= e($heading) ?></h1>
<?php endif ?>
<?php if ($guide !== null): ?>
	<?= $app->view->render('admin/guide_link', ['url' => str_starts_with($guide, 'admin.php') ? $app->url($guide) : $guide, 'inApp' => str_starts_with($guide, 'admin.php')]) ?>
<?php endif ?>
	<div class="lista-nastroje">
<?php if ($claudeChip !== null): ?>
	<?= $app->view->render('admin/claude_chip', ['app' => $app] + $claudeChip) ?>
<?php endif ?>
<?php if ($bell !== null): $bellLabel = $bell > 0 ? t('Notifications – %d unread', $bell) : t('Notifications'); ?>
	<a class="zvonek<?= $bell > 0 ? ' zvonek-nove' : '' ?>" href="<?= e($app->url('admin.php?action=inbox')) ?>" title="<?= e($bellLabel) ?>" aria-label="<?= e($bellLabel) ?>"<?= $onInbox ? ' aria-current="page"' : '' ?> data-bell="<?= $bell ?>"><?= $icon('zvonek') ?><?php if ($bell > 0): ?><span class="zvonek-pocet" aria-hidden="true"><?= $bell > 99 ? '99+' : $bell ?></span><?php endif ?></a>
<?php endif ?>
	<button class="tema-prepinac" type="button" data-tema-prepinac title="<?= e(t('Light / dark mode')) ?>" aria-label="<?= e(t('Toggle light and dark mode')) ?>"><?= $icon('tema') ?></button>
	</div>
</header>
<?php endif ?>
<?php if ($hasPalette): ?>
<?= $app->view->render('admin/palette', ['app' => $app, 'modules' => $modules, 'collections' => $collections]) ?>
<?php endif ?>
<main class="obsah" id="obsah" tabindex="-1">
<?php if (Kaleta\Core\Demo::active()): ?>
<p class="hlaska hlaska-varovani" role="status"><?= e(t('Public demo: everything you change here is reset in %s minutes. E-mail, imports, updates, users and the Claude connection are switched off.', (string) max(1, (int) ceil(Kaleta\Core\Demo::secondsToReset() / 60)))) ?></p>
<?php endif ?>
<?php if ($heading !== '' && $user === null): ?>
<h1><?= e($heading) ?></h1>
<?php endif ?>
<?php foreach ($flashes as $message): ?>
<p class="hlaska hlaska-<?= e($message['typ']) ?>" role="status"><?= Kaleta\Admin\MenuPaths::links($app->url('admin.php'), t($message['text']), array_keys($modules)) ?><?php
if (($message['request'] ?? 0) > 0 && ($claudePrompt = Kaleta\Core\AskClaude::requestPrompt($app, (int) $message['request'])) !== null): // 4.3.3: the sent request leads to Claude ?><?= $app->view->render('admin/open_claude', ['id' => (int) $message['request'], 'prompt' => $claudePrompt]) ?><?php endif ?><?php
if (isset($message['link'])): // 4.7.0: the saved content on the site ?> <a href="<?= e($message['link']['url']) ?>" target="_blank" rel="noopener"><?= e(t($message['link']['text'])) ?></a><?php endif ?><?php
if (isset($message['undo'])): // 4.7.0: takes back what was just done – its form stands after the paragraph ?> <button class="navigace" type="submit" form="hlaska-vratit" name="<?= e($message['undo']['name']) ?>" value="<?= e($message['undo']['value']) ?>"><?= e(t('Undo')) ?></button><?php endif ?></p>
<?php if (isset($message['undo'])): ?>
<form id="hlaska-vratit" method="post" action="<?= e($message['undo']['url']) ?>"><?= $app->session->csrfField() ?><input type="hidden" name="undo" value="1"></form>
<?php endif ?>
<?php endforeach ?>
<?php
// a draft look waits until it is published or discarded – not at the two-factor gate (N3183-2); 3.23: a user
// with the Appearance area sees it read only on the screens of that area (Menu, Site parts, Pop-ups, Components), with the preview
$lookReadOnly = !$app->auth()->isAdmin() && $app->auth()->hasAppearanceArea() && isset($modules[$active]) && $modules[$active]::SHARES_PERMISSION_OF === Kaleta\Core\Auth::APPEARANCE_AREA;
// 3.32 (A2): only where it belongs – the dashboard and the Appearance screens (Appearance, Menu, Site parts, Pop-ups, Components)
$lookHere = $onDashboard || (isset($modules[$active]) && $modules[$active]::GROUP === 'Appearance');
if (empty($gated) && $lookHere && ($app->auth()->isAdmin() || $lookReadOnly) && Kaleta\Core\Look::hasDraft($app->settings())): ?>
<?= $app->view->render('admin/look_bar', ['app' => $app, 'summary' => Kaleta\Core\Look::summary($app->db(), $app->settings(), false), 'menus' => Kaleta\Core\Look::menuChanges($app), 'areas' => Kaleta\Core\Look::areas($app->settings()), 'csrf' => $app->session->csrfField(), 'readOnly' => $lookReadOnly]) ?>
<?php endif ?>
<?= $content ?>
<?= $app->view->render('admin/agency', ['app' => $app, 'withLogo' => false]) ?>
<footer class="verze">Kaleta <?= e(KALETA_VERSION) ?> · <?= e(t('Kaleta is free and has no ads.')) ?>
	<a class="verze-podpora" href="https://buymeacoffee.com/Kaletacms" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg><?= e(t('Support the development of Kaleta CMS')) ?></a></footer>
</main>
<?php if (is_file(KALETA_ROOT . '/image/jazyky/admin-' . Kaleta\Core\Language::code() . '.js')): ?>
<script src="<?= e($app->url('image/jazyky/admin-' . Kaleta\Core\Language::code() . '.js')) ?>?v=<?= e(KALETA_VERSION) ?>" defer></script>
<?php if (Kaleta\Core\Language::register() === 'informal' && is_file(KALETA_ROOT . '/image/jazyky/admin-' . Kaleta\Core\Language::code() . '-du.js')): ?>
<script src="<?= e($app->url('image/jazyky/admin-' . Kaleta\Core\Language::code() . '-du.js')) ?>?v=<?= e(KALETA_VERSION) ?>" defer></script>
<?php endif ?>
<?php endif ?>
<script src="<?= e($app->url('image/admin.js')) ?>?v=<?= e(KALETA_VERSION) ?>" defer></script>
<script src="<?= e($app->url('image/editor.js')) ?>?v=<?= e(KALETA_VERSION) ?>" data-admin-url="<?= e($app->url('admin.php')) ?>" data-max-soubor="<?= Kaleta\Core\Files::limit() ?>" data-max-soubor-text="<?= e(Kaleta\Core\Files::limitText()) ?>" data-max-strana="<?= Kaleta\Core\Images::MAX_SIDE ?>" data-max-davka="<?= Kaleta\Core\UploadLimit::requestLimit() ?>" defer></script>
</body>
</html>
