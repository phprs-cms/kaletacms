echo "== 4.1.6: a form sent after the sign-in expired is not a sign-in attempt for the account it edits"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=users&action=new"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=users&action=save" -d "_csrf=$(csrf)" -d idu=0 -d user=s6975-ed --data-urlencode "password=$PASSWORD" -d admin=0
sq "DELETE FROM ka_kontrola_ip WHERE typ = 'login'" > /dev/null
S6975_JAR="$WORK/jar-s6975"; rm -f "$S6975_JAR"; curl -s -c "$S6975_JAR" -o "$WORK/response" "$B/admin.php"; S6975_TOKEN=$(csrf) # a browser with a valid token and no signed-in user
S6975_LOG=$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'prihlaseni' AND akce = 'neuspech'")
S6975_HTTP=$(curl -s -b "$S6975_JAR" -c "$S6975_JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=users&action=save" -d "_csrf=$S6975_TOKEN" -d idu=2 -d user=s6975-ed -d password=another-password-1 -d jmeno=Changed)
s6975_counts() { sq "SELECT CONCAT_WS('|', (SELECT pocet_chyb FROM ka_uzivatele WHERE user = 's6975-ed'), (SELECT COUNT(*) FROM ka_kontrola_ip WHERE typ = 'login'), (SELECT COUNT(*) FROM ka_protokol WHERE modul = 'prihlaseni' AND akce = 'neuspech') - $S6975_LOG)"; }
expect "4.1.6: the sign-in page says why, names nobody, and nothing is counted or logged" \
  "$S6975_HTTP|$(grep -c 'class="hlaska hlaska-chyba" role="alert"' "$WORK/response")|$(grep -c -e s6975-ed -e "dočasně" "$WORK/response")|$(s6975_counts)" "401|1|0|0|0|0"
# the sign-in form itself works as before: a wrong password counts, the right one signs in
curl -s -b "$S6975_JAR" -c "$S6975_JAR" -o "$WORK/response" -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=s6975-ed -d password=wrong
S6975_A=$(s6975_counts)
expect "4.1.6: … while the sign-in form counts a wrong password and lets the right one in" \
  "$S6975_A|$(curl -s -b "$S6975_JAR" -c "$S6975_JAR" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=s6975-ed --data-urlencode "password=$PASSWORD")" "1|1|1|302"
sq "DELETE FROM ka_kontrola_ip WHERE typ = 'login'; DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user = 's6975-ed'); DELETE FROM ka_uzivatele WHERE user = 's6975-ed'" > /dev/null
