<?php

declare(strict_types=1);

use Kaleta\Mcp\Catalog as C5140Catalog;
use Kaleta\Mcp\Translator as C5140Translator;

/* ---------- 3.55 MCP: waiting for the customer – list_enquiries status=waiting, update_enquiry waiting, the shape of tools/list ---------- */
// fixtures (fixtures.php, 3.59): what this file once took from an earlier one
$parity = unit_admin_parity();

$c5140Tools = array_column(array_map(Kaleta\Mcp\Server::listed(...), C5140Translator::listAll(Kaleta\Mcp\Tools::definitions())), null, 'name');
$c5140Update = $c5140Tools['update_enquiry']['inputSchema'] ?? [];
$c5140List = $c5140Tools['list_enquiries']['inputSchema'] ?? [];
check('3.55 MCP: update_enquiry has an optional boolean waiting; id stays the only required parameter', [
    $c5140Update['properties']['waiting']['type'] ?? null, $c5140Update['required'] ?? null], ['boolean', ['id']]);
check('3.55 MCP: the English status of list_enquiries offers waiting next to the three states (one value, no new parameter)', [
    $c5140List['properties']['status']['description'] ?? null, array_keys($c5140List['properties'] ?? [])],
    ['new | read | resolved | waiting | all (default)', ['status', 'search', 'limit', 'category']]);
check('3.55 MCP: status=waiting reaches the tool as the Czech alias ceka, the other values as before', [
    C5140Translator::arguments('list_enquiries', ['status' => 'waiting'])['stav'] ?? null, C5140Translator::arguments('list_enquiries', ['status' => 'read'])['stav'] ?? null,
    C5140Translator::arguments('list_enquiries', ['stav' => 'ceka'])['stav'] ?? null], ['ceka', 'prectene', 'ceka']);
check('3.55 MCP: update_enquiry stays idempotent and site-neutral, list_enquiries is in the work and essentials sets, update_enquiry in work', [
    in_array('update_enquiry', C5140Catalog::IDEMPOTENT, true), in_array('update_enquiry', C5140Catalog::SITE_NEUTRAL, true),
    in_array('list_enquiries', C5140Catalog::listOf('work') ?? [], true), in_array('list_enquiries', C5140Catalog::listOf('essentials') ?? [], true),
    in_array('update_enquiry', C5140Catalog::listOf('work') ?? [], true)], [true, true, true, true, true]);
check('3.55 MCP: the admin action Wait for the customer / Customer answered has its MCP twin in the parity map', $parity['enquiries']['waiting'] ?? null, 'update_enquiry');
check('3.55 MCP: the prompt office_day asks to mark an enquiry that waits for the customer with update_enquiry waiting', str_contains(
    (string) preg_replace('/\s+/', ' ', Kaleta\Mcp\Prompts::get('office_day', [])['messages'][0]['content']['text']), 'marked too (`update_enquiry` waiting)'), true);
