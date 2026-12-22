echo "== 4.2.0: undo takes back a news item the site announced meanwhile, and a restored one keeps its reads"
S7272_CAT=$(sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S7272', 's7272', ''); SELECT LAST_INSERT_ID();")
S7272_OLD=$(sq "SET sql_mode = ''; INSERT INTO ka_novinky (titulek, seo_link, tema, visible, datum, uvod, text) VALUES ('S7272 old', 's7272-old', $S7272_CAT, 0, '2020-01-01', '', ''); SELECT LAST_INSERT_ID();")
claude_session_new
mcp create_news '{"title":"S7272 new","category":"s7272","intro":"<p>x</p>","publish":true}' > "$WORK/response"; S7272_NEW=$(mcp_value id)
mcp update_news "{\"id\":$S7272_OLD,\"title\":\"S7272 old, renamed\",\"publish\":true}" > /dev/null
# the background job and visitors after the session: announced, links checked, read
sq "UPDATE ka_novinky SET oznameno = NOW(), odkazy_cas = NOW(), visit = 5 WHERE idc IN (${S7272_NEW:-0}, $S7272_OLD)"
claude_undo
expect "4.2.0: the announced new item is removed, the old one back to its title and draft, with its reads and stamp; no conflict" \
  "$(sq "SELECT COUNT(*) FROM ka_novinky WHERE idc = ${S7272_NEW:-0}")|$(sq "SELECT CONCAT(titulek, '/', visible, '/', visit, '/', oznameno IS NOT NULL) FROM ka_novinky WHERE idc = $S7272_OLD")|$(text_json conflicts)" \
  "0|S7272 old/0/5/1|[]"
sq "DELETE FROM ka_novinky WHERE tema = $S7272_CAT; DELETE FROM ka_kategorie WHERE idt = $S7272_CAT" > /dev/null
