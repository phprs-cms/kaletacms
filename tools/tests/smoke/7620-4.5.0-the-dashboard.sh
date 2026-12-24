echo "== 4.5.0: the dashboard in one column – one list of everything that waits, one line about visits, short links"
S7620_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7620_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
features novinky,poptavky,statistika,presmerovani,claude
# what other sections left is put aside (back at the end); the section has its own requests, enquiries, drafts and visits
sq "DROP TABLE IF EXISTS ka_s7620_r, ka_s7620_e, ka_s7620_v, ka_s7620_s, ka_s7620_m, ka_s7620_n;
  CREATE TABLE ka_s7620_r AS SELECT id, status, author_id FROM ka_requests; UPDATE ka_requests SET status = 'declined', author_id = 0;
  CREATE TABLE ka_s7620_e AS SELECT idp, stav, prirazeno FROM ka_poptavky; UPDATE ka_poptavky SET stav = 2, prirazeno = NULL;
  CREATE TABLE ka_s7620_m AS SELECT ido, staged_at FROM ka_media WHERE staged_at IS NOT NULL; UPDATE ka_media SET staged_at = NULL;
  CREATE TABLE ka_s7620_n AS SELECT idc, smazano FROM ka_novinky; UPDATE ka_novinky SET smazano = '$(site_time)' WHERE visible = 0;
  CREATE TABLE ka_s7620_v AS SELECT * FROM ka_stat_dny; DELETE FROM ka_stat_dny; CREATE TABLE ka_s7620_s AS SELECT * FROM ka_nastaveni WHERE promenna = 'stats_confirmed_since'; DELETE FROM ka_nastaveni WHERE promenna = 'stats_confirmed_since'" > /dev/null
s7620_user() { sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, potvrzeno) VALUES ('$1', '$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PASSWORD")', '$1', '$1@example.cz', $2, '$(site_time)');
    INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.ident FROM ka_uzivatele JOIN ($3) m WHERE user = '$1'" > /dev/null
  rm -f "$WORK/jar-$1"; curl -s -c "$WORK/jar-$1" -o "$WORK/response2" "$B/admin.php"; curl -s -b "$WORK/jar-$1" -c "$WORK/jar-$1" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf_of "$WORK/response2")" -d "user=$1" --data-urlencode "password=$PASSWORD"; }
s7620_user s7620-shop 1 "SELECT 'enquiries' AS ident"; s7620_user s7620-author 0 "SELECT 'news' AS ident"
S7620_SHOP=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7620-shop'"); S7620_AUTHOR=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7620-author'")
s7620_get() { admin_page_as '' "${1:-$JAR}" > /dev/null; }
# s7620_rows [open|all]: kind[=count] of the rows, those before "Show more" or all
s7620_rows() { php -r '$h = (string) file_get_contents($argv[1]); preg_match("#<section class=\"pozornost\".*?</section>#s", $h, $m); $h = $m[0] ?? ""; $h = $argv[2] === "open" ? explode("<details>", $h)[0] : $h;
  preg_match_all("#<li class=\"pozornost-radek [^>]*data-kind=\"([a-z_]+)\".*?</li>#s", $h, $m); echo implode(" ", array_map(fn ($r, $k) => $k . (preg_match("#<strong>([^<]*)</strong></a>#", $r, $n) ? "=" . $n[1] : ""), $m[0], $m[1]));' -- "$WORK/response" "${1:-all}"; }
# s7620_request <title> <status> <author> [sender of the last message]
s7620_request() { local id; id=$(sq "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status, done_at) VALUES ('$(site_time '-2 days')', '$(site_time)', $3, 'S7620 $1', 'x', '$2', $([ "$2" = done ] && echo "'$(site_time)'" || echo NULL)); SELECT LAST_INSERT_ID();")
  [ -z "${4:-}" ] || sq "INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) VALUES ($id, 'claude', 'Claude', 'x', '$(site_time)')$([ "$4" = claude ] || echo ", ($id, '$4', 'x', '', '$(site_time)')")" > /dev/null; echo "$id"; }

S7620_REVIEW=$(s7620_request "ceník <b>" "done" "$S7620_SHOP" finished); S7620_ASKS=$(s7620_request "otázka" in_progress "$S7620_ADMIN" claude); S7620_NEW=$(s7620_request "čeká na Clauda" new "$S7620_ADMIN")
s7620_get
s7620_request_row() { php -r '$h = strstr((string) file_get_contents($argv[1]), "<main"); foreach (explode("<li ", $h) as $r) { if (str_contains($r, "module=requests&amp;action=detail&amp;id=$argv[2]\"")) { preg_match("#<a [^>]*>(.*?)</a>#s", $r, $t); preg_match("#data-request-state=\"([a-z_]+)\">([^<]*)<#", $r, $s); echo strip_tags($t[1]), "|", $s[1] ?? "", "|", $s[2] ?? ""; } }' -- "$WORK/response" "$1"; }
expect "4.5.0 list: a request ready for review and a question from Claude are rows with their name and state; one that waits for Claude is not" \
  "$(s7620_request_row "$S7620_REVIEW")|$(s7620_request_row "$S7620_ASKS")|$(s7620_request_row "$S7620_NEW")" "S7620 ceník &lt;b&gt;|review|Připraveno ke kontrole|S7620 otázka|in_progress|Claude vám napsal|"
expect "4.5.0 list: … and no row counts them once more" "$(s7620_rows | tr ' ' '\n' | grep -c '^request$')|$(s7620_rows | grep -c requests_done || true)" "2|0"
# the session in which Claude asked is undone: the note about it answers nobody, so the question still waits; the same for a message
# Claude adds after a person confirmed the request
app_db_php 'Kaleta\Core\Requests::sessionUndone($app, ['"$S7620_ASKS"' => null], 987654, "Admin", false);' > /dev/null
S7620_AFTER=$(s7620_request "dodatek" "done" "$S7620_ADMIN" finished); sq "INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) VALUES ($S7620_AFTER, 'reviewed', 'x', '', '$(site_time)')" > /dev/null
s7620_get; expect "4.5.0 list: a confirmed request does not wait" "$(s7620_request_row "$S7620_AFTER")" ""
sq "INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) VALUES ($S7620_AFTER, 'claude', 'Claude', 'ještě jedna věc', '$(site_time '+1 minute')')" > /dev/null
s7620_get; expect "4.5.0 list: a question stays after its session was undone, and a message after the confirmation waits too – the menu counts them" \
  "$(s7620_request_row "$S7620_ASKS")|$(s7620_request_row "$S7620_AFTER")|$(grep -c 'čeká na vás: 3<' "$WORK/response")" "S7620 otázka|in_progress|Claude vám napsal|S7620 dodatek|done|Claude vám napsal|1"
admin_page "module=requests" > /dev/null; expect "4.5.0 list: the list of requests says the same words" "$(grep -c 'data-request-state="[a-z_]*">Claude vám napsal<' "$WORK/response")" "2"
sq "UPDATE ka_requests SET done_at = '$(site_time '-20 days')' WHERE id = $S7620_AFTER" > /dev/null; s7620_get; expect "4.5.0 list: … for two weeks" "$(s7620_request_row "$S7620_AFTER")" ""
sq "DELETE FROM ka_requests WHERE id = $S7620_AFTER" > /dev/null
s7620_get "$WORK/jar-s7620-shop"; expect "4.5.0 list: a person without the Requests section sees none and has no Ask Claude box; the quick buttons lead" \
  "$(s7620_rows | grep -c request || true)|$(grep -c 'ask-claude-nadpis' "$WORK/response" || true)|$(grep -oE 'class="(ask-claude|navigace-radek prehled-rychle|pozornost|pozornost-klid)"' "$WORK/response" | head -1)" '0|0|class="navigace-radek prehled-rychle"'
expect "4.5.0: one heading of the page, drawn by the frame, and one copy of the quick buttons" "$(grep -c '<h1' "$WORK/response")|$(grep -c 'module=business#opening-hours"\|prehled-rychle' "$WORK/response")" "1|1"

# enquiries: three new (one mine), two opened without an answer (one mine), one of mine that waits for the customer
sq "INSERT INTO ka_poptavky (datum, formular, email, data, stav, prirazeno, waiting_since) VALUES ('$(site_time '-3 days')', 'S7620', 'a@example.cz', '[]', 0, $S7620_ADMIN, NULL), ('$(site_time '-1 hour')', 'S7620', 'b@example.cz', '[]', 0, NULL, NULL), ('$(site_time '-1 hour')', 'S7620', 'c@example.cz', '[]', 0, NULL, NULL),
  ('$(site_time '-1 hour')', 'S7620', 'd@example.cz', '[]', 1, $S7620_ADMIN, NULL), ('$(site_time '-1 hour')', 'S7620', 'e@example.cz', '[]', 1, NULL, NULL), ('$(site_time '-1 hour')', 'S7620', 'f@example.cz', '[]', 1, $S7620_ADMIN, '$(site_time)')" > /dev/null
s7620_get
expect "4.5.0 list: each enquiry is counted once – mine are said in the rows that count them, the others have a row to Mine; the menu shows the same number of new ones" \
  "$(s7620_rows | tr ' ' '\n' | grep -E '^(enquiries|unanswered|assigned_other)=' | tr '\n' ' ')|$(grep -c 'přiděleno vám: 1' "$WORK/response")|$(grep -A3 'data-kind="enquiries"' "$WORK/response" | grep -c 'nejstarší')|$(grep -o 'module=enquiries"[^>]*>.*menu-pocet" aria-hidden="true">[0-9]*' "$WORK/response" | grep -o '[0-9]*$')" "enquiries=3 unanswered=2 assigned_other=1 |2|1|3"
expect "4.5.0 links: at most three enquiries and three edited things, one line each" "$(php -r 'preg_match_all("#<section aria-labelledby=\"prehled-(poptavky|upravene)-nadpis\">(.*?)</section>#s", (string) file_get_contents($argv[1]), $m); echo implode(" ", array_map(fn ($s) => substr_count($s, "<li>"), $m[2]));' -- "$WORK/response")" "3 3"

# a moved twin (an application holds the same enquiry) is in no list, so it is in no count of mine either
S7620_TWIN=$(sq "SELECT idp FROM ka_poptavky WHERE formular = 'S7620' AND email = 'f@example.cz'"); sq "INSERT INTO ka_applications (source_enquiry_id, received_at, name, status, data, status_at, last_activity_at) SELECT idp, datum, 'S7620', 'new', '[]', datum, datum FROM ka_poptavky WHERE idp = $S7620_TWIN" > /dev/null
s7620_get; expect "4.5.0 list: an enquiry that moved to Applications does not count as mine" "$(s7620_rows | grep -c assigned_other || true)" "0"; sq "DELETE FROM ka_applications WHERE name = 'S7620' AND source_enquiry_id = $S7620_TWIN" > /dev/null

# drafts of a news author: told apart in the row of the drafts; the author has a row for their own
sq "INSERT INTO ka_novinky (titulek, seo_link, uvod, text, tema, autor, datum, visible, zmeneno) SELECT CONCAT('S7620 koncept ', n), CONCAT('s7620-', n), '', '', (SELECT MIN(idt) FROM ka_kategorie), IF(n = 1, $S7620_ADMIN, $S7620_AUTHOR), '$(site_time)', 0, '$(site_time)' FROM (SELECT 1 AS n UNION SELECT 2 UNION SELECT 3) x" > /dev/null
s7620_get; expect "4.5.0 list: drafts of news authors are part of the drafts to publish, not one more row" "$(s7620_rows | tr ' ' '\n' | grep news)|$(grep -c 'od autorů, čeká na vydání: 2' "$WORK/response")" "news_drafts=3|1"
s7620_get "$WORK/jar-s7620-author"; expect "4.5.0 list: a news author has their own drafts and nothing of other sections" "$(s7620_rows)|$(grep -c 'module=stats\|module=enquiries' "$WORK/response" || true)" "news_drafts=2|0"

# more than eight rows: five requests by name first, the rest after everything else, eight rows open
for S7620_I in 1 2 3 4 5; do s7620_request "další $S7620_I" "done" "$S7620_ADMIN" finished > /dev/null; done
s7620_get; S7620_ALL=$(s7620_rows | wc -w | tr -d ' ')
expect "4.5.0 list: eight rows are open, the rest is behind Show more, with their number" "$(s7620_rows open | wc -w | tr -d ' ')|$(grep -o '<summary>Zobrazit další: [0-9]*' "$WORK/response" | grep -o '[0-9]*$')" "8|$((S7620_ALL - 8))"
expect "4.5.0 list: five requests stand before the enquiries, the other two at the very end" "$(s7620_rows | sed 's/=[0-9]*//g' | grep -o 'request request request request request enquiries')|$(s7620_rows | grep -c 'my_work.* request request$\|[a-z_0-9=]* request request$')|$(s7620_rows | tr ' ' '\n' | grep -c '^request$')" "request request request request request enquiries|1|7"

# more than twenty: one row leads to the others, with the number the menu has less those named
sq "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status, done_at) SELECT '$(site_time)', '$(site_time '-1 day')', $S7620_ADMIN, 'S7620 mnoho', 'x', 'done', '$(site_time)' FROM ka_nastaveni LIMIT 20; INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) SELECT id, 'finished', 'x', '', '$(site_time)' FROM ka_requests WHERE title = 'S7620 mnoho'" > /dev/null
s7620_get; expect "4.5.0 list: twenty requests by name, then one row to the rest; together as many as the menu says" "$(s7620_rows | tr ' ' '\n' | grep -c '^request$')|$(s7620_rows | grep -o 'requests_more=.*')|$(grep -c 'čeká na vás: 27<' "$WORK/response")" "20|requests_more=7|1"

# visits: seven days against the seven before
s7620_visits() { s7620_get; grep -o '<p class="prehled-navstevy">[^<]*' "$WORK/response" | sed 's/.*>//;s/ $//' || true; }
sq "INSERT INTO ka_stat_dny (den, navstevy, zobrazeni) VALUES ('$(site_date '-30 days')', 5, 5), ('$(site_date '-14 days')', 30, 30), ('$(site_date '-8 days')', 10, 10), ('$(site_date '-7 days')', 40, 40), ('$(site_date '-1 day')', 38, 38), ('$(site_date today)', 3, 3)" > /dev/null
expect "4.5.0 visits: one line with the difference from the week before, no chart" "$(s7620_visits)|$(grep -c '<svg viewBox="0 0 280 70"' "$WORK/response" || true)|$(grep -c 'prehled-navstevy.*module=stats"' "$WORK/response")" "Návštěvy za posledních 7 dní: 78, o 38 více než v předchozích 7 dnech|0|1"
sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('stats_confirmed_since', '$(site_date '-3 days')')" > /dev/null
expect "4.5.0 visits: nothing is compared across the start of browser-confirmed counting" "$(s7620_visits)" "Návštěvy za posledních 7 dní: 78"
sq "DELETE FROM ka_nastaveni WHERE promenna = 'stats_confirmed_since'; DELETE FROM ka_stat_dny WHERE den < '$(site_date '-7 days')'" > /dev/null; expect "4.5.0 visits: … nor with an empty week before" "$(s7620_visits)" "Návštěvy za posledních 7 dní: 78"
features novinky,poptavky,presmerovani,claude; expect "4.5.0 visits: no line with Statistics off" "$(s7620_visits)" ""

# confirmed and dealt with: the rows go
sq "DELETE FROM ka_requests WHERE title LIKE 'S7620%'; DELETE FROM ka_poptavky WHERE formular = 'S7620'; DELETE FROM ka_novinky WHERE seo_link LIKE 's7620-%'" > /dev/null
s7620_get "$WORK/jar-s7620-shop"; expect "4.5.0 list: with nothing left there is the calm sentence and no list" "$(s7620_rows)|$(grep -c 'class="pozornost-klid"' "$WORK/response")" "|1"
expect "4.5.0: requests that cannot be read leave the dashboard with their number only, not without the page" \
  "$(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $config = require "config.php"; $config["db"]["name"] = "s7620_no_such_database"; $config["db_name"] = "s7620_no_such_database";
    echo json_encode((new ReflectionMethod(Kaleta\Admin\Kernel::class, "waitingRequests"))->invoke(null, (new Kaleta\Core\App($config))->db(), 1));' 2>&1 | tail -1)" "null"
S7620_LOG="$WORK/web/storage/log/chyby.log"; [ ! -f "$S7620_LOG" ] || { grep -v 'Unknown database' "$S7620_LOG" > "$WORK/s7620.log" || true; cat "$WORK/s7620.log" > "$S7620_LOG"; } # provoked above
sq "UPDATE ka_requests r JOIN ka_s7620_r s ON s.id = r.id SET r.status = s.status, r.author_id = s.author_id; UPDATE ka_poptavky p JOIN ka_s7620_e s ON s.idp = p.idp SET p.stav = s.stav, p.prirazeno = s.prirazeno; UPDATE ka_novinky n JOIN ka_s7620_n s ON s.idc = n.idc SET n.smazano = s.smazano;
  UPDATE ka_media m JOIN ka_s7620_m s ON s.ido = m.ido SET m.staged_at = s.staged_at;
  DELETE FROM ka_stat_dny; INSERT INTO ka_stat_dny SELECT * FROM ka_s7620_v; INSERT INTO ka_nastaveni SELECT * FROM ka_s7620_s;
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN ($S7620_SHOP, $S7620_AUTHOR); DELETE FROM ka_uzivatele WHERE idu IN ($S7620_SHOP, $S7620_AUTHOR); DROP TABLE ka_s7620_r, ka_s7620_e, ka_s7620_v, ka_s7620_s, ka_s7620_m, ka_s7620_n" > /dev/null
features --exact "$S7620_FEATURES"
