<?php

declare(strict_types=1);

/* ---------- 3.34 third review F3: a stale update probe no longer blocks the move of job applications ---------- */
// 4.0 (SCHEMA-3): migration 0120 and the sealing of 0134, which waited for the time of the probe, are gone with the baseline,
// and so is the time itself – the Updater writes and clears only the probe.
$f3Updater = (string) file_get_contents(KALETA_ROOT . '/system/src/Core/Updater.php');
check('[source-pin] 4.0 SCHEMA-3: the update probe carries no time any more, and no reader of it is left',
    [str_contains($f3Updater, 'update_probe_at'), array_key_exists('update_probe_at', Kaleta\Core\Settings::DEFAULTS), array_key_exists('applications_probe_seen', Kaleta\Core\Settings::DEFAULTS),
        array_key_exists('private_files_probe_seen', Kaleta\Core\Settings::DEFAULTS), substr_count($f3Updater, "\$this->settings->set('update_probe', '');")],
    [false, false, false, false, 2]);
