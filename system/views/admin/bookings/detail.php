<?php
/**
 * One booking (3.0): the appointment, the customer, done / did not come / cancel, anonymise.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Bookings $module
 * @var string $csrf
 * @var array<string, mixed> $b
 * @var DateTimeImmutable $deadline until when the customer may cancel by the link
 * @var list<array{id: int, starts_at: string, ends_at: string}> $proposals times already proposed to the customer (pending)
 * @var array<string, mixed>|null $contactBox the customer of the booking (3.28, Admin\Modules\Contacts::box); null without Customers
 * @var list<string> $free free times of this person to propose from, "YYYY-MM-DD HH:MM" (pending)
 * @var list<bool> $away 3.49 B: the person is away (an absence of the linked account) – the booking first, then each proposed time
 */
use Kaleta\Core\Booking;

?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url('', $filter = $module->rememberedFilter())) ?>">← <?= e($filter === [] ? t('All bookings') : t('Back to the list')) ?></a></p>
<div class="formular">
<dl class="poptavka">
	<dt><?= e(t('When')) ?></dt><dd><strong><?= e(Booking::when((string) $b['starts_at'], (string) $b['ends_at'])) ?></strong><?= $away[0] ?? false ? ' <span class="stitek stitek-koncept" data-booking-away>' . e(t('the person is away')) . '</span>' : '' ?></dd>
	<dt><?= e(t('Service')) ?></dt><dd><?= e((string) ($b['service'] ?? '')) ?></dd>
	<dt><?= e(t('Person')) ?></dt><dd><?= e((string) ($b['staff'] ?? '')) ?></dd>
	<dt><?= e(t('Status')) ?></dt><dd><?= e(t(Booking::STATUSES[Booking::shownStatus($b)] ?? $b['status'])) ?><?= $b['cancelled_at'] !== null ? ' · ' . e(format_date((string) $b['cancelled_at'], true)) . ' (' . e(t(match ((string) $b['cancelled_by']) { 'customer' => 'by the customer', 'claude' => 'by Claude', 'expired' => 'closed by Kaleta, the customer got no e-mail', default => 'in the administration' })) . ')' : '' ?></dd>
<?php if ($b['anonymised_at'] !== null): ?>
	<dt><?= e(t('Anonymised')) ?></dt><dd><?= e(format_date((string) $b['anonymised_at'], true)) ?> · <?= e(t('the row stays for statistics without the person')) ?></dd>
<?php else: ?>
	<dt><?= e(t('Full name')) ?></dt><dd><?= e((string) $b['name']) ?></dd>
	<dt><?= e(t('Email')) ?></dt><dd><?= (string) $b['email'] !== '' ? '<a href="mailto:' . e((string) $b['email']) . '">' . e((string) $b['email']) . '</a>' : '<span class="napoveda">—</span>' ?></dd>
	<dt><?= e(t('Phone')) ?></dt><dd><?= (string) $b['phone'] !== '' ? '<a href="tel:' . e(preg_replace('/[^+\d]/', '', (string) $b['phone']) ?? '') . '">' . e((string) $b['phone']) . '</a>' : '<span class="napoveda">—</span>' ?></dd>
	<dt><?= e(t('Note')) ?></dt><dd><?= (string) $b['note'] !== '' ? nl2br(e((string) $b['note'])) : '<span class="napoveda">—</span>' ?></dd>
<?php endif ?>
	<dt><?= e(t('Booked')) ?></dt><dd><?= e(format_date((string) $b['created_at'], true)) ?><?= (string) $b['source'] !== '' ? ' · ' . ($b['source'] === 'admin' ? e(t('in the administration')) : '<a href="' . e((string) $b['source']) . '" target="_blank" rel="noopener">' . e((string) $b['source']) . '</a>') : '' ?></dd>
<?php if ($b['status'] === 'confirmed'): ?>
	<dt><?= e(t('Reminder')) ?></dt><dd><?= e(match (true) { Booking::reminderSent($b) => t('sent %s', format_date((string) $b['reminded_at'], true)), $b['reminded_at'] !== null => t('not needed – the confirmation went out shortly before the appointment'), default => t('not yet') }) ?> · <?= e(t('the customer may cancel online until %s', format_date($deadline, true))) ?></dd>
<?php endif ?>
</dl>
<?php if ($contactBox !== null): /* 3.28: the customer this booking belongs to */ ?>
<?= $app->view->render('admin/contact_box', ['csrf' => $csrf, 'box' => $contactBox]) ?>
<?php endif ?>
<?php if ($b['status'] === 'pending'): ?>
<?php
$passed = Booking::timePassed($b); // 4.0.6: too late to accept; other times and Decline stay
$canPropose = (string) $b['email'] !== '' && $free !== [];
$passedText = match (true) { // only what this page offers
    $canPropose => t('The time of this request has passed, so it can no longer be accepted – propose other times or decline the request.'),
    (string) $b['email'] === '' => t('The time of this request has passed, so it can no longer be accepted. You can still decline it.'),
    default => t('The time of this request has passed, so it can no longer be accepted. You can still decline it.') . ' ' . t('There is no free time to propose in the next three weeks.'),
};
?>
<?php if ($passed): ?>
<p class="hlaska hlaska-varovani" data-booking-passed><?= e($passedText) ?><?= array_filter($proposals, fn (array $p): bool => !Booking::timePassed($p)) !== [] ? ' ' . e(t('The customer can still pick a proposed time that is ahead.')) : ' ' . e(t('A day after its time, or after the last proposed one, Kaleta closes the request without an e-mail to the customer.')) ?></p>
<?php else: ?>
<p class="napoveda"><?= $b['hold_until'] !== null ? e(strtotime((string) $b['hold_until']) > time() ? t('The time is held until %s.', format_date((string) $b['hold_until'], true)) : t('The hold ran out on %s – the time is free for others, but you can still answer.', format_date((string) $b['hold_until'], true))) : '' ?></p>
<?php endif ?>
<?php if ($proposals !== []): ?>
<p><strong><?= e(t('Proposed to the customer')) ?>:</strong> <?= implode(' · ', array_map(fn (array $p, int $i): string => e(Booking::when($p['starts_at'], $p['ends_at'])) . (($away[$i + 1] ?? false) ? ' <span class="stitek stitek-koncept" data-booking-away>' . e(t('the person is away')) . '</span>' : '') . (Booking::timePassed($p) ? ' <span class="stitek stitek-koncept" data-proposal-passed>' . e(t('time has passed')) . '</span>' : ''), $proposals, array_keys($proposals))) ?></p>
<?php endif ?>
<?php if (!$passed): ?>
<form class="vradku" method="post" action="<?= e($module->url('confirm')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
	<button class="tl" type="submit"><?= e(t('Accept')) ?></button> <span class="napoveda"><?= e(t('The customer gets the confirmation with the calendar and cancel links.')) ?></span>
</form>
<?php endif ?>
<form class="formular" method="post" action="<?= e($module->url('decline')) ?>" data-potvrdit="<?= e(t('Decline the request? The customer will get an e-mail.')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
	<div class="radek"><label for="decline-message"><?= e(t('Personal message (optional)')) ?></label><div><textarea class="textpole siroke" id="decline-message" name="message" rows="3" maxlength="1000"></textarea></div></div>
	<p class="tlacitka"><button class="navigace nebezpecne" type="submit"><?= e(t('Decline')) ?></button></p>
</form>
<?php if ($canPropose): ?>
<form class="formular" method="post" action="<?= e($module->url('propose')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
	<h2><?= e(t('Propose other times')) ?></h2>
	<div class="radek"><label for="propose-slots"><?= e(t('Free times (pick 1 to 3)')) ?></label><div><select class="textpole" id="propose-slots" name="slots[]" multiple size="8">
<?php foreach ($free as $slot): ?>		<option value="<?= e($slot) ?>"><?= e(format_date($slot, true)) ?></option>
<?php endforeach ?>	</select></div></div>
	<div class="radek"><label for="propose-message"><?= e(t('Personal message (optional)')) ?></label><div><textarea class="textpole siroke" id="propose-message" name="message" rows="3" maxlength="1000"></textarea></div></div>
	<p class="tlacitka"><button class="tl" type="submit"><?= e(t('Send the proposal')) ?></button></p>
</form>
<?php endif ?>
<?php endif ?>
<?php if ($b['status'] === 'confirmed'): ?>
<form class="vradku" method="post" action="<?= e($module->url('status')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
	<button class="tl" type="submit" name="stav" value="done"><?= e(t('Done')) ?></button>
	<button class="navigace" type="submit" name="stav" value="no_show"><?= e(t('Did not come')) ?></button>
	<button class="navigace nebezpecne" type="submit" name="stav" value="cancelled" data-potvrdit="<?= e(t('Cancel the appointment? The customer will get an e-mail.')) ?>"><?= e(t('Cancel the appointment')) ?></button>
</form>
<?php endif ?>
<?php if ($b['anonymised_at'] === null): ?>
<form class="vradku" method="post" action="<?= e($module->url('anonymise')) ?>" data-potvrdit="<?= e(t('Blank the name, e-mail, phone and note of this booking? The row stays for statistics.')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
	<button class="navigace" type="submit"><?= e(t('Anonymise')) ?></button> <span class="napoveda"><?= $module->hint(t('Everything about the person is erased for all bookings of one e-mail address in Enquiries → Personal data request.')) ?></span>
</form>
<?php endif ?>
</div>
