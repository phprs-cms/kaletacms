echo "== 4.4.0: what Claude changed for a request – what is public already, what is a draft, and what publishing it will do"
S7510_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
S7510_FULL=$(api_token 7 "$S7510_ADMIN" "S7510 full" all); S7510_DRAFTS=$(api_token 8 "$S7510_ADMIN" "S7510 drafts" all)
sq "UPDATE ka_api_tokeny SET access = 'drafts' WHERE nazev = 'S7510 drafts'" > /dev/null
s7510_request() { sq "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status) VALUES ('$(site_time '-1 day')', '$(site_time '-1 day')', $S7510_ADMIN, 'S7510 $1', 'x', 'new'); SELECT LAST_INSERT_ID();"; }
s7510_page() { sq "SET sql_mode = ''; INSERT INTO ka_stranky (titulek, seo_link, text, zobrazit) VALUES ('$1', '$2', '<p>Old text of $2</p>', ${3:-1}); SELECT LAST_INSERT_ID();"; }
s7510_as() { mcp_call "$1" "$2" "$3" > "$WORK/response"; mcp_text; } # <token> <tool> <json>
s7510_state() { s7510_as "$1" update_request "{\"id\":$2,\"status\":\"$3\",\"note\":\"${4:-Note.}\"}"; } # <token> <request> <status> [note]
s7510_title() { s7510_as "$1" update_page "{\"id\":$2,\"title\":\"$3\"}"; }
# s7510 <request> [user] [PHP that prints from $c]: the list as the user sees it. By default its scope, the number of sessions
# and each row as kind/what/does, with o = older, s = since, t = may be ticked; the public rows before the "#", the drafts after
s7510() { boot_php_args '$app->auth()->signInAs($app->db()->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $argv[2]]));
  $c = Kaleta\Admin\RequestChanges::of($app, Kaleta\Core\Requests::get($app, (int) $argv[1]));
  $row = fn (array $r): string => $r["kind"] . "/" . $r["what"] . "/" . $r["does"] . ($r["older"] || $r["since"] || $r["may_publish"] ? "/" : "") . ($r["older"] ? "o" : "") . ($r["since"] ? "s" : "") . ($r["may_publish"] ? "t" : "");
  if (($argv[3] ?? "") !== "") { eval($argv[3]); } else { echo $c["scope"], count($c["sessions"]), " ", implode(" ", array_map($row, $c["public"])), "#", implode(" ", array_map($row, $c["drafts"])); }' "$1" "${2:-$S7510_ADMIN}" "${3:-}"; }

# one session, a connection with full access: the title of a visible page is public at once
S7510_P=$(s7510_page "S7510 Ceník" s7510-cenik); S7510_Q=$(s7510_page "S7510 Kontakt" s7510-kontakt); S7510_R=$(s7510_request "ceník")
claude_session_new; s7510_title "$S7510_FULL" "$S7510_Q" "Before the request"
s7510_state "$S7510_FULL" "$S7510_R" in_progress; s7510_title "$S7510_FULL" "$S7510_P" "First title"; s7510_title "$S7510_FULL" "$S7510_P" "Prices 2027"; s7510_state "$S7510_FULL" "$S7510_R" "done"
s7510_title "$S7510_FULL" "$S7510_Q" "After the request"
expect "4.4.0 changes: one session – only what lies between the start and the finish, one row for a page changed twice" "$(s7510 "$S7510_R")" "request1 page/changed/#"
expect "4.4.0 changes: the first value before, the last one after, the name in words, the page and its editing" \
  "$(s7510 "$S7510_R" "" '$r = $c["public"][0]; echo str_contains($r["before"], "S7510 Ceník"), str_contains($r["after"], "Prices 2027"), str_contains($r["title"], "“Prices 2027”"), "|", $r["id"], "|", str_ends_with(rtrim((string) $r["live"], "/"), "/s7510-cenik"), "|", str_contains($r["edit"], "module=pages&action=edit&id=" . $r["id"]), "|", var_export($r["fingerprint"], true), var_export($r["preview"], true);')" \
  "111|$S7510_P|1|1|NULLNULL"
expect "4.4.0 changes: the list says what is never in it" "$(s7510 "$S7510_R" "" 'echo count($c["note"]), str_contains($c["note"][0], "quotes") || $c["note"][0] !== "" ? "yes" : "";')" "1yes"
# a page with a public title and a draft layout: two rows in two groups
S7510_R2=$(s7510_request "dvě řádky")
s7510_state "$S7510_FULL" "$S7510_R2" in_progress
s7510_as "$S7510_FULL" build_from_html "{\"id\":$S7510_P,\"html\":\"<section><h2>New heading</h2><p>Old text of s7510-cenik</p><p>A paragraph Claude wrote.</p></section>\"}"
s7510_title "$S7510_FULL" "$S7510_P" "Prices again"; s7510_state "$S7510_FULL" "$S7510_R2" "done"
expect "4.4.0 changes: two requests one after another in one session keep their own changes; the title is public, the layout a draft" "$(s7510 "$S7510_R") $(s7510 "$S7510_R2")" "request1 page/changed//s# request1 page/changed/#page/draft/live/t"
expect "4.4.0 changes: the draft shows only the passages that differ, as plain text, with its preview" \
  "$(s7510 "$S7510_R2" "" '$r = $c["drafts"][0]; echo str_contains($r["after"], "New heading"), str_contains($r["after"], "A paragraph Claude wrote."), "|", str_contains($r["after"] . $r["before"], "Old text"), "|", preg_match("/[{}<>]/", $r["after"]), "|", strlen($r["fingerprint"]), "|", str_contains($r["preview"], "build=koncept"), "|", str_contains($r["edit"], "action=builder");')" "11||0|16|1|1"
expect "4.4.0 changes: a page draft has the fingerprint of today's publishing" "$(s7510 "$S7510_R2" "" 'echo $c["drafts"][0]["fingerprint"];')" "$(sq "SELECT LEFT(SHA2(stavba_koncept, 256), 16) FROM ka_stranky WHERE ids = $S7510_P")"
# the next request works on a draft that is already there
S7510_R3=$(s7510_request "starší koncept"); s7510_state "$S7510_FULL" "$S7510_R3" in_progress
s7510_as "$S7510_FULL" build_from_html "{\"id\":$S7510_P,\"html\":\"<section><h2>Another heading</h2></section>\"}"; s7510_state "$S7510_FULL" "$S7510_R3" "done"
expect "4.4.0 changes: a draft that held unpublished work before is marked, and the request before sees that it was edited since" "$(s7510 "$S7510_R3") $(s7510 "$S7510_R2")" "request1 #page/draft/live/ot request1 page/changed/#page/draft/live/st"
# published in the administration: the row moves to what is public, nobody edited it
boot_php_args '$app->auth()->signInAs($app->db()->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $argv[2]])); Kaleta\Builder\Publisher::page($app, $app->db()->one("SELECT * FROM {stranky} WHERE ids = ?", [(int) $argv[1]]));' "$S7510_P" "$S7510_ADMIN" > /dev/null
expect "4.4.0 changes: a draft published since is on the website, with its text" "$(s7510 "$S7510_R3") $(s7510 "$S7510_R3" "" 'echo str_contains($c["public"][0]["after"], "Another heading");')" "request1 page/changed/# 1"

# over two sessions, a question between them; then finished again after a reply
S7510_R4=$(s7510_request "dvě sezení"); claude_session_new
s7510_state "$S7510_FULL" "$S7510_R4" in_progress "Which day?"; s7510_title "$S7510_FULL" "$S7510_P" "Session one"; claude_session_new
s7510_title "$S7510_FULL" "$S7510_Q" "Session two"; s7510_state "$S7510_FULL" "$S7510_R4" "done"
expect "4.4.0 changes: the work of two sessions belongs together" "$(s7510 "$S7510_R4")" "request2 page/changed/ page/changed/#"
sq "UPDATE ka_requests SET status = 'in_progress', done_at = NULL, updated_at = '$(site_time '-1 hour')' WHERE id = $S7510_R4" > /dev/null; claude_session_new
s7510_state "$S7510_FULL" "$S7510_R4" in_progress "I am back."; s7510_title "$S7510_FULL" "$S7510_Q" "After the reply"; s7510_state "$S7510_FULL" "$S7510_R4" "done"
expect "4.4.0 changes: finished again after a reply – only the work since the reply" "$(s7510 "$S7510_R4") $(s7510 "$S7510_R4" "" 'echo str_contains($c["public"][0]["before"], "Session two");')" "request1 page/changed/# 1"

# two requests open at once, and one that went from new straight to done: the whole session, and the list says so
S7510_A=$(s7510_request "A"); S7510_B=$(s7510_request "B"); claude_session_new
s7510_state "$S7510_FULL" "$S7510_A" in_progress; s7510_title "$S7510_FULL" "$S7510_P" "For A"; s7510_state "$S7510_FULL" "$S7510_B" in_progress; s7510_title "$S7510_FULL" "$S7510_Q" "For B"
s7510_state "$S7510_FULL" "$S7510_A" "done"; s7510_state "$S7510_FULL" "$S7510_B" "done"
expect "4.4.0 changes: two requests open at once show the session" "$(s7510 "$S7510_A") $(s7510 "$S7510_B" "" 'echo $c["scope"], count($c["public"]), count($c["note"]);')" "session1 page/changed/ page/changed/# session22"
S7510_N=$(s7510_request "rovnou"); claude_session_new; s7510_title "$S7510_FULL" "$S7510_P" "Straight"; s7510_state "$S7510_FULL" "$S7510_N" "done"
expect "4.4.0 changes: new straight to done shows the session" "$(s7510 "$S7510_N")" "session1 page/changed/#"

# undone: nothing is left; a request nobody worked on, or older than the journal, has no list
claude_session_new; S7510_U=$(s7510_request "zpět"); s7510_state "$S7510_FULL" "$S7510_U" in_progress; s7510_title "$S7510_FULL" "$S7510_P" "To be undone"; s7510_state "$S7510_FULL" "$S7510_U" "done"
s7510_as "$S7510_FULL" undo_agent_session "{\"id\":$(sq "SELECT MAX(id) FROM ka_agent_sessions"),\"confirm\":true}"
expect "4.4.0 changes: a request whose session was undone lists nothing" "$(s7510 "$S7510_U")" "request1 #"
S7510_O=$(s7510_request "stará"); sq "UPDATE ka_requests SET status = 'done', done_at = '$(site_time '-40 days')' WHERE id = $S7510_O" > /dev/null
expect "4.4.0 changes: older than the journal – no list, and the note says why" "$(s7510 "$S7510_O") $(s7510 "$S7510_O" "" 'echo str_contains($c["note"][1], "30");')" "none0 # 1"

# a drafts-only connection: news, a collection item, proposed hours, a new page; a scheduled run and the token name their own sessions
S7510_CAT=$(sq "SELECT nazev FROM ka_kategorie ORDER BY idt LIMIT 1"); mcp create_collection '{"name":"S7510 Služby","slug":"s7510-sluzby","detail":true,"fields":[{"key":"cena","label":"Cena za hodinu","type":"text"}]}' > "$WORK/response"; mcp_text
S7510_K=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's7510-sluzby'"); sq "UPDATE ka_kolekce SET detail = 1 WHERE idk = $S7510_K" > /dev/null
S7510_D=$(s7510_request "koncepty"); claude_session_new; s7510_state "$S7510_DRAFTS" "$S7510_D" in_progress
s7510_as "$S7510_DRAFTS" create_page '{"title":"S7510 Nová stránka","text":"<p>Brand new page</p>"}'
s7510_as "$S7510_DRAFTS" create_news "{\"title\":\"S7510 Novinka\",\"category\":\"$S7510_CAT\",\"intro\":\"<p>Short intro</p>\",\"text\":\"<p>News text</p>\"}"
s7510_as "$S7510_DRAFTS" save_collection_item '{"collection":"s7510-sluzby","name":"S7510 Masáž","values":{"cena":"800 Kč"}}'
s7510_as "$S7510_DRAFTS" save_hours_exception "{\"from\":\"$(site_time '+20 days' Y-m-d)\",\"note\":\"S7510 holiday\"}"
s7510_state "$S7510_DRAFTS" "$S7510_D" "done"
expect "4.4.0 changes: a drafts-only connection leaves drafts of every kind, each with its tick" "$(s7510 "$S7510_D" "" 'echo $c["scope"], count($c["public"]); foreach ($c["drafts"] as $r) { echo " ", $r["kind"], "/", $r["what"], "/", $r["kind"] === "page" ? "-" : $r["does"] . $r["may_publish"]; }')" "request0 page/draft/- news/draft/live1 item/draft/live1 hours/draft/live1"
expect "4.4.0 changes: an item speaks through the labels of its fields, the hours as on the website" \
  "$(s7510 "$S7510_D" "" '$d = array_column($c["drafts"], null, "kind"); echo str_contains($d["item"]["after"], "Cena za hodinu: 800 Kč"), str_contains($d["hours"]["after"], "S7510 holiday"), str_contains($d["news"]["after"], "Short intro"), str_contains($d["news"]["after"], "News text"), str_contains($d["page"]["after"], "Brand new page"), "|", implode("", array_column($c["drafts"], "before"));')" "11111|"
s7510_code() { curl -s -o "$WORK/s7510-frame" -w '%{http_code}' ${2:+-b "$2"} "http://127.0.0.1:$PORT$1"; }
S7510_VIEW=$(s7510 "$S7510_D" "" 'foreach ($c["drafts"] as $r) { echo $r["preview"] ?? "-", "\n"; }')
expect "4.4.0 changes: the previews open for the person – the page, the news item, the item with its signed link" \
  "$(for i in 1 2 3; do s7510_code "$(echo "$S7510_VIEW" | sed -n "${i}p")" "$JAR"; done)|$(s7510_code "$(echo "$S7510_VIEW" | sed -n 3p)")|$(echo "$S7510_VIEW" | sed -n 4p)" "200200200|200|-"
# publishing them by the way of today: the news item with a future date is scheduled
sq "UPDATE ka_novinky SET datum = '$(site_time '+3 days')' WHERE titulek = 'S7510 Novinka'; INSERT INTO ka_collection_categories (idk, visible) VALUES ($S7510_K, 0)" > /dev/null
S7510_CID=$(sq "SELECT MAX(id) FROM ka_collection_categories"); S7510_I=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE nazev = 'S7510 Masáž'")
sq "INSERT INTO ka_collection_category_texts (category_id, language, idk, name, slug, description) VALUES ($S7510_CID, '', $S7510_K, 'S7510 Relax', 's7510-relax', ''); INSERT INTO ka_collection_item_categories (idp, category_id) VALUES ($S7510_I, $S7510_CID)" > /dev/null
expect "4.4.0 changes: a future date is said, and the hidden category an item brings along" \
  "$(s7510 "$S7510_D" "" '$d = array_column($c["drafts"], null, "kind"); echo $d["news"]["does"], "|", substr((string) $d["news"]["at"], 0, 10), "|", implode(",", $d["item"]["shows"]), "|", count($d["news"]["shows"]);')" "scheduled|$(site_time '+3 days' Y-m-d)|S7510 Relax|0"

# a person with Pages only: no values, no previews and no names of the other sections, and nothing to tick there
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, posledni_login, potvrzeno) VALUES ('s7510-editor', '!', 'S7510 Editor', 's7510@example.org', 1, '$(site_time)', '$(site_time)')" > /dev/null
S7510_E=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7510-editor'"); sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($S7510_E, 'pages'), ($S7510_E, 'requests')" > /dev/null
expect "4.4.0 changes: a person without the section sees the kind only" \
  "$(s7510 "$S7510_D" "$S7510_E" '$out = ""; foreach ($c["drafts"] as $r) { echo $r["kind"], (int) $r["may_open"], " "; if (!$r["may_open"]) { $out .= $r["before"] . $r["after"] . $r["preview"] . $r["live"] . $r["fingerprint"] . $r["edit"] . implode("", $r["shows"]) . (int) $r["may_publish"]; echo str_contains($r["title"], "S7510") ? "NAME " : ""; } } echo "|", $out;')" "page1 news0 item0 hours0 |000"
sq "UPDATE ka_uzivatele SET admin = 0 WHERE idu = $S7510_E" > /dev/null
expect "4.4.0 changes: a person who does not publish sees the page but has nothing to tick" "$(s7510 "$S7510_D" "$S7510_E" 'echo implode("", array_map(fn ($r) => (int) $r["may_publish"], $c["drafts"])), $c["drafts"][0]["after"] !== "" ? "text" : "";')" "0000text"

# deleted, trashed and re-addressed records come first, whatever the order of the work
S7510_T=$(s7510_page "S7510 Do koše" s7510-kos); S7510_H=$(sq "SELECT id FROM ka_hours_exceptions WHERE note = 'S7510 holiday'"); sq "UPDATE ka_hours_exceptions SET proposed = 0 WHERE id = $S7510_H" > /dev/null
S7510_X=$(s7510_request "mazání"); claude_session_new; s7510_state "$S7510_FULL" "$S7510_X" in_progress
s7510_title "$S7510_FULL" "$S7510_P" "Changed first"; s7510_as "$S7510_FULL" update_page "{\"id\":$S7510_Q,\"slug\":\"s7510-novy-kontakt\"}"
s7510_as "$S7510_FULL" trash_page "{\"id\":$S7510_T}"; s7510_as "$S7510_FULL" delete_hours_exception "{\"id\":$S7510_H,\"confirm\":true}"; s7510_state "$S7510_FULL" "$S7510_X" "done"
expect "4.4.0 changes: deleted, in the trash, a new address, then the rest" "$(s7510 "$S7510_X")" "request1 hours/deleted/ page/trashed/ page/address/ page/changed/#"
expect "4.4.0 changes: the deleted one has its text, the trash its list, the address both forms and no redirect of its own" \
  "$(s7510 "$S7510_X" "" '[$h, $t, $a] = $c["public"]; echo str_contains($h["before"], "S7510 holiday"), $h["after"], "|", str_contains($t["edit"], "module=pages&status=kos"), var_export($t["live"], true), "|", str_contains($a["before"], "/s7510-kontakt"), str_contains($a["after"], "/s7510-novy-kontakt");')" "1|1NULL|11"
# a person edited one of them since
sq "UPDATE ka_stranky SET titulek = 'S7510 Od člověka' WHERE ids = $S7510_P" > /dev/null
expect "4.4.0 changes: a page edited since says so, the others do not" "$(s7510 "$S7510_X")" "request1 hours/deleted/ page/trashed/ page/address/ page/changed//s#"

# a page Claude took off the website, and a published news item that only got a tag
S7510_Z=$(s7510_request "skrytí"); S7510_NEWS=$(sq "SELECT idc FROM ka_novinky WHERE titulek = 'S7510 Novinka'"); sq "UPDATE ka_novinky SET visible = 1, datum = '$(site_time '-1 day')' WHERE idc = $S7510_NEWS" > /dev/null
claude_session_new; s7510_state "$S7510_FULL" "$S7510_Z" in_progress; s7510_as "$S7510_FULL" update_page "{\"id\":$S7510_Q,\"visible\":false}"
s7510_as "$S7510_FULL" update_news "{\"id\":$S7510_NEWS,\"tags\":\"s7510-stitek\"}"; s7510_state "$S7510_FULL" "$S7510_Z" "done"
expect "4.4.0 changes: a page taken off the website and a new tag of a news item are public changes" \
  "$(s7510 "$S7510_Z") $(s7510 "$S7510_Z" "" 'echo $c["public"][0]["before"] === t("on the website"), $c["public"][0]["after"] === t("not on the website"), var_export($c["public"][0]["live"], true);')" "request1 page/changed/ news/changed/# 11NULL"
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $S7510_Q" > /dev/null

# what is published on its own screen: a menu and the look have a row with a link, never a tick; a scheduled run is a connection like any other
S7510_L=$(s7510_request "vzhled"); claude_session_new; sq "UPDATE ka_api_tokeny SET nazev = 'S7510 weekly run' WHERE nazev = 'S7510 full'" > /dev/null
S7510_DS=$(boot_php 'echo base64_encode($app->settings()->get("look_draft"));'); S7510_PHONE=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'company_phone'"); sq "DELETE FROM ka_nastaveni WHERE promenna = 'look_draft'" > /dev/null
s7510_state "$S7510_FULL" "$S7510_L" in_progress; s7510_as "$S7510_FULL" update_design_system '{"design":{"barvy":{"primarni":"#123456"}}}'
s7510_as "$S7510_FULL" save_component '{"name":"S7510 Box"}'; S7510_BOX=$(sq "SELECT idm FROM ka_komponenty WHERE nazev = 'S7510 Box'"); s7510_as "$S7510_FULL" save_build "{\"component\":$S7510_BOX,\"build\":{\"v\":1,\"deti\":[{\"typ\":\"sekce\",\"deti\":[{\"typ\":\"nadpis\",\"obsah\":{\"text\":\"Boxed\"}}]}]}}"
s7510_as "$S7510_FULL" save_fact '{"key":"s7510_years","label":"S7510 Years","value":"25"}'; s7510_as "$S7510_FULL" update_settings '{"settings":{"company_phone":"+420 111 222 751"}}'
s7510_as "$S7510_FULL" write_notebook '{"title":"S7510 note","text":"For the next person."}'; s7510_state "$S7510_FULL" "$S7510_L" "done"
expect "4.4.0 changes: a scheduled run – a fact and the phone are public, the look and a component wait on their own screens" "$(s7510 "$S7510_L")" "request1 fact/created/ company/changed/#look/draft/elsewhere component/draft/elsewhere"
expect "4.4.0 changes: the look and the phone are told in words with the link to their screen, the notebook is named under the list" \
  "$(s7510 "$S7510_L" "" '[$f, $p] = $c["public"]; [$l, $m] = $c["drafts"]; echo str_contains($f["after"], "25"), $p["after"] === "+420 111 222 751" ? 1 : 0, str_contains($p["edit"], "module=business"), str_contains($l["after"], "#123456"), str_contains($l["edit"], "module=appearance"), str_contains($m["edit"], "module=components"), str_contains($m["after"], "Boxed"), "|", count($c["note"]), str_contains($c["note"][1], t("Notebook"));')" "1111111|21"
expect "4.4.0 changes: an editor of pages sees none of their values" "$(s7510 "$S7510_L" "$S7510_E" 'foreach ([...$c["public"], ...$c["drafts"]] as $r) { echo (int) $r["may_open"], $r["before"], $r["after"], $r["edit"], str_contains($r["title"], "S7510") ? "NAME" : ""; }')" "0000"
# a component nobody published shows its draft on the pages it is placed on – so it is public
sq "UPDATE ka_stranky SET stavba = '{\"v\":1,\"deti\":[{\"id\":\"k1\",\"typ\":\"komponenta\",\"znacka\":\"div\",\"obsah\":{\"komponenta\":\"$S7510_BOX\"}}]}' WHERE ids = $S7510_Q" > /dev/null
expect "4.4.0 changes: a component placed on a page before it was published is on the website" "$(s7510 "$S7510_L")" "request1 component/created/ fact/created/ company/changed/#look/draft/elsewhere"
boot_php_args '$app->settings()->set("look_draft", (string) base64_decode($argv[1])); $app->settings()->set("company_phone", $argv[2]);' "$S7510_DS" "$S7510_PHONE" > /dev/null
sq "DELETE FROM ka_komponenty WHERE nazev = 'S7510 Box'; DELETE FROM ka_facts WHERE fact_key = 's7510_years'; DELETE FROM ka_fact_history WHERE fact_key = 's7510_years'; DELETE FROM ka_notebook WHERE title = 'S7510 note'" > /dev/null

# 500 journal rows over 25 pages with large builds stay quick (the limit is generous for a busy machine; about 100 ms here)
expect "4.4.0 changes: a session with 500 rows and large builds is quick, and values stay short" "$(boot_php_args '$db = $app->db(); $app->auth()->signInAs($db->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $argv[1]]));
  $build = fn (string $w): string => json_encode(["v" => 1, "deti" => [["id" => "s1", "typ" => "sekce", "znacka" => "section", "deti" => array_map(fn (int $i): array => ["id" => "t$i", "typ" => "text", "znacka" => "div", "obsah" => ["html" => "<p>Paragraph $i " . str_repeat("word ", 40) . ($i % 50 === 0 ? $w : "") . "</p>"]], range(1, 300))]]]);
  $now = Kaleta\Core\Clock::now(); $id = $db->insert("requests", ["created_at" => $now, "updated_at" => $now, "author_id" => (int) $argv[1], "title" => "S7510 velký", "text" => "x", "status" => "done", "done_at" => $now]);
  $s = $db->insert("agent_sessions", ["connection" => "S7510 big", "started_at" => $now, "last_at" => $now, "calls" => 502]); $row = $db->one("SELECT * FROM {stranky} WHERE ids = ?", [(int) $argv[2]]);
  $log = fn (int $n, string $t, array $k, array $b, array $a) => $db->insert("agent_journal", ["session_id" => $s, "call_no" => $n, "tool" => "x", "tbl" => $t, "row_key" => json_encode($k), "before_row" => json_encode($b), "after_row" => json_encode($a), "created_at" => $now]);
  $db->transaction(function () use ($db, $build, $row, $log, $id) { $log(1, "requests", ["id" => $id], ["status" => "new"], ["status" => "in_progress"]); $pages = [];
    for ($p = 0; $p < 25; $p++) { $new = ["seo_link" => "s7510-big-$p", "titulek" => "S7510 Big $p", "stavba" => $build("old"), "stavba_koncept" => $build("new")] + array_diff_key($row, ["ids" => 1, "hledani" => 1]); $pages[] = ["ids" => $db->insert("stranky", $new)] + $new; }
    for ($i = 0; $i < 500; $i++) { $p = $pages[$i % 25]; $log($i + 2, "stranky", ["ids" => $p["ids"]], ($i < 25 ? ["stavba_koncept" => null] : []) + $p, $p); }
    $log(502, "requests", ["id" => $id], ["status" => "in_progress"], ["status" => "done"]); });
  $t = hrtime(true); $c = Kaleta\Admin\RequestChanges::of($app, Kaleta\Core\Requests::get($app, $id)); $ms = (hrtime(true) - $t) / 1e6; fwrite(STDERR, "  .      " . round($ms) . " ms\n");
  echo $c["scope"], count($c["drafts"]), "|", max(array_map(fn ($r) => max(mb_strlen($r["before"]), mb_strlen($r["after"])), $c["drafts"])) <= 300 ? "short" : "long", "|", str_contains($c["drafts"][0]["after"], "new") ? "seen" : "hidden", "|", $ms < 1000 ? "quick" : round($ms);' "$S7510_ADMIN" "$S7510_P")" "request25|short|seen|quick"

sq "DELETE FROM ka_agent_sessions WHERE connection LIKE 'S7510%'; DELETE FROM ka_requests WHERE title LIKE 'S7510%'; DELETE FROM ka_stranky WHERE seo_link LIKE 's7510%' OR titulek LIKE 'S7510%'; DELETE FROM ka_novinky WHERE titulek LIKE 'S7510%'; DELETE FROM ka_stitky WHERE nazev LIKE 's7510%'; DELETE FROM ka_kolekce WHERE idk = $S7510_K;
  DELETE FROM ka_hours_exceptions WHERE note = 'S7510 holiday'; DELETE FROM ka_presmerovani WHERE z_adresy LIKE 's7510%'; DELETE FROM ka_api_tokeny WHERE nazev LIKE 'S7510%'; DELETE FROM ka_uzivatele WHERE idu = $S7510_E" > /dev/null; claude_session_new
