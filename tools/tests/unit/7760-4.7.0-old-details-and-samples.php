<?php

declare(strict_types=1);

use Kaleta\Builder\SampleContent;
use Kaleta\Core\Attention;
use Kaleta\Core\OldDetails;

/* ---------- 4.7.0: the old details of the business in the texts (Core\OldDetails) and pages with sample texts ---------- */
$o470Company = ['company_name' => 'Example Ltd', 'company_phone' => '+420 577 123 456', 'company_email' => 'info@example.com', 'company_street' => 'Dlouhá 1', 'company_city' => 'Vzorov', 'company_postcode' => '760 01'];
$o470Says = function (array $changed, string $text, array $before = [], ?array $build = null) use ($o470Company): string {
    $changes = OldDetails::changes($before + $o470Company, $changed + $before + $o470Company);

    return implode(' ', array_column(array_filter($changes, fn (array $c): bool => OldDetails::says(OldDetails::said(['text' => $text, 'build' => $build]), $c['patterns'])), 'kind'));
};
$o470Each = fn (array $changed, array $texts, array $before = []): array => array_values(array_filter($texts, fn (string $t): bool => $o470Says($changed, $t, $before) !== ''));
$o470Phone = ['company_phone' => '+420 577 999 999'];

$o470Same = ['577123456', '577 123 456', '+420 577 123 456', '00420577123456', '(+420) 577-123-456', 'tel. 577&nbsp;123&nbsp;456, fax 577 000 000', '<p>577 123 456</p><p>577 123 457</p>', 'Call 577 123 456.', '577 123 456 8:00–16:00',
    '577 123 456/12', '<a href="tel:+420577123456">Call us</a>', '<a href="tel:%2B420%20577%20123%20456">Call us</a>', '<a href="https://wa.me/420577123456">WhatsApp</a>'];
check('4.7.0 old phone: the same number however it is spaced, with or without the country code, also only in a link', $o470Each($o470Phone, $o470Same), $o470Same);
$o470Other = ['1577123456', '5771234567', '577 123 456 789', '12 577 123 456', '577123456/0800', '19-577123456/0800', '+421 577 123 456', '00421577123456', '577 123 457', 'EAN577123456', '577.123.456.50', '577 123', '577 999 999', '{{fact.phone}}'];
check('4.7.0 old phone: not in a longer number, a bank account, a code, a number of another country, nor the new one', $o470Each($o470Phone, $o470Other), []);
check('4.7.0 old phone: stored without the country code, found with any; the 0 dialled inside the country and (0) are the same number',
    [$o470Each($o470Phone, ['+420 577 123 456', '577 123 456', '9577123456'], ['company_phone' => '577 123 456']), $o470Each(['company_phone' => ''], ['030 1234567', '+49 (0)30 1234567', '0049 30 1234567', '+43 30 1234567'], ['company_phone' => '+49 30 1234567'])],
    [['+420 577 123 456', '577 123 456'], ['030 1234567', '+49 (0)30 1234567', '0049 30 1234567']]);
check('4.7.0 old phone: written another way, unchanged, empty before or too short – nothing to look for', array_map(fn (array $c): int => count(OldDetails::changes(['company_phone' => $c[0]], ['company_phone' => $c[1]])),
    [['+420 577 123 456', '577123456'], ['577123456', '577123456'], ['', '577123456'], ['112', '577123456'], ['577123456', '577 123 457']]), [0, 0, 0, 0, 1]);

$o470Mail = ['Write to INFO@Example.com.', '<a href="mailto:info@example.com?subject=x">Write</a>', 'info@example.com, sales@example.com'];
check('4.7.0 old e-mail: the whole address in any case, also only in a link', $o470Each(['company_email' => 'new@example.com'], [...$o470Mail, 'my.info@example.com', 'info@example.com.au', 'info@example.company', 'x-info@example.com']), $o470Mail);
check('4.7.0 an old value another field still has is not old', OldDetails::changes(['company_email' => 'a@example.com'], ['company_email' => 'b@example.com', 'company_register' => 'A@example.com']), []);

$o470Street = ['Dlouhá 1, Vzorov', 'DLOUHÁ  1', '<p>Dlouhá 1<br>760 01 Vzorov</p>'];
check('4.7.0 old address: the street as whole words', $o470Each(['company_street' => 'Krátká 5'], [...$o470Street, 'Dlouhá 12', 'Dlouhá 1a', 'Dlouhá 1/5', 'Předlouhá 1', 'Krátká 5, Vzorov']), $o470Street);
$o470Town = ['Dlouhá 1<br>760 01 Vzorov', 'Vzorov, 76001', 'Dlouhá 1, Vzorov'];
check('4.7.0 old address: a town counts beside the old street or postcode only, a postcode beside the old town', [$o470Each(['company_city' => 'Jinov', 'company_postcode' => '100 00'], [...$o470Town, 'We deliver to Vzorov.', 'Price 76 001 Kč']),
    $o470Each(['company_postcode' => '760 02'], ['760 01 Vzorov', '760 02 Vzorov', 'Dlouhá 1, Vzorov', '76001'])], [$o470Town, ['760 01 Vzorov']]);
check('4.7.0 old address: what the new one says too is not old', $o470Each(['company_city' => 'Vzorov 5'], ['Dlouhá 1, 760 01 Vzorov 5', '760 01 Vzorov']), []);
$o470Build = ['v' => 1, 'deti' => [['id' => 'a', 'typ' => 'sekce', 'deti' => [['id' => 'b', 'typ' => 'mapa', 'obsah' => ['body' => [['popis' => 'Phone 577 123 456']]]]]]]];
check('4.7.0 a text of a build the plain text of the page leaves out is read too, whatever its element', $o470Says($o470Phone, '', [], $o470Build), 'phone');

check('4.7.0 the dashboard: a row for pages with sample texts, after the other warnings and before the requests; then not everything is all right', [
    array_column(Attention::of(['samples' => 2, 'not_found' => 1, 'requests' => [['id' => 1, 'title' => 'x', 'state' => 'review', 'words' => 'x', 'todo' => 'x', 'updated_at' => '2026-12-22 09:30:00']]], 0)['rows'], 'count', 'kind') + ['request' => 1],
    Attention::of(['samples' => 2], 0)['calm'], count(Attention::of(['samples' => 0], 0)['calm'])], [['not_found' => 1, 'samples' => 2, 'request' => 1], [], 1]);
check('4.7.0 a page with sample content: its published build, or its text when it has none', [
    SampleContent::inPage(null, '<p>Call [your phone]</p>'), SampleContent::inPage(null, '<p>Call us</p>'),
    SampleContent::inPage((string) json_encode(['v' => 1, 'deti' => [['id' => 'a', 'typ' => 'text', 'znacka' => 'p', 'obsah' => ['html' => '<p>Real words.</p>']]]]), '<p>[left over]</p>')], [true, false, false]);
