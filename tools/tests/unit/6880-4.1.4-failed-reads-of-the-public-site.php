<?php

declare(strict_types=1);

use Kaleta\Core\App;
use Kaleta\Core\Booking;
use Kaleta\Core\Db;
use Kaleta\Core\ErrorLog;
use Kaleta\Core\Facts;
use Kaleta\Core\Hours;
use Kaleta\Core\PageCache;
use Kaleta\Core\Routes;
use Kaleta\Core\Slug;

/* ---------- 4.1.4: a failed read of the public site is logged once and the page is not kept; what decides something throws ---------- */
if (!extension_loaded('pdo_sqlite')) {
    return;
}
$u6880Db = new Db('sqlite::memory:', '', '');
// a database without any table: SQLite's "no such table" is not the MySQL code of Db::tableMissing, so it stands for any failure
(new ReflectionProperty($u6880Db, 'pdo'))->setValue($u6880Db, new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]));
$u6880App = new App([], new Kaleta\Core\Request([], [], []));
(new ReflectionProperty(App::class, 'db'))->setValue($u6880App, $u6880Db);
(new ReflectionProperty(App::class, 'settings'))->setValue($u6880App, unit_settings_over_defaults(['company_hours' => 'Mo-Su 0:00-24:00', 'site_name' => 'Site 6880']));
$u6880Kept = [];
foreach ([[Routes::class, ['news', 'previous', 'taken']], [Slug::class, ['perLanguage']], [PageCache::class, ['incomplete']], [Facts::class, ['cache', 'counts']], [Hours::class, ['read']]] as [$u6880Class, $u6880Names]) {
    foreach ($u6880Names as $u6880Name) {
        $u6880Property = new ReflectionProperty($u6880Class, $u6880Name);
        $u6880Kept[] = [$u6880Property, $u6880Property->getValue()];
        $u6880Property->setValue(null, str_ends_with((string) $u6880Property->getType(), 'array') && !$u6880Property->getType()->allowsNull() ? [] : null);
    }
}
$u6880Path = ErrorLog::$path;
$u6880Log = (string) tempnam(sys_get_temp_dir(), 'kaleta-6880-');
ErrorLog::$path = $u6880Log;
$u6880Incomplete = new ReflectionProperty(PageCache::class, 'incomplete');
/** what a read gives, whether the page stays out of the cache and the lines of the log */
$u6880Read = function (callable $read) use ($u6880Log, $u6880Incomplete): array {
    file_put_contents($u6880Log, '');
    $u6880Incomplete->setValue(null, []);
    try {
        $value = $read();
    } catch (PDOException) {
        $value = 'thrown';
    }

    return [$value, PageCache::isIncomplete(), count(file($u6880Log) ?: [])];
};
check('4.1.4: the hours of a page say nothing rather than "open now" when the exceptions cannot be read – one line of the log for all places of the page', [
    $u6880Read(fn (): array => [Hours::statusText($u6880App), Hours::todayText($u6880App), Hours::noticeBar($u6880App), Hours::exceptionsForPage($u6880Db)]),
    $u6880Read(fn (): string => Kaleta\Front\NextSteps::text($u6880App, ['odpovime_do' => 8]))], [[['', '', '', null], true, 1], ['', true, 1]]);
check('4.1.4: free times, Google, the administration and Claude get the error, never "no exceptions", "no services" or "no facts"', [
    $u6880Read(fn (): array => Hours::exceptions($u6880Db)), $u6880Read(fn (): array => Hours::proposed($u6880Db)), $u6880Read(fn (): ?array => Hours::find($u6880Db, 1)),
    $u6880Read(fn (): array => Booking::services($u6880Db)), $u6880Read(fn (): array => Booking::staff($u6880Db)), $u6880Read(fn (): array => Facts::all($u6880App))],
    array_fill(0, 6, ['thrown', false, 0]));
check('4.1.4: a text with a fact keeps the built-in ones and shows nothing in place of the others; so does a count', [
    $u6880Read(fn (): string => Facts::fill('<p>{{fact.site_name}}: {{fact.projects}}/{{fact.projects}} {{count:news}}</p>', $u6880App))],
    [['<p>Site 6880: / </p>', true, 2]]);
check('4.1.4: the news address and the address mode fall back for this request only – logged, the page is not kept', [
    $u6880Read(fn (): string => Routes::newsSlug($u6880Db)), $u6880Read(fn (): bool => Slug::perLanguage($u6880Db))], [['', true, 1], [false, true, 1]]);
(new ReflectionProperty(Routes::class, 'previous'))->setValue(null, ['stories']);
check('4.1.4: an earlier news address is not redirected for good when the site cannot tell whether a page took it',
    $u6880Read(fn (): array => Routes::internalPath('/stories', '', $u6880Db)), [['/stories', '/stories'], true, 1]);
$u6880Missing = new PDOException('SQLSTATE[42S02]: test');
$u6880Missing->errorInfo = ['42S02', 1146, 'test'];
check('4.1.4: before the installation a missing table stays silent; elsewhere it is a failure',
    [$u6880Read(fn () => PageCache::incomplete($u6880Missing, beforeInstall: true)), $u6880Read(fn () => PageCache::incomplete($u6880Missing))], [[null, false, 0], [null, true, 1]]);
foreach ($u6880Kept as [$u6880Property, $u6880Value]) {
    $u6880Property->setValue(null, $u6880Value);
}
ErrorLog::$path = $u6880Path;
unlink($u6880Log);
