echo "== 4.1.8: a draft quote a colleague saved meanwhile is not overwritten by an older form"
T7120_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +quotes
T7120_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T7120_ID=$(app_db_php 'echo Kaleta\Core\Quotes::save($app, null, ["title" => "T7120", "customer" => ["name" => "T7120"], "lines" => [["name" => "A", "quantity" => "1", "unit_price" => "100"]]], (int) $a[0])["id"];
  $db->run("UPDATE {quotes} SET updated_at = ? WHERE title = ?", ["2026-01-01 08:00:00", "T7120"]);' "$T7120_ADMIN")
t7120_state() { sq "SELECT CONCAT_WS('/', title, status, (SELECT GROUP_CONCAT(CONCAT(name, ' ', unit_price) ORDER BY position) FROM ka_quote_lines WHERE quote_id = q.id)) FROM ka_quotes q WHERE id = ${T7120_ID:-0}"; }
# B opens the form; a colleague then raises the price and adds a line; B saves only a new title
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=edit&id=$T7120_ID"
T7120_STAMP=$(grep -o 'name="updated_at" value="[^"]*"' "$WORK/response" | sed 's/.*value="//;s/"$//')
t7120_save() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=quotes&action=save" -d "_csrf=$(csrf)" -d "id=$T7120_ID" --data-urlencode "updated_at=$1" -d "title=T7120 renamed" -d customer_name=T7120 \
  -d "line_id[]=1" -d "line_name[]=A" -d "line_quantity[]=1" -d "line_price[]=100" -d "line_item[]=" -d "line_variant[]=" -d "line_code[]=" -d "line_description[]=" -d "line_unit[]=" -d "line_discount[]=" -d "line_vat[]=" -d "next=$2"; }
app_db_php 'Kaleta\Core\Quotes::save($app, (int) $a[1], ["lines" => [["name" => "A", "quantity" => "1", "unit_price" => "5000"], ["name" => "Installation", "quantity" => "1", "unit_price" => "900"]]], (int) $a[0]);' "$T7120_ADMIN" "$T7120_ID" > /dev/null
T7120_CODE=$(t7120_save "$T7120_STAMP" finalise)
expect "4.1.8: the older form changes nothing and does not finalise – the colleague's price and line stay" "$T7120_STAMP|$T7120_CODE|$(t7120_state)" "2026-01-01 08:00:00|200|T7120/draft/A 5000.00,Installation 900.00"
expect "4.1.8: … the form comes back with what was typed, an error and the new stamp" \
  "$(grep -c 'value="T7120 renamed"' "$WORK/response")|$(grep -c '<p class="hlaska hlaska-chyba"' "$WORK/response")|$(grep -c 'name="updated_at" value="2026-01-01 08:00:00"' "$WORK/response" || true)" "1|1|0"
# B has read the message and saves on purpose
t7120_save "$(grep -o 'name="updated_at" value="[^"]*"' "$WORK/response" | sed 's/.*value="//;s/"$//')" "" > /dev/null
expect "4.1.8: … saving the returned form on purpose writes it" "$(t7120_state)" "T7120 renamed/draft/A 100.00"
sq "DELETE FROM ka_quote_lines WHERE quote_id = ${T7120_ID:-0}; DELETE FROM ka_quotes WHERE id = ${T7120_ID:-0}" > /dev/null; setting extensions "$T7120_EXT"
