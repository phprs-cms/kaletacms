echo "== 4.1.5: a collection item and a category with a new address – the old one redirects"
mcp create_collection '{"name":"Zbozi S6932","slug":"zbozi-s6932","item_pages":true,"fields":[{"label":"Place","type":"text"}]}' > /dev/null
S6932_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'zbozi-s6932'")
mcp save_collection_items '{"collection":"zbozi-s6932","items":[{"name":"A S6932","slug":"a1","visible":true},{"name":"B S6932","slug":"b1","visible":true},{"name":"C S6932","slug":"c1","visible":true},{"name":"D S6932","slug":"d1","visible":false}]}' > /dev/null
s6932_id() { sq "SELECT idp FROM ka_kolekce_polozky WHERE idk = $S6932_IDK AND nazev = '$1 S6932'"; }
# an item of another collection links to A, and a page has a link to its address
mcp create_collection '{"name":"Lide S6932","slug":"lide-s6932","item_pages":true,"fields":[{"label":"Thing","type":"text"}]}' > /dev/null
sq "UPDATE ka_kolekce SET pole = '[{\"klic\":\"thing\",\"popisek\":\"Thing\",\"typ\":\"polozka\",\"kolekce\":\"zbozi-s6932\"}]' WHERE seo_link = 'lide-s6932'" > /dev/null
mcp save_collection_items '{"collection":"lide-s6932","items":[{"name":"Eva S6932","slug":"eva","visible":true,"values":{"thing":"a1"}}]}' > /dev/null
mcp create_page '{"title":"Odkaz S6932","slug":"odkaz-s6932","content":"<p><a href=\"/zbozi-s6932/a1\">A</a></p>","visible":true}' > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=collections&action=item&id=$S6932_IDK&item=$(s6932_id A)"; TOKEN=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=collections&action=save_item" -d "_csrf=$TOKEN" -d "idk=$S6932_IDK" -d "idp=$(s6932_id A)" --data-urlencode "nazev=A S6932" -d seo_link=a2 -d zobrazit=1
expect "4.1.5: the item form" "$(rcode /zbozi-s6932/a1)|$(rcode /zbozi-s6932/a2)" "301 $B/zbozi-s6932/a2|200 "
expect "4.1.5: the link on a page and the field of another collection lead to the new address" "$(curl -s "$B/odkaz-s6932" | grep -c 'href="/zbozi-s6932/a2"')|$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(data, '\$.thing')) FROM ka_kolekce_polozky WHERE nazev = 'Eva S6932'")" "1|a2"
mcp save_collection_item "{\"collection\":\"zbozi-s6932\",\"id\":$(s6932_id B),\"slug\":\"b2\"}" > /dev/null
mcp save_collection_items "{\"collection\":\"zbozi-s6932\",\"items\":[{\"id\":$(s6932_id C),\"slug\":\"c2\"},{\"id\":$(s6932_id D),\"slug\":\"d2\"}]}" > /dev/null
expect "4.1.5: MCP, one item and many; a hidden item leaves no redirect" "$(rcode /zbozi-s6932/b1)|$(rcode /zbozi-s6932/c1)|$(rcode /zbozi-s6932/d1)" "301 $B/zbozi-s6932/b2|301 $B/zbozi-s6932/c2|404 "
mcp list_item_versions "{\"collection\":\"zbozi-s6932\",\"id\":$(s6932_id B)}" > "$WORK/response"; S6932_VERSION=$(mcp_value versions 0 id)
mcp restore_item_version "{\"collection\":\"zbozi-s6932\",\"id\":$(s6932_id B),\"version\":${S6932_VERSION:-0}}" > /dev/null
expect "4.1.5: an earlier version back with its address – the direction turns, no loop" "$(rcode /zbozi-s6932/b1)|$(rcode /zbozi-s6932/b2)" "200 |301 $B/zbozi-s6932/b1"
# a translation shares the address: only the language version that moved redirects, the links of the other one stay
S6932_LANGS=$(setting_stored additional_languages); setting additional_languages en; setting slugs_per_language 0
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, jazyk, zobrazit, poradi, datum) VALUES ($S6932_IDK, 'C en S6932', 'c2', '{}', 'en', 1, 1, '$(site_time)')" > /dev/null
mcp create_page '{"title":"Dva S6932","slug":"dva-s6932","content":"<p><a href=\"/zbozi-s6932/c2\">C</a> <a href=\"/en/zbozi-s6932/c2\">C en</a></p>","visible":true}' > /dev/null
mcp save_collection_item "{\"collection\":\"zbozi-s6932\",\"id\":$(s6932_id 'C en'),\"slug\":\"c3\"}" > /dev/null
expect "4.1.5: the English item moved – /en redirects, the Czech page and its link stay" \
  "$(rcode /en/zbozi-s6932/c2)|$(rcode /zbozi-s6932/c2)|$(sq "SELECT text LIKE '%\"/zbozi-s6932/c2\"%' AND text LIKE '%\"/en/zbozi-s6932/c3\"%' FROM ka_stranky WHERE seo_link = 'dva-s6932'")" "301 $B/en/zbozi-s6932/c3|200 |1"
mcp save_collection_item "{\"collection\":\"zbozi-s6932\",\"id\":$(s6932_id 'C en'),\"slug\":\"c2\"}" > /dev/null
mcp save_collection_item "{\"collection\":\"zbozi-s6932\",\"id\":$(s6932_id C),\"slug\":\"c4\"}" > /dev/null
expect "4.1.5: the Czech item moved – it redirects, the English page and its link stay" \
  "$(rcode /zbozi-s6932/c2)|$(rcode /en/zbozi-s6932/c2)|$(sq "SELECT text LIKE '%\"/en/zbozi-s6932/c2\"%' FROM ka_stranky WHERE seo_link = 'dva-s6932'")" "301 $B/zbozi-s6932/c4|200 |1"
setting additional_languages "$S6932_LANGS"; setting slugs_per_language 1
# a category with a subcategory, and a list that shows the category
mcp save_collection_category '{"collection":"zbozi-s6932","name":"Stoly S6932","slug":"stoly","visible":true}' > "$WORK/response"; S6932_CAT=$(sq "SELECT category_id FROM ka_collection_category_texts WHERE idk = $S6932_IDK AND slug = 'stoly'")
mcp save_collection_category "{\"collection\":\"zbozi-s6932\",\"name\":\"Male S6932\",\"slug\":\"male\",\"parent_id\":${S6932_CAT:-0},\"parent\":\"stoly\",\"visible\":true}" > /dev/null
mcp save_collection_item "{\"collection\":\"zbozi-s6932\",\"id\":$(s6932_id A),\"categories\":[\"stoly\"]}" > /dev/null
mcp create_page '{"title":"Stoly S6932","slug":"stoly-s6932","content":"<p>x</p>","visible":true}' > "$WORK/response"; S6932_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S6932_PAGE:-0},\"publish\":true,\"build\":{\"v\":1,\"children\":[{\"type\":\"collection_list\",\"content\":{\"collection\":\"zbozi-s6932\",\"category\":\"stoly\",\"count\":9},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"[{{nazev}}]\"}}]}]}}" > /dev/null
expect "4.1.5: before the change the category page, its subcategory and the list work" "$(rcode /zbozi-s6932/stoly)|$(rcode /zbozi-s6932/stoly/male)|$(curl -s "$B/stoly-s6932" | grep -c '\[A S6932\]')" "200 |200 |1"
mcp save_collection_category "{\"collection\":\"zbozi-s6932\",\"id\":${S6932_CAT:-0},\"slug\":\"desky\"}" > /dev/null
expect "4.1.5: the category moved – it and its subcategory redirect, the list still shows its items" "$(rcode /zbozi-s6932/stoly)|$(rcode /zbozi-s6932/stoly/male)|$(curl -s "$B/stoly-s6932" | grep -c '\[A S6932\]')" \
  "301 $B/zbozi-s6932/desky|301 $B/zbozi-s6932/desky/male|1"
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%s6932%'" > /dev/null
