<?php

declare(strict_types=1);

/* ---------- 4.1.2 (N172): where every Form takes job applications (a jobs item template, a component placed there) the locks see every Form ---------- */
use Kaleta\Builder\ApplicationForms as F6761;
use Kaleta\Builder\Build as B6761;

$f6761 = fn (string $id, array $content = []): array => ['id' => $id, 'typ' => 'formular', 'obsah' => ['nazev' => 'Apply', 'pole' => [['typ' => 'soubor', 'popisek' => 'CV']]] + $content];
$b6761 = fn (array ...$children): array => ['v' => 1, 'deti' => $children];
$to6761 = fn (array $build): array => array_map(fn (array $p): string => ($p['obsah']['prijemce'] ?? '') . '|' . ($p['obsah']['skryta_kopie'] ?? ''), $build['deti']);
$previous6761 = $b6761($f6761('frm761', ['prijemce' => 'hr@example.com']));
$input6761 = $b6761($f6761('frm761', ['prijemce' => 'someone@example.org', 'skryta_kopie' => 'copy@example.org']), $f6761('frm762', ['prijemce' => 'someone@example.org']));
$sanitized6761 = [];
foreach ([[false, true], [true, true], [null, true], [false, false]] as [$allowed6761, $every6761]) {
    B6761::$purposeAllowed = $allowed6761;
    [$build6761, $errors6761] = B6761::sanitize($input6761, false, $previous6761, $every6761);
    $sanitized6761[] = [...$to6761($build6761), count(array_filter(array_keys($errors6761), fn (string $k): bool => str_ends_with($k, '.prijemce') || str_ends_with($k, '.skryta_kopie')))];
}
B6761::$purposeAllowed = false;
[$first6761] = B6761::sanitize($input6761, false, null, true);
B6761::$purposeAllowed = null;
check('4.1.2 N172: sanitize – without Applications the recipients of a form without the Purpose stay and a new form gets none, where every Form takes applications; with the section, for an import and elsewhere nothing is locked', $sanitized6761, [
    ['hr@example.com|', '|', 3], ['someone@example.org|copy@example.org', 'someone@example.org|', 0], ['someone@example.org|copy@example.org', 'someone@example.org|', 0],
    ['someone@example.org|copy@example.org', 'someone@example.org|', 0]]);
check('4.1.2 N172: sanitize – nor do the forms of a first draft bring recipients there', $to6761($first6761), ['|', '|']);

$place6761 = fn (string $id, int $component): array => ['id' => $id, 'typ' => 'komponenta', 'obsah' => ['komponenta' => (string) $component]];
$read6761 = fn (array $build): ?string => F6761::asApplicationForms(B6761::toJson($build), [7, 8]); // the components 7 and 8 hold a Form, 9 none
$published6761 = $b6761($f6761('frm761', ['prijemce' => 'hr@example.com']), ['id' => 'sec761', 'typ' => 'sekce', 'deti' => [$place6761('kmp761', 7)]], $place6761('kmp769', 9));
$with6761 = fn (array $form, array $component): array => $b6761($form, ['id' => 'sec761', 'typ' => 'sekce', 'deti' => [$component]]);
$form6761 = $f6761('frm761', ['prijemce' => 'hr@example.com']);
$result6761 = fn (array $new): array => [F6761::droppedApplicationForms($read6761($published6761), $read6761($new)), F6761::changedApplicationRecipients($read6761($published6761), $read6761($new), true),
    F6761::shadowedApplicationForms($read6761($published6761), $read6761($new), [])];
check('4.1.2 N172: the locks on a build read by asApplicationForms – unchanged (and a component without a form gone), the form removed, its recipients changed, the component with a form removed or swapped, a new form with and without recipients, the form hidden', [
    $result6761($with6761($form6761, $place6761('kmp761', 7))), $result6761($b6761($place6761('kmp761', 7))),
    $result6761($with6761($f6761('frm761', ['prijemce' => 'x@example.org']), $place6761('kmp761', 7))), $result6761($b6761($form6761)), $result6761($with6761($form6761, $place6761('kmp761', 8))),
    $result6761($b6761(...$published6761['deti'], ...[$f6761('frm765', ['prijemce' => 'x@example.org'])])), $result6761($b6761(...$published6761['deti'], ...[$f6761('frm765')])),
    $result6761($with6761($form6761 + ['styl' => ['mobil' => ['zobrazeni' => 'none']]], $place6761('kmp761', 7)))],
    [[[], [], []], [['frm761'], [], []], [[], ['frm761'], []], [['kmp761'], [], []], [[], ['kmp761'], []], [[], ['frm765'], []], [[], [], []], [[], [], ['frm761']]]);
check('4.1.2 N172: elsewhere the same builds lock nothing, and a build that does not decode stays as it was', [
    F6761::droppedApplicationForms(B6761::toJson($published6761), null), F6761::asApplicationForms(null), F6761::asApplicationForms('broken')], [[], null, 'broken']);
