<?php

declare(strict_types=1);

use Kaleta\Core\AgentJournal;

/* ---------- 4.2.0: undo of a Claude session – the columns the site stamps by itself are no later change of a person ---------- */

check('4.2.0: a news item announced, read or link-checked after the session is the same row; a changed title is not', [
    AgentJournal::same(['idc' => 1, 'titulek' => 'A', 'oznameno' => '2026-12-20 10:00:00', 'visit' => 7, 'odkazy_cas' => '2026-12-20 10:01:00'], ['idc' => 1, 'titulek' => 'A', 'oznameno' => null, 'visit' => 0, 'odkazy_cas' => null], 'novinky'),
    AgentJournal::same(['idc' => 1, 'titulek' => 'B', 'oznameno' => null], ['idc' => 1, 'titulek' => 'A', 'oznameno' => null], 'novinky'),
], [true, false]);
check('4.2.0: pages and collection items whose links were checked meanwhile too; the same column of another table still counts', [
    AgentJournal::same(['ids' => 1, 'links_checked' => '2026-12-20 10:00:00'], ['ids' => 1, 'links_checked' => null], 'stranky'),
    AgentJournal::same(['idp' => 1, 'links_checked' => '2026-12-20 10:00:00'], ['idp' => 1, 'links_checked' => null], 'kolekce_polozky'),
    AgentJournal::same(['id' => 1, 'visit' => 2], ['id' => 1, 'visit' => 1], 'kategorie'),
], [true, true, false]);
check('4.2.0: a restored row keeps what the site stamped – no lost reads, no second announcement', AgentJournal::withoutStamps('novinky', ['titulek' => 'A', 'visible' => 0, 'oznameno' => null, 'visit' => 0, 'odkazy_cas' => null]),
    ['titulek' => 'A', 'visible' => 0]);
