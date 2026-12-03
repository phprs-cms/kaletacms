<?php

declare(strict_types=1);

/* ---------- 3.61 TESTS-1: the helpers several smoke sections call live once, in tools/tests/smoke/lib.sh ---------- */

// every column-0 helper and its text with the name replaced by F: one line when it closes there, else up to the next "}"
// at the start of a line (and never past the next helper)
$t361Defs = function (string $text): array {
    $lines = explode("\n", $text);
    $defs = [];
    foreach ($lines as $i => $line) {
        if (preg_match('/^([a-z_][a-z0-9_]*)\(\) *\{/', $line, $m) !== 1) {
            continue;
        }
        $body = [$line];
        for ($j = $i + 1; preg_match('/\}\s*(#.*)?$/', $line) !== 1 && $j < count($lines) && preg_match('/^[a-z_][a-z0-9_]*\(\) *\{/', $lines[$j]) !== 1; $j++) {
            $body[] = $lines[$j];
            if (str_starts_with($lines[$j], '}')) {
                break;
            }
        }
        $defs[] = [$m[1], (string) preg_replace('/^' . preg_quote($m[1], '/') . '\(\)/', 'F()', implode("\n", $body))];
    }

    return $defs;
};
$t361Calls = '/(?:^|[;&|{(`!])[ \t]*(?:(?:then|do|else|elif|if|while|until|!)[ \t]+)*([a-z_][a-z0-9_]*)\b(?!\()/m';
$t361Dir = KALETA_ROOT . '/tools/tests/smoke';
$t361Lib = (string) file_get_contents("$t361Dir/lib.sh");
$t361LibNames = array_column($t361Defs($t361Lib), 0);

$t361Sections = []; // file => [text, [name => its text]]
foreach (glob("$t361Dir/[0-9][0-9][0-9][0-9]-*.sh") ?: [] as $t361File) {
    $t361Text = (string) file_get_contents($t361File);
    $t361Sections[basename($t361File)] = [$t361Text, array_column($t361Defs($t361Text), 1, 0)];
}
$t361Moved = []; // a section's helper that another section calls, or that lib.sh already has
$t361Copies = []; // the same text under several names or in several sections
$t361Bodies = [];
foreach ($t361Sections as $t361File => [, $t361Own]) {
    foreach ($t361Own as $t361Name => $t361Body) {
        $t361Bodies[$t361Body][] = "$t361File:$t361Name";
        if (in_array($t361Name, $t361LibNames, true)) {
            $t361Moved[] = "$t361File:$t361Name (in lib.sh)";
            continue;
        }
        foreach ($t361Sections as $t361Other => [$t361OtherText, $t361OtherOwn]) {
            if ($t361Other !== $t361File && !isset($t361OtherOwn[$t361Name]) && preg_match(str_replace('([a-z_][a-z0-9_]*)', preg_quote($t361Name, '/'), $t361Calls), $t361OtherText) === 1) {
                $t361Moved[] = "$t361File:$t361Name (called by $t361Other)";
                break;
            }
        }
    }
}
foreach ($t361Bodies as $t361Where) {
    if (count($t361Where) > 1) {
        $t361Copies[] = implode(' = ', $t361Where);
    }
}
preg_match_all($t361Calls, $t361Lib, $t361M);
$t361LibUses = [];
foreach (array_unique($t361M[1]) as $t361Name) {
    foreach ($t361Sections as $t361File => [, $t361Own]) {
        if (isset($t361Own[$t361Name])) {
            $t361LibUses[] = "$t361Name ($t361File)";
        }
    }
}
check('3.61 TESTS-1: a helper another smoke section calls is defined once in lib.sh – none in a section, none copied under another name, lib.sh calls no helper of a section', [
    $t361Moved, $t361Copies, $t361LibUses, count($t361LibNames) === count(array_unique($t361LibNames)), count($t361LibNames) > 100], [[], [], [], true, true]);

// tools/smoke-needs.php: a lib.sh helper pulls in no section, but the variables its body reads (and what it calls in lib.sh)
// count as read by the section that calls it
$t361Tmp = sys_get_temp_dir() . '/kaleta-t361-' . bin2hex(random_bytes(4));
mkdir("$t361Tmp/tests/smoke", 0777, true);
file_put_contents("$t361Tmp/test.sh", "WORK=x\n");
file_put_contents("$t361Tmp/tests/smoke/bootstrap.sh", "ROOT=x\n");
file_put_contents("$t361Tmp/tests/smoke/lib.sh", "page_of() { echo \"\$PAGE_A\"; token_of; }\n# token_of: the token of 0200\ntoken_of() { echo \"\$TOKEN_B\"; }\nunused() { echo \"\$LATER\"; }\n");
foreach (['0100-a.sh' => "PAGE_A=1\n", '0200-b.sh' => "TOKEN_B=2\n", '0300-c.sh' => "LATER=3\n", '0400-d.sh' => "expect x \"\$(page_of)\" y\n"] as $t361Name => $t361Body) {
    file_put_contents("$t361Tmp/tests/smoke/$t361Name", $t361Body);
}
$t361Needs = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(KALETA_ROOT . '/tools/smoke-needs.php') . ' ' . escapeshellarg("$t361Tmp/tests/smoke") . ' ' . escapeshellarg("$t361Tmp/tests/smoke/0400-d.sh"));
array_map('unlink', glob("$t361Tmp/tests/smoke/*") ?: []);
unlink("$t361Tmp/test.sh");
rmdir("$t361Tmp/tests/smoke");
rmdir("$t361Tmp/tests");
rmdir($t361Tmp);
check('3.61 TESTS-1: smoke-needs reads the variables of the lib.sh helpers a section calls, through helper calls, and only of those', $t361Needs, "0100-a.sh PAGE_A\n0200-b.sh TOKEN_B\n");
