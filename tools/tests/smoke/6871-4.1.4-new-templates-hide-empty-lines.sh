echo "== 4.1.4: items of ready-made collections – no label over an empty field, computed values show"
mcp create_collection '{"name":"Events 6871","preset":"events"}' > /dev/null
mcp create_collection '{"name":"Docs 6871","preset":"documents"}' > /dev/null
mcp create_collection '{"name":"Board 6871","preset":"notices"}' > /dev/null
mcp create_collection '{"name":"Branches 6871","preset":"branches"}' > /dev/null
t6871_item() { # collection, item, data
  sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, popis, datum) SELECT idk, '$2', '$2', '$3', 1, '', '$(site_time)' FROM ka_kolekce WHERE seo_link = '$1'" > /dev/null; }
t6871_item events-6871 talk '{"start":"2099-05-01 10:00"}'
t6871_item events-6871 past '{"start":"2001-05-01 10:00"}'
t6871_item board-6871 decree '{"posted":"2026-01-02","taken_down":"2026-01-20"}'
t6871_item branches-6871 brno '{"phone":"600 100 200"}'
t6871_item docs-6871 price '{}'
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE seo_link LIKE '%-6871'" > /dev/null; rm -f "$WORK"/web/storage/cache/*.html
t6871_has() { curl -s "$B/$1" > "$WORK/t6871"; grep -c "$2" "$WORK/t6871" | sed 's/^[1-9].*/yes/;s/^0$/no/' || true; }
expect "4.1.4: {{when}}, {{event_status}} and {{notice_status}} show on the item page and {{when}} on the card" \
  "$(t6871_has events-6871/talk '2099')|$(t6871_has events-6871/past '2001')|$(t6871_has board-6871/decree '<strong>[^<]*2026')|$(t6871_has events-6871 '2099')" "yes|yes|yes|yes"
L6871=$(sq "SELECT GROUP_CONCAT(JSON_UNQUOTE(JSON_EXTRACT(pole, '\$[0].popisek')), '/', JSON_UNQUOTE(JSON_EXTRACT(pole, '\$[2].popisek'))) FROM ka_kolekce WHERE seo_link = 'branches-6871'")
expect "4.1.4: the filled phone keeps its label, the empty address has none" "$(t6871_has branches-6871/brno "<strong>${L6871#*/}:</strong> <a href=\"tel:600[0-9]*\">600")|$(t6871_has branches-6871/brno "<strong>${L6871%/*}:</strong>")" "yes|no"
expect "4.1.4: a document without a version and an issue date prints no line of labels" "$(t6871_has docs-6871/price ':</strong>')" "no"
sq "DELETE p FROM ka_kolekce_polozky p JOIN ka_kolekce k ON k.idk = p.idk WHERE k.seo_link LIKE '%-6871'; DELETE FROM ka_kolekce WHERE seo_link LIKE '%-6871'; DELETE FROM ka_stranky WHERE seo_link LIKE '%-6871%'" > /dev/null
rm -f "$WORK/t6871" "$WORK"/web/storage/cache/*.html
