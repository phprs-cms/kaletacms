<?php

declare(strict_types=1);

/* ---------- 3.56 A2: a list filtered by an empty {{field}} lists nothing on an item page – through Build::html ---------- */
// An SQLite connection put into Db (as 4690 does) holds one collection: Anna and Bob in group a, Cyril in b, Dana in none.
$a5610Result = ['pdo_sqlite is not loaded – the check did not run'];
$a5610Db = null;
if (extension_loaded('pdo_sqlite')) {
    $a5610Options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    $a5610Unquote = fn (mixed $v): mixed => $v; // SQLite's JSON_EXTRACT already gives the bare value
    if (class_exists(Pdo\Sqlite::class)) { // PHP 8.4+
        $a5610Pdo = Pdo\Sqlite::connect('sqlite::memory:', null, null, $a5610Options);
        $a5610Pdo->createFunction('JSON_UNQUOTE', $a5610Unquote, 1);
    } else { // PHP 8.3
        $a5610Pdo = new PDO('sqlite::memory:', null, null, $a5610Options);
        $a5610Pdo->sqliteCreateFunction('JSON_UNQUOTE', $a5610Unquote, 1);
    }
    $a5610Pdo->exec('CREATE TABLE ka_nastaveni (promenna TEXT, hodnota TEXT)');
    $a5610Pdo->exec("CREATE TABLE ka_kolekce (idk INTEGER PRIMARY KEY, nazev TEXT, seo_link TEXT, pole TEXT, detail INTEGER, preset TEXT DEFAULT '')");
    $a5610Pdo->exec('CREATE TABLE ka_kolekce_polozky (idp INTEGER PRIMARY KEY, idk INTEGER, nazev TEXT, seo_link TEXT, data TEXT, datum TEXT, poradi INTEGER, zobrazit INTEGER, jazyk TEXT, smazano TEXT, obrazek TEXT)');
    $a5610Pdo->exec('CREATE TABLE ka_komponenty (idm INTEGER PRIMARY KEY, nazev TEXT, stavba TEXT, stavba_koncept TEXT, vlastnosti TEXT)');
    $a5610Insert = $a5610Pdo->prepare('INSERT INTO ka_kolekce VALUES (?, ?, ?, ?, 1, \'\')');
    $a5610Insert->execute([1, 'Lidé', 'lide', json_encode([['klic' => 'skupina', 'popisek' => 'Skupina', 'typ' => 'text'], ['klic' => 'telefon', 'popisek' => 'Telefon', 'typ' => 'text']])]);
    $a5610Insert = $a5610Pdo->prepare("INSERT INTO ka_kolekce_polozky VALUES (?, 1, ?, ?, ?, '2026-01-15 10:00:00', ?, 1, '', NULL, '')");
    foreach ([[1, 'Anna', 'anna', ['skupina' => 'a']], [2, 'Bob', 'bob', ['skupina' => 'a']], [3, 'Cyril', 'cyril', ['skupina' => 'b']], [4, 'Dana', 'dana', []]] as [$a5610Id, $a5610Name, $a5610Seo, $a5610Data]) {
        $a5610Insert->execute([$a5610Id, $a5610Name, $a5610Seo, json_encode($a5610Data, JSON_FORCE_OBJECT), $a5610Id]);
    }
    $a5610Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
    (new ReflectionProperty(Kaleta\Core\Db::class, 'pdo'))->setValue($a5610Db, $a5610Pdo);
    (new ReflectionProperty(Kaleta\Core\Db::class, 'english'))->setValue($a5610Db, false);
    $a5610Columns = new ReflectionProperty(Kaleta\Core\SearchIndex::class, 'columns');
    $a5610Columns->setValue(null, ['ka_kolekce_polozky' => 'idp, idk, nazev, seo_link, data, datum, poradi, zobrazit, jazyk, obrazek'] + $a5610Columns->getValue());
    $a5610Collection = Kaleta\Builder\Collections::bySlug($a5610Db, 'lide');
    $a5610Values = function (int $idp) use ($a5610Db, $a5610Collection): array {
        $item = (array) $a5610Db->one('SELECT * FROM ka_kolekce_polozky WHERE idp = ?', [$idp]);
        $item['data'] = json_decode((string) $item['data'], true) ?: [];

        return [Kaleta\Builder\Collections::values($a5610Collection, $item, fn (string $path): string => '/' . $path, $a5610Db), $item];
    };
    $a5610List = fn (array $content, array $children = []): array => ['typ' => 'kolekce', 'obsah' => $content + ['kolekce' => 'lide', 'prazdne' => 'Nikdo'],
        'deti' => $children !== [] ? $children : [['typ' => 'nadpis', 'obsah' => ['text' => '[{{nazev}}]']]]];
    // where: item = an item page (itemPage set), page = no item, category = a category page (the item is the category's values, no itemPage)
    $a5610Render = function (array $node, string $where = 'item', int $idp = 4, bool $editor = false) use ($a5610Db, $a5610Values, $a5610Collection): array {
        $app = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
        (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($app, $a5610Db);
        $k = new Kaleta\Builder\Context($app);
        [$values, $item] = $a5610Values($idp);
        $k->item = match ($where) { 'item' => $values, 'category' => ['nazev' => ['Kategorie', 'text'], 'popis' => ['', 'text']], default => null };
        $k->itemPage = $where === 'item' ? ['kolekce' => $a5610Collection, 'polozka' => $item] : null;
        $k->editor = $editor;
        $html = Kaleta\Builder\Build::html(Kaleta\Builder\Build::sanitize(['deti' => [$node]])[0], $k);
        preg_match_all('/\[([^\]{]+)\]/', $html, $m);

        return [$m[1], str_contains($html, 'Nikdo'), $k->withoutCache];
    };
    $a5610Related = $a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}']);
    $a5610Everyone = [['Anna', 'Bob', 'Cyril', 'Dana'], false, false];
    $a5610Result = [
        'filled' => $a5610Render($a5610Related, 'item', 1),
        'empty field' => $a5610Render($a5610Related),
        'no such field' => $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{neni}}'])),
        'empty, without the empty text' => $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}', 'prazdne' => ''])),
        'visitor buttons' => $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}', 'filtry' => true])),
        'ordinary page' => $a5610Render($a5610Related, 'page'),
        'category page' => $a5610Render($a5610Related, 'category'),
        'plainly empty value' => $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => ''])),
        'no filter field' => $a5610Render($a5610List(['filtr_hodnota' => '{{skupina}}'])),
    ];
}
check('3.56 A2: Build::html – the related list of an item page: filled → the group; an empty or unknown field → the empty text (or nothing), never everyone; the page stays cacheable', array_slice($a5610Result, 0, 4), [
    'filled' => [['Anna', 'Bob'], false, false], 'empty field' => [[], true, false], 'no such field' => [[], true, false], 'empty, without the empty text' => [[], false, false]]);
check('3.56 A2: Build::html – unchanged as on 3.55: with visitor buttons, on an ordinary page, on a category page, with a plainly empty value, without a filter field, inside a row of another list', array_slice($a5610Result, 4), [
    'visitor buttons' => $a5610Everyone, 'ordinary page' => $a5610Everyone, 'category page' => $a5610Everyone, 'plainly empty value' => $a5610Everyone, 'no filter field' => $a5610Everyone]);
if ($a5610Db !== null) {
    // inside a row of another list: the row (Dana, newest, no group) fills the inner filter with '' – unchanged, the inner list lists everyone
    $a5610Row = $a5610Render($a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '', 'pocet' => 1, 'razeni' => 'nejnovejsi'], [
        ['typ' => 'kontejner', 'deti' => [$a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}'], [['typ' => 'nadpis', 'obsah' => ['text' => '[in:{{nazev}}]']]])]]]));
    $a5610Pdo->exec("INSERT INTO ka_komponenty VALUES (1, 'K', '" . json_encode(Kaleta\Builder\Build::sanitize(['deti' => [$a5610List(['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}'])]])[0]) . "', NULL, '[]')");
    $a5610Component = $a5610Render(['typ' => 'komponenta', 'obsah' => ['komponenta' => 1]]);
    $a5610Editor = $a5610Render($a5610Related, 'item', 4, true);
    $a5610Result = [$a5610Row[0], $a5610Component[0], count($a5610Editor[0]), Kaleta\Builder\Elements\CollectionList::unfilledFilter('{{a}}', '', 'a', false, new Kaleta\Builder\Context(new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []))))];
}
check('3.56 A2: a list in a row of another list and a list inside a component list everyone as before; the editor shows the sample row; without an item page the rule never fires', $a5610Result, [
    ['in:Anna', 'in:Bob', 'in:Cyril', 'in:Dana'], ['Anna', 'Bob', 'Cyril', 'Dana'], 1, false]);
