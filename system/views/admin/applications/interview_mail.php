<?php
/**
 * The e-mail to the applicant about an interview (4.0.8, Admin\InterviewActions::actionInterviewMail): an invitation, a
 * change or a cancellation, prefilled in the applicant's language and editable, with the calendar file attached. The
 * conflict warnings come first. Without an address only "The applicant already knows"; without SMTP the text to copy, the
 * calendar file to download and "The applicant already knows". A second form records that the applicant already knows.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Applications $module
 * @var string $csrf
 * @var array<string, mixed> $interview Core\Interviews::find
 * @var array{kind: string, to: string, subject: string, text: string, status_after: ?string} $mail Core\InterviewMail::compose (or a refused one as written)
 * @var list<string> $warnings Core\Interviews::conflicts
 * @var string|null $blocked why the site cannot send (no SMTP, no sender); null = it can
 * @var string $replyTo the signed-in user's e-mail – the Reply-To
 * @var bool $hasSignature
 */
use Kaleta\Core\Applications;

$id = (int) $interview['id'];
$applicationId = (int) $interview['application_id'];
$who = trim((string) $interview['name']) !== '' ? (string) $interview['name'] : t('Application #%s', (string) $applicationId);
$numbers = '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="sequence" value="' . (int) $interview['sequence'] . '"><input type="hidden" name="told_count" value="' . (int) $interview['told_count'] . '">';
$where = implode(' · ', array_filter([trim((string) $interview['place']), trim((string) $interview['video_url'])]));
?>
<div class="zaznam-lista">
<a class="navigace" href="<?= e($module->url('detail', ['id' => $applicationId])) ?>#interviews">← <?= bdi($who) ?></a>
</div>
<div class="pohovor-email" data-interview-mail="<?= e($mail['kind']) ?>">
<?php if ($warnings !== []): ?>
<div class="hlaska hlaska-varovani" data-interview-warnings>
<?php foreach ($warnings as $warning): ?>
	<p><?= e($warning) ?></p>
<?php endforeach ?>
	<p><a href="<?= e($module->url('interview', ['id' => $id])) ?>"><?= e(t('Change the time')) ?></a></p>
</div>
<?php endif ?>
<p class="pohovor-souhrn"><strong><?= e(format_date_long((string) $interview['starts_at']) . ', ' . substr((string) $interview['starts_at'], 11, 5) . '–' . substr((string) $interview['ends_at'], 11, 5)) ?></strong><?= $where !== '' ? ' · ' . bdi($where) : '' ?><?= $mail['kind'] === 'cancellation' ? ' · <span class="stitek stitek-chyba">' . e(t('Cancelled')) . '</span>' : '' ?></p>
<?php if ($mail['to'] === ''): ?>
<p class="hlaska" data-interview-no-address><?= e(t('This application has no e-mail address – call the applicant, then press the button below.')) ?></p>
<?php elseif ($blocked !== null): ?>
<p class="hlaska" data-interview-no-smtp><?= $module->hint(t($blocked)) ?></p>
<div class="formular">
	<div class="radek"><span class="popisek"><?= e(t('Recipient')) ?></span><div><a href="mailto:<?= e($mail['to']) ?>"><?= bdi($mail['to']) ?></a></div></div>
	<div class="radek"><label for="pohovor-kopie-predmet"><?= e(t('Subject')) ?></label><div><input class="textpole siroke" type="text" id="pohovor-kopie-predmet" readonly value="<?= e($mail['subject']) ?>"></div></div>
	<div class="radek"><label for="pohovor-kopie-text"><?= e(t('Text')) ?></label><div><textarea class="textbox" id="pohovor-kopie-text" rows="14" readonly><?= e($mail['text']) ?></textarea>
		<span class="napoveda"><?= e(t('Copy the text into your own mail program and attach the calendar file.')) ?></span></div></div>
	<p class="tlacitka"><a class="navigace" href="<?= e($module->url('interview_ics', ['id' => $id])) ?>" data-interview-ics><?= e(t('Download the calendar file')) ?></a></p>
</div>
<?php else: ?>
<form class="formular" method="post" action="<?= e($module->url('interview_send')) ?>" data-interview-send data-potvrdit="<?= e(t('Send this e-mail to %s now? It goes out as a real e-mail and cannot be taken back.', $mail['to'])) ?>">
	<?= $csrf ?><?= $numbers ?>
	<div class="radek"><span class="popisek"><?= e(t('Recipient')) ?></span><div><strong><?= bdi($mail['to']) ?></strong></div></div>
	<div class="radek"><label for="pohovor-predmet"><?= e(t('Subject')) ?></label><div><input class="textpole siroke" type="text" id="pohovor-predmet" name="subject" maxlength="<?= Kaleta\Core\EnquiryReply::MAX_SUBJECT ?>" value="<?= e($mail['subject']) ?>" required></div></div>
	<div class="radek"><label for="pohovor-text"><?= e(t('Text')) ?></label><div><textarea class="textbox" id="pohovor-text" name="text" rows="14" maxlength="<?= Kaleta\Core\EnquiryReply::MAX_TEXT ?>" required><?= e($mail['text']) ?></textarea>
		<span class="napoveda"><?= $module->hint(match (true) {
		    $replyTo === '' => t('Sent from the site’s address. Your account has no e-mail, so the applicant’s answer goes to the site’s reply address – add yours in My account.'),
		    $hasSignature => t('Sent from the site’s address; when the applicant answers, it comes to you (%s). Your e-mail signature from My account is added below the text.', $replyTo),
		    default => t('Sent from the site’s address; when the applicant answers, it comes to you (%s). You have no e-mail signature yet, so the reply goes without one – see My account → My e-mail signature.', $replyTo),
		}) ?></span></div></div>
	<div class="radek"><span class="popisek"><?= e(t('Attached')) ?></span><div><?= e(t('Attached: interview.ics – the applicant adds the interview to their calendar.')) ?></div></div>
	<p class="napoveda" data-interview-status-after><?= e($mail['status_after'] !== null ? t('After sending, the status changes to Invited to interview – also when the e-mail has to wait in the mail queue.')
	    : t('The status stays %s.', t(Applications::STATUS_LABELS[(string) $interview['application_status']] ?? (string) $interview['application_status']))) ?></p>
	<p class="tlacitka"><button class="tl" type="submit"><?= e(t('Send the e-mail')) ?></button> <a class="navigace" href="<?= e($module->url('detail', ['id' => $applicationId])) ?>#interviews"><?= e(t('Not now')) ?></a></p>
</form>
<?php endif ?>
<form class="formular pohovor-vi" method="post" action="<?= e($module->url('interview_told')) ?>" data-interview-told>
	<?= $csrf ?><?= $numbers ?>
	<p><button class="navigace" type="submit"><?= e(t('The applicant already knows')) ?></button></p>
	<p class="napoveda"><?= e(t('By phone, in person, or the change does not matter to them. Nothing is sent.')) ?><?= $mail['status_after'] !== null ? ' ' . e(t('The status changes to Invited to interview.')) : '' ?></p>
<?php if ($mail['to'] === '' || $blocked !== null): ?>
	<p><a href="<?= e($module->url('detail', ['id' => $applicationId])) ?>#interviews"><?= e(t('Not now')) ?></a></p>
<?php endif ?>
</form>
</div>
