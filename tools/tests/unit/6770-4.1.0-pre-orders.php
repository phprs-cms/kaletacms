<?php

declare(strict_types=1);

use Kaleta\Builder\Elements\Preorder as PreorderElement;
use Kaleta\Core\Preorders;
use Kaleta\Core\Settings;

/* ---------- 4.1.0: pre-orders for pickup – the pure parts (smoke 6740 orders against a database) ---------- */

// the slots of a day: every N minutes from each opening while the whole slot fits before the closing
check('4.1.0 Preorders::slots – every slot fits before the closing, two ranges join sorted and once, midnight closes at 24:00, the length stays within 5–240 minutes', [
    Preorders::slots([['11:00', '13:00']], 30), Preorders::slots([['11:00', '12:10']], 30), Preorders::slots([['14:00', '15:00'], ['11:00', '12:00'], ['11:30', '12:30']], 30),
    Preorders::slots([['23:00', '00:00']], 30), Preorders::slots([['10:00', '10:20']], 1), Preorders::slots([], 30), Preorders::slots([['10:00', '10:20']], 60)],
    [['11:00', '11:30', '12:00', '12:30'], ['11:00', '11:30'], ['11:00', '11:30', '12:00', '14:00', '14:30'], ['23:00', '23:30'], ['10:00', '10:05', '10:10', '10:15'], [], []]);

// a day is a real calendar day: 2027-02-30 used to pass (and read the hours of 2 March), 2026-12-32 threw a TypeError (a 500)
check('4.1.0 Preorders::validDay – only real days written YYYY-MM-DD', array_map(Preorders::validDay(...), ['2027-02-28', '2028-02-29', '2027-02-29', '2027-02-30', '2026-12-32', '2027-13-01', '2027-1-01', '2027-01-01 ', 'zítra', '']),
    [true, true, false, false, false, false, false, false, false, false]);
check('4.1.0 Preorders::deadline – the cut-off on the day before (to the last second), a wrong cut-off is 23:59, a day that does not exist is long past instead of an error', [
    Preorders::deadline('2026-12-20', '18:00')->format('Y-m-d H:i:s'), Preorders::deadline('2027-03-01', '23:59')->format('Y-m-d H:i:s'), Preorders::deadline('2026-12-20', '25:00')->format('Y-m-d H:i:s'),
    Preorders::deadline('2026-12-32', '18:00')->format('Y') < '2000', Preorders::deadline('2027-13-45', '18:00')->format('Y') < '2000'],
    ['2026-12-19 18:00:59', '2027-02-28 23:59:59', '2026-12-19 23:59:59', true, true]);
$u6740Now = new DateTimeImmutable('2026-12-17 10:00:00');
check('4.1.0 Preorders::orderable – never today or earlier, tomorrow until the cut-off, at most the horizon ahead, impossible days refused without an error', [
    Preorders::orderable('2026-12-17', $u6740Now, '23:59', 14), Preorders::orderable('2026-12-16', $u6740Now, '23:59', 14), Preorders::orderable('2026-12-18', $u6740Now, '23:59', 14),
    Preorders::orderable('2026-12-18', $u6740Now, '09:00', 14), Preorders::orderable('2026-12-19', $u6740Now, '09:00', 14), Preorders::orderable('2026-12-31', $u6740Now, '23:59', 14),
    Preorders::orderable('2027-01-01', $u6740Now, '23:59', 14), Preorders::orderable('2026-12-32', $u6740Now, '23:59', 30), Preorders::orderable('2027-13-45', $u6740Now, '23:59', 400),
    Preorders::orderable('2027-02-30', new DateTimeImmutable('2027-02-20 10:00'), '23:59', 14), Preorders::orderable('2026-12-18', $u6740Now, '23:59', 0)],
    [false, false, true, false, true, true, false, false, false, false, true]);

// prices: as the Form element reads them, rounded once to cents so the lines and the total agree
check('4.1.0 Preorders::price and foodTotal – a space and a decimal comma are read, nonsense is 0; 12.345 × 3 is 37.05 as the line shows, not 37.04', [
    Preorders::price('1 200'), Preorders::price("1\u{a0}200,5"), Preorders::price('12,50'), Preorders::price('abc'), Preorders::price(['x']), Preorders::price(89),
    Preorders::foodTotal([['price' => 12.345, 'quantity' => 3]]), Preorders::foodTotal([['price' => 89.0, 'quantity' => 2], ['price' => 0.1, 'quantity' => 3]]), Preorders::foodTotal([])],
    [1200.0, 1200.5, 12.5, 0.0, 0.0, 89.0, '37.05', '178.30', '0.00']);
$u6740Crowns = unit_settings(['preorder_currency' => 'Kč', 'preorder_account' => 'CZ65 0800 0000 1920 0014 5399']);
check('4.1.0 Preorders::money – whole amounts without decimals, the currency after a non-breaking space, none without a currency (Czech decimal comma in this run)', [
    Preorders::money(450, $u6740Crowns), Preorders::money('37.05', $u6740Crowns), Preorders::money(5, unit_settings(['preorder_currency' => '']))],
    ["450\u{a0}Kč", "37,05\u{a0}Kč", '5']);

// the QR payment: an IBAN with right check digits, a Czech account and an amount in crowns – a banking app reads crowns
check('4.1.0 Preorders::ibanValid – the mod-97 check digits (ISO 13616), spaces and small letters allowed', array_map(Preorders::ibanValid(...), [
    'CZ65 0800 0000 1920 0014 5399', 'cz6508000000192000145399', 'CZ65 0800 0000 1920 0014 5398', 'SK31 1200 0000 1987 4263 7541', 'GB82 WEST 1234 5698 7654 32', 'DE89 3704 0044 0532 0130 00',
    'CZ6508000000192000145399X', 'CZ65', '', '0800 0000 1920 0014 5399']),
    [true, true, false, true, true, true, false, false, false, false]);
$u6740Order = ['id' => 42, 'pickup_day' => '2026-12-18', 'pickup_time' => '12:00'];
check('4.1.0 Preorders::qrPayment – only for Kč/CZK and a valid Czech IBAN; a euro site, a Slovak account, a wrong check digit or nothing to pay give no QR code', [
    Preorders::qrPayment($u6740Crowns, $u6740Order, 450.0), Preorders::qrPayment(unit_settings(['preorder_currency' => 'CZK', 'preorder_account' => 'CZ6508000000192000145399']), $u6740Order, 12.5),
    Preorders::qrPayment(unit_settings(['preorder_currency' => '€', 'preorder_account' => 'CZ65 0800 0000 1920 0014 5399']), $u6740Order, 450.0),
    Preorders::qrPayment(unit_settings(['preorder_currency' => 'Kč', 'preorder_account' => 'SK31 1200 0000 1987 4263 7541']), $u6740Order, 450.0),
    Preorders::qrPayment(unit_settings(['preorder_currency' => 'Kč', 'preorder_account' => 'CZ65 0800 0000 1920 0014 5398']), $u6740Order, 450.0),
    Preorders::qrPayment($u6740Crowns, $u6740Order, 0.0), Preorders::qrPayment(unit_settings(['preorder_currency' => 'Kč', 'preorder_account' => '']), $u6740Order, 450.0)],
    ['SPD*1.0*ACC:CZ6508000000192000145399*AM:450.00*CC:CZK*X-VS:42*MSG:0042', 'SPD*1.0*ACC:CZ6508000000192000145399*AM:12.50*CC:CZK*X-VS:42*MSG:0042', '', '', '', '', '']);

// the day's numbers: cancelled orders count nowhere, not collected ones are not made, handed ones by how they were paid
$u6740Day = [
    ['status' => 'handed', 'payment' => 'card', 'paid_by' => 'cash', 'food_total' => '100.00', 'paid_total' => '120.00', 'packaging' => '20.00', 'items' => [['name' => 'Soup', 'quantity' => 2]]],
    ['status' => 'new', 'payment' => 'qr', 'paid_by' => null, 'food_total' => '50.00', 'paid_total' => null, 'packaging' => null, 'items' => [['name' => 'Soup', 'quantity' => 1], ['name' => 'Roll', 'quantity' => 3]]],
    ['status' => 'cancelled', 'payment' => 'card', 'paid_by' => null, 'food_total' => '999.00', 'paid_total' => null, 'packaging' => null, 'items' => [['name' => 'Cake', 'quantity' => 9]]],
    ['status' => 'no_show', 'payment' => 'cash', 'paid_by' => null, 'food_total' => '30.00', 'paid_total' => null, 'packaging' => null, 'items' => [['name' => 'Cake', 'quantity' => 1]]],
];
$u6740Totals = Preorders::totals($u6740Day);
check('4.1.0 Preorders::prepList and totals – what to make without cancelled and not collected orders; the money of the day', [Preorders::prepList($u6740Day),
    [$u6740Totals['orders'], $u6740Totals['handed'], $u6740Totals['food'], $u6740Totals['chosen'], $u6740Totals['taken'], $u6740Totals['packaging']]],
    [[['name' => 'Roll', 'quantity' => 3, 'handed' => 0], ['name' => 'Soup', 'quantity' => 3, 'handed' => 2]],
        [3, 1, 180.0, ['card' => 100.0, 'qr' => 50.0, 'cash' => 30.0], ['card' => 0.0, 'qr' => 0.0, 'cash' => 120.0], 20.0]]);
// the packaging saved before the hand-out (the owner's request): the QR code asks for the food and that packaging, a
// packaging not counted yet (NULL) is none; handed out, the amount is what was paid
$u6740Ready = ['id' => 42, 'status' => 'ready', 'food_total' => '450.00', 'packaging' => '45.00', 'paid_total' => null];
check('4.1.0 Preorders::toPay and the QR code – food + saved packaging, NULL packaging = the food alone, handed out = what was paid', [
    Preorders::toPay($u6740Ready), Preorders::toPay(['packaging' => null] + $u6740Ready), Preorders::toPay(['packaging' => '0.00'] + $u6740Ready),
    Preorders::toPay(['status' => 'no_show', 'packaging' => '12.50'] + $u6740Ready), Preorders::toPay(['status' => 'handed', 'packaging' => '30.00', 'paid_total' => '480.00'] + $u6740Ready),
    Preorders::qrPayment($u6740Crowns, $u6740Ready, Preorders::toPay($u6740Ready))],
    [495.0, 450.0, 450.0, 462.5, 480.0, 'SPD*1.0*ACC:CZ6508000000192000145399*AM:495.00*CC:CZK*X-VS:42*MSG:0042']);
// a packaging saved on an order still waiting is not money of the day: only what was handed out counts, by how it was paid
$u6740Saved = Preorders::totals([...$u6740Day, ['status' => 'ready', 'payment' => 'qr', 'paid_by' => null, 'food_total' => '40.00', 'paid_total' => null, 'packaging' => '15.00', 'items' => []],
    ['status' => 'handed', 'payment' => 'qr', 'paid_by' => 'qr', 'food_total' => '60.00', 'paid_total' => '70.00', 'packaging' => '10.00', 'items' => []]]);
check('4.1.0 Preorders::totals – a packaging saved on a waiting order is not taken yet; taken by method = food + packaging of the handed orders', [
    $u6740Saved['taken'], $u6740Saved['packaging'], $u6740Saved['handed'], array_sum($u6740Saved['taken'])],
    [['card' => 0.0, 'qr' => 70.0, 'cash' => 120.0], 30.0, 2, 190.0]);
check('4.1.0 Preorders::number and when – at least four digits; the slot ends after its real length', [Preorders::number(['id' => 7]), Preorders::number(['id' => 12345]),
    str_ends_with(Preorders::when(['pickup_day' => '2026-12-18', 'pickup_time' => '12:00'], 20), '–12:20'), str_ends_with(Preorders::when(['pickup_day' => '2026-12-18', 'pickup_time' => '12:00']), '–12:30')],
    ['0007', '12345', true, true]);

// the settings of the feature: one list of defaults – Preorders::SETTINGS mirrors Settings::DEFAULTS
check('4.1.0 Preorders::SETTINGS has the keys and defaults of Settings::DEFAULTS', array_map('strval', Preorders::SETTINGS),
    array_intersect_key(Settings::DEFAULTS, Preorders::SETTINGS));
check('4.1.0 the Pre-order element: "many" has its own message (no text from the address), "retry" its own too', [
    PreorderElement::messages('many') !== PreorderElement::messages('unknown'), PreorderElement::messages('retry') !== PreorderElement::messages('unknown')], [true, true]);

// lines(): names and prices of the menu, never of the request; one line per dish however its id is written
if (extension_loaded('pdo_sqlite')) {
    $u6740Pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $u6740Pdo->exec("CREATE TABLE ka_kolekce (idk INTEGER PRIMARY KEY, nazev TEXT, seo_link TEXT, pole TEXT, detail INTEGER)");
    $u6740Pdo->exec('CREATE TABLE ka_kolekce_polozky (idp INTEGER PRIMARY KEY, idk INTEGER, nazev TEXT, data TEXT, poradi INTEGER, zobrazit INTEGER, jazyk TEXT)');
    $u6740Pdo->exec('CREATE TABLE ka_collection_categories (id INTEGER PRIMARY KEY, idk INTEGER, sort_order INTEGER, visible INTEGER)');
    $u6740Pdo->exec('CREATE TABLE ka_collection_category_texts (category_id INTEGER, language TEXT, name TEXT)');
    $u6740Pdo->exec('CREATE TABLE ka_collection_item_categories (idp INTEGER, category_id INTEGER)');
    $u6740Pdo->exec("INSERT INTO ka_kolekce VALUES (1, 'Menu', 'menu', '[]', 0)");
    $u6740Insert = $u6740Pdo->prepare('INSERT INTO ka_kolekce_polozky VALUES (?, 1, ?, ?, ?, ?, \'\')');
    foreach ([[1, 'Soup', ['cena' => '89', 'popis' => '<b>Hot</b>', 'alergeny' => '1, 7'], 1, 1], [2, 'Roll', ['cena' => '12,345'], 2, 1], [3, 'Hidden', ['cena' => '50'], 3, 0],
        [4, 'Free', ['cena' => ''], 4, 1], [5, 'Cake', ['cena' => '40'], 5, 1]] as [$id, $name, $data, $order, $shown]) {
        $u6740Insert->execute([$id, $name, json_encode($data), $order, $shown]);
    }
    $u6740Pdo->exec("INSERT INTO ka_collection_categories VALUES (10, 1, 2, 1), (11, 1, 1, 1); INSERT INTO ka_collection_category_texts VALUES (10, '', 'Mains'), (11, '', 'Desserts');
        INSERT INTO ka_collection_item_categories VALUES (1, 10), (2, 10), (5, 11)");
    $u6740Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
    (new ReflectionProperty(Kaleta\Core\Db::class, 'pdo'))->setValue($u6740Db, $u6740Pdo);
    $u6740App = (new ReflectionClass(Kaleta\Core\App::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($u6740App, $u6740Db);
    (new ReflectionProperty(Kaleta\Core\App::class, 'settings'))->setValue($u6740App, unit_settings_over_defaults(['preorder_collection' => 'menu', 'site_language' => 'cs']));
    $u6740Menu = Preorders::menu($u6740App);
    check('4.1.0 Preorders::menu – visible dishes with a price, by the order of their first category, the price rounded to cents, description and allergens as text',
        [array_column($u6740Menu, 'group'), array_map(fn (array $g): array => array_column($g['items'], 'price', 'name'), $u6740Menu), $u6740Menu[1]['items'][0]['description'] ?? '?', $u6740Menu[1]['items'][0]['allergens'] ?? '?'],
        [['Desserts', 'Mains'], [['Cake' => 40.0], ['Soup' => 89.0, 'Roll' => 12.35]], 'Hot', '1, 7']);
    // a menu without public category pages keeps its categories hidden: the form still has their headings and their order
    $u6740Pdo->exec('UPDATE ka_collection_categories SET visible = 0');
    check('4.1.1 Preorders::menu – hidden categories group the dishes as visible ones do', Preorders::menu($u6740App), $u6740Menu);
    // a hidden category (a draft, a label of the team) takes no dish away from a visible one, though it sorts first
    $u6740Pdo->exec('UPDATE ka_collection_categories SET visible = 1 WHERE id = 10; INSERT INTO ka_collection_item_categories VALUES (2, 11)');
    check('4.1.1 Preorders::menu – a dish in a visible and a hidden category stays under the visible one',
        array_map(fn (array $g): array => [$g['group'], array_column($g['items'], 'name')], Preorders::menu($u6740App)), [['Desserts', ['Cake']], ['Mains', ['Soup', 'Roll']]]);
    $u6740Pdo->exec('UPDATE ka_collection_categories SET visible = 1; DELETE FROM ka_collection_item_categories WHERE idp = 2 AND category_id = 11');
    $u6740Lines = Preorders::lines($u6740App, ['1' => '2', '01' => 3, '2' => '3', '3' => 1, '4' => 1, '99' => 1, 'x' => 1, '5' => -1, '005' => '1.9']);
    check('4.1.0 Preorders::lines – only dishes on offer, "1" and "01" are one line, hidden, free, unknown and negative ones dropped, the price of the menu',
        $u6740Lines, [['id' => 1, 'name' => 'Soup', 'price' => 89.0, 'quantity' => 5], ['id' => 2, 'name' => 'Roll', 'price' => 12.35, 'quantity' => 3], ['id' => 5, 'name' => 'Cake', 'price' => 40.0, 'quantity' => 1]]);
    check('4.1.0 Preorders::lines – one dish written twice still at most MAX_QUANTITY pieces; the total of the lines', [
        array_column(Preorders::lines($u6740App, ['1' => 40, '001' => 40]), 'quantity'), Preorders::foodTotal($u6740Lines)], [[Preorders::MAX_QUANTITY], '522.05']);
}

// 4.1.1: the address a preview returns to after sending is put together from known parameters only, never taken over as sent
check('4.1.1 Front\\Preorder::previewQuery – only the parameters of a preview, encoded; nothing without a draft', array_map(Kaleta\Front\Preorder::previewQuery(...), [
    'build=koncept&preview_key=1800000000.ab', 'build=koncept&part=paticka&variant=a%26b&editor=1&result=ok', 'preview_key=1800000000.ab', 'build=x', 'build[]=koncept', '', 'build=koncept&part[]=x&preview_key=' . str_repeat('a', 200)]),
    ['build=koncept&preview_key=1800000000.ab', 'build=koncept&part=paticka&variant=a%26b', '', '', '', '', 'build=koncept']);
check('4.1.1 the Pre-order element: an order sent from an unpublished draft has its own message', PreorderElement::messages('preview') !== PreorderElement::messages('unknown'), true);

/* ---------- 4.1.0 review (UX): the admin texts are translated, also the flash messages that only reach t() in the layout ---------- */
// the 13 flash and history texts were English in a Czech administration because the dictionary checks see only t('…'):
// here every t('…'), every text of a $this->back(…)/$this->error(…) call (a ternary too) of the module and its views, the
// errors hand() returns and the labels of STATUSES and PAYMENTS must be in admin-cs, admin-de and admin-es
$u6740AdminTexts = [];
foreach ([KALETA_SYSTEM . '/src/Admin/Modules/Preorders.php', ...glob(KALETA_SYSTEM . '/views/admin/preorders/*.php') ?: []] as $u6740File) {
    $u6740Code = (string) file_get_contents($u6740File);
    preg_match_all("/\\bt\\('((?:[^'\\\\]|\\\\.)*)'/u", $u6740Code, $u6740Match);
    foreach ($u6740Match[1] as $u6740Text) {
        $u6740AdminTexts[stripslashes($u6740Text)] = basename($u6740File);
    }
    $u6740Tokens = token_get_all($u6740Code);
    $u6740InCall = false;
    foreach ($u6740Tokens as $u6740I => $u6740Token) {
        if (is_array($u6740Token) && $u6740Token[0] === T_STRING && in_array($u6740Token[1], ['back', 'error'], true) && is_array($u6740Tokens[$u6740I - 1] ?? null) && $u6740Tokens[$u6740I - 1][0] === T_OBJECT_OPERATOR) {
            $u6740InCall = true;
        } elseif ($u6740Token === ';') {
            $u6740InCall = false;
        } elseif ($u6740InCall && is_array($u6740Token) && $u6740Token[0] === T_CONSTANT_ENCAPSED_STRING && str_contains($u6740Token[1], ' ')) {
            $u6740AdminTexts[stripslashes(substr($u6740Token[1], 1, -1))] = basename($u6740File); // a message, not an action name or a flash type
        }
    }
}
preg_match_all('/function (?:hand|refusal)\(.*?\n    \}/s', (string) file_get_contents(KALETA_SYSTEM . '/src/Core/Preorders.php') . (string) file_get_contents(KALETA_SYSTEM . '/src/Core/PreorderUndo.php'), $u6740Hand); // 4.1.2: why a hand-out cannot be undone
preg_match_all("/(?:return|=>) '([^']+ [^']+)'[;,]/", implode('', $u6740Hand[0]), $u6740Match);
foreach ([...$u6740Match[1], ...array_values(Preorders::STATUSES), ...array_values(Preorders::PAYMENTS)] as $u6740Text) {
    $u6740AdminTexts[$u6740Text] ??= 'Core\Preorders';
}
$u6740AdminGaps = [];
foreach (['cs', 'de', 'es'] as $u6740Code) {
    $u6740Dictionary = require KALETA_SYSTEM . '/jazyky/admin-' . $u6740Code . '.php';
    foreach ($u6740AdminTexts as $u6740Text => $u6740From) {
        if (!isset($u6740Dictionary[$u6740Text]) && !($u6740Code === 'cs' && $u6740Text === 'Menu')) { // "Menu" is the same in Czech
            $u6740AdminGaps[] = 'admin-' . $u6740Code . '.php missing (' . $u6740From . '): ' . $u6740Text;
        }
    }
}
check('4.1.0 review: the pre-order admin texts, flash messages and the errors of the hand-out are in admin-cs, admin-de and admin-es', [count($u6740AdminTexts) > 60, array_slice($u6740AdminGaps, 0, 5)], [true, []]);

// the Czech wording of the counter: the status is not the button, a portion is not a piece, a count is "Objednávky: 3"
$u6740Cs = require KALETA_SYSTEM . '/jazyky/admin-cs.php';
$u6740SiteCs = require KALETA_SYSTEM . '/jazyky/cs.php';
check('4.1.0 review: Czech statuses differ from the buttons; portions, not pieces; payments read "Kartou / QR platbou / Hotově"; the customer asks for "vyzvednutí"', [
    array_map(fn (string $label): string => $u6740Cs[$label] ?? $label, Preorders::STATUSES), $u6740Cs['Mark as ready'] ?? '', $u6740Cs['Back to received'] ?? '',
    $u6740Cs['Portions'] ?? '', $u6740SiteCs['Portions of %s'] ?? '', array_map(fn (string $label): string => $u6740SiteCs[$label] ?? $label, Preorders::PAYMENTS),
    $u6740Cs['Orders: %d'] ?? '', $u6740SiteCs['Day and pickup time'] ?? '', $u6740SiteCs['Payment at pickup'] ?? ''],
    [['new' => 'Přijato', 'preparing' => 'Připravuje se', 'ready' => 'Připraveno k výdeji', 'handed' => 'Vydáno', 'no_show' => 'Nevyzvednuto', 'cancelled' => 'Zrušeno'], 'Hotovo', 'Vrátit mezi přijaté',
        'Porce', 'Počet porcí: %s', ['card' => 'Kartou', 'qr' => 'QR platbou', 'cash' => 'Hotově'], 'Objednávky: %d', 'Den a čas vyzvednutí', 'Platba při vyzvednutí']);

// the public form: a visible keyboard focus on the hidden slot radios, the privacy link styled without a Form on the page;
// the running total (hidden until image/web.js fills it in the same form as money()) and the values kept after a refusal
// (data-obnovit + the keeper of web.js) are scripts, checked in the browser
$u6740Settings = unit_settings_over_defaults([]);
check('4.1.0 review: the Pre-order element – focus ring on the hidden slot radios, its own privacy link style; money with two decimals or none', [
    str_contains(PreorderElement::baseCss(), ':where(.ka-predobjednavka-casy) label:has(:focus-visible) { outline:'), str_contains(PreorderElement::baseCss(), '.ka-predobjednavka .ka-pole-zasady {'),
    Preorders::money(89.5, $u6740Settings), Preorders::money(1480, $u6740Settings)],
    [true, true, "89,50\u{a0}Kč", "1\u{a0}480\u{a0}Kč"]);
