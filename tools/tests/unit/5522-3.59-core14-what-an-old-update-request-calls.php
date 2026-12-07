<?php
/**
 * 3.59 (CORE-14): an update runs inside the request of the release it starts from. Core\Updater::install of that release
 * writes the new files and then keeps running its own code – and every class it has not loaded yet comes from the NEW files
 * (the autoloader reads them from disk). So whatever the old request calls after the copy, on a class it may not have loaded
 * before, must still exist in the new release with a signature the old call fits: Migration::apply (the background job of a
 * visitor's request never loaded Migration), OldSettingsKeys::adopt and Names::physical (called by the old Migration),
 * Events::record, Mail::send, what admin.php calls after the response (Webhook/Mail/Contacts::afterResponse,
 * Notifications::afterAdminResponse, TestSeams::headers, MediaStaging::promotePublished) and what index.php calls after the
 * response (3.60 review): the cron route runs the job "updates" inside Front\Kernel::handle(), so on a site with automatic
 * updates the old index.php reaches its after-response lines with the new files already on disk – Webhook/Contacts/Mail::
 * afterResponse, Notifications::runInBackground, Updater::runInBackground and, in the index.php of 3.42–3.59,
 * Quotes::afterResponse (kept as a forward to QuoteIntake until 4.1).
 *
 * The list below is the contract the LAST 3.x release relies on when it installs 4.0: 4.0 must keep these methods (and ship
 * their class files) until 4.1. The second check reads the calls from the code itself, so a new call after the copy has to be
 * added here – and then kept.
 */

declare(strict_types=1);

/**
 * class::method => [the types of the arguments the old request passes, in order; 'return' => the return type it relies on]
 *
 * @var array<string, array<int|string, string>> $u5522Pinned
 */
$u5522Pinned = [
    // Core\Updater::install after the copy, and its rollBack()
    'Kaleta\Core\Migration::apply' => ['Kaleta\Core\Db', 'Kaleta\Core\Settings', 'return' => 'array'],
    'Kaleta\Core\Events::record' => ['Kaleta\Core\Db', 'string', 'string', 'string', 'array'],
    // Core\Migration::apply and ::statements of the old release
    'Kaleta\Core\OldSettingsKeys::adopt' => ['Kaleta\Core\Db'],
    'Kaleta\Core\Names::physical' => ['string', '?bool'], // 4.0 no longer calls it (BRIDGE), the 3.61 statements() does
    // Core\Updater::runInBackground after install() (a security release installed by a visitor's request or cron)
    'Kaleta\Core\Mail::send' => ['Kaleta\Core\Settings', 'string', 'string', 'string'],
    // admin.php after Admin\Kernel::handle() – the request that clicked Update
    'Kaleta\Core\MediaStaging::promotePublished' => ['Kaleta\Core\Db'],
    'Kaleta\Core\TestSeams::headers' => ['Kaleta\Core\Db', 'return' => 'array'],
    'Kaleta\Core\Webhook::afterResponse' => ['Kaleta\Core\App'],
    'Kaleta\Core\Mail::afterResponse' => ['Kaleta\Core\App'],
    'Kaleta\Core\Contacts::afterResponse' => ['Kaleta\Core\App'],
    'Kaleta\Core\Notifications::afterAdminResponse' => ['Kaleta\Core\App'],
    // index.php after Front\Kernel::handle() – the cron request whose job "updates" installed (Webhook/Mail/Contacts above);
    // Quotes::afterResponse is the call of the index.php of 3.42–3.59, QuoteIntake::afterResponse the one of 3.60 on
    'Kaleta\Core\Quotes::afterResponse' => ['Kaleta\Core\App'],
    'Kaleta\Core\QuoteIntake::afterResponse' => ['Kaleta\Core\App'],
    'Kaleta\Core\Notifications::runInBackground' => ['Kaleta\Core\App'],
    'Kaleta\Core\Updater::runInBackground' => ['Kaleta\Core\App'],
];

$u5522Broken = [];
foreach ($u5522Pinned as $u5522Call => $u5522Args) {
    [$u5522Class, $u5522Method] = explode('::', $u5522Call);
    if (!method_exists($u5522Class, $u5522Method)) {
        $u5522Broken[] = $u5522Call . ': missing';
        continue;
    }
    $u5522R = new ReflectionMethod($u5522Class, $u5522Method);
    $u5522Passed = array_values(array_filter($u5522Args, static fn (int|string $key): bool => is_int($key), ARRAY_FILTER_USE_KEY));
    $u5522Params = $u5522R->getParameters();
    $u5522Types = array_map(static fn (ReflectionParameter $p): string => (string) ($p->getType() ?? 'mixed'), array_slice($u5522Params, 0, count($u5522Passed)));
    if (!$u5522R->isPublic() || !$u5522R->isStatic()) {
        $u5522Broken[] = $u5522Call . ': not public static';
    }
    if ($u5522R->getNumberOfRequiredParameters() > count($u5522Passed) || (count($u5522Params) < count($u5522Passed) && !$u5522R->isVariadic())) {
        $u5522Broken[] = $u5522Call . ': takes ' . $u5522R->getNumberOfRequiredParameters() . '-' . count($u5522Params) . ' arguments, the old request passes ' . count($u5522Passed);
    }
    if ($u5522Types !== $u5522Passed) {
        $u5522Broken[] = $u5522Call . ': (' . implode(', ', $u5522Types) . ') instead of (' . implode(', ', $u5522Passed) . ')';
    }
    if (isset($u5522Args['return']) && (string) $u5522R->getReturnType() !== $u5522Args['return']) {
        $u5522Broken[] = $u5522Call . ': returns ' . $u5522R->getReturnType() . ' instead of ' . $u5522Args['return'];
    }
}
check('3.59 CORE-14: every method an old update request calls after the copy still exists with a signature its call fits', $u5522Broken, []);

// the calls on other Kaleta classes in the code that runs after the copy (own methods and the classes the request has surely
// loaded – Updater, Migration, Settings, Db, Language – are left out). Not a [source-pin] (unit 2610's finder agrees): it pins
// no product text, it keeps the list above complete – like the rules over the whole tree, a moved line changes nothing
$u5522Root = dirname(__DIR__, 3);
$u5522Body = static function (string $class, string $method, string $after = '') use ($u5522Root): string {
    $r = new ReflectionMethod($class, $method);
    $lines = array_slice(file((string) $r->getFileName()) ?: [], $r->getStartLine() - 1, $r->getEndLine() - $r->getStartLine() + 1);
    $code = implode('', $lines);

    return $after === '' ? $code : (string) substr($code, (int) strpos($code, $after));
};
$u5522Sources = [
    'Kaleta\Core' => [
        $u5522Body(Kaleta\Core\Updater::class, 'install', '$written[] = $relativePath;'),
        $u5522Body(Kaleta\Core\Updater::class, 'rollBack'),
        $u5522Body(Kaleta\Core\Updater::class, 'runInBackground', '->install('),
        $u5522Body(Kaleta\Core\Migration::class, 'apply'),
        $u5522Body(Kaleta\Core\Migration::class, 'statements'),
    ],
    '' => array_map(static function (string $entry) use ($u5522Root): string {
        $code = (string) file_get_contents($u5522Root . '/' . $entry);

        return (string) substr($code, (int) strpos($code, '->handle()'));
    }, ['admin.php', 'index.php']),
];
$u5522Loaded = ['Kaleta\Core\Updater', 'Kaleta\Core\Migration', 'Kaleta\Core\Settings', 'Kaleta\Core\Db', 'Kaleta\Core\Language',
    'Kaleta\Core\InterruptedUpdate']; // 4.0.4: install() writes its note with it before the first copy
$u5522Found = [];
foreach ($u5522Sources as $u5522Namespace => $u5522Codes) {
    foreach ($u5522Codes as $u5522Code) {
        preg_match_all('/(?<![\w\\\\$>])(\\\\?(?:Kaleta\\\\)?[A-Z][\w\\\\]*)::([a-z]\w*)\s*\(/', $u5522Code, $u5522M, PREG_SET_ORDER);
        foreach ($u5522M as [, $u5522Name, $u5522Method]) {
            $u5522Name = ltrim($u5522Name, '\\');
            $u5522Full = str_starts_with($u5522Name, 'Kaleta\\') ? $u5522Name : ($u5522Namespace !== '' ? $u5522Namespace . '\\' . $u5522Name : $u5522Name);
            if (str_starts_with($u5522Full, 'Kaleta\\') && class_exists($u5522Full) && !in_array($u5522Full, $u5522Loaded, true)) {
                $u5522Found[] = $u5522Full . '::' . $u5522Method;
            }
        }
    }
}
$u5522Found = array_values(array_unique($u5522Found));
sort($u5522Found);
check('3.59 CORE-14: the code after the copy calls only the pinned methods (a new call there joins the list above and is kept)',
    array_values(array_diff($u5522Found, array_keys($u5522Pinned))), []);
check('3.59 CORE-14: the reader of the code finds the calls it should (Migration::apply, Events::record, OldSettingsKeys::adopt, Mail::send, the after-response calls of admin.php and index.php)',
    array_values(array_diff(['Kaleta\Core\Events::record', 'Kaleta\Core\OldSettingsKeys::adopt', 'Kaleta\Core\Mail::send', 'Kaleta\Core\Webhook::afterResponse',
        'Kaleta\Core\Notifications::afterAdminResponse', 'Kaleta\Core\QuoteIntake::afterResponse',
        'Kaleta\Core\Notifications::runInBackground'], $u5522Found)), []);

// the old Migration::apply calls each data migration as (require $file)($db, $settings)
$u5522Shapes = [];
foreach (glob($u5522Root . '/system/sql/migrace/*.php') ?: [] as $u5522File) {
    if (preg_match('/^return static function \(Db \$db, Settings \$settings\): void \{$/m', (string) file_get_contents($u5522File)) !== 1) {
        $u5522Shapes[] = basename($u5522File);
    }
}
check('3.59 CORE-14: every data migration is a function (Db $db, Settings $settings), as every Migration::apply calls it', $u5522Shapes, []);
