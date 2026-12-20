<?php

declare(strict_types=1);

use Kaleta\Core\Language;

/* ---------- 4.1.8: e-mails to customers have no line left in English ---------- */
// 5650 reads only views/front, Front and Builder, and a key of the administration dictionaries hides the gap in a site one:
// "When" was missing in every site dictionary but the Czech one. Every text of the files that write to customers of
// bookings and pre-orders is in every site dictionary, except the texts only the administration shows.
$m7146Admin = ['Bookings', 'Workspace', '%d bookings and %d offered times fall into these days'];
$m7146Texts = [];
foreach (['Core/Booking.php', 'Core/Preorders.php', 'Front/Booking.php'] as $m7146File) {
    preg_match_all("/\\bt\\('((?:[^'\\\\]|\\\\.)*)'/u", (string) file_get_contents(KALETA_SYSTEM . '/src/' . $m7146File), $m7146Found);
    $m7146Texts += array_fill_keys(array_map(stripslashes(...), $m7146Found[1]), $m7146File);
}
$m7146Texts = array_diff_key($m7146Texts, array_flip($m7146Admin));
$m7146Gaps = [];
foreach (explode('|', Language::CODES) as $m7146Code) {
    $m7146Path = KALETA_SYSTEM . '/jazyky/' . $m7146Code . '.php';
    if (Language::base($m7146Code) === 'en' || !is_file($m7146Path)) {
        continue; // the texts of the code are English
    }
    // Czech says "E-mail" as English does; the dictionary tool writes no identical entry
    foreach (array_diff_key($m7146Texts, (require $m7146Path) + ($m7146Code === 'cs' ? ['E-mail' => ''] : [])) as $m7146Text => $m7146File) {
        $m7146Gaps[] = $m7146Code . '.php missing: ' . $m7146File . ': ' . $m7146Text;
    }
}
check('4.1.8: every text of bookings and pre-orders a customer can get is in every site dictionary', [count($m7146Texts) > 50, $m7146Gaps], [true, []]);
