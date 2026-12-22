<?php

declare(strict_types=1);

// 4.3.0: the cards of the page layouts (New page) name the sections each layout brings; a text layout has none.
use Kaleta\Builder\Library;

$t7330 = array_map(Library::templateSections(...), array_combine(array_keys(Library::PAGE_TEMPLATES), array_keys(Library::PAGE_TEMPLATES)));
check('4.3.0: every page layout names all its sections', array_filter(array_keys(Library::PAGE_TEMPLATES),
    fn (string $key): bool => count(array_filter($t7330[$key])) !== count(Library::PAGE_TEMPLATES[$key][1])), []);
check('4.3.0: the privacy policy is a text page, an unknown layout has no sections', [$t7330['zasady'], Library::templateSections('no-such-layout')], [[], []]);
