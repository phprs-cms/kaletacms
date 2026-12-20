<?php

declare(strict_types=1);
/* ---------- 4.1.8: a form opened before a colleague saved the record (Admin\StaleForm) ---------- */

use Kaleta\Admin\StaleForm;

$a7122Was = ['value' => '100.00', 'currency' => 'CZK', 'vat_id' => 'CZ1', 'owner_id' => '0', 'note' => "a\nb"];
$a7122Posted = ['value' => '100.00', 'currency' => 'CZK', 'vat_id' => 'CZ2', 'owner_id' => 0, 'note' => "a\r\nb"];
check('4.1.8: only the changed fields count – line ends and nobody are no change, a VAT number is text', StaleForm::changed($a7122Posted, $a7122Was), ['vat_id' => 'CZ2']);
check('4.1.8: … a value brings its currency; a field the form sent no original of stays',
    StaleForm::changed(['value' => '5', 'phone' => '1'] + $a7122Posted, $a7122Was, ['value', 'currency']), ['value' => '5', 'phone' => '1', 'vat_id' => 'CZ2', 'currency' => 'CZK']);
$a7122Refuse = function (array $changed, array $now) use ($a7122Was): string {
    try {
        StaleForm::refuse($changed, $a7122Was, $now, ['vat_id' => 'VAT number', 'owner_id' => 'Responsible person']);
    } catch (\DomainException $e) {
        return $e->getMessage();
    }

    return 'saved';
};
check('4.1.8: refused only when someone else changed the same field to something else', [
    $a7122Refuse(['vat_id' => 'CZ2'], ['vat_id' => 'CZ1', 'owner_id' => 7]), $a7122Refuse(['vat_id' => 'CZ2'], ['vat_id' => 'CZ2']), $a7122Refuse(['phone' => '1'], ['phone' => '2']),
    str_contains($a7122Refuse(['vat_id' => 'CZ2', 'owner_id' => 3], ['vat_id' => 'CZ9', 'owner_id' => 7]), 'VAT number: CZ9; Responsible person.')], ['saved', 'saved', 'saved', true]);
check('4.1.8: the form carries the stored values escaped, a new record none', [StaleForm::inputs(['id' => 4, 'note' => '"<b>', 'owner_id' => null], ['note', 'owner_id']), StaleForm::inputs(['id' => 0, 'note' => 'x'], ['note'])],
    ['<input type="hidden" name="was[note]" value="&quot;&lt;b&gt;"><input type="hidden" name="was[owner_id]" value="0">', '']);
