echo "== 4.0.4 REL-3, REL-6: one file that cannot be uploaded no longer stops the off-site copy, a dead target uses up no tries; a visitor who waits does not wait for uploads"
R6120_KEYS="'remote_backup', 'backup_host', 'backup_user', 'backup_password', 'backup_folder', 'backup_region', 'backup_test_url', 'backup_media', 'remote_backup_status', 'remote_media_status', 'remote_private_status', 'private_sync_check', 'media_sync_check', 'backup_key_confirmed', 'tasks_last_run'"
background_jobs hold; background_jobs settle # only the runs of this section copy anything
sq "DROP TABLE IF EXISTS ka_r6120_backup; CREATE TABLE ka_r6120_backup AS SELECT * FROM ka_nastaveni WHERE promenna IN ($R6120_KEYS)" > /dev/null
R6120_STORE="$WORK/web/storage/zalohy"; mkdir -p "$WORK/r6120-aside"
for f in "$R6120_STORE/media-kopie.json" "$R6120_STORE/private-kopie.json" "$WORK/web/storage/backup-key.php"; do [ -f "$f" ] && mv "$f" "$WORK/r6120-aside/"; done

# a fake S3: refuses the names with the word in "refuse" (400; no hexadecimal word – a random suffix of an upload once was "bad98a"), everything while "refuse-all" is there (403) or "busy" is there (503)
R6120_PORT=$((PORT + 24)); R6120_S3="$WORK/s3-r6120"; mkdir -p "$R6120_S3"; printf 'nope\n' > "$R6120_S3/refuse"
cat > "$R6120_S3/router.php" <<'PHP'
<?php
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$refuse = trim((string) @file_get_contents(__DIR__ . '/refuse'));
$code = match (true) { is_file(__DIR__ . '/busy') => 503, is_file(__DIR__ . '/refuse-all') => 403, $_SERVER['REQUEST_METHOD'] === 'PUT' && $refuse !== '' && str_contains(basename($path), $refuse) => 400, default => 200 };
file_put_contents(__DIR__ . '/requests.log', $_SERVER['REQUEST_METHOD'] . ' ' . $path . ' ' . $code . "\n", FILE_APPEND);
http_response_code($code);
if ($code !== 200) { echo '<Error><Code>Refused</Code><Message>Not taken: ' . htmlspecialchars($path) . ' for AKIDR6120</Message></Error>'; }
return true;
PHP
r6120_s3() { (cd "$R6120_S3" && exec php -S "127.0.0.1:$R6120_PORT" router.php > /dev/null 2>&1) & R6120_PID=$!
  for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$R6120_PORT/ping" && break; sleep 0.2; done; }
r6120_s3
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('remote_backup', 's3'), ('backup_host', 's3.example.com'), ('backup_user', 'AKIDR6120'), ('backup_folder', 'r6120'), ('backup_region', 'eu-central-1'),
  ('backup_test_url', 'http://127.0.0.1:$R6120_PORT'), ('backup_media', '1'), ('remote_backup_status', '2026-12-07 03:00|ok'), ('remote_media_status', ''), ('remote_private_status', ''), ('tasks_last_run', UNIX_TIMESTAMP())" > /dev/null
app_db_settings_php '$s->set("backup_password", "tajne-r6120"); Kaleta\Core\RecoveryKey::confirm($s, Kaleta\Core\RecoveryKey::ensure());' > /dev/null
r6120_media() { : > "$R6120_S3/requests.log"; app_db_settings_php 'echo Kaleta\Core\RemoteBackup::syncMedia($s, 60) === null ? "done" : "error";'; }
r6120_status() { setting_plain "$1" | cut -d'|' -f2-; }
r6120_events() { sq "SELECT COUNT(*) FROM ka_events WHERE type = 'backup.failed' AND data LIKE '%\"$1\":true%'"; }
# r6120_notes <manifest> <text in the path>: copied|tries of the first such file
r6120_notes() { php -r '$m = json_decode((string) file_get_contents($argv[1]), true); $has = fn (array $l): array => array_filter($l, fn ($p) => str_contains((string) $p, $argv[2]), ARRAY_FILTER_USE_KEY);
  echo count($has($m["soubory"] ?? [])), "|", implode(",", array_column($has($m["nezkopirovano"] ?? []), "pokusu"));' -- "$R6120_STORE/$1-kopie.json" "$2"; }
R6120_DIR="$WORK/web/media/0r6120"; mkdir -p "$R6120_DIR"
echo a > "$R6120_DIR/a-nope.txt"; echo b > "$R6120_DIR/b-nope.txt"; echo z > "$R6120_DIR/z-good.txt"
R6120_FILES=$(app_db_php 'echo count(Kaleta\Core\SiteExport::mediaFiles());'); R6120_BEFORE=$(r6120_events media)

# --- the refused files come first in the list, everything after them is copied all the same
R6120_RUN=$(r6120_media)
expect "REL-3: two refused files are first in the queue and every other file is copied in the same run" \
  "$R6120_RUN|$(grep -c '^PUT /r6120/media/.* 200$' "$R6120_S3/requests.log")|$(r6120_notes media nope)|$(r6120_status remote_media_status | cut -d'|' -f2)" "error|$((R6120_FILES - 2 + 1))|0|1,1|2"
expect "REL-3: the tiny test file that proved the storage works is deleted again" "$(grep -c '^\(PUT\|DELETE\) /r6120/media/kaleta-check.tmp 200$' "$R6120_S3/requests.log")" "2"
r6120_media > /dev/null; R6120_RUN=$(r6120_media)
expect "REL-3: after three tries they are given up – nothing waits, the status says so, one backup.failed event in all" \
  "$R6120_RUN|$(r6120_notes media nope)|$(r6120_status remote_media_status)|$(($(r6120_events media) - R6120_BEFORE))" "done|0|3,3|ok, 2 file(s) could not be copied|0|1"
R6120_RUN=$(r6120_media); expect "REL-3: the next run leaves them out – no request to the storage, the status stays" "$R6120_RUN|$(wc -l < "$R6120_S3/requests.log" | tr -d ' ')|$(r6120_status remote_media_status)" "done|0|ok, 2 file(s) could not be copied|0"
check "REL-3: Settings → Backups names the first file" 200 "/admin.php?module=settings&tab=backups" "nezkopírované soubory: 2, první je media/0r6120/a-nope.txt"
r6120_health() { app_db_php 'foreach (Kaleta\Core\Language::runWith("en", fn () => Kaleta\Core\Health::checks($app), "admin-") as $c) { if (str_contains($c["info"], $a[0])) { echo $c["stav"], ";"; } }' "$1"; }
expect "REL-3: System status warns and the console hears failing, though the database copy is fine" \
  "$(r6120_health 'media: 2 file(s) could not be copied')|$(app_db_settings_php 'echo Kaleta\Fleet\Heartbeat::offsite($s, "confirmed")["status"];')" "varovani;|failing"

# --- a changed file is tried again at once; "Create backup now" tries the given-up ones too
echo changed > "$R6120_DIR/a-nope.txt"; r6120_media > /dev/null
expect "REL-3: a given-up file that changed is tried again, the other one is not" "$(grep -c 'a-nope.txt 400$' "$R6120_S3/requests.log")|$(grep -c 'b-nope.txt' "$R6120_S3/requests.log" || true)|$(r6120_notes media nope)" "1|0|0|3,1"
: > "$R6120_S3/refuse"; proof_fresh; TOKEN=$(admin_csrf 'module=settings&tab=backups')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=backup" -d "_csrf=$TOKEN"
expect "REL-3: the storage takes them now – Create backup now copies both and the copy is complete" "$(r6120_notes media nope)|$(r6120_status remote_media_status)|$(($(r6120_events media) - R6120_BEFORE))" "2||ok|0|2"

# --- a given-up file is tried once more a day later: a storage that was nearly full for a while gets it without anybody's help
r6120_day_later() { php -r '$m = json_decode((string) file_get_contents($argv[1]), true); foreach ($m["nezkopirovano"] as &$n) { $n["kdy"] -= 86400; } unset($n); file_put_contents($argv[1], json_encode($m, JSON_UNESCAPED_SLASHES));' -- "$R6120_STORE/media-kopie.json"; }
echo nope > "$R6120_S3/refuse"; echo late > "$R6120_DIR/late-nope.txt"; for i in 1 2 3; do r6120_media > /dev/null; done
R6120_BEFORE=$(r6120_events media); r6120_day_later; R6120_RUN=$(r6120_media); R6120_TRIED=$(grep -c 'late-nope.txt 400$' "$R6120_S3/requests.log" || true); r6120_media > /dev/null
expect "REL-3: a day later a given-up file is tried once; still refused, it stays given up with no new event" \
  "$R6120_RUN|$R6120_TRIED|$(grep -c late-nope "$R6120_S3/requests.log" || true)|$(r6120_notes media late-nope)|$(r6120_status remote_media_status)|$(($(r6120_events media) - R6120_BEFORE))" "done|1|0|0|3|ok, 1 file(s) could not be copied|0|0"
r6120_day_later; touch "$R6120_S3/refuse-all"; r6120_media > /dev/null; R6120_RUN=$(r6120_media)
expect "REL-3: when the storage then takes nothing at all, it is a failure with one event, though a file was given up before" "$R6120_RUN|$(r6120_notes media late-nope)|$(r6120_status remote_media_status | sed 's/.*|//')|$(($(r6120_events media) - R6120_BEFORE))" "error|0|3|1|1"
rm "$R6120_S3/refuse-all"; : > "$R6120_S3/refuse"; r6120_media > /dev/null
expect "REL-3: the storage takes the given-up file now – the copy is complete without an administrator" "$(r6120_notes media late-nope)|$(r6120_status remote_media_status)" "1||ok|0"

# --- a target that takes nothing, is busy or cannot be reached: the run ends and no file loses a try
for i in 1 2 3 4 5 6 7; do echo "$i" > "$R6120_DIR/new-$i.txt"; done
touch "$R6120_S3/refuse-all"; for i in 1 2 3 4; do r6120_media > /dev/null; done
expect "REL-3: a target that refuses everything gets three files and the test file per run; after four runs no try is counted and all wait" \
  "$(grep -c '^PUT' "$R6120_S3/requests.log")|$(r6120_notes media new-)|$(r6120_status remote_media_status | grep -c '(kód 403\|(code 403')|$(r6120_status remote_media_status | sed 's/.*|//')" "4|0|0,0,0,0,0,0,0|1|7"
rm "$R6120_S3/refuse-all"; touch "$R6120_S3/busy"; r6120_media > /dev/null
expect "REL-3: a busy storage (503) ends the run after one file, not counted" "$(grep -c '^PUT' "$R6120_S3/requests.log")|$(r6120_notes media new-)" "1|0|0,0,0,0,0,0,0"
rm "$R6120_S3/busy"; kill "$R6120_PID" 2> /dev/null; wait "$R6120_PID" 2> /dev/null || true
for i in 1 2 3 4; do r6120_media > /dev/null; done
expect "REL-3: a storage that cannot be reached counts for no file; the secrets are in no status and no event" \
  "$(r6120_notes media new-)|$(r6120_status remote_media_status | sed 's/.*|//')|$(setting_plain remote_media_status | grep -c 'AKIDR6120\|tajne-r6120' || true)|$(sq "SELECT COUNT(*) FROM ka_events WHERE message LIKE '%AKIDR6120%' OR message LIKE '%tajne-r6120%'")" "0|0,0,0,0,0,0,0|7|0|0"
r6120_s3; : > "$R6120_S3/requests.log"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('media_sync_check', UNIX_TIMESTAMP() - 60), ('private_sync_check', UNIX_TIMESTAMP())" > /dev/null
app_db_settings_php 'Kaleta\Core\RemoteBackup::syncMediaInBackground($s, 60);' > /dev/null; R6120_EARLY=$(wc -l < "$R6120_S3/requests.log" | tr -d ' ')
sq "UPDATE ka_nastaveni SET hodnota = UNIX_TIMESTAMP() - 301 WHERE promenna = 'media_sync_check'" > /dev/null
app_db_settings_php 'Kaleta\Core\RemoteBackup::syncMediaInBackground($s, 60);' > /dev/null
expect "REL-3: the background waits five minutes after an error, then copies everything" "$R6120_EARLY|$(r6120_notes media new-)|$(r6120_status remote_media_status)" "0|7||ok|0"
if [ "$(id -u)" != 0 ]; then # root reads everything
  echo x > "$R6120_DIR/0-closed.txt"; chmod 000 "$R6120_DIR/0-closed.txt"; echo y > "$R6120_DIR/open.txt"; for i in 1 2 3; do r6120_media > /dev/null; done
  expect "REL-3: a file the site cannot read is given up and the next one is copied" "$(r6120_notes media 0-closed)|$(r6120_notes media /open.txt)|$(r6120_status remote_media_status)" "0|3|1||ok, 1 file(s) could not be copied|0"
  rm -f "$R6120_DIR/0-closed.txt"; r6120_media > /dev/null
  expect "REL-3: the file deleted from the site is no problem any more" "$(r6120_notes media 0-closed)|$(r6120_status remote_media_status)" "0||ok|0"
fi

# --- the private files share it; their names stay in Settings → Backups
R6120_PRIVATE="$WORK/web/storage/requests/0r6120"; mkdir -p "$R6120_PRIVATE"; echo p > "$R6120_PRIVATE/nope-novak.bin"; echo q > "$R6120_PRIVATE/ok.bin"; echo nope > "$R6120_S3/refuse"
R6120_BEFORE=$(r6120_events private); for i in 1 2 3; do app_db_settings_php 'Kaleta\Core\RemoteBackup::syncPrivate($s, 60);' > /dev/null; done
expect "REL-3: a private file refused three times is given up, the others are copied, one event" "$(r6120_notes private nope-novak)|$(r6120_notes private 0r6120/ok.bin)|$(r6120_status remote_private_status)|$(($(r6120_events private) - R6120_BEFORE))" "0|3|1||ok, 1 file(s) could not be copied|0|1"
check "REL-3: Settings → Backups names the private file to the administrator" 200 "/admin.php?module=settings&tab=backups" "první je storage/requests/0r6120/nope-novak.bin"
expect "REL-3: System status counts it; its name is in no check, event or status" \
  "$(r6120_health 'private files: 1 file(s) could not be copied')|$(r6120_health nope-novak)|$(sq "SELECT (SELECT COUNT(*) FROM ka_events WHERE CONCAT_WS(' ', message, data) LIKE '%nope-novak%') + (SELECT COUNT(*) FROM ka_nastaveni WHERE hodnota LIKE '%nope-novak%')")" "varovani;||0"

# --- REL-6: PHP on the command line cannot send an answer first, exactly like mod_php; the test server can (Notifications::answersFirst)
echo visit > "$R6120_DIR/visit.txt"; : > "$R6120_S3/requests.log"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('media_sync_check', '0'), ('private_sync_check', '0'), ('tasks_last_run', '0')" > /dev/null
sq "INSERT INTO ka_posta (komu, predmet, vytvoreno, pokusu, chyba, telo, dalsi_pokus) VALUES ('a@r6120.example', 'R6120', '$(site_time)', 0, '', '{\"text\":\"x\"}', '2020-01-01 00:00:00'), ('b@r6120.example', 'R6120', '$(site_time)', 0, '', '{\"text\":\"x\"}', '2020-01-01 00:00:00'), ('c@r6120.example', 'R6120', '$(site_time)', 0, '', '{\"text\":\"x\"}', '2020-01-01 00:00:00')" > /dev/null
sq "UPDATE ka_posta SET dalsi_pokus = dalsi_pokus + INTERVAL 1 DAY WHERE odeslano IS NULL AND predmet <> 'R6120'" > /dev/null # only these three are due
R6120_JOB=$(sq "SELECT runs FROM ka_jobs WHERE name = 'media_sync'")
background_jobs due; app_db_php 'Kaleta\Core\Notifications::runInBackground($app);' > /dev/null; background_jobs hold
expect "REL-6: where the visitor waits, a visit sends two e-mails and uploads no file" "$(sq "SELECT COUNT(*) FROM ka_posta WHERE predmet = 'R6120' AND pokusu > 0")|$(wc -l < "$R6120_S3/requests.log" | tr -d ' ')|$(sq "SELECT runs FROM ka_jobs WHERE name = 'media_sync'")" "2|0|$R6120_JOB"
expect "REL-6: System status says why cron is needed there and that new files are not copied" "$(r6120_health 'visitors wait for it')|$(r6120_health 'new files are not being copied')" "varovani;|varovani;"
expect "REL-6: where cron comes once an hour, the files are copied and System status does not say otherwise" "$(sq "UPDATE ka_nastaveni SET hodnota = UNIX_TIMESTAMP() - 3500 WHERE promenna = 'tasks_last_run'"; r6120_health 'visitors wait for it')|$(r6120_health 'new files are not being copied')" "varovani;|"
sq "UPDATE ka_nastaveni SET hodnota = UNIX_TIMESTAMP() - 90100 WHERE promenna = 'tasks_last_run'" > /dev/null
expect "REL-6: after a day without cron it does" "$(r6120_health 'new files are not being copied')" "varovani;"
expect "REL-6: without an off-site copy it says only the first" "$(sq "UPDATE ka_nastaveni SET hodnota = 'vypnuto' WHERE promenna = 'remote_backup'"; r6120_health 'visitors wait for it')|$(r6120_health 'new files are not being copied')" "varovani;|"
sq "UPDATE ka_nastaveni SET hodnota = 's3' WHERE promenna = 'remote_backup'; UPDATE ka_nastaveni SET hodnota = UNIX_TIMESTAMP() WHERE promenna = 'tasks_last_run'" > /dev/null
expect "REL-6: with cron running there is nothing to say" "$(r6120_health 'visitors wait for it')|$(r6120_health 'new files are not being copied')" "|"
background_jobs due; curl -s -o /dev/null "$B/"; background_jobs settle; background_jobs hold
expect "REL-6: where the answer goes first, a visit sends the mail and copies the files as before" "$(sq "SELECT COUNT(*) FROM ka_posta WHERE predmet = 'R6120' AND pokusu > 0")|$(grep -c 'media/0r6120/visit.txt 200$' "$R6120_S3/requests.log")" "3|1"
echo cron > "$R6120_DIR/cron.txt"; sq "UPDATE ka_nastaveni SET hodnota = '0' WHERE promenna = 'media_sync_check'" > /dev/null
app_db_php 'Kaleta\Core\Scheduler::run($app, "cron", 50.0);' > /dev/null
expect "REL-6: cron copies the files on such a server" "$(grep -c 'media/0r6120/cron.txt 200$' "$R6120_S3/requests.log")" "1"

# clean up
kill "$R6120_PID" 2> /dev/null || true; rm -rf "$R6120_DIR" "$R6120_PRIVATE" "$R6120_S3"; rm -f "$R6120_STORE/media-kopie.json" "$R6120_STORE/private-kopie.json" "$WORK/web/storage/backup-key.php"
[ -f "$WORK/r6120-aside/backup-key.php" ] && mv "$WORK/r6120-aside/backup-key.php" "$WORK/web/storage/"; for f in "$WORK"/r6120-aside/*.json; do [ -f "$f" ] && mv "$f" "$R6120_STORE/"; done; rm -rf "$WORK/r6120-aside"
sq "DELETE FROM ka_posta WHERE predmet = 'R6120'; UPDATE ka_posta SET dalsi_pokus = dalsi_pokus - INTERVAL 1 DAY WHERE odeslano IS NULL; DELETE FROM ka_nastaveni WHERE promenna IN ($R6120_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_r6120_backup; DROP TABLE ka_r6120_backup" > /dev/null
background_jobs resume
