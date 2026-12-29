<?php

declare(strict_types=1);

/* ---------- 4.7.0: one 24-hour time field in the administration (Admin\TimeField); the type of an interview ---------- */
use Kaleta\Admin\TimeField;
use Kaleta\Core\Interviews;

check('4.7.0 TimeField::parse: the loose forms, the stored one and a time with seconds', array_map(TimeField::parse(...), ['14:30', '14.30', '1430', '930', '9', '09', '9:10', ' 08:05 ', '0', '23:59', '00:00', '14:30:00', '']),
    ['14:30', '14:30', '14:30', '09:30', '09:00', '09:00', '09:10', '08:05', '00:00', '23:59', '00:00', '14:30', '']);
check('4.7.0 TimeField::parse: what is no time of day', array_filter(array_map(TimeField::parse(...), ['25:00', '24:00', '24', '2460', '9:5', '14:60', 'abc', '2 pm', '14:30 PM', '14:', ':30', '-1', '14:30x', "14:30\nx", '14:30:99', '12345']), is_string(...)), []);
$t4700 = function (callable $call): string { try { return (string) $call(); } catch (DomainException $e) { return $e->getMessage(); } };
check('4.7.0 TimeField::moment: both fields, the old single field, the whole day, and what is refused', [
    TimeField::moment('2027-01-12', '930'), TimeField::moment('2027-01-12T09:10', null), TimeField::moment('', ''), TimeField::moment('2027-01-12', '', false),
    $t4700(fn () => TimeField::moment('2027-01-12', '')), $t4700(fn () => TimeField::moment('', '9')), $t4700(fn () => TimeField::moment('2027-01-12', '25:00'))],
    ['2027-01-12T09:30', '2027-01-12T09:10', '', '2027-01-12', t(TimeField::TIME_MISSING), t(TimeField::DATE_MISSING), t(TimeField::NOT_UNDERSTOOD, '25:00')]);
$t4700Field = TimeField::dateAndTime('data[term]', '2027-01-12 09:10:00', ['id' => 'x', 'required' => true]);
check('4.7.0 TimeField::dateAndTime: the date keeps the name, the time comes under a second one; the stored time exactly; what was typed is escaped', [
    str_contains($t4700Field, 'type="date" name="data[term]" value="2027-01-12" id="x" required>'), str_contains($t4700Field, 'name="data_time[term]" value="09:10" aria-label="' . t('Time') . '" required data-time>'),
    str_contains(TimeField::dateAndTime('at', TimeField::typed('2027-01-12', '"><b>')), 'name="at_time" value="&quot;&gt;&lt;b&gt;"'), str_contains(TimeField::dateAndTime('at', '2027-01-12'), 'name="at_time" value=""')], [true, true, true, true]);

// the browser's own time picker follows the region of the computer (AM and PM) – no screen of the administration has it any more
$t4700Native = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM . '/views/admin', FilesystemIterator::SKIP_DOTS)) as $t4700File) {
    if ($t4700File instanceof SplFileInfo && preg_match('/type="(time|datetime-local)"/', (string) file_get_contents($t4700File->getPathname())) === 1) {
        $t4700Native[] = $t4700File->getFilename();
    }
}
foreach (['stavitel.js', 'admin.js', 'editor.js'] as $t4700File) {
    if (str_contains((string) file_get_contents(dirname(KALETA_SYSTEM) . '/image/' . $t4700File), "'datetime-local'")) {
        $t4700Native[] = $t4700File;
    }
}
check('4.7.0 no native time picker in the administration and the builder – Admin\TimeField', $t4700Native, []);

check('4.7.0 the type of an interview follows from what is stored', array_map(Interviews::type(...), [['place' => 'Office', 'video_url' => ''], ['place' => '', 'video_url' => 'https://meet.example.com/a'],
    ['place' => 'Office', 'video_url' => 'https://meet.example.com/a'], ['place' => null, 'video_url' => null]]), ['in_person', 'online', 'both', 'in_person']);
check('4.7.0 the online interview has its own words – the uptime column of the Fleet health table still says "Online" in every language', array_map(function (string $l): array {
    $words = require KALETA_SYSTEM . '/jazyky/admin-' . $l . '.php';
    return [$words[Kaleta\Fleet\Health::SHORT['uptime']] ?? Kaleta\Fleet\Health::SHORT['uptime'], $words[Interviews::TYPES['online']] ?? ''];
}, ['cs', 'de', 'es']), [['Online', 'Online schůzka'], ['Online', 'Online-Termin'], ['En línea', 'Reunión en línea']]);
