<?php

declare(strict_types=1);

// 4.2.0: Czech keys that reached English MCP results have their English name beside them (nothing is renamed: output only gains
// keys), and a parameter that was applied under its old Czech name is not reported as unknown.
use Kaleta\Mcp\Server;
use Kaleta\Mcp\Translator;

$t7276Rows = [['popis' => 'Text on background', 'pomer' => 17.8, 'ok' => true, 'min' => 4.5]];
$t7276Row = ['popis' => 'Text on background', 'pomer' => 17.8, 'ok' => true, 'min' => 4.5, 'label' => 'Text on background', 'ratio' => 17.8];
check('4.2.0 MCP: save_classes and preview_link carry note beside pozn', Translator::result('save_classes', ['ulozeno' => ['a'], 'pozn' => 'In the draft look.']),
    ['saved' => ['a'], 'pozn' => 'In the draft look.', 'note' => 'In the draft look.']);
check('4.2.0 MCP: a note the tool wrote itself stays', Translator::result('preview_link', ['note' => 'own', 'pozn' => 'x']), ['note' => 'own', 'pozn' => 'x']);
check('4.2.0 MCP: collection fields carry options beside moznosti', Translator::result('create_collection', ['pole' => [['klic' => 'wood', 'typ' => 'volba', 'moznosti' => ['Oak', 'Ash']]]]),
    ['fields' => [['key' => 'wood', 'type' => 'choice', 'moznosti' => ['Oak', 'Ash'], 'options' => ['Oak', 'Ash']]]]);
check('4.2.0 MCP: menu items on the site carry news beside novinky, also in a submenu', Translator::result('get_menu', ['umisteni' => 'hlavni', 'polozky' => [], 'na_webu' => [['text' => 'More', 'novinky' => false, 'deti' => [['text' => 'News', 'novinky' => true]]]]])['on_site'],
    [['text' => 'More', 'novinky' => false, 'news' => false, 'children' => [['text' => 'News', 'novinky' => true, 'news' => true]]]]);
check('4.2.0 MCP: the readability rows carry label and ratio, light and dark', Translator::result('update_design_system', ['citelnost' => $t7276Rows, 'citelnost_tmave' => $t7276Rows]),
    ['readability' => [$t7276Row], 'readability_dark' => [$t7276Row]]);
check('4.2.0 MCP: the values of an item and the design system stay as they are stored', Translator::result('list_collection_items', ['polozky' => [['data' => ['moznosti' => 'a', 'pozn' => 'b']]]]),
    ['items' => [['values' => ['moznosti' => 'a', 'pozn' => 'b']]]]);

$t7276List = [['name' => 'create_news', 'inputSchema' => ['properties' => ['title' => ['type' => 'string'], 'content' => ['type' => 'string']]]]];
check('4.2.0 MCP: an applied Czech parameter name is not unknown, a typo still is', Server::unknownParams($t7276List, 'create_news', ['title' => 'a', 'text' => 'b', 'titulek' => 'c', 'contnet' => 'd']), ['contnet']);
