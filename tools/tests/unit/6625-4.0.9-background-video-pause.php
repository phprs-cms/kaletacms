<?php

declare(strict_types=1);

use Kaleta\Front\Seo;

/* ---------- 4.0.9: a section's background video gets a pause button (image/web.js), and the calm mode of the accessibility toolbar stops it ---------- */
// the button, its hiding in the calm mode and with reduced motion: browser step 0530; the script kept on such a page: smoke 6620
check('4.0.9: the two labels of the button are texts of the site script, so the site dictionary translates them', [
    in_array('Pause background video', Seo::SCRIPT_TEXTS, true), in_array('Play background video', Seo::SCRIPT_TEXTS, true),
], [true, true]);
