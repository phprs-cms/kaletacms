<?php

declare(strict_types=1);

/* ---------- 4.0 (FRONT-4, SCHEMA-7, TESTS-8): what the import refuses, and a committed format-2 export read by the 4.0 reader ---------- */
// an export of Kaleta 1.x – format 1 of 1.0–1.7 (no format version) or format 2 of 1.8/1.9 – goes through a 3.x site first;
// a newer one is refused as before (Kaleta 3.x refuses a 4.0 export the same way: its header names a newer Kaleta)
$refusal40 = fn (array $header): ?string => Kaleta\Core\SiteImport::refusal($header);
check('4.0: the import refuses a 1.x export (format 1, or format 2 of 1.8/1.9), a newer one and a file that is no export; reads 3.x and 4.0 exports', [
    $refusal40(['format' => 'kaleta-export', 'kaleta' => '1.7.2']), $refusal40(['format' => 'kaleta-export']),
    $refusal40(['format' => 'kaleta-export', 'verze_formatu' => 2, 'kaleta' => '1.9.0']),
    $refusal40(['format' => 'kaleta-export', 'verze_formatu' => 4, 'kaleta' => KALETA_VERSION]), $refusal40(['format' => 'kaleta-export', 'verze_formatu' => 2, 'kaleta' => '99.0.0']),
    $refusal40(['format' => 'wxr', 'verze_formatu' => 2]),
    $refusal40(['format' => 'kaleta-export', 'verze_formatu' => 2, 'kaleta' => '2.0.0']), $refusal40(['format' => 'kaleta-export', 'verze_formatu' => 2, 'kaleta' => '3.61.0']),
    $refusal40(['format' => 'kaleta-export', 'verze_formatu' => 3, 'kaleta' => KALETA_VERSION])],
    ['This export comes from Kaleta 1.x. Import it into Kaleta 3.x and export it again.', 'This export comes from Kaleta 1.x. Import it into Kaleta 3.x and export it again.',
    'This export comes from Kaleta 1.x. Import it into Kaleta 3.x and export it again.',
    'The export comes from a newer version of Kaleta – update this site first (Settings → Backups and updates).', 'The export comes from a newer version of Kaleta – update this site first (Settings → Backups and updates).',
    'The file is not a Kaleta export.', null, null, null]);

// tools/fixtures/kaleta-export-v2/obsah.json: what 3.61 wrote (format 2) – a page with a build and a class, a category, a tag, a
// news item with its author's name and tag, a redirect, a media folder and a media row (no file), settings of the allowlist
$fixture40 = (string) file_get_contents(KALETA_ROOT . '/tools/fixtures/kaleta-export-v2/obsah.json');
$split40 = function (string $content): array {
    $work = sys_get_temp_dir() . '/kaleta-fixture-' . bin2hex(random_bytes(4));
    mkdir($work);
    file_put_contents($work . '/obsah.json', $content);
    [$header, $counts] = (new ReflectionMethod(Kaleta\Core\SiteImport::class, 'split'))->invoke(null, $work . '/obsah.json', $work);
    $files = [];
    foreach (glob($work . '/*.{ndjson,json}', GLOB_BRACE) ?: [] as $file) {
        if (basename($file) !== 'obsah.json') {
            $files[basename($file)] = (string) file_get_contents($file);
        }
    }
    ksort($files);
    array_map('unlink', glob($work . '/*') ?: []);
    rmdir($work);

    return [$header, $counts, $files];
};
[$header40, $counts40, $files40] = $split40($fixture40);
$row40 = fn (string $table): array => (array) json_decode(explode("\n", $files40[$table . '.ndjson'] ?? '')[0], true);
check('4.0 TESTS-8: the format-2 fixture of 3.61 is read by the 4.0 reader – no refusal, every table, the header and the settings', [
    Kaleta\Core\SiteImport::refusal($header40), Kaleta\Core\ExportFormat::version($header40), $header40['kaleta'] ?? null, $counts40,
    json_decode($files40['nastaveni.json'] ?? '', true)['time_zone'] ?? null, $row40('novinky')['autor'] ?? null, $row40('novinky')['stitky'] ?? null, $row40('media')['obr_poloha'] ?? null],
    [null, 2, '3.61.0', ['stranky' => 1, 'kategorie' => 1, 'stitky' => 1, 'novinky' => 1, 'presmerovani' => 1, 'tridy' => 1, 'media_slozky' => 1, 'media' => 1],
    'Europe/Prague', 'Jana', [1], 'media/2026/11/provozovna.jpg']);
// the rows go through the validators of a save: the page's build keeps its heading and class, the class keeps its style
$build40 = json_decode((string) (new ReflectionMethod(Kaleta\Core\SiteImport::class, 'build'))->invoke(null, $row40('stranky')['stavba'] ?? null), true);
$styleErrors40 = [];
check('4.0 TESTS-8: the fixture\'s build and class pass the validators unchanged in substance', [
    $build40['deti'][0]['typ'] ?? null, $build40['deti'][0]['tridy'] ?? null, $build40['deti'][0]['deti'][0]['obsah']['text'] ?? null,
    Kaleta\Builder\Style::sanitize(json_decode((string) ($row40('tridy')['styl'] ?? ''), true), 'karta', $styleErrors40)['zaklad']['zobrazeni'] ?? null],
    ['sekce', ['karta'], 'Vítejte ve fixture', 'flex']);

// the same content as 4.0 writes it (format 3: English header with the time zone, English table keys, the column names)
// splits into the same files; the header's time zone joins the settings when they name none
$asFormat3 = function (string $content, bool $withZone): string {
    $lines = explode("\n", rtrim($content));
    $header = json_decode(rtrim($lines[0], ',') . '}', true);
    if (!$withZone) {
        unset($header['nastaveni']['time_zone']);
    }
    $header = Kaleta\Core\ExportFormat::headerOut(['verze_formatu' => 3] + $header, 3) + ['time_zone' => 'Europe/Prague'];
    $out = [substr((string) json_encode($header, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, -1) . ','];
    foreach (array_slice($lines, 1) as $line) {
        $out[] = preg_match('/^"([a-z_]+)":\[$/D', $line, $m) ? '"' . Kaleta\Core\ExportFormat::tableKey($m[1], 3) . '":[' : $line;
    }

    return implode("\n", $out) . "\n";
};
$format3_40 = $split40($asFormat3($fixture40, true));
$noZone40 = $split40($asFormat3($fixture40, false));
check('4.0 SCHEMA-7: the fixture in format 3 reads into the same tables and rows; the header\'s time zone stands in for a missing setting', [
    str_contains($asFormat3($fixture40, true), "\n\"pages\":["), $format3_40[1] === $counts40, array_diff_key($format3_40[2], ['nastaveni.json' => 1]) === array_diff_key($files40, ['nastaveni.json' => 1]),
    $format3_40[2]['nastaveni.json'] === $files40['nastaveni.json'], json_decode($noZone40[2]['nastaveni.json'] ?? '', true)['time_zone'] ?? null, Kaleta\Core\SiteImport::refusal($format3_40[0])],
    [true, true, true, true, 'Europe/Prague', null]);
