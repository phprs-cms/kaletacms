echo "== 4.2: the dashboard – what needs attention, the latest enquiries, no zeros"
t7200_get() { curl -s -b "${1:-$JAR}" -c "${1:-$JAR}" -o "$WORK/response" "$B/admin.php"; }
t7200_row() { php -r '$h = (string) file_get_contents($argv[1]); echo preg_match("#<li class=\"pozornost-radek (pozornost-\\w+)\" data-kind=\"" . $argv[2] . "\"[^>]*>(.*?)</li>#s", $h, $m) ? $m[1] . "|" . (preg_match("#<strong>([^<]*)</strong>#", $m[2], $n) ? $n[1] : "-") : "none";' -- "$WORK/response" "$1"; }
features novinky,poptavky,statistika,presmerovani,claude
# the enquiries and the log of addresses are put aside for the section (back at its end)
sq "DROP TABLE IF EXISTS ka_t7200_e, ka_t7200_n; CREATE TABLE ka_t7200_e AS SELECT idp, stav FROM ka_poptavky; UPDATE ka_poptavky SET stav = 2; CREATE TABLE ka_t7200_n AS SELECT * FROM ka_nenalezeno; DELETE FROM ka_nenalezeno;
  INSERT INTO ka_poptavky (datum, formular, email, data, stav) VALUES ('$(site_time '-2 hours')', 'T7200', 'b7200@example.cz', '[]', 0);
  INSERT INTO ka_poptavky (datum, formular, email, data, stav, anonymizovano) VALUES ('$(site_time '-6 days')', 'T7200 gone', '', '[]', 1, '$(site_time)');
  INSERT INTO ka_poptavky (datum, formular, email, data, stav) VALUES ('$(site_time '-75 hours')', 'T7200', 'a7200@example.cz', '[[\"Name\",\"Ada T7200\"],[\"Message\",\"We need forty brackets for a warehouse <b>soon</b>.\"]]', 0),
    ('$(site_time '-1 hour')', 'T7200', 'c7200@example.cz', '[]', 0);
  INSERT INTO ka_nenalezeno (cesta, pocet, naposledy) VALUES ('t7200-a', 5, '$(site_time)'), ('t7200-b', 5, '$(site_time)'), ('t7200-c', 5, '$(site_time)')" > /dev/null
t7200_get
expect "4.2: three new enquiries and three addresses not found are one row each, with the number" "$(t7200_row enquiries)|$(t7200_row not_found)" "pozornost-neutral|3|pozornost-warning|3"
expect "4.2, 4.5.0: the list comes first, the latest enquiries among the short links under it – before the first steps" \
  "$(grep -oE '<(section|div|details) class="(pozornost|prehled-odkazy|pruvodce)"' "$WORK/response" | head -2 | sed 's/.*class="//;s/"//' | tr '\n' ' ')" "pozornost prehled-odkazy "
expect "4.2: an enquiry says who wrote and what (escaped), a new one is marked, an anonymised one says nothing of the person (4.5.0: three, one line each); no e-mail next to a name" \
  "$(php -r '$h = (string) file_get_contents($argv[1]); preg_match("#<h2 id=\"prehled-poptavky-nadpis\".*?</section>#s", $h, $s); preg_match_all("#<li><a.*?</li>#s", $s[0] ?? "", $m); $rows = $m[0];
    $has = fn ($r, $t) => (int) str_contains($r, $t); $of = fn ($t) => array_values(array_filter($rows, fn ($r) => str_contains($r, $t)))[0] ?? "";
    echo count($rows), "|", $has($of("Ada T7200"), "warehouse &lt;b&gt;soon"), $has($of("Ada T7200"), "a7200@"), $has($of("Ada T7200"), ">nová · <"), "|", $has($of("T7200 gone"), "<strong><bdi>T7200 gone</bdi></strong></a>"), $has($of("T7200 gone"), "nová");' -- "$WORK/response")" "3|101|10"
expect "4.2: a row only for what waits – none with a zero, none that counts what is published" "$(grep -c '<strong>0</strong></a>' "$WORK/response" || true)|$(grep -cE 'pozornost-text"><a href="[^"]*status=(published|vydane)"' "$WORK/response" || true)" "0|0"
expect "4.2: the quick buttons lead to the opening hours" "$(sed -n '/class="navigace-radek prehled-rychle"/,/<\/p>/p' "$WORK/response" | grep -c 'class="navigace" href="[^"]*module=business#opening-hours"')" "1"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=redirects&action=ignore_all" -d "_csrf=$(csrf_of "$WORK/response")" -d zpet=prehled
t7200_get; expect "4.2: Ignore all from the list takes the row away" "$(t7200_row not_found)" "none"

# a problem of System status: only administrators read about it; checks that fail leave the page without the row
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, potvrzeno) VALUES ('t7200', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PASSWORD")', 'T 7200', 't7200@example.cz', 1, '$(site_time)');
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'enquiries' FROM ka_uzivatele WHERE user = 't7200';
  DROP TABLE IF EXISTS ka_t7200_s; CREATE TABLE ka_t7200_s AS SELECT * FROM ka_nastaveni WHERE promenna = 'server_rules';
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('server_rules', '{\"at\":$(date +%s),\"open\":[\"storage/t7200\"]}')" > /dev/null
T7200_JAR="$WORK/jar7200"; rm -f "$T7200_JAR"; t7200_get "$T7200_JAR"
curl -s -b "$T7200_JAR" -c "$T7200_JAR" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf_of "$WORK/response")" -d user=t7200 --data-urlencode "password=$PASSWORD"
t7200_get; T7200_ADMIN="$(t7200_row health)|$(grep -o 'data-kind="[a-z_]*"' "$WORK/response" | head -1)"
t7200_get "$T7200_JAR"
expect "4.2: a problem of System status leads the list – for administrators only" "$(printf '%s' "$T7200_ADMIN" | sed 's/|[0-9]*|/|N|/')|$(t7200_row health)|$(grep -c 'admin.php?module=status' "$WORK/response" || true)|$(t7200_row enquiries)" \
  'pozornost-error|N|data-kind="health"|none|0|pozornost-neutral|3'
expect "4.2: checks that fail leave the dashboard without the row, not without the page" \
  "$(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $config = require "config.php"; $config["db"]["name"] = "t7200_no_such_database"; $config["db_name"] = "t7200_no_such_database";
    echo json_encode((new ReflectionMethod(Kaleta\Admin\Kernel::class, "health"))->invoke(null, new Kaleta\Core\App($config)));' 2>&1 | tail -1)" "[]"
T7200_LOG="$WORK/web/storage/log/chyby.log" # the failure provoked above is logged – it is no error of the suite
grep -v 'Unknown database' "$T7200_LOG" > "$WORK/t7200.log" || true; cat "$WORK/t7200.log" > "$T7200_LOG"
sq "DELETE FROM ka_nastaveni WHERE promenna = 'server_rules'; INSERT INTO ka_nastaveni SELECT * FROM ka_t7200_s; DROP TABLE ka_t7200_s; DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user = 't7200'); DELETE FROM ka_uzivatele WHERE user = 't7200';
  DELETE FROM ka_poptavky WHERE formular LIKE 'T7200%'; UPDATE ka_poptavky p JOIN ka_t7200_e e ON e.idp = p.idp SET p.stav = e.stav; DROP TABLE ka_t7200_e; DELETE FROM ka_nenalezeno; INSERT INTO ka_nenalezeno SELECT * FROM ka_t7200_n; DROP TABLE ka_t7200_n" > /dev/null
