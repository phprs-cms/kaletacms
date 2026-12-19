<?php

declare(strict_types=1);

/* ---------- 4.1.2 I57: the account that must be able to download a backup – root reads every file, so its files are no reason to leave backups open ---------- */
use Kaleta\Core\Backup as T6825Backup;

check('4.1.2 I57: the files belong to another account – it must read the backup; to root, to PHP\'s own account or to nobody known – PHP\'s account', [
    T6825Backup::reader(33, 501), T6825Backup::reader(33, 0), T6825Backup::reader(501, 501), T6825Backup::reader(33, false)],
    [501, 33, 501, 33]);
check('4.1.2 I57: code deployed as root with PHP as www-data – 0600, or 0640 in a shared folder, not the open mode of the server', [
    T6825Backup::closedMode(33, T6825Backup::reader(33, 0), true, false, 0644), T6825Backup::closedMode(33, T6825Backup::reader(33, 0), false, false, 0644)],
    [0600, 0640]);
