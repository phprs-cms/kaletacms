<?php
/**
 * The calendar of interviews (4.0.8, the tab Interviews, Admin\InterviewActions::actionInterviews): a week (the default)
 * or a month, filtered by the position and the colleague taking part – a plain GET form, no script. Each entry: the time
 * and the applicant, the position and the colleagues below, a link to the application; a mark when the applicant does
 * not know yet, "decided" muted for a decided application. Cancelled interviews are not shown. On a phone the grid is
 * a list of the days with an interview (the month table of the fleet calendar).
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Applications $module
 * @var string $scale week | month
 * @var array{weeks: list<list<array<string, mixed>>>, previous: string, next: string} $grid Core\Interviews::week or Fleet\Calendar::month
 * @var int $count interviews shown
 * @var string $today
 * @var string $job '' | 'none' | item id
 * @var string $person '' | 'me' | user id
 * @var list<array{job_item_id: ?int, job_title: string, open: int, all: int}> $jobs
 * @var array<int, string> $colleagues
 * @var array<int, string> $names
 * @var bool $admin
 */
use Kaleta\Core\Applications;
use Kaleta\Core\Interviews;

$weekdays = [t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri'), t('Sat'), t('Sun')];
$filter = array_filter(['job' => $job, 'person' => $person], fn (string $v): bool => $v !== '');
$first = $grid['weeks'][0][0]['date'];
$last = end($grid['weeks'])[6]['date'];
if ($scale === 'month') {
    $title = Kaleta\Core\ReportPage::monthName($grid['month']);
    $previous = ['view' => 'month', 'date' => $grid['previous'] . '-01'];
    $next = ['view' => 'month', 'date' => $grid['next'] . '-01'];
    $current = $grid['month'] . '-01';
} else {
    $title = format_date($first) . ' – ' . format_date($last);
    $previous = ['date' => $grid['previous']];
    $next = ['date' => $grid['next']];
    $current = $first;
}
?>
<?= $app->view->render('admin/applications/tabs', ['module' => $module, 'current' => 'interviews', 'admin' => $admin]) ?>
<div class="pohovory-lista" data-interviews-calendar="<?= e($scale) ?>">
	<nav class="zalozky pohovory-pohled" aria-label="<?= e(t('View')) ?>">
		<a href="<?= e($module->url('interviews', ['date' => $current] + $filter)) ?>"<?= $scale === 'week' ? ' class="aktivni" aria-current="true"' : '' ?>><?= e(t('Week')) ?></a>
		<a href="<?= e($module->url('interviews', ['view' => 'month', 'date' => $current] + $filter)) ?>"<?= $scale === 'month' ? ' class="aktivni" aria-current="true"' : '' ?>><?= e(t('Month')) ?></a>
	</nav>
	<nav class="flotila-mesice" aria-label="<?= e($scale === 'month' ? t('Month') : t('Week')) ?>">
		<a class="navigace" href="<?= e($module->url('interviews', $previous + $filter)) ?>" rel="prev">← <span class="navod-skryte"><?= e($scale === 'month' ? t('Previous month') : t('Previous week')) ?></span></a>
		<h2><?= e($title) ?></h2>
		<a class="navigace" href="<?= e($module->url('interviews', $next + $filter)) ?>" rel="next"><span class="navod-skryte"><?= e($scale === 'month' ? t('Next month') : t('Next week')) ?></span> →</a>
		<a class="navigace" href="<?= e($module->url('interviews', ($scale === 'month' ? ['view' => 'month'] : []) + $filter)) ?>" data-interviews-today><?= e(t('Today')) ?></a>
	</nav>
	<form class="hromadne pohovory-filtr" method="get" action="<?= e($app->url('admin.php')) ?>" data-interviews-filter>
		<input type="hidden" name="module" value="applications"><input type="hidden" name="action" value="interviews">
<?php if ($scale === 'month'): ?>
		<input type="hidden" name="view" value="month">
<?php endif ?>
		<input type="hidden" name="date" value="<?= e($current) ?>">
		<label><?= e(t('Position')) ?> <select name="job"><option value=""><?= e(t('all')) ?></option>
<?php foreach ($jobs as $j): $value = $j['job_item_id'] !== null ? (string) $j['job_item_id'] : 'none'; ?>
			<option value="<?= e($value) ?>"<?= $job === $value ? ' selected' : '' ?>><?= e($j['job_item_id'] !== null ? ($j['job_title'] !== '' ? $j['job_title'] : t('Position #%d', $j['job_item_id'])) : t('No position')) ?></option>
<?php endforeach ?>
		</select></label>
		<label><?= e(t('Colleague')) ?> <select name="person"><option value=""><?= e(t('all')) ?></option><option value="me"<?= $person === 'me' ? ' selected' : '' ?>><?= e(t('Me')) ?></option>
<?php foreach ($colleagues as $user => $name): ?>
			<option value="<?= (int) $user ?>"<?= $person === (string) $user ? ' selected' : '' ?>><?= e($name) ?></option>
<?php endforeach ?>
		</select></label>
		<button class="navigace" type="submit"><?= e(t('Show')) ?></button>
	</form>
</div>
<?php if ($count === 0): ?>
<?= $app->view->render('admin/empty', ['icon' => 'rezervace', 'heading' => $scale === 'month' ? t('No interviews in this month.') : t('No interviews in this week.'),
    'text' => t('Plan one on an application.'), 'action' => [$module->url('list'), t('Applications')]]) ?>
<?php endif ?>
<div class="tab-obal"><table class="flotila-kalendar pohovory-kalendar<?= $scale === 'week' ? ' pohovory-tyden' : '' ?>" data-interviews-count="<?= $count ?>">
<caption class="navod-skryte"><?= e(t('Interviews: %s', $title)) ?></caption>
<thead><tr><?php foreach ($weekdays as $name): ?><th scope="col"><?= e($name) ?></th><?php endforeach ?></tr></thead>
<tbody>
<?php $now = Kaleta\Core\Clock::now(); foreach ($grid['weeks'] as $week): ?>
<tr>
<?php foreach ($week as $day): ?>
	<td class="<?= $day['in_month'] ? '' : 'flotila-mimo' ?><?= $day['today'] ? ' flotila-dnes-den' : '' ?><?= $day['events'] !== [] ? ' flotila-ma' : '' ?>"<?= $day['today'] ? ' aria-current="date"' : '' ?>>
		<span class="flotila-den"><span class="navod-skryte"><?= e(format_date($day['date'])) ?></span><span aria-hidden="true"><?= $scale === 'week' ? e(format_date($day['date'])) : $day['day'] ?></span></span>
<?php if ($day['events'] !== []): ?>
		<ul>
<?php foreach ($day['events'] as $ev):
	$decided = in_array((string) $ev['application_status'], Applications::DECIDED, true);
	$knows = in_array(Interviews::applicantState($ev), ['sent', 'known'], true);
	$ahead = (string) $ev['starts_at'] > $now; // review of 4.0.8: a past interview carries no warning nobody can act on
	$who = trim((string) $ev['name']) !== '' ? (string) $ev['name'] : t('Application #%s', (string) $ev['application_id']); ?>
			<li class="pohovor-polozka<?= $decided ? ' pohovor-rozhodnuto' : '' ?>" data-interview="<?= (int) $ev['id'] ?>">
				<a href="<?= e($module->url('detail', ['id' => (int) $ev['application_id']])) ?>#interview-<?= (int) $ev['id'] ?>"><strong><?= e(substr((string) $ev['starts_at'], 11, 5)) ?></strong> <?= bdi($who) ?><?php if (!$knows && !$decided && $ahead): ?> <span class="pohovor-znacka" title="<?= e(Interviews::applicantLabel($ev)) ?>" data-interview-unaware><span aria-hidden="true">!</span><span class="navod-skryte"><?= e(Interviews::applicantLabel($ev)) ?></span></span><?php endif ?></a>
				<span class="pohovor-pozice"><?= $decided ? e(t('decided')) . ' · ' : '' ?><?= (string) $ev['job_title'] !== '' ? bdi((string) $ev['job_title']) : e(t('No position')) ?></span>
<?php if ((string) $ev['place'] !== '' || (string) $ev['video_url'] !== ''): ?>
				<span class="pohovor-misto" data-interview-where><?= (string) $ev['place'] !== '' ? bdi((string) $ev['place']) : '' ?><?= (string) $ev['place'] !== '' && (string) $ev['video_url'] !== '' ? ' · ' : '' ?><?= (string) $ev['video_url'] !== '' ? e(t('Video call')) : '' ?></span>
<?php endif ?>
				<span class="pohovor-lide-kratce"><?= e(implode(', ', array_map(fn (int $user): string => $names[$user] ?? '', $ev['people']))) ?></span>
<?php if ($ahead && !$decided): ?>
				<a class="pohovor-zmenit" href="<?= e($module->url('interview', ['id' => (int) $ev['id']])) ?>" data-interview-change><?= e(t('Change')) ?><span class="navod-skryte"> – <?= bdi($who) ?></span></a>
<?php endif ?>
			</li>
<?php endforeach ?>
		</ul>
<?php endif ?>
	</td>
<?php endforeach ?>
</tr>
<?php endforeach ?>
</tbody></table></div>
