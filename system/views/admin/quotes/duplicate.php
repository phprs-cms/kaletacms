<?php
/**
 * "Duplicate as a new quote" (3.55 B, Admin\Modules\Quotes::actionDuplicate): the source in one line and the customer of the
 * copy – the two existing choices by search (admin/pick, as in the editor) preselected with the source's customer. Without
 * Customers no choice: the copy keeps the customer's details as text. Create draft posts to the same action.
 *
 * @var Kaleta\Core\App $app
 * @var Kaleta\Admin\Modules\Quotes $module
 * @var string $csrf
 * @var array<string, mixed> $q Core\Quotes::get – the source
 * @var string $heading the source's name (Quotes::heading)
 * @var bool $canContacts may open Customers
 * @var array<int, string> $contacts
 * @var array<int, string> $companies
 */
use Kaleta\Core\Money;
use Kaleta\Core\Quotes;

$id = (int) $q['id'];
$who = trim(implode(' · ', array_filter([trim((string) $q['customer']['company']), trim((string) $q['customer']['name'])], fn (string $x): bool => $x !== '')));
$total = Money::format(Money::fromDecimal((string) $q['totals']['net']), (string) $q['currency']);
?>
<p><a href="<?= e($module->url('detail', ['id' => $id])) ?>"><?= e(t('Back to the quote')) ?></a></p>
<dl class="poptavka nabidka-shrnuti" data-quote-duplicate-source>
	<dt><?= e(t('Price quote')) ?></dt><dd><?= bdi($heading) ?> <span class="<?= e($module::statusClass((string) $q['status'])) ?>"><?= e(t(Quotes::STATUS_LABELS[$q['status']] ?? (string) $q['status'])) ?></span></dd>
	<dt><?= e(t('Customer')) ?></dt><dd><?= $who !== '' ? bdi($who) : e(t('not set')) ?></dd>
	<dt><?= e(t('Total')) ?></dt><dd><?= e($total) ?></dd>
</dl>
<form method="post" action="<?= e($module->url('duplicate')) ?>" data-quote-duplicate-form>
	<?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
	<div class="zaznam-formular">
<?php if ($canContacts): ?>
		<div class="zaznam-pole"><label for="kopie-kontakt"><?= e(t('Customer')) ?></label><?= $app->view->render('admin/pick', ['id' => 'kopie-kontakt', 'name' => 'contact_id', 'pick' => 'contacts',
			'url' => $app->url('admin.php?module=contacts&action=search_json'), 'options' => $contacts, 'selected' => (string) (int) ($q['contact_id'] ?? 0), 'specials' => [['0', '—']]]) ?></div>
<?php if ($companies !== []): ?>
		<div class="zaznam-pole"><label for="kopie-firma"><?= e(t('Company')) ?></label><?= $app->view->render('admin/pick', ['id' => 'kopie-firma', 'name' => 'company_id', 'pick' => 'companies',
			'url' => $app->url('admin.php?module=contacts&action=company_search_json'), 'options' => $companies, 'selected' => (string) (int) ($q['company_id'] ?? 0), 'specials' => [['0', '—']]]) ?></div>
<?php endif ?>
		<p class="napoveda"><?= e(t('Products are priced from the chosen customer’s price list. Discounts and manual prices stay only for the same customer and price list.')) ?></p>
<?php else: ?>
		<p class="napoveda" data-quote-duplicate-text><?= e(t('The copy keeps the customer’s details as text – choose the customer record in the draft if you get access.')) ?></p>
<?php endif ?>
	</div>
	<p class="tlacitka"><button class="tl" type="submit" data-quote-duplicate-create><?= e(t('Create draft')) ?></button></p>
</form>
