<?php

declare(strict_types=1);

use Kaleta\Mcp\Server;
use Kaleta\Mcp\Tools;
use Kaleta\Mcp\Translator;

/* ---------- 4.2.0: a list or an object where a tool expects a text, a number or yes/no is refused by name, never cast ---------- */

$s420Items = Translator::listAll(Tools::definitions());
$s420Scalar = ['string', 'integer', 'number', 'boolean'];
$s420Missed = [];
$s420Refused = [];
$s420Checked = 0;
foreach ($s420Items as $s420Tool) {
    foreach ((array) $s420Tool['inputSchema']['properties'] as $s420Param => $s420Schema) {
        $s420Types = (array) ($s420Schema['type'] ?? []);
        $s420Error = Server::badType($s420Items, $s420Tool['name'], [$s420Param => ['a' => 'b']]);
        if ($s420Types !== [] && array_diff($s420Types, [...$s420Scalar, 'null']) === []) {
            $s420Checked++;
            if (!str_contains((string) $s420Error, 'The ' . $s420Param . ' parameter')) {
                $s420Missed[] = $s420Tool['name'] . '.' . $s420Param;
            }
        } elseif ($s420Error !== null) {
            $s420Refused[] = $s420Tool['name'] . '.' . $s420Param;
        }
    }
}
check('4.2.0: an object in every scalar parameter of every tool is refused and the parameter is named', [$s420Checked > 300, $s420Missed], [true, []]);
check('4.2.0: a parameter that takes a list or an object is left to its tool', $s420Refused, []);
check('4.2.0: the message says what was expected and what came', Server::badType($s420Items, 'create_page', ['title' => ['A', 'B']]), 'The title parameter must be a string, not a list. Nothing was changed.');
check('4.2.0: the Czech alias of a parameter is checked too, under the name it was sent', Server::badType($s420Items, 'create_page', ['titulek' => ['A']]), 'The titulek parameter must be a string, not a list. Nothing was changed.');
check('4.2.0: the Czech alias of a tool is checked as well', Server::badType(Tools::definitions(), 'vytvor_stranku', ['titulek' => ['x' => 1]]), 'The titulek parameter must be a string, not an object. Nothing was changed.');
check('4.2.0: scalars, null and unknown parameters pass as before',
    Server::badType($s420Items, 'create_news', ['title' => 12, 'publish' => 1, 'intro' => null, 'category' => true, 'made_up' => ['x']]), null);

check('4.2.0: create_news and update_news take the tags as a list too',
    [Server::joinTags('create_news', ['tags' => ['cnc', 'machines', 5]]), Server::joinTags('uprav_novinku', ['stitky' => ['a', 'b']]), Server::joinTags('update_news', ['tags' => []])],
    [['tags' => 'cnc, machines, 5'], ['stitky' => 'a, b'], ['tags' => '']]);
check('4.2.0: a list of objects is no list of tags, and other tools keep their arguments',
    [Server::joinTags('create_news', ['tags' => [['name' => 'x']]]), Server::joinTags('create_page', ['tags' => ['x']])], [['tags' => [['name' => 'x']]], ['tags' => ['x']]]);
