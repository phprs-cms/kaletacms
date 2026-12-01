<?php

declare(strict_types=1);

/* ---------- 3.60 ADMIN-9: one CSV export (Core\Csv::build) and one CSV response (Response::csv) instead of six hand-written copies ---------- */

// the bytes of the six exports before 3.60: a BOM, semicolons, quotes only where needed, no escape character, "\n" lines;
// every data cell starting with = + - @, a tab or a carriage return gets an apostrophe (formula injection), the header row is as given
check('3.60 ADMIN-9: Csv::build – BOM, semicolons, quoting of ; " and line breaks, a doubled quote, no backslash escape, and the formula guard on data cells only', [
    \Kaleta\Core\Csv::build(['=Header', 'B'], [['=1+1', 'x;y'], ['say "hi"', "two\nlines"], ['-1', '@sum', "\tTab", 'plain', '\\"x'], [5, null, '+420 777']]),
    \Kaleta\Core\Csv::build(['A'], []),
    \Kaleta\Core\Csv::build(['A'], (function (): Generator { yield ['1']; yield ['2']; })())],
    ["\xEF\xBB\xBF=Header;B\n'=1+1;\"x;y\"\n\"say \"\"hi\"\"\";\"two\nlines\"\n'-1;'@sum;\"'\tTab\";plain;\"\\\"\"x\"\n5;;\"'+420 777\"\n", "\xEF\xBB\xBFA\n", "\xEF\xBB\xBFA\n1\n2\n"]);
check('3.60 ADMIN-9: Csv::safe is the guard of every CSV export (the customer import takes the apostrophe off again); Contacts keeps no forward of it', [
    \Kaleta\Core\Csv::safe(['=HYPERLINK("x")', '+420 777', '-1', '@sum', 'Jana', '', "\rx"]),
    method_exists(\Kaleta\Admin\Modules\Contacts::class, 'csvSafe')],
    [["'=HYPERLINK(\"x\")", "'+420 777", "'-1", "'@sum", 'Jana', '', "'\rx"], false]);

$a9Response = \Kaleta\Core\Response::csv("\xEF\xBB\xBFA\n", 'poptavky-2026-12-01.csv');
check('3.60 ADMIN-9: Response::csv – status 200, the body as given, text/csv in UTF-8, an attachment with its name, never cached (no-store) and never sniffed (nosniff)', [
    $a9Response->status, $a9Response->body, $a9Response->headers],
    [200, "\xEF\xBB\xBFA\n", ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="poptavky-2026-12-01.csv"',
        'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']]);

// the fleet inventory, pure: the same bytes as its hand-written copy gave (Inventory::csv builds through Csv::build now)
$a9Row = ['site' => 'Northfield', 'url' => 'https://northfield.example', 'customer' => '=Acme', 'version' => '3.60.0', 'channel' => 'stable', 'php' => '8.4.1', 'db_family' => 'mariadb',
    'db_version' => '11.4', 'server' => 'nginx', 'features' => ['bookings', 'news'], 'addons' => [], 'languages' => ['cs', 'en'], 'ring' => 'early', 'last_seen' => '2026-12-01 10:00:00'];
check('3.60 ADMIN-9: the fleet inventory export – its header, the guarded customer cell, lists joined by a comma', explode("\n", \Kaleta\Fleet\Inventory::csv([$a9Row]))[1],
    "Northfield;https://northfield.example;'=Acme;3.60.0;stable;8.4.1;\"MariaDB 11.4\";nginx;\"bookings, news\";;\"cs, en\";early;\"2026-12-01 10:00:00\"");

// a structural rule over system/src: fputcsv and a hand-written text/csv answer live only in Core\Csv and Core\Response
// (the content types of stored files – InternalFiles, MediaStaging, FileSignature – are tables, not answers)
$a9Found = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM . '/src', FilesystemIterator::SKIP_DOTS)) as $a9File) {
    if ($a9File->getExtension() !== 'php') {
        continue;
    }
    $a9Rel = substr($a9File->getPathname(), strlen(KALETA_SYSTEM . '/src') + 1);
    $a9Tokens = token_get_all((string) file_get_contents($a9File->getPathname()));
    foreach ($a9Tokens as $a9I => $a9Token) {
        if (is_array($a9Token) && $a9Token[0] === T_STRING && $a9Token[1] === 'fputcsv') {
            $a9Found['fputcsv'][$a9Rel] = true;
        }
        if (is_array($a9Token) && $a9Token[0] === T_CONSTANT_ENCAPSED_STRING && $a9Token[1] === "'Content-Type'") {
            foreach (array_slice($a9Tokens, $a9I + 1, 4) as $a9Next) {
                if (is_array($a9Next) && $a9Next[0] === T_CONSTANT_ENCAPSED_STRING && str_starts_with($a9Next[1], "'text/csv")) {
                    $a9Found['text/csv'][$a9Rel] = true;
                }
            }
        }
    }
}
check('3.60 ADMIN-9: no export writes its own CSV or its own text/csv answer – only Core\Csv calls fputcsv and only Response::csv sends text/csv', [
    array_keys($a9Found['fputcsv'] ?? []), array_keys($a9Found['text/csv'] ?? [])], [['Core/Csv.php'], ['Core/Response.php']]);
