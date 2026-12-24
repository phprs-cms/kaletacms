echo "== 4.6.0: an open enquiry has the list the person came from beside it"
S7720_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); features +poptavky
sq "DROP TABLE IF EXISTS s7720_kept; CREATE TABLE s7720_kept AS SELECT * FROM ka_poptavky; DELETE FROM ka_poptavky" > /dev/null
S7720_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD"); S7720_NOW=$(site_time)
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s7720-admin', '$S7720_HASH', 'S7720', '', 'en', 2, '$S7720_NOW', '$S7720_NOW', 0, 'off'), ('s7720-pages', '$S7720_HASH', 'S7720 pages', '', 'en', 1, '$S7720_NOW', '$S7720_NOW', 0, 'off');
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'pages' FROM ka_uzivatele WHERE user = 's7720-pages'" > /dev/null
login_to s7720-admin "$WORK/s7720-admin.jar"; login_to s7720-pages "$WORK/s7720-pages.jar"
S7720_ME=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7720-admin'")
# s7720_new <id> <when> <status> <message> [column = value …]
s7720_new() { local id="$1" when="$2" state="$3" text="$4"; shift 4
  sq "INSERT INTO ka_poptavky (idp, datum, formular, email, data, stav) VALUES ($id, '$(site_time "$when")', 'S7720', 'p$id@example.com', '[[\"Name\",\"Person $id\"],[\"Message\",\"$text\"]]', $state)${1:+; UPDATE ka_poptavky SET $1 WHERE idp = $id}" > /dev/null; }
s7720_get() { curl -s -b "$WORK/s7720-${2:-admin}.jar" -c "$WORK/s7720-${2:-admin}.jar" -D "$WORK/s7720-head" -o "$WORK/response" -w '%{http_code}' "$B/admin.php?module=enquiries$1"; }
s7720_open() { s7720_get "&action=detail&id=$1" > /dev/null; }
s7720_queries() { tr -d '\r' < "$WORK/s7720-head" | sed -n 's/^[Xx]-[Kk]aleta-[Qq]ueries: //p'; }
# the column: "<name and count>|<ids in order, * the open one, ! a new one>"
s7720_beside() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\"?>" . file_get_contents($argv[1])); $x = new DOMXPath($d); $n = $x->query("//nav[@data-enquiries-beside]")->item(0);
  if (!$n) { echo "none"; exit; }
  $rows = []; foreach ($x->query(".//li", $n) as $li) { $a = $x->query(".//a", $li)->item(0); parse_str((string) parse_url($a->getAttribute("href"), PHP_URL_QUERY), $q); $rows[] = $q["id"] . ($a->hasAttribute("aria-current") ? "*" : "") . (str_contains($a->textContent, "(new)") ? "!" : ""); }
  echo trim($x->evaluate("string(.//h2)", $n)), "|", implode(" ", $rows);' -- "$WORK/response"; }

s7720_new 1 '-9 days' 1 'First <b>bold</b> & more'; s7720_new 2 '-8 days' 0 'Second'; s7720_new 3 '-7 days' 2 'Third'; s7720_new 4 '-6 days' 1 'Fourth' "prirazeno = $S7720_ME, kategorie = 'sales'"
s7720_new 5 '-5 days' 1 'Fifth' "waiting_since = '$S7720_NOW'"; s7720_new 6 '-4 days' 1 'Sixth' "kategorie = 'spam'"; s7720_new 7 '-3 days' 0 'Seventh oak table'
S7720_LIST=$(s7720_get ''); expect "4.6.0: the list alone opens nothing – no column, the new ones stay new" "$S7720_LIST|$(s7720_beside)|$(sq "SELECT GROUP_CONCAT(idp ORDER BY idp) FROM ka_poptavky WHERE stav = 0")" "200|none|2,7"
s7720_open 4; expect "4.6.0: the whole list beside the open one, spam left out, new ones marked – and only the open one becomes read" "$(s7720_beside)|$(sq "SELECT GROUP_CONCAT(idp ORDER BY idp) FROM ka_poptavky WHERE stav = 0")" "All enquiries (6)|7! 5 4* 3 2! 1|2,7"
expect "4.6.0: the enquiry comes before its list in the page" "$(php -r '$h = file_get_contents($argv[1]); echo strpos($h, "id=\"reply\"") < strpos($h, "data-enquiries-beside") ? "after" : "before";' -- "$WORK/response")" "after"
expect "4.6.0: what a visitor wrote is text" "$(grep -cF 'First &lt;b&gt;bold&lt;/b&gt; &amp; more' "$WORK/response")|$(grep -cF 'First <b>' "$WORK/response")" "1|0"
s7720_open 7; expect "4.6.0: opening a new one marks it read, it stays in its place" "$(s7720_beside)" "All enquiries (6)|7* 5 4 3 2! 1"

s7720_get '&status=otevrene' > /dev/null; s7720_open 2; expect "4.6.0: the tab the person came from" "$(s7720_beside)" "To do (4)|7 4 2* 1"
sq "UPDATE ka_poptavky SET stav = 2 WHERE idp = 2" > /dev/null; s7720_open 2; expect "4.6.0: resolved meanwhile – it stands first, the others stay and the count is of the tab" "$(s7720_beside)" "To do (3)|2* 7 4 1"
expect "4.6.0: the name of the list leads back to the same list" "$(grep -A1 'id="enquiries-beside"' "$WORK/response" | grep -c 'module=enquiries&amp;status=otevrene"')" "1"
s7720_get '&status=unanswered' > /dev/null; s7720_open 4; expect "4.6.0: Waiting for your answer – the longest wait first, as in the list" "$(s7720_beside)" "Waiting for your answer (3)|1 4* 7"
s7720_get '&status=waiting' > /dev/null; s7720_open 1; expect "4.6.0: Waiting for the customer, opened one that does not wait" "$(s7720_beside)" "Waiting for the customer (1)|1* 5"
s7720_get '&status=moje&category=sales' > /dev/null; s7720_open 4; expect "4.6.0: a tab and a kind" "$(s7720_beside)" "Mine · Sales (1)|4*"
s7720_get '&search=oak' > /dev/null; s7720_open 7; expect "4.6.0: a search" "$(s7720_beside)" "“oak” (1)|7*"
s7720_get '&search=%3Cb%3E' > /dev/null; s7720_open 1; expect "4.6.0: … with a tag in it is text" "$(s7720_beside)|$(grep -c '“<b>”' "$WORK/response")" "“<b>” (1)|1*|0"
s7720_get '&category=spam' > /dev/null; s7720_open 6; expect "4.6.0: spam when it was asked for" "$(s7720_beside)" "Spam (1)|6*"
s7720_get '' > /dev/null; s7720_open 6; expect "4.6.0: … opened by its address it brings no other spam and does not count" "$(s7720_beside)" "All enquiries (6)|6* 7 5 4 3 2 1"

# resolved from the open enquiry the person stays on it, from the list they stay in the list
s7720_status() { curl -s -b "$WORK/s7720-admin.jar" -c "$WORK/s7720-admin.jar" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=enquiries&action=status" -d "_csrf=$(csrf)" -d "idp=$1" -d "stav=$2" ${3:+-d "from=$3"} | sed 's/.*module=enquiries//'; }
s7720_get '&status=otevrene' > /dev/null; s7720_open 1; S7720_STAY=$(s7720_status 1 2 detail); s7720_open 1
S7720_SAID=$(grep -c 'The enquiry is resolved.' "$WORK/response")$(grep -c '>Reopen</button>' "$WORK/response"); S7720_AGAIN=$(s7720_status 1 1 detail); s7720_open 1; S7720_FROM=$(s7720_status 1 2); s7720_get '' > /dev/null
sq "UPDATE ka_poptavky SET stav = 1 WHERE idp = 1" > /dev/null
expect "4.6.0: resolved and opened again on the enquiry – both stay there; from the list back to its tab" "$S7720_STAY|$S7720_SAID|$S7720_AGAIN|$S7720_FROM" "&action=detail&id=1|11|&action=detail&id=1|&status=otevrene"
s7720_open 4; expect "4.6.0: the bar names the responsible person and leads to Handling" "$(grep -c 'href="#handling" data-record-responsible aria-label="Responsible person: S7720"' "$WORK/response")$(grep -c 'id="handling"' "$WORK/response")" "11"

expect "4.6.0: a person without Enquiries gets no detail and no list" "$(s7720_get '&action=detail&id=4' pages)|$(s7720_beside)" "403|none"
sq "INSERT INTO ka_applications (id, received_at, status_at, last_activity_at, data, source_enquiry_id) SELECT 7720, datum, datum, datum, '[]', idp FROM ka_poptavky WHERE idp = 5" > /dev/null
s7720_open 4; expect "4.6.0: an enquiry moved to Applications is not in the column" "$(s7720_beside)" "All enquiries (5)|7 4* 3 2 1"; sq "DELETE FROM ka_applications WHERE id = 7720" > /dev/null
sq "UPDATE ka_poptavky SET anonymizovano = '$S7720_NOW' WHERE idp = 3" > /dev/null; s7720_open 4; expect "4.6.0: an anonymised one shows its form, nothing of the person" "$(s7720_beside)|$(grep -c 'Person 3\|Third' "$WORK/response")" "All enquiries (6)|7 5 4* 3 2 1|0"

S7720_FEW=$(s7720_queries); s7720_get '' > /dev/null
for S7720_I in $(seq 11 70); do s7720_new "$S7720_I" '-1 hour' 1 'More'; done
s7720_open 4; expect "4.6.0: sixty more enquiries add no query" "$(s7720_queries)" "$S7720_FEW"
expect "4.6.0: 25 at most, the last ones for an enquiry near the end" "$(s7720_beside)" "All enquiries (66)|$(seq -s ' ' 29 -1 11 | sed 's/ $//') 7 5 4* 3 2 1"
s7720_open 40; expect "4.6.0: … twelve on each side in the middle" "$(s7720_beside)" "All enquiries (66)|$(seq 52 -1 28 | sed 's/^40$/40*/' | tr '\n' ' ' | sed 's/ $//')"
s7720_open 70; expect "4.6.0: … the first ones at the start, and a way to the rest" "$(s7720_beside)|$(grep -c '>Open the list<' "$WORK/response")" "All enquiries (66)|$(seq 70 -1 46 | sed 's/^70$/70*/' | tr '\n' ' ' | sed 's/ $//')|1"
s7720_get '&status=otevrene' > /dev/null; sq "UPDATE ka_poptavky SET stav = 2 WHERE idp = 40" > /dev/null; s7720_open 40; expect "4.6.0: resolved in the middle of a long list – it stands first and keeps its neighbours" "$(s7720_beside)" "To do (62)|40* $(seq 52 -1 28 | grep -v '^40$' | tr '\n' ' ' | sed 's/ $//')"

sq "DELETE FROM ka_poptavky; INSERT INTO ka_poptavky SELECT * FROM s7720_kept; DROP TABLE s7720_kept;
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7720-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's7720-%'" > /dev/null
features --exact "$S7720_FEATURES"; rm -f "$WORK"/s7720*
