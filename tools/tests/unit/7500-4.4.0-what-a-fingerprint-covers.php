<?php

declare(strict_types=1);

// 4.4.0: the fingerprint of what was shown (Core\PublishOne). It changes with every edit, never with what the site writes by
// itself – otherwise a visit or the link check between opening the screen and the click would leave the change out.
use Kaleta\Core\PublishOne;

$t7500 = fn (string $kind, array $row): ?string => (new ReflectionMethod(PublishOne::class, 'digest'))->invoke(null, $kind, $row);
$t7500News = ['idc' => 7, 'titulek' => 'Praha', 'text' => '<p>A</p>', 'datum' => '2026-03-01 08:00:00', 'visible' => 0, 'visit' => 3, 'oznameno' => null, 'odkazy_cas' => null, 'hledani' => null, 'smazano' => null];
$t7500Item = ['idp' => 7, 'nazev' => 'Praha', 'data' => '{}', 'zobrazit' => 0, 'zverejnit_od' => null, 'links_checked' => null, 'hledani' => null, 'smazano' => null];
$t7500Hours = ['id' => 7, 'date_from' => '2026-12-24', 'date_to' => '2026-12-24', 'closed' => 1, 'hours' => '', 'note' => '', 'proposed' => 1];

check('4.4.0: a fingerprint is 16 hex characters', array_map(fn (?string $f): int => preg_match('/^[0-9a-f]{16}$/D', (string) $f), [$t7500('news', $t7500News), $t7500('item', $t7500Item), $t7500('hours', $t7500Hours), $t7500('page', ['stavba_koncept' => '{}', 'smazano' => null])]), [1, 1, 1, 1]);
check('4.4.0: what the site writes by itself is no change', [$t7500('news', ['visit' => 4, 'oznameno' => '2026-03-02 08:00:00', 'odkazy_cas' => '2026-03-02 08:00:00', 'hledani' => 'praha a'] + $t7500News), $t7500('item', ['links_checked' => '2026-03-02 08:00:00', 'hledani' => 'praha'] + $t7500Item)],
    [$t7500('news', $t7500News), $t7500('item', $t7500Item)]);
check('4.4.0: every edit is one, also of the date', [$t7500('news', ['titulek' => 'praha'] + $t7500News) === $t7500('news', $t7500News), $t7500('news', ['datum' => '2026-03-02 08:00:00'] + $t7500News) === $t7500('news', $t7500News),
    $t7500('item', ['data' => '{"a":1}'] + $t7500Item) === $t7500('item', $t7500Item), $t7500('hours', ['note' => 'x'] + $t7500Hours) === $t7500('hours', $t7500Hours)], [false, false, false, false]);
check('4.4.0: the fingerprint of a page is the one its list shows (SHA2 of the draft)', $t7500('page', ['stavba_koncept' => '{"v":1}', 'smazano' => null]), substr(hash('sha256', '{"v":1}'), 0, 16));
check('4.4.0: what is on the site, in the trash or without a draft has nothing to publish', [$t7500('news', ['visible' => 1] + $t7500News), $t7500('news', ['smazano' => '2026-03-02 08:00:00'] + $t7500News), $t7500('item', ['zobrazit' => 1] + $t7500Item),
    $t7500('item', ['smazano' => '2026-03-02 08:00:00'] + $t7500Item), $t7500('hours', ['proposed' => 0] + $t7500Hours), $t7500('page', ['stavba_koncept' => null, 'smazano' => null]), $t7500('page', ['stavba_koncept' => '{}', 'smazano' => '2026-03-02 08:00:00'])], array_fill(0, 7, null));
