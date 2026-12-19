<?php

declare(strict_types=1);

use Kaleta\Builder\Build;

/* ---------- 4.1.3: a list in a row of another list, filtered by an empty {{field}} of the row, lists nothing ---------- */
if (($u6841 = unit_people_collection()) === null) {
    return; // no pdo_sqlite
}
['pdo' => $u6841Pdo, 'list' => $u6841List, 'render' => $u6841Render] = $u6841;
$u6841Inner = fn (array $content): array => $u6841List($content + ['prazdne' => ''], [['typ' => 'nadpis', 'obsah' => ['text' => '[in:{{nazev}}]']]]);
$u6841Outer = fn (array $inner): array => $u6841List([], [['typ' => 'nadpis', 'obsah' => ['text' => '[{{nazev}}]']], ['typ' => 'kontejner', 'deti' => [$inner]]]);
$u6841Related = ['filtr_pole' => 'skupina', 'filtr_hodnota' => '{{skupina}}'];
$u6841Expected = ['Anna', 'in:Anna', 'in:Bob', 'Bob', 'in:Anna', 'in:Bob', 'Cyril', 'in:Cyril', 'Dana'];
check('4.1.3: on an ordinary page, an item page and a category page each row lists its own group; Dana has none and lists nobody', [
    $u6841Render($u6841Outer($u6841Inner($u6841Related)), 'page')[0], $u6841Render($u6841Outer($u6841Inner($u6841Related)))[0], $u6841Render($u6841Outer($u6841Inner($u6841Related)), 'category')[0],
], [$u6841Expected, $u6841Expected, $u6841Expected]);
check('4.1.3: the row then shows the text for an empty list, and an unknown field of the row lists nothing either', [
    $u6841Render($u6841Outer($u6841Inner(['prazdne' => 'Nikdo'] + $u6841Related)), 'page')[1], $u6841Render($u6841Outer($u6841Inner(['filtr_hodnota' => '{{neni}}'] + $u6841Related)), 'page')[0],
], [true, ['Anna', 'Bob', 'Cyril', 'Dana']]);
$u6841Count = fn (array $content, string $where = 'page'): int => count($u6841Render($u6841Outer($u6841Inner($content)), $where)[0]); // 4 rows + what they list
check('4.1.3: in a row unchanged – visitor buttons, a plainly empty value, no filter field (Dana lists everyone)', [
    $u6841Count(['filtry' => true] + $u6841Related), $u6841Count(['filtr_hodnota' => ''] + $u6841Related), $u6841Count(['filtr_hodnota' => '{{skupina}}'])], [4 + 2 + 2 + 1 + 4, 20, 20]);
// a component is not a row: a list directly in it, in a component placed in a row, and in a row inside the component stay as they were
$u6841Pdo->exec("INSERT INTO ka_komponenty VALUES (1, 'K', '" . json_encode(Build::sanitize(['deti' => [$u6841Inner($u6841Related)]])[0]) . "', NULL, '[]')");
$u6841Pdo->exec("INSERT INTO ka_komponenty VALUES (2, 'L', '" . json_encode(Build::sanitize(['deti' => [$u6841Outer($u6841Inner($u6841Related))]])[0]) . "', NULL, '[]')");
$u6841Component = fn (int $id): array => ['typ' => 'komponenta', 'obsah' => ['komponenta' => (string) $id]];
check('4.1.3: lists inside components are unchanged', [
    count($u6841Render($u6841Component(1))[0]), count($u6841Render($u6841Outer($u6841Component(1)), 'page')[0]), count($u6841Render($u6841Component(2), 'page')[0])], [4, 20, 4 + 2 + 2 + 1 + 4]);
