echo "== 4.3.1: Add closed day saves what else was typed on Business details"
S7354_HOURS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'company_hours'"); S7354_CITY=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'company_city'")
S7354_DAY=$(php -r 'echo date("Y-m-d", time() + 40 * 86400);')
s7354_post() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=business"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=business&action=hours_add" -d "_csrf=$(csrf)" -d tab=company -d exception_closed=1 -d exception_notice=5 "$@"
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=business"; }
s7354_state() { echo "$(sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_hours_exceptions WHERE note = 'S7354'), '|', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'company_hours'), '|', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'company_city'))")"; }
s7354_post -d "exception_from=$S7354_DAY" -d exception_note=S7354 --data-urlencode "company_hours=Mo-Fr 9:00-17:00" -d company_city=S7354
expect "4.3.1: the closed day and the other fields are stored together" "$(s7354_state)" "1|Mo-Fr 9:00-17:00|S7354"
expect "4.3.1: … both are said" "$(grep -c 'class="hlaska hlaska-ok"' "$WORK/response")" "2"
s7354_post -d "exception_from=$S7354_DAY" -d exception_note=S7354
expect "4.3.1: without the other fields (a script) they keep their values" "$(s7354_state)" "2|Mo-Fr 9:00-17:00|S7354"
s7354_post -d company_city=S7354-2
expect "4.3.1: without a date it says why, and the other fields are saved" "$(s7354_state)|$(grep -c 'class="hlaska hlaska-chyba"' "$WORK/response")" "2|Mo-Fr 9:00-17:00|S7354-2|1"
sq "DELETE FROM ka_hours_exceptions WHERE note = 'S7354'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('company_hours', '$S7354_HOURS'), ('company_city', '$S7354_CITY')" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
