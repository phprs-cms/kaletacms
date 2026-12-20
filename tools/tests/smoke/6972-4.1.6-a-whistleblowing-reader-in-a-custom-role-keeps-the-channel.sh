echo "== 4.1.6: the reader of the whistleblowing channel keeps it when a role or the account is saved again"
S6972_WAS=$(sq "SELECT CONCAT_WS('~', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'), (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'whistleblowing_enabled'), (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'whistleblowing_readers'))")
setting extensions "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"),whistleblowing"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=roles&action=new"; TOKEN=$(csrf)
s6972_role() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=roles&action=save" -d "_csrf=$TOKEN" -d "idr=$1" --data-urlencode "nazev=S6972 HR" -d uroven=0 -d 'moduly[]=news' -d "popis=$2"; }
s6972_user() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=users&action=save" -d "_csrf=$TOKEN" -d "idu=$1" -d "user=$2" --data-urlencode "password=$3" -d "admin=r$S6972_ROLE" -d "jmeno=$4"; }
s6972_opens() { curl -s -b "$1" -o /dev/null -w '%{http_code}' "$B/admin.php?module=whistleblowing"; }
s6972_role 0 first; S6972_ROLE=$(sq "SELECT idr FROM ka_role WHERE nazev = 'S6972 HR'")
s6972_user 0 s6972-reader "$PASSWORD" Reader; s6972_user 0 s6972-other "$PASSWORD" Other
S6972_ID=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's6972-reader'")
app_php 'Kaleta\Core\Whistleblowing::saveSetup($app, true, [(int) $argv[1]], "");' "$S6972_ID"
S6972_JAR=$(login_jar s6972-reader); S6972_OTHER=$(login_jar s6972-other)
expect "4.1.6: the appointed reader opens the channel, another member of the role does not" "$(s6972_opens "$S6972_JAR")|$(s6972_opens "$S6972_OTHER")" "200|403"
s6972_role "$S6972_ROLE" second; S6972_A="$(sq "SELECT popis FROM ka_role WHERE idr = $S6972_ROLE")|$(s6972_opens "$S6972_JAR")"
s6972_user "$S6972_ID" s6972-reader '' Renamed
expect "4.1.6: … also after the role and then the account were saved again" "$S6972_A|$(sq "SELECT jmeno FROM ka_uzivatele WHERE idu = $S6972_ID")|$(s6972_opens "$S6972_JAR")|$(s6972_opens "$S6972_OTHER")" "second|200|Renamed|200|403"
app_php 'Kaleta\Core\Whistleblowing::saveSetup($app, true, [], "");'
expect "4.1.6: a reader taken off the list is out" "$(s6972_opens "$S6972_JAR")" "403"
sq "DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's6972-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's6972-%'; DELETE FROM ka_role WHERE nazev = 'S6972 HR'" > /dev/null
IFS='~' read -r S6972_A S6972_B S6972_C <<< "$S6972_WAS"; setting extensions "$S6972_A"; setting whistleblowing_enabled "${S6972_B:-0}"; setting whistleblowing_readers "$S6972_C"
