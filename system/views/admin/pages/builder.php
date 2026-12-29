<?php
/**
 * Full-screen page builder. All controls are assembled by image/stavitel.js from the data below; without JavaScript it only explains why.
 * The canvas is a real page of the site (?build=koncept&editor=1) – what the editor shows is exactly what the visitor will see.
 *
 * @var Kaleta\Core\App $app
 * @var array<string, mixed> $data  build, schema, library, classes, action urls (Modules\Pages::actionBuilder)
 * @var string $title
 * @var array<string, mixed>|null $palette  4.3: the command palette (views/admin/palette.php); null = the person may not open Pages
 */
$version = rawurlencode(KALETA_VERSION);
$language = Kaleta\Core\Language::code();
$siteUrl = $data['stranka']['adresa'] . ($data['stranka']['zobrazena'] || str_contains($data['stranka']['adresa'], 'build=koncept') ? '' : '?build=koncept');
?>
<!doctype html>
<html lang="<?= e($language) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<script src="<?= e($app->url('image/tema.js')) ?>?v=<?= $version ?>"></script>
<title><?= e($title) ?> · <?= e(t('Builder')) ?> – <?= e($app->siteTitle()) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e($app->url('')) ?>image/kaleta-znacka.svg">
<link rel="stylesheet" href="<?= e($app->url('image/pismo.css')) ?>?v=<?= $version ?>">
<link rel="stylesheet" href="<?= e($app->url('image/admin.css')) ?>?v=<?= $version ?>">
<link rel="stylesheet" href="<?= e($app->url('image/editor.css')) ?>?v=<?= $version ?>">
<link rel="stylesheet" href="<?= e($app->url('image/stavitel.css')) ?>?v=<?= $version ?>">
</head>
<body class="stavitel-telo">
<?= $app->session->csrfField() ?>
<noscript><p class="hlaska hlaska-chyba"><?= e(t('The builder needs JavaScript. The page content can also be edited without it in the page form.')) ?></p></noscript>
<div class="st-uzky" role="note"><p><strong><?= e(t('The builder needs a larger screen.')) ?></strong> <?= e(t($data['adresy']['texty'] === null ? 'The content can be changed on a computer or tablet.' : 'The texts and photos can be changed here too, everything else on a computer or tablet.')) ?></p>
<?php if ($data['adresy']['texty'] !== null): ?>
	<p><a class="tl" href="<?= e($data['adresy']['texty']) ?>"><?= e(t('Change the texts')) ?></a></p>
<?php endif ?>
<?php /* 4.0.1: no word of "Edit here" – on a built page it leads back to this notice. What has no public address (a hidden page, a component, a pop-up) opens as a draft */ ?>
<?php if ($data['adresy']['nastaveni'] !== null): ?>
	<p><a href="<?= e($data['adresy']['nastaveni']) ?>"><?= e($data['textNastaveni'] ?? t($data['stranka']['nadpisy'] ? 'Page settings' : 'Settings')) ?></a></p>
<?php endif ?>
	<p><a href="<?= e($siteUrl) ?>"><?= e(t(str_contains($siteUrl, 'build=koncept') ? 'Preview' : 'View on site')) ?></a></p>
	<p><a href="<?= e($app->url('admin.php')) ?>"><?= e(t('Back to the administration')) ?></a></p></div>
<div class="st" id="stavitel" hidden></div>
<?php if ($palette !== null): ?>
<?= $app->view->render('admin/palette', $palette) ?>
<?php endif ?>
<script type="application/json" id="stavitel-data"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php if (is_file(KALETA_ROOT . '/image/jazyky/admin-' . $language . '.js')): ?>
<script src="<?= e($app->url('image/jazyky/admin-' . $language . '.js')) ?>?v=<?= $version ?>"></script>
<?php endif ?>
<script src="<?= e($app->url('image/admin.js')) ?>?v=<?= $version ?>" defer></script>
<script src="<?= e($app->url('image/editor.js')) ?>?v=<?= $version ?>" data-admin-url="<?= e($app->url('admin.php')) ?>" data-max-soubor="<?= Kaleta\Core\Files::limit() ?>" data-max-soubor-text="<?= e(Kaleta\Core\Files::limitText()) ?>" data-max-strana="<?= Kaleta\Core\Images::MAX_SIDE ?>" data-max-davka="<?= Kaleta\Core\UploadLimit::requestLimit() ?>" defer></script>
<script src="<?= e($app->url('image/stavitel.js')) ?>?v=<?= $version ?>" defer></script>
</body>
</html>
