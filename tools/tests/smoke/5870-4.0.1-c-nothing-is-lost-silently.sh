echo "== 4.0.1 C: an unstored attachment is said, a form that notifies nobody is named on save and before publishing, spam is no enquiry in the numbers, System status counts mail given up on"
C5870_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +poptavky
sq "DROP TABLE IF EXISTS ka_c5870_set; CREATE TABLE ka_c5870_set AS SELECT * FROM ka_nastaveni WHERE promenna = 'site_email'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('site_email', 'web-c5870@example.com')" > /dev/null
c5870_build() { printf '{"v":1,"deti":[{"id":"cf5870","typ":"formular","obsah":{"nazev":"Form C5870","prijemce":"%s","pole":[{"popisek":"Name","typ":"text","povinne":true},{"popisek":"Drawing","typ":"soubor","povinne":false}]}}]}' "$1"; }
C5870_PAGE=$(app_db_notz_php '[$b] = Kaleta\Builder\Build::sanitize(json_decode($argv[1], true));
  echo $db->insert("stranky", ["seo_link" => "c5870-form", "titulek" => "Form C5870", "text" => "", "zobrazit" => 1, "v_menu" => 0, "zmeneno" => date("Y-m-d H:i:s"), "stavba" => json_encode($b, JSON_UNESCAPED_UNICODE)]);' "$(c5870_build 'team-c5870@example.com')")
rm -f "$WORK"/web/storage/cache/stranky/*.html

# storage/prilohy cannot be written to (a file stands in its place – works for root too): the enquiry is stored and says so
C5870_P0=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_poptavky"); C5870_M0=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_posta"); C5870_E0=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events")
C5870_MARK=$(find "$MAIL_SINK_DIR" -name '*.eml' 2>/dev/null | sort | tail -1 || true)
printf '%%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%%%EOF\n' > "$WORK/c5870.pdf"
c5870_submit() { local sig; sq "DELETE FROM ka_kontrola_ip WHERE typ IN ('formular', 'form_sent')" > /dev/null; sig=$(form_signature "formular|stranka:$C5870_PAGE|cf5870")
  curl -s -o /dev/null -w '%{redirect_url}' -X POST "$B/form" -F "zdroj=stranka:$C5870_PAGE" -F prvek=cf5870 -F zpet=/c5870-form -F "as_cas=${sig% *}" -F "as_podpis=${sig#* }" -F "p0=Pat C5870" -F "p1=@$WORK/c5870.pdf;filename=plan-c5870.pdf"; }
[ ! -e "$WORK/web/storage/prilohy" ] || mv "$WORK/web/storage/prilohy" "$WORK/c5870-prilohy"
: > "$WORK/web/storage/prilohy"
C5870_R=$(c5870_submit)
rm -f "$WORK/web/storage/prilohy"; [ ! -e "$WORK/c5870-prilohy" ] || mv "$WORK/c5870-prilohy" "$WORK/web/storage/prilohy"
C5870_ENQ=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_poptavky WHERE idp > $C5870_P0 AND formular = 'Form C5870'")
expect "4.0.1: a file that cannot be stored – the visitor is thanked, the enquiry is kept with the file's name and that it was not stored, without a link" \
  "$(printf '%s' "$C5870_R" | grep -o 'result=ok')|$(sq "SELECT CONCAT(JSON_LENGTH(data, '\$[1]'), '|', JSON_UNQUOTE(JSON_EXTRACT(data, '\$[1][1]'))) FROM ka_poptavky WHERE idp = $C5870_ENQ" | sed 's/([^)]*)/(size)/')" \
  "result=ok|2|plan-c5870.pdf (size) – soubor se nepodařilo uložit"
expect "4.0.1: … one error event with the form and the number of files (never the sender or the file) and one line in the error log" \
  "$(sq "SELECT CONCAT(COUNT(*), '|', MAX(severity), '|', MAX(JSON_UNQUOTE(JSON_EXTRACT(data, '\$.form'))), '|', MAX(JSON_EXTRACT(data, '\$.files')), '|', SUM(CONCAT(message, data) LIKE '%plan-c5870%' OR CONCAT(message, data) LIKE '%Pat C5870%')) FROM ka_events WHERE id > $C5870_E0 AND type = 'form.file_store_failed'")|$(grep -c 'sent with form cf5870 could not be stored' "$WORK/web/storage/log/chyby.log")" "1|error|cf5870|1|0|1"
sed -i.bak '/sent with form cf5870 could not be stored/d' "$WORK/web/storage/log/chyby.log"; rm -f "$WORK/web/storage/log/chyby.log.bak"
C5870_EML=$(grep -l '^X-Rcpt-To: team-c5870@example.com' "$MAIL_SINK_DIR"/*.eml 2>/dev/null | sort | tail -1 || true)
expect "4.0.1: … and the notification says it at the field" "$([ -n "$C5870_EML" ] && [ "$C5870_EML" \> "$C5870_MARK" ] && php -r '[, $b] = explode("\r\n\r\n", (string) file_get_contents($argv[1]), 2); $t = str_contains($b, "plan-c5870") ? quoted_printable_decode($b) : base64_decode((string) preg_replace("/\s+/", "", $b)); echo substr_count($t, "soubor se nepodařilo uložit"), "|", substr_count($t, "action=attachment");' -- "$C5870_EML")" "1|0"
check "4.0.1: … and so does the enquiry's detail" 200 "/admin.php?module=enquiries&action=detail&id=$C5870_ENQ" 'soubor se nepodařilo uložit'
c5870_submit > /dev/null
expect "4.0.1: with a writable folder the file is stored as before" "$(sq "SELECT JSON_LENGTH(data, '\$[1]') FROM ka_poptavky WHERE idp > $C5870_ENQ AND formular = 'Form C5870'")" "3"

# the recipient check: the builder's autosave (the pre-publish check lists it), MCP save_build and the site audit
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=edit&id=$C5870_PAGE"; C5870_CSRF=$(csrf)
C5870_VER=$(curl -s -b "$JAR" "$B/admin.php?module=pages&action=builder&id=$C5870_PAGE" | grep -o '"verze":"[a-f0-9]*"' | head -1 | cut -d'"' -f4 || true)
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=pages&action=build_save&id=$C5870_PAGE" -d "_csrf=$C5870_CSRF" -d "verze=$C5870_VER" --data-urlencode "stavba=$(c5870_build 'team-c5870@example, boss@example.com')"
expect "4.0.1: the builder's save answers with the address that gets nothing, at its form" "$(php -r '$j = json_decode((string) file_get_contents($argv[1]), true); echo count($j["prijemci"] ?? []), "|", $j["prijemci"][0]["id"] ?? "", "|", substr_count($j["prijemci"][0]["zprava"] ?? "", "team-c5870@example "), "|", substr_count($j["prijemci"][0]["zprava"] ?? "", "boss@");' -- "$WORK/response")" "1|cf5870|1|0"
mcp save_build "{\"id\":$C5870_PAGE,\"build\":{\"v\":1,\"children\":[{\"id\":\"cf5870\",\"type\":\"form\",\"content\":{\"name\":\"Form C5870\",\"recipient\":\"nonsense-c5870\",\"fields\":[{\"label\":\"Name\",\"type\":\"text\"}]}}]}}" > "$WORK/response"
expect "4.0.1: save_build names it among the checks" "$(grep -c 'sends no notification to nonsense-c5870' "$WORK/response")" "1"
app_db_notz_php '$db->run("UPDATE {stranky} SET stavba = ?, stavba_koncept = NULL WHERE ids = ?", [json_encode(Kaleta\Builder\Build::sanitize(json_decode($argv[1], true))[0]), (int) $argv[2]]); $db->run("UPDATE {nastaveni} SET hodnota = \"\" WHERE promenna = \"site_email\"");' "$(c5870_build 'nonsense-c5870')" "$C5870_PAGE"
expect "4.0.1: the site audit names the bad address and, without a site e-mail, that nobody gets the form" "$(boot_php '$n = [0, 0]; foreach (Kaleta\Core\Language::runWith("en", fn () => (new Kaleta\Core\Audit($app))->run(), "admin-") as $f) { $t = json_encode($f, JSON_UNESCAPED_UNICODE); if (str_contains($t, "Form C5870")) { $n[0] += (int) str_contains($t, "sends no notification to nonsense-c5870"); $n[1] += (int) str_contains($t, "Nobody gets an e-mail about what the form sends"); } } echo implode("|", $n);')" "1|1"

# spam is no enquiry in Statistics and the monthly report: one real enquiry and two spam ones raise every number by one
c5870_numbers() { boot_php '$db = $app->db(); $r = Kaleta\Core\Report::build($db, 7); $m = Kaleta\Core\MonthlyReport::build($app, new DateTimeImmutable("first day of this month midnight"))["enquiries"];
  $of = fn (array $rows, string $key, string $value, string $n): int => (int) (array_column($rows, $n, $key)[$value] ?? 0);
  echo $r["totals"]["enquiries"], " ", $of($r["pages"], "path", "/c5870-n", "enquiries"), " ", $of($r["forms"], "form", "Numbers C5870", "enquiries"), " ", $m["total"], " ", $m["unanswered"], " ", $of($m["categories"], "category", "spam", "n");'; }
C5870_N0=$(c5870_numbers)
for c in sales spam spam; do sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav, kategorie) VALUES ('$(site_time)', 'Numbers C5870', 'stranka:1', '/c5870-n', 'n-c5870@example.com', '[]', 0, '$c')" > /dev/null; done
expect "4.0.1: spam counts neither in Statistics (total, page, form) nor in the monthly report (total, not opened yet, by category)" \
  "$(echo "$C5870_N0 $(c5870_numbers)" | awk '{ print $7-$1 "|" $8-$2 "|" $9-$3 "|" $10-$4 "|" $11-$5 "|" $12 }')" "1|1|1|1|1|0"

# System status: a message the queue gave up on turns Mail delivery amber – the error without addresses, and only on the site itself
c5870_mail() { boot_php 'foreach ([[false, null], [true, null], [false, false]] as [$leaving, $details]) { foreach (Kaleta\Core\Language::runWith("en", fn () => Kaleta\Core\Health::checks($app, $leaving, $details), "admin-") as $c) { if ($c["nazev"] === "Mail delivery") { echo $c["stav"], ":", (int) preg_match("/could not be sent/", $c["info"]), (int) str_contains($c["info"], "550 no such user"), (int) str_contains($c["info"], "lost-c5870"), " "; } } }'; }
sq "DROP TABLE IF EXISTS ka_c5870_mail; CREATE TABLE ka_c5870_mail AS SELECT * FROM ka_posta WHERE odeslano IS NULL AND dalsi_pokus IS NULL; DELETE FROM ka_posta WHERE odeslano IS NULL AND dalsi_pokus IS NULL" > /dev/null
C5870_OK=$(c5870_mail)
sq "INSERT INTO ka_posta (komu, predmet, vytvoreno, pokusu, odeslano, dalsi_pokus, chyba) VALUES ('lost-c5870@example.com', 'C5870', '$(site_time '-1 day')', 5, NULL, NULL, '550 no such user lost-c5870@example.com')" > /dev/null
expect "4.0.1: Mail delivery is fine without lost messages; one given up on is a warning with the server's answer (no address) – for the console and monitoring the count only" "$C5870_OK|$(c5870_mail)" "ok:000 ok:000 ok:000 |varovani:110 varovani:100 varovani:100 "

sq "DELETE FROM ka_posta WHERE idp > $C5870_M0; INSERT IGNORE INTO ka_posta SELECT * FROM ka_c5870_mail; DROP TABLE ka_c5870_mail; DELETE FROM ka_events WHERE id > $C5870_E0 AND type = 'form.file_store_failed'; DELETE FROM ka_stranky WHERE ids = $C5870_PAGE;
  DELETE FROM ka_nastaveni WHERE promenna = 'site_email'; INSERT INTO ka_nastaveni SELECT * FROM ka_c5870_set; DROP TABLE ka_c5870_set; DELETE FROM ka_kontrola_ip" > /dev/null
boot_php 'foreach ($app->db()->all("SELECT data FROM {poptavky} WHERE idp > '"$C5870_P0"'") as $r) { foreach (json_decode($r["data"], true) ?: [] as $d) { if (isset($d[2])) { @unlink(KALETA_ROOT . "/storage/prilohy/" . $d[2]); } } }'
sq "DELETE FROM ka_poptavky WHERE idp > $C5870_P0" > /dev/null; features --exact "$C5870_EXT"
rm -f "$WORK"/web/storage/cache/stranky/*.html "$WORK/c5870.pdf"
