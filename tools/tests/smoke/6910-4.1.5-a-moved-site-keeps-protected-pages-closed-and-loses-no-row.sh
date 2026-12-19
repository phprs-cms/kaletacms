echo "== 4.1.5: a page protected with a password never moves as a public one; an import interrupted by the database loses no row"
# A second site of its own (web333 and the s3_ helpers of lib.sh): exported, installed again empty and the export imported
# through the administration.
S3_PORT=$((PORT + 5)); S3="http://127.0.0.1:$S3_PORT"; S3_DB="${DB_NAME}_s333"; S3_JAR="$WORK/cookies-s333.txt"; S3_TOKEN="kaleta_$(printf 'c%.0s' $(seq 1 48))"
[ -d "$WORK/web333" ] || { mkdir "$WORK/web333"; (cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' s; do if [ -e "$s" ]; then printf '%s\0' "$s"; fi; done | tar --null -T - -cf - | tar -xf - -C "$WORK/web333"); }
mkdir -p "$WORK/web333/media" "$WORK/web333/storage/log" "$WORK/web333/storage/cache" "$WORK/web333/storage/import"; rm -f "$WORK/web333/storage/log/chyby.log"
# m415_start <zip>: upload and confirm; m415_run: the batches until the import is done or stops, the last answer is in $WORK/response
m415_start() {
  curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$S3/admin.php?module=transfer"
  M415_FILE=$(curl -s -b "$S3_JAR" -c "$S3_JAR" -o /dev/null -w '%{redirect_url}' -X POST "$S3/admin.php?module=transfer&action=upload" -F "_csrf=$(csrf)" -F "soubor=@$1;type=application/zip" | sed 's/.*file=//')
  curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" "$S3/admin.php?module=transfer&action=kaleta&file=$M415_FILE"
  curl -s -b "$S3_JAR" -c "$S3_JAR" -o /dev/null -X POST "$S3/admin.php?module=transfer&action=kaleta_run" -d "_csrf=$(csrf)" -d "soubor=$M415_FILE" -d potvrzeni=1
}
m415_run() {
  for _ in $(seq 1 40); do
    curl -s -b "$S3_JAR" -c "$S3_JAR" -o "$WORK/response" -X POST "$S3/admin.php?module=transfer&action=kaleta" -d "_csrf=$(csrf)" -d "soubor=$M415_FILE"
    contains -q "Web je naimportovaný\|Import se zastavil" "$WORK/response" && return 0
  done
  return 0
}

s3_install firemni
M415_HASH=$(php -r 'echo password_hash("heslo-6910", PASSWORD_DEFAULT);')
s3q "INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zverejnit_od, heslo_hash, kod_hlavicky, zmeneno) VALUES
  ('cenik-partneri', 'Ceník pro partnery', '<p>TAJNA-CENA 6910</p>', 1, 1, NULL, '$M415_HASH', '<script>kod6910()</script>', NOW()),
  ('cenik-pozdeji', 'Ceník později', '<p>TAJNA-CENA 6910</p>', 0, 1, NOW() + INTERVAL 1 DAY, '$M415_HASH', NULL, NOW()),
  ('verejna-6910', 'Veřejná 6910', '<p>verejny text 6910</p>', 1, 1, NULL, NULL, NULL, NOW())
  ; INSERT INTO ka_novinky (titulek, seo_link, uvod, text, tema, autor, datum, visible) WITH RECURSIVE n (i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 60) SELECT CONCAT('Zprava ', i), CONCAT('zprava-6910-', i), '', '<p>x</p>', 1, 1, NOW(), 1 FROM n"
M415_NEWS=$(s3q "SELECT COUNT(*) FROM ka_novinky")
expect "4.1.5 move: the old site asks for the password" "$(curl -s "$S3/cenik-partneri" | grep -c 'TAJNA-CENA' || true)|$(curl -s "$S3/cenik-partneri" | grep -c 'ka_heslo_stranky' || true)" "0|1"
m415_export() { (cd "$WORK/web333" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); echo Kaleta\Core\SiteExport::create($app->db(), $app->settings(), (int) $argv[1])["soubor"];' -- "$1"); }
for format in 2 3; do mv "$WORK/web333/storage/zalohy/$(m415_export $format)" "$WORK/presun6910-$format.zip"; done
expect "4.1.5 move: neither format of the export holds the password's hash or the page's head code; the protected page is marked and hidden, so an older Kaleta keeps it closed too" \
  "$(for format in 2 3; do unzip -p "$WORK/presun6910-$format.zip" obsah.json | php -r '$t = stream_get_contents(STDIN); $d = json_decode($t, true); $p = array_column($d["pages"] ?? $d["stranky"], null, "seo_link");
    echo preg_match_all("/heslo_hash|kod_hlavicky|kod6910|\\\$2y/", $t), json_encode([$p["cenik-partneri"]["password_protected"] ?? 0, $p["cenik-partneri"]["zobrazit"], $p["cenik-pozdeji"]["zverejnit_od"], isset($p["verejna-6910"]["password_protected"]), $p["verejna-6910"]["zobrazit"]]), ";";'; done)" "0[1,0,null,false,1];0[1,0,null,false,1];"
# an export made before 4.1.5: the hash in the row, the page visible
cp "$WORK/presun6910-2.zip" "$WORK/presun6910-old.zip"
php -r '$z = new ZipArchive(); $z->open($argv[1]); $d = json_decode((string) $z->getFromName("obsah.json"), true);
  foreach ($d["stranky"] as &$p) { if (!empty($p["password_protected"])) { unset($p["password_protected"]); $p["heslo_hash"] = $argv[2]; $p["zobrazit"] = $p["seo_link"] === "cenik-partneri" ? 1 : 0; $p["zverejnit_od"] = $p["zobrazit"] ? null : "2030-01-01 08:00:00"; } }
  $z->addFromString("obsah.json", (string) json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); $z->close();' -- "$WORK/presun6910-old.zip" "$M415_HASH"

m415_pages() { echo "$(s3q "SELECT GROUP_CONCAT(CONCAT_WS(':', seo_link, zobrazit, IFNULL(zverejnit_od, '-')) ORDER BY seo_link) FROM ka_stranky WHERE seo_link IN ('cenik-partneri', 'cenik-pozdeji', 'verejna-6910')")|$(curl -s "$S3/cenik-partneri" | grep -c 'TAJNA-CENA' || true)|$(curl -s "$S3/sitemap.xml" | grep -c 'cenik-' || true)|$(curl -s "$S3/verejna-6910" | grep -c 'verejny text 6910' || true)"; }
m415_notes() { grep -c "<li>[^<]*$1[^<]*" "$WORK/response" || true; }
for kind in 3 old; do
  s3_install export; m415_start "$WORK/presun6910-$kind.zip"; m415_run
  expect "4.1.5 move ($kind): the protected page arrives hidden and without a schedule, a public one as it was" "$(m415_pages)" "cenik-partneri:0:-,cenik-pozdeji:0:-,verejna-6910:1:-|0|0|1"
  expect "4.1.5 move ($kind): the result names every protected page once" "$(m415_notes 'Ceník pro partnery')|$(m415_notes 'Ceník později')|$(m415_notes 'Veřejná 6910')" "1|1|0"
done

# a deadlock in the middle of a batch: the transaction is rolled back, so the state must go back with it
s3_install export; m415_start "$WORK/presun6910-3.zip"
"${MYSQL[@]}" --delimiter=// "$S3_DB" -e "CREATE TRIGGER ka_t6910 BEFORE INSERT ON ka_novinky FOR EACH ROW BEGIN IF NEW.seo_link = 'zprava-6910-40' THEN SIGNAL SQLSTATE '40001' SET MESSAGE_TEXT = 'Deadlock 6910'; END IF; END"
m415_run
expect "4.1.5 import: a database error stops the import, says so and leaves nothing of the batch" "$(grep -c 'Import se zastavil' "$WORK/response" || true)|$(s3q "SELECT COUNT(*) FROM ka_novinky")" "1|0"
s3q "DROP TRIGGER ka_t6910"
m415_run
expect "4.1.5 import: Continue brings every row of the interrupted batch, and the notes from before the error are there once" \
  "$(grep -c 'Web je naimportovaný' "$WORK/response" || true)|$(s3q "SELECT COUNT(*) FROM ka_novinky")|$(s3q "SELECT COUNT(*) FROM ka_stranky WHERE seo_link = 'verejna-6910'")|$(grep -c 'přeskočen' "$WORK/response" || true)|$(m415_notes 'Ceník pro partnery')" "1|$M415_NEWS|1|0|1"
# the importers of other systems (Import\\Batch) keep the same promise: the state after a database error is the state before the post
s3q "INSERT INTO ka_kategorie (nazev, seo_link) SELECT 'Novinky', 'novinky-6910' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ka_kategorie)"
"${MYSQL[@]}" --delimiter=// "$S3_DB" -e "CREATE TRIGGER ka_t6910 AFTER INSERT ON ka_import_mapa FOR EACH ROW BEGIN SIGNAL SQLSTATE '40001' SET MESSAGE_TEXT = 'Deadlock 6910'; END"
expect "4.1.5 import: a post of another system rolled back by the database is not counted" "$(cd "$WORK/web333" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); use Kaleta\Import\Batch;
  $state = Batch::newState("ghost-6910.json"); Batch::analyze($state, 60, $argv[1]); $state["mapovani"]["site_url"] = "http://127.0.0.1:1"; $before = $state["vysledek"]; $caught = 0;
  try { (new Batch($app->db(), $app->settings(), "", 1))->import($state, $argv[1]); } catch (PDOException $e) { $caught = (int) str_contains($e->getMessage(), "Deadlock 6910"); }
  echo $caught, json_encode($state["vysledek"] === $before), json_encode($state["nahledy"]);' -- "$ROOT/tools/fixtures/ghost-export.json")" "1true[]"
s3q "DROP TRIGGER ka_t6910"
[ -s "$WORK/web333/storage/log/chyby.log" ] && { echo "  CHYBA  errors on the second site:"; cat "$WORK/web333/storage/log/chyby.log"; ERRORS=$((ERRORS+1)); }
kill "$S3_PID" 2>/dev/null || true; wait "$S3_PID" 2>/dev/null || true; S3_PID=; "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$S3_DB\`"
