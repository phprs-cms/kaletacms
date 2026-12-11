<?php
/**
 * The interviews of an application (4.0.8, Admin\InterviewActions::interviewPanel) – a panel of the detail's main column:
 * the coming ones first, each with its time, place, video link, the colleagues taking part, one label of its own (Planned,
 * Cancelled, Past – never "took place"), what the applicant knows, the warnings worked out now and its buttons; the earlier
 * ones folded. Nothing here sends anything: Write to the applicant opens the e-mail first. 4.0.9: the latest past interview
 * of an application still invited offers Move to Interview (the status action; the folded list is then open). The button
 * names its interview (advance), so a click from an old page changes nothing (Applications::ADVANCE_STALE).
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Applications $module
 * @var string $csrf
 * @var array<string, mixed> $a Core\Applications::get
 * @var array{coming: list<array<string, mixed>>, earlier: list<array<string, mixed>>, names: array<int, string>, next: ?string, advance: ?int} $interviews
 */
use Kaleta\Core\Applications;

$id = (int) $a['id'];
$decided = in_array((string) $a['status'], Applications::DECIDED, true);
$states = ['planned' => t('Planned'), 'cancelled' => t('Cancelled'), 'past' => t('Past')];
$when = fn (array $i): string => format_date_long((string) $i['starts_at']) . ', ' . substr((string) $i['starts_at'], 11, 5) . '–' . substr((string) $i['ends_at'], 11, 5);
$item = function (array $i) use ($module, $csrf, $states, $when, $interviews): void { ?>
	<li class="pohovor<?= $i['state'] !== 'planned' ? ' pohovor-jiny' : '' ?>" id="interview-<?= (int) $i['id'] ?>" data-interview="<?= (int) $i['id'] ?>" data-interview-state="<?= e($i['state']) ?>">
		<p class="pohovor-kdy"><strong><?= e($when($i)) ?></strong> <span class="stitek<?= $i['state'] === 'planned' ? ' stitek-vydano' : '' ?>" data-interview-label><?= e($states[$i['state']]) ?></span></p>
<?php if ((string) $i['place'] !== '' || (string) $i['video_url'] !== ''): ?>
		<p class="pohovor-kde"><?= (string) $i['place'] !== '' ? bdi((string) $i['place']) : '' ?><?= (string) $i['place'] !== '' && (string) $i['video_url'] !== '' ? ' · ' : '' ?><?php if ((string) $i['video_url'] !== ''): ?><a href="<?= e((string) $i['video_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('Video call')) ?></a><?php endif ?></p>
<?php endif ?>
		<p class="pohovor-kdo"><?= e(t('Taking part: %s', implode(', ', array_map(fn (int $user): string => $interviews['names'][$user] ?? '', $i['people'])))) ?></p>
<?php if ($i['applicant'] !== ''): ?>
		<p class="pohovor-uchazec<?= in_array(Kaleta\Core\Interviews::applicantState($i), ['sent', 'known'], true) ? '' : ' pohovor-nevi' ?>" data-interview-applicant="<?= e(Kaleta\Core\Interviews::applicantState($i)) ?>"><?= e($i['applicant']) ?></p>
<?php endif ?>
<?php foreach ($i['warnings'] as $warning): ?>
		<p class="hlaska hlaska-varovani pohovor-varovani" data-interview-warning><?= e($warning) ?></p>
<?php endforeach ?>
<?php if ($i['write'] || $i['cancel'] || $i['advance']): ?>
		<div class="pohovor-akce">
<?php if ($i['write']): ?>
			<a class="tl" href="<?= e($module->url('interview_mail', ['id' => (int) $i['id']])) ?>" data-interview-write><?= e(t('Write to the applicant')) ?></a>
<?php endif ?>
<?php if ($i['change']): ?>
			<a class="navigace" href="<?= e($module->url('interview', ['id' => (int) $i['id']])) ?>" data-interview-change><?= e(t('Change')) ?></a>
<?php endif ?>
<?php if ($i['cancel']): ?>
			<form method="post" action="<?= e($module->url('interview_cancel')) ?>" data-interview-cancel data-potvrdit="<?= e(t('Cancel this interview? Nothing is sent – on the next screen you can tell the applicant.')) ?>">
				<?= $csrf ?><input type="hidden" name="id" value="<?= (int) $i['id'] ?>"><input type="hidden" name="sequence" value="<?= (int) $i['sequence'] ?>">
				<button class="navigace nebezpecne" type="submit"><?= e(t('Cancel the interview')) ?></button>
			</form>
<?php endif ?>
<?php if ($i['advance']): ?>
			<form method="post" action="<?= e($module->url('status')) ?>" data-interview-advance>
				<?= $csrf ?><input type="hidden" name="id" value="<?= (int) $i['application_id'] ?>"><input type="hidden" name="status" value="interview"><input type="hidden" name="advance" value="<?= (int) $i['id'] ?>">
				<button class="tl" type="submit"><?= e(t('Move to Interview')) ?></button>
			</form>
<?php endif ?>
		</div>
<?php endif ?>
	</li>
<?php };
?>
<section class="zaznam-panel pohovory-panel" id="interviews" aria-labelledby="uchazec-pohovory" data-interviews-panel>
<h2 id="uchazec-pohovory"><?= e(t('Interviews')) ?></h2>
<?php if ($decided && $interviews['next'] !== null): ?>
<p class="hlaska hlaska-varovani" data-interview-decided><?= e(t('This application is decided, but an interview is still planned for %s. The colleagues no longer see it in My work and get no reminder. Cancel it, and tell the applicant.', format_date($interviews['next'], true))) ?></p>
<?php endif ?>
<?php if ($interviews['coming'] === []): ?>
<p class="napoveda" data-interviews-none><?= e(t('No interview planned yet.')) ?></p>
<?php else: ?>
<ol class="pohovory">
<?php foreach ($interviews['coming'] as $i) { $item($i); } ?>
</ol>
<?php endif ?>
<?php if (!$decided): ?>
<p class="tlacitka"><a class="<?= $interviews['coming'] === [] ? 'tl' : 'navigace' ?>" href="<?= e($module->url('interview', ['application' => $id])) ?>" data-interview-plan><?= e(t('Plan an interview')) ?></a></p>
<?php endif ?>
<?php if ($interviews['earlier'] !== []): ?>
<details class="pohovory-drive" data-interviews-earlier<?= $interviews['advance'] !== null ? ' open' : '' ?>><summary><?= e(t('Earlier')) ?> <small><?= format_count(count($interviews['earlier'])) ?></small></summary>
<ol class="pohovory">
<?php foreach ($interviews['earlier'] as $i) { $item($i); } ?>
</ol>
</details>
<?php endif ?>
</section>
