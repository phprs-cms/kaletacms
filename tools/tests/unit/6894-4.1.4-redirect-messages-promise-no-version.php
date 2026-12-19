<?php

declare(strict_types=1);

// 4.1.4: two old addresses that differ only in accents still cannot both have a target – the messages said "until Kaleta 4.0"
use Kaleta\Core\RedirectRules;

check('4.1.4: the messages about two addresses that differ in accents promise no version', [str_contains(RedirectRules::TWIN, 'Kaleta'), str_contains(Kaleta\Admin\Modules\Redirects::TWIN, 'Kaleta')], [false, false]);
