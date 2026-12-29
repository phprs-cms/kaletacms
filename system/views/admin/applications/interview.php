<?php
/**
 * Plan or change an interview (4.0.8, Admin\InterviewActions::actionInterview): in person or online (4.7.0) with
 * the address (a new one starts with the one from Business details) or the link of the call – the styles show only the field
 * of the chosen type and the server saves only that one –, the date, start and length, and the colleagues taking part – any active
 * account; one without Applications sees the time, place and position, never the applicant. Saving sends nothing: the
 * next screen offers the e-mail. The start is the shared 24-hour field (Admin\TimeField).
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Applications $module
 * @var string $csrf
 * @var array<string, mixed> $a Core\Applications::get
 * @var array<string, mixed>|null $interview Core\Interviews::find, null = a new one
 * @var array{date: string, time: string, minutes: int, where: string, place: string, video_url: string, people: list<int>} $values
 * @var array<string, string> $types the offered types (Core\Interviews::TYPES; "both" only for an interview that has both)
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
	<div class="radek"><span class="popisek" id="pohovor-typ"><?= e(t('Type of the interview')) ?></span><div class="pohovor-typ" role="radiogroup" aria-labelledby="pohovor-typ">
<?php foreach ($types as $type => $label): ?>
		<label><input type="radio" name="where" value="<?= e($type) ?>"<?= $type === $values['where'] ? ' checked' : '' ?>> <?= e(t($label)) ?></label>
<?php endforeach ?>
	</div></div>
	<div class="radek pohovor-adresa"><label for="pohovor-misto"><?= e(t('Address of the meeting')) ?></label><div><input class="textpole siroke" type="text" id="pohovor-misto" name="place" maxlength="200" value="<?= e($values['place']) ?>" aria-describedby="pohovor-misto-napoveda">
		<span class="napoveda" id="pohovor-misto-napoveda"><?= e(t('Colleagues without access to Applications see this too – do not write the applicant\'s name here.')) ?></span></div></div>
	<div class="radek pohovor-odkaz"><label for="pohovor-video"><?= e(t('Link of the call')) ?></label><div><input class="textpole siroke" type="text" inputmode="url" id="pohovor-video" name="video_url" maxlength="500" placeholder="https://" value="<?= e($values['video_url']) ?>" aria-describedby="pohovor-video-napoveda">
		<span class="napoveda" id="pohovor-video-napoveda"><?= e(t('The link that opens the call, for example from Teams, Google Meet or Zoom. It starts with https://.')) ?></span></div></div>
	<div class="radek"><span class="popisek" id="pohovor-kdy"><?= e(t('When')) ?></span><div class="pohovor-termin" role="group" aria-labelledby="pohovor-kdy">
		<div><label for="pohovor-den"><?= e(t('Date')) ?></label><input class="textpole" type="date" id="pohovor-den" name="date" value="<?= e($values['date']) ?>" min="<?= e($days[0]) ?>" max="<?= e($days[1]) ?>" required></div>
		<div><label for="pohovor-cas"><?= e(t('Start')) ?></label><?= Kaleta\Admin\TimeField::html('time', $values['time'], ['id' => 'pohovor-cas', 'required' => true]) ?></div>
		<div><label for="pohovor-delka"><?= e(t('Length')) ?></label><select id="pohovor-delka" name="minutes">
<?php foreach ($lengths as $minutes): ?>
			<option value="<?= $minutes ?>"<?= $minutes === (int) $values['minutes'] ? ' selected' : '' ?>><?= e(t('%d minutes', $minutes)) ?></option>
<?php endforeach ?>
		</select></div>
		<output class="pohovor-konec" for="pohovor-cas pohovor-delka" data-interview-end></output>
	</div></div>
	<div class="radek"><span class="popisek" id="pohovor-lide"><?= e(t('Colleagues taking part')) ?></span><div class="pohovor-lide" role="group" aria-labelledby="pohovor-lide" data-interview-people>
<?php foreach ($colleagues as $user => $name): ?>
		<label><input type="checkbox" name="people[]" value="<?= (int) $user ?>"<?= in_array((int) $user, $chosen, true) ? ' checked' : '' ?>> <?= e((int) $user === $me ? t('Me (%s)', $name) : $name) ?><?php if (!isset($withSection[$user])): ?> <small class="napoveda"><?= e(t('without access to Applications – sees the time, place and position, not the applicant')) ?></small><?php endif ?></label>
<?php endforeach ?>
	</div></div>
	<p class="tlacitka"><button class="tl" type="submit"><?= e(t('Save the interview')) ?></button></p>
	<p class="napoveda"><?= e(t('Nothing is sent yet. On the next screen you can write to the applicant.')) ?></p>
</form>
