<?php

// 4.0.5: Front\PageText – the text of a builder page for its .md version holds everything a visitor reads, or there is none

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Context;
use Kaleta\Front\PageText;

$u6210Types = array_map(fn (string $c): string => $c::TYPE, Build::ELEMENTS);
check('4.0.5: every element type is in exactly one group of PageText::ELEMENTS – a new element needs a decision; every container is walked, only a Collection list is not', [
    array_diff($u6210Types, array_keys(PageText::ELEMENTS)), array_diff(array_keys(PageText::ELEMENTS), $u6210Types), array_values(array_diff(PageText::ELEMENTS, ['text', 'inside', 'nothing', 'missing'])),
    array_values(array_filter($u6210Types, fn (string $t): bool => Build::className($t)::CONTAINER && PageText::ELEMENTS[$t] !== 'inside')),
], [[], [], [], ['kolekce']]);

if (extension_loaded('pdo_sqlite')) {
    $u6210Db = new Kaleta\Core\Db('sqlite::memory:', '', '');
    $u6210Pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    (new ReflectionProperty($u6210Db, 'pdo'))->setValue($u6210Db, $u6210Pdo);
    $u6210Pdo->exec('CREATE TABLE ka_komponenty (idm INTEGER PRIMARY KEY, nazev TEXT, vlastnosti TEXT, stavba TEXT NULL, stavba_koncept TEXT NULL)');
    $u6210App = function (array $settings) use ($u6210Db): Kaleta\Core\App {
        $app = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
        (new ReflectionProperty($app, 'db'))->setValue($app, $u6210Db);
        (new ReflectionProperty($app, 'settings'))->setValue($app, unit_settings_over_defaults($settings));

        return $app;
    };
    $u6210Site = $u6210App(['site_name' => 'Firma <b>', 'company_name' => 'Firma s.r.o.', 'company_street' => 'Dlouhá 5', 'company_postcode' => '602 00', 'company_city' => 'Brno',
        'company_phone' => '+420 111 222 333', 'company_email' => 'info@firma.test', 'company_id' => '12345678', 'company_hours' => "Po–Pá 8:00–16:00\nSo <zavřeno>"]);
    $u6210Text = fn (array $elements, string $language = '', ?Kaleta\Core\App $app = null): ?string => (new PageText($app ?? $u6210Site))->html(['deti' => $elements], $language);
    $u6210Words = fn (?string $html): ?string => $html === null ? null : trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

    // display conditions
    $u6210 = fn (string $text, array $conditions = []): array => Build::fresh('nadpis', ['text' => $text]) + ($conditions !== [] ? ['podminky' => $conditions] : []);
    $u6210Build = [
        $u6210('Everyone'), $u6210('Signed', ['prihlaseni' => 'ano']), $u6210('Campaign', ['parametr' => ['nazev' => 'x']]), $u6210('Later', ['od' => '2099-01-01']),
        Build::fresh('sekce', [], [$u6210('Filled', ['vyplneno' => ['cena']]), $u6210('English', ['jazyky' => ['en']]), $u6210('Default', ['jazyky' => ['']])]),
        ['podminky' => ['jazyky' => ['en']]] + Build::fresh('sekce', [], [$u6210('Inside English')]),
        'not an element',
    ];
    check('4.0.5: the text has what an anonymous visitor of the language version sees', [$u6210Words($u6210Text($u6210Build)), $u6210Words($u6210Text($u6210Build, 'en'))], ['Everyone Default', 'Everyone English Inside English']);

    // every text and link a visitor sees in an element of the group "text" is in the text, and no text the page does not have:
    // each field gets its own word, the page is the judge
    $u6210Lost = $u6210Extra = [];
    $u6210Fill = function (array $properties, string $prefix) use (&$u6210Fill): array {
        $content = [];
        foreach ($properties as $key => $def) {
            $content[$key] = match ($def['typ']) {
                'text', 'inline' => 'Word' . $prefix . $key, 'radky' => "Word{$prefix}{$key}one\n- Word{$prefix}{$key}two", 'html' => "<p>Word{$prefix}{$key}</p>",
                'obrazek' => 'media/2026/01/a.jpg', 'odkaz' => 'https://example.test/Word' . $prefix . $key, 'prepinac' => true, 'polozky' => [$u6210Fill($def['pole'], $prefix . $key . 'x'), $u6210Fill($def['pole'], $prefix . $key . 'y')],
                default => $def['vychozi'] ?? '',
            };
        }

        return $content;
    };
    foreach (array_keys(PageText::ELEMENTS, 'text', true) as $u6210Type) {
        $u6210Full = $u6210Fill(Build::className($u6210Type)::properties(), '');
        // the same with one field after another left empty: a part that hangs on another one (a position without a name) is not lost either
        foreach ([null, ...array_keys(array_filter($u6210Full, 'is_string'))] as $u6210Empty) {
            $u6210Element = Build::fresh($u6210Type, ($u6210Empty !== null ? [$u6210Empty => ''] : []) + $u6210Full);
            $u6210Html = Build::html(['deti' => [$u6210Element]], new Context($u6210Site));
            $u6210Own = (string) $u6210Text([$u6210Element]);
            $u6210Links = fn (string $html): string => preg_match_all('/ href="([^"]+)"/', $html, $m) ? implode(' ', $m[1]) : '';
            $u6210Found = fn (string $in): array => preg_match_all('/Word(?:(?!Word)\w)+/', $in, $m) ? array_unique($m[0]) : [];
            $u6210Case = $u6210Type . ($u6210Empty !== null ? ' without ' . $u6210Empty : '') . ': ';
            foreach ([array_diff($u6210Found($u6210Words($u6210Html)), $u6210Found((string) $u6210Words($u6210Own))), array_diff($u6210Found($u6210Links($u6210Html)), $u6210Found($u6210Links($u6210Own)))] as $u6210Missed) {
                array_push($u6210Lost, ...array_map(fn (string $w): string => $u6210Case . $w, array_values($u6210Missed)));
            }
            array_push($u6210Extra, ...array_map(fn (string $w): string => $u6210Case . $w, array_values(array_diff($u6210Found($u6210Own), $u6210Found($u6210Html)))));
        }
    }
    // fine as they are: the link of a button with nothing to read, the route link of a map (the address is there), the title of a video as the text of its link, a rating that is no number
    $u6210Fine = fn (array $cases): array => array_values(preg_grep('/^(tlacitko without text: Wordodkaz|mapa.*: Wordadresa|video.*: Wordtitulek|hodnoceni.*: Wordhodnota)$/D', $cases, PREG_GREP_INVERT));
    check('4.0.5: no visible text or link of an element in the group "text" is lost, and none is there that the page does not have (the description of a decorative image)', [$u6210Fine($u6210Lost), $u6210Fine($u6210Extra)], [[], []]);
    check('4.0.5: an element whose content the text cannot hold, or of an unknown type, leaves the page without one – also nested; one with nothing to read does not; one a visitor does not see counts for nothing', [
        array_keys(array_filter(PageText::ELEMENTS, fn (string $group, string $t): bool => $u6210Text([$u6210('Title'), Build::fresh('sekce', [], [Build::fresh($t)])], '', $u6210App(['extensions' => 'novinky,poptavky,bookings,preorders,newsletter'])) === null, ARRAY_FILTER_USE_BOTH)),
        $u6210Text([$u6210('Title'), ['id' => 'x', 'typ' => 'brand_new', 'obsah' => []]]),
        $u6210Text([$u6210('Title'), ['podminky' => ['prihlaseni' => 'ano']] + Build::fresh('kolekce')]), $u6210Text([$u6210('Title'), ['podminky' => ['jazyky' => ['en']]] + Build::fresh('html')]),
        $u6210Words($u6210Text([$u6210('Title'), Build::fresh('novinky')], '', $u6210App(['extensions' => 'poptavky']))),
    ], [array_keys(PageText::ELEMENTS, 'missing', true), null, '<h2>Title</h2>', '<h2>Title</h2>', 'Title']);
    check('4.0.5: what the page does not show is not in the text – a tab and a question without a name, points, a gallery and a comparison without an image', $u6210Text([
        Build::fresh('zalozky', ['karty' => [['nazev' => '', 'obsah' => '<p>Hidden</p>']]]), Build::fresh('faq', ['polozky' => [['otazka' => '', 'odpoved' => '<p>Hidden</p>']]]), Build::fresh('hotspoty'),
        Build::fresh('pred_po'), Build::fresh('galerie', ['popisek' => 'Hidden', 'fotky' => [['src' => '', 'alt' => 'Hidden']]]),
    ]), '');
    $u6210Link = fn (array $children): ?string => $u6210Text([Build::fresh('kontejner', ['odkaz' => '/card?a=1&b=2'], $children)]);
    check('4.0.5: a card that is a link keeps its address – on the heading, the first paragraph or the image; a button inside is only its text, as on the page', [
        $u6210Link([Build::fresh('text', ['html' => '<p>Before</p>']), $u6210('Card'), Build::fresh('tlacitko', ['text' => 'More', 'odkaz' => '/elsewhere'])]), $u6210Link([Build::fresh('tlacitko', ['text' => 'More', 'odkaz' => '/elsewhere'])]),
        $u6210Link([Build::fresh('obrazek', ['src' => 'media/a.jpg', 'alt' => 'A', 'odkaz' => '/elsewhere'])]), $u6210Link([]),
    ], ["<p>Before</p>\n<h2><a href=\"/card?a=1&amp;b=2\">Card</a></h2>\n<p>More</p>", '<p><a href="/card?a=1&amp;b=2">More</a></p>',
        '<a href="/card?a=1&amp;b=2"><figure><img src="media/a.jpg" alt="A"></figure></a>', '']);
    $u6210Form = fn (string $type): ?string => $u6210Text([$u6210('Title'), Build::fresh('formular', ['pole' => [['typ' => $type, 'popisek' => 'Field']]])]);
    check('4.0.5: a form has nothing to read, one with a price estimate does', [$u6210Form('text'), $u6210Form('odhad')], ['<h2>Title</h2>', null]);
    check('4.0.5: a damaged element leaves the page without the text, never with an error', $u6210Text([['id' => 'x', 'typ' => 'faq', 'obsah' => ['polozky' => 'broken']]]), null);

    // business details: each option as the element shows it, escaped
    $u6210Detail = fn (string $which, ?Kaleta\Core\App $app = null): ?string => $u6210Text([Build::fresh('udaje', ['udaj' => $which])], '', $app);
    check('4.0.5: business details – address, phone, e-mail, opening hours and the name, escaped', array_map($u6210Detail, ['adresa', 'telefon', 'email', 'hodiny', 'nazev']), [
        '<p class="ka-udaj">Dlouhá 5<br>602 00 Brno</p>', '<p class="ka-udaj"><a href="tel:+420111222333">+420 111 222 333</a></p>', '<p class="ka-udaj"><a href="mailto:info@firma.test">info@firma.test</a></p>',
        '<ul class="ka-hodiny"><li>Po–Pá 8:00–16:00</li><li>So &lt;zavřeno&gt;</li></ul>', '<p class="ka-udaj">Firma &lt;b&gt;</p>',
    ]);
    check('4.0.5: … the imprint is a list, an empty detail is nothing', [substr_count((string) $u6210Detail('tiraz'), '<li>'), preg_match('#</?d[ldt]\b(?! class)#', (string) $u6210Detail('tiraz')), $u6210Detail('telefon', $u6210App([]))], [5, 0, '']);
    $u6210Card = [Build::fresh('kontejner', [], [$u6210('Opening hours'), Build::fresh('udaje', ['udaj' => 'hodiny'])])];
    check('4.0.5: … a card of opening hours nobody filled in is left out with its heading, as on the page', [$u6210Words($u6210Text($u6210Card)), $u6210Text($u6210Card, '', $u6210App([]))], ['Opening hours Po–Pá 8:00–16:00 So <zavřeno>', '']);
    check('4.0.5: a map gives the address it shows – its own, or that of the company', [$u6210Words($u6210Text([Build::fresh('mapa', ['adresa' => 'Krátká 1'])])), $u6210Words($u6210Text([Build::fresh('mapa')]))], ['Krátká 1', 'Dlouhá 5, 602 00 Brno']);

    // components: the published build with the values of the use
    $u6210Component = fn (int $id, ?array $build, array $properties = []): int => $u6210Db->insert('komponenty', ['idm' => $id, 'nazev' => 'C' . $id, 'vlastnosti' => json_encode($properties),
        'stavba' => $build === null ? null : Build::toJson(['deti' => $build]), 'stavba_koncept' => Build::toJson(['deti' => [$u6210('Draft')]])]);
    $u6210Use = fn (int $id, array $values = []): array => Build::fresh('komponenta', ['komponenta' => (string) $id, 'hodnoty' => $values]);
    $u6210Component(1, [$u6210('{{name}}'), $u6210('Has a price', ['vyplneno' => ['price']]), Build::fresh('tlacitko', ['text' => 'Dead button', 'odkaz' => '{{link}}'])],
        [['klic' => 'name', 'popisek' => 'Name', 'typ' => 'text', 'vychozi' => 'Default name'], ['klic' => 'price', 'popisek' => 'Price', 'typ' => 'text', 'vychozi' => ''], ['klic' => 'link', 'popisek' => 'Link', 'typ' => 'odkaz', 'vychozi' => '']]);
    $u6210Component(2, [$u6210('Outer'), $u6210Use(1, ['name' => 'Nested']), $u6210Use(2)]);
    $u6210Component(3, [$u6210('List'), Build::fresh('kolekce')]);
    $u6210Component(4, null);
    check('4.0.5: a component has its published build with the values of the use, escaped; a component in a component too, itself in itself once; after it the page goes on without its values', [
        $u6210Text([$u6210Use(1, ['name' => 'A & B', 'price' => '9'])]), $u6210Words($u6210Text([$u6210Use(1), $u6210Use(2), $u6210('After', ['vyplneno' => ['name']]), $u6210Use(99)])),
    ], ["<h2>A &amp; B</h2>\n<h2>Has a price</h2>", 'Default name Outer Nested']);
    check('4.0.5: … with a list of a collection inside, or never published, it leaves the page without the text', [$u6210Text([$u6210Use(3)]), $u6210Text([$u6210Use(4)])], [null, null]);
}
