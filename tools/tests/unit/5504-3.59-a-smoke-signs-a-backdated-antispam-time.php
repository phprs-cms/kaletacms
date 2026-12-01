<?php

declare(strict_types=1);

/*
 * 3.59 (TESTS-11): the smoke sections no longer wait out Antispam::MIN_SECONDS with `sleep 4` (24 times) or `sleep 5` (the newsletter form in 0380), about 100 s a run.
 * as_backdate (tools/tests/smoke/0150) signs the form's time a minute in the past with the site's secret key – the HMAC of
 * Core\Antispam::fields – after checking that the page's own signature belongs to the purpose. Nothing in the product
 * changed; here the helper's PHP is run against a signature Antispam made and the result goes through Antispam::reason.
 */

$r359Smoke = smoke_test_source();
$r359Code = (string) preg_replace('/^\s*#.*$/m', '', $r359Smoke); // comments may still name the old wait
check('3.59 TESTS-11: no smoke section waits out the antispam time with sleep 4 or 5 any more', preg_match_all('/(?:^|[;&|{(]|then|do)[ \t]*sleep [45]\b/m', $r359Code), 0);
check('3.59 TESTS-11: as_backdate is defined once and re-signs the 25 former waits', [
    preg_match_all('/^as_backdate\(\) \{/m', $r359Smoke), preg_match_all('/(?:^|[;&|{(]|then|do)[ \t]*as_backdate [^\n(]/m', $r359Code) >= 25], [1, true]);

preg_match('/^as_backdate\(\) \{\n(.*?)\n\}\n/ms', (string) file_get_contents((glob(KALETA_ROOT . '/tools/tests/smoke/0150-*.sh') ?: [''])[0]), $r359Helper);
preg_match("/php -r '(.*?)' -- /s", $r359Helper[1] ?? '', $r359HelperPhp);
$r359Key = bin2hex(random_bytes(32));
$r359Settings = new Kaleta\Core\Settings(new Kaleta\Core\Db('mysql:host=127.0.0.1;port=1;dbname=none', 'none', ''));
(new ReflectionProperty(Kaleta\Core\Settings::class, 'values'))->setValue($r359Settings, ['secret_key' => $r359Key]);
$r359Antispam = new Kaleta\Core\Antispam($r359Settings->db(), $r359Settings);
$r359Purpose = 'formular|stranka:7|ab12cd3';
preg_match('/name="as_cas" value="(\d+)".*name="as_podpis" value="([0-9a-f]{64})"/', $r359Antispam->fields($r359Purpose), $r359Page);
$r359Helped = function (string $purpose) use ($r359HelperPhp, $r359Page, $r359Key): array {
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($r359HelperPhp[1] ?? 'exit(9);') . ' -- '
        . implode(' ', array_map('escapeshellarg', [$purpose, $r359Page[1] ?? '', $r359Page[2] ?? '', $r359Key])), $output, $status);

    return [$status, explode(' ', trim(implode("\n", $output)))];
};
[$r359Status, $r359Out] = $r359Helped($r359Purpose);
$r359Request = fn (array $post): Kaleta\Core\Request => new Kaleta\Core\Request([], $post + ['web_adresa' => ''], []);
check('3.59 TESTS-11: a page signature used at once is "too fast" – the reason the smoke used to sleep', $r359Antispam->reason($r359Request(['as_cas' => $r359Page[1] ?? '', 'as_podpis' => $r359Page[2] ?? '']), $r359Purpose), 'rychle');
check('3.59 TESTS-11: as_backdate\'s re-signed time passes Antispam::reason (signed for the same purpose, a minute old)', [
    $r359Status, count($r359Out), $r359Antispam->reason($r359Request(['as_cas' => $r359Out[0] ?? '', 'as_podpis' => $r359Out[1] ?? '']), $r359Purpose),
    time() - (int) ($r359Out[0] ?? 0) >= Kaleta\Core\Antispam::MIN_SECONDS,
    $r359Antispam->reason($r359Request(['as_cas' => $r359Out[0] ?? '', 'as_podpis' => $r359Out[1] ?? '']), 'formular|stranka:7|other12'),
], [0, 2, null, true, 'podpis']);
check('3.59 TESTS-11: as_backdate refuses a purpose the page was not signed for (exit 1, nothing printed)', $r359Helped('oznameni'), [1, ['']]);
