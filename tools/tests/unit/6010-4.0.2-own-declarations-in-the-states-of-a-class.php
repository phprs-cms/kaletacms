<?php

declare(strict_types=1);

use Kaleta\Builder\ApplicationForms;
use Kaleta\Builder\Build;
use Kaleta\Builder\HtmlConverter;
use Kaleta\Builder\Style;
use Kaleta\Fleet\Kit;
use Kaleta\Mcp\Translator;
use Kaleta\Mcp\Vocabulary;

/* ---------- 4.0.2: hover and breakpoint states of a shared class keep safe declarations the builder has no property for ---------- */

$s6010 = HtmlConverter::convert('<style>.karta { float: left; } .karta:hover { color: var(--ka-barva-primarni); filter: grayscale(1); --ka-barva-text: #fff; }'
    . ' .karta:active { outline: 2px solid red }'
    . ' @media (max-width: 1023px) { .karta { clip-path: inset(0 1px) } .karta:hover { filter: none } }'
    . ' @media (max-width: 767px) { .karta { gap: var(--ka-mezera-s); float: none !important; mask: url(#m); } }</style><p class="karta">x</p>', true);
check('4.0.2: build_from_html keeps the declarations of a state that have no property; only what is not allowed is left out and named', [
    $s6010['tridy_styl']['karta'] ?? null, array_column($s6010['vynechano'], 'value'), array_map(Translator::message(...), $s6010['hlaseni']),
], [
    ['css' => ['tablet' => 'clip-path: inset(0 1px);', 'hover_tablet' => 'filter: none;', 'mobil' => 'float: none;',
        'hover' => 'filter: grayscale(1); --ka-barva-text: #fff;', 'aktivni' => 'outline: 2px solid red;'],
        'mobil' => ['mezera' => 's'], 'hover' => ['barva' => 'primarni']],
    ['mask: url(#m)'], ['Class .karta (mobil): !important was removed from “float: none” – a state of a class does not override an element\'s own style.',
        'Class .karta (mobil): the declaration “mask: url(#m)” is not allowed – left out.'],
]);

$s6010Css = Style::css('.karta', $s6010['tridy_styl']['karta'] ?? [], $s6010['tridy']['karta'] ?? '');
check('4.0.2: the state\'s own declarations follow its properties in the same rule – base, hover, pressed, tablet, phone as before', $s6010Css,
    ".karta { float: left; }\n"
    . ".karta:is(:hover, :focus-visible) { color: var(--ka-barva-primarni); filter: grayscale(1); --ka-barva-text: #fff; }\n"
    . ".karta:active { outline: 2px solid red; }\n"
    . "@media (max-width: 1023px) { .karta { clip-path: inset(0 1px); } .karta:is(:hover, :focus-visible) { filter: none; } }\n"
    . "@media (max-width: 767px) { .karta { gap: var(--ka-mezera-s); float: none; } }\n");

// the order of the stylesheet: a longhand after its shorthand wins, though the shorthand has no property
$s6010Order = HtmlConverter::convert('<style>.a:hover { background: linear-gradient(red, blue); background-color: #fff; margin: 1px 2px 3px 4px; margin-top: 0; color: var(--ka-barva-text) }'
    . ' .b:hover { background-color: #fff; background: linear-gradient(red, blue) }</style>', true)['tridy_styl'];
check('4.0.2: a declaration that overlaps an earlier own one follows it, the others stay properties', $s6010Order, [
    'a' => ['css' => ['hover' => 'background: linear-gradient(red, blue); background-color: #fff; margin: 1px 2px 3px 4px; margin-top: 0;'], 'hover' => ['barva' => 'text']],
    'b' => ['hover' => ['pozadi' => '#fff'], 'css' => ['hover' => 'background: linear-gradient(red, blue);']],
]);

// what an attacker writes into a state: out of the rule, out of the layer, a request to another server
$s6010Attacks = [
    'color: red } body { display: none', 'color: red; } @import "x"; .a {', '@import url(//x)', 'background: url(//x)', 'background: u\72l(//x)', 'background: URL (//x)',
    'background: -webkit-image-set("//x" 1x)', 'background: image("//x")', 'background: src("//x")', 'background: -webkit-cross-fade(a, b)', 'background: -moz-element(#a)',
    'content: "</style><script>alert(1)</script>"', 'color: red /* x', 'width: calc(1px', 'grid-template-columns: [a', 'width: (1px]', 'width: 1px)', 'content: "a\'b" \'c', 'content: "a' . "\f" . 'b"',
    'content: "a', '--x: 1', '--ka-x: {}', 'color: !important', "color: r\xff", 'width: calc(1px; color: url(x)', 'behavior: url(x)', 'width: expression(alert(1))', ':hover', 'a b: c',
];
$s6010Passed = [];
foreach ($s6010Attacks as $s6010Attack) {
    $s6010Errors = [];
    $s6010Clean = Style::sanitize(['css' => ['hover' => $s6010Attack]], 'a', $s6010Errors, true);
    // what is left may only be a plain safe declaration cut off before the attack
    if (!in_array($s6010Clean, [[], ['css' => ['hover' => 'color: red;']]], true) || $s6010Errors === []) {
        $s6010Passed[] = $s6010Attack;
    }
}
check('4.0.2: nothing leaves the rule or the layer and nothing is loaded from a state\'s own declarations; each is reported', $s6010Passed, []);
check('4.0.2: the base declarations of a class and an element are as strict: an open bracket or quote no longer swallows the rules after it', [
    Style::customCss('width: calc(1px; color: red'), Style::customCss('content: "a\'b" \'c; color: red'), Style::customCss('grid-template-columns: [a'), Style::customCss("content: \"it's (\"; width: calc((1px + 2px) * 3)"),
], ['color: red;', 'color: red;', '', "content: \"it's (\"; width: calc((1px + 2px) * 3);"]);
check('4.0.2: the same declarations are cleaned again when the page is drawn (a row written past the sanitizer)',
    Style::css('.a', ['css' => ['hover' => 'color: red } body { x: y; float: none', 'mobil' => ['x'], 'zaklad' => 'color: red;', 'nesmysl' => 'color: red;']]), '.a:is(:hover, :focus-visible) { float: none; }' . "\n");
check('4.0.2: !important never stays in a state, however often it is written', [Style::stateCss('color: red !important'), Style::stateCss('color: red ! important !IMPORTANT; float: none'), Style::stateCss('content: "Hi!"')],
    ['color: red;', 'color: red; float: none;', 'content: "Hi!";']);

$s6010Errors = [];
$s6010Long = [];
$s6010LongCss = Style::stateCss(str_repeat('letter-spacing: 0.1234em; ', 200), $s6010Long);
check('4.0.2: a state keeps at most 2000 bytes, cut between declarations, and names the rest', [strlen($s6010LongCss) < 2000, str_ends_with($s6010LongCss, 'letter-spacing: 0.1234em;'), $s6010Long[0] ?? null,
    substr_count($s6010LongCss, ';') + count($s6010Long)], [true, true, 'letter-spacing: 0.1234em', 200]);
check('4.0.2: the base state has its own column – css.zaklad, an unknown state and a list are refused', [
    Style::sanitize(['css' => ['zaklad' => 'float: none', 'x' => 'float: none', 'mobil' => ['float: none'], 'tablet' => 'float: none', 'hover' => ' ']], 'a', $s6010Errors, true), array_keys($s6010Errors),
    Style::sanitize(['css' => 'float: none'], 'a', $s6010Errors, true),
], [['css' => ['tablet' => 'float: none;']], ['a.css.zaklad', 'a.css.x', 'a.css.mobil'], []]);

// an element keeps its one css; the states of its style take properties only, as before
[$s6010Build, $s6010BuildErrors] = Build::sanitize(['deti' => [['id' => 'e6010', 'typ' => 'text', 'styl' => ['css' => ['hover' => 'float: none'], 'hover' => ['css' => 'float: none', 'barva' => 'primarni']]]]]);
check('4.0.2: own declarations per state belong to classes – an element\'s style refuses them and says so', [$s6010Build['deti'][0]['styl'] ?? null, array_keys($s6010BuildErrors)],
    [['hover' => ['barva' => 'primarni']], ['deti[0].styl.css', 'deti[0].styl.hover.css']]);

// MCP: English states there and back, the CSS untouched; the state of save_classes is taken anew as a whole
$s6010Stored = ['mobil' => ['mezera' => 's'], 'css' => ['mobil' => 'float: none;', 'hover_mobil' => 'filter: none;', 'aktivni' => 'text: pozadi;']];
$s6010English = Vocabulary::styleToEnglish($s6010Stored);
check('4.0.2: list_classes names the states in English and the vocabulary goes back without a loss', [$s6010English, Vocabulary::styleToCzech($s6010English) === $s6010Stored,
    Translator::result('list_classes', [['nazev' => 'karta', 'styl' => $s6010Stored, 'css' => '']])[0]['style']['css'] ?? null],
    [['mobile' => ['gap' => 's'], 'css' => ['mobile' => 'float: none;', 'hover_mobile' => 'filter: none;', 'active' => 'text: pozadi;']], true, $s6010English['css'] ?? null]);
check('4.0.2: a rule for one state replaces that state – properties and own declarations – and leaves the others', [
    Style::mergeStates(['css' => ['hover' => 'filter: none;']], ['hover' => ['barva' => 'text'], 'mobil' => ['mezera' => 's'], 'css' => ['mobil' => 'float: none;']]),
    Style::mergeStates(['hover' => ['barva' => 'text']], ['css' => ['hover' => 'filter: none;', 'mobil' => 'float: none;']]),
    Style::mergeStates(['hover' => ['barva' => 'text']], ['hover' => ['mezera' => 's'], 'tablet' => ['mezera' => 'm'], 'css' => ['hover' => 'filter: none;']]),
    Style::mergeStates([], ['tablet' => ['mezera' => 'm'], 'css' => ['hover' => 'filter: none;']]),
], [
    ['mobil' => ['mezera' => 's'], 'css' => ['hover' => 'filter: none;', 'mobil' => 'float: none;']],
    ['hover' => ['barva' => 'text'], 'css' => ['mobil' => 'float: none;']],
    ['hover' => ['barva' => 'text'], 'tablet' => ['mezera' => 'm']],
    ['tablet' => ['mezera' => 'm'], 'css' => ['hover' => 'filter: none;']],
]);

check('4.0.2: a class kit of the fleet console carries the own declarations, cleaned', Kit::sanitize(['classes' => ['karta' => ['styl' => ['css' => ['mobil' => 'float: none; mask: url(x)']]]]])['classes'],
    ['karta' => ['styl' => ['css' => ['mobil' => 'float: none;']], 'css' => '']]);
check('4.0.2: a class that hides in the own declarations of a state hides an application form as display none does elsewhere', [
    ApplicationForms::classHides(['styl' => ['css' => ['mobil' => 'float: none; display: none;']], 'css' => '']), ApplicationForms::classHides(['styl' => ['css' => ['mobil' => 'float: none;']], 'css' => '']),
], [true, false]);

// 4.0.1 (after a rollback) draws the known states and never looks beside them: no state holds a key that is no property
check('4.0.2: the states themselves hold style properties only, so 4.0.1 draws the same row after a rollback', array_filter($s6010['tridy_styl']['karta'] ?? [],
    fn (array $p, string $state): bool => $state !== Style::STATE_CSS && array_diff_key($p, Style::PROPERTIES) !== [], ARRAY_FILTER_USE_BOTH), []);

/* ---------- review: transforms across the states, repeated rules, !important, element CSS at render, the size of the draft look ---------- */

$s6010Convert = fn (string $css): array => HtmlConverter::convert('<style>' . $css . '</style><p class="a">x</p>', true);
$s6010Phone = fn (string $rules): string => '@media (max-width: 767px) { ' . $rules . ' }';
$s6010States = fn (string $css): array => $s6010Convert($css)['tridy_styl']['a'] ?? [];
check('4.0.2: a transform of a narrower state undoes the scale and the offset the builder made of the wider one', [
    Style::css('.a', $s6010States('.a:hover { transform: scale(1.05); } ' . $s6010Phone('.a:hover { transform: none; }'))),
    $s6010States('.a:hover { transform: translateY(-4px) } .a:active { transform: rotate(2deg) }')['css'] ?? null,
    $s6010States('.a:hover { transform: rotate(3deg) } ' . $s6010Phone('.a:hover { transform: scale(1.05) }'))['css'] ?? null,
], [
    ".a:is(:hover, :focus-visible) { scale: 1.05; }\n@media (max-width: 767px) { .a:is(:hover, :focus-visible) { scale: none; transform: none; } }\n",
    ['aktivni' => 'translate: none; transform: rotate(2deg);'],
    ['hover' => 'transform: rotate(3deg);', 'hover_mobil' => 'transform: none;'],
]);
check('4.0.2: within one state the later transform replaces the earlier one; a scale written as scale is left alone, so is a rule that loses anyway', [
    $s6010States('.a:hover { transform: scale(1.1); } .a:hover { transform: none; }'),
    $s6010States('.a:hover { transform: rotate(1deg); transform: scale(1.1); }'),
    $s6010States('.a:hover { scale: 1.05; } ' . $s6010Phone('.a:hover { transform: none; }')),
    $s6010States('.a:hover { transform: scale(1.05); } ' . $s6010Phone('.a { transform: rotate(0deg) }')),
], [
    ['css' => ['hover' => 'transform: none;']],
    ['css' => ['hover' => 'transform: rotate(1deg); transform: scale(1.1);']],
    ['css' => ['hover_mobil' => 'transform: none;'], 'hover' => ['meritko' => '1.05']],
    ['css' => ['mobil' => 'transform: rotate(0deg);', 'hover' => 'transform: none;'], 'hover' => ['meritko' => '1.05']],
]);
check('4.0.2: save_classes of one state resets the stored states under it (to the base of the class), the stored states stay as they are', [
    Style::mergeStates(['css' => ['hover_mobil' => 'transform: none;']], ['hover' => ['meritko' => '1.05']]),
    Style::mergeStates(['css' => ['hover_mobil' => 'transform: none;']], ['zaklad' => ['posun' => '-50% -50%'], 'hover' => ['posun' => '0 -4px']])['css'],
    Style::mergeStates(['css' => ['hover' => 'transform: rotate(3deg);']], ['zaklad' => ['posun' => '-50% -50%']])['css'],
    Style::mergeStates(['hover_mobil' => ['meritko' => '1.05']], ['css' => ['hover' => 'transform: rotate(3deg);']])['css'],
], [
    ['hover' => ['meritko' => '1.05'], 'css' => ['hover_mobil' => 'scale: none; transform: none;']],
    ['hover_mobil' => 'translate: -50% -50%; transform: none;'],
    ['hover' => 'transform: rotate(3deg);'],
    ['hover_mobil' => 'transform: none;', 'hover' => 'transform: rotate(3deg);'],
]);

$s6010Many = implode(' ', array_map(fn (int $i): string => "--ka-v$i: 0 0 0 {$i}px red;", range(1, 60)));
$s6010Twice = $s6010Convert('.a:hover, .a:focus-visible { ' . $s6010Many . ' } ' . $s6010Phone('.a:hover, .a:focus-visible { filter: none }'));
check('4.0.2: a rule for :hover and :focus-visible is one state – each declaration is stored once and none is reported as left out', [
    $s6010Twice['tridy_styl']['a']['css'] ?? null, $s6010Twice['hlaseni'], $s6010Twice['vynechano'],
    $s6010States('.a:hover { ' . $s6010Many . ' } .a:focus-visible { ' . $s6010Many . ' }')['css']['hover'] ?? null,
    $s6010States('.a:hover { filter: none; float: left; filter: blur(1px); filter: none }')['css']['hover'] ?? null,
], [['hover_mobil' => 'filter: none;', 'hover' => $s6010Many], [], [], $s6010Many, 'float: left; filter: blur(1px); filter: none;']);

$s6010Forced = $s6010Convert('.a:hover { color: red !important; width: auto ! important; background: url(x) !important }');
$s6010Errors = [];
Style::sanitize(['css' => ['hover' => 'color: red !important; float: none', 'mobil' => 'float: none']], 'a', $s6010Errors, true);
check('4.0.2: an !important taken from a state is said, to Claude and in the class editor', [array_map(Translator::message(...), $s6010Forced['hlaseni']), count($s6010Forced['vynechano']), array_map(Translator::message(...), $s6010Errors)], [
    ['Class .a (hover): !important was removed from “color: red” – a state of a class does not override an element\'s own style.',
        'Class .a (hover): !important was removed from “width: auto” – a state of a class does not override an element\'s own style.',
        'Class .a (hover): the declaration “background: url(x) !important” is not allowed – left out.'], 1,
    ['a.css.hover' => '!important was removed – a state of a class does not override an element\'s own style: color: red'],
]);

$s6010Context = new Kaleta\Builder\Context(new Kaleta\Core\App([], new Kaleta\Core\Request([], [], [])));
Build::html(['v' => 1, 'deti' => [
    ['id' => 'open6010', 'typ' => 'text', 'obsah' => ['html' => '<p>x</p>'], 'css' => 'width: calc(1px; float: left;'],
    ['id' => 'safe6010', 'typ' => 'text', 'obsah' => ['html' => '<p>x</p>'], 'css' => 'width: calc(1px + 2px); color: red !important;'],
    ['id' => 'only6010', 'typ' => 'text', 'obsah' => ['html' => '<p>x</p>'], 'css' => 'width: calc(1px;'],
]], $s6010Context);
check('4.0.2: an element\'s own CSS stored before the bracket check is cleaned when the page is drawn, a sound one stays byte for byte', $s6010Context->css,
    "#s-open6010 { float: left; }\n#s-safe6010 { width: calc(1px + 2px); color: red !important; }\n");
