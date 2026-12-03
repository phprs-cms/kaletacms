<?php

declare(strict_types=1);

/* ---------- 3.56 A1: the display condition "a field is filled" (vyplneno) ---------- */
$a561Errors = [];
check('3.56 A1: vyplneno – a list of field keys is kept (duplicates dropped, built-in and derived keys fit); an empty list or null is no condition', [
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => ['telefon', 'email', 'telefon']], 'a', $a561Errors),
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => ['nazev', 'url', 'obrazek', 'pobocka_url']], 'b', $a561Errors),
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => []], 'c', $a561Errors),
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => null], 'd', $a561Errors),
    $a561Errors,
], [['vyplneno' => ['telefon', 'email']], ['vyplneno' => ['nazev', 'url', 'obrazek', 'pobocka_url']], [], [], []]);
check('3.56 A1: vyplneno – a bare string, a bad key, an object and more than 5 keys write the one error slot; the valid keys (at most 5) stay', [
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => 'telefon'], 'e', $a561Errors),
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => ['telefon', 'Bad key', 7]], 'f', $a561Errors),
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => ['a' => 'telefon']], 'g', $a561Errors),
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => ['a', 'b', 'c', 'd', 'e', 'f']], 'h', $a561Errors),
    Kaleta\Builder\Build::sanitizeConditions(['vyplneno' => ['a', 'b', 'c', 'd', 'e']], 'i', $a561Errors),
    array_keys($a561Errors),
    Kaleta\Mcp\Translator::message($a561Errors['e'] ?? ''),
], [[], ['vyplneno' => ['telefon']], [], ['vyplneno' => ['a', 'b', 'c', 'd', 'e']], ['vyplneno' => ['a', 'b', 'c', 'd', 'e']], ['e', 'f', 'g', 'h'],
    'The "filled" condition is a list of 1–5 field keys of the item (lower-case letters without accents, digits and _).']);
check('3.56 A1: vyplneno survives Build::sanitize beside the other conditions', Kaleta\Builder\Build::sanitize(['deti' => [['typ' => 'text', 'id' => 'a561',
    'podminky' => ['jazyky' => [''], 'vyplneno' => ['telefon']]]]])[0]['deti'][0]['podminky'] ?? null, ['jazyky' => [''], 'vyplneno' => ['telefon']]);

$a561Context = new Kaleta\Builder\Context(new Kaleta\Core\App([], new Kaleta\Core\Request([], [], [])));
$a561Meets = function (array $conditions, ?array $item) use ($a561Context): bool {
    $a561Context->item = $item;

    return Kaleta\Builder\Build::meetsConditions($conditions, $a561Context);
};
$a561Item = ['nazev' => ['Anna', 'text'], 'telefon' => ['', 'text'], 'email' => ['anna@example.com', 'text'], 'mezera' => ["\u{00A0} \u{00A0}", 'text'],
    'nula' => ['0', 'text'], 'foto' => ['<p><img src="media/a.jpg" alt=""></p>', 'html'], 'url' => ['', 'odkaz']];
check('3.56 A1: meetsConditions – filled, empty, only (no-break) spaces, "0", an image-only formatted text, an unknown key, no item, any of the keys', [
    $a561Meets(['vyplneno' => ['email']], $a561Item), $a561Meets(['vyplneno' => ['telefon']], $a561Item), $a561Meets(['vyplneno' => ['mezera']], $a561Item),
    $a561Meets(['vyplneno' => ['nula']], $a561Item), $a561Meets(['vyplneno' => ['foto']], $a561Item), $a561Meets(['vyplneno' => ['neni']], $a561Item),
    $a561Meets(['vyplneno' => ['email']], null), $a561Meets(['vyplneno' => ['telefon', 'email']], $a561Item), $a561Meets(['vyplneno' => ['telefon', 'url']], $a561Item),
], [true, false, false, true, true, false, false, true, false]);
check('3.56 A1: meetsConditions – vyplneno is checked before the sign-in rule (which answers on its own) and with the other conditions all must hold', [
    $a561Meets(['vyplneno' => ['telefon'], 'prihlaseni' => 'ne'], $a561Item),
    $a561Meets(['vyplneno' => ['email'], 'od' => '2999-01-01'], $a561Item),
    $a561Meets(['vyplneno' => ['email'], 'jazyky' => ['']], $a561Item),
], [false, false, true]);
check('3.56 A1: Collections::anyFilled is the rule (pure)', [Kaleta\Builder\Collections::anyFilled(['x'], ['x' => [' 1 ', 'text']]), Kaleta\Builder\Collections::anyFilled(['x'], ['x' => ["\t\n", 'text']]),
    Kaleta\Builder\Collections::anyFilled([], ['x' => ['1', 'text']]), Kaleta\Builder\Collections::anyFilled(['x'], null)], [true, false, false, false]);
check('3.56 A1: the condition keeps the page in the cache – alone and with a language; with a date it does not', [
    Kaleta\Builder\Build::conditionsBypassCache(['vyplneno' => ['telefon']]), Kaleta\Builder\Build::conditionsBypassCache(['vyplneno' => ['telefon'], 'jazyky' => ['']]),
    Kaleta\Builder\Build::conditionsBypassCache(['vyplneno' => ['telefon'], 'od' => '2026-01-01']),
], [false, false, true]);
check('3.56 A1: conditionsNarrower – the added condition and a field fewer are narrower; a field more or the condition removed are not', [
    Kaleta\Builder\ApplicationForms::conditionsNarrower([], ['vyplneno' => ['telefon']]),
    Kaleta\Builder\ApplicationForms::conditionsNarrower(['vyplneno' => ['telefon', 'email']], ['vyplneno' => ['telefon']]),
    Kaleta\Builder\ApplicationForms::conditionsNarrower(['vyplneno' => ['telefon']], ['vyplneno' => ['telefon', 'email']]),
    Kaleta\Builder\ApplicationForms::conditionsNarrower(['vyplneno' => ['telefon']], []),
], [true, true, false, false]);

// through the renderer: on an item page, in a list row (the row's item) and on an ordinary page (no item: hidden, never a bare {{field}})
$a561Build = Kaleta\Builder\Build::sanitize(['deti' => [
    ['typ' => 'nadpis', 'id' => 'a561h', 'obsah' => ['text' => 'Tel. {{telefon}}'], 'podminky' => ['vyplneno' => ['telefon']]],
    ['typ' => 'nadpis', 'id' => 'a561e', 'obsah' => ['text' => 'Mail {{email}}'], 'podminky' => ['vyplneno' => ['email']]],
]])[0];
$a561Render = function (?array $item, bool $editor = false) use ($a561Build): array {
    $k = new Kaleta\Builder\Context(new Kaleta\Core\App([], new Kaleta\Core\Request([], [], [])));
    [$k->item, $k->editor] = [$item, $editor];
    $html = Kaleta\Builder\Build::html($a561Build, $k);

    return [str_contains($html, 'Tel.'), str_contains($html, 'Mail anna@example.com'), str_contains($html, '{{'), $k->withoutCache];
};
check('3.56 A1: Build::html – the empty field\'s heading is left out, the filled one shown, the page stays cacheable; without an item both are hidden; the editor shows both', [
    $a561Render($a561Item), $a561Render(null), $a561Render($a561Item, true)[0],
], [[false, true, false, false], [false, false, false, false], true]);
