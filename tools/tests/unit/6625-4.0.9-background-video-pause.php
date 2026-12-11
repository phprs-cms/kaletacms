<?php

declare(strict_types=1);

use Kaleta\Builder\Elements\Section;
use Kaleta\Front\Seo;

/* ---------- 4.0.9: a section's background video gets a pause button (image/web.js), and the calm mode of the accessibility toolbar stops it ---------- */
check('4.0.9: the calm mode hides the background video and its button, as reduced motion does', [
    str_contains(Section::baseCss(), ':root.ka-klid :is(.ka-video-pozadi, .ka-video-pauza) { display: none; }'),
    str_contains(Section::baseCss(), '@media (prefers-reduced-motion: reduce) { .ka-video-pozadi, .ka-video-pauza { display: none; } }'),
], [true, true]);
check('4.0.9: the two labels of the button are texts of the site script, so the site dictionary translates them', [
    in_array('Pause background video', Seo::SCRIPT_TEXTS, true), in_array('Play background video', Seo::SCRIPT_TEXTS, true),
], [true, true]);
