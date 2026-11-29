<?php

declare(strict_types=1);

/* ---------- 3.56 (step 0): every library section passes the build sanitizer unchanged ---------- */
// The render comparison (tools/render-golden.php) is a release gate; this is the lasting part of it in the suite: a section the
// sanitizer would still change, refuse or (from C1) report as dropped means the library and the sanitizer disagree.
$s5222Changed = [];
$s5222Errors = [];
$s5222Dropped = [];
foreach (array_keys((new ReflectionMethod(Kaleta\Builder\Library::class, 'sections'))->invoke(null)) as $s5222Key) {
    $s5222Build = ['v' => 1, 'deti' => [Kaleta\Builder\Library::section($s5222Key, 'cs')['prvek']]];
    $s5222Result = Kaleta\Builder\Build::sanitize($s5222Build);
    if ($s5222Result[0] != $s5222Build) {
        $s5222Changed[] = $s5222Key;
    }
    if ($s5222Result[1] !== []) {
        $s5222Errors[$s5222Key] = $s5222Result[1];
    }
    if (($s5222Result[2] ?? []) !== []) {
        $s5222Dropped[$s5222Key] = $s5222Result[2];
    }
}
check('3.56: every library section is unchanged by a second Build::sanitize', $s5222Changed, []);
check('3.56: no library section gets an error from Build::sanitize', $s5222Errors, []);
check('3.56: no library section has anything dropped by Build::sanitize', $s5222Dropped, []);
