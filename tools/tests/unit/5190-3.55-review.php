<?php

declare(strict_types=1);

/* ---------- 3.55 review: the waiting for the customer – the guards that need a race or a failing database to show ---------- */

$r355Waiting = (string) file_get_contents(KALETA_SYSTEM . '/src/Core/EnquiryWaiting.php');
preg_match('/function set\(.*?\n    }\n/s', $r355Waiting, $r355Set);
check('3.55 review: EnquiryWaiting::set writes in one conditional statement – a row resolved or anonymised since its read is never marked, and that is refused',
    [str_contains($r355Set[0] ?? '', "WHERE idp = ? AND stav < 2 AND anonymizovano IS NULL'"), str_contains($r355Set[0] ?? '', "->update('poptavky'"),
        substr_count($r355Set[0] ?? '', 'A resolved enquiry does not wait for the customer')],
    [true, false, 2]);

$r355Quotes = (string) file_get_contents(KALETA_SYSTEM . '/src/Core/Quotes.php');
preg_match('/function customerDecision\(.*?\n    }\n/s', $r355Quotes, $r355Decision);
$r355Body = $r355Decision[0] ?? '';
$r355Clear = strpos($r355Body, 'EnquiryWaiting::clear');
check('3.55 review: the customer\'s quote decision ends the waiting only after its event and bell, and a database error there never fails the stored decision',
    [$r355Clear !== false && $r355Clear > (int) strpos($r355Body, 'Events::record') && $r355Clear > (int) strpos($r355Body, 'Inbox::notify'),
        (bool) preg_match('/EnquiryWaiting::clear[^}]*}\s*catch \(\\\\Throwable \$e\)/s', $r355Body), str_contains($r355Body, 'rethrowUnlessMissing')],
    [true, true, false]);
