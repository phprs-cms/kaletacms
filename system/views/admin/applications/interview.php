<?php
/**
 * Plan or change an interview (4.0.8, Admin\InterviewActions::actionInterview): the date, start and length, the place
 * (a new one starts with the address from Business details), a video link and the colleagues taking part – any active
 * account; one without Applications sees the time, place and position, never the applicant. Saving sends nothing: the
 * next screen offers the e-mail. Native pickers, one column on a phone.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Applications $module
 * @var string $csrf
 * @var array<string, mixed> $a Core\Applications::get
 * @var array<string, mixed>|null $interview Core\Interviews::find, null = a new one
 * @var array{date: string, time: string, minutes: int, place: string, video_url: string, people: list<int>} $values
 * @var array<int, string> $colleagues who may take part: the active accounts (and a stored one blocked meanwhile)
 * @var array<int, string> $withSection the accounts that may open Applications
 * @var int $me
 * @var list<int> $lengths
 * @var array{0: string, 1: string} $days the days the picker offers (Core\Interviews::dateLimits)
 */
$id = (int) $a['id'];
$chosen = array_map('intval', $values['people']);
?>
<div class="zaznam-lista">
<a class="navigace" href="<?= e($module->url('detail', ['id' => $id])) ?>#interviews">← <?= e(Kaleta\Admin\Modules\Applications::personTitle($a)) ?></a>
</div>
<form class="formular pohovor-formular" method="post" action="<?= e($module->url('interview_save')) ?>" data-interview-form>
	<?= $csrf ?><input type="hidden" name="application" value="<?= $id ?>">
<?php if ($interview !== null): ?>
	<input type="hidden" name="id" value="<?= (int) $interview['id'] ?>"><input type="hidden" name="sequence" value="<?= (int) $interview['sequence'] ?>">
<?php endif ?>
	<div class="radek"><span class="popisek"><?= e(t('Applicant')) ?></span><div><strong><?= bdi(Kaleta\Admin\Modules\Applications::personTitle($a)) ?></strong></div></div>
	<div class="radek"><span class="popisek"><?= e(t('Position')) ?></span><div><?= (string) $a['job_title'] !== '' ? bdi((string) $a['job_title']) : '<span class="napoveda">' . e(t('No position')) . '</span>' ?></div></div>
	<div class="radek"><label for="pohovor-den"><?= e(t('Date')) ?></label><div><input class="textpole" type="date" id="pohovor-den" name="date" value="<?= e($values['date']) ?>" min="<?= e($days[0]) ?>" max="<?= e($days[1]) ?>" required></div></div>
	<div class="radek"><label for="pohovor-cas"><?= e(t('Start')) ?></label><div><input class="textpole" type="time" id="pohovor-cas" name="time" value="<?= e($values['time']) ?>" step="<?= (int) substr($values['time'], 3, 2) % 5 === 0 ? 300 : 60 ?>" required></div></div>
	<div class="radek"><label for="pohovor-delka"><?= e(t('Length')) ?></label><div><select id="pohovor-delka" name="minutes">
<?php foreach ($lengths as $minutes): ?>
		<option value="<?= $minutes ?>"<?= $minutes === (int) $values['minutes'] ? ' selected' : '' ?>><?= e(t('%d minutes', $minutes)) ?></option>
<?php endforeach ?>
	</select></div></div>
	<div class="radek"><label for="pohovor-misto"><?= e(t('Place')) ?></label><div><input class="textpole siroke" type="text" id="pohovor-misto" name="place" maxlength="200" value="<?= e($values['place']) ?>" aria-describedby="pohovor-misto-napoveda">
		<span class="napoveda" id="pohovor-misto-napoveda"><?= e(t('Colleagues without access to Applications see this too – do not write the applicant\'s name here.')) ?></span></div></div>
	<div class="radek"><label for="pohovor-video"><?= e(t('Video link')) ?></label><div><input class="textpole siroke" type="url" id="pohovor-video" name="video_url" maxlength="500" placeholder="https://" value="<?= e($values['video_url']) ?>" aria-describedby="pohovor-video-napoveda">
		<span class="napoveda" id="pohovor-video-napoveda"><?= e(t('Starts with https://')) ?></span></div></div>
	<div class="radek"><span class="popisek" id="pohovor-lide"><?= e(t('Colleagues taking part')) ?></span><div class="pohovor-lide" role="group" aria-labelledby="pohovor-lide" data-interview-people>
<?php foreach ($colleagues as $user => $name): ?>
		<label><input type="checkbox" name="people[]" value="<?= (int) $user ?>"<?= in_array((int) $user, $chosen, true) ? ' checked' : '' ?>> <?= e((int) $user === $me ? t('Me (%s)', $name) : $name) ?><?php if (!isset($withSection[$user])): ?> <small class="napoveda"><?= e(t('without access to Applications – sees the time, place and position, not the applicant')) ?></small><?php endif ?></label>
<?php endforeach ?>
	</div></div>
	<p class="tlacitka"><button class="tl" type="submit"><?= e(t('Save the interview')) ?></button></p>
	<p class="napoveda"><?= e(t('Nothing is sent yet. On the next screen you can write to the applicant.')) ?></p>
</form>
