<?php

declare(strict_types=1);

use Kaleta\Core\GoogleBusiness;
use Kaleta\Core\Hours;

/* ---------- 4.1.4: hours over midnight for Google – the profile wants the closing on the next day, the structured data as written ---------- */
$u6881At = fn (array $t): string => sprintf('%d:%02d', $t['hours'], $t['minutes']);
$u6881Week = ['Monday' => [['11:00', '14:00'], ['17:00', '01:00']], 'Friday' => [['17:00', '00:00']], 'Saturday' => [['09:00', '05:00']], 'Sunday' => [['20:00', '04:30']]];
check('4.1.4: the regular week – a night closes on the next day (Sunday on Monday), 0:00 is 24:00 of the same day, what is no night stays as written',
    array_map(fn (array $p): string => $p['openDay'] . ' ' . $u6881At($p['openTime']) . ' ' . $p['closeDay'] . ' ' . $u6881At($p['closeTime']), GoogleBusiness::regularHours($u6881Week)['periods']),
    ['MONDAY 11:00 MONDAY 14:00', 'MONDAY 17:00 TUESDAY 1:00', 'FRIDAY 17:00 FRIDAY 24:00', 'SATURDAY 9:00 SATURDAY 5:00', 'SUNDAY 20:00 MONDAY 4:30']);
$u6881Date = fn (array $d): string => sprintf('%d-%02d-%02d', $d['year'], $d['month'], $d['day']);
$u6881Exception = fn (string $hours): array => ['from' => '2026-12-31', 'to' => '2026-12-31', 'closed' => false, 'hours' => $hours];
check('4.1.4: an exception over midnight ends on the next day, at 11:59 at the latest (the limit of Google)',
    array_map(fn (array $p): string => $u6881Date($p['startDate']) . ' ' . $u6881Date($p['endDate']) . ' ' . $u6881At($p['closeTime']),
        GoogleBusiness::specialHours([$u6881Exception('18-2'), $u6881Exception('18-0'), $u6881Exception('20-13'), $u6881Exception('9-12')], new DateTimeImmutable('2026-12-20'))['specialHourPeriods']),
    ['2026-12-31 2027-01-01 2:00', '2026-12-31 2026-12-31 24:00', '2026-12-31 2027-01-01 11:59', '2026-12-31 2026-12-31 12:00']);
// developers.google.com, Local business: "For hours past midnight, define opening and closing hours using a single OpeningHoursSpecification property" (Saturday 18:00–03:00)
check('4.1.4: the structured data of the site write a night as one specification of the day it opens, as Google documents it',
    Hours::specification('Sa 18:00-03:00', 'en'), [['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Saturday'], 'opens' => '18:00', 'closes' => '03:00']]);
