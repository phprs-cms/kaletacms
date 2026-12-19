<?php

declare(strict_types=1);

use Kaleta\Builder\Build;

/* ---------- 4.1.3: an element lost to a database error keeps the page out of the cache; a broken element does not ---------- */
if (($u6842 = unit_people_collection()) === null) {
    return; // no pdo_sqlite
}
$u6842['pdo']->exec('DROP TABLE ka_komponenty');
$u6842Log = (string) tempnam(sys_get_temp_dir(), 'kaleta-6842-');
$u6842Path = Kaleta\Core\ErrorLog::$path;
Kaleta\Core\ErrorLog::$path = $u6842Log;
$u6842Render = function (array $build) use ($u6842): array {
    $app = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
    (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($app, $u6842['db']);
    $k = new Kaleta\Builder\Context($app);

    return [Build::html(['deti' => [...$build, ['id' => 'ok', 'typ' => 'nadpis', 'znacka' => 'h2', 'obsah' => ['text' => 'Rest']]]], $k), $k->withoutCache];
};
$u6842Component = ['id' => 'cmp', 'typ' => 'komponenta', 'znacka' => 'div', 'obsah' => ['komponenta' => '1']];
check('4.1.3: the rest of the page shows; only a failed query (also deeper in the page) makes it uncacheable', [
    $u6842Render([$u6842Component]), $u6842Render([['id' => 'box', 'typ' => 'kontejner', 'znacka' => 'div', 'obsah' => [], 'deti' => [$u6842Component]]])[1],
    $u6842Render([['id' => 'bad', 'typ' => 'seznam', 'znacka' => 'ul', 'obsah' => ['polozky' => ['broken']]]]),
], [['<h2>Rest</h2>', true], true, ['<h2>Rest</h2>', false]]);
$u6842Lines = file($u6842Log) ?: [];
Kaleta\Core\ErrorLog::$path = $u6842Path;
unlink($u6842Log);
check('4.1.3: each failure is one entry of the error log with the element, the error and the request', [count($u6842Lines),
    preg_match('/^\[[^\]]+\] Builder: element cmp – PDOException: .* · cli · Kaleta /', $u6842Lines[0] ?? ''), preg_match('/Builder: element bad – TypeError: /', $u6842Lines[2] ?? '')], [3, 1, 1]);
