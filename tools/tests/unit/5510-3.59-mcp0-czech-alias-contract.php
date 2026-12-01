<?php

declare(strict_types=1);

use Kaleta\Mcp\Catalog;
use Kaleta\Mcp\Tools;
use Kaleta\Mcp\Translator;

/* ---------- 3.59 MCP-0: the Czech alias contract of the MCP server is recorded (tools/contracts/mcp-aliases.json) ---------- */

require_once dirname(__DIR__, 2) . '/contracts.php';

$mcp0Recorded = json_decode((string) file_get_contents(KALETA_ROOT . '/tools/contracts/mcp-aliases.json'), true);
check('3.59 MCP-0: tools/contracts/mcp-aliases.json is readable JSON', is_array($mcp0Recorded), true);
$mcp0Recorded = is_array($mcp0Recorded) ? $mcp0Recorded + ['tools' => [], 'parameters' => []] : ['tools' => [], 'parameters' => []];
$mcp0Live = kaleta_alias_contract();
check('3.59 MCP-0: the live Translator matches the recorded Czech aliases – nothing removed, retargeted or added unrecorded',
    kaleta_alias_diff($mcp0Recorded, $mcp0Live), ['broken' => [], 'added' => []]);
check('3.59 MCP-0: the record is exactly what kaleta_alias_contract() writes (php tools/contracts.php --update)', $mcp0Recorded === $mcp0Live, true);
check('3.59 MCP-0: aliases are recorded; the read-only tools and one write tool keep their Czech name, target and parameters',
    [count($mcp0Recorded['tools']) > 0, $mcp0Recorded['tools']['seznam_stranek'] ?? null, $mcp0Recorded['tools']['stavba_nacti']['english'] ?? null,
        $mcp0Recorded['tools']['stavba_nacti']['parameters']['id'] ?? null, $mcp0Recorded['tools']['stavba_nacti']['parameters']['part'] ?? null,
        $mcp0Recorded['tools']['uloz_polozku_kolekce']['english'] ?? null],
    [true, ['english' => 'list_pages', 'parameters' => ['search' => 'hledat']], 'get_build', 'id', 'cast', 'save_collection_item']);

// the diff itself: a removed or retargeted alias and a removed or changed pair break the contract, a new one is an addition
$mcp0Base = ['tools' => ['a_cs' => ['english' => 'a_en', 'parameters' => ['x' => 'iks', 'y' => 'y']]], 'parameters' => ['b_en' => ['q' => 'dotaz']]];
$mcp0Variant = function (callable $change) use ($mcp0Base): array {
    $copy = $mcp0Base;
    $change($copy);

    return $copy;
};
check('3.59 MCP-0: kaleta_alias_diff – removals and changes are broken, additions are listed, a tool that gains a Czech name keeps its pairs', [
    kaleta_alias_diff($mcp0Base, $mcp0Base),
    kaleta_alias_diff($mcp0Base, $mcp0Variant(function (array &$c): void { unset($c['tools']['a_cs']); }))['broken'],
    kaleta_alias_diff($mcp0Base, $mcp0Variant(function (array &$c): void { $c['tools']['a_cs']['english'] = 'other'; }))['broken'],
    kaleta_alias_diff($mcp0Base, $mcp0Variant(function (array &$c): void { $c['tools']['a_cs']['parameters']['x'] = 'jine'; }))['broken'],
    kaleta_alias_diff($mcp0Base, $mcp0Variant(function (array &$c): void { unset($c['parameters']['b_en']['q']); }))['broken'],
    kaleta_alias_diff($mcp0Base, $mcp0Variant(function (array &$c): void { $c['tools']['n_cs'] = ['english' => 'n_en', 'parameters' => []]; $c['tools']['a_cs']['parameters']['z'] = 'zet'; })),
    kaleta_alias_diff($mcp0Base, $mcp0Variant(function (array &$c): void { $c['tools']['b_cs'] = ['english' => 'b_en', 'parameters' => ['q' => 'dotaz']]; unset($c['parameters']['b_en']); })),
], [
    ['broken' => [], 'added' => []],
    ['MCP alias a_cs removed'],
    ['MCP alias a_cs no longer means a_en'],
    ['MCP alias a_cs: parameter x is no longer iks'],
    ['MCP b_en: parameter q (dotaz) removed'],
    ['broken' => [], 'added' => ['MCP alias a_cs: parameter z (zet)', 'MCP alias n_cs (n_en)']],
    ['broken' => [], 'added' => ['MCP alias b_cs (b_en)']],
]);

// how a Czech-named call resolves, without a database: the server runs the stored tool when the name is among Tools::names(),
// the access check and the journal see the English name (Catalog::english), tools/list never lists a Czech name
$mcp0Tools = (new ReflectionClass(Tools::class))->newInstanceWithoutConstructor();
$mcp0Names = $mcp0Tools->names();
$mcp0Listed = array_column(Translator::listAll(Tools::definitions()), 'name');
$mcp0Wrong = [];
foreach ($mcp0Recorded['tools'] as $mcp0Czech => $mcp0Alias) {
    if (!in_array($mcp0Czech, $mcp0Names, true) || Catalog::english($mcp0Czech) !== $mcp0Alias['english'] || Translator::czech($mcp0Alias['english']) !== $mcp0Czech
        || in_array($mcp0Czech, $mcp0Listed, true) || !in_array($mcp0Alias['english'], $mcp0Listed, true)) {
        $mcp0Wrong[] = $mcp0Czech;
    }
}
check('3.59 MCP-0: every recorded alias is a callable stored tool, resolves to its English name and stays out of tools/list', $mcp0Wrong, []);

// an English-named call passes the Czech parameter names through to the tool (unknown keys stay; the server still lists
// them as unknown parameters, checked against the English schema), the English ones are mapped
check('3.59 MCP-0: list_pages takes search and hledat; get_build maps part to cast and keeps a Czech cast', [
    Translator::arguments('list_pages', ['search' => 'o nás']), Translator::arguments('list_pages', ['hledat' => 'o nás']),
    Translator::arguments('get_build', ['id' => 3, 'part' => 'header']), Translator::arguments('get_build', ['cast' => 'hlavicka']),
], [['hledat' => 'o nás'], ['hledat' => 'o nás'], ['id' => 3, 'cast' => 'hlavicka'], ['cast' => 'hlavicka']]);

// the error a Czech-named call gets: the access refusal of the server is English for either name (it checks Catalog::english),
// while a tool's own message reaches a Czech-named call as the tool wrote it (Server::call translates it only for an English
// name – a recorded call over HTTP proves the text, see smoke; no source pin here, the ceiling of 3.36 T3 holds)
check('3.59 MCP-0: a read connection is refused uloz_polozku_kolekce as it is save_collection_item; seznam_stranek is allowed',
    [Catalog::allows('read', 'uloz_polozku_kolekce'), Catalog::allows('read', 'save_collection_item'), Catalog::allows('read', 'seznam_stranek'), Catalog::allows('drafts', 'uloz_polozku_kolekce')],
    [false, false, true, true]);
check('3.59 MCP-0: the English text of a builder message a get_build call gets', Translator::message('Prvek „x1“ ve stavbě není. Id najdeš ve stavba_nacti.'),
    'The element “x1” is not in the build. Element ids are in get_build.');
