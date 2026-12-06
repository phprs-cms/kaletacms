<?php

declare(strict_types=1);

/* ---------- 4.0: both guides say what a restore does with the signing key ---------- */
// Core\RestoreLedger::signingKeys keeps today's key over the backup's (3.46), so links withdrawn by a new key stay withdrawn.
// 4650 compares only chapters and lead-ins; the Czech guide said the opposite of the English one until 4.0.
$d400Text = fn (string $file): string => (string) preg_replace('/\s+/u', ' ', (string) file_get_contents(KALETA_ROOT . '/docs/' . $file));
check('4.0 docs: docs/guide.md and docs/prirucka.md both say that restoring a backup made before a new signing key keeps the new key', [
    str_contains($d400Text('guide.md'), 'Restoring a backup made before the new key keeps the new key (since 3.46).'),
    str_contains($d400Text('prirucka.md'), 'Obnova zálohy z doby před novým klíčem nový klíč ponechá (od 3.46).'),
    str_contains($d400Text('prirucka.md'), 'vrátí starý klíč'),
], [true, true, false]);
