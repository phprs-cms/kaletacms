<?php

declare(strict_types=1);

use Kaleta\Builder\Build;
use Kaleta\Builder\Elements\CollectionList;
use Kaleta\Builder\Library;
use Kaleta\Core\MediaStaging;

/* ---------- 4.0.14 (Lane M): the classes a Collection list names in its content count for the draft look and staged media ---------- */
// A class named only in a published list's group or value classes changes what the site shows: a new one from a drafts-only
// connection waits in the draft look, and its staged background goes public with the build (MediaStaging::buildClasses).
$m6740List = ['id' => 'l1', 'typ' => 'kolekce', 'obsah' => [
    'kolekce' => '1',
    'skupina_trida' => 'karta fk-okres',
    'skupina_trida_nadpisu' => 'a b c d',
    'skupina_trida_stitku' => 'ka-reserved Bad ok-1',
    'tridy_hodnot' => "Praha = mesto\nx=y=fk-z\n= bad\nka-x line = ka-x\nno equals sign\n\n",
]];
$m6740Build = json_encode(['v' => 1, 'deti' => [
    ['id' => 's1', 'typ' => 'sekce', 'tridy' => ['hero'], 'deti' => [$m6740List]],
    // another element with the same keys names no classes
    ['id' => 't1', 'typ' => 'text', 'obsah' => ['skupina_trida' => 'nope', 'tridy_hodnot' => 'A = nope2']],
]]);
$m6740Classes = MediaStaging::buildClasses((string) $m6740Build);
sort($m6740Classes);
check('4.0.14 MediaStaging::buildClasses – a Collection list\'s group classes (three per field, user classes only) and value classes (after the last "="), nested; other elements none',
    $m6740Classes, ['a', 'b', 'c', 'fk-okres', 'fk-z', 'hero', 'karta', 'mesto', 'ok-1']);

check('4.0.14 MediaStaging mirrors the Collection list element and the build class pattern',
    [MediaStaging::LIST_CLASS_FIELDS === CollectionList::GROUP_CLASS_FIELDS, MediaStaging::CLASS_PATTERN === Build::CLASS_PATTERN, MediaStaging::LIST_VALUE_MAX === CollectionList::MAX_CLASS_VALUES, MediaStaging::LIST_GROUP_MAX],
    [true, true, true, 3]);

// parity with Build::usedClasses – the builder's own reading – on every library section, the fixture and raw unsanitized lines
$m6740Differ = [];
$m6740Cases = [];
foreach (array_keys((new ReflectionMethod(Library::class, 'sections'))->invoke(null)) as $m6740Key) {
    $m6740Cases['section ' . $m6740Key] = (string) json_encode(Build::sanitize(['v' => 1, 'deti' => [Library::section($m6740Key, 'cs')['prvek']]])[0]);
}
$m6740Cases['fixture sanitized'] = (string) json_encode(Build::sanitize(json_decode((string) $m6740Build, true))[0]);
$m6740Cases['fixture raw'] = (string) $m6740Build;
$m6740Lines = [];
for ($m6740I = 1; $m6740I <= 21; $m6740I++) {
    $m6740Lines[] = 'V' . $m6740I . ' = c' . $m6740I;
}
array_splice($m6740Lines, 4, 0, ['V3 = again']); // a repeated value before the limit replaces the class
$m6740Cases['21 lines raw'] = (string) json_encode(['v' => 1, 'deti' => [['typ' => 'kolekce', 'obsah' => ['tridy_hodnot' => implode("\r\n", $m6740Lines)]]]]);
foreach ($m6740Cases as $m6740Name => $m6740Json) {
    $m6740A = MediaStaging::buildClasses($m6740Json);
    $m6740B = Build::usedClasses($m6740Json);
    sort($m6740A);
    sort($m6740B);
    if ($m6740A !== $m6740B) {
        $m6740Differ[$m6740Name] = [$m6740A, $m6740B];
    }
}
check('4.0.14 MediaStaging::buildClasses reads a build as Build::usedClasses does (every library section, the fixture raw and sanitized, 21 value lines)', $m6740Differ, []);
$m6740Raw = MediaStaging::buildClasses($m6740Cases['21 lines raw']);
check('4.0.14 MediaStaging::buildClasses – twenty value lines kept, the 21st left out, a repeated value takes the later class',
    [count($m6740Raw), in_array('c21', $m6740Raw, true), in_array('c3', $m6740Raw, true), in_array('again', $m6740Raw, true)], [20, false, false, true]);
// classInPublishedBuild (the LIKE no longer needs the name quoted alone) is covered by smoke 0530.
