<?php

declare(strict_types=1);

/*
 * 3.61 (SCOPE-7): every key of every dictionary is a text the code can ask for. The dictionaries had grown to thousands of
 * keys nothing looked up any more (Czech sources moved to English, texts rewritten, sample content replaced); 3.61 pruned
 * them, and this check keeps a new orphan from coming back.
 *
 * Used = the key is a string literal somewhere in the code: a PHP string (t() calls, constants, labels in arrays), a piece of
 * a heredoc, a text or attribute value of inline HTML in a view, a string of an admin or site script, or a string of a JSON
 * file (blueprints, presets). Comments do not count. The tree walk covers system/ (without the dictionaries), image/,
 * extensions/ and the entry files. A key built at run time has no literal; those are listed in $s7Built with where they are
 * built. A key that is only in a dictionary is removed from all of them (the same key in every language).
 */

$s7Literals = [];
$s7Add = static function (string $text) use (&$s7Literals): void {
    $text = trim($text);
    if ($text !== '') {
        $s7Literals[$text] = true;
    }
};
$s7Html = static function (string $html) use ($s7Add): void {
    foreach (preg_split('/<[^>]*>/', $html) ?: [] as $piece) {
        $s7Add(html_entity_decode($piece, ENT_QUOTES | ENT_HTML5));
    }
    preg_match_all('/=\s*"([^"]*)"/', $html, $m);
    foreach ($m[1] as $value) {
        $s7Add(html_entity_decode($value, ENT_QUOTES | ENT_HTML5));
    }
};
$s7Files = glob(KALETA_ROOT . '/*.php') ?: [];
foreach (['system', 'image', 'extensions'] as $s7Dir) {
    if (!is_dir(KALETA_ROOT . '/' . $s7Dir)) {
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_ROOT . '/' . $s7Dir, FilesystemIterator::SKIP_DOTS)) as $s7File) {
        if (!str_contains($s7File->getPathname(), '/jazyky/')) {
            $s7Files[] = $s7File->getPathname();
        }
    }
}
foreach ($s7Files as $s7Path) {
    $s7Ext = strtolower(pathinfo($s7Path, PATHINFO_EXTENSION));
    if (!in_array($s7Ext, ['php', 'js', 'json', 'html', 'svg'], true)) {
        continue;
    }
    $s7Code = (string) file_get_contents($s7Path);
    if ($s7Ext === 'php') {
        foreach (token_get_all($s7Code) as $s7Token) {
            if (!is_array($s7Token)) {
                continue;
            }
            if ($s7Token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $s7Inner = substr($s7Token[1], 1, -1);
                $s7Add($s7Token[1][0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $s7Inner) : stripcslashes($s7Inner));
            } elseif ($s7Token[0] === T_ENCAPSED_AND_WHITESPACE) {
                $s7Add(stripcslashes($s7Token[1]));
            } elseif ($s7Token[0] === T_INLINE_HTML) {
                $s7Html($s7Token[1]);
            }
        }
    } elseif ($s7Ext === 'js') {
        // strings of one line ('…', "…") and template literals without their ${…} parts; comments are skipped
        preg_match_all('#//[^\n]*|/\*.*?\*/|\'((?:[^\'\\\\\n]|\\\\.)*)\'|"((?:[^"\\\\\n]|\\\\.)*)"|`((?:[^`\\\\]|\\\\.)*)`#s', $s7Code, $s7m, PREG_SET_ORDER);
        foreach ($s7m as $s7Match) {
            if (($s7Match[1] ?? '') !== '' || ($s7Match[2] ?? '') !== '') {
                $s7Raw = ($s7Match[1] ?? '') !== '' ? $s7Match[1] : $s7Match[2];
                $s7Json = json_decode('"' . preg_replace('/(?<!\\\\)((?:\\\\\\\\)*)"/', '$1\\"', str_replace("\\'", "'", $s7Raw)) . '"');
                $s7Add(is_string($s7Json) ? $s7Json : stripcslashes($s7Raw));
            } elseif (($s7Match[3] ?? '') !== '') {
                foreach (preg_split('/\$\{[^}]*\}/', $s7Match[3]) ?: [] as $s7Piece) {
                    $s7Add($s7Piece);
                }
            }
        }
    } elseif ($s7Ext === 'json') {
        $s7Data = json_decode($s7Code, true);
        if (is_array($s7Data)) {
            array_walk_recursive($s7Data, function (mixed $value) use ($s7Add): void {
                if (is_string($value)) {
                    $s7Add($value);
                }
            });
        }
    } else {
        $s7Html($s7Code);
    }
}

// keys built at run time, with where they are built
$s7Built = ['datum_format' => true, 'datum_slovy' => true, 'Úvod' => true]; // helpers.php format_date*(); Installer, StarterPages
foreach (range(0, 6) as $s7Day) { // helpers.php format_date_long(): the English names date() writes for "datum_slovy" are translated word by word
    $s7Date = new DateTimeImmutable('2024-01-07 +' . $s7Day . ' days');
    $s7Built[$s7Date->format('l')] = $s7Built[$s7Date->format('D')] = true;
    $s7Built['on ' . $s7Date->format('l')] = true; // Front\NextSteps: t('on ' . $deadline->format('l'))
}
foreach (range(1, 12) as $s7Month) {
    $s7Date = new DateTimeImmutable(sprintf('2024-%02d-01', $s7Month));
    $s7Built[$s7Date->format('F')] = $s7Built[$s7Date->format('M')] = true;
}
foreach (['added', 'edited', 'deleted'] as $s7Done) { // Admin\CommentActions logs 'comment ' . $done, the change log shows t($akce)
    $s7Built['comment ' . $s7Done] = true;
}
foreach (Kaleta\Builder\Elements\Embed::SERVICES as $s7Service) { // Embed: t(ucfirst($what))
    $s7Built[ucfirst($s7Service[1])] = true;
}

$s7Orphans = [];
$s7Dictionaries = [...(glob(KALETA_SYSTEM . '/jazyky/*.php') ?: []), ...(glob(KALETA_ROOT . '/image/jazyky/*.js') ?: [])];
foreach ($s7Dictionaries as $s7Dictionary) {
    $s7Keys = str_ends_with($s7Dictionary, '.js') ? unit_js_dictionary($s7Dictionary) : require $s7Dictionary;
    foreach (array_keys($s7Keys) as $s7Key) {
        $s7Key = (string) $s7Key;
        if (!isset($s7Literals[trim($s7Key)]) && !isset($s7Built[$s7Key])) {
            $s7Orphans[] = basename($s7Dictionary) . ': ' . $s7Key;
        }
    }
}
check('3.61 SCOPE-7: every key of system/jazyky/*.php and image/jazyky/admin-*.js is a text of the code or built at run time (a key nothing asks for is removed from every language)',
    $s7Orphans, []);
check('3.61 SCOPE-7: the scan reads the code (thousands of literals, the dictionaries themselves left out)',
    [count($s7Literals) > 20000, isset($s7Literals['Read more']), count($s7Dictionaries) > 20], [true, true, true]);
