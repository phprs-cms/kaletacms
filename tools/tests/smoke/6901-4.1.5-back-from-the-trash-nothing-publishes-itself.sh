echo "== 4.1.5: a scheduled page or collection item that went through the trash does not publish itself"
T6901_PAGE=$(sq "SET sql_mode = ''; INSERT INTO ka_stranky (titulek, seo_link, zobrazit, zverejnit_od) VALUES ('T6901', 't6901', 0, '2099-01-01 08:00:00'); SELECT LAST_INSERT_ID();")
T6901_COLLECTION=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('T6901', 't6901-items', '[]', 1); SELECT LAST_INSERT_ID();")
T6901_ITEM=$(sq "SET sql_mode = ''; INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, zverejnit_od) VALUES ($T6901_COLLECTION, 'T6901', 't6901', '{}', 0, '2099-01-01 08:00:00'); SELECT LAST_INSERT_ID();")
mcp trash_page "{\"id\":$T6901_PAGE}" > /dev/null; mcp delete_collection_item "{\"collection\":\"t6901-items\",\"id\":$T6901_ITEM}" > /dev/null
T6901_TRASHED=$(sq "SELECT COUNT(*) FROM ka_stranky WHERE ids = $T6901_PAGE AND smazano IS NOT NULL")$(sq "SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idp = $T6901_ITEM AND smazano IS NOT NULL")
# the time passes while they are in the trash
sq "UPDATE ka_stranky SET zverejnit_od = '2020-01-01 08:00:00' WHERE ids = $T6901_PAGE AND zverejnit_od IS NOT NULL; UPDATE ka_kolekce_polozky SET zverejnit_od = '2020-01-01 08:00:00' WHERE idp = $T6901_ITEM AND zverejnit_od IS NOT NULL"
mcp restore_from_trash "{\"type\":\"page\",\"id\":$T6901_PAGE}" > /dev/null; mcp restore_from_trash "{\"type\":\"collection_item\",\"id\":$T6901_ITEM}" > /dev/null
boot_php 'Kaleta\Core\Notifications::process($app);' > /dev/null
expect "4.1.5: both are back, hidden, without the old time to publish, and stay so after the background job" \
  "$T6901_TRASHED|$(sq "SELECT CONCAT(zobrazit, smazano IS NULL, zverejnit_od IS NULL) FROM ka_stranky WHERE ids = $T6901_PAGE")|$(sq "SELECT CONCAT(zobrazit, smazano IS NULL, zverejnit_od IS NULL) FROM ka_kolekce_polozky WHERE idp = $T6901_ITEM")" "11|011|011"
sq "DELETE FROM ka_stranky WHERE ids = $T6901_PAGE; DELETE FROM ka_kolekce_polozky WHERE idp = $T6901_ITEM; DELETE FROM ka_kolekce WHERE idk = $T6901_COLLECTION"; claude_session_new
