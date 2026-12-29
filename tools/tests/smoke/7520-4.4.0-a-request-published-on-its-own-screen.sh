echo "== 4.4.0: the request screen – its changes are published and taken back there, and it ends by itself when nothing is left"
S7520_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'")
S7520_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'"); S7520_FULL=$(api_token 5 "$S7520_ADMIN" "S7520 full" all)
s7520_request() { sq "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status) VALUES ('$(site_time '-1 day')', '$(site_time '-1 day')', $S7520_ADMIN, 'S7520 $1', 'Please change $1.', 'new'); SELECT LAST_INSERT_ID();"; }
s7520_mcp() { mcp_call "$S7520_FULL" "$1" "$2" > "$WORK/response"; mcp_text; }
s7520_state() { s7520_mcp update_request "{\"id\":$1,\"status\":\"$2\",\"note\":\"${3:-Note.}\"}"; } # <request> <status> [note]
s7520_layout() { s7520_mcp build_from_html "{\"id\":$1,\"html\":\"<section><h2>$2</h2></section>\"}"; } # <page> <heading>: a draft layout
s7520_screen() { admin_page_as "module=requests&action=detail&id=$1${3:-}" "${2:-$JAR}" > /dev/null; } # <request> [jar] [more of the query]
s7520_items() { { grep -o 'name="items\[\]" value="[^"]*"' "$WORK/response" || true; } | sed 's/.*value="//;s/"$//'; } # the ticks of the screen: kind:id:fingerprint
s7520_item() { s7520_items | grep "^$1:$2:" || true; } # <kind> <id>
s7520_post() { # <action> <request> <jar> [fields…]: posted from a freshly opened screen; the answer is in $WORK/response
  local action="$1" id="$2" jar="$3"; shift 3; s7520_screen "$id" "$jar"; jar_post "$jar" "module=requests&action=$action" -d "_csrf=$(csrf)" -d "id=$id" "$@"; }
s7520_flash() { { grep -o 'class="hlaska hlaska-[a-z]*" role="status">[^<]*' "$WORK/response" || true; } | head -1 | sed 's/^class="hlaska hlaska-//;s/" role="status">/ /' | php -r 'echo html_entity_decode(stream_get_contents(STDIN), ENT_QUOTES);'; }
s7520_status() { { grep -o 'data-request-state="[a-z_]*"' "$WORK/response" || true; } | head -1 | cut -d'"' -f2; }
s7520_visible() { sq "SELECT GROUP_CONCAT(IF(stavba LIKE '%$2%', 1, 0)) FROM ka_stranky WHERE ids = $1"; } # <page> <heading>: is it in the published layout
s7520_user() { # <user> <role> <sections…>: signs in with the administrator's password
  sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, posledni_login, potvrzeno) SELECT '$1', password, 'S7520 $1', '$1@example.org', $2, '$(site_time)', '$(site_time)' FROM ka_uzivatele WHERE idu = $S7520_ADMIN" > /dev/null
  local id section; id=$(user_id "$1"); shift 2; for section in "$@"; do sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($id, '$section')" > /dev/null; done; }
s7520_say() { boot_php_args '$app->auth()->signInAs($app->db()->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $argv[1]])); $u = $app->auth()->user(); Kaleta\Core\Language::set((string) (($u["jazyk"] ?? "") ?: Kaleta\Core\Language::defaults($app->settings())), "admin-"); $a = array_slice($argv, 2); $a = [t(...$a)]; echo $a[0], "/", $a[0];' "$S7520_ADMIN" "$@"; }
S7520_JAR_E="$WORK/jar-s7520-editor"; S7520_JAR_A="$WORK/jar-s7520-author"
s7520_user s7520-editor 1 pages requests; admin_login "$S7520_JAR_E" s7520-editor; s7520_user s7520-author 0 news requests; admin_login "$S7520_JAR_A" s7520-author

# what the list shows and what publishing compares is one thing (Core\PublishOne), for every kind
S7520_CAT=$(sq "SELECT nazev FROM ka_kategorie ORDER BY idt LIMIT 1"); mcp create_collection '{"name":"S7520 Služby","slug":"s7520-sluzby","detail":true,"fields":[{"key":"cena","label":"Cena za hodinu","type":"text"}]}' > "$WORK/response"; mcp_text
S7520_K=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's7520-sluzby'"); sq "UPDATE ka_kolekce SET detail = 1 WHERE idk = $S7520_K" > /dev/null
S7520_P=$(page_new "S7520 Ceník" s7520-cenik); S7520_H=$(page_new "S7520 Skrytá" s7520-skryta 0); S7520_R=$(s7520_request "ceník"); claude_session_new; s7520_state "$S7520_R" in_progress
s7520_mcp update_page "{\"id\":$S7520_P,\"title\":\"S7520 Prices\"}"; s7520_layout "$S7520_P" "S7520 rate 720"; s7520_layout "$S7520_H" "S7520 secret offer"
s7520_mcp create_news "{\"title\":\"S7520 Novinka\",\"category\":\"$S7520_CAT\",\"intro\":\"<p>Short intro</p>\",\"text\":\"<p>S7520 news text</p>\"}"
s7520_mcp save_collection_item '{"collection":"s7520-sluzby","name":"S7520 Montáž","values":{"cena":"800 Kč"},"visible":false}'
S7520_N=$(sq "SELECT idc FROM ka_novinky WHERE titulek = 'S7520 Novinka'"); S7520_I=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE nazev = 'S7520 Montáž'")
sq "SET sql_mode = ''; UPDATE ka_novinky SET visible = 0 WHERE idc = $S7520_N; UPDATE ka_kolekce_polozky SET zobrazit = 0 WHERE idp = $S7520_I" > /dev/null
s7520_mcp save_hours_exception "{\"from\":\"$(site_time '+20 days' Y-m-d)\",\"note\":\"S7520 holiday\"}"; S7520_X=$(sq "SELECT id FROM ka_hours_exceptions WHERE note = 'S7520 holiday'"); sq "UPDATE ka_hours_exceptions SET proposed = 1 WHERE id = $S7520_X" > /dev/null
s7520_state "$S7520_R" "done" "I prepared the drafts."
expect "4.4.0 request: the list and the publishing step have the same fingerprint of a page, a news item, an item and the hours" "$(boot_php_args '$app->auth()->signInAs($app->db()->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $argv[2]]));
  foreach (Kaleta\Admin\RequestChanges::of($app, Kaleta\Core\Requests::get($app, (int) $argv[1]))["drafts"] as $r) { echo $r["kind"], strlen((string) $r["fingerprint"]), $r["fingerprint"] === Kaleta\Core\PublishOne::fingerprint($app->db(), $r["kind"], $r["id"]) ? "= " : "! "; }' "$S7520_R" "$S7520_ADMIN")" "page16= page16= news16= item16= hours16= "
expect "4.4.0 request: nothing to publish – public and trashed records have no fingerprint" "$(S7520_T=$(page_new "S7520 Koš" s7520-kos); boot_php_args '$db = $app->db(); $f = fn (string $k, mixed $id): string => var_export(Kaleta\Core\PublishOne::fingerprint($db, $k, (int) $id), true) . " ";
  echo $f("page", $argv[1]); $db->update("stranky", ["stavba_koncept" => "{\"v\":1}", "smazano" => "2020-01-01 00:00:00"], ["ids" => (int) $argv[1]]); echo $f("page", $argv[1]);
  foreach (["news" => ["novinky", "idc", "visible", 1], "item" => ["kolekce_polozky", "idp", "zobrazit", 1]] as $k => [$t, $key, $c, $v]) { $id = (int) $argv[$k === "news" ? 2 : 3];
    $db->update($t, [$c => $v], [$key => $id]); echo $f($k, $id); $db->update($t, [$c => 0, "smazano" => "2020-01-01 00:00:00"], [$key => $id]); echo $f($k, $id); $db->update($t, ["smazano" => null], [$key => $id]); }
  $db->update("hours_exceptions", ["proposed" => 0], ["id" => (int) $argv[4]]); echo $f("hours", $argv[4]); $db->update("hours_exceptions", ["proposed" => 1], ["id" => (int) $argv[4]]);' "$S7520_T" "$S7520_N" "$S7520_I" "$S7520_X")" "NULL NULL NULL NULL NULL NULL NULL "

# the frame: who sees a draft in it, and that it is the draft or the website, never mixed
# s7520_frame <jar> <path> <text>: the answer, whether the text is in it, and what of the tools for editing is around it
s7520_frame() { local code; code=$(curl -s -H "Cookie: $(awk -F'\t' 'NF == 7 { printf "%s=%s; ", $6, $7 }' "$1")" -o "$WORK/s7520-frame" -D "$WORK/s7520-head" -w '%{http_code}' -H "Host: ${4:-127.0.0.1:$PORT}" "http://127.0.0.1:$PORT$2")
  echo "$code$(grep -q "$3" "$WORK/s7520-frame" && echo + || echo -)$(grep -q 'ka-upravit-zde\|ka-nahled-lista\|cookies-lista\|data-popup=' "$WORK/s7520-frame" && echo bar || true)$(grep -qi '^X-Frame-Options: SAMEORIGIN' "$WORK/s7520-head" && echo ok || echo blocked)"; }
s7520_view() { boot_php_args '$app->auth()->signInAs($app->db()->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $argv[2]]));
  foreach (Kaleta\Admin\RequestChanges::of($app, Kaleta\Core\Requests::get($app, (int) $argv[1]))["drafts"] as $r) { if ($r["kind"] === $argv[3] && $r["id"] === (int) $argv[4]) { echo $r[$argv[5]] === null ? "-" : $r[$argv[5]] . (str_contains($r[$argv[5]], "?") ? "&" : "?") . "framed=1"; } }' "$S7520_R" "$1" "$2" "$3" "$4"; } # <user> <kind> <id> <preview|live>
expect "4.4.0 request: an administrator sees every draft in the frame, and the page as it is on the website" \
  "$(s7520_frame "$JAR" "$(s7520_view "$S7520_ADMIN" page "$S7520_P" preview)" 'rate 720') $(s7520_frame "$JAR" "$(s7520_view "$S7520_ADMIN" page "$S7520_P" live)" 'Old text of s7520-cenik') $(s7520_frame "$JAR" "$(s7520_view "$S7520_ADMIN" page "$S7520_H" preview)" 'secret offer') $(s7520_frame "$JAR" "$(s7520_view "$S7520_ADMIN" news "$S7520_N" preview)" 'S7520 news text') $(s7520_frame "$JAR" "$(s7520_view "$S7520_ADMIN" item "$S7520_I" preview)" 'S7520 Montáž')" \
  "200+ok 200+ok 200+ok 200+ok 200+ok"
expect "4.4.0 request: an editor sees the drafts of pages, also of a hidden one; a kind they may not open has no address" \
  "$(s7520_frame "$S7520_JAR_E" "$(s7520_view "$(user_id s7520-editor)" page "$S7520_P" preview)" 'rate 720') $(s7520_frame "$S7520_JAR_E" "$(s7520_view "$(user_id s7520-editor)" page "$S7520_H" preview)" 'secret offer') $(s7520_view "$(user_id s7520-editor)" news "$S7520_N" preview)$(s7520_view "$(user_id s7520-editor)" item "$S7520_I" preview)" "200+ok 200+ok --"
sq "UPDATE ka_novinky SET autor = $(user_id s7520-author) WHERE idc = $S7520_N" > /dev/null
expect "4.4.0 request: an author sees their own news draft only" "$(s7520_frame "$S7520_JAR_A" "$(s7520_view "$(user_id s7520-author)" news "$S7520_N" preview)" 'S7520 news text') $(s7520_view "$(user_id s7520-author)" page "$S7520_P" preview)" "200+ok -"
expect "4.4.0 request: the addresses are relative, so the frame has the origin of the administration under any host name" \
  "$(s7520_view "$S7520_ADMIN" page "$S7520_P" preview | cut -c1) $(s7520_frame "$JAR" "$(s7520_view "$S7520_ADMIN" page "$S7520_P" preview)" 'rate 720' www.s7520.example) $(s7520_frame "$JAR" "$(s7520_view "$S7520_ADMIN" page "$S7520_P" live)" 'Old text of s7520-cenik' s7520.example)" "/ 200+ok 200+ok"
cp "$JAR" "$WORK/jar-s7520-preview"; curl -s -o /dev/null -b "$WORK/jar-s7520-preview" -c "$WORK/jar-s7520-preview" "$B/?preview_key=$(boot_php 'echo rawurlencode(Kaleta\Core\Preview::key($app->db(), $app->settings(), "web", 60));')"
expect "4.4.0 request: with a preview of the whole site open in this browser, the website now still shows no draft" \
  "$(s7520_frame "$WORK/jar-s7520-preview" "/s7520-cenik" 'rate 720') $(s7520_frame "$WORK/jar-s7520-preview" "/s7520-cenik?framed=1" 'Old text of s7520-cenik')" "200+barok 200+ok"
expect "4.4.0 request: for a visitor the parameter does nothing" "$(curl -s -o /dev/null -w '%{http_code}' "$B/s7520-skryta?framed=1&build=koncept")" "404"

# the screen of an administrator, of an editor without the other sections, and of an author
s7520_screen "$S7520_R"
expect "4.4.0 request: ticks for the four kinds, all ticked, the public title without one, one preview, one way to end it" \
  "$(s7520_items | cut -d: -f1 | sort | uniq -c | tr -s ' \n' ' ' | sed 's/^ //;s/ $//')|$(grep -c 'name="items\[\]"[^>]* checked' "$WORK/response")|$(grep -c 'data-change="public"' "$WORK/response")|$(grep -c '<iframe ' "$WORK/response")|$(grep -c 'action=reviewed"' "$WORK/response")|$(s7520_status)" "1 hours 1 item 1 news 2 page|5|1|1|1|review"
expect "4.4.0 request: the row chosen in the address is in the frame, as a draft or as it is on the website" \
  "$(s7520_screen "$S7520_R" "$JAR" "&change=page-$S7520_H"; grep -o '<iframe [^>]*' "$WORK/response" | grep -c 's7520-skryta?build=koncept')|$(s7520_screen "$S7520_R" "$JAR" "&change=page-$S7520_P&view=now"; grep -o '<iframe [^>]*' "$WORK/response" | grep -c 'src="/s7520-cenik?framed=1"')|$(s7520_screen "$S7520_R" "$JAR" '&change=hours-1&view=now'; grep -c '<iframe ' "$WORK/response")" "1|1|1"
S7520_ALL=$(s7520_screen "$S7520_R"; s7520_items)
s7520_screen "$S7520_R" "$S7520_JAR_E"
expect "4.4.0 request: an editor of pages ticks pages only; the rest names no content and says who reviews it; no taking back" \
  "$(s7520_items | cut -d: -f1 | sort | uniq -c | tr -s ' \n' ' ' | sed 's/^ //;s/ $//')|$(grep -c 'S7520 Novinka\|S7520 Montáž\|S7520 holiday' "$WORK/response" || true)|$(grep -c 'data-change-review' "$WORK/response")|$(grep -c 'action=undo"' "$WORK/response" || true)" "2 page|0|3|0"

# what a POST may not do
s7520_fields() { printf '%s\n' "$1" | while IFS= read -r v; do [ -z "$v" ] || printf 'items%%5B%%5D=%s&' "$v"; done; } # the ticks as the body of a form
s7520_waiting() { sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_stranky WHERE ids IN ($S7520_P, $S7520_H) AND stavba_koncept IS NOT NULL), (SELECT COUNT(*) FROM ka_novinky WHERE idc = $S7520_N AND visible = 0), (SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idp = $S7520_I AND zobrazit = 0), (SELECT COUNT(*) FROM ka_hours_exceptions WHERE id = $S7520_X AND proposed = 1))"; }
s7520_post publish "$S7520_R" "$S7520_JAR_E" -d "$(s7520_fields "$(printf '%s\n' "$S7520_ALL" | grep -v '^page:')")"
expect "4.4.0 request: an editor without the sections forges their ticks – nothing is published" "$(s7520_waiting)|$(s7520_flash | cut -d' ' -f1)" "2111|chyba"
S7520_FOREIGN=$(page_new "S7520 Cizí" s7520-cizi); boot_php_args '$app->db()->update("stranky", ["stavba_koncept" => "{\"v\":1,\"deti\":[{\"id\":\"x\",\"typ\":\"text\",\"znacka\":\"div\",\"obsah\":{\"html\":\"<p>foreign</p>\"}}]}"], ["ids" => (int) $argv[1]]);' "$S7520_FOREIGN" > /dev/null
s7520_post publish "$S7520_R" "$JAR" -d "items[]=page:$S7520_FOREIGN:$(boot_php_args 'echo Kaleta\Core\PublishOne::fingerprint($app->db(), "page", (int) $argv[1]);' "$S7520_FOREIGN")" -d "items[]=component:1:0123456789abcdef" -d "items[]=page:1" -d "items[]=nonsense"
expect "4.4.0 request: a draft of another request, a kind that is not published here and nonsense are refused" "$(sq "SELECT stavba_koncept IS NOT NULL FROM ka_stranky WHERE ids = $S7520_FOREIGN")|$(s7520_waiting)|$(s7520_flash | cut -d' ' -f1)" "1|2111|chyba"
s7520_post publish "$S7520_R" "$JAR"; expect "4.4.0 request: nothing ticked – said, nothing published" "$(s7520_waiting)|$(s7520_flash | cut -d' ' -f1)" "2111|chyba"
curl -s -b "$JAR" -c "$JAR" -o /dev/null "$B/admin.php?module=requests&action=publish&id=$S7520_R&$(s7520_fields "$S7520_ALL")"; curl -s -b "$JAR" -c "$JAR" -o /dev/null "$B/admin.php?module=requests&action=undo&id=$S7520_R"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=requests&action=publish" -d "id=$S7520_R" -d "$(s7520_fields "$S7520_ALL")"
expect "4.4.0 request: an address and a form without the token do nothing" "$(s7520_waiting)|$(sq "SELECT COUNT(*) FROM ka_agent_sessions WHERE connection LIKE 'S7520%' AND undone_at IS NOT NULL")" "2111|0"

# a draft changed between opening the screen and the click is left out and named, the others go out; the request stays open
S7520_ITEMS=$(s7520_screen "$S7520_R"; s7520_items | grep '^page:'); boot_php_args '$db = $app->db(); $db->update("stranky", ["stavba_koncept" => str_replace("rate 720", "rate 750", (string) $db->value("SELECT stavba_koncept FROM {stranky} WHERE ids = ?", [(int) $argv[1]]))], ["ids" => (int) $argv[1]]);' "$S7520_P" > /dev/null
s7520_post publish "$S7520_R" "$JAR" -d "$(s7520_fields "$S7520_ITEMS")"
expect "4.4.0 request: a draft changed since is left out and named, the other one is published; the hidden page stays hidden; still to be reviewed" \
  "$(s7520_visible "$S7520_P" 'rate 7')|$(s7520_visible "$S7520_H" 'secret offer')|$(sq "SELECT zobrazit FROM ka_stranky WHERE ids = $S7520_H")|$(s7520_flash | grep -c 'S7520 Skrytá.*S7520 Prices')|$(s7520_status)" "0|1|0|1|review"
s7520_post publish "$S7520_R" "$JAR" -d "items[]=$(printf '%s\n' "$S7520_ITEMS" | grep ":$S7520_H:")"
expect "4.4.0 request: a second click publishes nothing and says so by name" "$(s7520_flash | cut -d' ' -f1)|$(s7520_flash | grep -c 'S7520 Skrytá')" "chyba|1"
s7520_post publish "$S7520_R" "$JAR" -d "items[]=$(printf '%s\n' "$S7520_ITEMS" | grep ":$S7520_H:")"; sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $S7520_H" > /dev/null
expect "4.4.0 request: a hidden page with its layout published has a link to its settings and waits until somebody shows it" "$(grep -c 'data-does="hidden"' "$WORK/response")|$(grep -c 'module=pages&amp;action=edit&amp;id='"$S7520_H" "$WORK/response" | sed 's/^[1-9]$/link/')" "1|link"
# one kind after another; a news item with a future date is scheduled, and that ends the request
S7520_AT="$(site_time '+3 days')" # kept: the message below names this very minute
sq "UPDATE ka_novinky SET datum = '$S7520_AT' WHERE idc = $S7520_N" > /dev/null; s7520_screen "$S7520_R"
s7520_post publish "$S7520_R" "$JAR" -d "$(s7520_fields "$(s7520_items | grep -v '^news:')")"
expect "4.4.0 request: page, item and hours are on the website; the news item still waits for the click, so the request does too" "$(s7520_visible "$S7520_P" 'rate 750')|$(s7520_waiting)|$(s7520_flash | cut -d' ' -f1)|$(s7520_status)" "1|0100|ok|review"
s7520_post publish "$S7520_R" "$JAR" -d "$(s7520_fields "$(s7520_items)")"
expect "4.4.0 request: the last draft is scheduled – the request is done by itself, and the message says both" \
  "$(s7520_waiting)|$(s7520_flash | grep -c 'S7520 Novinka.*'"${S7520_AT:11:5}")|$(s7520_status)|$(sq "SELECT GROUP_CONCAT(sender) FROM ka_request_messages WHERE request_id = $S7520_R AND sender = 'reviewed'")" "0000|1|done|reviewed"
expect "4.4.0 request: the change log names what was published" "$(sq "SELECT COUNT(*) FROM ka_protokol WHERE (modul = 'pages' AND akce = 'build published' AND popis LIKE 'S7520 Prices%') OR (modul = 'news' AND akce = 'bulk published' AND popis LIKE 'S7520 Novinka%')")" "2"

# what keeps the request open: a hidden page without a layout and a draft on another screen; an item that appears by itself does not
S7520_R2=$(s7520_request "co zbývá"); claude_session_new; s7520_state "$S7520_R2" in_progress; s7520_layout "$S7520_P" "S7520 rate 790"
s7520_mcp create_page '{"title":"S7520 Nová","text":"<p>Only a text</p>"}'; S7520_NEW=$(sq "SELECT ids FROM ka_stranky WHERE titulek = 'S7520 Nová'"); sq "UPDATE ka_stranky SET stavba_koncept = NULL, stavba = NULL WHERE ids = $S7520_NEW" > /dev/null
s7520_mcp save_collection_item '{"collection":"s7520-sluzby","name":"S7520 Později","values":{"cena":"900 Kč"},"visible":false}'
S7520_L=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE nazev = 'S7520 Později'"); sq "UPDATE ka_kolekce_polozky SET zobrazit = 0, zverejnit_od = '$(site_time '+4 days')' WHERE idp = $S7520_L" > /dev/null; s7520_state "$S7520_R2" "done"
s7520_screen "$S7520_R2"; S7520_PAGE_TICK=$(s7520_item page "$S7520_P")
expect "4.4.0 request: an item with a future date says that publishing shows it at once, and is not ticked; a page without a layout has a link instead of a tick" \
  "$(grep -c 'name="items\[\]" value="item:'"$S7520_L"':[0-9a-f]*" checked' "$WORK/response" || true)$(grep -c 'name="items\[\]" value="item:'"$S7520_L"':' "$WORK/response")|$(grep -c 'data-does="scheduled-now"' "$WORK/response")|$(s7520_item page "$S7520_NEW")$(grep -c 'module=pages&amp;action=edit&amp;id='"$S7520_NEW" "$WORK/response" | sed 's/^[1-9]$/link/')" "01|1|link"
s7520_post publish "$S7520_R2" "$JAR" -d "items[]=$S7520_PAGE_TICK"; expect "4.4.0 request: a hidden page without a layout is left – the request stays open" "$(s7520_visible "$S7520_P" 'rate 790')|$(s7520_status)" "1|review"
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $S7520_NEW" > /dev/null; s7520_layout_again() { S7520_R3=$(s7520_request "$1"); claude_session_new; s7520_state "$S7520_R3" in_progress; s7520_layout "$S7520_P" "$2"; }
s7520_layout_again "součást" "S7520 rate 810"; s7520_mcp save_component '{"name":"S7520 Box"}'; S7520_BOX=$(sq "SELECT idm FROM ka_komponenty WHERE nazev = 'S7520 Box'")
s7520_mcp save_build "{\"component\":$S7520_BOX,\"build\":{\"v\":1,\"deti\":[{\"typ\":\"sekce\",\"deti\":[{\"typ\":\"nadpis\",\"obsah\":{\"text\":\"Boxed\"}}]}]}}"; s7520_state "$S7520_R3" "done"
s7520_post publish "$S7520_R3" "$JAR" -d "$(s7520_screen "$S7520_R3"; s7520_fields "$(s7520_items)")"
expect "4.4.0 request: a draft published on its own screen is left – the request stays open, with a link to it" "$(s7520_visible "$S7520_P" 'rate 810')|$(s7520_status)|$(grep -c "module=components&amp;action=builder&amp;id=$S7520_BOX" "$WORK/response" | sed 's/^[1-9]$/link/')" "1|review|link"
s7520_layout_again "vzhled jen editor" "S7520 rate 830"; s7520_mcp update_news "{\"id\":$S7520_N,\"title\":\"S7520 Novinka znovu\"}"; sq "UPDATE ka_novinky SET visible = 0, datum = '$(site_time '-1 hour')' WHERE idc = $S7520_N" > /dev/null; s7520_state "$S7520_R3" "done"
s7520_post publish "$S7520_R3" "$S7520_JAR_E" -d "$(s7520_screen "$S7520_R3" "$S7520_JAR_E"; s7520_fields "$(s7520_items)")"
expect "4.4.0 request: an editor published all of theirs; a draft of a section they do not open keeps the request open" "$(s7520_visible "$S7520_P" 'rate 830')|$(s7520_flash | cut -d' ' -f1)|$(s7520_status)" "1|ok|review"
s7520_layout_again "nikdy hotový" "S7520 rate 850"; s7520_post publish "$S7520_R3" "$JAR" -d "$(s7520_screen "$S7520_R3"; s7520_fields "$(s7520_items)")"
expect "4.4.0 request: a request Claude has not finished is published from, never ended" "$(s7520_visible "$S7520_P" 'rate 850')|$(s7520_status)|$(sq "SELECT status FROM ka_requests WHERE id = $S7520_R3")" "1|in_progress|in_progress"

s7520_shown() { php -r 'preg_match("~name=\"sessions\" value=\"([0-9,]*)\".*?name=\"shown\" value=\"([0-9a-f]*)\"~s", file_get_contents($argv[1]), $m); echo "sessions=", $m[1] ?? "", "&shown=", $m[2] ?? "";' -- "$WORK/response"; } # what the form of the opened screen sends
s7520_asks() { { grep -o 'id="request-undo"[^>]*data-potvrdit="[^"]*"' "$WORK/response" || true; } | sed 's/.*data-potvrdit=//'; }
# taking back: administrators only, the question names everything of the session, the same undo as in the change log
S7520_U=$(s7520_request "vrátit"); S7520_O=$(s7520_request "druhý ve stejné relaci"); claude_session_new; s7520_state "$S7520_U" in_progress; s7520_mcp update_page "{\"id\":$S7520_P,\"title\":\"S7520 To go back\"}"; s7520_mcp update_page "{\"id\":$S7520_H,\"title\":\"S7520 To stay\"}"
s7520_state "$S7520_U" "done" "Titles changed."; s7520_state "$S7520_O" in_progress "Also this one."
s7520_screen "$S7520_U"; S7520_ASKS=$(s7520_asks); S7520_SESSIONS=$(s7520_shown)
expect "4.4.0 request: the question names what goes back and the other request of the session" "$(echo "$S7520_ASKS" | grep -c 'S7520 Prices.*S7520 Skrytá.*S7520 druhý ve stejné relaci')|$(grep -c 'action=undo"' "$WORK/response")" "1|1"
s7520_post undo "$S7520_U" "$S7520_JAR_E" -d "$S7520_SESSIONS"; expect "4.4.0 request: an editor cannot take back" "$(sq "SELECT titulek FROM ka_stranky WHERE ids = $S7520_P")|$(s7520_flash | cut -d' ' -f1)" "S7520 To go back|chyba"
s7520_post undo "$S7520_U" "$JAR" -d "$(echo "$S7520_SESSIONS" | sed 's/^sessions=[0-9,]*/sessions=1,2/')"; expect "4.4.0 request: another session than the one asked about is not taken back" "$(sq "SELECT titulek FROM ka_stranky WHERE ids = $S7520_P")|$(s7520_flash | cut -d' ' -f1)" "S7520 To go back|chyba"
sq "UPDATE ka_stranky SET titulek = 'S7520 By a person' WHERE ids = $S7520_H" > /dev/null; s7520_post undo "$S7520_U" "$JAR" -d "$S7520_SESSIONS"
expect "4.4.0 request: a person changed a page after the question – it would go back no more, so the question is asked again" "$(sq "SELECT titulek FROM ka_stranky WHERE ids = $S7520_P")|$(s7520_flash)" "S7520 To go back|chyba $(s7520_say 'Claude has changed something since you opened the request. Look at it again before taking it back.' | cut -d/ -f1)"
s7520_screen "$S7520_U"; S7520_SESSIONS=$(s7520_shown); expect "4.4.0 request: the question names what stays apart from what goes back" "$(s7520_asks | grep -c "S7520 Prices.*$(s7520_say 'These stay, because somebody published or edited them since: %s.' '#' | cut -d'#' -f1).*S7520 By a person")" "1"
s7520_post undo "$S7520_U" "$JAR" -d "$S7520_SESSIONS"
expect "4.4.0 request: taken back – named; what a person changed since stays and is listed; the request says so" \
  "$(sq "SELECT GROUP_CONCAT(titulek ORDER BY ids) FROM ka_stranky WHERE ids IN ($S7520_P, $S7520_H)")|$(s7520_flash | grep -c 'S7520 Prices\|S7520 To go back')|$(tr -d '\n' < "$WORK/response" | grep -o 'data-undo="changed".*</ul>' | grep -c 'S7520 By a person')|$(s7520_status)|$(grep -c 'action=again"' "$WORK/response")|$(grep 'data-undo-sessions' "$WORK/response" | grep -c 'module=changelog&amp;action=sessions')" "S7520 Prices,S7520 By a person|1|1|undone|1|1"
s7520_post undo "$S7520_U" "$JAR" -d "$S7520_SESSIONS"; expect "4.4.0 request: a second taking back does nothing" "$(s7520_flash | cut -d' ' -f1)|$(sq "SELECT COUNT(*) FROM ka_request_messages WHERE request_id = $S7520_U AND sender = 'undo'")" "chyba|1"

# the states in words, in the request and in the list; MCP keeps its own
s7520_words() { admin_page "module=requests&action=detail&id=$1" > /dev/null; php -r 'echo trim(html_entity_decode(strip_tags(preg_match("~<span[^>]*data-request-state=\"[a-z_]*\">(.*?)</span>~s", file_get_contents($argv[1]), $m) ? $m[1] : ""), ENT_QUOTES)), "/";' -- "$WORK/response"
  admin_page "module=requests" > /dev/null; php -r 'foreach (explode("<tr", file_get_contents($argv[1])) as $row) { if (str_contains($row, "action=detail&amp;id=$argv[2]\"") && preg_match("~<span[^>]*data-request-state=\"[a-z_]*\">(.*?)</span>~s", $row, $m)) { echo trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES)); } }' -- "$WORK/response" "$1"; }
S7520_W=$(s7520_request "stav"); expect "4.4.0 request: a new one waits for Claude" "$(s7520_words "$S7520_W")" "$(s7520_say 'Waiting for Claude')"
claude_session_new; s7520_mcp update_request "{\"id\":$S7520_W,\"status\":\"in_progress\"}"; S7520_AT=$(sq "SELECT DATE_FORMAT(MAX(created_at), '%Y-%m-%d %H:%i:%s') FROM ka_agent_journal WHERE tbl = 'requests' AND row_key LIKE '%:$S7520_W}'")
expect "4.4.0 request: taken up without a word – when Claude started" "$(s7520_words "$S7520_W" | grep -c "$(echo "$S7520_AT" | cut -c12-16).*/.*$(echo "$S7520_AT" | cut -c12-16)")" "1"
s7520_state "$S7520_W" in_progress "Which day?"; expect "4.4.0 request: the last word is Claude's" "$(s7520_words "$S7520_W")" "$(s7520_say 'Claude wrote to you')"
s7520_post reply "$S7520_W" "$JAR" --data-urlencode "text=Monday."; expect "4.4.0 request: a person answered – Claude started, nothing claims it works now" "$(s7520_words "$S7520_W" | grep -c '[0-9][0-9]:[0-9][0-9]')" "1"
s7520_state "$S7520_W" declined "The house rules forbid it."; expect "4.4.0 request: declined, with its reason in the list" "$(s7520_words "$S7520_W")|$(admin_page 'module=requests' > /dev/null; grep -c 'The house rules forbid it' "$WORK/response")" "$(s7520_say Declined)|1"
s7520_post status "$S7520_W" "$JAR" -d status=in_progress; expect "4.4.0 request: reopened by a person it waits for Claude again" "$(s7520_words "$S7520_W")" "$(s7520_say 'Waiting for Claude')"
mcp list_requests "{\"id\":$S7520_W}" > "$WORK/response"; expect "4.4.0 request: over MCP the status is as before" "$(mcp_value requests 0 status)" "in_progress"

# 4.4.0 review: a request in more turns, what the click does, what goes back and what stays
s7520_reply() { s7520_post reply "$1" "$JAR" --data-urlencode "text=$2"; }
s7520_open_requests() { mcp list_requests '{}' > "$WORK/response"; mcp_text; grep -c "\"id\":$1," "$WORK/text" || true; } # is it among the requests Claude reads
S7520_A=$(page_new "S7520 První" s7520-prvni); S7520_B=$(page_new "S7520 Druhá" s7520-druha)
S7520_T=$(s7520_request "na dvakrát"); claude_session_new; s7520_state "$S7520_T" in_progress; s7520_layout "$S7520_A" "S7520 first turn"; s7520_state "$S7520_T" "done"
s7520_reply "$S7520_T" "Also change the other page."
expect "4.4.0 request: a reply to a finished request returns it to Claude – said in words, and in the list Claude reads" "$(s7520_flash | cut -d' ' -f1)|$(s7520_words "$S7520_T")|$(s7520_open_requests "$S7520_T")" "ok|$(s7520_say 'Waiting for Claude')|1"
claude_session_new; s7520_state "$S7520_T" in_progress; s7520_layout "$S7520_B" "S7520 second turn"; s7520_state "$S7520_T" "done"; s7520_screen "$S7520_T"
expect "4.4.0 request: finished again – the draft of the first turn is still in the list, nothing from before the request; the question names both" \
  "$(s7520_items | cut -d: -f1,2 | tr '\n' ' ')|$(grep -c 'action=reviewed"' "$WORK/response")|$(s7520_asks | grep -c 'S7520 První.*S7520 Druhá')|$(grep -c "$(s7520_say 'It already held unpublished changes before this request – they go out with it.' | cut -d/ -f1)" "$WORK/response" || true)" "page:$S7520_A page:$S7520_B |1|1|0"
expect "4.4.0 request: every draft can be published here, so the screen says that the request then ends by itself" "$(response_has_text "$(s7520_say 'When every draft is published, the request is done by itself. If nothing more is needed, confirm it here.' | cut -d/ -f1)")" "1"
s7520_post publish "$S7520_T" "$JAR" -d "items[]=$(s7520_screen "$S7520_T"; s7520_item page "$S7520_B")"
expect "4.4.0 request: the draft of the first turn keeps the request open" "$(s7520_visible "$S7520_B" 'second turn')|$(s7520_visible "$S7520_A" 'first turn')|$(s7520_status)" "1|0|review"
s7520_screen "$S7520_T"; expect "4.4.0 request: the question says that the published page stays" "$(s7520_asks | grep -c "S7520 První.*$(s7520_say 'These stay, because somebody published or edited them since: %s.' '#' | cut -d'#' -f1).*S7520 Druhá")" "1"
s7520_post publish "$S7520_T" "$JAR" -d "items[]=$(s7520_screen "$S7520_T"; s7520_item page "$S7520_A")"
expect "4.4.0 request: everything is published – done, and nothing is offered to take back; a sentence leads to the versions" "$(s7520_visible "$S7520_A" 'first turn')|$(s7520_status)|$(grep -c 'action=undo"' "$WORK/response" || true)|$(grep -c 'data-undo-none' "$WORK/response")" "1|done|0|1"
s7520_post undo "$S7520_T" "$JAR" -d "sessions=$(sq "SELECT GROUP_CONCAT(id ORDER BY id) FROM (SELECT id FROM ka_agent_sessions ORDER BY id DESC LIMIT 2) x")"
expect "4.4.0 request: a forged taking back of published changes takes nothing" "$(s7520_flash | cut -d' ' -f1)|$(s7520_status)|$(s7520_visible "$S7520_A" 'first turn')" "chyba|done|1"
s7520_reply "$S7520_T" "One more thing."; expect "4.4.0 request: a reply to a done request returns it too" "$(s7520_words "$S7520_T")|$(sq "SELECT status, done_at IS NULL FROM ka_requests WHERE id = $S7520_T" | tr '\t' ' ')" "$(s7520_say 'Waiting for Claude')|in_progress 1"
s7520_reply "$S7520_U" "Do it differently."; expect "4.4.0 request: a reply to one whose changes were taken back leaves it so and says what to do" "$(s7520_flash)|$(s7520_status)" "ok $(s7520_say 'The reply is added. Send the request to Claude again so that it reads it.' | cut -d/ -f1)|undone"
mcp undo_agent_session "{\"id\":$(sq "SELECT MAX(id) FROM ka_agent_sessions"),\"confirm\":true}" > /dev/null
expect "4.4.0 request: the undo of a session that took back only old versions says nothing in the request" "$(sq "SELECT COUNT(*) FROM ka_request_messages WHERE request_id = $S7520_T AND sender IN ('undo', 'person') AND links IS NOT NULL")" "0"

# Claude goes on in the same session after the question was asked; two sessions of one request go back, the older one last
S7520_V=$(s7520_request "vrátit obojí"); claude_session_new; s7520_state "$S7520_V" in_progress; s7520_mcp update_page "{\"id\":$S7520_A,\"title\":\"S7520 První podruhé\"}"; s7520_state "$S7520_V" "done"; s7520_reply "$S7520_V" "Another title, please."
claude_session_new; s7520_state "$S7520_V" in_progress; s7520_mcp update_page "{\"id\":$S7520_A,\"title\":\"S7520 První potřetí\"}"; s7520_state "$S7520_V" "done"; s7520_screen "$S7520_V"; S7520_SESSIONS=$(s7520_shown)
s7520_mcp update_page "{\"id\":$S7520_B,\"title\":\"S7520 Druhá mezitím\"}"; s7520_post undo "$S7520_V" "$JAR" -d "$S7520_SESSIONS"
expect "4.4.0 request: work the question did not name is not taken back" "$(sq "SELECT GROUP_CONCAT(titulek ORDER BY ids) FROM ka_stranky WHERE ids IN ($S7520_A, $S7520_B)")|$(s7520_flash | cut -d' ' -f1)" "S7520 První potřetí,S7520 Druhá mezitím|chyba"
s7520_screen "$S7520_V"; S7520_SESSIONS=$(s7520_shown); s7520_post undo "$S7520_V" "$JAR" -d "$S7520_SESSIONS"
expect "4.4.0 request: both sessions go back to the state before the first one" "$(sq "SELECT GROUP_CONCAT(titulek ORDER BY ids) FROM ka_stranky WHERE ids IN ($S7520_A, $S7520_B)")|$(s7520_status)" "S7520 První,S7520 Druhá|undone"

# a hidden page: the click does what the row said, or nothing
S7520_Z=$(page_new "S7520 Schovaná" s7520-schovana 0); sq "UPDATE ka_stranky SET show_on_publish = 1 WHERE ids = $S7520_Z" > /dev/null
S7520_G=$(s7520_request "schovaná"); claude_session_new; s7520_state "$S7520_G" in_progress; s7520_layout "$S7520_Z" "S7520 waits for it"; s7520_state "$S7520_G" "done"
s7520_hidden() { # <SQL SET>: somebody changes the page after the screen was opened, and the old tick is sent
  local tick; s7520_screen "$S7520_G"; tick=$(s7520_item page "$S7520_Z"); sq "UPDATE ka_stranky SET $1 WHERE ids = $S7520_Z" > /dev/null; s7520_post publish "$S7520_G" "$JAR" -d "items[]=$tick"
  echo "$(sq "SELECT CONCAT(zobrazit, stavba IS NOT NULL) FROM ka_stranky WHERE ids = $S7520_Z")$(s7520_flash | cut -d' ' -f1)"; }
expect "4.4.0 request: a hidden page with another title, text, address, date or visibility than the row showed is left out" \
  "$(s7520_hidden "titulek = 'S7520 Internal'") $(s7520_hidden "text = '<p>S7520 internal</p>'") $(s7520_hidden "seo_link = 's7520-jina'") $(s7520_hidden "zverejnit_od = '$(site_time '+5 days')'") $(s7520_hidden "zverejnit_od = NULL, show_on_publish = 0") $(s7520_hidden "show_on_publish = 1") $(s7520_hidden "zobrazit = 1")" \
  "00chyba 00chyba 00chyba 00chyba 00chyba 00chyba 10chyba"
s7520_screen "$S7520_G"; s7520_post publish "$S7520_G" "$JAR" -d "items[]=$(s7520_item page "$S7520_Z" | cut -c1-$((${#S7520_Z} + 22)))"; expect "4.4.0 request: a page sent without its state is refused" "$(sq "SELECT stavba IS NOT NULL FROM ka_stranky WHERE ids = $S7520_Z")|$(s7520_flash | cut -d' ' -f1)" "0|chyba"
s7520_post publish "$S7520_G" "$JAR" -d "$(s7520_screen "$S7520_G"; s7520_fields "$(s7520_items)")"; expect "4.4.0 request: as it was shown it is published" "$(s7520_visible "$S7520_Z" 'waits for it')|$(s7520_status)" "1|done"

# a photo from a connection that saves drafts only: it goes public with the item that uses it, and the request ends
S7520_LIMITED=$(api_token 6 "$S7520_ADMIN" "S7520 drafts" all); sq "UPDATE ka_api_tokeny SET access = 'drafts' WHERE nazev = 'S7520 drafts'" > /dev/null
boot_php_args '$db = $app->db(); $k = (int) $argv[1]; $f = json_decode((string) $db->value("SELECT pole FROM {kolekce} WHERE idk = ?", [$k]), true); $f[] = ["klic" => "foto", "popisek" => "Photo", "typ" => "obrazek"]; $db->update("kolekce", ["pole" => json_encode($f)], ["idk" => $k]);
  $c = fn (string $n, ?int $parent): int => (function () use ($db, $k, $n, $parent): int { $id = $db->insert("collection_categories", ["idk" => $k, "parent_id" => $parent, "visible" => 0]); $db->insert("collection_category_texts", ["idk" => $k, "category_id" => $id, "language" => "", "description" => "", "name" => $n, "slug" => strtolower(str_replace(" ", "-", $n))]); return $id; })();
  $c("S7520 child", $c("S7520 parent", null));' "$S7520_K" > /dev/null
S7520_F=$(s7520_request "fotka"); claude_session_new; s7520_limited() { mcp_call "$S7520_LIMITED" "$1" "$2" > "$WORK/response"; mcp_text; }
s7520_limited update_request "{\"id\":$S7520_F,\"status\":\"in_progress\",\"note\":\"I start.\"}"; s7520_limited upload_file "{\"filename\":\"s7520-schody.png\",\"data\":\"$PNG\"}"
S7520_PHOTO=$(sq "SELECT obr_poloha FROM ka_media ORDER BY ido DESC LIMIT 1"); s7520_limited save_collection_item "{\"collection\":\"s7520-sluzby\",\"name\":\"S7520 Schody\",\"values\":{\"cena\":\"990 Kč\",\"foto\":\"$S7520_PHOTO\"},\"visible\":false}"
s7520_limited update_request "{\"id\":$S7520_F,\"status\":\"done\",\"note\":\"Ready.\"}"; S7520_STAIRS=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE nazev = 'S7520 Schody'")
sq "UPDATE ka_kolekce_polozky SET zobrazit = 0 WHERE idp = $S7520_STAIRS; INSERT INTO ka_collection_item_categories (idp, category_id) SELECT $S7520_STAIRS, category_id FROM ka_collection_category_texts WHERE name = 'S7520 child'" > /dev/null
s7520_screen "$S7520_F"; expect "4.4.0 request: the row names the hidden category and its hidden parent, the photo waits; an administrator is sent to nobody else" \
  "$(grep -c 'S7520 parent, S7520 child' "$WORK/response")|$(sq "SELECT staged_at IS NOT NULL FROM ka_media WHERE obr_poloha = '$S7520_PHOTO'")|$(grep -c 'data-change-review' "$WORK/response" || true)" "1|1|0"
s7520_post publish "$S7520_F" "$JAR" -d "$(s7520_fields "$(s7520_items)")"
expect "4.4.0 request: the photo is released with its item, the request is done, and nobody has edited anything" \
  "$(sq "SELECT staged_at IS NOT NULL FROM ka_media WHERE obr_poloha = '$S7520_PHOTO'")|$(s7520_status)|$(sq "SELECT GROUP_CONCAT(c.visible) FROM ka_collection_categories c JOIN ka_collection_category_texts t ON t.category_id = c.id WHERE t.name LIKE 'S7520%'")|$(sq "UPDATE ka_media SET barva = '#a1b2c3' WHERE obr_poloha = '$S7520_PHOTO'"; s7520_screen "$S7520_F"; grep -c "$(s7520_say 'Somebody has edited it since.' | cut -d/ -f1)" "$WORK/response" || true)" "0|done|1,1|0" # the site finds the main colour of a picture by itself when it first shows it

# the closing sentence promises only what happens: a draft of another screen is published there
s7520_layout_again "jinde" "S7520 rate 870"; s7520_mcp save_component '{"name":"S7520 Crate"}'; S7520_CRATE=$(sq "SELECT idm FROM ka_komponenty WHERE nazev = 'S7520 Crate'")
s7520_mcp save_build "{\"component\":$S7520_CRATE,\"build\":{\"v\":1,\"deti\":[{\"typ\":\"sekce\",\"deti\":[{\"typ\":\"nadpis\",\"obsah\":{\"text\":\"Crated\"}}]}]}}"; s7520_state "$S7520_R3" "done"; s7520_screen "$S7520_R3"
expect "4.4.0 request: with a draft of another screen the request does not promise to end by itself, and names no reviewer to an administrator" \
  "$(response_has_text "$(s7520_say 'Publish the rest on its own screens, then confirm the request here.' | cut -d/ -f1)")$(response_has_text "$(s7520_say 'When every draft is published, the request is done by itself. If nothing more is needed, confirm it here.' | cut -d/ -f1)")|$(grep -c 'data-change-review' "$WORK/response" || true)" "10|0"

# the list asks the journal once for all silent requests
expect "4.4.0 request: when Claude took up several requests without a word" "$(claude_session_new; ids=; for n in 1 2 3; do id=$(s7520_request "tichý $n"); ids="$ids $id"; [ "$n" = 2 ] || s7520_mcp update_request "{\"id\":$id,\"status\":\"in_progress\"}"; done; sq "UPDATE ka_requests SET status = 'in_progress' WHERE title = 'S7520 tichý 2'" > /dev/null
  boot_php_args '$rows = array_map(fn (string $id): array => ["id" => (int) $id, "state" => "in_progress"], array_slice($argv, 1)); foreach (Kaleta\Admin\RequestState::of($app->db(), $rows) as $w) { echo $w["words"] === t("Waiting for Claude") ? "waits " : "started "; }' $ids)" "started waits started "

# a request without changes shows the conversation only; every fact of the old screen is there
s7520_screen "$S7520_W"; expect "4.4.0 request: without changes no list, no preview, no tabs" "$(grep -c 'data-changes\|<iframe\|role="tab"\|name="items' "$WORK/response" || true)" "0"
sq "UPDATE ka_requests SET about = 'page:$S7520_P', status = 'done', done_at = '$(site_time '-40 days')', created_at = '$(site_time '-41 days')' WHERE id = $S7520_W; DELETE FROM ka_agent_sessions WHERE connection LIKE 'S7520%'" > /dev/null; s7520_screen "$S7520_W"
expect "4.4.0 request: older than the record of changes – a sentence instead of a list; author, page, number, status and reply are there" \
  "$(grep -c 'data-changes-note' "$WORK/response")|$(grep -c '/s7520-cenik"' "$WORK/response")|$(grep -c "$(s7520_say 'Request #%d' "$S7520_W" | cut -d/ -f1)" "$WORK/response" | sed 's/^[1-9]$/yes/')|$(grep -c 'id="req-status"' "$WORK/response")|$(grep -c 'id="req-reply"' "$WORK/response")" "1|1|yes|1|1"

sq "DELETE FROM ka_requests WHERE title LIKE 'S7520%'; DELETE FROM ka_stranky WHERE seo_link LIKE 's7520%' OR titulek LIKE 'S7520%'; DELETE FROM ka_novinky WHERE titulek LIKE 'S7520%'; DELETE FROM ka_kolekce WHERE idk = $S7520_K; DELETE FROM ka_komponenty WHERE nazev IN ('S7520 Box', 'S7520 Crate');
  DELETE FROM ka_hours_exceptions WHERE note = 'S7520 holiday'; DELETE FROM ka_presmerovani WHERE z_adresy LIKE 's7520%'; DELETE FROM ka_api_tokeny WHERE nazev LIKE 'S7520%'; DELETE FROM ka_uzivatele WHERE user LIKE 's7520-%'" > /dev/null; claude_session_new; features --exact "$S7520_FEATURES"
