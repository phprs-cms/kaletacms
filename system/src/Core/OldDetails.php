<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Where the texts of the site still say the old phone, e-mail or address of the business (4.7.0) – looked for once, when
 * Business details with such a change were saved. The Company details element and the fact tokens follow the settings on their
 * own; this finds what somebody typed in: the published texts Core\Facts::texts() reads, with the tel: and mailto: links.
 *
 * @phpstan-type Change array{kind: string, old: string, new: string, patterns: list<string>}
 */
final class OldDetails
{
    public const array KEYS = ['company_phone', 'company_email', 'company_street', 'company_city', 'company_postcode'];

    /** So many places are named, then "and more". */
    public const int LIMIT = 50;

    /** Settings of a form, not texts of the page: who gets its enquiries. */
    private const array NOT_WRITTEN = ['prijemce', 'skryta_kopie'];

    /** What may stand between two digits of a phone number, and the spaces between two words. */
    private const string GAP = '[\s\x{00A0}\x{202F}().\/\-\x{2010}-\x{2013}]{0,3}';
    private const string SPACE = '[\s\x{00A0}\x{202F}]';

    /** Country codes of one and two digits; all the others have three (ITU E.164). */
    private const string COUNTRY = '(?>1|7|2[07]|3[0-469]|4[013-9]|5[1-8]|6[0-6]|8[1246]|9[0-58]|\d{3})';

    /**
     * What changed and is worth looking for: an old value that was there, is not said anywhere in the details any more and
     * cannot be confused with the new one.
     *
     * @param array<string, string> $before the company_ settings before the save
     * @param array<string, string> $after and after it
     * @return list<Change>
     */
    public static function changes(array $before, array $after): array
    {
        $old = array_map(trim(...), array_intersect_key($before, array_flip(self::KEYS))) + array_fill_keys(self::KEYS, '');
        $new = array_map(trim(...), $after) + array_fill_keys(self::KEYS, '');
        $gone = fn (string $key): bool => $old[$key] !== '' && !in_array(mb_strtolower($old[$key]), array_map(mb_strtolower(...), $new), true);
        $changes = [];
        // the field may hold two numbers: only those the new value does not have are old, and only the added ones replace them
        $phones = $gone('company_phone') ? self::missing($old['company_phone'], $new['company_phone']) : [];
        if ($phones !== []) {
            $added = self::missing($new['company_phone'], $old['company_phone']);
            $changes[] = ['kind' => 'phone', 'old' => implode(' / ', $phones), 'new' => $added !== [] ? implode(' / ', $added) : $new['company_phone'], 'patterns' => array_values(array_filter(array_map(self::phone(...), $phones)))];
        }
        if ($gone('company_email')) {
            $changes[] = ['kind' => 'email', 'old' => $old['company_email'], 'new' => $new['company_email'], 'patterns' => [self::email($old['company_email'])]];
        }
        [$street, $city, $postcode] = [$old['company_street'], $old['company_city'], $old['company_postcode']];
        $address = fn (array $s): string => implode(', ', array_filter([$s['company_street'], trim($s['company_postcode'] . ' ' . $s['company_city'])], fn (string $v): bool => $v !== ''));
        $patterns = [];
        if ($gone('company_street') && mb_strlen($street) > 3 && preg_match('/\p{L}/u', $street) === 1) {
            $patterns[] = '/' . self::words($street) . '/iu';
        }
        // a town or a postcode alone may be about anything – they count only beside each other, or a town beside the street
        if ($city !== '' && $postcode !== '' && ($gone('company_postcode') || $gone('company_city'))) {
            $patterns[] = self::near(self::words($postcode), self::words($city));
        }
        if ($city !== '' && $street !== '' && $gone('company_city')) {
            $patterns[] = self::near(self::words($street), self::words($city));
        }
        // "Prague" is a part of "Prague 5": what the new address says too is not old
        $patterns = array_filter($patterns, fn (string $p): bool => preg_match($p, $address($new)) !== 1);
        if ($patterns !== []) {
            $changes[] = ['kind' => 'address', 'old' => $address($old), 'new' => $address($new), 'patterns' => array_values($patterns)];
        }

        return array_values(array_filter($changes, fn (array $c): bool => $c['patterns'] !== []));
    }

    /**
     * The places that still say it, each once.
     *
     * @param list<Change> $changes
     * @param callable(array<string, mixed>): ?array{label: string, url: string} $place how a text of Facts::texts() is named and opened; null = the person may not open it, it is only counted
     * @return list<array{kind: string, old: string, new: string, places: list<array{label: string, url: string}>, more: bool, hidden: int}>
     */
    public static function find(Db $db, array $changes, callable $place): array
    {
        $found = array_map(fn (array $c): array => ['kind' => $c['kind'], 'old' => $c['old'], 'new' => $c['new'], 'places' => [], 'more' => false, 'hidden' => 0], $changes);
        foreach ($changes === [] ? [] : Facts::texts($db) as $text) {
            $said = null;
            foreach ($changes as $i => $change) {
                if ($found[$i]['more'] || !self::says($said ??= self::said($text), $change['patterns'])) {
                    continue;
                }
                $where = $place($text);
                if ($where === null) {
                    $found[$i]['hidden']++;
                } elseif (count($found[$i]['places']) < self::LIMIT) {
                    $found[$i]['places'][] = $where;
                } else {
                    $found[$i]['more'] = true;
                }
            }
            if (!in_array(false, array_column($found, 'more'), true)) {
                break;
            }
        }

        return array_values(array_filter($found, fn (array $f): bool => $f['places'] !== [] || $f['hidden'] > 0));
    }

    /** @param list<string> $said @param list<string> $patterns */
    public static function says(array $said, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_grep($pattern, $said) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a content says, in pieces: its text as one line (an address goes over several), and the targets of its phone and
     * e-mail links (a phone link as "tel:…"). A build gives every text of its elements too – a pin of a map or a form has texts
     * a page's text leaves out – but not its settings: who gets the enquiries of a form is written nowhere on the page.
     *
     * @param array{text: string, build: ?array<string, mixed>, ...} $text
     * @return list<string>
     */
    public static function said(array $text): array
    {
        $pieces = [$text['text']];
        $walk = function (array $elements) use (&$walk, &$pieces): void {
            foreach ($elements as $element) {
                if (is_array($element['obsah'] ?? null)) {
                    $content = array_diff_key($element['obsah'], array_flip(self::NOT_WRITTEN));
                    array_walk_recursive($content, function (mixed $value) use (&$pieces): void {
                        if (is_string($value)) {
                            $pieces[] = $value;
                        }
                    });
                }
                if (is_array($element['deti'] ?? null)) {
                    $walk($element['deti']);
                }
            }
        };
        $walk($text['build']['deti'] ?? []);
        $said = [];
        foreach ($pieces as $piece) {
            // a comma for every line end: two numbers under each other are not one long number
            $lines = strip_tags((string) preg_replace('#<(br|/p|/h[1-6]|/li|/div|/td|/th|/blockquote|/figcaption)\b[^>]*>#i', "\n", $piece));
            $said[] = trim((string) preg_replace('/\s*\R\s*/u', ', ', html_entity_decode($lines, ENT_QUOTES | ENT_HTML5)));
            preg_match_all('#(?:(?:tel|sms|(mailto)):|//wa\.me/)([^"\'<>?&]+)#i', html_entity_decode($piece, ENT_QUOTES | ENT_HTML5), $links);
            array_push($said, ...array_map(fn (string $mail, string $to): string => ($mail === '' ? 'tel:' : '') . ltrim(rawurldecode($to), ' /'), $links[1], $links[2]));
        }

        return array_values(array_unique(array_filter($said, fn (string $s): bool => $s !== '')));
    }

    /**
     * The numbers of one phone field another does not have. A slash or a plus parts two numbers only when each is long enough
     * to be one – "030 / 1234567" is a single number.
     *
     * @return list<string>
     */
    private static function missing(string $phones, string $others): array
    {
        $split = function (string $value): array {
            $parts = array_values(array_filter(array_map(trim(...), preg_split('/\/|\s(?=\(?\+)/', $value) ?: []), fn (string $p): bool => $p !== ''));

            return array_filter($parts, fn (string $p): bool => strlen(self::number($p)[1]) < 7) === [] ? $parts : [$value];
        };

        return array_values(array_filter($split($phones), fn (string $a): bool => array_filter($split($others), fn (string $b): bool => self::samePhone($a, $b)) === []));
    }

    /** The same number written another way is no change. */
    private static function samePhone(string $a, string $b): bool
    {
        [[$codeA, $numberA], [$codeB, $numberB]] = [self::number($a), self::number($b)];

        return $numberA === $numberB && ($codeA === $codeB || $codeA === '' || $codeB === '');
    }

    /** @return array{0: string, 1: string} the country code ('' = not given) and the digits after it, without the 0 dialled inside the country */
    private static function number(string $phone): array
    {
        $digits = (string) preg_replace('/(?!^\+)\D+/', '', str_replace('(0)', '', trim($phone, " \t\n(")));
        $code = '';
        if (preg_match('/^(?:\+|00)(\d+)$/', $digits, $m) === 1) {
            preg_match('/^' . self::COUNTRY . '/', $m[1], $c);
            $code = $c[0] ?? '';
            $digits = substr($m[1], strlen($code));
        }

        return [$code, (string) preg_replace('/^0/', '', ltrim($digits, '+'))];
    }

    /** With or without the country code, however it is spaced; '' = too short to be told from any other number. */
    private static function phone(string $phone): string
    {
        [$code, $number] = self::number($phone);
        if (strlen($number) < 7) {
            return '';
        }
        // an unknown country code may be any, a known one only that one – the same digits in another country are another number;
        // a link needs no plus before it (wa.me never has one)
        $country = $code === '' ? '(?:(?:\+|00)\s?\d{1,3}|(?<=tel:)' . self::COUNTRY . ')' : '(?:\+|00)?' . implode(self::GAP, str_split($code));

        // never a part of a longer number: no digit right before or after, not even over one space, dot or dash – but a time
        // ("8:00") may follow, an extension after a slash that is no bank code, and a second number on either side of a slash
        return '/(?<![\p{L}\d_+])(?<!\d[\s\x{00A0}.\-])(?:(?<!\d\/)|(?<=[\d\s\x{00A0}]{7}\/))(?:' . $country . self::GAP . ')?(?:0' . self::GAP . ')?' . implode(self::GAP, str_split($number))
            . '(?!\d)(?![\s\x{00A0}.\-]\d+(?![\d:.]))(?!\s?\/\s?\d{4}(?!\d|[\s\x{00A0}]\d{3}))/u';
    }

    private static function email(string $email): string
    {
        return '/(?<![\p{L}\d._%+\-])' . preg_quote($email, '/') . '(?![\p{L}\d@_\-]|\.[\p{L}\d])/iu';
    }

    /** Whole words with any spaces between them: "Long Street 1" is not in "Long Street 12", "1a" nor "1/5"; "760 01" is also 76001. */
    private static function words(string $value): string
    {
        $words = array_map(fn (string $w): string => preg_quote($w, '/'), preg_split('/' . self::SPACE . '+/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $space = preg_match('/^[\d\s]+$/', $value) === 1 ? '*' : '+';
        if (preg_match('/^\d{5}$/', $value) === 1) {
            $words = [substr($value, 0, 3), substr($value, 3)];
            $space = '*';
        }

        return '(?<![\p{L}\d])' . implode(self::SPACE . $space, $words) . '(?![\p{L}\d]|[\/\-]\d)';
    }

    private static function near(string $a, string $b): string
    {
        return '/' . $a . '.{0,40}?' . $b . '|' . $b . '.{0,40}?' . $a . '/iu';
    }
}
