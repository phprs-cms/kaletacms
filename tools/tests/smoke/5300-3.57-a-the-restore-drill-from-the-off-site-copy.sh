echo "== 3.57 A: the restore drill – site A uploads to the fake S3, a fresh site B restores the database and brings back the files"
# Site A is the suite's site; site B a fresh install (web357, its own database) that knows only the storage settings and the
# recovery key – as a new server after losing the hosting. The fake S3 stores what A uploads and answers listings and downloads.
S7_S3_PORT=$((PORT + 47)); S7="http://127.0.0.1:$((PORT + 48))"; S7_DB="${DB_NAME}_s357"; S7_JAR="$WORK/cookies-s357.txt"; S7_DATA="$WORK/s357/data/kaleta-drill/site-a"
s7q() { "${MYSQL[@]}" --default-character-set=utf8mb4 "$S7_DB" -N -e "$1"; }
mkdir -p "$WORK/s357/data"
cat > "$WORK/s357/router.php" <<'PHP'
<?php
// a fake S3: PUT stores the object, GET ?list-type=2 lists the keys with their sizes, GET serves an object, DELETE removes it
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);
$data = __DIR__ . '/data';
file_put_contents(__DIR__ . '/requests.log', $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'] . ' ' . (str_starts_with((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 'AWS4-HMAC-SHA256 ') ? 'signed' : 'unsigned') . "\n", FILE_APPEND);
if (str_contains($path, '..')) { http_response_code(400); return true; }
if ($_SERVER['REQUEST_METHOD'] === 'PUT') { @mkdir(dirname($data . $path), 0777, true); file_put_contents($data . $path, file_get_contents('php://input')); return true; }
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($q['list-type'])) {
    $root = $data . '/' . trim($path, '/');
    $xml = '<?xml version="1.0" encoding="UTF-8"?><ListBucketResult>';
    foreach (is_dir($root) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) : [] as $f) {
        $key = substr($f->getPathname(), strlen($root) + 1);
        // review 3.57 (2): one object listed smaller than it is – the download must stop at the listed size
        if (str_starts_with($key, (string) ($q['prefix'] ?? ''))) { $xml .= '<Contents><Key>' . htmlspecialchars($key, ENT_XML1) . '</Key><Size>' . (str_ends_with($key, 'liar-357.png') ? 10 : $f->getSize()) . '</Size></Contents>'; }
    }
    // review 3.57 (7): with the file "endless" every page says there is another one – the scan must stop and say so
    echo $xml . (is_file(__DIR__ . '/endless') ? '<IsTruncated>true</IsTruncated><NextContinuationToken>more</NextContinuationToken>' : '<IsTruncated>false</IsTruncated>') . '</ListBucketResult>'; return true;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') { if (is_file($data . $path)) { header('Content-Type: application/octet-stream'); readfile($data . $path); } else { http_response_code(404); echo '<Error><Code>NoSuchKey</Code></Error>'; } return true; }
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') { @unlink($data . $path); http_response_code(204); return true; }
http_response_code(400); return true;
PHP
(cd "$WORK/s357" && exec php -S "127.0.0.1:$S7_S3_PORT" router.php > /dev/null 2>&1) & S7_S3_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$S7_S3_PORT/ping" && break; sleep 0.2; done
S7_SETTINGS="('remote_backup', 's3'), ('backup_host', 's3.example.com'), ('backup_user', 'AKIDDRILL'), ('backup_password', 'drill-secret-357'), ('backup_folder', 'kaleta-drill/site-a'),
  ('backup_region', 'eu-central-1'), ('backup_test_url', 'http://127.0.0.1:$S7_S3_PORT'), ('backup_media', '1')"

# --- site A: a fresh recovery key, a media file, a private file and a site name the restore must bring to B
S7_A_SAVED=$(sq "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) SEPARATOR '\n') FROM ka_nastaveni WHERE promenna IN ('remote_backup', 'backup_host', 'backup_user', 'backup_password', 'backup_folder', 'backup_region', 'backup_test_url', 'backup_media', 'site_name')")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $S7_SETTINGS, ('site_name', 'Drill 357 A')" > /dev/null
rm -f "$WORK/web/storage/zalohy/media-kopie.json" "$WORK/web/storage/zalohy/private-kopie.json"
mkdir -p "$WORK/web/media/2026/11" "$WORK/web/storage/prilohy/2026/11"
S7_PNG='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='
echo "$S7_PNG" | base64 -d > "$WORK/web/media/2026/11/drill-357.png"
echo "$S7_PNG" | base64 -d > "$WORK/web/media/2026/11/keep-357.png"
echo "$S7_PNG" | base64 -d > "$WORK/web/media/2026/11/gone-357.png"   # review 3.57 (1): deleted on purpose – no row names it
{ echo "$S7_PNG" | base64 -d; head -c 2048 /dev/zero; } > "$WORK/web/media/2026/11/liar-357.png"
# the private files: enquiry attachments (storage/prilohy/YYYY/MM/<24 hex>.<ext>) – one an enquiry names, one an erased
# person's (no row names it any more), one the off-site copy lists as deleted on site B, one under another key (written below)
S7_ATT="2026/11/357a357a357a357a357a357a.txt"; S7_ERASED="2026/11/357e357e357e357e357e357e.txt"; S7_LISTED="2026/11/357d357d357d357d357d357d.txt"; S7_OTHER="2026/11/357035703570357035703570.txt"
printf 'enquiry attachment of site A %s\n' "$(date +%s)" > "$WORK/web/storage/prilohy/$S7_ATT"
printf 'an erased applicant\n' > "$WORK/web/storage/prilohy/$S7_ERASED"
printf 'deleted on purpose\n' > "$WORK/web/storage/prilohy/$S7_LISTED"
sq "INSERT INTO ka_media (obr_poloha, obr_vel, datum) VALUES ('media/2026/11/drill-357.png', 70, NOW()), ('media/2026/11/keep-357.png', 70, NOW()), ('media/2026/11/fake-357.png', 9, NOW()), ('media/2026/11/liar-357.png', 2118, NOW());
  INSERT INTO ka_poptavky (datum, formular, data) VALUES (NOW(), 'drill357', '[[\"File\",\"a.txt\",\"$S7_ATT\"],[\"File\",\"d.txt\",\"$S7_LISTED\"],[\"File\",\"o.txt\",\"$S7_OTHER\"]]')" > /dev/null
S7_A_BACKUP_REGION=eu-west-9; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('backup_region', '$S7_A_BACKUP_REGION')" > /dev/null # review 3.57 (6): A's copy holds another region
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/s357-key.html" -X POST "$B/admin.php?module=settings&action=backup_key_new" -d "_csrf=$(csrf)"
S7_KEY=$(grep -o -m1 'KBK1\(-[A-Z2-7]\{4\}\)\{13\}' "$WORK/s357-key.html" | head -1)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=backup_key_confirm" -d "_csrf=$(csrf)" -d saved=1
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=backup" -d "_csrf=$(csrf)"
(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); Kaleta\Core\RemoteBackup::syncMedia($app->settings(), 300); Kaleta\Core\RemoteBackup::syncPrivate($app->settings(), 300);')
S7_COPY=$(ls -t "$S7_DATA" 2>/dev/null | grep '^kaleta-.*\.sql\(\.gz\)\?\.enc$' | head -1)
expect "3.57 B1: site A uploaded the encrypted database, the media file and the private file (encrypted) – every request signed" \
  "$([ -n "$S7_COPY" ] && echo db)/$(cmp -s "$S7_DATA/media/2026/11/drill-357.png" "$WORK/web/media/2026/11/drill-357.png" && echo media)/$([ -f "$S7_DATA/private/storage/prilohy/$S7_ATT.enc" ] && ! grep -q 'enquiry attachment' "$S7_DATA/private/storage/prilohy/$S7_ATT.enc" && echo private)/$(grep -v ' /ping ' "$WORK/s357/requests.log" | grep -c 'unsigned')" \
  "db/media/private/0"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=settings&action=remote_list" -d "_csrf=$(csrf)"
expect "3.57 A2: site A lists its own copy as this site's" "$(grep -c "value=\"$S7_COPY\"" "$WORK/response")/$(grep -c 'tento web' "$WORK/response" | sed 's/^[1-9][0-9]*$/yes/')" "1/yes"
# what the copy holds besides: a PHP file and a file that is not what its name says (both must stay out), a private file under another key
printf '<?php echo "pwned";' > "$S7_DATA/media/2026/11/evil.php"
printf 'not a png' > "$S7_DATA/media/2026/11/fake-357.png"
(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; file_put_contents($argv[1] . ".plain", "other key"); Kaleta\Core\BackupEncryption::encryptFile($argv[1] . ".plain", $argv[1], random_bytes(32)); unlink($argv[1] . ".plain");' -- "$S7_DATA/private/storage/prilohy/$S7_OTHER.enc")
printf 'B has its own\n' > "$WORK/s357-keep.txt"

# --- site B: a fresh install that knows only the storage and the key
[ -z "${S7_PID:-}" ] || kill "$S7_PID" 2>/dev/null || true
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$S7_DB\`; CREATE DATABASE \`$S7_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
rm -rf "$WORK/web357" && mkdir "$WORK/web357" && (cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' s; do if [ -e "$s" ]; then printf '%s\0' "$s"; fi; done | tar --null -T - -cf - | tar -xf - -C "$WORK/web357")
mkdir -p "$WORK/web357/media" "$WORK/web357/storage/log" "$WORK/web357/storage/cache"; rm -f "$WORK/web357/config.php" "$S7_JAR"
(cd "$WORK/web357" && exec php -S "127.0.0.1:$((PORT + 48))" system/dev-router.php >> "$WORK/server357.log" 2>&1) & S7_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "$S7/install.php" && break; sleep 0.2; done
curl -s -o "$WORK/install357.html" -X POST "$S7/install.php" --data-urlencode "db_host=$DB_HOST" -d "db_port=$DB_PORT" -d "db_name=$S7_DB" -d "db_user=$DB_USER" --data-urlencode "db_password=$DB_PASS" -d db_prefix=ka_ \
  --data-urlencode "nazev_webu=Drill 357 B" -d web=firemni -d user=admin -d jmeno=Tester -d email= --data-urlencode "password=$PASSWORD" --data-urlencode "password2=$PASSWORD" -d 'rozsireni[]=novinky' -d 'rozsireni[]=poptavky'
test_seams "$WORK/web357"
s7_login() { rm -f "$S7_JAR"; curl -s -c "$S7_JAR" -b "$S7_JAR" -o "$WORK/response" "$S7/admin.php"; curl -s -b "$S7_JAR" -c "$S7_JAR" -o /dev/null -X POST "$S7/admin.php" -d "_csrf=$(csrf)" -d user=admin --data-urlencode "password=$PASSWORD"; }
s7_page() { curl -s -b "$S7_JAR" -c "$S7_JAR" -o "$WORK/response" "$S7/admin.php?module=settings&tab=backups"; }
s7_login
s7q "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $S7_SETTINGS" > /dev/null
mkdir -p "$WORK/web357/media/2026/11"; cp "$WORK/s357-keep.txt" "$WORK/web357/media/2026/11/keep-357.png" # a file B has, under a name the copy has too
s7_page
expect "3.57 A3: site B offers the restore from the off-site copy once the storage is set, no copy of the key anywhere yet" \
  "$(grep -c 'id="offsite-restore"' "$WORK/response")/$([ -f "$WORK/web357/storage/backup-key.php" ] && echo key || echo nokey)" "1/nokey"
# nothing of it without signing in: the listing and the download are refused before anything is read
S7_ANON="$(curl -s -o "$WORK/s357-anon.html" -w '%{http_code}' -X POST "$S7/admin.php?module=settings&action=remote_list")/$(curl -s -o /dev/null -w '%{http_code}' -X POST "$S7/admin.php?module=settings&action=remote_fetch" -d "soubor=$S7_COPY")"
expect "3.57 A5: without signing in the listing and the download are refused (400), the copy is never named, nothing downloaded" \
  "$(grep -c "$S7_COPY" "$WORK/s357-anon.html")/$(ls "$WORK/web357/storage/zalohy" 2>/dev/null | grep -c '\.enc$' || true)/$(echo "$S7_ANON")" "0/0/400/400"
curl -s -b "$S7_JAR" -c "$S7_JAR" -o "$WORK/response" -X POST "$S7/admin.php?module=settings&action=remote_list" -d "_csrf=$(csrf)"
expect "3.57 A2: site B lists the copy of site A as another site's, with its button" "$(grep -c "value=\"$S7_COPY\"" "$WORK/response")/$(grep -c 'jiný web (s' "$WORK/response" | sed 's/^[1-9][0-9]*$/yes/')" "1/yes"
curl -s -b "$S7_JAR" -c "$S7_JAR" -o /dev/null -X POST "$S7/admin.php?module=settings&action=remote_fetch" -d "_csrf=$(csrf)" -d "soubor=../$S7_COPY"
curl -s -b "$S7_JAR" -c "$S7_JAR" -o /dev/null -X POST "$S7/admin.php?module=settings&action=remote_fetch" -d "_csrf=$(csrf)" -d "soubor=$S7_COPY"
s7_page
expect "3.57 A3: the copy is downloaded byte for byte under its name (a path outside the folder is refused), listed as an uploaded copy with the key field, logged" \
  "$(cmp -s "$S7_DATA/$S7_COPY" "$WORK/web357/storage/zalohy/$S7_COPY" && echo same)/$(ls -a "$WORK/web357/storage/zalohy" | grep -c '^\.fetch-' || true)/$(grep -c 'nahraná kopie' "$WORK/response" | sed 's/^[1-9][0-9]*$/yes/')/$(grep -c 'name="recovery_key"' "$WORK/response")/$(s7q "SELECT COUNT(*) FROM ka_protokol WHERE akce = 'off-site copy downloaded'")" \
  "same/0/yes/1/1"
S7_WRONG=$(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; echo Kaleta\Core\RecoveryKey::format(random_bytes(32));')
curl -s -b "$S7_JAR" -c "$S7_JAR" -o /dev/null -X POST "$S7/admin.php?module=settings&action=restore_backup" -d "_csrf=$(csrf)" -d "soubor=$S7_COPY" --data-urlencode "recovery_key=$S7_WRONG"
s7_page
expect "3.57 B1: a wrong key is refused – nothing restored, no safety backup, B is still B" \
  "$(grep -c 'Obnovovací klíč k této záloze nepatří' "$WORK/response")/$(ls "$WORK/web357/storage/zalohy" | grep -c predobnovou || true)/$(s7q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'site_name'")" "1/0/Drill 357 B"
S7_B_CONNECTION=$(s7q "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) ORDER BY promenna SEPARATOR ';') FROM ka_nastaveni WHERE promenna IN ('remote_backup', 'backup_host', 'backup_user', 'backup_password', 'backup_folder', 'backup_region', 'backup_test_url')")
curl -s -b "$S7_JAR" -c "$S7_JAR" -o /dev/null -X POST "$S7/admin.php?module=settings&action=restore_backup" -d "_csrf=$(csrf)" -d "soubor=$S7_COPY" --data-urlencode "recovery_key=$S7_KEY"
expect "3.57 review (6): the restore of a downloaded off-site copy keeps the storage connection entered on B (not A's region, B's stored password)" \
  "$(s7q "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) ORDER BY promenna SEPARATOR ';') FROM ka_nastaveni WHERE promenna IN ('remote_backup', 'backup_host', 'backup_user', 'backup_password', 'backup_folder', 'backup_region', 'backup_test_url')" | grep -cxF "$S7_B_CONNECTION")/$(s7q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'backup_region'")/$([ -f "$WORK/web357/storage/zalohy/offsite-stazene.json" ] && echo marked)" \
  "1/eu-central-1/marked"
# the copy's list of private files deleted here (as B's own off-site copy would keep it): that file must never come back
printf '{"cil":"drill","soubory":{"storage/prilohy/%s":"1:1"},"smazano":{"storage/prilohy/%s":%s}}' "$S7_LISTED" "$S7_LISTED" "$(date +%s)" > "$WORK/web357/storage/zalohy/private-kopie.json"
expect "3.57 A3: with the recovery key B restores A's database through the guarded path (a safety backup first) and keeps the key for the files" \
  "$(s7q "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'site_name'")/$(ls "$WORK/web357/storage/zalohy" | grep -c predobnovou || true)/$(cd "$WORK/web357" && php -r 'require "system/bootstrap.php"; echo Kaleta\Core\RecoveryKey::load() === Kaleta\Core\RecoveryKey::parse($argv[1]) ? "key" : "nokey";' -- "$S7_KEY")" \
  "Drill 357 A/1/key"

# --- the files: only what B lacks, never over what it has, nothing outside media/ and the private folders
s7_page; grep -q 'id="offsite-restore"' "$WORK/response" || s7_login
s7_page; curl -s -b "$S7_JAR" -c "$S7_JAR" -o "$WORK/response" -X POST "$S7/admin.php?module=settings&action=remote_files" -d "_csrf=$(csrf)"
for i in $(seq 1 40); do grep -q 'data-auto-odeslat' "$WORK/response" || break; curl -s -b "$S7_JAR" -c "$S7_JAR" -o "$WORK/response" -X POST "$S7/admin.php?module=settings&action=remote_files_next" -d "_csrf=$(csrf)"; done
cp "$WORK/response" "$WORK/s357-files.html"
expect "3.57 A4: the run ends – the media file and the private file come back byte for byte (the private one decrypted, in its protected folder)" \
  "$(grep -c 'Hotovo. Soubory, které web měl, zůstaly' "$WORK/s357-files.html")/$(cmp -s "$WORK/web/media/2026/11/drill-357.png" "$WORK/web357/media/2026/11/drill-357.png" && echo media)/$(cmp -s "$WORK/web/storage/prilohy/$S7_ATT" "$WORK/web357/storage/prilohy/$S7_ATT" && echo private)/$([ -f "$WORK/web357/storage/prilohy/.htaccess" ] && echo protected)" \
  "1/media/private/protected"
expect "3.57 review (1): what the restored database no longer uses stays out – the medium without a row, the erased person's file, the file the copy lists as deleted; counted" \
  "$([ -e "$WORK/web357/media/2026/11/gone-357.png" ] && echo gone || echo nogone)/$([ -e "$WORK/web357/storage/prilohy/$S7_ERASED" ] && echo erased || echo noerased)/$([ -e "$WORK/web357/storage/prilohy/$S7_LISTED" ] && echo listed || echo nolisted)/$(s7q "SELECT JSON_EXTRACT(data, '\$.unused') >= 3 FROM ka_events WHERE type = 'backup.files_restored' ORDER BY id DESC LIMIT 1")/$(grep -c 'Vynecháno (obnovený web je už nepoužívá' "$WORK/s357-files.html")" \
  "nogone/noerased/nolisted/1/1"
expect "3.57 review (2): a file larger than its listed size is not downloaded past it (failed, not on the site), no part file left" \
  "$([ -e "$WORK/web357/media/2026/11/liar-357.png" ] && echo liar || echo noliar)/$(grep -c 'liar-357.png' "$WORK/s357-files.html" | sed 's/^[1-9][0-9]*$/named/')/$(ls -a "$WORK/web357/storage/zalohy" | grep -c '^\.fetch-' || true)" \
  "noliar/named/0"
expect "3.57 A4: nothing overwritten, nothing foreign – B's own file stays, the PHP file, the false PNG and the file under another key stay out" \
  "$(cmp -s "$WORK/s357-keep.txt" "$WORK/web357/media/2026/11/keep-357.png" && echo kept)/$([ -e "$WORK/web357/media/2026/11/evil.php" ] && echo php || echo nophp)/$([ -e "$WORK/web357/media/2026/11/fake-357.png" ] && echo fake || echo nofake)/$([ -e "$WORK/web357/storage/prilohy/$S7_OTHER" ] && echo other || echo noother)/$(ls -a "$WORK/web357/storage/zalohy" | grep -c '^\.fetch-' || true)" \
  "kept/nophp/nofake/noother/0"
expect "3.57 A4: the result is counted and recorded (an event, the change log) – brought back, here already, skipped, failed, another key" \
  "$(s7q "SELECT CONCAT(JSON_EXTRACT(data, '\$.media') > 0, JSON_EXTRACT(data, '\$.private') > 0, JSON_EXTRACT(data, '\$.present') > 0, JSON_EXTRACT(data, '\$.skipped') > 0, JSON_EXTRACT(data, '\$.failed') > 0, JSON_EXTRACT(data, '\$.other_key')) FROM ka_events WHERE type = 'backup.files_restored' ORDER BY id DESC LIMIT 1")/$(s7q "SELECT COUNT(*) FROM ka_protokol WHERE akce = 'files brought back from off-site copy'")" \
  "111111/1"
S7_MEDIA_COUNT=$(find "$WORK/web357/media" -type f | wc -l | tr -d ' ')
touch "$WORK/s357/endless" # review 3.57 (7): the storage now says every page has another one
s7_page; curl -s -b "$S7_JAR" -c "$S7_JAR" -o "$WORK/response" -X POST "$S7/admin.php?module=settings&action=remote_files" -d "_csrf=$(csrf)"
for i in $(seq 1 10); do grep -q 'data-auto-odeslat' "$WORK/response" || break; curl -s -b "$S7_JAR" -c "$S7_JAR" -o "$WORK/response" -X POST "$S7/admin.php?module=settings&action=remote_files_next" -d "_csrf=$(csrf)"; done
rm -f "$WORK/s357/endless"
expect "3.57 review (7): a listing cut at its limit is said – a warning on the result page, the event a warning that records it" \
  "$(grep -c 'data-offsite-incomplete' "$WORK/response")/$(s7q "SELECT CONCAT(severity, JSON_EXTRACT(data, '\$.incomplete')) FROM ka_events WHERE type = 'backup.files_restored' ORDER BY id DESC LIMIT 1")" \
  "1/warning1"
expect "3.57 A4: a second run brings back nothing new and changes nothing" \
  "$(s7q "SELECT CONCAT(JSON_EXTRACT(data, '\$.media'), JSON_EXTRACT(data, '\$.private')) FROM ka_events WHERE type = 'backup.files_restored' ORDER BY id DESC LIMIT 1")/$(find "$WORK/web357/media" -type f | wc -l | tr -d ' ')/$(cmp -s "$WORK/s357-keep.txt" "$WORK/web357/media/2026/11/keep-357.png" && echo kept)" \
  "00/$S7_MEDIA_COUNT/kept"
curl -s -b "$S7_JAR" -c "$S7_JAR" -o "$WORK/response" -X POST "$S7/admin.php?module=settings&action=remote_files_next" -d "_csrf=$(csrf)"
s7_page
expect "3.57 A4: a finished run is not continued" "$(grep -c 'Není co navázat' "$WORK/response")" "1"
expect "3.57: no PHP error in the server log of site B" "$(grep -c 'PHP \(Fatal\|Warning\|Parse\)' "$WORK/server357.log" || true)" "0"

# --- clean up: site B and the fake S3 go, site A's settings come back
kill "$S7_PID" "$S7_S3_PID" 2>/dev/null || true; await_pids "$S7_PID" "$S7_S3_PID" 2>/dev/null || true
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$S7_DB\`"
rm -rf "$WORK/web357" "$WORK/web/media/2026/11/drill-357.png" "$WORK/web/media/2026/11/keep-357.png" "$WORK/web/media/2026/11/gone-357.png" "$WORK/web/media/2026/11/liar-357.png" \
  "$WORK/web/storage/prilohy/$S7_ATT" "$WORK/web/storage/prilohy/$S7_ERASED" "$WORK/web/storage/prilohy/$S7_LISTED"
sq "DELETE FROM ka_media WHERE obr_poloha IN ('media/2026/11/drill-357.png', 'media/2026/11/keep-357.png', 'media/2026/11/fake-357.png', 'media/2026/11/liar-357.png'); DELETE FROM ka_poptavky WHERE formular = 'drill357'" > /dev/null
sq "DELETE FROM ka_nastaveni WHERE promenna IN ('remote_backup', 'backup_host', 'backup_user', 'backup_password', 'backup_folder', 'backup_region', 'backup_test_url', 'backup_media', 'site_name')" > /dev/null
printf '%s\n' "$S7_A_SAVED" | while IFS='=' read -r k v; do [ -n "$k" ] && sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('$k', '$(printf '%s' "$v" | sed "s/'/''/g")')" > /dev/null; done
