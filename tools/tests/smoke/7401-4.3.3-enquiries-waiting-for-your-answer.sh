echo "== 4.3.3: enquiries that were read but have no answer are a row on the dashboard and a list of their own"
S7401_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); features +poptavky +quotes; S7401_QUOTE=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_quotes"); S7401_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events"); S7401_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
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

# review: a quote sent from the enquiry is an answer; "Customer answered" puts the enquiry back – the 30 days run from that moment
s7401_post() { s7401_get "?module=enquiries&action=detail&id=$2"; curl -s -b "$WORK/s7401-admin.jar" -c "$WORK/s7401-admin.jar" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=$1" -d "_csrf=$(csrf)" -d "idp=$2" "${@:3}"; }
s7401_work() { s7401_get "?module=my_work"; sed -n '/data-list="unassigned"/,/<\/section>/p' "$WORK/response" | grep -oE 'data-enquiry="[0-9]+"' | tr -dc '0-9\n' | sort -n | tr '\n' ' '; } # My work: the ones nobody is responsible for
s7401_quote() { app_db_php 'echo Kaleta\Core\Quotes::save($app, null, ["customer" => ["name" => "S7401", "email" => "s7401q@example.com"], "title" => "S7401", "enquiry_id" => (int) $a[0], "lines" => [["name" => "Work", "quantity" => "1", "unit" => "h", "unit_price" => "100", "vat_rate" => "21"]], "valid_days" => 21], (int) $a[1])["id"];' "$1" "$S7401_ME"; }
S7401_ME=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7401-admin'")
sq "DELETE FROM ka_poptavky" > /dev/null; S7401_Q=$(s7401_new quoted '-5 days -1 hour' 1); S7401_ID=$(s7401_quote "$S7401_Q")
expect "4.3.3: a quote that is only a draft answers nothing – the row, the list and My work name the enquiry" "$(s7401_row)|$(s7401_list)|$(s7401_work)" "1|the oldest has waited 5 days|/admin.php?module=enquiries&status=unanswered|$S7401_Q |$S7401_Q "
app_db_php 'Kaleta\Core\Quotes::markSent($app, (int) $a[0], (int) $a[1]);' "$S7401_ID" "$S7401_ME"
expect "4.3.3: … once it is sent, the enquiry is answered in all three" "$(s7401_row)|$(s7401_list)|$(s7401_work)" "none||"
sq "UPDATE ka_quotes SET sent_at = '$(site_time '-2 days')' WHERE id = $S7401_ID" > /dev/null
s7401_post waiting "$S7401_Q" -d waiting=1; s7401_post waiting "$S7401_Q" -d waiting=0
expect "4.3.3: … the customer answered the quote – it waits for us again, since today (4.5.0: and it is mine)" "$(s7401_row)|$(s7401_list)" "1|1 assigned to you|/admin.php?module=enquiries&status=unanswered|$S7401_Q "

sq "DELETE FROM ka_poptavky" > /dev/null; S7401_C=$(s7401_new customer '-40 days' 1); S7401_H=$(s7401_new hand '-41 days' 1)
sq "UPDATE ka_poptavky SET waiting_since = '$(site_time '-35 days')'; UPDATE ka_poptavky SET replies = '[{\"at\":\"$(site_time '-35 days')\",\"by\":\"S7401\",\"text\":\"First {answer}\",\"status\":\"sent\"}]' WHERE idp = $S7401_C" > /dev/null
S7401_BEFORE=$(s7401_row); s7401_post waiting "$S7401_C" -d waiting=0; s7401_post waiting "$S7401_H" -d waiting=0
expect "4.3.3: Customer answered on enquiries older than 30 days, with a reply from Kaleta and without one – both wait for us, since today" \
  "$S7401_BEFORE|$(s7401_row)|$(s7401_list)" "none|2||/admin.php?module=enquiries&status=unanswered|$S7401_C $S7401_H "
s7401_get "?module=enquiries&action=detail&id=$S7401_C"; S7401_SHOWN=$(grep -c 'data-thread-item="reply"' "$WORK/response"); s7401_get "?module=enquiries&action=detail&id=$S7401_H"
expect "4.3.3: … the conversation shows only the real replies" "$S7401_SHOWN|$(grep -c 'data-thread-item="reply"' "$WORK/response")" "1|0"
sq "UPDATE ka_poptavky SET replies = REPLACE(replies, SUBSTRING(replies, 3, 19), '$(site_time '-3 days -1 hour')') WHERE idp = $S7401_C; UPDATE ka_poptavky SET replies = REPLACE(replies, SUBSTRING(replies, 3, 19), '$(site_time '-31 days')') WHERE idp = $S7401_H" > /dev/null
expect "4.3.3: … the days and the 30 days count from that moment" "$(s7401_row)|$(s7401_list)" "1|the oldest has waited 3 days|/admin.php?module=enquiries&status=unanswered|$S7401_C "
S7401_FROM=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'mail_from'"); sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz')" > /dev/null
s7401_get "?module=enquiries&action=detail&id=$S7401_C"; curl -s -b "$WORK/s7401-admin.jar" -c "$WORK/s7401-admin.jar" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=reply" -d "_csrf=$(csrf)" -d "id=$S7401_C" -d subject=S7401 --data-urlencode "text=Second answer" -d after=open
expect "4.3.3: … the next reply ends it" "$(sq "SELECT CONCAT(stav, '|', replies LIKE '[{%', '|', JSON_LENGTH(replies)) FROM ka_poptavky WHERE idp = $S7401_C")|$(s7401_row)" "1|1|2|none"
sq "DELETE FROM ka_nastaveni WHERE promenna = 'mail_from'${S7401_FROM:+; INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', '$S7401_FROM')}" > /dev/null

sq "DELETE FROM ka_quote_lines WHERE quote_id > $S7401_QUOTE; DELETE FROM ka_quotes WHERE id > $S7401_QUOTE; DELETE FROM ka_posta WHERE komu = 'customer@example.com'; DELETE FROM ka_protokol WHERE idp > $S7401_LOG; DELETE FROM ka_events WHERE id > $S7401_EVENT" > /dev/null
sq "DELETE FROM ka_poptavky; INSERT INTO ka_poptavky SELECT * FROM s7401_kept; DROP TABLE s7401_kept;
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7401-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's7401-%'" > /dev/null
features --exact "$S7401_FEATURES"; rm -f "$WORK"/s7401*
