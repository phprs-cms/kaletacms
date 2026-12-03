<?php

declare(strict_types=1);

/* ---------- 3.61 (NEW-7): after 3.61 a 3.x release adds no migration (tools/check-migrations.php) ---------- */

require_once KALETA_ROOT . '/tools/check-migrations.php';

$n7Current = [143 => ['0143-a.sql'], 144 => ['0144-b.php'], 145 => ['0145-c.sql']];
check('3.61 NEW-7: the freeze applies to a 3.x release after 3.61 only – not to 3.60, 3.61 itself, its release candidate or any 4.x',
    array_map('frozen_line_applies', ['3.60.0', '3.61.0', '3.61.0-rc1', '3.61.1', '3.62.0', '4.0.0', '4.1.3']),
    [false, false, false, true, true, false, false]);
check('3.61 NEW-7: on 3.61.1 a migration above the baseline is refused, the ones at or below it pass; 3.61.0 and 4.0.0 pass anything',
    [count(frozen_line_errors('3.61.1', $n7Current, 144)), str_starts_with(frozen_line_errors('3.61.1', $n7Current, 144)[0] ?? '', '0145-c.sql: '),
        frozen_line_errors('3.61.1', $n7Current, 145), frozen_line_errors('3.61.0', $n7Current, 100), frozen_line_errors('4.0.0', $n7Current, 100)],
    [1, true, [], [], []]);
check('3.61 NEW-7: without the frozen tag in the clone a 3.x release after 3.61 fails instead of passing unchecked',
    [count(frozen_line_errors('3.61.1', $n7Current, null)), frozen_line_errors('3.61.0', $n7Current, null)], [1, []]);
