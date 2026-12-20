<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Opening hours with exceptions (2.10). The week stays in Business details (company_hours, as people write it); the
 * exceptions – holidays, a closed day, shorter hours – are dated rows in ka_hours_exceptions. From both the site knows
 * whether it is open now, the hours of today, shows a notice bar a few days ahead until an exception ends, and adds the
 * exceptions to the structured data (specialOpeningHoursSpecification).
 *
 * Times are in the site's time zone. The pure functions take the week, the exceptions and "now", so they are tested
 * without a database.
 *
 * A Claude connection limited to drafts saves an exception as PROPOSED (3.2, column proposed): exceptions() and find()
 * never return it, so the hours, the notice bar, the structured data, the Google sync, bookings and the door sign ignore
 * it until a person applies it (apply) or discards it (discard); proposed() lists them for the admin and for Claude.
 */
final class Hours
{
    public const array DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** Days of the week as people write them in Business details: abbreviations (Czech and English) → schema.org. */
    private const array DAY_ABBREVIATIONS = [
        'po' => 'Monday', 'ut' => 'Tuesday', 'st' => 'Wednesday', 'ct' => 'Thursday', 'pa' => 'Friday', 'so' => 'Saturday', 'ne' => 'Sunday',
        'mo' => 'Monday', 'tu' => 'Tuesday', 'we' => 'Wednesday', 'th' => 'Thursday', 'fr' => 'Friday', 'sa' => 'Saturday', 'su' => 'Sunday',
    ];

    /**
     * 4.0.2: day names of the site's own language, Monday first: the whole word and its usual abbreviations, lower case. A word is
     * compared as it is written and only then without diacritics, so Slovak „Št“ is Thursday and „St“ Wednesday. The same two
     * letters mean another day elsewhere (German „So“ is Sunday, Czech „So“ Saturday), so a list is read only on a site in
     * its language. Other forms of a name are recognised by dayNamed() („Sonntags“, „Sonnt.“); Slovak and Polish plurals change
     * the end of the word, so they are listed. Slovak also knows the Czech names – lines of both stay right; Hungarian „Sz“ is left out, it
     * stands for both Wednesday and Saturday.
     */
    private const array DAY_NAMES = [
        'sk' => ['pondelok pondelky pond pon po pondělí', 'utorok utorky utor uto út úterý', 'streda stredy stred str st středa stř', 'štvrtok štvrtky štvr štv št čtvrtek čtvrt čt', 'piatok piatky piat pia pi pátek pá', 'sobota soboty sob so', 'nedeľa nedele ned ne neděle'], // the Czech names too: Czech on purpose
        'de' => ['montag mon mo', 'dienstag die di', 'mittwoch mit mi', 'donnerstag don do', 'freitag fre fr', 'samstag sonnabend sam sa', 'sonntag son so'],
        'pl' => ['poniedziałek poniedziałki pon pn po', 'wtorek wtorki wto wt', 'środa środy śro śr', 'czwartek czwartki czw cz', 'piątek piątki pią pt', 'sobota soboty sob sb so', 'niedziela niedziele niedz nie ndz nd'],
        'hu' => ['hétfő hét hé h', 'kedd ked ke k', 'szerda szer sze', 'csütörtök csüt csü cs', 'péntek pént pén pé p', 'szombat szomb szo', 'vasárnap vas va v'], // not a text for people (find-czech: Czech on purpose)
        // 4.1.7: the other languages with a site dictionary. Portuguese „-feira“ is taken off first (parseRows), „se“ and „qu“ stand for two days
        'es' => ['lunes lun lu l', 'martes mar ma m', 'miércoles mié mi x', 'jueves jue ju j', 'viernes vie vi v', 'sábado sábados sáb sá s', 'domingo domingos dom do d'], // Spanish (find-czech: Czech on purpose)
        'fr' => ['lundi lun lu', 'mardi mar ma', 'mercredi mer me', 'jeudi jeu je', 'vendredi ven ve', 'samedi sam sa', 'dimanche dim di'],
        'it' => ['lunedì lun lu', 'martedì mar ma', 'mercoledì mer me', 'giovedì gio gi', 'venerdì ven ve', 'sabato sab sa', 'domenica dom do'],
        'pt' => ['segunda seg', 'terça ter te', 'quarta qua', 'quinta qui', 'sexta sex', 'sábado sáb sá', 'domingo dom do'], // Portuguese (find-czech: Czech on purpose)
        'zh' => ['周一 週一 星期一', '周二 週二 星期二', '周三 週三 星期三', '周四 週四 星期四', '周五 週五 星期五', '周六 週六 星期六', '周日 週日 星期日 星期天'],
        'ar' => ['الاثنين الإثنين', 'الثلاثاء', 'الأربعاء الاربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد الاحد'],
    ];

    /** „Closed“ after a day name in the same languages, without diacritics; zavreno, closed and a dash work in every language. */
    private const array CLOSED_WORDS = ['sk' => 'zatvorene|zavrete', 'de' => 'geschlossen|ruhetag', 'pl' => 'zamkniete|nieczynne', 'hu' => 'zarva',
        'es' => 'cerrado', 'fr' => 'ferme', 'it' => 'chiuso', 'pt' => 'fechado|encerrado', 'zh' => '休息|公休|关闭|關閉', 'ar' => 'مغلق'];

    /** A range of hours: 9:00-12:00 (also 9-12, 9.00–12.00). */
    private const string RANGE = '/^(\d{1,2})(?:[:.](\d{2}))?\s*[-–—]\s*(\d{1,2})(?:[:.](\d{2}))?$/u';

    /**
     * The regular week from the settings: day => ranges [opens, closes] ("09:00", "17:00").
     *
     * @return array<string, list<array{0: string, 1: string}>>
     */
    public static function week(Settings $s): array
    {
        $week = array_fill_keys(self::DAYS, []);
        foreach (self::parseOpeningHours($s->get('company_hours'), Language::defaults($s)) ?? [] as $row) {
            foreach ($row['dny'] as $day) {
                $week[$day][] = [$row['od'], $row['do']];
            }
        }

        return $week;
    }

    /** 4.0.2: shown when the site cannot read its opening hours (understood) – after a change of the site language and in Business details. */
    public const string NOT_UNDERSTOOD = 'The site does not understand the day names in the opening hours, so it works as if there were none: “open now”, bookings and search engines have no hours, Google keeps the last ones. Write them again in Business details – in the site language or as Mo, Tu, We, Th, Fr, Sa, Su.';

    /** 4.0.2: shown when the same text means other days in a new site language. */
    public const string OTHER_DAYS = 'In the new site language the opening hours mean other days – “So” is Sunday in German and Saturday in Czech. Check the day names in Business details.';

    /** What to tell whoever changed the site language about the opening hours (4.0.2); '' = they mean the same. */
    public static function languageChangeWarning(string $hours, string $before, string $after): string
    {
        $read = self::parseOpeningHours($hours, $after);

        return $read === self::parseOpeningHours($hours, $before) ? '' : ($read === null ? self::NOT_UNDERSTOOD : self::OTHER_DAYS);
    }

    /**
     * 4.0.2: false when Business details hold opening hours this site cannot read – after a change of its language, whose day
     * names they used. The week is then empty like without any hours, but nothing may be deleted elsewhere because of it.
     */
    public static function understood(Settings $s): bool
    {
        return self::parseOpeningHours($s->get('company_hours'), Language::defaults($s)) !== null;
    }

    /**
     * Exceptions that have not ended yet (or all of them), the nearest first. A database error is thrown (4.1.4): free times,
     * pickup slots and the hours sent to Google must never be worked out as if there were no holiday.
     *
     * @return list<array{id: int, from: string, to: string, closed: bool, hours: string, note: string, notice_days: int}>
     */
    public static function exceptions(Db $db, bool $pastToo = false): array
    {
        // 3.42 (audit Q16): read once per request and day – a public page asks for them twice (Company details, structured data)
        $key = spl_object_id($db) . '|' . ($pastToo ? 'all' : Clock::today());
        if (isset(self::$read[$key])) {
            return self::$read[$key];
        }
        $rows = $db->all('SELECT * FROM {hours_exceptions} WHERE proposed = 0' . ($pastToo ? '' : ' AND date_to >= ?') . ' ORDER BY date_from, id LIMIT 200', $pastToo ? [] : [Clock::today()]);

        return self::$read[$key] = array_map(self::row(...), $rows);
    }

    /**
     * 4.1.4: the exceptions for a place that only shows them on a page. Null when they cannot be read: the page goes out
     * without saying what it does not know – no "open now" on a holiday – and is not kept (PageCache::incomplete).
     *
     * @return list<array{id: int, from: string, to: string, closed: bool, hours: string, note: string, notice_days: int}>|null
     */
    public static function exceptionsForPage(Db $db): ?array
    {
        try {
            return self::exceptions($db);
        } catch (\Throwable $e) {
            PageCache::incomplete($e);

            return null;
        }
    }

    /**
     * The applied exceptions this request already read (3.42, audit Q16); every write here forgets them.
     *
     * @var array<string, list<array{id: int, from: string, to: string, closed: bool, hours: string, note: string, notice_days: int}>>
     */
    private static array $read = [];

    /**
     * One exception by its id (past ones too – a sign may be printed after the fact), null when it does not exist.
     * Applied exceptions only, unless $proposed asks for a proposed one (3.2).
     *
     * @return array{id: int, from: string, to: string, closed: bool, hours: string, note: string, notice_days: int}|null
     */
    public static function find(Db $db, int $id, bool $proposed = false): ?array
    {
        $row = $id > 0 ? $db->one('SELECT * FROM {hours_exceptions} WHERE id = ? AND proposed = ' . ($proposed ? 1 : 0), [$id]) : null;

        return $row === null ? null : self::row($row);
    }

    /**
     * Proposed exceptions that have not ended yet (3.2): saved by a drafts-only Claude connection, waiting for a person.
     *
     * @return list<array{id: int, from: string, to: string, closed: bool, hours: string, note: string, notice_days: int}>
     */
    public static function proposed(Db $db): array
    {
        return array_map(self::row(...), $db->all('SELECT * FROM {hours_exceptions} WHERE proposed = 1 AND date_to >= ? ORDER BY date_from, id LIMIT 200', [Clock::today()]));
    }

    /**
     * @param array<string, mixed> $r
     * @return array{id: int, from: string, to: string, closed: bool, hours: string, note: string, notice_days: int}
     */
    private static function row(array $r): array
    {
        return ['id' => (int) $r['id'], 'from' => (string) $r['date_from'], 'to' => (string) $r['date_to'], 'closed' => (int) $r['closed'] === 1,
            'hours' => (string) $r['hours'], 'note' => (string) $r['note'], 'notice_days' => (int) $r['notice_days']];
    }

    /**
     * Ranges of hours given as text ("9:00-12:00, 13-17"); null when one of them is not a range.
     *
     * @return list<array{0: string, 1: string}>|null
     */
    public static function parseRanges(string $text): ?array
    {
        $out = [];
        foreach (preg_split('/\s*[,;]\s*/', trim($text)) ?: [] as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match(self::RANGE, $part, $m) !== 1 || (int) $m[1] > 24 || (int) $m[3] > 24) {
                return null;
            }
            $out[] = [sprintf('%02d:%s', $m[1], $m[2] !== '' ? $m[2] : '00'), sprintf('%02d:%s', $m[3], ($m[4] ?? '') !== '' ? $m[4] : '00')];
        }

        return $out;
    }

    /**
     * The hours of one day: the exception that covers it, or the regular week.
     *
     * @param array<string, list<array{0: string, 1: string}>> $week
     * @param list<array<string, mixed>> $exceptions
     * @return array{ranges: list<array{0: string, 1: string}>, exception: ?array<string, mixed>}
     */
    public static function day(array $week, array $exceptions, \DateTimeImmutable $date): array
    {
        $ymd = $date->format('Y-m-d');
        foreach ($exceptions as $e) {
            if ($ymd >= $e['from'] && $ymd <= $e['to']) {
                return ['ranges' => $e['closed'] ? [] : (self::parseRanges((string) $e['hours']) ?? []), 'exception' => $e];
            }
        }

        return ['ranges' => $week[$date->format('l')] ?? [], 'exception' => null];
    }

    /** The longest range over midnight, in minutes, that is still read as one ("10:00-04:00" yes, "9-5" no). */
    private const int LONGEST_NIGHT = 18 * 60;

    /**
     * 4.1.2: the closing of a range within its own day. Hours that close at midnight ("17:00-00:00") or after it
     * ("17:00-01:00") run until the end of the day they opened on, "24:00" – the one rule of the open-now status, the
     * booking times, the pickup slots and the promised reply time, so nothing is ever offered on the day after. The text of
     * the hours stays as written. "9-5" is 9-17 written another way, not 20 hours through the night, and "0:00-0:00" is a
     * closed day: such a range stays as it is and nothing is open in it.
     */
    public static function closing(string $opens, string $closes): string
    {
        if ($closes > '24:00' || ($closes === '00:00' && $opens !== '00:00')) {
            return '24:00';
        }
        $minutes = fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);

        return $closes < $opens && 1440 - $minutes($opens) + $minutes($closes) <= self::LONGEST_NIGHT ? '24:00' : $closes;
    }

    /**
     * Open now? Until when, or when it opens next (within two weeks).
     *
     * @param array<string, list<array{0: string, 1: string}>> $week
     * @param list<array<string, mixed>> $exceptions
     * @return array{open: bool, until: ?string, next: ?\DateTimeImmutable, exception: ?array<string, mixed>}
     */
    public static function status(array $week, array $exceptions, \DateTimeImmutable $now): array
    {
        $today = self::day($week, $exceptions, $now);
        $time = $now->format('H:i');
        foreach ($today['ranges'] as [$opens, $closes]) {
            $closes = self::closing($opens, $closes);
            if ($time >= $opens && $time < $closes) {
                return ['open' => true, 'until' => $closes, 'next' => null, 'exception' => $today['exception']];
            }
        }
        for ($i = 0; $i <= 14; $i++) {
            $date = $now->setTime(0, 0)->modify('+' . $i . ' days');
            foreach (self::day($week, $exceptions, $date)['ranges'] as [$opens]) {
                $at = $date->setTime((int) substr($opens, 0, 2), (int) substr($opens, 3, 2));
                if ($at > $now) {
                    return ['open' => false, 'until' => null, 'next' => $at, 'exception' => $today['exception']];
                }
            }
        }

        return ['open' => false, 'until' => null, 'next' => null, 'exception' => $today['exception']];
    }

    /** "Open now, until 17:00" / "Closed now, opens tomorrow at 8:00" in the site language ('' without opening hours, or when the exceptions cannot be read). */
    public static function statusText(App $app, ?\DateTimeImmutable $now = null): string
    {
        $week = self::week($app->settings());
        $exceptions = self::exceptionsForPage($app->db());
        if ($exceptions === null || (array_merge(...array_values($week)) === [] && $exceptions === [])) {
            return '';
        }
        $now ??= new \DateTimeImmutable();
        $st = self::status($week, $exceptions, $now);
        $note = $st['exception'] !== null && $st['exception']['note'] !== '' ? ' (' . $st['exception']['note'] . ')' : '';
        if ($st['open']) {
            return t('Open now, until %s', self::time((string) $st['until'])) . $note;
        }
        if ($st['next'] === null) {
            return t('Closed now') . $note;
        }
        $days = (int) $now->setTime(0, 0)->diff($st['next']->setTime(0, 0))->days;
        $at = self::time($st['next']->format('H:i'));

        return match (true) {
            $days === 0 => t('Closed now, opens today at %s', $at),
            $days === 1 => t('Closed now, opens tomorrow at %s', $at),
            default => t('Closed now, opens on %s at %s', format_date($st['next']), $at),
        } . $note;
    }

    /** The hours of today as text: "8:00–12:00, 13:00–17:00", or "closed" ('' when the exceptions cannot be read). */
    public static function todayText(App $app, ?\DateTimeImmutable $now = null): string
    {
        $exceptions = self::exceptionsForPage($app->db());
        if ($exceptions === null) {
            return '';
        }
        $day = self::day(self::week($app->settings()), $exceptions, $now ?? new \DateTimeImmutable());

        return $day['ranges'] === [] ? t('closed') : self::rangesText($day['ranges']);
    }

    /**
     * Ranges of hours for people: "8:00–12:00, 13:00–17:00" (a text with ranges is parsed first; an invalid one gives '').
     *
     * @param list<array{0: string, 1: string}>|string $ranges
     */
    public static function rangesText(array|string $ranges): string
    {
        $ranges = is_string($ranges) ? (self::parseRanges($ranges) ?? []) : $ranges;

        return implode(', ', array_map(fn (array $r): string => self::time($r[0]) . '–' . self::time($r[1]), $ranges));
    }

    /** One exception for people: "24. 12. – 26. 12.: closed (Christmas)". */
    public static function describe(array $e): string
    {
        $dates = $e['from'] === $e['to'] ? format_date($e['from']) : format_date($e['from']) . ' – ' . format_date($e['to']);
        $what = $e['closed'] ? t('closed') : self::rangesText((string) $e['hours']);

        return $dates . ': ' . $what . ($e['note'] !== '' ? ' (' . $e['note'] . ')' : '');
    }

    /**
     * The exceptions the notice bar shows today: from notice_days before the start until the end.
     *
     * @param list<array<string, mixed>> $exceptions
     * @return list<array<string, mixed>>
     */
    public static function noticed(array $exceptions, \DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');

        return array_values(array_filter($exceptions, fn (array $e): bool => $e['notice_days'] > 0 && $today <= $e['to']
            && $today >= (new \DateTimeImmutable($e['from']))->modify('-' . $e['notice_days'] . ' days')->format('Y-m-d')));
    }

    /** The notice bar for the top of the site ('' when nothing is coming). */
    public static function noticeBar(App $app): string
    {
        $noticed = self::noticed(self::exceptionsForPage($app->db()) ?? [], new \DateTimeImmutable());
        if ($noticed === []) {
            return '';
        }

        return '<div class="ka-oznameni-hodiny" role="note"><p>' . implode('<br>', array_map(fn (array $e): string => e(t('Opening hours') . ' ' . self::describe($e)), $noticed)) . '</p></div>';
    }

    /**
     * Opening hours written as text – one rule per line, as in Business details ("Mo-Fr 9-17") – for schema.org:
     * OpeningHoursSpecification rows with the days, opens and closes. [] when the text is empty or a line does not parse
     * (parseOpeningHours): rather no hours than wrong ones. Shared by the company and a branch (2.11).
     *
     * @param string $language the language the text is written in (4.0.2)
     * @return list<array<string, mixed>>
     */
    public static function specification(string $text, string $language = ''): array
    {
        return array_map(fn (array $h): array => ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $h['dny'], 'opens' => $h['od'], 'closes' => $h['do']],
            self::parseOpeningHours($text, $language) ?? []);
    }

    /**
     * Parses opening hours as written in Business details, one rule per line („Po–Pá 8:00–17:00“, „Út 8-12, 13-17“,
     * „Ne zavřeno“). An unknown line = null (Settings rejects it with a message). Moved here from Front\Company in 3.60.
     *
     * 4.0.2: on a site in one of DAY_NAMES the day names of its language come first. They count only when every line reads
     * in that language; otherwise the whole text is read with the Czech and English abbreviations as before, so one
     * text never mixes two meanings of „So“. A text with a mistyped name of the site's language is refused there when its first
     * two letters would make it another day (misread).
     *
     * @param string $language the language the text is written in – the site's default language for Business details
     * @return list<array{dny: list<string>, od: string, do: string}>|null
     */
    public static function parseOpeningHours(string $text, string $language = ''): ?array
    {
        $language = Language::base($language);
        $rows = array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []));

        if (!isset(self::DAY_NAMES[$language])) {
            return self::parseRows($rows, '');
        }

        return self::parseRows($rows, $language) ?? (self::misread($rows, $language) ? null : self::parseRows($rows, ''));
    }

    /**
     * Would the Czech and English abbreviations take a word that looks like a day of the site's language for another day? German
     * „Sonntga“ is no Saturday, Slovak „Štrvtok“ no Wednesday. A word looks like the names it shares the longest beginning with,
     * at least three bytes: three plain letters, or two with a diacritic („št“). Czech „Sobota“ on a German site shares only „so“.
     *
     * @param array<string> $rows
     * @param string $language a key of DAY_NAMES
     */
    private static function misread(array $rows, string $language): bool
    {
        foreach ($rows as $row) {
            preg_match('/^(\p{L}++)\.?\s*(?:[-–—−]\s*(\p{L}++))?/u', mb_strtolower($row), $words);
            foreach (array_slice($words, 1) as $word) {
                $read = self::dayNamed(substr(remove_diacritics($word), 0, 2), '');
                $alike = [];
                foreach (self::DAY_NAMES[$language] as $day => $names) {
                    foreach ([[$word, $names], [Search::fold($word), Search::fold($names)]] as [$w, $list]) {
                        foreach (explode(' ', $list) as $name) {
                            $alike[strspn($w ^ $name, "\0")][$day] = true; // the number of equal bytes at the beginning
                        }
                    }
                }
                $longest = max(array_keys($alike));
                if ($read !== null && $longest >= 3 && array_keys($alike[$longest]) !== [$read]) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string> $rows
     * @param string $language a key of DAY_NAMES, '' = DAY_ABBREVIATIONS
     * @return list<array{dny: list<string>, od: string, do: string}>|null
     */
    private static function parseRows(array $rows, string $language): ?array
    {
        $result = [];
        foreach ($rows as $row) {
            $r = mb_strtolower(str_replace(['–', '—', '−'], '-', $row));
            $r = $language === '' ? remove_diacritics($r) : ($language === 'pt' ? (string) preg_replace('/(?<=\p{L})-feiras?\b/u', '', $r) : $r);
            $pattern = $language === '' ? '/^([a-z]{2})[a-z.]*\s*(?:-\s*([a-z]{2})[a-z.]*)?\s*:?\s+(.+)$/' : '/^(\p{L}++)\.?\s*(?:-\s*(\p{L}++)\.?)?\s*:?\s+(.+)$/u';
            if (!preg_match($pattern, $r, $m)) {
                return null;
            }
            $from = self::dayNamed($m[1], $language);
            $to = $m[2] === '' ? $from : self::dayNamed($m[2], $language);
            if ($from === null || $to === null) {
                return null;
            }
            $hours = trim(Search::fold($m[3]));
            if (preg_match('/^(zavreno|closed|-' . ($language === '' ? '' : '|' . self::CLOSED_WORDS[$language]) . ')$/u', $hours)) {
                continue;
            }
            foreach (preg_split('/\s*[,;]\s*/', $hours) ?: [] as $segment) {
                if (!preg_match('/^(\d{1,2})(?:[:.](\d{2}))?\s*-\s*(\d{1,2})(?:[:.](\d{2}))?$/', $segment, $c) || (int) $c[1] > 24 || (int) $c[3] > 24) {
                    return null;
                }
                $result[] = ['dny' => self::dayRange($from, $to), 'od' => sprintf('%02d:%s', $c[1], $c[2] !== '' ? $c[2] : '00'), 'do' => sprintf('%02d:%s', $c[3], ($c[4] ?? '') !== '' ? $c[4] : '00')];
            }
        }

        return $result;
    }

    /**
     * The index in DAYS of a day name in a language of DAY_NAMES ('' = DAY_ABBREVIATIONS); null = not a day there. A listed word
     * first; then a longer form of a name („Sonntags“, at least five letters of it) or its beginning („Sonnt“, at least
     * three), when only one day has it.
     */
    private static function dayNamed(string $word, string $language): ?int
    {
        if ($language === '') {
            return isset(self::DAY_ABBREVIATIONS[$word]) ? (int) array_search(self::DAY_ABBREVIATIONS[$word], self::DAYS, true) : null;
        }
        foreach ([false, true] as $plain) { // as written first: „st“ is Wednesday, only „št“ is Thursday
            foreach (self::DAY_NAMES[$language] as $day => $names) {
                if (in_array($word, explode(' ', $plain ? Search::fold($names) : $names), true)) {
                    return $day;
                }
            }
        }
        foreach ([false, true] as $plain) {
            $days = array_keys(array_filter(self::DAY_NAMES[$language], fn (string $names): bool => array_filter(explode(' ', $plain ? Search::fold($names) : $names),
                fn (string $name): bool => (mb_strlen($name) >= 5 && str_starts_with($word, $name)) || (mb_strlen($word) >= 3 && str_starts_with($name, $word))) !== []));
            if ($days !== []) {
                return count($days) === 1 ? $days[0] : null;
            }
        }

        return null;
    }

    /** @return list<string> the days from one to another, by their index in DAYS (a range may wrap past Sunday) */
    private static function dayRange(int $from, int $to): array
    {
        return $to >= $from ? array_slice(self::DAYS, $from, $to - $from + 1) : array_merge(array_slice(self::DAYS, $from), array_slice(self::DAYS, 0, $to + 1));
    }

    /**
     * Exceptions for schema.org (OpeningHoursSpecification with validFrom/validThrough; closed = 00:00–00:00).
     *
     * @param list<array<string, mixed>> $exceptions
     * @return list<array<string, mixed>>
     */
    public static function schema(array $exceptions): array
    {
        $out = [];
        foreach ($exceptions as $e) {
            foreach ($e['closed'] ? [['00:00', '00:00']] : (self::parseRanges((string) $e['hours']) ?? []) as [$opens, $closes]) {
                $out[] = ['@type' => 'OpeningHoursSpecification', 'opens' => $opens, 'closes' => $closes, 'validFrom' => $e['from'], 'validThrough' => $e['to']];
            }
        }

        return $out;
    }

    /**
     * Saves an exception; returns null, or the error. proposed (3.2) saves it as a proposal the site ignores until a person
     * applies it; saving an existing proposal without it applies it.
     *
     * @param array{from?: string, to?: string, closed?: bool, hours?: string, note?: string, notice_days?: int, proposed?: bool} $data
     */
    public static function save(App $app, array $data, int $id = 0): ?string
    {
        $from = (string) ($data['from'] ?? '');
        $to = (string) (($data['to'] ?? '') !== '' ? $data['to'] : $from);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || strtotime($from) === false || strtotime($to) === false || $to < $from) {
            return 'Enter the dates as YYYY-MM-DD; the last day must not be before the first one.';
        }
        $closed = (bool) ($data['closed'] ?? true);
        $hours = trim((string) ($data['hours'] ?? ''));
        if (!$closed && (self::parseRanges($hours) ?? []) === []) {
            return 'Enter the hours of the exception, e.g. 9:00-12:00 (more ranges with a comma), or mark the days as closed.';
        }
        $row = ['date_from' => $from, 'date_to' => $to, 'closed' => $closed ? 1 : 0, 'hours' => $closed ? '' : mb_substr($hours, 0, 100),
            'note' => mb_substr(trim(strip_tags((string) ($data['note'] ?? ''))), 0, 150), 'notice_days' => max(0, min(60, (int) ($data['notice_days'] ?? 7))),
            'proposed' => !empty($data['proposed']) ? 1 : 0];
        $db = $app->db();
        self::$read = [];
        if ($id > 0) {
            $db->update('hours_exceptions', $row, ['id' => $id]);
        } else {
            $db->insert('hours_exceptions', $row + ['created_at' => date('Y-m-d H:i:s')]);
        }
        \Kaleta\Core\ChangeLog::write($app, 'settings', $row['proposed'] === 1 ? 'hours_exception_proposed' : 'hours_exception', $from . '–' . $to);
        if ($row['proposed'] === 0) {
            \Kaleta\Core\PageCache::clear();
            GoogleBusiness::hoursChanged($app); // the Business Profile gets the exception (2.13)
        }

        return null;
    }

    /** Applies a proposed exception (3.2): from now on the site uses it like any other. False when there is no such proposal. */
    public static function apply(App $app, int $id): bool
    {
        $proposal = self::find($app->db(), $id, true);
        self::$read = [];
        if ($proposal === null || $app->db()->update('hours_exceptions', ['proposed' => 0], ['id' => $id, 'proposed' => 1]) === 0) {
            return false;
        }
        \Kaleta\Core\ChangeLog::write($app, 'settings', 'hours_exception_applied', $proposal['from'] . '–' . $proposal['to']);
        \Kaleta\Core\PageCache::clear();
        GoogleBusiness::hoursChanged($app);

        return true;
    }

    /** Discards a proposed exception (3.2) – the site never used it. False when there is no such proposal. */
    public static function discard(App $app, int $id): bool
    {
        self::$read = [];
        $discarded = $app->db()->delete('hours_exceptions', ['id' => $id, 'proposed' => 1]) > 0;
        if ($discarded) {
            \Kaleta\Core\ChangeLog::write($app, 'settings', 'hours_exception_discarded', '#' . $id);
        }

        return $discarded;
    }

    public static function delete(App $app, int $id): bool
    {
        self::$read = [];
        $deleted = $app->db()->delete('hours_exceptions', ['id' => $id]) > 0;
        if ($deleted) {
            \Kaleta\Core\ChangeLog::write($app, 'settings', 'hours_exception_delete', '#' . $id);
            \Kaleta\Core\PageCache::clear();
            GoogleBusiness::hoursChanged($app);
        }

        return $deleted;
    }

    /** 08:00 → 8:00 */
    private static function time(string $hhmm): string
    {
        return ltrim(substr($hhmm, 0, 2), '0') === '' ? '0' . substr($hhmm, 2) : ltrim(substr($hhmm, 0, 2), '0') . substr($hhmm, 2);
    }
}
