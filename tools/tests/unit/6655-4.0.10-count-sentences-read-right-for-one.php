<?php

declare(strict_types=1);

/* ---------- 4.0.10: count sentences people meet with 1 no longer say "1 confirmed subscribers", "1 people" or "1 reviews" ---------- */
// the count stands after a label ("Confirmed subscribers: 1.") or in brackets ("Send to subscribers (1)"), so one form fits every number;
// the pages themselves: smoke 5035 (Czech newsletter page), smoke 1100 (Czech reviews summary), browser 0420 (English count text)
$c4010Admin = [
    'Confirmed subscribers: %d (%s).' => [1, 'Czech'],
    'Confirmed subscribers: %d.' => [1],
    'Confirmed subscribers of the audience not linked to a customer record yet, so not counted as customers: %d – that happens within a few minutes.' => [1],
    'Send the newsletter to the confirmed subscribers (%d)? Save your changes first – the saved version goes out.' => [1],
    'Send to subscribers (%d)' => [1],
    'Seen by: %s – people: %d' => ['Administrators', 1],
];
$c4010Site = ['Reviews on Google: %d' => [1]];
// a number followed by a word is the sentence that reads wrong for one ("1 odběratelům", "1 Bewertungen")
$c4010Wrong = static function (string $text, array $args): array {
    $out = [];
    foreach ([1, 2] as $n) {
        $rendered = vsprintf($text, array_map(static fn ($a) => $a === 1 ? $n : $a, $args));
        if (preg_match('/(^|\D)' . $n . ' \p{L}/u', $rendered) === 1) {
            $out[] = $rendered;
        }
    }

    return $out;
};
$c4010Found = [];
$c4010Missing = [];
foreach ([[$c4010Admin, ['admin-cs', 'admin-de', 'admin-es']], [$c4010Site, ['cs', 'sk', 'pl', 'de', 'es', 'fr', 'it', 'pt', 'hu', 'ar', 'zh', 'zh-hant']]] as [$c4010Texts, $c4010Sets]) {
    foreach ($c4010Texts as $text => $args) {
        array_push($c4010Found, ...$c4010Wrong($text, $args));
        foreach ($c4010Sets as $set) {
            $dictionary = require KALETA_ROOT . '/system/jazyky/' . $set . '.php';
            if (!isset($dictionary[$text])) {
                $c4010Missing[] = $set . ': ' . $text;
                continue;
            }
            array_push($c4010Found, ...$c4010Wrong((string) $dictionary[$text], $args));
        }
    }
}
$c4010DeDu = require KALETA_ROOT . '/system/jazyky/admin-de-du.php';
array_push($c4010Found, ...$c4010Wrong((string) ($c4010DeDu['Send the newsletter to the confirmed subscribers (%d)? Save your changes first – the saved version goes out.'] ?? ''), [1]));
check('4.0.10: the newsletter count texts, Seen by and Reviews on Google read right for 1 and 2 in English and in every dictionary that has them', [$c4010Found, $c4010Missing], [[], []]);

// the old texts are gone from every dictionary (unused keys are not kept)
$c4010Old = ['%d confirmed subscribers (%s).', '%d confirmed subscribers.', 'Send to %d subscribers', 'Seen by: %s (%d people)', '%d reviews on Google',
    'Send the newsletter to %d confirmed subscribers? Save your changes first – the saved version goes out.',
    '%d confirmed subscribers of the audience are not linked to a customer record yet, so they do not count as customers – that happens within a few minutes.'];
$c4010Left = [];
foreach (glob(KALETA_ROOT . '/system/jazyky/*.php') ?: [] as $c4010File) {
    $c4010Dictionary = require $c4010File;
    foreach ($c4010Old as $c4010Key) {
        if (isset($c4010Dictionary[$c4010Key])) {
            $c4010Left[] = basename($c4010File) . ': ' . $c4010Key;
        }
    }
}
check('4.0.10: the count texts that read wrong for one are gone from every dictionary', $c4010Left, []);
