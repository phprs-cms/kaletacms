<?php
/**
 * The admin start screen, made for a short visit once a week (4.2), in one narrow column (4.5.0): the box for a request to
 * Claude first (4.2.1) with the quick buttons under it, then one list of everything that waits for the person, one line
 * about visits and short links – and the blocks for setting the site up. The frame draws the title.
 *
 * @var Kaleta\Core\App $app
 * @var array<string, class-string<Kaleta\Admin\Module>> $modules
 * @var array{rows: list<array<string, mixed>>, calm: list<string>, recommendations: int} $attention what waits for the person (Core\Attention)
 * @var string $visits the visits of the last week in words (Front\Stats::lastWeek), '' without statistics
 * @var list<array<string, mixed>> $enquiries the latest three
 * @var int $newEnquiries how many are new
 * @var list<array{druh: string, titulek: string, kdy: string, url: string, stav: string}> $edited
 * @var array<string, mixed>|null $ask "Ask Claude" (3.1), null without the Requests section or while Claude is not connected
 * @var array{url: string, admin: bool}|null $connect "Connect Claude" (3.5) until Claude is connected, or an administrator says Not now
 * @var list<array{nazev: string, popis: string, url: string, hotovo: bool}> $firstSteps the website's first steps (Admin\Kernel::firstSteps)
 * @var list<array{nazev: string, popis: string, url: string, hotovo: bool}> $officeSteps 3.45 (CPO 6): the office's first steps (Admin\Kernel::officeSteps)
 */
$icon = require __DIR__ . '/icons.php';
$stateClass = ['error' => 'pozornost-error', 'warning' => 'pozornost-warning', 'neutral' => 'pozornost-neutral'];
$open = 8; // so many rows of the list are shown, the rest behind "Show 4 more"
$row = function (array $r) use ($app, $icon, $stateClass): void { ?>
		<li class="pozornost-radek <?= $stateClass[$r['state']] ?>" data-kind="<?= e($r['kind']) ?>"<?= isset($r['title']) ? ' title="' . e($r['title']) . '"' : '' ?>>
			<?php if ($r['state'] !== 'neutral'): ?><span class="pozornost-ikona"><?= $icon('stav-' . $r['state']) ?><span class="navod-skryte"><?= e($r['state'] === 'error' ? t('Problem') : t('Warning')) ?>:</span></span><?php endif ?>

			<p class="pozornost-text"><a href="<?= e($app->url($r['url'])) ?>"><?= $r['kind'] === 'request' ? bdi($r['text']) : e($r['text']) ?><?php if (isset($r['count'])): ?>: <strong><?= format_count($r['count']) ?></strong><?php endif ?></a><?php if (($r['details'] ?? '') !== ''): ?>

				<span class="smltxt"><?= e($r['details']) ?></span><?php endif ?></p>
<?php if (isset($r['chip'])): ?>
			<?= $app->view->render('admin/requests/state', $r['chip']) ?>

<?php endif ?>
<?php if (isset($r['action'])): ?>
			<form method="post" action="<?= e($app->url($r['action'])) ?>"><?= $app->session->csrfField() ?><input type="hidden" name="zpet" value="prehled"><button class="navigace" type="submit"><?= e($r['action_label']) ?></button></form>
<?php endif ?>
		</li>
<?php } ?>
<div class="prehled">
<?php if ($ask !== null): // 4.2.1: always the first block – many people sign in only to write a request here ?>
<?= $app->view->render('admin/ask_claude', ['app' => $app, 'ask' => $ask]) ?>
<?php endif ?>
	<p class="navigace-radek prehled-rychle">
<?php if (isset($modules['pages'])): // 4.2: what a visit is for – a new page starts in Pages ?>
		<a class="navigace" href="<?= e($app->url('admin.php?module=pages')) ?>"><?= e(t('Change a text on a page')) ?></a>
<?php endif ?>
<?php if (isset($modules['business'])): ?>
		<a class="navigace" href="<?= e($app->url('admin.php?module=business#opening-hours')) ?>"><?= e(t('Opening hours and closed days')) ?></a>
<?php endif ?>
<?php if (isset($modules['news'])): ?>
		<a class="navigace" href="<?= e($app->url('admin.php?module=news&action=new')) ?>"><?= e(t('Write a news item')) ?></a>
<?php endif ?>
		<a class="navigace" href="<?= e($app->url('')) ?>" target="_blank" rel="noopener"><?= e(t('View site')) ?></a>
	</p>
<?php // a site nobody has written to yet leads with its set-up ?>
<?php if (!empty($firstSteps) && $enquiries === []): ?>
<?= $app->view->render('admin/first_steps', ['app' => $app, 'title' => t('First steps'), 'steps' => $firstSteps, 'list' => '']) ?>
<?php endif ?>
<?php if ($attention['rows'] !== []): $more = array_slice($attention['rows'], $open); ?>
<section class="pozornost" aria-labelledby="pozornost-nadpis">
	<h2 id="pozornost-nadpis"><?= e(t('Waiting for you')) ?></h2>
	<ul>
<?php array_map($row, array_slice($attention['rows'], 0, $open)) ?>
	</ul>
<?php if ($more !== []): ?>
	<details><summary><?= e(t('Show %d more', count($more))) ?></summary>
	<ul>
<?php array_map($row, $more) ?>
	</ul></details>
<?php endif ?>
</section>
<?php elseif ($attention['calm'] !== []): $calm = $attention['calm']; ?>
<section aria-labelledby="pozornost-nadpis">
	<h2 class="navod-skryte" id="pozornost-nadpis"><?= e(t('Waiting for you')) ?></h2>
	<p class="pozornost-klid"><?= $icon('stav-ok') ?><strong><?= e(array_shift($calm)) ?></strong><?php foreach ($calm as $part): ?> <span><?= e($part) ?></span><?php endforeach ?><?php if ($attention['recommendations'] > 0): ?> <a href="<?= e($app->url('admin.php?module=status')) ?>"><?= e(t('Recommendations in System status: %d', $attention['recommendations'])) ?></a><?php endif ?></p>
</section>
<?php endif ?>
<?php if ($visits !== ''): ?>
<p class="prehled-navstevy"><?= e($visits) ?> <a href="<?= e($app->url('admin.php?module=stats')) ?>"><?= e(t('Statistics')) ?></a></p>
<?php endif ?>
<?php if ($enquiries !== [] || $edited !== []): ?>
<div class="prehled-odkazy">
<?php if ($enquiries !== []): ?>
<section aria-labelledby="prehled-poptavky-nadpis">
	<h2 id="prehled-poptavky-nadpis"><?= e(t('Latest enquiries')) ?></h2>
	<ul>
<?php foreach ($enquiries as $p): ['who' => $who, 'message' => $message] = Kaleta\Core\RecordTitle::enquiryParts($p); ?>
		<li><a href="<?= e($app->url('admin.php?module=enquiries&action=detail&id=' . (int) $p['idp'])) ?>"><strong><?= bdi($who) ?></strong><?= $message !== '' ? ' ' . bdi($message) : '' ?></a>
			<span class="smltxt"><?= (int) $p['stav'] === 0 ? e(t(Kaleta\Admin\Modules\Enquiries::STATUSES[0])) . ' · ' : '' ?><time datetime="<?= e(str_replace(' ', 'T', (string) $p['datum'])) ?>"><?= e(format_date($p['datum'])) ?></time></span></li>
<?php endforeach ?>
	</ul>
	<p><a href="<?= e($app->url('admin.php?module=enquiries')) ?>"><?= e(t('All enquiries')) ?><?= $newEnquiries > 0 ? ' (' . e(t('%d new', $newEnquiries)) . ')' : '' ?></a></p>
</section>
<?php endif ?>
<?php if ($edited !== []): ?>
<section aria-labelledby="prehled-upravene-nadpis">
	<h2 id="prehled-upravene-nadpis"><?= e(t('Recently edited')) ?></h2>
	<ul>
<?php foreach ($edited as $u): ?>
		<li><a href="<?= e($u['url']) ?>"><?= bdi($u['titulek']) ?></a>
			<span class="smltxt"><?= e(implode(' · ', array_filter([$u['druh'], $u['stav'], format_date($u['kdy'])]))) ?></span></li>
<?php endforeach ?>
	</ul>
</section>
<?php endif ?>
</div>
<?php endif ?>
<?php if ($connect !== null): // until Claude is connected: how to connect it; Ask Claude leads the screen after that (3.5, 4.2: never both) ?>
<?= $app->view->render('admin/claude_connect', ['app' => $app, 'connect' => $connect]) ?>
<?php endif ?>
<?php if (!empty($firstSteps) && $enquiries !== []): ?>
<?= $app->view->render('admin/first_steps', ['app' => $app, 'title' => t('First steps'), 'steps' => $firstSteps, 'list' => '']) ?>
<?php endif ?>
<?php if (!empty($officeSteps)): // 3.45 (CPO 6): the office's first steps, once the first enquiry has arrived ?>
<?= $app->view->render('admin/first_steps', ['app' => $app, 'title' => t('First steps for the office'), 'steps' => $officeSteps, 'list' => 'office']) ?>
<?php endif ?>
</div>
