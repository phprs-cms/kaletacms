<?php

declare(strict_types=1);

use Kaleta\Admin\Kernel;

/* ---------- 4.1.7: a link from a notification e-mail opens its screen after the sign-in – only a plain screen of the administration ---------- */

check('4.1.7: screenLink() rebuilds the links of the notification e-mails', array_map(Kernel::screenLink(...), [
    ['module' => 'enquiries', 'action' => 'detail', 'id' => '3'],
    ['module' => 'newsletters', 'action' => 'edit', 'id' => '7'],
    ['module' => 'whistleblowing'],
    ['module' => 'pages', 'action' => '', 'id' => '', 'search' => 'x', 'sig' => 'y'],
    ['action' => 'inbox'],
    ['action' => 'inbox', 'open' => '12', 'id' => '5'],
]), [
    'admin.php?module=enquiries&action=detail&id=3',
    'admin.php?module=newsletters&action=edit&id=7',
    'admin.php?module=whistleblowing',
    'admin.php?module=pages',
    'admin.php?action=inbox',
    'admin.php?action=inbox&open=12',
]);
check('4.1.7: screenLink() is null for anything else', array_map(Kernel::screenLink(...), [
    [],
    ['module' => 'nonsense'],
    ['module' => ['pages']],
    ['module' => '//evil.example'],
    ['module' => 'pages', 'action' => 'delete', 'id' => '3'],
    ['module' => 'pages', 'action' => 'builder', 'id' => '3'],
    ['module' => 'pages', 'action' => ['edit']],
    ['module' => 'pages', 'action' => 'edit', 'id' => "3\n"],
    ['module' => 'pages', 'action' => 'edit', 'id' => '-3'],
    ['module' => 'pages', 'action' => 'edit', 'id' => '12345678901'],
    ['action' => 'logout'],
    ['action' => 'token'],
    ['action' => 'inbox', 'open' => 'x'],
]), array_fill(0, 13, null));
