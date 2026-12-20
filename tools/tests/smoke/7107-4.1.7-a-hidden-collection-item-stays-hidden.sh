echo "== 4.1.7: an item published early and then hidden over MCP does not come back on its old date"
sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, stavba) VALUES ('S7107', 's7107', '[]', NULL)" > /dev/null
S7107_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 's7107'"); S7107_DAY="$(($(date +%Y) + 1))-06-01 10:00"
s7107_row() { sq "SELECT CONCAT(zobrazit, ' ', IFNULL(LEFT(zverejnit_od, 16), '-')) FROM ka_kolekce_polozky WHERE idk = $S7107_IDK AND seo_link = '$1'"; }
mcp save_collection_item "{\"collection\":\"s7107\",\"name\":\"One\",\"slug\":\"one\",\"publish_at\":\"$S7107_DAY\"}" > "$WORK/response"; S7107_ID=$(mcp_value id)
mcp save_collection_item "{\"collection\":\"s7107\",\"id\":$S7107_ID,\"name\":\"One\",\"visible\":false}" > /dev/null
expect "4.1.7: a hidden scheduled item keeps its date" "$(s7107_row one)" "0 $S7107_DAY"
mcp save_collection_item "{\"collection\":\"s7107\",\"id\":$S7107_ID,\"name\":\"One\",\"visible\":true}" > /dev/null
mcp save_collection_item "{\"collection\":\"s7107\",\"id\":$S7107_ID,\"name\":\"One\",\"visible\":false}" > /dev/null
expect "4.1.7: save_collection_item: published early and hidden – no date is left" "$(s7107_row one)" "0 -"
mcp save_collection_item "{\"collection\":\"s7107\",\"name\":\"Two\",\"slug\":\"two\",\"publish_at\":\"$S7107_DAY\"}" > /dev/null
mcp save_collection_items '{"collection":"s7107","items":[{"slug":"two","visible":false}]}' > /dev/null
expect "4.1.7: save_collection_items: a hidden scheduled item keeps its date" "$(s7107_row two)" "0 $S7107_DAY"
mcp save_collection_items '{"collection":"s7107","items":[{"slug":"two","visible":true}]}' > /dev/null
mcp save_collection_items '{"collection":"s7107","items":[{"slug":"two","visible":false}]}' > /dev/null
expect "4.1.7: save_collection_items: published early and hidden – no date is left" "$(s7107_row two)" "0 -"
sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S7107_IDK; DELETE FROM ka_kolekce WHERE idk = $S7107_IDK" > /dev/null
