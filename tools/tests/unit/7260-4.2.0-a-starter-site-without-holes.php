<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Context;
use Kaleta\Builder\Library;
use Kaleta\Front\PageText;

/* ---------- 4.2.0: a fresh starter site without holes – the contact page, the About us page, the numbers ---------- */
$s7260Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
$s7260Pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$s7260Pdo->exec('CREATE TABLE ka_hours_exceptions (id INTEGER PRIMARY KEY, date_from TEXT, date_to TEXT, closed INTEGER, hours TEXT, note TEXT, notice_days INTEGER, proposed INTEGER, created_at TEXT)');
(new ReflectionProperty($s7260Db, 'pdo'))->setValue($s7260Db, $s7260Pdo);
$s7260App = function (array $settings) use ($s7260Db): Kaleta\Core\App {
    $app = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], ['REQUEST_METHOD' => 'GET']));
    (new ReflectionProperty(Kaleta\Core\App::class, 'settings'))->setValue($app, unit_settings_over_defaults($settings + ['site_name' => 'Unit site', 'extensions' => 'novinky,poptavky', 'secret_key' => str_repeat('k', 32)]));
    (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($app, $s7260Db);

    return $app;
};
$s7260Render = function (array $build, array $settings = [], bool $editor = false) use ($s7260App): string {
    $k = new Context($s7260App($settings), $editor);
    $k->source = 'stranka:1';

    return Build::html(Build::sanitize($build)[0], $k);
};
$s7260Section = fn (string $key): array => ['v' => 1, 'deti' => [Library::section($key, 'en')['prvek']]];
$s7260Grid = fn (array $children, string $columns = '2fr 3fr', array $style = []): array => ['v' => 1, 'deti' => [
    ['typ' => 'mrizka', 'styl' => ['zaklad' => ['zobrazeni' => 'grid', 'sloupce' => $columns] + $style], 'deti' => $children]]];
$s7260Text = fn (string $text): array => ['typ' => 'nadpis', 'znacka' => 'h2', 'obsah' => ['text' => $text]];
$s7260Phone = ['typ' => 'udaje', 'znacka' => 'p', 'obsah' => ['udaj' => 'telefon']];
$s7260Alone = fn (string $html): bool => str_contains($html, 'ka-mrizka-jedna');

// the Contact page of every starter: with nothing filled in the form has the row, without the heading of the missing details
$s7260Empty = $s7260Filled = $s7260Canvas = [];
foreach (Library::SITES as $s7260Site => $s7260Def) {
    [$s7260Build] = Library::assemble($s7260Def['stranky'][3], 'Contact', 'en', Build::disabledTypes(['novinky', 'poptavky']), true);
    $s7260Html = $s7260Render($s7260Build);
    $s7260Empty[$s7260Site] = [$s7260Alone($s7260Html), str_contains($s7260Html, 'Contact details'), str_contains($s7260Html, '<form')];
    $s7260Html = $s7260Render($s7260Build, ['company_street' => 'High Street 1', 'company_phone' => '+44 20 7946 0958']);
    $s7260Filled[$s7260Site] = [$s7260Alone($s7260Html), str_contains($s7260Html, 'Contact details'), str_contains($s7260Html, 'High Street 1'), str_contains($s7260Html, '<form')];
    $s7260Html = $s7260Render($s7260Build, [], true);
    $s7260Canvas[$s7260Site] = [$s7260Alone($s7260Html), str_contains($s7260Html, 'Contact details'), str_contains($s7260Html, 'data-ka-typ="udaje"')];
}
check('4.2.0: the Contact page of every starter without Business details shows the form across the row and no orphan heading', array_unique($s7260Empty, SORT_REGULAR), ['firemni' => [true, false, true]]);
check('4.2.0: with an address and a phone both columns are back without an edit of the page', array_unique($s7260Filled, SORT_REGULAR), ['firemni' => [false, true, true, true]]);
check('4.2.0: the builder keeps the column of details and its heading to edit', array_unique($s7260Canvas, SORT_REGULAR), ['firemni' => [false, true, true]]);

// the Contact section (a site without Enquiries): no heading without details, for people and in the text for machines
check('4.2.0: the Contact section with nothing filled in has no heading; a detail brings it back', [
    preg_match('#<h[1-6]#', $s7260Render($s7260Section('kontakt'))), substr_count($s7260Render($s7260Section('kontakt'), ['company_phone' => '+44 20']), '<h2'),
], [0, 1]);
$s7260Page = fn (array $settings): string => (string) (new PageText($s7260App($settings)))->html(Build::sanitize($s7260Section('kontakt'))[0], 'en');
check('4.2.0: the text of the page for machines leaves the heading out with the page', [
    str_contains($s7260Page([]), 'Contact details'), str_contains($s7260Page(['company_phone' => '+44 20']), 'Contact details')], [false, true]);
check('4.2.0: a container keeps its heading next to anything but Business details', [
    str_contains($s7260Render(['v' => 1, 'deti' => [['typ' => 'kontejner', 'deti' => [$s7260Text('Alone')]]]]), 'Alone'),
    str_contains($s7260Render(['v' => 1, 'deti' => [['typ' => 'kontejner', 'deti' => [$s7260Text('Call us'), $s7260Phone, ['typ' => 'text', 'obsah' => ['html' => '<p>Any time.</p>']]]]]]), 'Call us'),
    str_contains($s7260Render(['v' => 1, 'deti' => [['typ' => 'kontejner', 'deti' => [$s7260Text('Call us'), $s7260Phone]]]]), 'Call us'),
], [true, true, false]);

$s7260Beside = fn (string $tag, string $detail): bool => str_contains($s7260Render(['v' => 1, 'deti' => [['typ' => 'kontejner', 'deti' => [
    ['typ' => 'nadpis', 'znacka' => $tag, 'obsah' => ['text' => 'Acme']], ['typ' => 'udaje', 'znacka' => 'p', 'obsah' => ['udaj' => $detail]]]]]]), 'Acme');
check('4.2.0 review: an h1, and a name over an empty site description, stay; a heading over an empty address goes', [$s7260Beside('h1', 'telefon'), $s7260Beside('h2', 'popis'), $s7260Beside('h2', 'text_paticky'), $s7260Beside('h2', 'adresa')], [true, true, true, false]);

// the lone child: only a grid of set columns, only when the build has more children
check('4.2.0: a grid of columns left with one child is marked; one built with one child, auto columns, one column, named areas and two children are not', array_map(fn (array $b): bool => $s7260Alone($s7260Render($b)), [
    $s7260Grid([$s7260Phone, $s7260Text('A')]), $s7260Grid([$s7260Phone, $s7260Text('A')], '3'),
    $s7260Grid([$s7260Text('A')]), $s7260Grid([$s7260Phone, $s7260Text('A')], 'auto:16rem'), $s7260Grid([$s7260Phone, $s7260Text('A')], '1'),
    $s7260Grid([$s7260Phone, $s7260Text('A')], '1fr 1fr', ['oblasti' => 'a b']), $s7260Grid([$s7260Phone, $s7260Text('A'), $s7260Text('B')]),
]), [true, true, false, false, false, false, false]);
check('4.2.0 review: a lone child of a wide first column keeps its place, one of a narrow or equal first column gets the row', array_map(fn (string $c): bool => $s7260Alone($s7260Render($s7260Grid([$s7260Phone, $s7260Text('A')], $c))),
    ['3fr 1fr', '2fr 1fr 1fr', '1fr 300px', '1fr 1fr', '1fr 2fr', '6rem 1fr']), [false, false, false, true, true, true]);

// the starters themselves
check('4.2.0: the About us page of the Business starter is a finished page and Contact is one section with the form', [Library::SITES['firemni']['stranky'][1], Library::SITES['firemni']['stranky'][3]],
    [Library::PAGE_TEMPLATES['o-nas'][1], ['nadpis-stranky', 'kontakt-formular']]);
$s7260Team = json_encode(Library::assemble(['tym'], 'About us', 'en', [], true)[0]);
check('4.2.0: the people of a starter without photos stand at the left; the section from the library keeps them centred under their photos',
    [str_contains((string) $s7260Team, '"center"'), str_contains((string) json_encode(Library::section('tym', 'en')), '"center"')], [false, true]);
