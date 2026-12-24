echo "== 4.5.0: the frame – one bar with the only h1, the requests to Claude in the menu by the person's rights"
S7600_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); features +claude
sq "DROP TABLE IF EXISTS ka_s7600, ka_s7600m; CREATE TABLE ka_s7600 AS SELECT * FROM ka_requests; CREATE TABLE ka_s7600m AS SELECT * FROM ka_request_messages; DELETE FROM ka_requests" > /dev/null # only the requests of this section
S7600_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'"); S7600_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno) VALUES ('s7600-editor', '$S7600_HASH', 'Editor S7600', '', 'en', 1, '$(site_time)', '$(site_time)'), ('s7600-author', '$S7600_HASH', 'Author S7600', '', 'en', 0, '$(site_time)', '$(site_time)');
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.ident FROM ka_uzivatele JOIN (SELECT 'pages' AS ident UNION SELECT 'requests') m WHERE user = 's7600-editor'; INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'news' FROM ka_uzivatele WHERE user = 's7600-author'" > /dev/null
# s7600_new <title> <status> [sender of the last message]
s7600_new() { local id; id=$(sq "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status, done_at) VALUES ('$(site_time)', '$(site_time)', $S7600_ADMIN, '$1', 'x', '$2', $([ "$2" = done ] && echo "'$(site_time)'" || echo NULL)); SELECT LAST_INSERT_ID();")
  [ -z "${3:-}" ] || sq "INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) VALUES ($id, '$3', 'x', 'S7600', '$(site_time)')" > /dev/null; echo "$id"; }
# s7600_menu <file>: the section Ask Claude – [count] then each request (! = the dot), * = the current one
s7600_menu() { php -r '$h = (string) file_get_contents($argv[1]); if (!preg_match("#<li class=\"menu-claude\">.*?</ul></li>#s", $h, $m)) { echo "none"; exit; } echo preg_match("#menu-pocet\" aria-hidden=\"true\">([0-9+]+)#", $m[0], $c) ? $c[1] : 0;
  preg_match_all("#<li class=\"menu-pozadavek( aktivni)?\">.*?menu-tecka( menu-tecka-ceka)?\".*?menu-pozadavek-nazev\">([^<]*)</span><span class=\"navod-skryte\"> – ([^<]*)#s", $m[0], $r, PREG_SET_ORDER); foreach ($r as $x) { echo " | ", $x[2] !== "" ? "!" : "", $x[1] !== "" ? "*" : "", $x[3], ": ", $x[4]; }' -- "$1"; }
s7600_sign() { local t; t=$(curl -s -c "$WORK/jar-$1" "$B/admin.php" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'); curl -s -b "$WORK/jar-$1" -c "$WORK/jar-$1" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$t" -d "user=$1" --data-urlencode "password=$PASSWORD"; }
s7600_as() { curl -s -b "$WORK/jar-$1" -o "$WORK/response" -w '%{http_code}' "$B/admin.php$2"; }
s7600_sign s7600-editor; s7600_sign s7600-author
s7600_as s7600-editor "?module=pages" > /dev/null; expect "4.5.0 menu: without a request only the ways to the list and to a new one" "$(s7600_menu "$WORK/response")|$(grep -c 'class="menu-novy" href="/admin.php?module=requests&amp;action=new"' "$WORK/response")" "0|1"
S7600_DONE=$(s7600_new "Hotový" done reviewed)
s7600_as s7600-editor "?module=pages" > /dev/null; expect "4.5.0 menu: a finished request when there is no other" "$(s7600_menu "$WORK/response")" "0 | Hotový: Done"
S7600_ASKS=$(s7600_new "Dotaz" in_progress claude); S7600_READY=$(s7600_new "Ke kontrole" done finished); for i in 1 2 3 4; do S7600_NEW=$(s7600_new "Nový $i" new); done
s7600_as s7600-editor "?module=requests&action=detail&id=$S7600_ASKS" > /dev/null
expect "4.5.0 menu: those that wait for a person first with a dot, then the newest open ones, five at most; the open one is marked" "$(s7600_menu "$WORK/response")" \
  "2 | !Ke kontrole: Ready for review | !*Dotaz: Claude wrote to you | Nový 4: Waiting for Claude | Nový 3: Waiting for Claude | Nový 2: Waiting for Claude"
s7600_as s7600-editor "" > /dev/null; expect "4.5.0: the dashboard names the same waiting requests in the same order as the menu, in the same words" \
  "$(perl -0ne 'my ($m) = m{<main.*?</main>}s ? $& : ""; print join(",", $m =~ /module=requests&amp;action=detail&amp;id=(\d+)/g)' "$WORK/response")|$(perl -0ne 'my ($m) = m{(<main.*?</main>)}s; print $m =~ /Claude wrote to you/ && $m =~ /Ready for review/ ? 1 : 0' "$WORK/response")" "$S7600_READY,$S7600_ASKS|1"
s7600_as s7600-editor "?module=requests&action=detail&id=$S7600_ASKS" > /dev/null
expect "4.5.0 frame: a request has one h1 with its title, in the bar, and one current item of the menu" "$(grep -o '<h1' "$WORK/response" | wc -l | tr -d ' ')|$(perl -0ne 'print m{<header class="horni-lista">.*?<h1>Dotaz</h1>.*?</header>}s ? 1 : 0' "$WORK/response")|$(perl -0ne 'print scalar(() = (m{<ul class="menu".*?</nav>}s ? $& : "") =~ /aria-current/g)' "$WORK/response")" "1|1|1"
s7600_as s7600-editor "?module=requests" > /dev/null; expect "4.5.0 menu: the list has the count of the menu – and the requests are in the menu once" \
  "$(grep -o 'data-request-state="review"' "$WORK/response" | wc -l | tr -d ' ')|$(perl -0ne 'print m{<ul class="menu".*?</nav>}s ? scalar(() = $& =~ m{module=requests"}g) : "?"' "$WORK/response")" "1|2"
expect "4.5.0 menu: a news author has no section" "$(s7600_as s7600-author "?module=news")|$(s7600_menu "$WORK/response")|$(grep -c 'module=requests' "$WORK/response" || true)" "200|none|0"
admin_page "module=tags" > /dev/null; expect "4.5.0 menu: for an administrator the group Claude keeps its settings, the requests are not in it" "$(perl -0ne 'print m{data-menu-skupina="claude".*?</details>}s ? ($& =~ /module=claude_settings"/ ? 1 : 0) . "|" . ($& =~ /module=requests/ ? 1 : 0) : "?"' "$WORK/response")" "1|0"
features -claude; s7600_as s7600-editor "?module=pages" > /dev/null; expect "4.5.0 menu: no section while Claude is switched off" "$(s7600_menu "$WORK/response")|$(grep -c 'module=requests' "$WORK/response" || true)" "none|0"; features +claude
sq "RENAME TABLE ka_requests TO ka_requests_s7600" > /dev/null
expect "4.5.0 frame: an error while reading the requests breaks no page, the way to them stays and the log knows" "$(s7600_as s7600-editor "?module=pages&action=new")|$(s7600_menu "$WORK/response")|$(grep -c 'ka_requests.*Requests' "$WORK/web/storage/log/chyby.log")" "200|0|1"
sed -i.bak "/ka_requests' doesn't exist/d" "$WORK/web/storage/log/chyby.log"; rm -f "$WORK/web/storage/log/chyby.log.bak"
sq "RENAME TABLE ka_requests_s7600 TO ka_requests" > /dev/null
for u in '' '?module=pages' '?module=media' '?module=settings' '?action=account' '?action=inbox' '?module=users' '?module=status'; do printf '%s ' "$(curl -s -b "$JAR" "$B/admin.php$u" | grep -o '<h1' | wc -l | tr -d ' ')"; done > "$WORK/s7600"
expect "4.5.0 frame: every screen has exactly one h1" "$(cat "$WORK/s7600")" "1 1 1 1 1 1 1 1 "
expect "4.5.0 frame: a wrong sign-in and the reset of a password keep their own heading" "$(curl -s "$B/admin.php" | grep -o '<h1' | wc -l | tr -d ' ')|$(curl -s "$B/admin.php?action=password" | grep -o '<h1' | wc -l | tr -d ' ')" "1|1"
sq "DELETE FROM ka_requests; INSERT INTO ka_requests SELECT * FROM ka_s7600; INSERT INTO ka_request_messages SELECT * FROM ka_s7600m; DROP TABLE ka_s7600, ka_s7600m; DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 's7600-%'); DELETE FROM ka_uzivatele WHERE user LIKE 's7600-%'" > /dev/null; features --exact "$S7600_FEATURES"
