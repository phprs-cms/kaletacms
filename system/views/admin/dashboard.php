<?php
/**
 * The admin start screen, made for a short visit once a week (4.2): the box for a request to
 * Claude first (4.2.1), then what needs a person, who wrote, what waits in the
 * sections – then the visits, the recently edited content and the blocks for setting the site up.
 *
 * @var Kaleta\Core\App $app
 * @var array<string, class-string<Kaleta\Admin\Module>> $modules
 * @var array<string, array{0: int, 1: string}> $counts  label => [count, url], only what waits (never 0)
 * @var array{rows: list<array<string, mixed>>, calm: list<string>, recommendations: int} $attention what needs a person (Core\Attention)
 * @var list<array<string, mixed>> $enquiries the latest five
 * @var int $newEnquiries how many are new
 * @var list<array{druh: string, titulek: string, kdy: string, url: string, stav: string}> $edited
 * @var array<string, mixed>|null $ask "Ask Claude" (3.1), null without the Requests section or while Claude is not connected
 * @var array{url: string, admin: bool}|null $connect "Connect Claude" (3.5) until Claude is connected, or an administrator says Not now
 * @var list<array{nazev: string, popis: string, url: string, hotovo: bool}> $firstSteps the website's first steps (Admin\Kernel::firstSteps)
 * @var list<array{nazev: string, popis: string, url: string, hotovo: bool}> $officeSteps 3.45 (CPO 6): the office's first steps (Admin\Kernel::officeSteps)
 * @var string|null $confirmedSince the first day of browser-confirmed counting when older numbers exist (3.29.1, Front\Stats::confirmedSince)
 */
$icon = require __DIR__ . '/icons.php';
$stateClass = ['error' => 'pozornost-error', 'warning' => 'pozornost-warning', 'neutral' => 'pozornost-neutral'];
?>
<?php $quick = function () use ($app, $modules): void { ?>
	<p class="navigace-radek">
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
		<?= $app->view->render('admin/guide_link', ['url' => Kaleta\Admin\Guide::forScreen('', '', '', Kaleta\Core\Language::code())]) ?>
	</p>
<?php } ?>
<?php if ($ask !== null): // 4.2.1: always the first block – many people sign in only to write a request here ?>
<div class="prehled-uvod">
<?php endif ?>
<div class="prehled-hlavicka">
	<h1><?= e(t('Dashboard')) ?></h1>
<?php $quick() ?>
</div>
<?php if ($ask !== null): ?>
<?= $app->view->render('admin/ask_claude', ['app' => $app, 'ask' => $ask]) ?>
<?php // 4.3.3: where the buttons have no room beside the title they come after the box; only one of the two places is ever shown (image/admin.css) ?>
<?php $quick() ?>
</div>
<?php endif ?>
<?php if ($attention['rows'] !== []): ?>
<section class="pozornost" aria-labelledby="pozornost-nadpis">
	<h2 id="pozornost-nadpis"><?= e(t('Needs your attention')) ?></h2>
	<ul>
<?php foreach ($attention['rows'] as $r): ?>
		<li class="pozornost-radek <?= $stateClass[$r['state']] ?>" data-kind="<?= e($r['kind']) ?>"<?= isset($r['title']) ? ' title="' . e($r['title']) . '"' : '' ?>>
			<?php if ($r['state'] !== 'neutral'): ?><span class="pozornost-ikona"><?= $icon('stav-' . $r['state']) ?><span class="navod-skryte"><?= e($r['state'] === 'error' ? t('Problem') : t('Warning')) ?>:</span></span><?php endif ?>

			<p class="pozornost-text"><a href="<?= e($app->url($r['url'])) ?>"><?= e($r['text']) ?><?php if (isset($r['count'])): ?>: <strong><?= format_count($r['count']) ?></strong><?php endif ?></a><?php if (($r['details'] ?? '') !== ''): ?>

				<span class="smltxt"><?= e($r['details']) ?></span><?php endif ?></p>
<?php if (isset($r['action'])): ?>
			<form method="post" action="<?= e($app->url($r['action'])) ?>"><?= $app->session->csrfField() ?><input type="hidden" name="zpet" value="prehled"><button class="navigace" type="submit"><?= e($r['action_label']) ?></button></form>
<?php endif ?>
		</li>
<?php endforeach ?>
	</ul>
</section>
<?php elseif ($attention['calm'] !== []): $calm = $attention['calm']; ?>
<section aria-labelledby="pozornost-nadpis">
	<h2 class="navod-skryte" id="pozornost-nadpis"><?= e(t('Needs your attention')) ?></h2>
	<p class="pozornost-klid"><?= $icon('stav-ok') ?><strong><?= e(array_shift($calm)) ?></strong><?php foreach ($calm as $part): ?> <span><?= e($part) ?></span><?php endforeach ?><?php if ($attention['recommendations'] > 0): ?> <a href="<?= e($app->url('admin.php?module=status')) ?>"><?= e(t('Recommendations in System status: %d', $attention['recommendations'])) ?></a><?php endif ?></p>
</section>
<?php endif ?>
<?php // a site nobody has written to yet leads with its set-up ?>
<?php if (!empty($firstSteps) && $enquiries === []): ?>
<?= $app->view->render('admin/first_steps', ['app' => $app, 'title' => t('First steps'), 'steps' => $firstSteps, 'list' => '']) ?>
<?php endif ?>
<?php if ($enquiries !== []): ?>
<section class="prehled-poptavky" aria-labelledby="prehled-poptavky-nadpis">
	<div class="prehled-poptavky-hlava"><h2 id="prehled-poptavky-nadpis"><?= e(t('Latest enquiries')) ?></h2>
		<a href="<?= e($app->url('admin.php?module=enquiries')) ?>"><?= e(t('All enquiries')) ?><?= $newEnquiries > 0 ? ' (' . e(t('%d new', $newEnquiries)) . ')' : '' ?></a></div>
	<ul>
<?php foreach ($enquiries as $p):
    ['who' => $who, 'message' => $message] = Kaleta\Core\RecordTitle::enquiryParts($p);
    $new = (int) $p['stav'] === 0;
?>
		<li<?= $new ? ' class="nova"' : '' ?>><a href="<?= e($app->url('admin.php?module=enquiries&action=detail&id=' . (int) $p['idp'])) ?>">
			<span class="prehled-poptavky-kdo"><?= bdi($who) ?></span>
			<span class="<?= $new ? 'stitek stitek-koncept' : 'smltxt' ?>"><?= e(t(Kaleta\Admin\Modules\Enquiries::STATUSES[(int) $p['stav']] ?? 'read')) ?></span>
			<time class="smltxt" datetime="<?= e(str_replace(' ', 'T', (string) $p['datum'])) ?>"><?= e(format_date($p['datum'], true)) ?></time>
			<span class="smltxt prehled-poptavky-text"><?= $message !== '' ? bdi($message) : '—' ?></span>
		</a></li>
<?php endforeach ?>
	</ul>
</section>
<?php endif ?>
<?php if ($counts !== []): ?>
<div class="dlazdice prehled-dlazdice">
<?php foreach ($counts as $description => [$count, $url]): ?>
	<a class="dlazdice-polozka" href="<?= e($app->url($url)) ?>"><strong><?= format_count($count) ?></strong><span><?= e(t($description)) ?></span></a>
<?php endforeach ?>
</div>
<?php endif ?>
<?php // 4.0.5: from here on two blocks side by side on a large monitor (.dvojice, image/admin.css) ?>
<div class="dvojice">
<?php if (count($traffic) >= 2):
    // bar chart in plain SVG: one bar per day, height by visits
    $days = [];
    for ($i = 13; $i >= 0; $i--) { $days[date('Y-m-d', strtotime("-{$i} day"))] = 0; }
    foreach ($traffic as $n) { $days[$n['den']] = (int) $n['navstevy']; }
    $max = max(1, ...array_values($days));
    // 3.29.1: the day browser-confirmed counting started is marked, with the note of the Statistics screen, while the 14 days
    // shown reach across it (Front\Stats::spansSwitch) – the visits before it include some bots and the team's own visits
    $confirmedSince = Kaleta\Front\Stats::spansSwitch($confirmedSince ?? null, (string) array_key_first($days), (string) array_key_last($days)) ? $confirmedSince : null;
?>
<section class="prehled-graf" aria-label="<?= e(t('Visits in the last 14 days')) ?>">
	<h2><?= e(t('Visits in the last 14 days')) ?> <small><?= e(t('%s visits', format_count(array_sum($days)))) ?></small></h2>
	<svg viewBox="0 0 280 70" preserveAspectRatio="none" role="group" aria-label="<?= e(t('Visits in the last 14 days')) ?>"><?php /* 3.32 (U50): each bar an image with its text */ ?>
<?php $x = 0; foreach ($days as $day => $count): $v = max(1, (int) round($count / $max * 62));
    $dayLabel = t('%s: %s visits', format_date($day), $count) . ($day === $confirmedSince ? ' – ' . t('only visits confirmed by a browser count from this day') : ''); ?>
<?php if ($day === $confirmedSince): ?>
		<line class="prehled-zacatek" x1="<?= $x * 20 + 1 ?>" y1="0" x2="<?= $x * 20 + 1 ?>" y2="70" vector-effect="non-scaling-stroke" data-stats-confirmed-day="<?= e($day) ?>"></line>
<?php endif ?>
		<rect x="<?= $x * 20 + 2 ?>" y="<?= 66 - $v ?>" width="16" height="<?= $v ?>" rx="2" data-tip="<?= e($dayLabel) ?>" role="img" aria-label="<?= e($dayLabel) ?>" tabindex="0"></rect>
<?php $x++; endforeach ?>
	</svg>
<?php if ($confirmedSince !== null): ?>
	<p class="smltxt" data-stats-confirmed><?= e(t('From %s, only visits confirmed by a visitor’s browser are counted – bots, link previews and your own visits are left out. Earlier numbers include some of them.', format_date($confirmedSince))) ?></p>
<?php endif ?>
	<p class="smltxt"><a href="<?= e($app->url('admin.php?module=stats')) ?>"><?= e(t('Full statistics')) ?></a></p>
</section>
<?php endif ?>
<?php if ($edited !== []): ?>
<section class="prehled-upravene">
<h2><?= e(t('Recently edited')) ?></h2>
<div class="tab-obal">
<table class="vypis">
<thead><tr><th scope="col"><?= e(t('Název')) ?></th><th scope="col"><?= e(t('Druh')) ?></th><th scope="col"><?= e(t('Edited')) ?></th></tr></thead>
<tbody>
<?php foreach ($edited as $u): ?>
<tr>
	<td><a href="<?= e($u['url']) ?>"><?= e($u['titulek']) ?></a><?= $u['stav'] !== '' ? ' <span class="stitek stitek-koncept">' . e($u['stav']) . '</span>' : '' ?></td>
	<td><?= e($u['druh']) ?></td>
	<td class="cislo"><?= e(format_date($u['kdy'], true)) ?></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
</section>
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
