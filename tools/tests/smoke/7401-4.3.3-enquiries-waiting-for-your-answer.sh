echo "== 4.3.3: enquiries that were read but have no answer are a row on the dashboard and a list of their own"
S7401_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); features +poptavky
sq "DROP TABLE IF EXISTS s7401_kept; CREATE TABLE s7401_kept AS SELECT * FROM ka_poptavky; DELETE FROM ka_poptavky" > /dev/null
S7401_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD"); S7401_NOW=$(site_time)
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s7401-admin', '$S7401_HASH', 'S7401', 's7401@example.com', 'en', 2, '$S7401_NOW', '$S7401_NOW', 0, 'off'), ('s7401-pages', '$S7401_HASH', 'S7401 pages', 's7401p@example.com', 'en', 1, '$S7401_NOW', '$S7401_NOW', 0, 'off');
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'pages' FROM ka_uzivatele WHERE user = 's7401-pages'" > /dev/null
login_to s7401-admin "$WORK/s7401-admin.jar"; login_to s7401-pages "$WORK/s7401-pages.jar"
# s7401_new <name> <when> <status> [column=value…]
s7401_new() { local name="$1" when="$2" status="$3"; shift 3
  sq "INSERT INTO ka_poptavky (datum, formular, email, data, stav) VALUES ('$(site_time "$when")', 'S7401', '$name@example.com', '[[\"Name\",\"S7401 $name\"],[\"Message\",\"Hello\"]]', $status); SELECT LAST_INSERT_ID();"; }
s7401_get() { curl -s -b "$WORK/s7401-${2:-admin}.jar" -c "$WORK/s7401-${2:-admin}.jar" -o "$WORK/response" "$B/admin.php$1"; }
# s7401_row [account]: "count|details|link" of the dashboard's row, or "none" without it
s7401_row() { s7401_get "" "$@"; php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\"?>" . file_get_contents($argv[1])); $x = new DOMXPath($d); $r = $x->query("//li[@data-kind=\"unanswered\"]")->item(0);
  if (!$r) { echo "none"; exit; }
  echo $x->evaluate("string(.//strong)", $r), "|", trim($x->evaluate("string(.//span[@class=\"smltxt\"])", $r)), "|", $x->evaluate("string(.//a/@href)", $r), str_contains($r->getAttribute("class"), "neutral") ? "" : "|not neutral";' -- "$WORK/response"; }
s7401_list() { s7401_get "?module=enquiries&status=unanswered"; grep -oE 'name="oznacene\[\]"( form="[a-z]*")? value="[0-9]*"' "$WORK/response" | sed 's/.*value="//;s/"//' | tr '\n' ' '; }

S7401_A=$(s7401_new old '-9 days -1 hour' 1); S7401_B=$(s7401_new recent '-1 day' 1)
s7401_new new '-4 days' 0 > /dev/null; s7401_new resolved '-4 days' 2 > /dev/null; s7401_new ancient '-31 days' 1 > /dev/null
S7401_X=$(s7401_new answered '-4 days' 1); sq "UPDATE ka_poptavky SET replies = '[{\"at\":\"$S7401_NOW\"}]' WHERE idp = $S7401_X" > /dev/null
S7401_X=$(s7401_new waits '-4 days' 1); sq "UPDATE ka_poptavky SET waiting_since = '$S7401_NOW' WHERE idp = $S7401_X" > /dev/null
S7401_X=$(s7401_new spam '-4 days' 1); sq "UPDATE ka_poptavky SET kategorie = 'spam' WHERE idp = $S7401_X" > /dev/null
S7401_X=$(s7401_new erased '-4 days' 1); sq "UPDATE ka_poptavky SET anonymizovano = '$S7401_NOW' WHERE idp = $S7401_X" > /dev/null
expect "4.3.3: only what was read, has no reply and does not wait for the customer counts – not new, resolved, older than 30 days, spam or erased ones" "$(s7401_row)" "2|the oldest has waited 9 days|/admin.php?module=enquiries&status=unanswered"
expect "4.3.3: … the new one stays in its own row" "$(grep -A4 'data-kind="enquiries"' "$WORK/response" | grep -o '<strong>[0-9]*' | head -1)" "<strong>1"
expect "4.3.3: … the link leads to exactly these, the longest waiting first" "$(s7401_list)" "$S7401_A $S7401_B "
expect "4.3.3: … the list has its tab with the count and says how to clear what was answered elsewhere" \
  "$(grep -c 'status=unanswered" class="aktivni" aria-current="true">Waiting for your answer (2)<' "$WORK/response")$(grep -c 'does not see replies from your own mail program' "$WORK/response")" "11"
expect "4.3.3: a person without Enquiries has no such row" "$(s7401_row pages)" "none"

sq "DELETE FROM ka_poptavky WHERE stav = 0" > /dev/null
s7401_list > /dev/null; curl -s -b "$WORK/s7401-admin.jar" -c "$WORK/s7401-admin.jar" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=enquiries&action=bulk" -d "_csrf=$(csrf)" -d provest=vyridit -d "oznacene[]=$S7401_A" > "$WORK/s7401-to"
expect "4.3.3: marked as resolved in the list – back in the same list, the row counts the other one" "$(grep -c 'module=enquiries&status=unanswered$' "$WORK/s7401-to")|$(s7401_row)" "1|1||/admin.php?module=enquiries&status=unanswered"
s7401_get "?module=enquiries&action=detail&id=$S7401_B"; curl -s -b "$WORK/s7401-admin.jar" -c "$WORK/s7401-admin.jar" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=waiting" -d "_csrf=$(csrf)" -d "idp=$S7401_B" -d waiting=1
expect "4.3.3: … waiting for the customer ends it; the tab goes with the last one" "$(s7401_row)|$(s7401_get "?module=enquiries"; grep -c 'status=unanswered' "$WORK/response")" "none|0"

sq "DELETE FROM ka_poptavky; INSERT INTO ka_poptavky SELECT * FROM s7401_kept; DROP TABLE s7401_kept;
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7401-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's7401-%'" > /dev/null
features --exact "$S7401_FEATURES"; rm -f "$WORK"/s7401*
