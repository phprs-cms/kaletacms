<?php

declare(strict_types=1);

use Kaleta\Core\Booking;
use Kaleta\Core\Hours;
use Kaleta\Core\Preorders;

/* ---------- 4.1.2: hours that close at or after midnight run until the end of their day – status, bookings and pre-orders alike ---------- */

check('4.1.2 Hours::closing – at midnight, after it and past 24:00 is the end of the day, anything else stays', array_map(fn (array $r): string => Hours::closing(...$r), [
    ['11:00', '00:00'], ['17:00', '01:00'], ['11:00', '24:00'], ['24:00', '24:30'], ['20:00', '24:30'], ['09:00', '17:00'], ['10:00', '04:00']]),
    ['24:00', '24:00', '24:00', '24:00', '24:00', '17:00', '24:00']);
check('4.1.2 Preorders::slots – pickup hours 0:00-0:00 are a pickup point open all day, as before', count(Preorders::slots([['00:00', '00:00']], 60)), 24);
check('4.1.2 Hours::closing – "9-5" meant as 9–17 and "0:00-0:00" of a closed day are no hours past midnight: not open, no times; no pickup for 9-5', [
    array_map(fn (array $r): string => Hours::closing(...$r), [['09:00', '05:00'], ['00:00', '00:00'], ['09:00', '09:00']]),
    Hours::status(array_fill_keys(Hours::DAYS, [['09:00', '05:00']]), [], new DateTimeImmutable('2026-12-18 20:00'))['open'], Hours::status(array_fill_keys(Hours::DAYS, [['00:00', '00:00']]), [], new DateTimeImmutable('2026-12-18 20:00'))['open'],
    Booking::free([['09:00', '05:00'], ['00:00', '00:00']], [], [], 60, 0, 60, '2026-12-18', new DateTimeImmutable('2026-12-17 10:00'), 0, 400), Preorders::slots([['09:00', '05:00']], 60)],
    [['05:00', '00:00', '09:00'], false, false, [], []]);
$u6790Due = fn (array $week, string $from, int $hours): string => Kaleta\Front\NextSteps::deadline($week, [], new DateTimeImmutable($from), $hours)->format('Y-m-d H:i');
check('4.1.2 NextSteps::deadline – the evening until midnight counts as working hours, the night does not', [
    $u6790Due(array_fill_keys(Hours::DAYS, [['11:00', '00:00']]), '2026-12-21 23:00', 4), $u6790Due(['Monday' => [['09:00', '17:00']], 'Friday' => [['17:00', '01:00']]], '2026-12-25 17:00', 2)],
    ['2026-12-22 14:00', '2026-12-25 19:00']);
$u6790Week = array_fill_keys(Hours::DAYS, [['11:00', '14:00'], ['17:00', '01:00']]);
$u6790Status = fn (string $at, array $week, array $exceptions = []): array => [($st = Hours::status($week, $exceptions, new DateTimeImmutable($at)))['open'], $st['until'], $st['next']?->format('Y-m-d H:i')];
check('4.1.2 Hours::status – open in the evening until the end of the day, closed after midnight and in the break', [
    $u6790Status('2026-12-18 20:00', $u6790Week), $u6790Status('2026-12-18 23:59', $u6790Week), $u6790Status('2026-12-19 00:30', $u6790Week), $u6790Status('2026-12-18 15:00', $u6790Week),
    $u6790Status('2026-12-18 20:00', array_fill_keys(Hours::DAYS, [['11:00', '00:00']])),
    $u6790Status('2026-12-18 20:00', [], [['from' => '2026-12-18', 'to' => '2026-12-18', 'closed' => false, 'hours' => '18:00-02:00', 'note' => '']])],
    [[true, '24:00', null], [true, '24:00', null], [false, null, '2026-12-19 11:00'], [false, null, '2026-12-18 17:00'], [true, '24:00', null], [true, '24:00', null]]);
$u6790Now = new DateTimeImmutable('2026-12-17 10:00');
$u6790Free = fn (array $ranges, string $day = '2026-12-18'): array => Booking::free($ranges, [], [], 60, 0, 60, $day, $u6790Now, 0, 400);
check('4.1.2 Booking::free – the evening until midnight, never a time of the next day, also when the clocks change', [
    $u6790Free([['21:00', '00:00']]), $u6790Free([['11:00', '13:00'], ['22:00', '02:00']]), $u6790Free([['24:00', '24:30'], ['23:00', '24:30']]), $u6790Free([['22:00', '00:00']], '2027-03-28')],
    [['21:00', '22:00', '23:00'], ['11:00', '12:00', '22:00', '23:00'], ['23:00'], ['22:00', '23:00']]);
check('4.1.2 Preorders::slots – the evening range is offered until midnight, no 24:00 or later', [
    Preorders::slots([['17:00', '01:00']], 60), Preorders::slots([['11:00', '12:00'], ['22:00', '02:00']], 60), Preorders::slots([['24:00', '24:30'], ['23:00', '24:30']], 30)],
    [['17:00', '18:00', '19:00', '20:00', '21:00', '22:00', '23:00'], ['11:00', '22:00', '23:00'], ['23:00', '23:30']]);
check('4.1.2 Booking::parseHours – the own hours of a person may close at 00:00; a closing before the opening is still refused', [
    Booking::parseHours([5 => '9-12, 18:00-00:00']), Booking::parseHours([5 => '17-9']), Booking::parseHours([5 => '9-9'])],
    [[5 => [['09:00', '12:00'], ['18:00', '24:00']]], null, null]);

/* ---------- 4.1.2: the buffer kept free after a booking is the one of its own service ---------- */

$u6790Busy = fn (int $own, int $duration, int $buffer): array => Booking::free([['08:00', '12:00']], [['2026-12-18 09:00:00', '2026-12-18 10:00:00', $own]], [], $duration, $buffer, 30, '2026-12-18', $u6790Now, 0, 60);
check('4.1.2 Booking::free – a service without a buffer does not start in the buffer of the booking before it; after a booking without a buffer the next starts at once; the new buffer fits before a booking', [
    $u6790Busy(30, 30, 0), $u6790Busy(0, 30, 30), $u6790Busy(0, 30, 0)],
    [['08:00', '08:30', '10:30', '11:00', '11:30'], ['08:00', '10:00', '10:30', '11:00', '11:30'], ['08:00', '08:30', '10:00', '10:30', '11:00', '11:30']]);
