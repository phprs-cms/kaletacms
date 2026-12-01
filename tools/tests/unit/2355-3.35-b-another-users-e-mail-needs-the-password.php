<?php

declare(strict_types=1);

use Kaleta\Admin\Modules\Users;

/* ---------- 3.35 B2: another user's e-mail changes only with the administrator's own password (owner decision 11 Nov 2026) ---------- */
// fixtures (fixtures.php, 3.59): what this file once took from an earlier one
$adminCs = require KALETA_SYSTEM . '/jazyky/admin-cs.php';
$adminDe = require KALETA_SYSTEM . '/jazyky/admin-de.php';
$a3312Es = require KALETA_SYSTEM . '/jazyky/admin-es.php';
$a3312Du = require KALETA_SYSTEM . '/jazyky/admin-de-du.php';
check('3.35 B2: what counts as a changed e-mail – letter case and spaces do not, a removed or another address does', [
    Users::emailChanges('jana@example.com', 'jana@example.com'), Users::emailChanges('jana@example.com', ' Jana@Example.COM '),
    Users::emailChanges('jana@example.com', ''), Users::emailChanges('', 'jana@example.com'), Users::emailChanges('jana@example.com', 'jana@example.org'), Users::emailChanges('', ''),
], [false, false, true, true, true, false]);
$i335bUsers = (string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Modules/Users.php');
check('[source-pin] 3.35 B2: the changed e-mail of another account joins the password and the second factor before confirmPassword, never one\'s own', [
    str_contains($i335bUsers, "\$emailChanged = \$id > 0 && !\$isSelf && self::emailChanges("),
    strpos($i335bUsers, '$emailChanged = ') < strpos($i335bUsers, '->freshProof('), // 3.35 review M2/L7: Auth::freshProof calls confirmPassword
    str_contains($i335bUsers, "'locked' => Auth::CONFIRM_LOCKED,") && str_contains($i335bUsers, ': self::PASSWORD_NEEDED,'),
], [true, true, true]);
$i335bTexts = [Users::PASSWORD_NEEDED, 'Needed only to change this user\'s e-mail, set a new password for them, turn off their two-factor sign-in or make them an administrator.']; // 3.35 review L7
check('3.35 B2: the texts are translated (cs, de, es); the one that addresses the reader has an informal German form', [
    array_values(array_filter($i335bTexts, fn (string $k): bool => !isset($adminCs[$k], $adminDe[$k], $a3312Es[$k]))),
    isset($a3312Du[Users::PASSWORD_NEEDED]),
], [[], true]);
