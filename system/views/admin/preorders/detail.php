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
 */
use Kaleta\Core\Preorders;

$s = $app->settings();
$money = fn (float|string|null $v): string => Preorders::money($v, $s);
$waiting = in_array($o['status'], Preorders::KITCHEN_STATUSES, true);
?>
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url('', ['day' => (string) $o['pickup_day']])) ?>">← <?= e(format_date_long((string) $o['pickup_day'])) ?></a></p>
<div class="formular">
<dl class="poptavka">
	<dt><?= e(t('Pickup')) ?></dt><dd><strong><?= e(Preorders::when($o, $minutes)) ?></strong></dd>
	<dt><?= e(t('Status')) ?></dt><dd><span class="stitek" data-preorder-status="<?= e((string) $o['status']) ?>"><?= e(t(Preorders::STATUSES[$o['status']] ?? $o['status'])) ?></span><?= $o['cancelled_at'] !== null ? ' · ' . e(format_date((string) $o['cancelled_at'], true)) . ' (' . e(t($o['cancelled_by'] === 'customer' ? 'by the customer' : 'in the administration')) . ')' . ((string) $o['cancel_reason'] !== '' ? ' – ' . e((string) $o['cancel_reason']) : '') : '' ?></dd>
<?php if ($o['anonymised_at'] !== null): ?>
	<dt><?= e(t('Anonymised')) ?></dt><dd><?= e(format_date((string) $o['anonymised_at'], true)) ?></dd>
<?php else: ?>
	<dt><?= e(t('Name')) ?></dt><dd><?= e((string) $o['name']) ?></dd>
	<dt><?= e(t('Phone')) ?></dt><dd><a href="tel:<?= e(preg_replace('/[^+\d]/', '', (string) $o['phone']) ?? '') ?>"><?= e((string) $o['phone']) ?></a></dd>
	<dt><?= e(t('Email')) ?></dt><dd><a href="mailto:<?= e((string) $o['email']) ?>"><?= e((string) $o['email']) ?></a></dd>
	<dt><?= e(t('Note')) ?></dt><dd><?= (string) $o['note'] !== '' ? '<strong>' . nl2br(e((string) $o['note'])) . '</strong>' : '<span class="napoveda">—</span>' ?></dd>
<?php endif ?>
	<dt><?= e(t('Ordered')) ?></dt><dd><?= e(format_date((string) $o['created_at'], true)) ?></dd>
	<dt><?= e(t('Will pay by')) ?></dt><dd><?= e(t(Preorders::PAYMENTS[$o['payment']] ?? '')) ?></dd>
</dl>
<div class="tab-obal"><table class="vypis">
<thead><tr><th scope="col"><?= e(t('Dish')) ?></th><th scope="col"><?= e(t('Pieces')) ?></th><th scope="col"><?= e(t('Price')) ?></th></tr></thead>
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
<p>
<?php foreach (['new' => 'New', 'preparing' => 'Start preparing', 'ready' => 'Ready'] as $status => $label): if ($status === $o['status']) { continue; } ?>
<form class="vradku" method="post" action="<?= e($module->url('status')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="zpet" value="detail"><input type="hidden" name="status" value="<?= $status ?>"><button class="tl tl-druhotne" type="submit"><?= e(t($label)) ?></button></form>
<?php endforeach ?>
</p>
<h2 id="vydat"><?= e(t('Hand out')) ?></h2>
<form class="formular" method="post" action="<?= e($module->url('hand')) ?>" data-preorder-hand data-food="<?= e((string) $o['food_total']) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
<div class="radek"><label for="obaly"><?= e(t('Packaging')) ?></label><div><input class="textpole kratke" id="obaly" name="obaly" inputmode="decimal" maxlength="10" value="0" autofocus> <?= e($s->get('preorder_currency')) ?> <span class="napoveda"><?= e(t('boxes and bags counted now by the size of the order')) ?></span></div></div>
<div class="radek"><span class="label"><?= e(t('Paid by')) ?></span><div><?php foreach (Preorders::PAYMENTS as $key => $label): ?><label class="vradku"><input type="radio" name="platba" value="<?= $key ?>" required<?= $key === $o['payment'] ? ' checked' : '' ?>> <?= e(t($label)) ?></label> <?php endforeach ?></div></div>
<p class="tlacitka"><button class="tl" type="submit"><?= e(t('Handed out and paid')) ?></button></p>
</form>
<?php if ($qr !== ''): ?>
<figure class="predobjednavka-qr"><?= $qr ?><figcaption class="smltxt"><?= e(t('QR payment of the food: %s. Add the packaging on the terminal or let the customer pay it apart.', $money($o['food_total']))) ?></figcaption></figure>
<?php endif ?>
<h2><?= e(t('Other steps')) ?></h2>
<form class="vradku" method="post" action="<?= e($module->url('noshow')) ?>" data-potvrdit="<?= e(t('Mark the order as not collected?')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><button class="tl tl-druhotne" type="submit"><?= e(t('Not collected')) ?></button></form>
<form class="formular" method="post" action="<?= e($module->url('cancel')) ?>" data-potvrdit="<?= e(t('Cancel the order? The customer gets an e-mail.')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
<div class="radek"><label for="duvod"><?= e(t('Reason for the customer')) ?></label><div><input class="textpole siroke" id="duvod" name="duvod" maxlength="300"></div></div>
<p class="tlacitka"><button class="tl tl-nebezpecne" type="submit"><?= e(t('Cancel the order')) ?></button></p>
</form>
<?php elseif ($o['status'] === 'no_show'): ?>
<form class="vradku" method="post" action="<?= e($module->url('hand')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="obaly" value="0"><input type="hidden" name="platba" value="<?= e((string) $o['payment']) ?>"><button class="tl tl-druhotne" type="submit"><?= e(t('Collected after all')) ?></button></form>
<?php endif ?>
<h2><?= e(t('History')) ?></h2>
<ul class="smltxt">
<?php foreach ($history as $h): ?>
<li><?= e(format_date((string) $h['created_at'], true)) ?> · <?= e(t(match ((string) $h['action']) { 'created' => 'ordered on the site', 'handed' => 'handed out', 'cancelled' => 'cancelled', default => 'status changed' })) ?><?= (string) $h['detail'] !== '' && $h['action'] === 'status' ? ': ' . e(t(Preorders::STATUSES[$h['detail']] ?? $h['detail'])) : '' ?><?= $h['user_name'] !== null ? ' · ' . e((string) $h['user_name']) : '' ?></li>
<?php endforeach ?>
</ul>
</div>
