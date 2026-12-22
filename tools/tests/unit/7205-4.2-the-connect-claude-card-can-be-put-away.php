<?php

declare(strict_types=1);

use Kaleta\Admin\Kernel;
use Kaleta\Core\Settings;

/* ---------- 4.2: Not now on the Connect Claude card – remembered on this site only ---------- */
$t7205Key = Kernel::FIRST_STEP_LISTS['claude'][0] ?? '';
check('4.2: Not now has its own setting – off by default, in no form, no site export and not for Claude', [$t7205Key, Settings::DEFAULTS[$t7205Key] ?? null, isset(array_merge(...array_values(Settings::fields()))[$t7205Key]),
    in_array($t7205Key, Settings::keysWith('export'), true), in_array($t7205Key, Settings::keysWith('mcp'), true)], ['claude_connect_hidden', '0', false, false, false]);
