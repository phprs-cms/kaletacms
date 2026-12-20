echo "== 4.1.7: IndexNow and news switched on over MCP work like switched on in the admin"
S7105_KEY=$(setting_stored indexnow_key); S7105_ON=$(setting_stored indexnow); S7105_INDEXING=$(setting_stored indexing); S7105_EXT=$(setting_stored extensions)
sq "DELETE FROM ka_nastaveni WHERE promenna IN ('indexnow', 'indexnow_key'); REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('indexing', '1')" > /dev/null
mcp update_settings '{"settings":{"indexnow":"1"}}' > /dev/null
# the address of the test site is this computer: the key is made, nothing is sent
boot_php '(new Kaleta\Front\Seo($app))->indexNow("/s7105");'
S7105_NEW=$(setting_stored indexnow_key)
expect "4.1.7: the first announcement makes the missing key" "$(printf '%s' "$S7105_NEW" | grep -cE '^[a-f0-9]{32}$')" "1"
expect "4.1.7: the site serves the key file" "$(curl -s "$B/$S7105_NEW.txt")" "$S7105_NEW"
boot_php '(new Kaleta\Front\Seo($app))->indexNow("/s7105");'
expect "4.1.7: the next announcement keeps the key" "$(setting_stored indexnow_key)" "$S7105_NEW"
sq "DELETE FROM ka_nastaveni WHERE promenna IN ('indexnow', 'indexnow_key', 'indexing')" > /dev/null
[ -z "$S7105_ON" ] || sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('indexnow', '$S7105_ON')" > /dev/null
[ -z "$S7105_KEY" ] || sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('indexnow_key', '$S7105_KEY')" > /dev/null
[ -z "$S7105_INDEXING" ] || sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('indexing', '$S7105_INDEXING')" > /dev/null
sq "DROP TABLE IF EXISTS kategorie_7105; CREATE TABLE kategorie_7105 AS SELECT * FROM ka_kategorie; SET FOREIGN_KEY_CHECKS = 0; DELETE FROM ka_kategorie" > /dev/null
mcp update_settings '{"settings":{"extensions":["claude","novinky"]}}' > /dev/null
expect "4.1.7: news switched on gets its first category" "$(sq "SELECT COUNT(*) FROM ka_kategorie")" "1"
sq "SET FOREIGN_KEY_CHECKS = 0; DELETE FROM ka_kategorie; INSERT INTO ka_kategorie SELECT * FROM kategorie_7105; DROP TABLE kategorie_7105" > /dev/null
features --exact "$S7105_EXT"
