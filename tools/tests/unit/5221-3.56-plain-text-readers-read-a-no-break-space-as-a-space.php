<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Core\Search;
use Kaleta\Core\SearchIndex;

/* ---------- 3.56 (B3): plain-text readers treat a kept no-break space as a space ---------- */
$pt5221Build = ['v' => 1, 'deti' => [['id' => 'a1', 'typ' => 'nadpis', 'znacka' => 'h2', 'obsah' => ['text' => 'Pobočka v&nbsp;Praze']],
    ['id' => 'a2', 'typ' => 'text', 'obsah' => ['html' => '<p>Hotel v&nbsp;Praze nabízí balíky do 10&nbsp;kg a dodání do druhého dne pro celé město.</p>']]]];
check('3.56: plain_text() (llms.txt, item descriptions) reads &nbsp; as a space', plain_text('<p>v&nbsp;Praze, 10&nbsp;kg</p>'), 'v Praze, 10 kg');
check('3.56: the text of a build (Build::asText) read as plain text has spaces', plain_text(Build::asText($pt5221Build)), 'Pobočka v Praze Hotel v Praze nabízí balíky do 10 kg a dodání do druhého dne pro celé město.');
check('3.56: a page description cut from its text has spaces', Kaleta\Front\Kernel::descriptionFrom(Build::asText($pt5221Build)), 'Hotel v Praze nabízí balíky do 10 kg a dodání do druhého dne pro celé město.');
check('3.56: the search index normalizes v&nbsp;Praze like v Praze', Search::normalize('<p>v&nbsp;Praze</p>'), Search::normalize('v Praze'));
check('3.56: a search for "v Praze" finds a page whose build says v&nbsp;Praze', str_contains(SearchIndex::text('stranky', ['titulek' => 'Kontakt', 'stavba' => Build::toJson($pt5221Build)]), Search::normalize('v Praze')), true);
