<?php
/**
 * Kaleta – render comparison (3.56 step 0). Records how a tree renders and compares a later tree with that record, so a
 * renderer or sanitizer change shows every page whose output moved. A release gate, not a committed fixture: the record is
 * taken on the untouched tree and kept outside the repository; a fixture pinned to one release would fail at the next
 * intended renderer change. Since 3.59 (TESTS-13) the gate of every clean-up release (docs/RELEASING.md): --against the
 * previous release must say "Identical"; the manual workflow .github/workflows/render-golden.yml runs the same.
 *
 *   php tools/render-golden.php --record <file>   install and render, write the record
 *   php tools/render-golden.php --check <file>    install and render again, list what differs from the record (exit 1)
 *   php tools/render-golden.php --against <tag>   record a clean clone of <tag> (its own render-golden.php, 3.56+), then
 *                                                 check this tree against that record – one command for the gate
 *
 * What is rendered:
 *  - every section of the Builder\Library: the sanitized build (as JSON) and a sha256 of its rendered HTML plus CSS;
 *  - the three starter sites in Czech and the business starter in English, each with every preset collection and one
 *    custom collection without its own template (the generated default template) added: every visible page, the news
 *    list, every news item, a news category and every item page.
 * Normalised before hashing: ?v= of assets, CSP nonces, the antispam time signature, CSRF tokens and element ids (the
 * default item template is built with new ids on every request).
 *
 * Same env as tools/test.sh: DB_HOST DB_PORT DB_NAME (kaleta_render_golden) DB_USER DB_PASS PORT (8098). The database is
 * dropped and created for each install and dropped at the end.
 *
 * Internal steps, run inside the installed copy: --seed (adds the collections and fixes the dates), --library (renders
 * the library sections), --paths (the addresses to open). They refuse to run anywhere else: the copy holds a marker file
 * with a random token that the run passes in KALETA_GOLDEN_TOKEN (--seed would rewrite a real database – 3.56 review).
 */
declare(strict_types=1);

$options = getopt('', ['record:', 'check:', 'against:', 'seed', 'library', 'paths']);

/** The marker file of the throwaway copy (its content is the token of the run). */
const GOLDEN_MARKER = '.render-golden';

if (isset($options['seed']) || isset($options['library']) || isset($options['paths'])) {
    // inside an installed copy: its own bootstrap and config.php – only the throwaway copy golden_run() made (its marker and token)
    $root = dirname(__DIR__);
    $marker = (string) @file_get_contents($root . '/' . GOLDEN_MARKER);
    $token = (string) getenv('KALETA_GOLDEN_TOKEN');
    if ($marker === '' || $token === '' || !hash_equals(trim($marker), $token)) {
        fwrite(STDERR, "--seed, --library and --paths run only inside the copy that --record or --check installs – not here.\n");
        exit(2);
    }
    require $root . '/system/bootstrap.php';
    $app = new Kaleta\Core\App(require $root . '/config.php');
    $app->applyTimezone();
    match (true) {
        isset($options['seed']) => golden_seed($app),
        isset($options['library']) => golden_library($app),
        default => print json_encode(golden_paths($app), JSON_UNESCAPED_SLASHES),
    };
    exit(0);
}

$recordFile = (string) ($options['record'] ?? '');
$checkFile = (string) ($options['check'] ?? '');
$against = (string) ($options['against'] ?? '');
if (count(array_filter([$recordFile, $checkFile, $against], fn (string $value): bool => $value !== '')) !== 1) {
    fwrite(STDERR, "Usage: php tools/render-golden.php --record <file> | --check <file> | --against <tag>\n");
    exit(2);
}
if ($against !== '') {
    $checkFile = golden_record_of($against);
}
$result = golden_run();
if ($recordFile !== '') {
    file_put_contents($recordFile, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    $pages = array_sum(array_map('count', $result['sites']));
    echo 'Recorded ' . count($result['library']) . " library sections and $pages pages into $recordFile\n";
    exit(0);
}
$record = json_decode((string) @file_get_contents($checkFile), true);
if (!is_array($record) || !isset($record['library'], $record['sites'])) {
    fwrite(STDERR, "Not a record: $checkFile\n");
    exit(2);
}
$differences = 0;
$report = function (string $what, string $detail = '') use (&$differences): void {
    $differences++;
    echo "  DIFF   $what\n" . ($detail === '' ? '' : $detail . "\n");
};
foreach ($record['library'] as $key => $entry) {
    $now = $result['library'][$key] ?? null;
    if ($now === null) {
        $report("library section $key is gone");
    } elseif ($now['build'] !== $entry['build']) {
        $report("library section $key: the sanitized build differs", golden_diff($entry['build'], $now['build']));
    } elseif ($now['sha'] !== $entry['sha']) {
        $report("library section $key: the rendered HTML or CSS differs", golden_diff($entry['html'], $now['html']));
    }
}
foreach (array_diff_key($result['library'], $record['library']) as $key => $unused) {
    $report("library section $key is new");
}
foreach ($record['sites'] as $site => $pages) {
    foreach ($pages as $path => $entry) {
        $now = $result['sites'][$site][$path] ?? null;
        if ($now === null) {
            $report("$site $path is gone");
        } elseif ($now['sha'] !== $entry['sha'] && ($now['code'] !== $entry['code'] || golden_origin($now['body']) !== golden_origin($entry['body']))) {
            $report("$site $path differs (HTTP {$entry['code']} → {$now['code']})", golden_diff(golden_origin($entry['body']), golden_origin($now['body'])));
        }
    }
    foreach (array_diff_key($result['sites'][$site] ?? [], $pages) as $path => $unused) {
        $report("$site $path is new");
    }
}
$count = count($record['library']) + array_sum(array_map('count', $record['sites']));
echo $differences === 0 ? "Identical: $count renders\n" : "$differences of $count renders differ\n";
exit($differences === 0 ? 0 : 1);

/* ---------- the run ---------- */

/**
 * --against: a shared clone of this repository at <ref> (the working tree and its .git stay untouched) records itself with its
 * own render-golden.php under the same environment; returns the record file (kept in the temp folder for a closer look).
 */
function golden_record_of(string $ref): string
{
    if (preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]*$#D', $ref) !== 1) {
        fwrite(STDERR, "Not a tag or commit: $ref\n");
        exit(2);
    }
    $root = dirname(__DIR__);
    $clone = rtrim(sys_get_temp_dir(), '/') . '/kaleta-golden-base-' . bin2hex(random_bytes(4));
    $record = $clone . '.json';
    try {
        golden_sh('git clone -q --shared --no-checkout ' . escapeshellarg($root) . ' ' . escapeshellarg($clone)
            . ' && git -C ' . escapeshellarg($clone) . ' checkout -q --detach ' . escapeshellarg($ref));
        if (!is_file($clone . '/tools/render-golden.php')) {
            throw new RuntimeException("$ref has no tools/render-golden.php (it came in 3.56)");
        }
        echo "Recording $ref …\n";
        echo golden_sh('cd ' . escapeshellarg($clone) . ' && ' . escapeshellarg(PHP_BINARY) . ' tools/render-golden.php --record ' . escapeshellarg($record)) . "\n";
    } finally {
        golden_sh('rm -rf ' . escapeshellarg($clone));
    }
    echo "Checking this tree against $ref (record: $record) …\n";

    return $record;
}

/** @return array{library: array<string, array{build: string, sha: string, html: string}>, sites: array<string, array<string, array{code: int, sha: string, body: string}>>} */
function golden_run(): array
{
    $root = dirname(__DIR__);
    $env = fn (string $name, string $default): string => (string) (getenv($name) !== false ? getenv($name) : $default);
    $db = ['host' => $env('DB_HOST', '127.0.0.1'), 'port' => $env('DB_PORT', '3306'), 'name' => $env('DB_NAME', 'kaleta_render_golden'),
        'user' => $env('DB_USER', 'root'), 'pass' => $env('DB_PASS', '')];
    $port = $env('PORT', '8098');
    $base = "http://127.0.0.1:$port";
    $work = rtrim(sys_get_temp_dir(), '/') . '/kaleta-golden-' . bin2hex(random_bytes(4));
    mkdir($work . '/web', 0o755, true);
    golden_sh('cd ' . escapeshellarg($root) . ' && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d "" f; do [ -e "$f" ] && printf "%s\0" "$f"; done'
        . ' | tar --null -T - -cf - | tar -xf - -C ' . escapeshellarg($work . '/web'));
    copy($work . '/web/install.php', $work . '/install.php');
    $token = bin2hex(random_bytes(16));
    file_put_contents($work . '/web/' . GOLDEN_MARKER, $token . "\n");
    $step = fn (string $flag): string => 'cd ' . escapeshellarg($work . '/web') . ' && KALETA_GOLDEN_TOKEN=' . escapeshellarg($token) . ' php tools/render-golden.php ' . $flag;
    foreach (['media', 'storage/log', 'storage/cache'] as $dir) {
        @mkdir($work . '/web/' . $dir, 0o755, true);
    }
    // as in the smoke suite: mail() fails, nothing reaches the machine's sendmail
    mkdir($work . '/php-ini');
    file_put_contents($work . '/php-ini/zz-kaleta-golden.ini', "sendmail_path = \"false\"\n");
    putenv('PHP_INI_SCAN_DIR=' . (string) getenv('PHP_INI_SCAN_DIR') . ':' . $work . '/php-ini');
    $server = proc_open(['php', '-S', "127.0.0.1:$port", 'system/dev-router.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $work . '/server.log', 'a'], 2 => ['file', $work . '/server.log', 'a']], $pipes, $work . '/web');
    $mysql = 'mysql -h' . escapeshellarg($db['host']) . ' -P' . escapeshellarg($db['port']) . ' -u' . escapeshellarg($db['user']) . ($db['pass'] !== '' ? ' -p' . escapeshellarg($db['pass']) : '');
    $dbName = str_replace('`', '', $db['name']);
    try {
        for ($i = 0; $i < 50 && @file_get_contents($base . '/install.php') === false; $i++) {
            usleep(200000);
        }
        $result = ['library' => [], 'sites' => []];
        foreach ([['firemni', 'cs'], ['poradenstvi', 'cs'], ['remeslo', 'cs'], ['firemni', 'en']] as [$starter, $language]) {
            golden_sh($mysql . ' -e ' . escapeshellarg("DROP DATABASE IF EXISTS `$dbName`; CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"));
            @unlink($work . '/web/config.php');
            copy($work . '/install.php', $work . '/web/install.php');
            golden_sh('rm -rf ' . escapeshellarg($work . '/web/storage/cache') . ' && mkdir -p ' . escapeshellarg($work . '/web/storage/cache'));
            $password = 'Golden-' . bin2hex(random_bytes(6));
            $fields = ['jazyk' => $language, 'jazyk_webu' => $language, 'db_host' => $db['host'], 'db_port' => $db['port'], 'db_name' => $dbName, 'db_user' => $db['user'],
                'db_password' => $db['pass'], 'db_prefix' => 'ka_', 'nazev_webu' => 'Acme', 'web' => $starter, 'user' => 'admin', 'jmeno' => 'Alex', 'email' => 'office@example.com',
                'password' => $password, 'password2' => $password, 'profile' => 'custom'];
            $query = http_build_query($fields);
            foreach (['novinky', 'poptavky', 'statistika', 'presmerovani', 'jazyky', 'claude'] as $feature) {
                $query .= '&' . rawurlencode('rozsireni[]') . '=' . $feature;
            }
            golden_http($base . '/install.php', $query);
            if (is_file($work . '/web/install.php')) {
                throw new RuntimeException("Install of $starter ($language) failed");
            }
            golden_sh($step('--seed'));
            $site = "$starter-$language";
            if ($result['library'] === []) {
                $library = json_decode(golden_sh($step('--library')), true);
                if (!is_array($library) || $library === []) {
                    throw new RuntimeException('The library sections did not render');
                }
                $result['library'] = $library;
            }
            $paths = json_decode(golden_sh($step('--paths')), true);
            if (!is_array($paths) || $paths === []) {
                throw new RuntimeException("No paths for $site");
            }
            foreach ($paths as $path) {
                [$code, $body] = golden_http($base . $path);
                $body = golden_normalise($body);
                $result['sites'][$site][$path] = ['code' => $code, 'sha' => hash('sha256', $code . "\n" . $body), 'body' => $body];
            }
        }

        return $result;
    } finally {
        proc_terminate($server);
        proc_close($server);
        golden_sh($mysql . ' -e ' . escapeshellarg("DROP DATABASE IF EXISTS `$dbName`") . ' || true');
        golden_sh('rm -rf ' . escapeshellarg($work));
    }
}

function golden_sh(string $command): string
{
    exec($command . ' 2>&1', $output, $status);
    if ($status !== 0) {
        throw new RuntimeException("Command failed ($status): $command\n" . implode("\n", $output));
    }

    return implode("\n", $output);
}

/** @return array{0: int, 1: string} HTTP code and body (anonymous: no cookies) */
function golden_http(string $url, ?string $post = null): array
{
    $context = stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'ignore_errors' => true, 'timeout' => 60, 'follow_location' => 0,
        'header' => $post === null ? '' : "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => (string) $post]]);
    $body = (string) @file_get_contents($url, false, $context);
    $code = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $m) === 1) {
            $code = (int) $m[1];
        }
    }

    return [$code, $body];
}

/** What changes between two requests of the same page without any change of the site. */
function golden_normalise(string $html): string
{
    $html = (string) preg_replace('/([?&](amp;)?v=)[A-Za-z0-9._-]+/', '$1V', $html);
    $html = (string) preg_replace('/nonce="[^"]*"/', 'nonce="N"', $html);
    $html = (string) preg_replace("/'nonce-[^']*'/", "'nonce-N'", $html);
    $html = (string) preg_replace('/(name="_(?:csrf|cas|time|ts|t)"[^>]*value=")[^"]*"/', '$1X"', $html);
    $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="_(?:csrf|cas|time|ts|t)")/', '$1X$2', $html);
    $html = (string) preg_replace('/(name="as_(?:podpis|cas)" value=")[^"]*"/', '$1X"', $html); // the antispam time signature
    $html = (string) preg_replace('#/og/[0-9a-f]{32}\.png#', '/og/H.png', $html); // signed with the site's secret key
    $html = (string) preg_replace('/data-hit-key="[^"]*"/', 'data-hit-key="H"', $html);

    return golden_ids($html);
}

/** The port of the test server: a check may run on another PORT than the record (canonical, og:url, JSON-LD, share links). */
function golden_origin(string $body): string
{
    return (string) preg_replace('#127\.0\.0\.1(:|%3A)\d+#i', '127.0.0.1$1PORT', $body);
}

/** Element ids (7 hex characters, Build::newId) by their order of first appearance. */
function golden_ids(string $text): string
{
    $map = [];

    return (string) preg_replace_callback('/(?<![0-9A-Za-z])[0-9a-f]{7}(?![0-9A-Za-z])/', function (array $m) use (&$map): string {
        return $map[$m[0]] ??= 'ID' . (count($map) + 1);
    }, $text);
}

/** A short line diff of two texts (the first changed lines). */
function golden_diff(string $before, string $after): string
{
    $a = explode("\n", str_replace('><', ">\n<", $before));
    $b = explode("\n", str_replace('><', ">\n<", $after));
    $out = [];
    $max = max(count($a), count($b));
    for ($i = 0, $shown = 0; $i < $max && $shown < 12; $i++) {
        if (($a[$i] ?? null) !== ($b[$i] ?? null)) {
            $out[] = '         - ' . mb_substr((string) ($a[$i] ?? '(none)'), 0, 220);
            $out[] = '         + ' . mb_substr((string) ($b[$i] ?? '(none)'), 0, 220);
            $shown++;
        }
    }

    return implode("\n", $out);
}

/* ---------- inside the installed copy ---------- */

/** Adds every preset collection and a custom one without a template, items with filled and empty fields; fixed dates. */
function golden_seed(Kaleta\Core\App $app): void
{
    $db = $app->db();
    $fixed = '2026-01-15 10:00:00';
    foreach (array_keys(Kaleta\Builder\Presets::all()) as $key) {
        Kaleta\Builder\Presets::createWithPage($app, $key);
    }
    $types = array_keys(Kaleta\Builder\Collections::FIELD_TYPES);
    $fieldInput = [];
    foreach ($types as $type) {
        if ($type === 'polozka') {
            continue;
        }
        $fieldInput[] = ['klic' => 'f_' . $type, 'popisek' => 'Field ' . $type, 'typ' => $type] + ($type === 'volba' ? ['moznosti' => ['One', 'Two']] : []);
    }
    $fields = Kaleta\Builder\Collections::sanitizeFields($fieldInput);
    $db->insert('kolekce', ['nazev' => 'Golden', 'seo_link' => 'golden', 'detail' => 1, 'pole' => (string) json_encode($fields, JSON_UNESCAPED_UNICODE), 'zmeneno' => $fixed]);
    $values = ['text' => 'Short text', 'radky' => "Line one\nLine two", 'html' => '<p>Formatted <strong>text</strong> in Prague.</p>', 'obrazek' => 'media/golden.jpg',
        'odkaz' => 'https://example.com/golden', 'cislo' => '1234.5', 'datum' => '2030-05-01', 'termin' => '2030-05-01 18:00', 'soubor' => 'media/golden.pdf',
        'poloha' => '50.0755, 14.4378', 'volba' => 'Two', 'parametry' => "Weight: 10 kg\nColour: red", 'varianty' => "Small | S1 | 100\nLarge | L1 | 200"];
    foreach ($db->all('SELECT * FROM {kolekce}') as $collection) {
        $collectionFields = json_decode((string) $collection['pole'], true) ?: [];
        $full = [];
        $half = [];
        foreach ($collectionFields as $i => $field) {
            $value = $values[$field['typ']] ?? '';
            if ($field['typ'] === 'volba') {
                $value = (string) ($field['moznosti'][0] ?? '');
            }
            $full[$field['klic']] = $value;
            $half[$field['klic']] = $i % 2 === 0 ? $value : '';
        }
        foreach ([['Full item', 'full-item', $full], ['Half item', 'half-item', $half], ['Empty item', 'empty-item', []]] as $n => [$name, $seo, $input]) {
            $data = Kaleta\Builder\Collections::sanitizeData($collectionFields, $input);
            $db->insert('kolekce_polozky', ['idk' => (int) $collection['idk'], 'nazev' => $name, 'seo_link' => $seo, 'data' => (string) json_encode($data, JSON_UNESCAPED_UNICODE),
                'poradi' => ($n + 1) * 10, 'zobrazit' => 1, 'datum' => $fixed, 'zmeneno' => $fixed]);
        }
    }
    // the preset list pages are hidden until published: shown here so a visitor can open them
    $db->run("UPDATE {stranky} SET zobrazit = 1 WHERE zobrazit = 0 AND seo_link IN (SELECT seo_link FROM {kolekce})");
    foreach ([['novinky', 'datum'], ['novinky', 'zmeneno'], ['stranky', 'zmeneno']] as [$table, $column]) {
        try {
            $db->run("UPDATE {{$table}} SET $column = ? WHERE $column IS NOT NULL", [$fixed]);
        } catch (\PDOException) {
            // a column a later release renamed: nothing to fix
        }
    }
    Kaleta\Core\PageCache::clear();
}

/** The paths a visitor opens: visible pages, the news list, news items, a news category, every item page. @return list<string> */
function golden_paths(Kaleta\Core\App $app): array
{
    $db = $app->db();
    $home = (string) $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'home_page'");
    $paths = ['/'];
    foreach ($db->all('SELECT ids, seo_link FROM {stranky} WHERE zobrazit = 1 AND smazano IS NULL ORDER BY poradi, ids') as $page) {
        if ((string) $page['ids'] !== $home) {
            $paths[] = '/' . $page['seo_link'];
        }
    }
    $english = $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'site_language'") === 'en';
    $news = $english ? '/news' : '/novinky';
    if (str_contains(',' . (string) $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'extensions'") . ',', ',novinky,')) {
        $paths[] = $news;
        foreach ($db->all('SELECT seo_link FROM {novinky} ORDER BY idc') as $item) {
            $paths[] = $news . '/' . $item['seo_link'];
        }
        foreach ($db->all('SELECT seo_link FROM {kategorie} ORDER BY idt LIMIT 1') as $category) {
            $paths[] = $news . ($english ? '/category/' : '/kategorie/') . $category['seo_link'];
        }
    }
    foreach ($db->all('SELECT k.seo_link AS k, p.seo_link AS p FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE k.detail = 1 ORDER BY k.idk, p.idp') as $item) {
        $paths[] = '/' . $item['k'] . '/' . $item['p'];
    }
    $paths[] = '/this-page-does-not-exist';

    return array_values(array_unique($paths));
}

/** Every library section: the sanitized build (ids normalised) and the hash of its rendered HTML plus CSS. Printed as JSON. */
function golden_library(Kaleta\Core\App $app): void
{
    $out = [];
    $sections = (new ReflectionMethod(Kaleta\Builder\Library::class, 'sections'))->invoke(null);
    foreach (array_keys($sections) as $key) {
        $section = Kaleta\Builder\Library::section($key, 'cs');
        if ($section === null) {
            continue;
        }
        Kaleta\Builder\Library::createClasses($app->db(), $section['tridy']);
        $build = ['v' => 1, 'deti' => [$section['prvek']]];
        $sanitized = Kaleta\Builder\Build::sanitize($build)[0];
        $render = Kaleta\Builder\Build::render($app, $sanitized);
        $html = golden_normalise($render["html"] . "\n<style>\n" . $render["css"] . "\n</style>");
        $out[$key] = ['build' => golden_ids(Kaleta\Builder\Build::toJson($sanitized)), 'sha' => hash('sha256', $html), 'html' => $html];
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
