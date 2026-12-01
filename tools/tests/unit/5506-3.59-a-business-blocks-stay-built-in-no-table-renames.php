<?php

declare(strict_types=1);

/*
 * 3.59 (SCOPE-1, SCOPE-9): the roadmap says the business blocks stay built-in, switchable extensions (nothing moves into
 * add-ons) and that 4.0 installs only over the final 3.x; no document promises any more that 4.0 renames the tables – the
 * renaming is cancelled for good. The changelog keeps its history and is not read here.
 */

$r359Docs = [];
foreach (array_merge(glob(KALETA_ROOT . '/docs/*.md') ?: [], glob(KALETA_ROOT . '/docs/*/*.md') ?: []) as $r359File) {
    if (basename($r359File) !== 'CHANGELOG.md') {
        $r359Docs[substr($r359File, strlen(KALETA_ROOT) + 1)] = (string) file_get_contents($r359File);
    }
}
$r359Promises = [];
foreach ($r359Docs as $r359Name => $r359Text) {
    foreach (['plans to rename the', 'Tables renamed to their English names', 'will rename the tables', '4.0 renames the tables', 'notice ahead of 4.0'] as $r359Phrase) {
        if (str_contains($r359Text, $r359Phrase)) {
            $r359Promises[] = "$r359Name: $r359Phrase";
        }
    }
}
check('3.59 SCOPE-9: no document promises that 4.0 renames the tables', $r359Promises, []);
$r359Roadmap = $r359Docs['docs/ROADMAP.md'] ?? '';
check('3.59 SCOPE-1/SCOPE-9: the roadmap keeps the business blocks built in and names the only way to 4.0', [
    str_contains($r359Roadmap, '**The business blocks stay built in'),
    str_contains($r359Roadmap, 'Nothing of them moves into add-ons'),
    str_contains($r359Roadmap, 'the renaming is cancelled for good'),
    str_contains($r359Roadmap, '**4.0 installs only over the final 3.x release (3.61).**'),
    str_contains($r359Roadmap, '3.58.1 proved that path from as far back as 3.12.1'),
], [true, true, true, true, true]);
check('3.59 SCOPE-1: every business block the roadmap names is a built-in extension of the catalog', array_values(array_diff(
    ['customers', 'pipeline', 'quotes', 'bookings', 'applications', 'newsletter', 'whistleblowing'], array_keys(Kaleta\Core\Extensions::CATALOG))), []);
check('3.59 SCOPE-9: the add-on guide says the tables keep their names', str_contains($r359Docs['docs/EXTENSIONS.md'] ?? '', 'Kaleta never renames them, not in 4.0 and not later'), true);
