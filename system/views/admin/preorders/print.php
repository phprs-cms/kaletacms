<?php
/**
 * Pre-orders of one day for the kitchen wall (4.0.14): what to make, then the orders by pickup time. Printed from the
 * browser – the administration's header and menu are not printed (image/admin.css).
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Preorders $module
 * @var string $day
 * @var list<array<string, mixed>> $orders
 * @var list<array{name: string, quantity: int, handed: int}> $prep
 */
use Kaleta\Core\Preorders;

?>
<div class="predobjednavky-tisk">
<p class="navigace-radek"><a class="navigace" href="<?= e($module->url('', ['day' => $day])) ?>">← <?= e(format_date_long($day)) ?></a> <button class="tl" type="button" data-tisk><?= e(t('Print')) ?></button></p>
<h2><?= e(t('What to make')) ?> (<?= e(t('Orders: %d', count($orders))) ?>)</h2>
<table class="vypis"><tbody><?php foreach ($prep as $p): ?><tr><td><strong><?= (int) $p['quantity'] ?>×</strong></td><td><?= e($p['name']) ?></td></tr><?php endforeach ?></tbody></table>
<h2><?= e(t('By pickup time')) ?></h2>
<?php foreach ($orders as $o): ?>
<section class="predobjednavky-tisk-objednavka"><h3><?= e((string) $o['pickup_time']) ?> · #<?= e(Preorders::number($o)) ?> · <?= e((string) $o['name']) ?></h3>
<ul><?php foreach ($o['items'] as $i): ?><li><strong><?= (int) $i['quantity'] ?>×</strong> <?= e((string) $i['name']) ?></li><?php endforeach ?></ul>
<?= (string) $o['note'] !== '' ? '<p><strong>! ' . e((string) $o['note']) . '</strong></p>' : '' ?></section>
<?php endforeach ?>
</div>
