echo "== 4.1.7: update_news keeps a version only when the title, the intro or the text changes"
sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S7104', 's7104', '')" > /dev/null
S7104_CAT=$(sq "SELECT idt FROM ka_kategorie WHERE seo_link = 's7104'")
sq "INSERT INTO ka_novinky (titulek, seo_link, uvod, text, tema, autor, datum, visible) VALUES ('News S7104', 'news-s7104', '', '<p>Old S7104</p>', $S7104_CAT, 1, NOW(), 0)" > /dev/null
S7104_ID=$(sq "SELECT idc FROM ka_novinky WHERE seo_link = 'news-s7104'")
s7104_versions() { sq "SELECT COUNT(*) FROM ka_novinky_revize WHERE idc = $S7104_ID"; }
mcp update_news "{\"id\":$S7104_ID,\"seo_description\":\"One\"}" > /dev/null; mcp update_news "{\"id\":$S7104_ID,\"seo_description\":\"Two\",\"title\":\"News S7104\"}" > /dev/null
expect "4.1.7: an SEO-only update is saved without a version" "$(sq "SELECT seo_popis FROM ka_novinky WHERE idc = $S7104_ID") $(s7104_versions)" "Two 0"
mcp update_news "{\"id\":$S7104_ID,\"content\":\"<p>New S7104</p>\"}" > /dev/null
expect "4.1.7: a changed text keeps the old one" "$(sq "SELECT COUNT(*) FROM ka_novinky_revize WHERE idc = $S7104_ID AND text LIKE '%Old S7104%'")" "1"
sq "DELETE FROM ka_novinky_revize WHERE idc = $S7104_ID; DELETE FROM ka_novinky WHERE idc = $S7104_ID; DELETE FROM ka_kategorie WHERE idt = $S7104_CAT" > /dev/null
