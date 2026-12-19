echo "== 4.1.5: undo names what a Claude session deleted for good: items of a collection, texts of a category, a file of Media"
T6903_COLLECTION=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('T6903', 't6903', '[]', 1); SELECT LAST_INSERT_ID();")
sq "SET sql_mode = ''; INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit) VALUES ($T6903_COLLECTION, 'One', 'one', '{}', 1), ($T6903_COLLECTION, 'Two', 'two', '{}', 1)"
claude_session_new; mcp delete_collection '{"collection":"t6903"}' > /dev/null; claude_undo
expect "4.1.5: undoing delete_collection brings the empty collection back and says its 2 items are gone" \
  "$(sq "SELECT COUNT(*) FROM ka_kolekce WHERE idk = $T6903_COLLECTION")|$(text_json restored)|$(text_json untracked | grep -c 'kolekce: 2 items, 0 categories')" "1|1|1"
claude_session_new; mcp delete_collection '{"collection":"t6903"}' > /dev/null; claude_undo
expect "4.1.5: an empty collection comes back whole, with nothing to report" "$(text_json restored)|$(text_json untracked)" "1|[]"
T6903_CATEGORY=$(sq "SET sql_mode = ''; INSERT INTO ka_collection_categories (idk, visible) VALUES ($T6903_COLLECTION, 1); SET @c = LAST_INSERT_ID(); INSERT INTO ka_collection_category_texts (category_id, idk, language, name, slug) VALUES (@c, $T6903_COLLECTION, '', 'T6903', 't6903'); SELECT @c;")
claude_session_new; mcp delete_collection_category "{\"collection\":\"t6903\",\"id\":$T6903_CATEGORY}" > /dev/null; claude_undo
expect "4.1.5: undoing delete_collection_category says its texts and links are gone" "$(text_json restored)|$(text_json untracked | grep -c 'collection_categories: the texts')" "1|1"

claude_session_new; mcp upload_file "{\"filename\":\"t6903.png\",\"data\":\"$PNG\"}" > /dev/null; T6903_MEDIA=$(sq "SELECT MAX(ido) FROM ka_media WHERE obr_poloha LIKE '%t6903%'"); T6903_ROW=$(sq "SELECT obr_poloha FROM ka_media WHERE ido = $T6903_MEDIA")
claude_session_new; mcp delete_media "{\"id\":$T6903_MEDIA}" > /dev/null
claude_undo
expect "4.1.5: undoing delete_media does not list a file that is no longer on the disk, and says so once" \
  "$T6903_MEDIA:${#T6903_ROW}|$(sq "SELECT COUNT(*) FROM ka_media WHERE ido = $T6903_MEDIA")|$(text_json restored)|$(text_json conflicts)|$(text_json untracked)" \
  "$T6903_MEDIA:${#T6903_ROW}|0|0|[]|[\"media: the file was removed from the disk (delete_media)\"]"
# a session recorded before 4.1.5 has no such note: the missing file is found when the session is undone
sq "INSERT INTO ka_agent_sessions (connection, started_at, last_at, calls) VALUES ('t6903', '2026-01-01', '2000-01-01', 1); SET @s = LAST_INSERT_ID();
  INSERT INTO ka_agent_journal (session_id, call_no, tool, tbl, row_key, before_row, after_row, created_at) SELECT @s, call_no, tool, tbl, row_key, before_row, after_row, created_at FROM ka_agent_journal WHERE tbl = 'media' AND tool = 'delete_media' AND before_row LIKE '%t6903%'"
claude_undo
expect "4.1.5: … also for a session recorded by an older version" "$(text_json restored)|$(text_json untracked)" "0|[\"media: the file was removed from the disk (delete_media)\"]"
sq "DELETE FROM ka_kolekce WHERE idk = $T6903_COLLECTION"; claude_session_new
