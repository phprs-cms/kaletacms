echo "== 4.7.0: the change log in words – names, links to the record, one row for one change by Claude"
S7790_LANG=$(sq "SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'"); sq "UPDATE ka_uzivatele SET jazyk = 'en' WHERE user = 'admin'" > /dev/null
S7790_ADMIN=$(user_id admin); S7790_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); features +novinky,+quotes,+newsletter
S7790_FROM=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
# s7790_log <seconds from now> <via> <area> <action> <detail> [reason] [user]: one row of the log, its number
s7790_log() { sq "INSERT INTO ka_protokol (cas, kdo, jmeno, via, modul, akce, popis, duvod) VALUES ('$(site_time '-2 days')' + INTERVAL $1 SECOND, ${7:-$S7790_ADMIN}, 'S7790 Eva', '$2', '$3', '$4', '$5', '${6:-}'); SELECT LAST_INSERT_ID()"; }
# the rows of the screen as text, one per line: where|what|detail and what is folded in it
s7790_rows() { admin_page "module=changelog&$1" > /dev/null; php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d);
  foreach ($x->query("//table[contains(@class, \"vypis\")]/tbody/tr") as $r) { $c = $x->query("td", $r); $o = []; foreach ([2, 3, 4] as $i) { $o[] = trim(preg_replace("/\s+/u", " ", $c->item($i)->textContent)); } echo implode("|", $o), "\n"; }' "$WORK/response"; }
s7790_total() { grep -o '(Total: [0-9,]*)' "$WORK/response" | tr -dc 0-9; }
s7790_folded() { grep -o 'data-folded="[0-9]*"' "$WORK/response" | tr -dc 0-9 || true; }

# names: a new action, one of an older version, a removed one and one nobody knows
s7790_log 1 '' collections 'bulk shown' '3 S7790n' > /dev/null; s7790_log 2 '' stranky uloz '#1 S7790n' > /dev/null; s7790_log 3 '' claude save_hours_exception 'S7790n' > /dev/null; s7790_log 4 '' my_addon 'some_new-thing' 'S7790n <b>x</b>' > /dev/null
S7790_NAMES=$(s7790_rows 'search=S7790n')
expect "4.7.0 names: no code is on the screen, a row of an old version has the name of today, an unknown code is tidied" \
  "$(echo "$S7790_NAMES" | grep -c '_')|$(echo "$S7790_NAMES" | sed -n 1p)|$(echo "$S7790_NAMES" | sed -n 3p | cut -d'|' -f1,2)|$(echo "$S7790_NAMES" | sed -n 4p | cut -d'|' -f1)|$(response_has_text '<b>x</b>')" "0|my addon|some new thing|S7790n <b>x</b>|Pages|$(boot_php 'Kaleta\Core\Language::set("en", "admin-"); echo Kaleta\Admin\LogNames::action("pages", "save");')|Collections|0"
expect "4.7.0 names: the row in the database stays as it was written" "$(sq "SELECT CONCAT(modul, '/', akce) FROM ka_protokol WHERE idp > $S7790_FROM AND popis = '#1 S7790n'")" "stranky/uloz"
S7790_ALL=$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $S7790_FROM AND modul IN ('pages', 'stranky') AND popis LIKE '%S7790n%'")
s7790_rows 'area=pages&search=S7790n' > /dev/null; S7790_NEW=$(grep -c 'class="cislo"' "$WORK/response"); s7790_rows 'area=stranky&search=S7790n' > /dev/null
expect "4.7.0 filter: one name is one choice – both codes of Pages find the older row" "$S7790_NEW$(grep -c 'class="cislo"' "$WORK/response")|$(grep -c '<option value="[a-z]*"[^>]*>Pages</option>' "$WORK/response")" "$S7790_ALL$S7790_ALL|1"

# links: only by the number, only to what exists and may be opened
S7790_PAGE=$(page_new 'S7790 page' s7790-page); S7790_GONE=$(page_new 'S7790 gone' s7790-gone); sq "UPDATE ka_stranky SET smazano = '$(site_time)' WHERE ids = $S7790_GONE" > /dev/null
sq "INSERT INTO ka_stranky_revize (ids, datum, kdo, titulek, text) VALUES ($S7790_PAGE, '$(site_time)', $S7790_ADMIN, 'S7790 older', 'x')" > /dev/null
S7790_COL=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7790 cars', 's7790-cars', '[]', 1); SELECT LAST_INSERT_ID()"); S7790_ITEM=$(sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, datum) VALUES ($S7790_COL, 'S7790 van', 's7790-van', '{}', 1, '$(site_time)'); SELECT LAST_INSERT_ID()")
s7790_log 10 '' pages save "#$S7790_PAGE S7790 page" > /dev/null; s7790_log 11 '' pages save "#$S7790_PAGE S7790 renamed since" > /dev/null; s7790_log 12 '' pages duplicate "#$S7790_GONE S7790 gone" > /dev/null; s7790_log 13 '' pages save 'S7790 page' > /dev/null
s7790_log 14 '' collections save_item "#$S7790_ITEM S7790 van" > /dev/null; s7790_log 15 '' pages duplicate "#99999999 S7790 never" > /dev/null
s7790_log 16 'S7790t' claude publish_build "$S7790_PAGE" 'S7790t' > /dev/null
expect "4.7.0 links: a row with nothing but a number says the name of the record" "$(s7790_rows 'search=S7790t' | cut -d'|' -f3 | grep -c "^#$S7790_PAGE S7790 page")$(response_has "action=edit&amp;id=$S7790_PAGE\"")" "11"
sq "DELETE FROM ka_protokol WHERE via = 'S7790t'" > /dev/null
s7790_rows 'search=S7790' > /dev/null
expect "4.7.0 links: a page and a collection item lead to their screens, a page with older texts to its versions" \
  "$(grep -c "action=edit&amp;id=$S7790_PAGE\">" "$WORK/response")|$(grep -c "action=item&amp;id=$S7790_COL&amp;item=$S7790_ITEM\">" "$WORK/response")|$(grep -c "action=edit&amp;id=$S7790_PAGE#versions\">" "$WORK/response")" "1|1|1"
expect "4.7.0 links: none to a page in the trash, a number that is not there or a name alone" "$(response_has "id=$S7790_GONE\"")$(response_has 'id=99999999')$(grep -c '<bdi>S7790 page</bdi>\|<bdi><mark>S7790</mark> page</bdi>' "$WORK/response")" "001"
expect "4.7.0 links: the page has the place the link leads to" "$(admin_page "module=pages&action=edit&id=$S7790_PAGE")|$(response_has 'class="revize" id="versions"')" "200|1"

# one change by Claude is one row: a real call
S7790_BEFORE=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
mcp save_build "{\"id\":$S7790_PAGE,\"reason\":\"S7790 the owner asked\",\"build\":{\"v\":1,\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"S7790\"}}]}}" > "$WORK/response"
S7790_STORED=$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $S7790_BEFORE"); S7790_VIEW=$(s7790_rows 'by=claude' | sed -n 1p)
expect "4.7.0 Claude: two rows are stored, one is shown – what changed, why, and the technical entry to open" \
  "$S7790_STORED|$(echo "$S7790_VIEW" | cut -d'|' -f1)|$(echo "$S7790_VIEW" | grep -c "#$S7790_PAGE S7790 page.*Why:.*S7790 the owner asked.*Technical entry")|$(sed -n '/<tbody>/,/<\/tr>/p' "$WORK/response" | grep -c '<details class="zaznam-dvojce.*<code>[a-z_]*</code>')" "2|Pages|1|1"
expect "4.7.0 count: the shown and the folded rows together are all rows of the log" "$(( $(s7790_total) + $(s7790_folded) ))" "$(sq "SELECT COUNT(*) FROM ka_protokol WHERE via <> ''")"
expect "4.7.0 Claude: list_changes still gives both rows with their codes" "$(mcp list_changes '{"limit":2}' > "$WORK/response"; mcp_text; grep -o '"action":"[^"]*"' "$WORK/text" | tr '\n' ' ')" '"action":"draft edited" "action":"'"$(sq "SELECT akce FROM ka_protokol WHERE idp > $S7790_BEFORE ORDER BY idp LIMIT 1")"'" '
s7790_rows 'area=claude&search=S7790%20asked' > /dev/null
expect "4.7.0 filter: the technical entry is not lost when its row is filtered out" "$(grep -c 'class="cislo"' "$WORK/response")|$(s7790_folded)" "1|"

# what does not certainly belong together stays: another connection, another record, too late, two calls at once
s7790_pair() { s7790_log "$1" "$2" claude move_deal "$3" "S7790f $1" > /dev/null; s7790_log "$4" "$5" pipeline move "$6" "S7790f $1" > /dev/null; }
s7790_shown() { s7790_rows "search=$1" | wc -l | tr -d ' '; }
s7790_pair 100 S7790a 5 101 S7790a '#5 new → won'; s7790_pair 200 S7790a 5 201 S7790b '#5 new → won'; s7790_pair 300 S7790a 5 301 S7790a '#6 new → won'; s7790_pair 400 S7790a 5 460 S7790a '#5 new → won'
expect "4.7.0 fold: the same connection, record and moment – one row; another connection, another record or a minute later – two" "$(for S7790_I in 100 200 300 400; do sq "SELECT COUNT(*) FROM ka_protokol WHERE duvod = 'S7790f $S7790_I'" | tr -d '\n'; done)|$(s7790_rows 'search=S7790f' | wc -l | tr -d ' ')|$(s7790_folded)" "2222|7|1"
s7790_log 600 S7790c claude save_price 'S7790g one' > /dev/null; s7790_log 600 S7790c claude save_price 'S7790g two' > /dev/null; s7790_log 601 S7790c quotes price 'S7790g one' > /dev/null
expect "4.7.0 fold: two calls at once and one result – not certain, so all three stay" "$(s7790_shown S7790g)" "3"
# the row of the change does not say its record, the folded one does: the link comes from there (real calls, then a sent newsletter)
S7790_QUOTE=$(sq "INSERT INTO ka_quotes (number, status, price_list_id, currency, created_at, updated_at) VALUES ('S7790-1', 'sent', 0, 'CZK', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()")
S7790_NOTE=$(sq "INSERT INTO ka_notebook (topic, title, text, created_at, updated_at) VALUES ('other', '7790', 'x', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()")
S7790_LETTER=$(sq "INSERT INTO ka_newsletters (subject, intro, created) VALUES ('S7790 spring', '', '$(site_time)'); SELECT LAST_INSERT_ID()")
mcp mark_quote "{\"id\":$S7790_QUOTE,\"status\":\"accepted\",\"reason\":\"S7790r\"}" > "$WORK/response"
mcp write_notebook "{\"id\":$S7790_NOTE,\"text\":\"S7790 y\",\"reason\":\"S7790r\"}" > "$WORK/response"
s7790_log 700 S7790d claude send_newsletter "$S7790_LETTER" > /dev/null; s7790_log 701 S7790d newsletters send 'S7790 spring' > /dev/null
s7790_log 710 S7790d claude mark_quote 99999999 > /dev/null; s7790_log 711 S7790d quotes status 'Quote S7790-gone: Won' > /dev/null
s7790_rows '' > /dev/null
# s7790_link <address after module=>: the text of the link in the detail, without the marks of the search
s7790_link() { sed -n "s|.*<bdi><a href=\"[^\"]*module=$1\">\(.*\)</a></bdi>.*|\1|p" "$WORK/response" | sed 's/<[^>]*>//g'; }
expect "4.7.0 fold: a quote, a note and a newsletter keep the link to the record that only the technical entry names" \
  "$(s7790_link "quotes&amp;action=detail&amp;id=$S7790_QUOTE" | grep -c '^Quote S7790-1')|$(s7790_link "notebook&amp;action=edit&amp;id=$S7790_NOTE")|$(s7790_link "newsletters&amp;action=edit&amp;id=$S7790_LETTER")" "1|7790|S7790 spring"
expect "4.7.0 fold: a record that is gone has no link from the technical entry either" "$(grep -c '<bdi>Quote S7790-gone: Won</bdi>' "$WORK/response")$(response_has 'id=99999999')" "10"
# "draft edited" moves its time with every save within the hour, but the row tells of the first change: it shows that one's time
s7790_log 7200 S7790e claude edit_build "$S7790_PAGE" 'S7790h one' > /dev/null; s7790_log 9600 S7790e pages 'draft edited' "#$S7790_PAGE S7790 page" 'S7790h' > /dev/null; s7790_log 9600 S7790e claude edit_build "$S7790_PAGE" 'S7790h two' > /dev/null
s7790_rows 'search=S7790h' > /dev/null
S7790_WHEN=$(sed -n 's|.*<td class="cislo">\(.*\)</td>.*|\1|p' "$WORK/response")
expect "4.7.0 fold: two edits of a page within an hour – each reason stands at the time of its own edit" \
  "$(echo "$S7790_WHEN" | wc -l | tr -d ' ')|$([ "$(echo "$S7790_WHEN" | sed -n 1p)" != "$(echo "$S7790_WHEN" | sed -n 2p)" ] && echo apart)|$(grep -c "</summary>$(echo "$S7790_WHEN" | sed -n 2p) · " "$WORK/response")" "2|apart|1"
sq "DELETE FROM ka_quotes WHERE id = $S7790_QUOTE; DELETE FROM ka_notebook WHERE id = $S7790_NOTE; DELETE FROM ka_newsletters WHERE id = $S7790_LETTER; DELETE FROM ka_protokol WHERE via = 'S7790d'" > /dev/null
# "Texts of this page": the line of the draft is the only one, also when a second save of the hour only moves it; an older row has its name
S7790_SAVES=""; for S7790_WORD in one two; do curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=texts&id=$S7790_PAGE"
  S7790_FORM=$(php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $o = []; foreach (["_csrf", "verze", "puvodni"] as $n) { $o[$n] = $x->evaluate("string(//form[contains(@class, \"texty-stranky\")]//input[@name=\"$n\"]/@value)"); }
    foreach (json_decode($o["puvodni"], true) as $k => $m) { $o["texty"][$k] = "S7790 " . $argv[2]; } echo http_build_query($o);' -- "$WORK/response" "$S7790_WORD")
  S7790_SAVES="$S7790_SAVES$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code} ' -X POST "$B/admin.php?module=pages&action=texts&id=$S7790_PAGE" -d "$S7790_FORM")"; done
expect "4.7.0 names: two saves of the texts of a page write no row of their own; one of an older version speaks of the texts of the page" \
  "$S7790_SAVES$(sq "SELECT stavba_koncept LIKE '%S7790 two%' FROM ka_stranky WHERE ids = $S7790_PAGE")|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $S7790_FROM AND modul = 'pages' AND akce = 'texts'")|$(s7790_log 790 S7790x pages texts '' > /dev/null; s7790_rows 'by=claude' | sed -n 1p)" "302 302 1|0|Pages|texts of the page saved|"
sq "DELETE FROM ka_protokol WHERE via = 'S7790x'" > /dev/null
# a page in the trash is not deleted, and the code of a settings tab is no detail
S7790_BIN=$(page_new 'S7790 bin' s7790-bin); admin_page "module=pages" > /dev/null; S7790_TOKEN=$(csrf)
for S7790_DO in delete restore delete delete_permanently; do curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=$S7790_DO" -d "_csrf=$S7790_TOKEN" -d "ids=$S7790_BIN" -d "titulek=S7790 bin"; done
expect "4.7.0 names: a page goes to the trash like a news item, only the permanent deletion is one" "$(s7790_rows 'search=S7790+bin' | cut -d'|' -f2 | tr '\n' ',')" "deleted permanently,moved to the trash,restored from trash,moved to the trash,"
s7790_log 800 S7790x business save company > /dev/null; s7790_log 801 S7790x settings save mail > /dev/null; s7790_log 802 S7790x claude_settings save claude > /dev/null; s7790_log 803 S7790x settings site_host_change 'company' > /dev/null
s7790_log 804 S7790x pages save company > /dev/null; s7790_log 805 S7790x settings hours_exception 2026-12-24 > /dev/null; s7790_rows 'by=claude' > "$WORK/s7790-rows"
expect "4.7.0 names: Settings name the tab, Business details have no code for a detail, another detail stays" "$(sed -n 1,6p "$WORK/s7790-rows" | cut -d'|' -f3 | tr '\n' ',')" "2026-12-24,company,Company,,Mail,,"
rm -f "$WORK/s7790-rows"; sq "DELETE FROM ka_protokol WHERE via = 'S7790x'" > /dev/null

# paging is of the shown rows
sq "INSERT INTO ka_protokol (cas, kdo, jmeno, via, modul, akce, popis) WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 240) SELECT '$(site_time '-1 day')' + INTERVAL i MINUTE, $S7790_ADMIN, 'S7790p', 'S7790p', IF(i % 2, 'claude', 'pipeline'), IF(i % 2, 'move_deal', 'move'), IF(i % 2, CEIL(i / 2), CONCAT('#', CEIL(i / 2), ' a → b')) FROM n" > /dev/null
sq "UPDATE ka_protokol SET cas = cas - INTERVAL 59 SECOND WHERE jmeno = 'S7790p' AND modul = 'pipeline'" > /dev/null
S7790_P1=$(s7790_rows 'search=S7790p' | wc -l | tr -d ' '); S7790_FOUND=$(grep -o 'data-found>[^<]*' "$WORK/response" | tr -dc 0-9)
expect "4.7.0 paging: 240 rows of 120 changes are two pages, 100 and 20, and the count says 120" "$S7790_P1|$(s7790_rows 'search=S7790p&page=2' | wc -l | tr -d ' ')|$S7790_FOUND|$(s7790_folded)" "100|20|120|120"

# the sessions name what was done
admin_page "module=changelog&action=sessions" > /dev/null
expect "4.7.0 sessions: in words, no names of tools" "$(response_has_text '>What was done</th>')|$(sed -n '/<tbody>/,/<\/tbody>/p' "$WORK/response" | grep '<td class="smltxt">' | grep -c '_' || true)" "1|0"

sq "DELETE FROM ka_protokol WHERE jmeno LIKE 'S7790%' OR popis LIKE '%S7790%' OR duvod LIKE 'S7790%'; DELETE FROM ka_stranky_revize WHERE ids = $S7790_PAGE; DELETE FROM ka_stranky WHERE ids IN ($S7790_PAGE, $S7790_GONE); DELETE FROM ka_kolekce_polozky WHERE idk = $S7790_COL; DELETE FROM ka_kolekce WHERE idk = $S7790_COL;
  UPDATE ka_uzivatele SET jazyk = '$S7790_LANG' WHERE user = 'admin'" > /dev/null; setting extensions "$S7790_FEATURES"
