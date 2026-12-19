<?php

declare(strict_types=1);

/* ---------- 4.1.2 review: one table of which product, variant and price every code gives – in quotes, the picker, enquiries and CSV files ---------- */
use Kaleta\Core\Prices as I6820Prices;
use Kaleta\Core\QuoteIntake as I6820Intake;
use Kaleta\Core\QuoteLines as I6820Lines;

if (extension_loaded('pdo_sqlite')) {
    $i6820Pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    foreach (['ka_nastaveni (promenna TEXT, hodnota TEXT)', 'ka_kolekce (idk INTEGER PRIMARY KEY, nazev TEXT, seo_link TEXT, pole TEXT, detail INTEGER, preset TEXT)',
        'ka_kolekce_polozky (idp INTEGER PRIMARY KEY, idk INTEGER, nazev TEXT, seo_link TEXT, data TEXT, poradi INTEGER, zobrazit INTEGER, jazyk TEXT, smazano TEXT)',
        'ka_price_lists (id INTEGER PRIMARY KEY, name TEXT, currency TEXT, is_default INTEGER, note TEXT, archived_at TEXT)',
        "ka_prices (id INTEGER PRIMARY KEY, price_list_id INTEGER, item_id INTEGER, variant_code TEXT DEFAULT '', code TEXT, label TEXT DEFAULT '', unit_price TEXT, unit TEXT DEFAULT '', vat_rate TEXT, note TEXT DEFAULT '', updated_at TEXT, updated_by INTEGER)"] as $i6820Table) {
        $i6820Pdo->exec('CREATE TABLE ' . $i6820Table);
    }
    $i6820Pdo->prepare("INSERT INTO ka_kolekce VALUES (1, 'Products', 'products', ?, 1, 'products')")->execute([json_encode([['klic' => 'code', 'popisek' => 'Code', 'typ' => 'text'], ['klic' => 'variants', 'popisek' => 'Variants', 'typ' => 'varianty']])]);
    $i6820Pdo->exec("INSERT INTO ka_price_lists VALUES (1, 'List', 'CZK', 1, '', NULL)");
    $i6820Items = [ // id => name, own code, variants, in the trash
        1 => ['Lamp', 'L-1', "Standard | L-1\nLarge | L-2"],          // a variant with the own product's code
        2 => ['Family', 'F', "100 W | W100\n60 W | W60"],              // a variant with another product's code
        3 => ['Bulb', 'W100', ''],
        4 => ['Shirt', 'S', "Medium | M"],                              // a variant code several products share
        5 => ['Hoodie', 'H', "Medium | M"],
        6 => ['Plain', 'P', ''],
        7 => ['Cable', '', "Short | C1\nBulk | W60X"],                 // no code of its own
        8 => ['Rope', '', "Medium | M"],                                // no code of its own, a shared variant code
        9 => ['Old tee', 'OT', 'Medium | ONCE', '2026-01-01 00:00:00'], // in the trash; a product has its code now
        10 => ['New tee', 'N', 'Medium | ONCE'],
        11 => ['Renamed', 'R-NEW', ''],                                 // its price was saved with the code Plain has now
        12 => ['Glue', 'OWN', ''],                                      // an own row has the same code
    ];
    foreach ($i6820Items as $i6820Id => $i6820Item) {
        $i6820Pdo->prepare("INSERT INTO ka_kolekce_polozky VALUES (?, 1, ?, ?, ?, ?, 1, '', ?)")->execute([$i6820Id, $i6820Item[0], strtolower(strtr($i6820Item[0], ' ', '-')),
            json_encode(['code' => $i6820Item[1], 'variants' => $i6820Item[2]]), $i6820Id, $i6820Item[3] ?? null]);
    }
    $i6820Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
    (new ReflectionProperty(Kaleta\Core\Db::class, 'pdo'))->setValue($i6820Db, $i6820Pdo);
    $i6820Settings = unit_settings_over_defaults(['site_language' => 'cs']);
    $i6820App = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
    (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($i6820App, $i6820Db);
    (new ReflectionProperty(Kaleta\Core\App::class, 'settings'))->setValue($i6820App, $i6820Settings);
    $i6820List = ['id' => 1, 'currency' => 'CZK'];

    // the prices: item (null = an own row), variant, the code saved with it, price, name of an own row
    $i6820Fill = function (array $prices) use ($i6820Pdo): void {
        $i6820Pdo->exec('DELETE FROM ka_prices');
        foreach ($prices as [$item, $variant, $code, $price, $label]) {
            $i6820Pdo->prepare("INSERT INTO ka_prices (price_list_id, item_id, variant_code, code, unit_price, label, updated_at) VALUES (1, ?, ?, ?, ?, ?, '2026-12-19 10:00:00')")->execute([$item, $variant, $code, $price, $label]);
        }
    };
    $i6820Base = [[1, 'L-1', 'L-1', '100.00', ''], [1, 'L-2', 'L-2', '150.00', ''], [2, 'W100', 'W100', '400.00', ''], [4, 'M', 'M', '20.00', ''], [7, 'W60X', 'W60X', '7.00', ''],
        [9, 'ONCE', 'ONCE', '1.00', ''], [11, '', 'P', '77.00', ''], [12, '', 'OWN', '12.00', ''], [null, '', 'OWN', '50.00', 'Montage']];
    $i6820Fill($i6820Base);
    $i6820Name = fn (?int $id, string $variant): string => ($id === null ? '-' : $i6820Items[$id][0]) . ($variant !== '' ? '/' . $variant : '');
    // a line as a quote stores it: the product, the variant and its price
    $i6820Line = function (array $input) use ($i6820Db, $i6820Settings, $i6820List, $i6820Name): string {
        $warnings = [];
        try {
            $l = I6820Lines::prepareLine($i6820Db, $i6820Settings, $i6820List, $input + ['quantity' => '1'], null, false, $warnings, 1);
        } catch (DomainException) {
            return 'refused';
        }

        return $i6820Name($l['item_id'], $l['variant_code']) . ' ' . $l['name'] . ' ' . ($l['unit_price'] ?? 'none');
    };

    check('4.1.2 a code on a quote line: the product or variant it names, with its own price', array_map(fn (string $c): string => $i6820Line(['code' => $c]),
        ['L-1' => 'L-1', 'l-2' => 'l-2', 'W100' => 'W100', 'W60' => 'W60', 'M' => 'M', 'C1' => 'C1', 'W60X' => 'W60X', 'P' => 'P', 'R-NEW' => 'R-NEW', 'ONCE' => 'ONCE', 'OWN' => 'OWN', 'F' => 'F']),
        ['L-1' => 'Lamp/L-1 Lamp – Standard 100.00', // only the variant has a price – as in 4.1.1
            'l-2' => 'Lamp/L-2 Lamp – Large 150.00', 'W100' => 'Bulb Bulb none', 'W60' => 'Family/W60 Family – 60 W none', 'M' => 'refused', 'C1' => 'Cable/C1 Cable – Short none',
            'W60X' => 'Cable/W60X Cable – Bulk 7.00', 'P' => 'Plain Plain none', 'R-NEW' => 'Renamed Renamed 77.00', 'ONCE' => 'New tee/ONCE New tee – Medium none', 'OWN' => '- Montage 50.00', 'F' => 'Family Family none']);
    check('4.1.2 a code with a variant (save_quote): the pair, never the product without the variant', array_map(fn (array $c): string => $i6820Line(['code' => $c[0], 'variant_code' => $c[1]]),
        [['L-1', 'L-2'], ['L-1', 'L-1'], ['F', 'W100'], ['W100', 'W100'], ['H', 'M'], ['S', 'm'], ['W100', 'W60'], ['P', 'M'], ['L-2', 'L-1'], ['M', 'M']]),
        ['Lamp/L-2 Lamp – Large 150.00', 'Lamp/L-1 Lamp – Standard 100.00', 'Family/W100 Family – 100 W 400.00', 'Family/W100 Family – 100 W 400.00', 'Hoodie/M Hoodie – Medium none', 'Shirt/M Shirt – Medium 20.00',
            'refused', 'refused', 'Lamp/L-1 Lamp – Standard 100.00', 'refused']);
    check('4.1.2 the price of an item: its own, then a row of its own code, never one of another product', array_map(fn (array $i): string => I6820Prices::forItem($i6820Db, $i[0], $i[1], 1)['unit_price'] ?? 'none',
        [[1, ''], [1, 'L-1'], [3, ''], [5, 'M'], [8, 'M'], [6, ''], [10, 'ONCE'], [12, '']]), ['100.00', '100.00', 'none', 'none', 'none', 'none', 'none', '12.00']);

    // every line of the picker adds exactly the product and variant it shows
    $i6820Picker = function () use ($i6820Db, $i6820List, $i6820Line, $i6820Items): array {
        $out = [];
        foreach ((new ReflectionMethod(Kaleta\Admin\Modules\Quotes::class, 'products'))->invoke(null, $i6820Db, $i6820List, '', 100) as $p) {
            $added = $i6820Line(preg_match('/^#(\d+)(?::(.+))?$/', $p['value'], $m) === 1 ? ['item_id' => (int) $m[1], 'variant_code' => $m[2] ?? ''] : ['code' => $p['value']]);
            $out[$p['name']] = $p['value'] . (str_contains($added, ' ' . $p['name'] . ' ') ? '' : ' WRONG: ' . $added);
        }

        return $out;
    };
    $i6820Expected = ['Lamp' => '#1', 'Lamp – Standard' => '#1:L-1', 'Lamp – Large' => 'L-2', 'Family' => 'F', 'Family – 100 W' => '#2:W100', 'Family – 60 W' => 'W60', 'Bulb' => 'W100', 'Shirt' => 'S', 'Shirt – Medium' => '#4:M',
        'Hoodie' => 'H', 'Hoodie – Medium' => '#5:M', 'Plain' => 'P', 'Cable – Short' => 'C1', 'Cable – Bulk' => 'W60X', 'Rope – Medium' => '#8:M', 'New tee' => 'N', 'New tee – Medium' => 'ONCE', 'Renamed' => 'R-NEW', 'Glue' => '#12'];
    check('4.1.2 the product picker: a code only where it says exactly that line, otherwise the item and variant', $i6820Picker(), $i6820Expected);
    $i6820Fill([...$i6820Base, [1, '', 'L-1', '90.00', ''], [3, '', 'W100', '30.00', ''], [null, '', 'M', '5.00', 'Own M'], [null, '', 'W60', '6.00', 'Own W60']]);
    check('4.1.2 the product picker with prices of both products and own rows of the variants\' codes', $i6820Picker(), array_replace($i6820Expected, ['Family – 60 W' => '#2:W60']));
    check('4.1.2 with them: the product first for its own code; an existing own row of a variant\'s code still prices the variants without a price', [$i6820Line(['code' => 'L-1']), $i6820Line(['code' => 'W100']), $i6820Line(['code' => 'M']),
        $i6820Line(['item_id' => 5, 'variant_code' => 'M']), $i6820Line(['item_id' => 4, 'variant_code' => 'M']), $i6820Line(['item_id' => 2, 'variant_code' => 'W100'])],
        ['Lamp Lamp 90.00', 'Bulb Bulb 30.00', '- Own M 5.00', 'Hoodie/M Hoodie – Medium 5.00', 'Shirt/M Shirt – Medium 20.00', 'Family/W100 Family – 100 W 400.00']);

    // a basket line of an enquiry: the code in brackets with the name and the variant
    $i6820Basket = function (string $line) use ($i6820Db, $i6820Name): string {
        $hit = (new ReflectionMethod(I6820Intake::class, 'basketCode'))->invoke(null, $i6820Db, I6820Intake::parseBasket($line)[0]);

        return $hit === null ? 'by name' : $i6820Name($hit['item_id'], $hit['variant_code']);
    };
    check('4.1.2 a basket line: a variant with the code of a product stays the variant', array_map($i6820Basket, ['1 × Lamp – Standard (L-1)', '1 × Lamp (L-1)', '1 × Family – 100 W (W100)', '1 × Family – 80 W (W100)',
        '1 × Bulb (W100)', '1 × Hoodie – Medium (M)', '1 × Cable – Short (C1)', '1 × Plain – an older name (P)']), ['Lamp/L-1', 'Lamp', 'Family/W100', 'by name', 'Bulb', 'by name', 'Cable/C1', 'Plain']);

    // CSV
    $i6820Import = fn (string $csv): array => array_map(fn (array $r): string => $r['status'] . ' ' . (isset($r['target']['own']) ? 'own ' . $r['target']['own'] : (isset($r['target']['item_id']) ? $i6820Name($r['target']['item_id'], $r['target']['variant_code']) : '?'))
        . ($r['reason'] !== '' ? ' why' : ''), I6820Prices::importPreview($i6820Db, 1, I6820Prices::parseCsv("code;variant;price;name\n" . $csv))['rows']);
    $i6820Fill($i6820Base);
    check('4.1.2 a CSV row: the shared variant code alone makes no own row; a code of a product and an own row goes by the name',
        $i6820Import("M;;999;Shirt Medium\nM;;999;\nNEW;M;9;\nNEW;;9;New\nC1;;9;\n;W100;9;\nW100;W100;9;\nW100;;9;\nL-1;;9;\nL-1;L-1;9;\nW60;;9;\nOWN;;9;\nOWN;;9;Glue\nOWN;;9;Montage\nOWN;;9;Something"),
        ['unknown ? why', 'unknown ? why', 'unknown ? why', 'new own NEW', 'new Cable/C1', 'changed Family/W100', 'changed Family/W100', 'new Bulb', 'new Lamp', 'changed Lamp/L-1', 'new Family/W60', 'changed own OWN', 'changed Glue', 'changed own OWN', 'unknown ? why']);
    $i6820Export = I6820Prices::exportCsv($i6820App, 1);
    $i6820Plan = I6820Prices::importPreview($i6820Db, 1, I6820Prices::parseCsv($i6820Export));
    check('4.1.2 an export imported back changes nothing: every row finds its own price', [$i6820Plan['new'], $i6820Plan['changed'], $i6820Plan['invalid'],
        array_column(array_filter($i6820Plan['rows'], fn (array $r): bool => $r['status'] === 'unknown'), 'variant')], [0, 0, 0, ['M']]); // the rope without a code and with a shared variant code: named, not guessed
    // and with new prices every one lands where it was
    $i6820Rows = array_map(fn (array $r): array => ['price' => $r['price'] !== '' ? (string) ((float) $r['price'] + 1) : '3'] + $r, I6820Prices::parseCsv($i6820Export));
    I6820Prices::import($i6820App, 1, $i6820Rows, 1);
    $i6820All = [];
    foreach ($i6820Pdo->query('SELECT * FROM ka_prices ORDER BY item_id IS NULL, item_id, variant_code')->fetchAll() as $r) {
        $i6820All[$i6820Name($r['item_id'], $r['item_id'] === null ? $r['code'] : $r['variant_code'])] = (float) $r['unit_price'];
    }
    check('4.1.2 an export with prices changed and filled in: each price lands on the product, variant or own row it came from', $i6820All, ['Lamp' => 3.0, 'Lamp/L-1' => 101.0, 'Lamp/L-2' => 151.0, 'Family' => 3.0, 'Family/W100' => 401.0,
        'Family/W60' => 3.0, 'Bulb' => 3.0, 'Shirt' => 3.0, 'Shirt/M' => 21.0, 'Hoodie' => 3.0, 'Hoodie/M' => 3.0, 'Plain' => 3.0, 'Cable/C1' => 3.0, 'Cable/W60X' => 8.0, 'Old tee/ONCE' => 1.0, 'New tee' => 3.0, 'New tee/ONCE' => 3.0,
        'Renamed' => 78.0, 'Glue' => 13.0, '-/OWN' => 51.0]);
}
