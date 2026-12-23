echo "== 4.3.2: a page or a site part only opened in the builder has no unpublished changes; everything somebody worked on still has"
S7380_FEATURES=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); S7380_LANGS=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'")
features +jazyky; sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'en')" > /dev/null
S7380_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages"; S7380_CSRF=$(csrf)
s7380_get() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php$1"; }
s7380_post() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?$1" -d "_csrf=$S7380_CSRF" "${@:2}"; }
# s7380_draft <id> <from> <to>: the draft with one word changed, as the builder sends it (the client doubles backslashes)
s7380_draft() { sq "SELECT REPLACE(stavba_koncept, '$2', '$3') FROM ka_stranky WHERE ids = $1" | sed 's/\\\\/\\/g'; }
# s7380_counts: "pages parts" as the dashboard, the console's heartbeat (PendingReview::counts) and the monthly report count them – one pair when they agree
s7380_counts() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $c = Kaleta\Core\PendingReview::counts($app);
  $r = (new ReflectionMethod(Kaleta\Core\MonthlyReport::class, "open"))->invoke(null, $app, null); $a = $c["page_drafts"] . " " . $c["part_drafts"]; $b = ($r["page_drafts"] ?? 0) . " " . ($r["part_drafts"] ?? 0); echo $a === $b ? $a : "dashboard $a, report $b";'); }
# s7380_delta: the difference from the start of the section
s7380_delta() { local now; now=$(s7380_counts); echo "$((${now% *} - ${S7380_BASE% *})) $((${now#* } - ${S7380_BASE#* }))"; }
# s7380_page <id>: where the page shows as unpublished – the count, the tab, the label in the list, the note in its form, My work, the dashboard's list of edited content
s7380_page() { local out row; row="action=edit&amp;id=$1\""; out=$(s7380_delta)
  s7380_get "?module=pages&status=draft"; out="$out$(grep -q "$row" "$WORK/response" && echo ' tab')"
  s7380_get "?module=pages"; out="$out$(grep "$row" "$WORK/response" | grep -q 'The builder has changes\|V builderu jsou změny' && echo ' label')"
  s7380_get "?module=pages&action=edit&id=$1"; out="$out$(grep -q 'hlaska hlaska-varovani">.*\(You are building\|Stránku stavíte\|skládáte\|builder\)' "$WORK/response" && echo ' form')"
  out="$out$(mcp my_work '{}' | grep -oE "[^{]*id[^{]{0,8}:$1,[^}]*" | grep -q 'draft' && echo ' mywork')"
  # the dashboard lists the three things edited last: this one is put before the others, which were saved in the same second
  sq "UPDATE ka_stranky SET zmeneno = zmeneno - INTERVAL 1 HOUR WHERE ids <> $1 AND (seo_link LIKE 's7380-%' OR titulek LIKE 'S7380 %')" > /dev/null
  s7380_get ""; out="$out$(grep -A1 "id=$1\"" "$WORK/response" | grep -q "$S7380_CHANGES" && echo ' edited')"
  echo "$out"; }
S7380_CHANGES=$(php -r '$d = require $argv[1]; echo $d["unpublished changes"] ?? "unpublished changes";' -- "$ROOT/system/jazyky/admin-cs.php")
s7380_new() { mcp create_page "{\"title\":\"$1\",\"slug\":\"$2\",\"content\":\"<h2>Ceník &amp; služby</h2><p>Text \\\"S7380\\\" 'x'.</p><ul><li>a</li></ul>\",\"visible\":true${3:-}}" > /dev/null
  sq "UPDATE ka_stranky SET owner_id = $S7380_ADMIN WHERE seo_link = '$2'; SELECT ids FROM ka_stranky WHERE seo_link = '$2'"; }
S7380_BASE=$(s7380_counts)
S7380_P=$(s7380_new "Praha & \\\"okolí\\\" <7380>" s7380-a)
s7380_get "?module=pages&action=builder&id=$S7380_P"
expect "4.3.2: opening the builder writes the starting draft as before" "$(sq "SELECT stavba IS NULL AND stavba_koncept LIKE '%S7380%' FROM ka_stranky WHERE ids = $S7380_P")" 1
expect "4.3.2: opened and left – no unpublished changes anywhere" "$(s7380_page "$S7380_P")" "0 0"
expect "4.3.2: list_pending_review does not name it" "$(mcp list_pending_review '{}' | grep -c 'okolí')" 0
S7380_DRAFT=$(sq "SELECT SHA2(stavba_koncept, 256) FROM ka_stranky WHERE ids = $S7380_P"); s7380_get "?module=pages&action=builder&id=$S7380_P"
expect "4.3.2: the builder opens the same draft again and Claude reads it" "$(sq "SELECT SHA2(stavba_koncept, 256) = '$S7380_DRAFT' FROM ka_stranky WHERE ids = $S7380_P") $(mcp get_build "{\"id\":$S7380_P}" | grep -c 'S7380')" "1 1"
mcp update_page "{\"id\":$S7380_P,\"title\":\"Brno 7380\",\"content\":\"<p>New text</p>\"}" > /dev/null
expect "4.3.2: a new title and text do not make the untouched draft somebody's work" "$(s7380_page "$S7380_P")" "0 0"
s7380_get "?module=pages&action=builder&id=$S7380_P"
s7380_post "module=pages&action=build_save&id=$S7380_P" --data-urlencode "stavba=$(s7380_draft "$S7380_P" "New text" "Newer text")"
expect "4.3.2: one word changed – unpublished changes everywhere" "$(s7380_page "$S7380_P")" "1 0 tab label form mywork edited"
s7380_post "module=pages&action=build_save&id=$S7380_P" --data-urlencode "stavba=$(s7380_draft "$S7380_P" "Newer text" "New text")"
expect "4.3.2: a draft somebody saved counts even when it says the same as the text" "$(s7380_delta)" "1 0"
s7380_post "module=pages&action=build_publish&id=$S7380_P"
expect "4.3.2: it is published as before" "$(sq "SELECT stavba IS NOT NULL AND stavba_koncept IS NULL FROM ka_stranky WHERE ids = $S7380_P") $(s7380_delta)" "1 0 0"
# returned to the text and only looked at again
s7380_post "module=pages&action=build_text" -d "ids=$S7380_P"; s7380_get "?module=pages&action=builder&id=$S7380_P"
expect "4.3.2: after a return to the text, opening the builder is still nothing" "$(s7380_delta)" "0 0"
# what somebody made without opening the builder by hand
s7380_post "module=pages&action=save" -d ids=0 -d "titulek=S7380 layout" -d start=layout -d sablona=sluzby -d zobrazit=1 -d v_menu=0 -d text=; S7380_L=$(sq "SELECT MAX(ids) FROM ka_stranky WHERE titulek = 'S7380 layout'")
s7380_get "?module=pages&action=builder&id=$S7380_L"
expect "4.3.2: a new page from a layout counts" "$(s7380_delta)" "1 0"
s7380_post "module=pages&action=save" -d ids=0 -d "titulek=S7380 empty" -d start=builder -d zobrazit=1 -d v_menu=0 -d text=
expect "4.3.2: a new page started in the builder counts" "$(s7380_delta)" "2 0"
S7380_C=$(s7380_new "S7380 claude" s7380-c); mcp save_build "{\"id\":$S7380_C,\"build\":$(mcp get_build "{\"id\":$S7380_C}" | php -r '$r = json_decode(stream_get_contents(STDIN), true); $d = json_decode($r["result"]["content"][0]["text"], true); echo json_encode($d["build"] ?? ["v" => 1, "children" => [["type" => "text", "content" => ["html" => "<p>S7380</p>"]]]]);')}" > /dev/null
expect "4.3.2: a draft Claude saved counts" "$(s7380_delta)" "3 0"
# the copy for a translation of a page somebody only opened, and a language version only opened
S7380_O=$(s7380_new "S7380 original" s7380-o); s7380_get "?module=pages&action=builder&id=$S7380_O"
expect "4.3.2: the original of the translation is only opened" "$(s7380_delta)" "3 0"
mcp create_page "{\"title\":\"S7380 copy\",\"slug\":\"s7380-copy\",\"language\":\"en\",\"translation_of\":$S7380_O,\"copy_build\":true}" > /dev/null
expect "4.3.2: a translation started as a copy counts" "$(sq "SELECT COUNT(*) FROM ka_stranky WHERE seo_link = 's7380-copy' AND stavba_koncept IS NOT NULL") $(s7380_delta)" "1 4 0"
S7380_E=$(s7380_new "S7380 english" s7380-e ',"language":"en"'); s7380_get "?module=pages&action=builder&id=$S7380_E"
expect "4.3.2: a page of a language version only opened" "$(sq "SELECT jazyk FROM ka_stranky WHERE ids = $S7380_E")$(s7380_page "$S7380_E")" "en4 0"
s7380_post "module=pages&action=build_save&id=$S7380_E" --data-urlencode "stavba=$(s7380_draft "$S7380_E" "S7380" "S7380b")"
expect "4.3.2: … and with one word changed" "$(s7380_page "$S7380_E")" "5 0 tab label form mywork edited"
sq "DELETE FROM ka_stranky WHERE seo_link LIKE 's7380-%' OR titulek LIKE 'S7380 %'" > /dev/null
expect "4.3.2: nothing of this section is left" "$(s7380_delta)" "0 0"

# site parts – the ones the site has are put aside
sq "DROP TABLE IF EXISTS s7380_parts; CREATE TABLE s7380_parts AS SELECT * FROM ka_casti; DELETE FROM ka_casti; DROP TABLE IF EXISTS s7380_history; CREATE TABLE s7380_history AS SELECT * FROM ka_stavba_revize WHERE ids IS NULL" > /dev/null
S7380_BASE=$(s7380_counts)
# s7380_part <type> <language>: the count, the label in the list of parts and list_site_parts (unsaved_changes)
s7380_part() { local out; out=$(s7380_delta); s7380_get "?module=parts"
  out="$out$(grep -c "stitek-koncept\">$S7380_CHANGES" "$WORK/response" | sed 's/^/ list:/')"
  echo "$out mcp:$(mcp list_site_parts '{}' | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo count(array_filter(json_decode($r["result"]["content"][0]["text"], true), fn ($p) => !empty($p["unsaved_changes"])));')"; }
s7380_word() { s7380_post "module=parts&action=build_save&type=$1&language=$2" --data-urlencode "stavba=$(sq "SELECT REPLACE(stavba_koncept, '\"zaklad\":{\"odsazeni_y\":\"$3\"', '\"zaklad\":{\"odsazeni_y\":\"$4\"') FROM ka_casti WHERE typ = '$1' AND jazyk = '$2'")"; }
s7380_get "?module=parts&action=builder&type=paticka&language=en" # before the default language has one
for t in hlavicka paticka vypis nenalezeno; do for l in "" en; do s7380_get "?module=parts&action=builder&type=$t&language=$l"; done; done
expect "4.3.2: every part opened in both languages and left – nothing waits" "$(sq "SELECT COUNT(*) FROM ka_casti WHERE stavba_koncept IS NOT NULL") $(s7380_part)" "8 0 0 list:0 mcp:0"
expect "4.3.2: … nor does list_pending_review name them" "$(mcp list_pending_review '{}' | grep -c part_drafts)" 0
# the article wrapper: its template says the same as the default design, so it always counts – also one applied before 4.3.2 or imported, without a history
s7380_post "module=parts&action=apply_template&type=novinka&language=" -d sablona=s-vyzvou; sq "DELETE FROM ka_stavba_revize WHERE cast LIKE 'draft%novinka:%'" > /dev/null
expect "4.3.2: the template of the article wrapper counts without a history too" "$(s7380_part)" "0 1 list:1 mcp:1"
sq "DELETE FROM ka_casti WHERE typ = 'novinka'" > /dev/null
# a published default part without a version in the history: its English copy stays untouched when the default one gets a draft
sq "UPDATE ka_casti SET stavba = stavba_koncept, stavba_koncept = NULL WHERE typ = 'vypis' AND jazyk = ''; UPDATE ka_casti e JOIN ka_casti d ON d.typ = e.typ AND d.jazyk = '' SET e.stavba_koncept = d.stavba WHERE e.typ = 'vypis' AND e.jazyk = 'en'; UPDATE ka_casti SET stavba_koncept = REPLACE(stavba, '\"bez_zahlavi\":false', '\"bez_zahlavi\":true') WHERE typ = 'vypis' AND jazyk = ''" > /dev/null
expect "4.3.2: only the changed default part waits, not its untouched copy" "$(s7380_part)" "0 1 list:1 mcp:1"
sq "DELETE FROM ka_casti WHERE typ = 'vypis'" > /dev/null
s7380_word hlavicka en s m
expect "4.3.2: one change in the English header – one part waits" "$(s7380_part)" "0 1 list:1 mcp:1"
s7380_word hlavicka "" s l
expect "4.3.2: a change in the default header too – the two" "$(s7380_part)" "0 2 list:2 mcp:2"
s7380_word paticka "" xl l; s7380_word paticka "" l m
expect "4.3.2: the English footer stays untouched when the default one changes" "$(s7380_part)" "0 3 list:3 mcp:3"
s7380_post "module=parts&action=build_publish&type=paticka&language="
expect "4.3.2: the published part waits no more" "$(s7380_part)" "0 2 list:2 mcp:2"
s7380_post "module=parts&action=template&type=hlavicka&language="; s7380_get "?module=parts&action=builder&type=hlavicka&language="
expect "4.3.2: reverted to the default design and only opened again" "$(s7380_part)" "0 1 list:1 mcp:1"
# templates that are the default design: somebody chose them
s7380_post "module=parts&action=apply_template&type=nenalezeno&language=" -d sablona=jednoducha
expect "4.3.2: a template applied in the administration counts, even one equal to the default design" "$(s7380_part)" "0 2 list:2 mcp:2"
mcp apply_part_template '{"part":"news_list","template":"jednoduchy"}' > /dev/null
expect "4.3.2: a template applied by Claude counts too" "$(s7380_part)" "0 3 list:3 mcp:3"
s7380_post "module=parts&action=save_variant&type=paticka&language=" -d "nazev=S7380 variant"
expect "4.3.2: a new variant counts" "$(sq "SELECT COUNT(*) FROM ka_casti WHERE varianta <> ''") $(s7380_delta)" "1 0 4"
sq "DELETE FROM ka_casti; INSERT INTO ka_casti SELECT * FROM s7380_parts; DELETE FROM ka_stavba_revize WHERE ids IS NULL; INSERT INTO ka_stavba_revize SELECT * FROM s7380_history; DROP TABLE s7380_parts; DROP TABLE s7380_history; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '$S7380_LANGS')" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html; features --exact "$S7380_FEATURES"
