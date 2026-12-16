echo "== 4.0.13: latitude and longitude columns (CSV import) and meta (WordPress import) into one location field"
# CSV: a collection with an address and a location; Nitra and Sea already have a position, which a row with only a latitude
# or with no position (out of range) keeps
mcp create_collection '{"name":"Stores 6680","slug":"stores-6680","fields":[{"key":"address","label":"Address","type":"text"},{"key":"location","label":"Location","type":"location"}]}' > /dev/null
mcp save_collection_items '{"collection":"stores-6680","items":[{"name":"Nitra 6680","slug":"nitra-6680","values":{"location":"48.3, 18.08"}},{"name":"Sea 6680","slug":"sea-6680","values":{"location":"45, 15"}}]}' > /dev/null
S6680_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'stores-6680'")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=import&id=${S6680_IDK:-0}"
printf 'Name;Address;Latitude;Longitude\nTrenčín 6680;Hlavná 1;48,8945;18,0444\nNitra 6680;Štúrova 2;48.31;\nŽilina 6680;Mariánske 3;49.2232;18.7394\nSea 6680;Nowhere;95;18\n' > "$WORK/stores6680.csv"
S6680_PREVIEW=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=collections&action=import_upload" -F "_csrf=$(csrf)" -F "idk=${S6680_IDK:-0}" -F "soubor=@$WORK/stores6680.csv;type=text/csv")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$S6680_PREVIEW"
expect "4.0.13 CSV import preview: Latitude and Longitude pair with the halves of the location field, a row with only the latitude is listed, out of range is not a position" \
  "$(grep -o '<option value="[_a-z:]*" selected>' "$WORK/response" | tr -d '\n')|$(grep -c 'Only the latitude or only the longitude – the position was left as it is: Location' "$WORK/response" || true)|$(grep -c 'Not a position – the position was left as it is: Location' "$WORK/response" || true)|$(grep -c 'value="location:lat"' "$WORK/response")" \
  '<option value="_name" selected><option value="address" selected><option value="location:lat" selected><option value="location:lng" selected>|1|1|4'
S6680_IMPORT=$(grep -o 'name="import" value="[a-f0-9]*"' "$WORK/response" | head -1 | sed 's/.*value="//;s/"//' || true)
S6680_PROGRESS=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=collections&action=import_map" -d "_csrf=$(csrf)" -d "idk=${S6680_IDK:-0}" -d "import=$S6680_IMPORT" \
  -d 'mapovani[0]=_name' -d 'mapovani[1]=address' -d 'mapovani[2]=location:lat' -d 'mapovani[3]=location:lng' -d ulozit=1)
for i in $(seq 1 10); do
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$S6680_PROGRESS" -d "_csrf=$(csrf)" -d "import=$S6680_IMPORT"
  contains -q 'id="import-hotovo"' "$WORK/response" && break
done
expect "4.0.13 CSV import: both halves joined (a decimal comma read as a dot), a half and a value out of range leave the earlier position" \
  "$(sq "SELECT GROUP_CONCAT(CONCAT(seo_link, '=', JSON_UNQUOTE(JSON_EXTRACT(data, '$.location'))) ORDER BY seo_link SEPARATOR ' ') FROM ka_kolekce_polozky WHERE idk = ${S6680_IDK:-0}")" \
  "nitra-6680=48.3, 18.08 sea-6680=45, 15 trencin-6680=48.8945, 18.0444 zilina-6680=49.2232, 18.7394"

# WordPress: a custom post type with WP Store Locator meta, a plain "flat" number and one store with only a latitude
s6680_item() { # id, title, meta key=value…
  local id="$1" title="$2" meta=""; shift 2
  for kv in "$@"; do meta="$meta<wp:postmeta><wp:meta_key><![CDATA[${kv%%=*}]]></wp:meta_key><wp:meta_value><![CDATA[${kv#*=}]]></wp:meta_value></wp:postmeta>"; done
  printf '<item><title><![CDATA[%s]]></title><link>https://predajne6680.example/predajne-6680/p%s/</link><dc:creator><![CDATA[admin]]></dc:creator><content:encoded><![CDATA[]]></content:encoded><excerpt:encoded><![CDATA[]]></excerpt:encoded><wp:post_id>%s</wp:post_id><wp:post_date><![CDATA[2026-01-01 10:00:00]]></wp:post_date><wp:post_name><![CDATA[p%s]]></wp:post_name><wp:status><![CDATA[publish]]></wp:status><wp:post_type><![CDATA[predajna6680]]></wp:post_type><wp:post_password><![CDATA[]]></wp:post_password>%s</item>' "$title" "$id" "$id" "$id" "$meta"
}
{ printf '<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Predajne</title><link>https://predajne6680.example</link><language>cs</language><wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>https://predajne6680.example</wp:base_site_url><wp:base_blog_url>https://predajne6680.example</wp:base_blog_url>'
  s6680_item 1 'Bánovce 6680' 'wpsl_address=Nám. 1' 'wpsl_lat=48.7213456' 'wpsl_lng=18.2577123' 'flat=3'
  s6680_item 2 'Partizánske 6680' 'wpsl_address=Nám. 2' 'wpsl_lat=48,6290' 'wpsl_lng=18,3801' 'flat=4'
  s6680_item 3 'Prievidza 6680' 'wpsl_address=Nám. 3' 'wpsl_lat=48.77' 'wpsl_lng=' 'flat=5'
  printf '</channel></rss>'; } > "$WORK/predajne6680.xml"
mcp upload_file "{\"filename\":\"predajne6680.xml\",\"data\":\"$(base64 < "$WORK/predajne6680.xml" | tr -d '\n')\"}" > "$WORK/response"
S6680_FILE=$(mcp_value import_file)
mcp import_wordpress "{\"file\":\"$S6680_FILE\"}" > "$WORK/response"
S6680_WXR=$(mcp_value import)
for _ in 1 2 3; do [ "$(mcp_value phase)" = preview ] && break; mcp import_wordpress "{\"import\":\"$S6680_WXR\"}" > "$WORK/response"; done
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer&action=preview&file=$S6680_FILE"
expect "4.0.13 admin preview of the WordPress import: the latitude and the longitude are listed as one location field" \
  "$(grep -c 'wpsl_lat + wpsl_lng (' "$WORK/response" || true)|$(grep -o 'wpsl_lng (' "$WORK/response" | wc -l | tr -d ' ')" "1|1"
mcp import_wordpress "{\"import\":\"$S6680_WXR\",\"confirm\":true,\"images\":false}" > "$WORK/response"
for _ in 1 2 3 4 5; do [ "$(mcp_value phase)" = done ] && break; mcp import_wordpress "{\"import\":\"$S6680_WXR\"}" > "$WORK/response"; done
mcp_text
S6680_WIDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'predajne-6680'")
expect "4.0.13 WordPress import: wpsl_lat + wpsl_lng become one location field in the latitude's place, flat stays a number" \
  "$(sq "SELECT pole FROM ka_kolekce WHERE idk = ${S6680_WIDK:-0}" | php -r 'echo implode(",", array_map(fn (array $f): string => $f["klic"] . ":" . $f["typ"], json_decode(stream_get_contents(STDIN), true) ?: []));')" \
  "wpsl_address:text,location:poloha,flat:cislo"
expect "4.0.13 WordPress import: positions joined (seven decimals rounded to six, a decimal comma read), a store with only the latitude has none and the summary says so" \
  "$(sq "SELECT GROUP_CONCAT(CONCAT(seo_link, '=', JSON_UNQUOTE(JSON_EXTRACT(data, '$.location'))) ORDER BY seo_link SEPARATOR ' ') FROM ka_kolekce_polozky WHERE idk = ${S6680_WIDK:-0}")|$(grep -c '"what":"half_location","count":1' "$WORK/text" || true)" \
  "p1=48.721346, 18.257712 p2=48.629, 18.3801 p3=|1"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer&action=progress&file=$S6680_FILE"
expect "4.0.13 admin result of the WordPress import counts the store imported without a location" \
  "$(grep -c '<strong>1</strong><span>Collection items imported without a location' "$WORK/response" || true)" "1"

# a collection made before 4.0.13 has the latitude and the longitude as two number fields: a new store of the same export
# imported again keeps both numbers instead of losing them to a location field the collection does not have
sq "UPDATE ka_kolekce SET pole = '[{\"klic\":\"wpsl_address\",\"popisek\":\"Wpsl address\",\"typ\":\"text\"},{\"klic\":\"wpsl_lat\",\"popisek\":\"Wpsl lat\",\"typ\":\"cislo\"},{\"klic\":\"wpsl_lng\",\"popisek\":\"Wpsl lng\",\"typ\":\"cislo\"},{\"klic\":\"flat\",\"popisek\":\"Flat\",\"typ\":\"cislo\"}]' WHERE idk = ${S6680_WIDK:-0}" > /dev/null
{ printf '<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Predajne</title><link>https://predajne6680.example</link><language>cs</language><wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>https://predajne6680.example</wp:base_site_url><wp:base_blog_url>https://predajne6680.example</wp:base_blog_url>'
  s6680_item 1 'Bánovce 6680' 'wpsl_address=Nám. 1' 'wpsl_lat=48.7213456' 'wpsl_lng=18.2577123' 'flat=3'
  s6680_item 4 'Topoľčany 6680' 'wpsl_address=Nám. 4' 'wpsl_lat=48.5589' 'wpsl_lng=18.1769' 'flat=6'
  printf '</channel></rss>'; } > "$WORK/predajne6680b.xml"
mcp upload_file "{\"filename\":\"predajne6680b.xml\",\"data\":\"$(base64 < "$WORK/predajne6680b.xml" | tr -d '\n')\"}" > "$WORK/response"
S6680_FILE2=$(mcp_value import_file)
mcp import_wordpress "{\"file\":\"$S6680_FILE2\",\"confirm\":true,\"images\":false}" > "$WORK/response"
S6680_WXR2=$(mcp_value import)
for _ in 1 2 3 4 5; do [ "$(mcp_value phase)" = done ] && break; mcp import_wordpress "{\"import\":\"$S6680_WXR2\"}" > "$WORK/response"; done
expect "4.0.13 WordPress import again into a collection from before 4.0.13: the new store keeps its latitude and longitude as numbers, no new collection" \
  "$(sq "SELECT data FROM ka_kolekce_polozky WHERE idk = ${S6680_WIDK:-0} AND seo_link = 'p4'" | php -r '$d = json_decode(stream_get_contents(STDIN), true) ?: []; echo ($d["wpsl_lat"] ?? "-"), " ", ($d["wpsl_lng"] ?? "-"), " ", isset($d["location"]) ? "location" : "none";')|$(sq "SELECT COUNT(*) FROM ka_kolekce WHERE seo_link LIKE 'predajne-6680%'")" \
  "48.5589 18.1769 none|1"

sq "DELETE FROM ka_kolekce_polozky WHERE idk IN (${S6680_IDK:-0}, ${S6680_WIDK:-0}); DELETE FROM ka_kolekce WHERE idk IN (${S6680_IDK:-0}, ${S6680_WIDK:-0}); DELETE FROM ka_presmerovani WHERE na_adresu LIKE '%predajne-6680%'; DELETE FROM ka_import_mapa WHERE zdroj LIKE 'wp:predajne6680%'" > /dev/null
