<?php
/**
 * Pre-orders (4.1.0): one day for the kitchen and the counter – the slots with their orders, what to make, the money.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Preorders $module
 * @var string $csrf
 * @var string $day YYYY-MM-DD
 * @var array<string, list<array<string, mixed>>> $bySlot "HH:MM" => orders (cancelled included)
 * @var list<array<string, mixed>> $orders
 * @var list<array{name: string, quantity: int, handed: int}> $prep
 * @var array{orders: int, handed: int, food: float, chosen: array<string, float>, taken: array<string, float>, packaging: float} $totals
 * @var int $capacity
 * @var list<array{pickup_day: string, n: int|string}> $ahead
 * @var bool $ready the menu collection is set
 * @var bool $paused
 * @var bool $isAdmin
 * @var array<string, mixed> $settings
 */
use Kaleta\Core\Preorders;

$s = $app->settings();
$money = fn (float|string|null $v): string => Preorders::money($v, $s);
$prev = date('Y-m-d', (int) strtotime($day . ' -1 day'));
$next = date('Y-m-d', (int) strtotime($day . ' +1 day'));
$today = Kaleta\Core\Clock::today();
?>
<nav class="navigace-radek" aria-label="<?= e(t('Day')) ?>">
	<a class="navigace" href="<?= e($module->url('', ['day' => $prev])) ?>">← <?= e(format_date($prev)) ?></a>
	<strong><?= e(format_date_long($day)) ?></strong><?= $day === $today ? ' <span class="stitek">' . e(t('today')) . '</span>' : '' ?>
	<a class="navigace" href="<?= e($module->url('', ['day' => $next])) ?>"><?= e(format_date($next)) ?> →</a>
	<?php if ($day !== $today): ?><a class="navigace" href="<?= e($module->url()) ?>"><?= e(t('Today')) ?></a><?php endif ?>
	<a class="navigace" href="<?= e($module->url('print', ['day' => $day])) ?>" target="_blank"><?= e(t('Print for the kitchen')) ?></a>
</nav>
<?php if (!$ready): ?>
<p class="hlaska hlaska-varovani"><?= e(t('Choose the collection with the menu below – until then the order form on the site shows nothing.')) ?></p>
<?php elseif ($paused): ?>
<p class="hlaska hlaska-varovani"><?= e(t('Pre-orders are paused: the form on the site takes no orders.')) ?></p>
<?php endif ?>
<?php if ($ahead !== []): ?>
<p class="smltxt"><?= e(t('Next days with orders')) ?>: <?= implode(' · ', array_map(fn (array $a): string => '<a href="' . e($module->url('', ['day' => (string) $a['pickup_day']])) . '">' . e(format_date((string) $a['pickup_day'])) . '</a> (' . (int) $a['n'] . ')', $ahead)) ?></p>
<?php endif ?>
<?php if ($orders === []): ?>
<?= $app->view->render('admin/empty', ['icon' => 'predobjednavky', 'heading' => t('No pre-orders for this day.'), 'text' => t('Orders from the Pre-order element on the site appear here by pickup time.'), 'action' => null]) ?>
<?php else: ?>
<div class="predobjednavky-souhrn">
	<p><strong><?= e(t('Orders: %d', (int) $totals['orders'])) ?></strong> · <?= e(t('Handed out: %d', (int) $totals['handed'])) ?> · <?= e(t('Food')) ?>: <strong><?= e($money($totals['food'])) ?></strong></p>
	<p class="smltxt"><?= e(t('Taken at the counter')) ?>: <?php foreach (Preorders::PAYMENTS as $key => $label): ?><?= e(t($label)) ?> <strong><?= e($money($totals['taken'][$key] ?? 0)) ?></strong> · <?php endforeach ?><?= e(t('of it packaging')) ?> <?= e($money($totals['packaging'])) ?></p>
</div>
<div class="dvojice">
<section>
<h2><?= e(t('By pickup time')) ?></h2>
<?php $free = array_keys(array_filter($bySlot, fn (array $rows): bool => $rows === [])); ?>
<?php if ($free !== []): ?>
<p class="smltxt"><?= e(t('Free times')) ?>: <?= e(implode(', ', $free)) ?></p>
<?php endif ?>
<?php foreach ($bySlot as $time => $rows): if ($rows === []) { continue; } ?>
<?php $active = array_filter($rows, fn (array $o): bool => $o['status'] !== 'cancelled'); ?>
<h3 class="predobjednavky-slot"><?= e($time) ?> <span class="smltxt"><?= count($active) ?>/<?= $capacity ?></span></h3>
<div class="tab-obal"><table class="vypis">
<thead><tr><th scope="col"><?= e(t('Pre-order')) ?></th><th scope="col"><?= e(t('Dishes')) ?></th><th scope="col"><?= e(t('To pay')) ?></th><th scope="col"><?= e(t('Status')) ?></th></tr></thead>
<tbody>
<?php foreach ($rows as $o): ?>
<tr id="order-<?= (int) $o['id'] ?>"<?= in_array($o['status'], Preorders::KITCHEN_STATUSES, true) ? ' class="nevydany"' : '' /* the stripe: still to hand out */ ?>>
	<td><a href="<?= e($module->url('detail', ['id' => (int) $o['id']])) ?>"><strong>#<?= e(Preorders::number($o)) ?></strong></a><br><span class="smltxt"><?= e((string) $o['name']) ?></span></td>
	<td><?= implode('<br>', array_map(fn (array $i): string => (int) $i['quantity'] . '× ' . e((string) $i['name']), $o['items'])) ?><?= (string) $o['note'] !== '' ? '<br><span class="stitek stitek-koncept">' . e((string) $o['note']) . '</span>' : '' ?></td>
	<td><?= e($money($o['status'] === 'cancelled' ? $o['food_total'] : Preorders::toPay($o))) /* to pay: the food and the saved packaging; handed out = what was paid; cancelled = the food it was */ ?><br><span class="smltxt"><?= e(t(Preorders::PAYMENTS[($o['status'] === 'handed' ? $o['paid_by'] : $o['payment'])] ?? '')) ?><?= $o['status'] !== 'cancelled' && $o['packaging'] !== null && (float) $o['packaging'] > 0 ? ' · ' . e(t('with packaging %s', $money($o['packaging']))) : '' ?></span></td>
	<td><span class="stitek" data-preorder-status="<?= e((string) $o['status']) ?>"><?= e(t(Preorders::STATUSES[$o['status']] ?? $o['status'])) ?></span>
<?php $nextStatus = ['new' => 'preparing', 'preparing' => 'ready'][$o['status']] ?? null; ?>
<?php if ($nextStatus !== null): ?>
	<form class="vradku" method="post" action="<?= e($module->url('status')) ?>"><?= $csrf ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="status" value="<?= $nextStatus ?>"><button class="navigace" type="submit"><?= $nextStatus === 'preparing' ? e(t('Start preparing')) : e(t('Mark as ready')) ?></button></form>
<?php elseif ($o['status'] === 'ready'): ?>
	<a class="navigace" href="<?= e($module->url('detail', ['id' => (int) $o['id'], 'hand' => '1'])) ?>#vydat"><?= e(t('Hand out')) ?></a>
<?php endif ?>
	</td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?php endforeach ?>
</section>
<section>
<h2><?= e(t('What to make')) ?></h2>
<div class="tab-obal"><table class="vypis">
<thead><tr><th scope="col"><?= e(t('Dish')) ?></th><th scope="col"><?= e(t('Portions')) ?></th><th scope="col"><?= e(t('Handed out')) ?></th></tr></thead>
<tbody>
<?php foreach ($prep as $p): ?>
<tr><td><?= e($p['name']) ?></td><td><strong><?= (int) $p['quantity'] ?></strong></td><td><?= (int) $p['handed'] ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
</section>
</div>
<?php endif ?>
<?php if ($isAdmin): ?>
<h2 id="nastaveni"><?= e(t('Settings')) ?></h2>
<form class="formular" method="post" action="<?= e($module->url('settings')) ?>" id="preorder-settings"><?= $csrf ?>
<div class="radek"><label for="preorder_collection"><?= e(t('Menu')) ?></label><div><select id="preorder_collection" name="preorder_collection"><option value=""><?= e(t('— choose a collection —')) ?></option><?php foreach ($settings['collections'] as $c): ?><option value="<?= e((string) $c['slug']) ?>"<?= $settings['preorder_collection'] === $c['slug'] ? ' selected' : '' ?>><?= e((string) $c['nazev']) ?></option><?php endforeach ?></select>
	<span class="napoveda"><?= e(t('Visible items with a price are offered, grouped by their category.')) ?></span></div></div>
<div class="radek"><label for="preorder_price_field"><?= e(t('Price field')) ?></label><div><input class="textpole kratke" id="preorder_price_field" name="preorder_price_field" maxlength="40" value="<?= e($settings['preorder_price_field']) ?>"></div></div>
<div class="radek"><label for="preorder_hours"><?= e(t('Pickup hours')) ?></label><div><input class="textpole siroke" id="preorder_hours" name="preorder_hours" maxlength="500" value="<?= e($settings['preorder_hours']) ?>" placeholder="<?= e(t('empty = the opening hours of the site')) ?>">
	<span class="napoveda"><?= e(t('Closures in Opening hours apply too.')) ?></span></div></div>
<div class="radek"><label for="preorder_slot_minutes"><?= e(t('One pickup slot')) ?></label><div><input class="textpole kratke" type="number" id="preorder_slot_minutes" name="preorder_slot_minutes" min="5" max="240" value="<?= e($settings['preorder_slot_minutes']) ?>"> <?= e(t('minutes')) ?></div></div>
<div class="radek"><label for="preorder_capacity"><?= e(t('Orders in one slot')) ?></label><div><input class="textpole kratke" type="number" id="preorder_capacity" name="preorder_capacity" min="1" max="500" value="<?= e($settings['preorder_capacity']) ?>"></div></div>
<div class="radek"><label for="preorder_cutoff_time"><?= e(t('Order by')) ?></label><div><input class="textpole kratke" type="time" id="preorder_cutoff_time" name="preorder_cutoff_time" value="<?= e($settings['preorder_cutoff_time']) ?>"> <?= e(t('on the day before pickup')) ?></div></div>
<div class="radek"><label for="preorder_horizon_days"><?= e(t('Orderable ahead')) ?></label><div><input class="textpole kratke" type="number" id="preorder_horizon_days" name="preorder_horizon_days" min="1" max="90" value="<?= e($settings['preorder_horizon_days']) ?>"> <?= e(t('days')) ?></div></div>
<div class="radek"><span class="popisek"><?= e(t('Payment at pickup')) ?></span><div><?php foreach (Preorders::PAYMENTS as $key => $label): ?><label class="vradku"><input type="checkbox" name="preorder_payments[]" value="<?= $key ?>"<?= in_array($key, explode(',', $settings['preorder_payments']), true) ? ' checked' : '' ?>> <?= e(t($label)) ?></label> <?php endforeach ?>
	<span class="napoveda"><?= e(t('Packaging is added at the counter by the size of the order.')) ?></span></div></div>
<div class="radek"><label for="preorder_account"><?= e(t('Account for QR payments')) ?></label><div><input class="textpole" id="preorder_account" name="preorder_account" maxlength="42" value="<?= e($settings['preorder_account']) ?>" placeholder="CZ65 0800 0000 1920 0014 5399"> <span class="napoveda"><?= e(t('A Czech IBAN, checked by its check digits. In Czech crowns (CZK) the order shows a QR code with the amount; another currency or a foreign account gets no QR code.')) ?></span></div></div>
<div class="radek"><label for="preorder_currency"><?= e(t('Currency')) ?></label><div><input class="textpole kratke" id="preorder_currency" name="preorder_currency" maxlength="8" value="<?= e($settings['preorder_currency']) ?>"></div></div>
<div class="radek"><label for="preorder_kitchen_email"><?= e(t('List of the day to')) ?></label><div><input class="textpole" type="email" id="preorder_kitchen_email" name="preorder_kitchen_email" maxlength="190" value="<?= e($settings['preorder_kitchen_email']) ?>"> <span class="napoveda"><?= e(t('after midnight, while cron runs; empty = none')) ?></span></div></div>
<div class="radek"><label for="preorder_no_show_minutes"><?= e(t('Not collected after')) ?></label><div><input class="textpole kratke" type="number" id="preorder_no_show_minutes" name="preorder_no_show_minutes" min="0" max="1440" value="<?= e($settings['preorder_no_show_minutes']) ?>"> <?= e(t('minutes after the slot')) ?> <span class="napoveda"><?= e(t('Checked once an hour, so an order may be marked up to an hour later.')) ?></span></div></div>
<div class="radek"><span class="popisek"><?= e(t('Pause')) ?></span><div><label><input type="checkbox" name="preorder_paused" value="1"<?= $settings['preorder_paused'] === '1' ? ' checked' : '' ?>> <?= e(t('Take no pre-orders for now')) ?></label>
	<span class="napoveda"><?= e(t('Visitors see only the text of the element. The whole form stays visible to you while you are signed in and in draft previews, so you can try it before opening.')) ?></span></div></div>
<p class="tlacitka"><input class="tl" type="submit" value="<?= e(t('Save')) ?>"></p>
</form>
<p class="smltxt"><?= e(t('Pre-orders follow the enquiry retention, counted from the pickup day.')) ?> <?= $app->view->render('admin/retention_line', ['app' => $app, 'key' => 'preorders']) ?></p>
<?php endif ?>
