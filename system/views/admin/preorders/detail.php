<?php
/**
 * One pre-order (4.1.0): the dishes, the customer, preparing / ready, the packaging counted ahead (into the QR code), the
 * hand-out with packaging and payment, cancel, taking back a hand-out or "not collected" marked by mistake (4.1.2).
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Preorders $module
 * @var string $csrf
 * @var array<string, mixed> $o
 * @var list<array<string, mixed>> $history
 * @var string $qr SVG of the QR payment of the food and the saved packaging, '' without an account
 * @var int $minutes
 * @var bool $focusHand arrived from "Hand out" in the day (?hand=1#vydat): the packaging field gets the focus
 */
use Kaleta\Core\PreorderUndo;
use Kaleta\Core\Preorders;

$s = $app->settings();
$money = fn (float|string|null $v): string => Preorders::money($v, $s);
$waiting = in_array($o['status'], Preorders::KITCHEN_STATUSES, true);
$counted = $o['packaging'] !== null; // the packaging is saved (0 = none); NULL = not counted yet
// the packaging as it is typed: "45", "12.50" (the server reads a comma too)
$packagingValue = $counted ? rtrim(rtrim(number_format((float) $o['packaging'], 2, '.', ''), '0'), '.') : '';
// the QR code with what it asks for: the food and the saved packaging, or the food alone while the packaging is not counted
$qrFigure = function () use ($qr, $o, $money, $counted): string {
    if ($qr === '') {
        return '';
    }
    $caption = $counted
        ? t('The QR code asks for %1$s: food %2$s + packaging %3$s.', $money(Preorders::toPay($o)), $money($o['food_total']), $money($o['packaging']))
        : t('The QR code asks for the food only (%s): the packaging is not counted yet. Save it above and the code includes it.', $money($o['food_total']));

    return '<figure class="predobjednavka-qr">' . $qr . '<figcaption class="smltxt">' . e($caption) . '</figcaption></figure>';
};
// one packaging field with two buttons: "Save packaging" keeps the status and puts it into the QR code (formnovalidate: no
// payment chosen yet), the hand-out records it with the payment; obaly_puvodni = the packaging saved when the page was shown,
// so a stale page (another tab, a colleague saved since) is refused instead of overwriting it; image/admin.js shows the
// amount to charge as it is typed; $confirm goes on the hand-out button, not on the form (saving needs no confirmation)
$handForm = function (string $button, string $confirm = '') use ($module, $csrf, $o, $s, $money, $focusHand, $packagingValue, $qrFigure): string {
    ob_start(); ?>
<form class="formular" method="post" action="<?= e($module->url('hand')) ?>" data-preorder-hand data-food="<?= e((string) $o['food_total']) ?>" data-currency="<?= e($s->get('preorder_currency')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="obaly_puvodni" value="<?= e((string) ($o['packaging'] ?? '')) ?>">
<div class="radek"><label for="obaly"><?= e(t('Packaging')) ?></label><div><input class="textpole kratke" id="obaly" name="obaly" inputmode="decimal" maxlength="10" placeholder="0" value="<?= e($packagingValue) ?>"<?= $focusHand ? ' autofocus' : '' ?>> <?= e($s->get('preorder_currency')) ?> <button class="navigace" type="submit" formaction="<?= e($module->url('packaging')) ?>" formnovalidate><?= e(t('Save packaging')) ?></button>
	<span class="napoveda"><?= e(t('Count it before the customer pays by the QR code: the code then asks for the food and the packaging. 0 = no packaging, empty = not counted yet.')) ?></span></div></div>
<?= $qrFigure() ?>
<div class="radek"><span class="popisek"><?= e(t('Paid by')) ?></span><div><?php foreach (Preorders::PAYMENTS as $key => $label): ?><label class="vradku"><input type="radio" name="platba" value="<?= $key ?>" required<?= $key === $o['payment'] ? ' checked' : '' ?>> <?= e(t($label)) ?></label> <?php endforeach ?></div></div>
<div class="radek"><span class="popisek"><?= e(t('To pay')) ?></span><div><output><strong><?= e($money(Preorders::toPay($o))) ?></strong></output> <span class="napoveda"><?= e(t('food and packaging')) ?></span></div></div>
<p class="tlacitka"><button class="tl" type="submit"<?= $confirm !== '' ? ' data-potvrdit="' . e($confirm) . '"' : '' ?>><?= e($button) ?></button></p>
</form>
<?php
    return (string) ob_get_clean();
};
// 4.1.2: a hand-out or "not collected" marked by mistake; zmeneno = the state the page shows, a stale page changes nothing
$undoForm = fn (string $button, string $confirm): string => '<form class="vradku" method="post" action="' . e($module->url('undo')) . '" data-potvrdit="' . e($confirm) . '">' . $csrf
    . '<input type="hidden" name="id" value="' . (int) $o['id'] . '"><input type="hidden" name="zmeneno" value="' . e((string) $o['updated_at']) . '"><button class="navigace" type="submit">' . e($button) . '</button></form>';
$undoRefusal = PreorderUndo::refusal($s, $o);
?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url('', ['day' => (string) $o['pickup_day']])) ?>">← <?= e(format_date_long((string) $o['pickup_day'])) ?></a></p>
<div class="formular">
<dl class="poptavka">
	<dt><?= e(t('Pickup')) ?></dt><dd><strong><?= e(Preorders::when($o, $minutes)) ?></strong></dd>
	<dt><?= e(t('Status')) ?></dt><dd><span class="stitek" data-preorder-status="<?= e((string) $o['status']) ?>"><?= e(t(Preorders::STATUSES[$o['status']] ?? $o['status'])) ?></span><?= $o['cancelled_at'] !== null ? ' · ' . e(format_date((string) $o['cancelled_at'], true)) . ' (' . e(t($o['cancelled_by'] === 'customer' ? 'by the customer' : 'in the administration')) . ')' . ((string) $o['cancel_reason'] !== '' ? ' – ' . e((string) $o['cancel_reason']) : '') : '' ?></dd>
<?php if ($o['anonymised_at'] !== null): ?>
	<dt><?= e(t('Anonymised')) ?></dt><dd><?= e(format_date((string) $o['anonymised_at'], true)) ?></dd>
<?php else: ?>
	<dt><?= e(t('Customer')) ?></dt><dd><?= e((string) $o['name']) ?></dd>
	<dt><?= e(t('Phone')) ?></dt><dd><a href="tel:<?= e(preg_replace('/[^+\d]/', '', (string) $o['phone']) ?? '') ?>"><?= e((string) $o['phone']) ?></a></dd>
	<dt><?= e(t('Email')) ?></dt><dd><a href="mailto:<?= e((string) $o['email']) ?>"><?= e((string) $o['email']) ?></a></dd>
	<dt><?= e(t('Note')) ?></dt><dd><?= (string) $o['note'] !== '' ? '<strong>' . nl2br(e((string) $o['note'])) . '</strong>' : '<span class="napoveda">—</span>' ?></dd>
<?php endif ?>
	<dt><?= e(t('Ordered')) ?></dt><dd><?= e(format_date((string) $o['created_at'], true)) ?></dd>
	<dt><?= e(t('Will pay by')) ?></dt><dd><?= e(t(Preorders::PAYMENTS[$o['payment']] ?? '')) ?></dd>
</dl>
<div class="tab-obal"><table class="vypis vypis-soucty">
<thead><tr><th scope="col"><?= e(t('Dish')) ?></th><th scope="col"><?= e(t('Portions')) ?></th><th scope="col"><?= e(t('Price')) ?></th></tr></thead>
<tbody>
<?php foreach ($o['items'] as $i): ?>
<tr><td><?= e((string) $i['name']) ?></td><td><strong><?= (int) $i['quantity'] ?>×</strong></td><td><?= e($money((float) $i['price'] * (int) $i['quantity'])) ?></td></tr>
<?php endforeach ?>
</tbody>
<tfoot>
<tr><th scope="row" colspan="2"><?= e(t('Food')) ?></th><td><strong><?= e($money($o['food_total'])) ?></strong></td></tr>
<?php if ($o['status'] === 'handed'): ?>
<tr><th scope="row" colspan="2"><?= e(t('Packaging')) ?></th><td><?= e($money($o['packaging'])) ?></td></tr>
<tr><th scope="row" colspan="2"><?= e(t('Paid')) ?> (<?= e(t(Preorders::PAYMENTS[$o['paid_by']] ?? '')) ?>, <?= e(format_date((string) $o['handed_at'], true)) ?>)</th><td><strong><?= e($money($o['paid_total'])) ?></strong></td></tr>
<?php elseif ($o['status'] !== 'cancelled'): ?>
<tr><th scope="row" colspan="2"><?= e(t('Packaging')) ?></th><td><?= $counted ? e($money($o['packaging'])) : '<span class="napoveda">' . e(t('not counted yet')) . '</span>' ?></td></tr>
<tr><th scope="row" colspan="2"><?= e(t('To pay')) ?></th><td><strong><?= e($money(Preorders::toPay($o))) ?></strong></td></tr>
<?php endif ?>
</tfoot></table></div>
<?php if ($waiting): ?>
<div class="navigace-radek">
<?php foreach (['new' => t('Back to received'), 'preparing' => t('Start preparing'), 'ready' => t('Mark as ready')] as $status => $label): if ($status === $o['status']) { continue; } ?>
<form class="vradku" method="post" action="<?= e($module->url('status')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="zpet" value="detail"><input type="hidden" name="status" value="<?= $status ?>"><button class="navigace" type="submit"><?= e($label) ?></button></form>
<?php endforeach ?>
</div>
<h2 id="vydat"><?= e(t('Hand out')) ?></h2>
<?= $handForm(t('Handed out and paid')) ?>
<h2><?= e(t('Other steps')) ?></h2>
<form class="vradku" method="post" action="<?= e($module->url('noshow')) ?>" data-potvrdit="<?= e(t('Mark the order as not collected?')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><button class="navigace" type="submit"><?= e(t('Not collected')) ?></button></form>
<form class="formular" method="post" action="<?= e($module->url('cancel')) ?>" data-potvrdit="<?= e(t('Cancel the order? The customer gets an e-mail.')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
<div class="radek"><label for="duvod"><?= e(t('Reason for the customer')) ?></label><div><input class="textpole siroke" id="duvod" name="duvod" maxlength="300"></div></div>
<p class="tlacitka"><button class="tl tl-nebezpecne" type="submit"><?= e(t('Cancel the order')) ?></button></p>
</form>
<?php elseif ($o['status'] === 'no_show'): ?>
<h2 id="vydat"><?= e(t('Collected after all')) ?></h2>
<p class="napoveda"><?= e(t('The customer came late: count the packaging, choose how they paid and record the hand-out.')) ?></p>
<?= $handForm(t('Collected after all'), t('Record the order as collected and paid?')) ?>
<?php if ($undoRefusal === null): ?>
<h2><?= e(t('Other steps')) ?></h2>
<?= $undoForm(t('Undo “not collected”'), t('Undo “not collected”? The order is ready for pickup again.')) ?>
<?php endif ?>
<?php elseif ($o['status'] === 'handed'): ?>
<h2><?= e(t('Other steps')) ?></h2>
<?php if ($undoRefusal !== null): ?>
<p class="napoveda"><?= e(t($undoRefusal)) ?></p>
<?php else: ?>
<p class="napoveda"><?= e(t('Handed out by mistake? The order goes back to ready for pickup and its packaging and payment are cleared. The history keeps both steps.')) ?><?= PreorderUndo::pickupOver($s, $o) ? ' ' . e(t('Its pickup time is over, so within an hour it becomes not collected; the hand-out can still be recorded then.')) : '' ?></p>
<?= $undoForm(t('Undo hand-out'), t('Undo the hand-out? The paid %s leaves the totals of the day.', $money($o['paid_total']))) ?>
<?php endif ?>
<?php endif ?>
<h2><?= e(t('History')) ?></h2>
<ul class="smltxt">
<?php
// "cash 190.50" of a hand-out and of its undo => ": 190,50 Kč (Cash)"
$paid = function (string $detail) use ($money): string {
    [$method, $amount] = explode(' ', $detail, 2) + [1 => ''];

    return isset(Preorders::PAYMENTS[$method]) && is_numeric($amount) ? ': ' . $money($amount) . ' (' . t(Preorders::PAYMENTS[$method]) . ')' : '';
};
foreach ($history as $h): ?>
<li><?= e(format_date((string) $h['created_at'], true)) ?> · <?= e(match ((string) $h['action']) { 'created' => t('ordered on the site'), 'handed' => t('handed out') . $paid((string) $h['detail']), 'hand_undone' => t('hand-out undone') . $paid((string) $h['detail']), 'cancelled' => t('cancelled'), 'packaging' => (string) $h['detail'] !== '' ? t('packaging saved') . ': ' . $money((string) $h['detail']) : t('packaging cleared'), default => t('status changed') }) ?><?= (string) $h['detail'] !== '' && $h['action'] === 'status' ? ': ' . e(t(Preorders::STATUSES[$h['detail']] ?? $h['detail'])) : '' ?><?= $h['user_name'] !== null ? ' · ' . e((string) $h['user_name']) : '' ?></li>
<?php endforeach ?>
</ul>
</div>
