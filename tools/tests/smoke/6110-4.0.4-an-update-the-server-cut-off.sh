echo "== 4.0.4 (REL-2): an update the server ended by force – seen, finished by the next run or returned to the last complete version"
# A second site (its own files and database) is "release A": the checkout with a list of files signed by a throwaway key and an
# own rule in .htaccess. Package B (N.99.9) changes, adds and drops files and brings a migration; package C (N.99.10) changes
# others and its migration fails, so it always goes back; D is the next major version, with an SQL and a PHP migration. Each
# raises KALETA_DB_VERSION as real releases do (4.0.10: a visit migrates up to it; 4.0.12: nothing runs above the number on disk). KALETA_UPDATE_KILL=<point> (Core\TestSeams) ends the installing
# process with SIGKILL there – as a host does: no catch, finally or shutdown function runs.
U404_CHANNEL=$((PORT + 10)); U404="http://127.0.0.1:$((PORT + 12))"; U404_DB="${DB_NAME}_u404"; U404_DIR="$WORK/u404"; U404_SITE="$U404_DIR/site"
U404_B="$RUN_MAJOR.99.9"; U404_C="$RUN_MAJOR.99.10"; U404_D="$((RUN_MAJOR + 1)).0.0"
mkdir -p "$U404_SITE" "$U404_DIR/channel"
u404q() { "${MYSQL[@]}" --default-character-set=utf8mb4 "$U404_DB" -N -e "$1"; }
u404_dump() { local dump=(mysqldump -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" --single-transaction --skip-comments --no-tablespaces --default-character-set=utf8mb4); [ -n "$DB_PASS" ] && dump+=(-p"$DB_PASS")
  case "$(mysqldump --help 2>/dev/null || true)" in *--set-gtid-purged*) dump+=(--set-gtid-purged=OFF) ;; esac; "${dump[@]}" "$DB_NAME"; }
background_jobs hold; background_jobs settle
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$U404_DB\`; CREATE DATABASE \`$U404_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
u404_dump | "${MYSQL[@]}" "$U404_DB"
background_jobs resume
(cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' s; do case "$s" in tools/*|docs/*|integrations/*|.github/*|.claude/*|docker/*|install.php|*.md|.git*) continue ;; esac; if [ -e "$s" ]; then printf '%s\0' "$s"; fi; done | tar --null -T - -cf - | tar -xf - -C "$U404_SITE")
mkdir -p "$U404_SITE/media" "$U404_SITE/storage/log" "$U404_SITE/storage/cache"
cat > "$U404_DIR/release.php" <<'PHP'
<?php
[, $site, $web, $database, $channel, $port, $b, $c, $d] = $argv;
$config = require $web . '/config.php';
$config['db']['name'] = $database;
file_put_contents($site . '/config.php', "<?php\nreturn " . var_export($config, true) . ";\n");
require $site . '/system/bootstrap.php';
$pair = sodium_crypto_sign_keypair();
$sk = sodium_crypto_sign_secretkey($pair);
file_put_contents($site . '/system/aktualizace.pub', base64_encode(sodium_crypto_sign_publickey($pair)) . " test\n");
file_put_contents($site . '/image/u404-dropped.txt', "only release A has it\n");
$a = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site, FilesystemIterator::SKIP_DOTS)) as $f) {
    $path = substr($f->getPathname(), strlen($site) + 1);
    if ($path !== 'system/soubory.json' && Kaleta\Core\Updater::corePath($path)) {
        $a[$path] = (string) file_get_contents($f->getPathname());
    }
}
ksort($a);
$list = function (string $version, array $files) use ($sk): string {
    $hashes = array_map(static fn (string $content): string => hash('sha256', $content), $files);

    return (string) json_encode(['verze' => $version, 'soubory' => $hashes, 'podpis' => base64_encode(sodium_crypto_sign_detached(Kaleta\Core\Integrity::stringToSign($version, $hashes), $sk))]);
};
file_put_contents($site . '/system/soubory.json', $list(KALETA_VERSION, $a));
file_put_contents($site . '/.htaccess', "# the owner's own rule\n" . $a['.htaccess']); // outside the Kaleta block: an update keeps it
$release = function (string $version, array $changes, ?int $dbVersion = null) use ($a, $list, $channel, $port, $sk): void {
    $files = array_diff_key($changes + $a, ['image/u404-dropped.txt' => 1]);
    $files['system/bootstrap.php'] = (string) preg_replace("/const KALETA_VERSION = '[^']*';/", "const KALETA_VERSION = '$version';", $a['system/bootstrap.php']);
    if ($dbVersion !== null) {
        $files['system/bootstrap.php'] = (string) preg_replace('/^const KALETA_DB_VERSION = \d+;/m', "const KALETA_DB_VERSION = $dbVersion;", $files['system/bootstrap.php'], 1);
    }
    ksort($files);
    $files['system/soubory.json'] = $list($version, $files);
    $zip = new ZipArchive();
    $zip->open("$channel/$version.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
    // the files that say the version come FIRST in the package: the updater, not the package, puts them last
    foreach (['system/bootstrap.php' => '', 'system/soubory.json' => ''] + $files as $path => $unused) {
        $zip->addFromString($path, $files[$path]);
    }
    $zip->close();
    file_put_contents("$channel/$version.json", json_encode(Kaleta\Core\Signature::signManifest(['verze' => $version, 'vydano' => date('Y-m-d'), 'url' => "http://127.0.0.1:$port/$version.zip",
        'sha256' => hash_file('sha256', "$channel/$version.zip"), 'min_php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'zmeny' => ['test'], 'kanal' => 'latest', 'rozsireni' => ['required' => ['pdo_mysql'], 'recommended' => []]], $sk)));
};
// the block of B with its new hash in the END line (Updater::htaccessBlock), so it replaces the block of A
$block = "# release B\n" . (string) preg_replace('/^.*?^# BEGIN Kaleta\n|^# END Kaleta.*$/ms', '', $a['.htaccess']);
$release($b, [
    '.htaccess' => "# BEGIN Kaleta\n$block# END Kaleta sha256:" . substr(hash('sha256', $block), 0, 16) . "\n",
    'image/u404-added-b.txt' => "new in B\n",
    'system/sql/migrace/9998-u404.sql' => "CREATE TABLE IF NOT EXISTS ka_u404_b (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB;\n",
    'system/src/Core/Clock.php' => $a['system/src/Core/Clock.php'] . "// release B\n",
    'system/src/Front/Seo.php' => $a['system/src/Front/Seo.php'] . "// release B\n",
], 9998);
$release($c, [
    'image/u404-added-c.txt' => "new in C\n",
    'system/sql/migrace/9999-u404.sql' => "ALTER TABLE ka_u404_no_such_table ADD COLUMN x INT;\n",
    'system/src/Core/Slug.php' => $a['system/src/Core/Slug.php'] . "// release C\n",
], 9999);
$release($d, [
    'system/sql/migrace/9997-u404.sql' => "CREATE TABLE IF NOT EXISTS ka_u404_d (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB;\n",
    'system/sql/migrace/9998-u404-data.php' => "<?php\nreturn static function (Kaleta\\Core\\Db \$db): void { \$db->run('REPLACE INTO {u404_d} (id) VALUES (1)'); };\n",
    'system/src/Core/Migration.php' => str_replace('const array DATA = [', "const array DATA = ['9998-u404-data', ", $a['system/src/Core/Migration.php']),
], 9998);
PHP
php "$U404_DIR/release.php" "$U404_SITE" "$WORK/web" "$U404_DB" "$U404_DIR/channel" "$U404_CHANNEL" "$U404_B" "$U404_C" "$U404_D"
cp "$U404_DIR/channel/$U404_D.json" "$U404_DIR/channel/aktualizace-$((RUN_MAJOR + 1)).json"
test_seams "$U404_SITE"
(cd "$U404_SITE" && tar -cf "$U404_DIR/a.tar" .)
(cd "$U404_DIR/channel" && exec php -S "127.0.0.1:$U404_CHANNEL" > /dev/null 2>&1) & U404_CHANNEL_PID=$!
# several workers: the check after an update asks the site while the same server installs (RACE2_PID: the exit trap stops them too).
# 4.0.10 (U1): OPcache looks at every file on each include – the test puts release A back with tar (old mtimes) faster than its
# default 2 s, and a worker that kept release B's bootstrap.php ran the migrations of a half-copied release (CI, PHP 8.5). A host
# whose cache never looks has its own step below (the frozen server)
(cd "$U404_SITE" && PHP_CLI_SERVER_WORKERS=4 exec php -d opcache.revalidate_freq=0 -S "${U404#http://}" system/dev-router.php > "$U404_DIR/server.log" 2>&1) & RACE2_PID=$!
for i in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$U404_CHANNEL/$U404_B.json" && curl -s -o /dev/null "$U404/image/web.css" && break; sleep 0.2; done

# u404_reset: release A again, with nothing left of the case before; visits start no background jobs (the database was copied
# while they were held)
u404_reset() {
  find "$U404_SITE" -mindepth 1 -maxdepth 1 -exec rm -rf {} +; tar -xf "$U404_DIR/a.tar" -C "$U404_SITE"
  u404q "DROP TABLE IF EXISTS ka_u404_b, ka_u404_d; DELETE FROM ka_events WHERE type LIKE 'update.%'; DELETE FROM ka_nastaveni WHERE promenna LIKE 'update\_%';
    REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('db_version', '$LAST_MIGRATION'), ('site_url', '$U404'), ('update_channel', 'latest')" > /dev/null
}
# u404_install <version> [kill point] – the installation from the command line (D as the next major version); prints ok, killed or the refusal
u404_install() {
  u404q "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('update_url', 'http://127.0.0.1:$U404_CHANNEL/$1.json'), ('update_cache', ''), ('update_seen', '')" > /dev/null
  [ "$1" != "$U404_D" ] || u404q "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('update_url', 'http://127.0.0.1:$U404_CHANNEL/aktualizace.json')" > /dev/null
  local status=0
  { (cd "$U404_SITE" && KALETA_UPDATE_PROBE=off KALETA_UPDATE_KILL="${2:-}" exec php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone();
    try { (new Kaleta\Core\Updater($app->settings(), major: $argv[2] !== ""))->install($app->db(), $argv[2] ?: null); echo "ok"; } catch (RuntimeException $e) { echo "refused"; file_put_contents($argv[1], $e->getMessage()); }' -- "$U404_DIR/refusal.txt" "$([ "$1" != "$U404_D" ] || echo "$1")") || status=$?; } 2>/dev/null
  [ "$status" -ne 137 ] || printf killed
}
u404_job() { (cd "$U404_SITE" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); echo Kaleta\Core\Scheduler::jobs()[$argv[1]][3]($app, "visit");' -- "$1"); }
u404_tree() { (cd "$U404_SITE" && find . \( -path ./storage -o -path ./media -o -name config.php \) -prune -o -type f -print | LC_ALL=C sort | while IFS= read -r f; do printf '%s ' "$f"; done | xargs shasum -a 256 | shasum -a 256 | cut -c1-16); }
# u404_site: the version the site says | its files (A, B or a mix) | the note | folders and packages left | maintenance lock
u404_site() {
  local tree note; tree=$(u404_tree); note=$(sed -n 's/.*"phase":"\([^"]*\)".*/\1/p' "$U404_SITE/storage/cache/aktualizace.stav" 2>/dev/null || true)
  printf '%s|%s|%s|%s|%s' "$(sed -n "s/^const KALETA_VERSION = '\(.*\)';/\1/p" "$U404_SITE/system/bootstrap.php")" \
    "$(case "$tree" in ("$U404_TREE_A") echo A ;; ("$U404_TREE_B") echo B ;; (*) echo mix ;; esac)" "${note:-no note}" \
    "$(find "$U404_SITE/storage/cache" -maxdepth 1 -name 'aktualizace-*' | wc -l | tr -d ' ')" "$([ -f "$U404_SITE/storage/udrzba.lock" ] && echo lock || echo open)"
}
u404_events() { u404q "SELECT COUNT(*) FROM ka_events WHERE type = 'update.$1'"; }
U404_A=$(sed -n "s/^const KALETA_VERSION = '\(.*\)';/\1/p" "$U404_SITE/system/bootstrap.php")
U404_TREE_B=-; u404_reset; U404_TREE_A=$(u404_tree)

# what an update nobody cuts off does: the reference for all the others
U404_GOT=$(u404_install "$U404_B"); U404_TREE_B=$(u404_tree)
expect "4.0.4: an undisturbed update leaves release B, the owner's .htaccess rule, the migration and nothing in storage/cache" \
  "$U404_GOT|$(u404_site)|$(grep -c "owner's own rule\|release B" "$U404_SITE/.htaccess")|$([ -f "$U404_SITE/image/u404-dropped.txt" ] && echo kept || echo dropped)|$(u404q "SHOW TABLES LIKE 'ka_u404_b'")" "ok|$U404_B|B|no note|0|open|2|dropped|ka_u404_b"
u404_reset; U404_GOT=$(u404_install "$U404_C")
expect "4.0.4: an undisturbed update whose migration fails goes back to release A and leaves nothing" "$U404_GOT|$(u404_site)|$(u404_events failed)" "refused|$U404_A|A|no note|0|open|1"

# cut off while copying: the old version, seen once, not migrated by the administration; visitors wait 10 minutes as before
u404_reset; U404_GOT=$(u404_install "$U404_B" system/src/Core/Clock.php)
expect "4.0.4: killed while copying – the site says the old version, the note and the originals are there (folder, work folder, package)" "$U404_GOT|$(u404_site)" "killed|$U404_A|mix|files|3|lock"
U404_FRESH=$(curl -s -o /dev/null -w '%{http_code}' "$U404/"); touch -t "$(site_time '-11 minutes' YmdHi)" "$U404_SITE/storage/udrzba.lock"
expect "4.0.4: … visitors see the maintenance page only for the first 10 minutes" "$U404_FRESH/$(curl -s -o /dev/null -w '%{http_code}' "$U404/")" "503/200"
u404q "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $MAIL_SINK_VALUES, ('site_email', 'web@example.com'), ('alerts_enabled', '1'), ('alerts_email', 'u404@example.com'), ('alerts_last_sent', '0'), ('alerts_cursor', (SELECT COALESCE(MAX(id), 0) FROM ka_events e))" > /dev/null
U404_GOT="$(u404_job update_check)/$(u404_job update_check)/$(u404_job alerts)"
u404_mail() { { grep -l '^X-Rcpt-To: u404@example.com' "$MAIL_SINK_DIR"/*.eml 2>/dev/null || true; } | wc -l | tr -d ' '; }
for _ in $(seq 1 25); do [ "$(u404_mail)" = 0 ] || break; sleep 0.2; done # the sink writes a file a moment after the answer
expect "4.0.4: … the background job of a visit records one error event, the alert e-mail carries it" "$U404_GOT|$(u404_events interrupted)|$(u404_mail)$(u404q "SELECT chyba FROM ka_posta WHERE komu = 'u404@example.com' AND odeslano IS NULL")" \
  "the update to $U404_B was cut off, reported/the update to $U404_B was cut off/sent 1|1|1"
curl -s -b "$JAR" -o "$U404_DIR/status.html" "$U404/admin.php?module=status"; curl -s -b "$JAR" -o "$U404_DIR/backups.html" "$U404/admin.php?module=settings&tab=backups"
expect "4.0.4: … System status and Backups and updates name both versions and say to run the update again; the update is offered" \
  "$(grep -c 'Nedokončená aktualizace' "$U404_DIR/status.html" | sed 's/^[1-9][0-9]*$/row/')/$(grep -c "Aktualizaci z verze $U404_A na verzi $U404_B .*Spusťte aktualizaci znovu" "$U404_DIR/backups.html")/$(grep -c "name=\"verze\" value=\"$U404_B\"" "$U404_DIR/backups.html" | sed 's/^[1-9][0-9]*$/offered/')" "row/1/offered"
expect "4.0.4: … the administration does not run the migration of the unfinished release" "$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")/$(u404q "SHOW TABLES LIKE 'ka_u404_b'")" "$LAST_MIGRATION/"
# the daily clean-up: leftovers older than a day go, the originals the note names stay, nothing while an update runs
find "$U404_SITE/storage/cache" -maxdepth 1 -name 'aktualizace-*' -exec touch -t "$(site_time '-2 days' YmdHi)" {} +
mkdir "$U404_SITE/storage/cache/aktualizace-0123abcd" "$U404_SITE/storage/cache/aktualizace-moje"; touch -t "$(site_time '-2 days' YmdHi)" "$U404_SITE/storage/cache/aktualizace-moje"
U404_GOT=$(cd "$U404_SITE" && php -r 'require "system/bootstrap.php"; $l = Kaleta\Core\Updater::takeLock(); $held = fopen("storage/cache/aktualizace.zamek", "c"); echo Kaleta\Core\InterruptedUpdate::cleanUp(), "/"; Kaleta\Core\Updater::letLockGo($l); echo Kaleta\Core\InterruptedUpdate::cleanUp();')
expect "4.0.4: … the clean-up deletes the old work folder and package; a young folder, a foreign name and the originals stay; nothing while an update runs" \
  "$U404_GOT|$(cd "$U404_SITE/storage/cache" && ls -d aktualizace-* | sed 's/[0-9a-f]\{8\}-puvodni/X-puvodni/' | LC_ALL=C sort | tr '\n' ' ')" "0/2|aktualizace-0123abcd aktualizace-X-puvodni aktualizace-moje "
rm -rf "$U404_SITE/storage/cache/aktualizace-0123abcd" "$U404_SITE/storage/cache/aktualizace-moje"
# … and the administrator runs the update again, with the check after it
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$U404/admin.php?module=settings&tab=backups"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$U404/admin.php?module=settings&action=update" -d "_csrf=$(csrf)" -d "verze=$U404_B"
expect "4.0.4: the administrator's second run completes: exactly release B, the migration, no note, no leftovers" "$(u404_site)|$(u404q "SHOW TABLES LIKE 'ka_u404_b'")|$(curl -s -o /dev/null -w '%{http_code}' "$U404/")" "$U404_B|B|no note|0|open|ka_u404_b|200"
curl -s -b "$JAR" -o "$U404_DIR/status.html" "$U404/admin.php?module=status"
expect "4.0.4: … and nothing is reported any more" "$(grep -c 'Nedokončená aktualizace' "$U404_DIR/status.html")/$(u404_job update_check)" "0/nothing to do"

# the second run fails: back to the last COMPLETE version – not to the mix the second run found
u404_reset; U404_GOT=$(u404_install "$U404_B" system/src/Front/Seo.php); U404_GOT="$U404_GOT|$(u404_site)|$(u404_install "$U404_C")"
expect "4.0.4: killed, then another release fails: the rollback returns exactly release A (files of both releases gone)" "$U404_GOT|$(u404_site)" "killed|$U404_A|mix|files|3|lock|refused|$U404_A|A|no note|2|open"
# the second run is killed too, the third fails
u404_reset; U404_GOT="$(u404_install "$U404_B" system/src/Core/Clock.php)/$(u404_install "$U404_C" system/src/Core/Slug.php)/$(u404_install "$U404_C")"
expect "4.0.4: killed twice in two releases, the third run fails: still exactly release A" "$U404_GOT|$(u404_site | cut -d'|' -f1-3)" "killed/killed/refused|$U404_A|A|no note"

# a server with a time limit: the next run does not write again what is there already (the kill point is never reached)
u404_reset; U404_GOT="$(u404_install "$U404_B" system/src/Core/Clock.php)/$(u404_install "$U404_B" system/src/Core/Clock.php)"
expect "4.0.4: the next run goes on where the first one was cut off" "$U404_GOT|$(u404_site | cut -d'|' -f1-3)" "killed/ok|$U404_B|B|no note"
# 4.0.10 (U2): a host whose PHP file cache never looks at the files again (opcache.validate_timestamps=0, common on managed
# hosting) still runs release B's bootstrap.php – its KALETA_VERSION and the KALETA_DB_VERSION B raised – after the files went back
# to A and a major update was cut off. A visit (Front\Kernel migrates up to KALETA_DB_VERSION) and the administration (up to the
# files on disk) must both see the version on disk. One process: the cache it fills is the one it serves from
if php -r 'exit(extension_loaded("Zend OPcache") ? 0 : 1);'; then
  U404_FROZEN="http://127.0.0.1:$((PORT + 13))"
  (cd "$U404_SITE" && exec php -d opcache.enable=1 -d opcache.validate_timestamps=0 -d opcache.file_update_protection=0 -S "${U404_FROZEN#http://}" system/dev-router.php > "$U404_DIR/frozen.log" 2>&1) & U404_FROZEN_PID=$!
  for _ in $(seq 1 50); do curl -s -o /dev/null "$U404_FROZEN/image/web.css" && break; sleep 0.2; done
  U404_GOT="$(curl -s -o /dev/null -w '%{http_code}' "$U404_FROZEN/")/$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$U404_FROZEN/admin.php")/$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$U404_FROZEN/admin.php?module=status")"
  u404_reset; U404_GOT="$U404_GOT/$(u404_install "$U404_D" system/src/Core/Migration.php)"; rm -f "$U404_SITE/storage/udrzba.lock"
  U404_GOT="$U404_GOT/$(curl -s -o /dev/null -w '%{http_code}' "$U404_FROZEN/")/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")$(u404q "SHOW TABLES LIKE 'ka_u404_d'")"
  U404_GOT="$U404_GOT/$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$U404_FROZEN/admin.php")/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")$(u404q "SHOW TABLES LIKE 'ka_u404_d'")"
  curl -s -b "$JAR" -o "$U404_DIR/status.html" "$U404_FROZEN/admin.php?module=status"
  expect "4.0.10: a frozen PHP file cache that still runs release B: neither a visit nor the administration runs the migrations of a half-copied major update, System status (still release B's code) says so" \
    "$U404_GOT/$(grep -c "admin.css?v=$U404_B" "$U404_DIR/status.html" | sed 's/^[1-9][0-9]*$/B/')/$(grep -c 'Nedokončená aktualizace' "$U404_DIR/status.html" | sed 's/^[1-9][0-9]*$/row/')" \
    "200/200/200/killed/200/$LAST_MIGRATION/200/$LAST_MIGRATION/B/row"
  kill "$U404_FROZEN_PID" 2>/dev/null || true; await_pids "$U404_FROZEN_PID" 2>/dev/null || true
  u404q "UPDATE ka_nastaveni SET hodnota = REPLACE(hodnota, ',9998-u404-data', '') WHERE promenna = 'data_migrations'" # when it failed: the steps below start clean
else
  echo "  --     4.0.10: a frozen PHP file cache – this PHP has no OPcache"
fi
# … and a rollback cut off before it put system/bootstrap.php back (the release that failed is still the version on disk): the
# administration does not run that release's migration – the one that just failed – while the update is going back
u404_reset; U404_GOT=$(u404_install "$U404_C" back:system/bootstrap.php)
sed -i.bak -e "s/^const KALETA_VERSION = '.*';/const KALETA_VERSION = '$U404_C';/" -e 's/^const KALETA_DB_VERSION = [0-9]*;/const KALETA_DB_VERSION = 9999;/' "$U404_SITE/system/bootstrap.php"; rm -f "$U404_SITE/system/bootstrap.php.bak"
U404_GOT="$U404_GOT/$(u404_site | cut -d'|' -f1,3)/$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$U404/admin.php")"
expect "4.0.10: a rollback cut off while the failed release is still on disk: the administration leaves its migration alone" \
  "$U404_GOT/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")/$([ -f "$U404_SITE/storage/cache/migrace-chyba" ] && echo tried || echo untouched)" \
  "killed/$U404_C|rollback/200/$LAST_MIGRATION/untouched"
# … the background job reports it with what to do (not "the database changes continue"); the administrator uploads the complete
# release C over FTP – the usual manual update – and deletes the maintenance mark (the rollback wrote it when it began, so until
# then nothing resumes). The FIRST administration request after that – here Backups and updates – sees the complete files and
# runs the migrations itself, so the page no longer asks for the upload (4.0.10: until then they waited for the job
# update_check, late in the order of the scheduler; 4.0.9 migrated on the first request); the job then removes the note. C's
# migration fails only for want of its table – here it is there. The killed run's work folder and package stay for the daily
# clean-up (2), as after any killed run; the originals the note named go with it
U404_GOT="$(u404_job update_check)/$(u404q "SELECT COUNT(*) FROM ka_events WHERE type = 'update.interrupted' AND message LIKE '%během vracení webu na verzi $U404_A%verze $U404_A nebo verze $U404_C%'")"
# … while the files are still a mix (here release A's Slug.php among C's files, as a rollback that got further leaves them),
# deleting the mark alone resumes nothing: the administration compares every core file (resumable() → filesMatch()), stays in
# the rollback, leaves C's migration alone and still asks for the upload. The mark goes back for the steps below; the upload
# of C puts its Slug.php back
tar -xf "$U404_DIR/a.tar" -C "$U404_SITE" ./system/src/Core/Slug.php
[ -f "$U404_SITE/storage/udrzba.lock" ] && mv "$U404_SITE/storage/udrzba.lock" "$U404_DIR/udrzba.lock.aside" || echo "  CHYBA  no maintenance mark of the rollback"
curl -s -b "$JAR" -o "$U404_DIR/backups-mix.html" "$U404/admin.php?module=settings&tab=backups"
U404_MIX="$(u404_site | cut -d'|' -f3)/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")/$([ -f "$U404_SITE/storage/cache/migrace-chyba" ] && echo tried || echo untouched)/$({ grep -c "Nahrajte přes FTP soubory verze $U404_A nebo verze $U404_C" "$U404_DIR/backups-mix.html" || true; })"
mv "$U404_DIR/udrzba.lock.aside" "$U404_SITE/storage/udrzba.lock"
expect "4.0.10: … the mark deleted while the files are still a mix: the administration does not resume, the page still asks for the upload" \
  "$U404_MIX" "rollback/$LAST_MIGRATION/untouched/1"
(cd "$U404_SITE" && php -r '$zip = new ZipArchive(); $zip->open($argv[1]); $zip->extractTo("."); $zip->close();' -- "$U404_DIR/channel/$U404_C.zip")
U404_GOT="$U404_GOT/$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$U404/admin.php")/$(u404_site | cut -d'|' -f3)/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")"
rm -f "$U404_SITE/storage/udrzba.lock"; u404q "CREATE TABLE ka_u404_no_such_table (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB"
curl -s -b "$JAR" -o "$U404_DIR/backups.html" "$U404/admin.php?module=settings&tab=backups"
U404_GOT="$U404_GOT/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")/$(u404_site | cut -d'|' -f3)/$(grep -c "během vracení webu na verzi $U404_A" "$U404_DIR/backups.html")/$(u404_events interrupted)"
U404_GOT="$U404_GOT/$(u404_job update_check)|$(u404_site | cut -d'|' -f1,3-5)|$(u404_events applied)"
expect "4.0.10: … and the way out: the complete release C uploaded over FTP and the mark deleted – the first administration request runs the migrations, the job removes the note" \
  "$U404_GOT" "the update to $U404_C was cut off, reported/1/200/rollback/$LAST_MIGRATION/9999/database/0/1/the update to $U404_C needs nothing more|$U404_C|no note|2|open|1"
u404q "DROP TABLE IF EXISTS ka_u404_no_such_table"
# 4.0.12: an update A→C cut off after C's migration was copied, then the in-between release B uploaded over FTP – which overwrites
# but never deletes, so C's 9999 stays in the folder. B's code runs only its own migrations (up to the KALETA_DB_VERSION its
# system/bootstrap.php says), and once B is complete the job removes what the cut-off C added. Here C's 9999 would SUCCEED if run
u404_reset; u404q "CREATE TABLE ka_u404_no_such_table (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB"
U404_GOT=$(u404_install "$U404_C" system/src/Core/Slug.php)
(cd "$U404_SITE" && php -r '$zip = new ZipArchive(); $zip->open($argv[1]); $zip->extractTo("."); $zip->close();' -- "$U404_DIR/channel/$U404_B.zip"); rm -f "$U404_SITE/storage/udrzba.lock"
U404_GOT="$U404_GOT/$([ -f "$U404_SITE/system/sql/migrace/9999-u404.sql" ] && echo "C's 9999 on disk")/$(curl -s -o /dev/null -w '%{http_code}' "$U404/")/$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$U404/admin.php")"
curl -s -b "$JAR" -o "$U404_DIR/status.html" "$U404/admin.php?module=status"
expect "4.0.12: killed A→C, then release B uploaded over FTP: a visit and the administration run B's migration and leave C's alone, System status says up to date" \
  "$U404_GOT/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")/$(u404q "SHOW TABLES LIKE 'ka_u404_b'")/$(u404q "SHOW COLUMNS FROM ka_u404_no_such_table LIKE 'x'")/$([ -f "$U404_SITE/storage/cache/migrace-chyba" ] && echo tried || echo untouched)/$(grep -c 'aktuální (verze 9998)' "$U404_DIR/status.html")" \
  "killed/C's 9999 on disk/200/200/9998/ka_u404_b//untouched/1"
U404_GOT="$(u404_job update_check)|$(u404_site | cut -d'|' -f1,3,5)|$([ -e "$U404_SITE/system/sql/migrace/9999-u404.sql" ] && echo 9999 || echo -)/$([ -e "$U404_SITE/image/u404-added-c.txt" ] && echo added-c || echo -)/$([ -e "$U404_SITE/image/u404-added-b.txt" ] && echo added-b || echo -)"
expect "4.0.12: … the job finds release B complete: the files the cut-off C added go (its migration too), B's stay, the note goes" "$U404_GOT" "the update to $U404_C needs nothing more|$U404_B|no note|open|-/-/added-b"
# the database ahead of the files (an older release uploaded after a newer one's migrations ran): nothing runs, nothing breaks,
# System status says it as it is – no warning, there is nothing to do
u404q "UPDATE ka_nastaveni SET hodnota = '9999' WHERE promenna = 'db_version'"
U404_GOT="$(curl -s -o /dev/null -w '%{http_code}' "$U404/")/$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$U404/admin.php")/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")"
curl -s -b "$JAR" -o "$U404_DIR/status.html" "$U404/admin.php?module=status"
expect "4.0.12: … the database ahead of release B: the site and the administration run, db_version stays, System status says so without a warning" \
  "$U404_GOT/$(grep -c 'verze 9999 – novější než toto vydání (9998); není co dělat' "$U404_DIR/status.html")" "200/200/9999/1"
u404q "UPDATE ka_nastaveni SET hodnota = '9998' WHERE promenna = 'db_version'"
expect "4.0.12: … and C's own update still brings its migration" "$(u404_install "$U404_C")/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")/$(u404q "SHOW COLUMNS FROM ka_u404_no_such_table LIKE 'x'" | cut -f1)" "ok/9999/x"
u404q "DROP TABLE IF EXISTS ka_u404_no_such_table"
# the next MAJOR version: nobody runs its migrations from a half-copied release, and they do not refuse its next run
u404_reset; U404_GOT=$(u404_install "$U404_D" system/src/Core/Migration.php); rm -f "$U404_SITE/storage/udrzba.lock"
U404_GOT="$U404_GOT/$(curl -s -o /dev/null -w '%{http_code}' "$U404/")"; curl -s -b "$JAR" -o /dev/null "$U404/admin.php"
U404_GOT="$U404_GOT/$(u404q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")$(u404q "SHOW TABLES LIKE 'ka_u404_d'")"
# what to read when it fails (4.0.10, CI 12 Dec): the note, the update events and the server's last lines before the next run
U404_SEEN="note: $(cat "$U404_SITE/storage/cache/aktualizace.stav" 2>/dev/null || echo none) · on disk: $(sed -n "s/^const KALETA_VERSION = '\(.*\)';/\1/p" "$U404_SITE/system/bootstrap.php") · events: $(u404q "SELECT GROUP_CONCAT(CONCAT(type, ' ', created_at) ORDER BY id SEPARATOR '; ') FROM ka_events WHERE type LIKE 'update.%'")"
U404_GOT="$U404_GOT/$(u404_install "$U404_D")"
U404_GOT="$U404_GOT|$(u404_site | cut -d'|' -f1,3)|$(u404q "SELECT GROUP_CONCAT(id) FROM ka_u404_d")"; U404_WANT="killed/200/$LAST_MIGRATION/ok|$U404_D|no note|1"
expect "4.0.4: a major update killed after its migrations were copied: neither a visit nor the administration runs them, the next run completes" "$U404_GOT" "$U404_WANT"
if [ "$U404_GOT" != "$U404_WANT" ]; then echo "         $U404_SEEN"; echo "         the last lines of the U404 server:"; { grep -v ' Accepted$\| Closing$' "$U404_DIR/server.log" || true; } | tail -n 15 | sed 's/^/           /'; fi
u404q "UPDATE ka_nastaveni SET hodnota = REPLACE(hodnota, ',9998-u404-data', '') WHERE promenna = 'data_migrations'"
# the maintenance mark of an OLDER rollback (3.19.1): the originals are that mix, so a clean return to them keeps the mark …
u404_reset; echo '// an older mix' >> "$U404_SITE/system/src/Front/Seo.php"; printf 'kaleta-restore-failed\nan older mix\n' > "$U404_SITE/storage/udrzba.lock"
U404_GOT="$(u404_install "$U404_B" system/src/Core/Clock.php)/$(u404_install "$U404_C")"
expect "4.0.4: an older mix with its maintenance mark, killed, then failed: the mix is back and so is its mark" \
  "$U404_GOT|$(tail -n 1 "$U404_SITE/system/src/Front/Seo.php")|$(tail -n 1 "$U404_SITE/storage/udrzba.lock")|$(u404_site | cut -d'|' -f1,3)" "killed/refused|// an older mix|an older mix|$U404_A|no note"
# … and the mark of the cut-off rollback itself goes with the mix, also when another try was cut off in between
u404_reset; U404_GOT="$(u404_install "$U404_C" back:system/bootstrap.php)/$(u404_install "$U404_B" system/src/Core/Clock.php)/$(u404_install "$U404_C")"
expect "4.0.4: killed while going back, killed while copying, then failed: exactly release A, open" "$U404_GOT|$(u404_site | cut -d'|' -f1-3,5)" "killed/killed/refused|$U404_A|A|no note|open"

# every other point. While the site says the old version, the next run of the update completes it …
for U404_POINT in start .htaccess image/u404-added-b.txt system/soubory.json; do
  u404_reset; U404_GOT="$(u404_install "$U404_B" "$U404_POINT")/$(u404_site | cut -d'|' -f1,3)/$(u404_install "$U404_B")"
  expect "4.0.4: killed at $U404_POINT: the old version stays, the next run completes the update" "$U404_GOT|$(u404_site | cut -d'|' -f1-3)|$(u404_events applied)" "killed/$U404_A|files/ok|$U404_B|B|no note|1"
done
# … nothing written yet: the site is complete, the job removes the note without an alarm
u404_reset; U404_GOT="$(u404_install "$U404_B" start)/$(u404_job update_check)"
expect "4.0.4: killed before the first file: the job finds release A complete and removes the note, no event" "$U404_GOT|$(u404_site | cut -d'|' -f1-3)|$(u404_events interrupted)" "killed/the update to $U404_B needs nothing more|$U404_A|A|no note|0"
# … once the new version is there, a visit (or the administration) migrates the database and the job finishes the rest
for U404_POINT in system/bootstrap.php database check; do
  u404_reset; U404_GOT=$(u404_install "$U404_B" "$U404_POINT"); rm -f "$U404_SITE/storage/udrzba.lock"
  U404_GOT="$U404_GOT/$(curl -s -o /dev/null -w '%{http_code}' "$U404/")"; curl -s -b "$JAR" -o /dev/null "$U404/admin.php"
  U404_GOT="$U404_GOT/$(u404_job update_check)"
  expect "4.0.4: killed at $U404_POINT: the new version finishes by itself" "$U404_GOT|$(u404_site | cut -d'|' -f1-3)|$(u404q "SHOW TABLES LIKE 'ka_u404_b'")|$(u404_events applied)/$(u404_events interrupted)" \
    "killed/200/the update to $U404_B needs nothing more|$U404_B|B|no note|ka_u404_b|1/0"
done
# … killed while going back: the old version first, the maintenance page stays (3.19.1), the next update completes and opens the site
u404_reset; U404_GOT=$(u404_install "$U404_C" back:system/bootstrap.php); touch -t "$(site_time '-11 minutes' YmdHi)" "$U404_SITE/storage/udrzba.lock"
U404_GOT="$U404_GOT/$(u404_site | cut -d'|' -f1-3)/$(curl -s -o /dev/null -w '%{http_code}' "$U404/")/$(u404_job update_check)/$(u404_install "$U404_B")"
expect "4.0.4: killed while going back: the next update completes (without the other release's failing migration) and opens the site" \
  "$U404_GOT|$(u404_site | cut -d'|' -f1-3,5)|$(u404_events interrupted)|$(curl -s -o /dev/null -w '%{http_code}' "$U404/")" "killed/$U404_A|mix|rollback/503/the update to $U404_C was cut off, reported/ok|$U404_B|B|no note|open|1|200"
# … killed when only the files the release added were left: the job removes them and opens the site
u404_reset; U404_GOT=$(u404_install "$U404_C" back:system/src/Core/Slug.php); U404_GOT="$U404_GOT/$(u404_site | cut -d'|' -f1-3)/$(u404_job update_check)"
expect "4.0.4: killed while going back, every file of release A back: the job removes the added files and opens the site" \
  "$U404_GOT|$(u404_site | cut -d'|' -f1-3,5)|$(curl -s -o /dev/null -w '%{http_code}' "$U404/")" "killed/$U404_A|mix|rollback/the update to $U404_C needs nothing more|$U404_A|A|no note|open|200"

# 4.0.12: a rollback the host killed keeps visitors on the maintenance page for good (the mark it wrote first), and every request
# but admin.php got that page – the cron address too, so nobody was told. Now the cron address (with its token) runs the two
# reporting jobs and nothing else, at most every five minutes: the event and the alert e-mail (only with alert e-mails on)
U404_STAMP="$U404_SITE/storage/cache/udrzba-hlaseni"
u404_cron() { curl -s -w '|%{http_code}' "$U404/${2:-ulohy}?token=$1" | sed 's/^MAINTENANCE [^ ]* /MAINTENANCE /' | tr -d '\n'; }
u404_runs() { u404q "SELECT COALESCE(SUM(runs), 0) FROM ka_jobs"; }
u404_reset; U404_GOT=$(u404_install "$U404_C" back:system/bootstrap.php)
u404q "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $MAIL_SINK_VALUES, ('tasks_token', 'u404-cron'), ('tasks_last_run', '7'), ('alerts_enabled', '1'), ('alerts_email', 'u404@example.com'), ('alerts_last_sent', '0'), ('alerts_cursor', (SELECT COALESCE(MAX(id), 0) FROM ka_events e))" > /dev/null
rm -f "$U404_STAMP"; U404_MAILS=$(u404_mail); U404_RUNS=$(u404_runs)
U404_GOT="$U404_GOT/$(u404_cron u404-cron)"
for _ in $(seq 1 25); do [ "$(u404_mail)" = "$U404_MAILS" ] || break; sleep 0.2; done
expect "4.0.12: a killed rollback, the cron address: the maintenance answer reports it once and e-mails it, runs no other job, migrates nothing, the site stays in maintenance" \
  "$U404_GOT|$(u404_events interrupted)/$(u404q "SELECT COUNT(*) FROM ka_events WHERE type = 'update.interrupted' AND message LIKE '%návštěvníci proto vidí stránku údržby%'")|$(( $(u404_mail) - U404_MAILS ))|$(u404_site | cut -d'|' -f1,3,5)|$(u404q "SELECT GROUP_CONCAT(hodnota ORDER BY promenna SEPARATOR '/') FROM ka_nastaveni WHERE promenna IN ('db_version', 'tasks_last_run')")|$(( $(u404_runs) - U404_RUNS ))" \
  "killed/MAINTENANCE update_check: the update to $U404_C was cut off, reported, alerts: sent 1|503|1/1|1|$U404_A|rollback|lock|$LAST_MIGRATION/7|0"
touch -t "$(site_time '-6 minutes' YmdHi)" "$U404_STAMP"; U404_GOT="$(u404_cron u404-cron)"; U404_GOT="$U404_GOT/$(u404_cron u404-cron | grep -c '<h1')"
expect "4.0.12: … five minutes later once more, with nothing new to report; at once again the maintenance page" "$U404_GOT|$(u404_events interrupted)|$(( $(u404_mail) - U404_MAILS ))" \
  "MAINTENANCE update_check: the update to $U404_C was cut off, alerts: nothing new|503/1|1|1"
touch -t "$(site_time '-6 minutes' YmdHi)" "$U404_STAMP"; U404_GOT="$(u404_cron wrong | grep -c '<h1')/$(find "$U404_STAMP" -mmin +4 | wc -l | tr -d ' ')/$(u404_cron u404-cron tasks | head -c 11)"
expect "4.0.12: … a wrong token gets the maintenance page and leaves the clock alone; the English address /tasks answers too" "$U404_GOT" "1/1/MAINTENANCE"
expect "4.0.12: … the dashboard says first that visitors see the maintenance page" \
  "$(curl -s -b "$JAR" "$U404/admin.php" | grep -c 'Dřívější aktualizace nedokázala vrátit všechny soubory, proto návštěvníci vidí stránku údržby')" "1"
# an update running right now (a fresh lock, no mark): the cron address gets the maintenance page and nothing runs
u404_reset; U404_GOT="$(u404_install "$U404_B" system/src/Core/Clock.php)/$(u404_cron u404-cron | grep -c '<h1')"
expect "4.0.12: a plain update lock: the cron address gets the maintenance page, reports nothing" "$U404_GOT/$([ -e "$U404_STAMP" ] && echo stamp || echo -)/$(u404_events interrupted)" "killed/1/-/0"
# a killed rollback whose every original is back: the cron address opens the site (the job's existing way out, now reachable)
u404_reset; U404_GOT="$(u404_install "$U404_C" back:system/src/Core/Slug.php)/$(u404_cron u404-cron | sed 's/, alerts: [^|]*//')"
expect "4.0.12: a killed rollback with release A complete again: the cron address removes what C added and opens the site" \
  "$U404_GOT|$(curl -s -o /dev/null -w '%{http_code}' "$U404/")|$(u404_site | cut -d'|' -f1-3,5)|$([ -e "$U404_STAMP" ] && echo stamp || echo -)" \
  "killed/MAINTENANCE update_check: the update to $U404_C needs nothing more|503|200|$U404_A|A|no note|open|-"
# … but a third release uploaded over FTP while the mark holds: its system/bootstrap.php arrived, one file is still C's. Nothing
# says which release the site is, so the cron address keeps the lock, the note and the originals; once every file is B's it opens
u404_unzip_b() { (cd "$U404_SITE" && php -r '$zip = new ZipArchive(); $zip->open($argv[1]); $zip->extractTo("."); $zip->close();' -- "$U404_DIR/channel/$U404_B.zip"); }
u404_reset; U404_GOT="$(u404_install "$U404_C" back:system/src/Core/Slug.php)"; u404_unzip_b; printf '// release C\n' >> "$U404_SITE/system/src/Core/Slug.php"; rm -f "$U404_STAMP"
U404_GOT="$U404_GOT/$(u404_cron u404-cron | sed 's/, alerts: [^|]*//')|$(u404_site | cut -d'|' -f1,3,5)|$(find "$U404_SITE/storage/cache" -maxdepth 1 -name 'aktualizace-*-puvodni' | wc -l | tr -d ' ')"
expect "4.0.12: a killed rollback, then release B uploaded while the mark holds and one file still C's: the cron address reports it and leaves the lock, the note and the originals" \
  "$U404_GOT" "killed/MAINTENANCE update_check: the update to $U404_C was cut off, reported|503|$U404_B|rollback|lock|1"
u404_unzip_b; rm -f "$U404_STAMP"
U404_GOT="$(u404_cron u404-cron | sed 's/, alerts: [^|]*//')|$(curl -s -o /dev/null -w '%{http_code}' "$U404/")|$(u404_site | cut -d'|' -f1,3,5)|$([ -e "$U404_SITE/image/u404-added-c.txt" ] && echo added-c || echo -)"
expect "4.0.12: … the upload complete: the next report finds every file B's, removes what C added and opens the site" \
  "$U404_GOT" "MAINTENANCE update_check: the update to $U404_C needs nothing more|503|200|$U404_B|no note|open|-"

# a note that cannot be read, or names a folder that is not the updater's, changes nothing on a working site
u404_reset; mkdir -p "$U404_SITE/storage/zalohy/u404"; echo keep > "$U404_SITE/storage/zalohy/u404/x"; U404_GOT=""
for U404_NOTE in '{"from":' '[]' "{\"from\":\"$U404_A\",\"to\":\"$U404_B\",\"folder\":\"../zalohy/u404\",\"time\":1,\"phase\":\"files\",\"created\":[\"config.php\"]}"; do
  printf '%s' "$U404_NOTE" > "$U404_SITE/storage/cache/aktualizace.stav"
  U404_GOT="$U404_GOT$(curl -s -o /dev/null -w '%{http_code}' "$U404/")/$(curl -s -b "$JAR" "$U404/admin.php?module=status" | grep -c 'Nedokončená aktualizace')/$(u404_job update_check) "
done
expect "4.0.4: an unreadable note or one with a foreign folder is ignored and removed" "$U404_GOT$(u404_site)|$(cat "$U404_SITE/storage/zalohy/u404/x")" \
  "200/0/an unreadable note removed 200/0/an unreadable note removed 200/0/an unreadable note removed $U404_A|A|no note|0|open|keep"

kill $(pgrep -P "$RACE2_PID") 2>/dev/null || true; kill "$RACE2_PID" "$U404_CHANNEL_PID" 2>/dev/null || true; # the workers first, they outlive their parent
await_pids "$RACE2_PID" "$U404_CHANNEL_PID" 2>/dev/null || true; RACE2_PID=
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$U404_DB\`"; rm -rf "$U404_DIR"
