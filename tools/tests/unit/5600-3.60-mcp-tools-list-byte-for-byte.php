<?php

declare(strict_types=1);

use Kaleta\Mcp\Catalog;
use Kaleta\Mcp\Discovery;
use Kaleta\Mcp\Server;
use Kaleta\Mcp\Tools;
use Kaleta\Mcp\Translator;

/* ---------- 3.60 MCP-2/3/4/6: tools/list and find_tools, built by the server code without a database, match the record byte for byte ---------- */

// The record in tools/contracts/mcp-record/ is what a running site sent over HTTP (tools/mcp-record.php, smoke 4360). The
// same answers come from the server's own static code: Translator::listAll over Tools::definitions() (every feature on, no
// add-on), Server::listed, Catalog::allows, Discovery::essentials and Discovery::find – so the slimming of Translator and
// Tools is proven here on every unit run, names, order, input schemas and descriptions included.

/** @return list<array<string, mixed>> the tools/list items of an "all" connection with this access, without the given features */
function mcp360Available(string $access, array $off = []): array
{
    $definitions = array_values(array_filter(Tools::definitions(), fn (array $d): bool => !in_array(Catalog::extension($d['name']), $off, true)));

    return array_values(array_filter(array_map(Server::listed(...), Translator::listAll($definitions)), fn (array $t): bool => Catalog::allows($access, $t['name'])));
}

/** The JSON-RPC answer as the server sends it (Core\Response encodes with JSON_UNESCAPED_UNICODE). */
function mcp360Answer(array $result): string
{
    return (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => $result], JSON_UNESCAPED_UNICODE);
}

$mcp360Dir = KALETA_ROOT . '/tools/contracts/mcp-record';
$mcp360Built = [];
foreach (Catalog::TOOL_SETS as $mcp360Set) {
    foreach (['full', 'drafts', 'read'] as $mcp360Access) {
        $mcp360List = Catalog::listOf($mcp360Set);
        $mcp360Available = mcp360Available($mcp360Access);
        $mcp360Built["tools-list-$mcp360Set-$mcp360Access.json"] = mcp360Answer(['tools' => $mcp360List !== null ? Discovery::essentials($mcp360Available, $mcp360Access, $mcp360List) : $mcp360Available]);
    }
}
$mcp360Built['tools-list-all-full-customers-off.json'] = mcp360Answer(['tools' => mcp360Available('full', ['customers', 'pipeline'])]);
$mcp360Built['tools-list-all-full-pipeline-off.json'] = mcp360Answer(['tools' => mcp360Available('full', ['pipeline'])]);
$mcp360Essentials = mcp360Available('full');
$mcp360EssentialList = (array) Catalog::listOf('essentials');
foreach (['find-tools-index.json' => [], 'find-tools-names.json' => ['names' => ['list_news', 'create_news', 'save_redirect', 'list_bookings', 'save_quote', 'list_internal_files', 'fleet_inventory', 'delete_media']]] as $mcp360File => $mcp360Arguments) {
    $mcp360Found = Discovery::find($mcp360Essentials, $mcp360EssentialList, $mcp360Arguments, Discovery::runners($mcp360Essentials, 'full', $mcp360EssentialList));
    $mcp360Built[$mcp360File] = mcp360Answer(['content' => [['type' => 'text', 'text' => json_encode($mcp360Found, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]);
}
ksort($mcp360Built);
$mcp360Recorded = [];
foreach (glob($mcp360Dir . '/*.json') ?: [] as $mcp360Path) {
    $mcp360Recorded[basename($mcp360Path)] = (string) file_get_contents($mcp360Path);
}
ksort($mcp360Recorded);
check('3.60: every answer of tools/contracts/mcp-record is rebuilt (19 files: 5 tool sets × 3 accesses, two feature states, two find_tools calls)',
    [count($mcp360Built), array_keys($mcp360Built) === array_keys($mcp360Recorded)], [19, true]);
check('3.60 MCP-2/3/4/6: tools/list and find_tools from the server code are byte for byte the record (names, order, input schemas, descriptions)',
    array_keys(array_filter($mcp360Built, fn (string $answer, string $file): bool => ($mcp360Recorded[$file] ?? null) !== $answer, ARRAY_FILTER_USE_BOTH)), []);

// MCP-2: Tools::ORDER is the published order – the stored names in the order of the English tools/list of an "all" connection
$mcp360Order = (new ReflectionClassConstant(Tools::class, 'ORDER'))->getValue();
$mcp360Published = array_column(json_decode($mcp360Recorded['tools-list-all-full.json'] ?? '{}', true)['result']['tools'] ?? [], 'name');
check('3.60 MCP-2: Tools::ORDER is the published tools/list order (stored names, every tool on)',
    array_map(fn (string $stored): string => Catalog::english($stored) ?? $stored, $mcp360Order), $mcp360Published);

// MCP-2: no boilerplate row – a tool whose English and Czech names are the same and has no parameter map has no row; the
// fallback of czech() answers the name itself for every English tool, and null for an unknown name
$mcp360Rows = (new ReflectionClassConstant(Translator::class, 'TOOLS'))->getValue();
check('3.60 MCP-2: Translator::TOOLS has no row that maps a name to itself without parameters; czech() falls back to the name; names() lists every tool',
    [array_keys(array_filter($mcp360Rows, fn (array $row, string $en): bool => $row[0] === $en && $row[2] === [], ARRAY_FILTER_USE_BOTH)),
        Translator::czech('list_pages'), Translator::czech('send_quote'), Translator::czech('save_section'), Translator::czech('seznam_stranek'), Translator::czech('no_such_tool'),
        count(Translator::names()), Translator::names() === $mcp360Published],
    [[], 'seznam_stranek', 'send_quote', 'save_section', null, null, count(Catalog::TOOLS), true]);

// MCP-3: the Czech descriptions of tools and parameters that never reached a client are gone from the definitions
$mcp360Dead = [];
foreach (Tools::definitions() as $mcp360Definition) {
    $mcp360English = Catalog::english($mcp360Definition['name']) ?? $mcp360Definition['name'];
    if (!isset($mcp360Rows[$mcp360English])) {
        continue; // English only: the definition is sent as it is
    }
    if ($mcp360Rows[$mcp360English][1] !== '' && $mcp360Definition['description'] !== '') {
        $mcp360Dead[] = $mcp360Definition['name'];
    }
    foreach ((array) $mcp360Definition['inputSchema']['properties'] as $mcp360Param => $mcp360Schema) {
        if (isset($mcp360Schema['description'])) {
            $mcp360Dead[] = $mcp360Definition['name'] . '.' . $mcp360Param;
        }
    }
}
check('3.60 MCP-3: no Czech tool or parameter description that Translator replaces is left in the definitions', $mcp360Dead, []);

// MCP-4: the settings keys are the same in both languages – the self-mapping table and its function are gone
check('3.60 MCP-4: Translator has no SETTINGS table and no settingsKeys()', [(new ReflectionClass(Translator::class))->hasConstant('SETTINGS'), method_exists(Translator::class, 'settingsKeys')], [false, false]);
check('3.60 MCP-4: update_settings passes settings keys through, site_name_de included; the result keeps its keys and values',
    [Translator::arguments('update_settings', ['settings' => ['site_name' => 'A', 'site_name_de' => 'B', 'dark_mode' => 'dark']]),
        Translator::result('update_settings', ['nastaveni' => ['site_name' => 'A', 'titulek' => 'x', 'stav' => 'koncept']])],
    [['nastaveni' => ['site_name' => 'A', 'site_name_de' => 'B', 'dark_mode' => 'dark']], ['settings' => ['site_name' => 'A', 'titulek' => 'x', 'stav' => 'koncept']]]);
