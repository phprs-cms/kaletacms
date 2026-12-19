echo "== 4.1.3: publish_build says when the page is still hidden; migration_report knows the description an item page prints"
T6852_TOKEN=$(api_token e 1 T6852 full)
T6852_BUILD='{"v":1,"children":[{"type":"section","children":[{"type":"heading","content":{"text":"T6852"}}]}]}'
mcp_to_response "$T6852_TOKEN" create_page '{"title":"T6852 page"}'; T6852_ID=$(mcp_value id)
t6852_answer() { mcp_text; printf "%s:%s:%s " "$(text_json status)" "$(text_json visible)" "$(text_json message | grep -c "still hidden" || true)"; }
mcp_to_response "$T6852_TOKEN" save_build "{\"id\":$T6852_ID,\"build\":$T6852_BUILD}"; T6852_R=$(t6852_answer)
mcp_to_response "$T6852_TOKEN" publish_build "{\"id\":$T6852_ID}"; T6852_R="$T6852_R|$(t6852_answer)"
mcp_to_response "$T6852_TOKEN" save_build "{\"id\":$T6852_ID,\"build\":$T6852_BUILD,\"publish\":true}"; T6852_R="$T6852_R|$(t6852_answer)"
echo "$T6852_R" | sed 's/draft[^:]*:/draft:/' > "$WORK/t6852"
expect "4.1.3: a hidden page published with publish_build or save_build says visible: false and that it is still hidden; a draft answer is as before" "$(cat "$WORK/t6852")|$(sq "SELECT zobrazit FROM ka_stranky WHERE ids = $T6852_ID")" "draft::0 |published:false:1 |published:false:1 |0"
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = $T6852_ID" > /dev/null
mcp_to_response "$T6852_TOKEN" publish_build "{\"id\":$T6852_ID}"
expect "4.1.3: a visible page is answered as before" "$(t6852_answer)" "published::0 "

T6852_COLLECTION=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('T6852', 't6852', '[{\"klic\":\"kod\",\"typ\":\"text\",\"popisek\":\"Code\"},{\"klic\":\"o\",\"typ\":\"html\",\"popisek\":\"About\"}]', 1); SELECT LAST_INSERT_ID();")
sq "SET sql_mode = ''; INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, popis) VALUES ($T6852_COLLECTION, 'Long', 'long', '{\"kod\":\"A\",\"o\":\"<p>An oak table for six.</p>\"}', 1, ''), ($T6852_COLLECTION, 'Short', 'short', '{\"kod\":\"A\",\"o\":\"<p></p>\"}', 1, ''), ($T6852_COLLECTION, 'Own', 'own', '{\"kod\":\"A\",\"o\":\"<p>Text</p>\"}', 1, 'Written')" > /dev/null
t6852_page() { curl -s "$B/t6852/$1" | grep -o '<meta name="description" content="[^"]*"' | head -1 | sed 's/.*content="//;s/"$//' || true; }
t6852_report() { boot_php '$r = new Kaleta\Core\MigrationReport($app, new Kaleta\Core\ImageDownloader("example.test")); echo $r->resolve("t6852/'"$1"'")["popis"];'; }
expect "4.1.3: the report reads the description the item page prints" "$(t6852_report long)/$(t6852_report short)/$(t6852_report own)|$(t6852_page long)/$(t6852_page short)/$(t6852_page own)" \
  "An oak table for six.//Written|An oak table for six.//Written"
sq "DELETE FROM ka_stranky WHERE ids = $T6852_ID; DELETE FROM ka_stavba_revize WHERE ids = $T6852_ID; DELETE FROM ka_kolekce_polozky WHERE idk = $T6852_COLLECTION; DELETE FROM ka_kolekce WHERE idk = $T6852_COLLECTION; DELETE FROM ka_api_tokeny WHERE nazev = 'T6852'" > /dev/null
rm -f "$WORK/t6852"
