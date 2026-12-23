echo "== 4.1.5: undoing a Claude session never overwrites a row that took an address meanwhile, and never ends in an error"
T6900_CATEGORY=$(sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('T6900 events', 't6900-events', ''); SELECT LAST_INSERT_ID();")
claude_session_new; mcp delete_category "{\"id\":$T6900_CATEGORY}" > /dev/null
T6900_NEWER=$(sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('T6900 fairs', 't6900-events', 'By a person'); SELECT LAST_INSERT_ID();")
claude_undo
expect "4.1.5: a category a person created at the address of a deleted one stays as it is; the old one is a conflict with its reason" \
  "$(sq "SELECT GROUP_CONCAT(idt, '/', nazev, '/', popis) FROM ka_kategorie WHERE seo_link = 't6900-events'")|$(text_json restored)|$(text_json conflicts.0.key.idt)|$(text_json conflicts.0.reason | grep -c 'another row')" \
  "$T6900_NEWER/T6900 fairs/By a person|0|$T6900_CATEGORY|1"

# a page renamed by Claude, its old address taken by a person: the rest of the session is still undone – also with force
t6900_page() { sq "SET sql_mode = ''; INSERT INTO ka_stranky (titulek, seo_link, zobrazit) VALUES ('$1', '$1', 0); SELECT LAST_INSERT_ID();"; }
t6900_pages() { sq "SELECT GROUP_CONCAT(titulek, '=', seo_link ORDER BY ids SEPARATOR ' ') FROM ka_stranky WHERE titulek LIKE 't6900-%'"; }
for T6900_FORCE in '' ',"force":true'; do
  T6900_A=$(t6900_page t6900-a); T6900_O=$(t6900_page t6900-other)
  claude_session_new
  mcp update_page "{\"id\":$T6900_O,\"slug\":\"t6900-moved\"}" > /dev/null; mcp update_page "{\"id\":$T6900_A,\"slug\":\"t6900-b\"}" > /dev/null
  sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%t6900-%'"; T6900_P=$(t6900_page t6900-person); sq "UPDATE ka_stranky SET seo_link = 't6900-a' WHERE ids = $T6900_P"
  claude_undo "$T6900_FORCE"
  expect "4.1.5: undo${T6900_FORCE:+ with force} leaves the renamed page whose address is taken and puts the other one back" \
    "$(t6900_pages)|$(grep -c "\"key\":{\"ids\":$T6900_A}" "$WORK/text")|$(text_json undone)" "t6900-a=t6900-b t6900-other=t6900-other t6900-person=t6900-a|1|true"
  sq "DELETE FROM ka_stranky WHERE titulek LIKE 't6900-%'; DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%t6900-%'"
done

# two pages of one session: the second got the address the first had; both go back, whichever is written first
T6900_A=$(t6900_page t6900-a); T6900_O=$(t6900_page t6900-other)
claude_session_new
t6900_db() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $db = Kaleta\Core\App::boot()->db(); $db->journal = Kaleta\Core\AgentJournal::start($db, "t6900", "ext_test_write"); '"$1" -- "${@:2}"); }
t6900_db 'foreach ([[1, "t6900-b"], [2, "t6900-a"], [1, "t6900-c"]] as [$n, $slug]) { $db->update("stranky", ["seo_link" => $slug], ["ids" => (int) $argv[$n]]); }' "$T6900_A" "$T6900_O"
claude_undo
expect "4.1.5: a chain of addresses inside one session is put back whole" "$(t6900_pages)|$(text_json restored)|$(text_json conflicts)" "t6900-a=t6900-a t6900-other=t6900-other|2|[]"
claude_session_new
t6900_db 'foreach ([[1, "t6900-b"], [2, "t6900-c"], [1, "t6900-other"]] as [$n, $slug]) { $db->update("stranky", ["seo_link" => $slug], ["ids" => (int) $argv[$n]]); }' "$T6900_A" "$T6900_O"
claude_undo
expect "4.1.5: … in the other order too" "$(t6900_pages)|$(text_json restored)|$(text_json conflicts)" "t6900-a=t6900-a t6900-other=t6900-other|2|[]"
sq "DELETE FROM ka_stranky WHERE titulek LIKE 't6900-%'"

# a category Claude created that a person has filled since: it stays with the news item
claude_session_new; mcp create_category '{"name":"T6900 new"}' > /dev/null; T6900_NEW=$(sq "SELECT idt FROM ka_kategorie WHERE nazev = 'T6900 new'")
sq "SET sql_mode = ''; INSERT INTO ka_novinky (titulek, seo_link, tema, visible, datum) VALUES ('T6900 news', 't6900-news', $T6900_NEW, 0, '2020-01-01')"
claude_undo
expect "4.1.5: a category Claude created stays when it holds a news item of a person, and the answer says so" \
  "$(sq "SELECT COUNT(*) FROM ka_kategorie WHERE idt = $T6900_NEW")|$(text_json removed)|$(text_json conflicts.0.table)|$(text_json conflicts.0.reason | grep -c 'other content')" "1|0|kategorie|1"

# the administration shows the same answer: what was not put back, apart from later changes
claude_session_new; mcp delete_category "{\"id\":$T6900_NEWER}" > /dev/null
sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('T6900 third', 't6900-events', '')"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=changelog&action=sessions"
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=changelog&action=undo" -d "_csrf=$(csrf)" -d "id=$(sq "SELECT MAX(id) FROM ka_agent_sessions")"
expect "4.1.5: Claude sessions in the administration names the row that could not be put back, not a later change" \
  "$(grep -A1 'data-undo="blocked"' "$WORK/response" | grep -c 'Kategorie .*T6900 fairs')|$(grep -c 'data-undo="blocked"' "$WORK/response")|$(grep -c 'data-undo="changed"' "$WORK/response")" "1|1|0"
sq "DELETE FROM ka_novinky WHERE seo_link = 't6900-news'; DELETE FROM ka_kategorie WHERE nazev LIKE 'T6900 %'"; claude_session_new
