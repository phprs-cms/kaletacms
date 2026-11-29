<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Mcp\Translator;

/* ---------- 3.56 review: fixes found before the release ---------- */

// Dropped: a locked recipient of an application form that sanitize() put back is in errors only – not also "cut" or "replaced"
$r5290Previous = ['v' => 1, 'deti' => [['id' => 'frm001', 'typ' => 'formular', 'obsah' => ['ucel' => 'uchazec', 'prijemce' => 'a@b.cz']]]];
Build::$purposeAllowed = false;
[$r5290Clean, $r5290Errors, $r5290Dropped] = Build::sanitize(['v' => 1, 'deti' => [['id' => 'frm001', 'typ' => 'formular', 'obsah' => ['ucel' => 'kontakt', 'prijemce' => 'someone-else@example.com']]]], true, $r5290Previous);
Build::$purposeAllowed = null;
check('3.56 review: a recipient and a Purpose put back by the application-form lock are in errors and nowhere in dropped', [
    $r5290Clean['deti'][0]['obsah']['prijemce'] ?? null, isset($r5290Errors['deti[0].obsah.prijemce'], $r5290Errors['deti[0].obsah.ucel']),
    array_values(array_filter($r5290Dropped, fn (array $d): bool => in_array($d['field'], ['obsah.prijemce', 'obsah.ucel'], true)))], ['a@b.cz', true, []]);

// Vocabulary: a dropped content key is named as the caller sent it – an unknown key equal to a stored name is not renamed, logo
// show_name is not "name"
$r5290Dropped = static function (array $englishBuild): array {
    $czech = Translator::arguments('save_build', ['build' => $englishBuild]);
    [, , $dropped] = Build::sanitize($czech['stavba']);

    return array_column(Translator::result('save_build', ['dropped' => $dropped])['dropped'] ?? [], 'field');
};
check('3.56 review: unknown keys sent as video / faq stay video / faq; sent background_video to a text stays background_video; a cut logo show_name says show_name', [
    $r5290Dropped(['v' => 1, 'children' => [['id' => 't1', 'type' => 'text', 'content' => ['video' => 'x', 'faq' => 1]]]]),
    $r5290Dropped(['v' => 1, 'children' => [['id' => 't1', 'type' => 'text', 'content' => ['background_video' => 'x']]]]),
    (function (): array {
        Translator::arguments('save_build', ['build' => ['v' => 1, 'children' => [['type' => 'logo', 'content' => ['show_name' => true]]]]]);

        return array_column(Translator::result('save_build', ['dropped' => [['id' => 'l1', 'path' => 'deti[0]', 'field' => 'obsah.nazev', 'why' => 'replaced', 'value' => 'x']]])['dropped'], 'field');
    })(),
    (function (): array {
        Translator::arguments('get_build', ['id' => 1]); // a new call forgets what the previous one sent

        return array_column(Translator::result('save_build', ['dropped' => [['id' => 'l1', 'path' => 'deti[0]', 'field' => 'obsah.nazev', 'why' => 'replaced', 'value' => 'x']]])['dropped'], 'field');
    })(),
], [['content.video', 'content.faq'], ['content.background_video'], ['content.show_name'], ['content.name']]);

// ListFilters: a site part is stored by its untranslated type label and a suffix (Health translates it for whoever reads);
// a publish keeps the result but marks it stale (at 0); a result older than two days is not trusted by a reader that does not refresh
$r5290State = Kaleta\Core\Health::listFilterState(Kaleta\Builder\ListFilters::encode(['count' => 2, 'places' => [
    ['kind' => 'part', 'title' => 'Footer', 'link' => 'module=parts&action=builder&type=paticka&language=&variant=v1', 'suffix' => ' – Var'],
    ['kind' => 'page', 'title' => 'P', 'link' => 'module=pages&action=builder&id=4', 'suffix' => ' – not for a page']]], 0));
check('3.56 review: the part keeps its suffix, a page none; at 0 reads as stale; the trusted age is two days', [$r5290State['places'], $r5290State['at'], Kaleta\Core\Health::LIST_FILTERS_TRUSTED], [
    [['kind' => 'part', 'title' => 'Footer', 'link' => 'module=parts&action=builder&type=paticka&language=&variant=v1', 'suffix' => ' – Var'], ['kind' => 'page', 'title' => 'P', 'link' => 'module=pages&action=builder&id=4']],
    0, 172800]);

// No-break spaces: the Word guard counts as the stored form will have it – a block at the five-against-spaces edge gives
// the same result on every save (a trailing space trimmed by an inline field, whitespace beside <br> at a paragraph's edge)
$r5290Twice = static function (array $content, string $type): array {
    [$first] = Build::sanitize(['v' => 1, 'deti' => [['id' => 'nb1', 'typ' => $type, 'obsah' => $content]]]);
    [$second] = Build::sanitize($first);

    return [$first['deti'][0]['obsah'], $second['deti'][0]['obsah']];
};
$r5290Kg = '10&nbsp;kg 20&nbsp;kg 30&nbsp;kg 40&nbsp;kg 50&nbsp;kg';
$r5290Cases = [$r5290Twice(['text' => $r5290Kg . ' '], 'nadpis'), $r5290Twice(['html' => '<p>' . $r5290Kg . ' <br></p>'], 'text'), $r5290Twice(['html' => '<p><br> ' . $r5290Kg . '</p>'], 'text'),
    $r5290Twice(['text' => '10&nbsp;kg 20&nbsp;kg a b c d'], 'nadpis')];
check('3.56 review: a second save changes nothing at the guard\'s edge – five no-break spaces against four inner spaces are a Word paste on the first save already; fewer stay', [
    array_map(fn (array $c): bool => $c[0] === $c[1], $r5290Cases), str_contains(json_encode($r5290Cases[0][0]) ?: '', 'nbsp'), str_contains(json_encode($r5290Cases[1][0]) ?: '', 'nbsp'),
    $r5290Cases[3][0]['text']], [[true, true, true, true], false, false, '10&nbsp;kg 20&nbsp;kg a b c d']);

// …and works on the strings: a 1.5 MB <pre> and a 1 MB paragraph with one no-break space each stay well inside the memory of 3.55
$r5290Peak = static function (string $html): int {
    memory_reset_peak_usage();
    $before = memory_get_usage();
    Kaleta\Core\WpContent::safeHtml($html);

    return (int) round((memory_get_peak_usage() - $before) / 1048576);
};
$r5290Long = str_repeat('word another ', 120000);
check('3.56 review: one no-break space in a 1.5 MB <pre> or a 1 MB paragraph costs no per-character arrays (under 40 MB each)', [
    $r5290Peak('<pre>' . $r5290Long . "a\u{00A0}b</pre>") < 40, $r5290Peak('<p>' . substr($r5290Long, 0, 1000000) . 'v&nbsp;Praze</p>') < 40], [true, true]);

// "Show only when filled" inside a list of categories offers the category's fields: the ones a category row really holds
check('3.56 review: the category fields the editor offers (besides Name) are keys of a category row', [
    array_column(Kaleta\Builder\CollectionCategories::builderFields(), 'klic'),
    array_values(array_diff(array_column(Kaleta\Builder\CollectionCategories::builderFields(), 'klic'), array_keys(Kaleta\Builder\CollectionCategories::sample())))],
    [['popis', 'obrazek', 'pocet', 'nadrazena', 'nadrazena_url'], []]);

// render-golden's internal steps refuse to run outside the copy it installed (they would rewrite the configured database)
$r5290Golden = (string) shell_exec('cd ' . escapeshellarg(KALETA_ROOT) . ' && env -u KALETA_GOLDEN_TOKEN ' . escapeshellarg(PHP_BINARY) . ' tools/render-golden.php --seed 2>&1; echo " exit=$?"');
check('3.56 review: render-golden --seed in a checkout without its marker refuses before loading config.php', [str_contains($r5290Golden, 'run only inside the copy'), str_contains($r5290Golden, 'exit=2')], [true, true]);

/* ---------- 3.56 review, round 2 ---------- */

// Vocabulary: a dropped content key is named by what its own element sent – not by another element of the same call
$r5290Fields = static function (array $children): array {
    $czech = Translator::arguments('save_build', ['build' => ['v' => 1, 'children' => $children]]);
    [, , $dropped] = Build::sanitize($czech['stavba']);

    return array_map(fn (array $d): string => $d['field'] . ':' . $d['why'], Translator::result('save_build', ['dropped' => $dropped])['dropped'] ?? []);
};
check('3.56 review 2: logo show_name + a heading\'s unknown name; background_video on one heading + video on another; logo show_name + a form\'s cut nazev; nested', [
    $r5290Fields([['type' => 'logo', 'content' => ['show_name' => true]], ['type' => 'heading', 'content' => ['text' => 'x', 'name' => 'y']]]),
    $r5290Fields([['type' => 'heading', 'content' => ['text' => 'x', 'background_video' => 'v']], ['type' => 'heading', 'content' => ['text' => 'y', 'video' => 'z']]]),
    $r5290Fields([['type' => 'logo', 'content' => ['show_name' => true]], ['type' => 'form', 'content' => ['nazev' => str_repeat('a', 500)]]]),
    $r5290Fields([['type' => 'section', 'children' => [['id' => 'lg5290', 'type' => 'logo', 'content' => ['show_name' => true]], ['type' => 'heading', 'content' => ['text' => 'x', 'name' => 'y']]]]]),
], [['content.name:unknown_key'], ['content.background_video:unknown_key', 'content.video:unknown_key'], ['content.name:cut'], ['content.name:unknown_key']]);

// No-break spaces in an inline field that held blocks: the guard counts the stored text (one run) on the first save already
$r5290Blocks = [$r5290Twice(['text' => '10&nbsp;kg 20&nbsp;kg 30&nbsp;kg</p><p>10&nbsp;kg 20&nbsp;kg 30&nbsp;kg'], 'nadpis'),
    $r5290Twice(['text' => '10&nbsp;kg 20&nbsp;kg 30&nbsp;kg<div>10&nbsp;kg 20&nbsp;kg 30&nbsp;kg</div>'], 'nadpis'),
    $r5290Twice(['text' => 'v&nbsp;Praze</p><p>a 10&nbsp;kg'], 'nadpis')];
check('3.56 review 2: two paragraphs (or a <div>) in a heading give the same text on the second save; two no-break spaces stay', [
    array_map(fn (array $c): bool => $c[0] === $c[1], $r5290Blocks), $r5290Blocks[0][0]['text'], $r5290Blocks[2][0]['text']],
    [[true, true, true], "10 kg 20 kg 30 kg\n10 kg 20 kg 30 kg", "v&nbsp;Praze\na 10&nbsp;kg"]);

// ListFilters: the exact prefilter is in PHP – an escaped quote before the {{key}} counts, a {{ after the value does not,
// and a build of 4 MB is tested at once (MySQL's REGEXP timed out on such builds and ended the whole scan)
$r5290Holds = static fn (array $o): bool => Kaleta\Builder\ListFilters::filterHoldsKey(json_encode($o, JSON_UNESCAPED_UNICODE) ?: '');
$r5290Huge = array_fill(0, 15000, ['typ' => 'text', 'obsah' => ['html' => str_repeat('"a" ', 40)]]);
$r5290Huge[] = ['typ' => 'kolekce', 'obsah' => ['filtr_hodnota' => '', 'x' => '{{nazev}}']];
$r5290HugeStart = microtime(true);
$r5290HugeHolds = Kaleta\Builder\ListFilters::filterHoldsKey(json_encode(['deti' => $r5290Huge]) ?: '');
check('3.56 review 2: Typ "A" {{skupina}} found, an empty value with a {{nazev}} card not, a single { before {{k}} found, a 4 MB build in under a second', [
    $r5290Holds(['filtr_hodnota' => 'Typ "A" {{skupina}}']), $r5290Holds(['filtr_hodnota' => '', 'text' => '{{nazev}}']), $r5290Holds(['filtr_hodnota' => '{a}{{k}}']),
    $r5290HugeHolds, microtime(true) - $r5290HugeStart < 1], [true, false, true, false, true]);

// "Show only when filled" in a list of categories: no "Number of items" box – a category row always holds a number
check('3.56 review 2: the condition boxes of a list of categories leave out pocet; the placeholder help keeps it', [
    array_column(Kaleta\Builder\CollectionCategories::builderFields(true), 'klic'), in_array('pocet', array_column(Kaleta\Builder\CollectionCategories::builderFields(), 'klic'), true)],
    [['popis', 'obrazek', 'nadrazena', 'nadrazena_url'], true]);

