<?php

declare(strict_types=1);

/* ---------- 4.1.2 I57: the mode of a backup file – closed only when the account that owns Kaleta can still read it over FTP ---------- */
use Kaleta\Core\Backup as T6800Backup;

// closedMode(PHP's user, the owner of Kaleta, is the folder only his, can the owner read it through the group, the mode without this rule)
check('4.1.2 I57: PHP runs as the owner of Kaleta – 0600 in a folder only he writes, 0640 where somebody else writes too; the group does not matter', [
    T6800Backup::closedMode(501, 501, true, false, 0644), T6800Backup::closedMode(501, 501, true, true, 0644), T6800Backup::closedMode(501, 501, false, false, 0664)],
    [0600, 0600, 0640]);
check('4.1.2 I57: PHP runs as another user (mod_php) – 0640 when the owner reads the file through its group, otherwise the mode the server gives every new file', [
    T6800Backup::closedMode(33, 501, true, true, 0644), T6800Backup::closedMode(33, 501, false, true, 0664), T6800Backup::closedMode(33, 501, true, false, 0644), T6800Backup::closedMode(33, 501, false, false, 0640)],
    [0640, 0640, 0644, 0640]);
