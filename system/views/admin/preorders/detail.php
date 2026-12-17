<?php
/**
 * One pre-order (4.0.14): the dishes, the customer, preparing / ready, the hand-out with packaging and payment, cancel.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Preorders $module
 * @var string $csrf
 * @var array<string, mixed> $o
 * @var list<array<string, mixed>> $history
 * @var string $qr SVG of the QR payment of the food, '' without an account
 * @var int $minutes
 * @var bool $focusHand arrived from "Hand out" in the day (?hand=1#vydat): the packaging field gets the focus
 */
use Kaleta\Core\Preorders;

$s = $app->settings();
$money = fn (float|string|null $v): string => Preorders::money($v, $s);
$waiting = in_array($o['status'], Preorders::KITCHEN_STATUSES, true);
// the hand-out: the packaging counted now and how the customer paid; image/admin.js shows the amount to charge as it is typed
$handForm = function (string $button, string $confirm = '') use ($module, $csrf, $o, $s, $money, $focusHand): string {
    ob_start(); ?>
<form class="formular" method="post" action="<?= e($module->url('hand')) ?>" data-preorder-hand data-food="<?= e((string) $o['food_total']) ?>" data-currency="<?= e($s->get('preorder_currency')) ?>"<?= $confirm !== '' ? ' data-potvrdit="' . e($confirm) . '"' : '' ?>><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
<div class="radek"><label for="obaly"><?= e(t('Packaging')) ?></label><div><input class="textpole kratke" id="obaly" name="obaly" inputmode="decimal" maxlength="10" value="0"<?= $focusHand ? ' autofocus' : '' ?>> <?= e($s->get('preorder_currency')) ?> <span class="napoveda"><?= e(t('boxes and bags counted now by the size of the order')) ?></span></div></div>
<div class="radek"><span class="popisek"><?= e(t('Paid by')) ?></span><div><?php foreach (Preorders::PAYMENTS as $key => $label): ?><label class="vradku"><input type="radio" name="platba" value="<?= $key ?>" required<?= $key === $o['payment'] ? ' checked' : '' ?>> <?= e(t($label)) ?></label> <?php endforeach ?></div></div>
<div class="radek"><span class="popisek"><?= e(t('To pay')) ?></span><div><output><strong><?= e($money($o['food_total'])) ?></strong></output> <span class="napoveda"><?= e(t('food and packaging')) ?></span></div></div>
<p class="tlacitka"><button class="tl" type="submit"><?= e($button) ?></button></p>
</form>
<?php
    return (string) ob_get_clean();
};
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
<div class="tab-obal"><table class="vypis">
<thead><tr><th scope="col"><?= e(t('Dish')) ?></th><th scope="col"><?= e(t('Portions')) ?></th><th scope="col"><?= e(t('Price')) ?></th></tr></thead>
<tbody>
<?php foreach ($o['items'] as $i): ?>
<tr><td><?= e((string) $i['name']) ?></td><td><strong><?= (int) $i['quantity'] ?>×</strong></td><td><?= e($money((float) $i['price'] * (int) $i['quantity'])) ?></td></tr>
<?php endforeach ?>
<tr><th scope="row" colspan="2"><?= e(t('Food')) ?></th><td><strong><?= e($money($o['food_total'])) ?></strong></td></tr>
<?php if ($o['status'] === 'handed'): ?>
<tr><th scope="row" colspan="2"><?= e(t('Packaging')) ?></th><td><?= e($money($o['packaging'])) ?></td></tr>
<tr><th scope="row" colspan="2"><?= e(t('Paid')) ?> (<?= e(t(Preorders::PAYMENTS[$o['paid_by']] ?? '')) ?>, <?= e(format_date((string) $o['handed_at'], true)) ?>)</th><td><strong><?= e($money($o['paid_total'])) ?></strong></td></tr>
<?php endif ?>
</tbody></table></div>
<?php if ($waiting): ?>
<div class="navigace-radek">
<?php foreach (['new' => t('Back to received'), 'preparing' => t('Start preparing'), 'ready' => t('Mark as ready')] as $status => $label): if ($status === $o['status']) { continue; } ?>
<form class="vradku" method="post" action="<?= e($module->url('status')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="zpet" value="detail"><input type="hidden" name="status" value="<?= $status ?>"><button class="navigace" type="submit"><?= e($label) ?></button></form>
<?php endforeach ?>
</div>
<h2 id="vydat"><?= e(t('Hand out')) ?></h2>
<?= $handForm(t('Handed out and paid')) ?>
<?php if ($qr !== ''): ?>
<figure class="predobjednavka-qr"><?= $qr ?><figcaption class="smltxt"><?= e(t('This QR code is for the food only (%s), without the packaging. Take the packaging on the terminal or in cash; the hand-out records the whole amount under the method you choose above.', $money($o['food_total']))) ?></figcaption></figure>
<?php endif ?>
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
<?php endif ?>
<h2><?= e(t('History')) ?></h2>
<ul class="smltxt">
<?php foreach ($history as $h): ?>
<li><?= e(format_date((string) $h['created_at'], true)) ?> · <?= e(match ((string) $h['action']) { 'created' => t('ordered on the site'), 'handed' => t('handed out'), 'cancelled' => t('cancelled'), default => t('status changed') }) ?><?= (string) $h['detail'] !== '' && $h['action'] === 'status' ? ': ' . e(t(Preorders::STATUSES[$h['detail']] ?? $h['detail'])) : '' ?><?= $h['user_name'] !== null ? ' · ' . e((string) $h['user_name']) : '' ?></li>
<?php endforeach ?>
</ul>
</div>
