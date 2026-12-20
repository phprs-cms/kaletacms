echo "== 4.1.8: a price list CSV saved by Excel in Windows-1250 keeps the notes and the names"
T7121_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +quotes
T7121_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T7121_L=$(app_db_php '$l = Kaleta\Core\Prices::saveList($app, null, "Ceník 7121", "CZK"); Kaleta\Core\Prices::save($app, $l, ["code" => "M7121", "label" => "Montáž střechy", "unit_price" => "850", "note" => "sleva dle ceníku"], (int) $a[0]); echo $l;' "$T7121_ADMIN")
t7121_upload() { # <file>: uploads and, when the check passes, writes it; prints how the check ended
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=prices&list=$T7121_L"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php?module=quotes&action=prices_import" -F "_csrf=$(csrf)" -F "list=$T7121_L" -F "csv=@$1;type=text/csv"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=quotes&action=prices_import_run" -d "_csrf=$(csrf)" -d "list=$T7121_L"; }
printf 'code;variant;price;unit;vat_rate;note;name\r\nM7121;;900,00;;;sleva dle ceníku;Montáž střechy\r\nD7121;;50,00;;;;Doprava na místo\r\n' | iconv -f UTF-8 -t WINDOWS-1250 > "$WORK/t7121.csv"
T7121_CODE=$(t7121_upload "$WORK/t7121.csv")
expect "4.1.8: the changed price keeps its note, a new own row its name" "$T7121_CODE|$(sq "SELECT GROUP_CONCAT(CONCAT_WS('/', code, unit_price, label, note) ORDER BY code) FROM ka_prices WHERE price_list_id = ${T7121_L:-0}")" \
  "302|D7121/50.00/Doprava na místo/,M7121/900.00/Montáž střechy/sleva dle ceníku"
: > "$WORK/t7121-empty.csv"
expect "4.1.8: … an empty file is refused with a reason, never an error page" "$(t7121_upload "$WORK/t7121-empty.csv")" "302"
sq "DELETE FROM ka_prices WHERE price_list_id = ${T7121_L:-0}; DELETE FROM ka_price_lists WHERE id = ${T7121_L:-0}" > /dev/null; setting extensions "$T7121_EXT"
