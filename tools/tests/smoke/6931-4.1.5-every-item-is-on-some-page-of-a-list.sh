echo "== 4.1.5: every item of a paged collection list is on exactly one page"
mcp create_collection '{"name":"Prace S6931","slug":"prace-s6931","item_pages":true,"fields":[{"label":"Place","type":"text"}]}' > /dev/null
mcp save_collection_items "$(php -r '$i = []; for ($n = 1; $n <= 45; $n++) { $i[] = ["name" => "Skladnik S6931", "slug" => "misto-$n", "visible" => true, "values" => ["place" => "Zlin"]]; } echo json_encode(["collection" => "prace-s6931", "items" => $i]);')" > /dev/null
# how many different items the pages reach, by the sort and the page size – and whether equal rows keep one order over all pages
# (the order the database happens to take for equal rows depends on the state of the table, so a loss alone does not always show)
S6931_REACHED=$(app_php '$db = $app->db(); $idk = (int) $db->value("SELECT idk FROM {kolekce} WHERE seo_link = ?", ["prace-s6931"]);
  foreach (["poradi", "nazev", "pole", "pole_sestupne", "nejnovejsi"] as $sort) { foreach ([3, 10, 12] as $size) { $ids = []; for ($p = 1; $p <= ceil(45 / $size); $p++) {
    foreach (Kaleta\Builder\Collections::items($db, $idk, "", $size, $sort, null, $p, "place")[0] as $r) { $ids[$r["idp"]] = (int) $r["idp"]; } } $ids = array_values($ids); $sorted = $ids; $sort === "nejnovejsi" ? rsort($sorted) : sort($sorted); echo count($ids), $ids === $sorted ? " " : "x "; } }')
expect "4.1.5: 45 items of one name – every sort and page size reaches all of them" "$S6931_REACHED" "$(php -r 'echo str_repeat("45 ", 15);')"
echo "== 4.1.5: 'Leave out the item being shown' with paging skips nobody and has no empty page"
mcp create_collection '{"name":"Ref S6931","slug":"ref-s6931","item_pages":true,"fields":[{"label":"Place","type":"text"}]}' > /dev/null
mcp save_collection_items "$(php -r '$i = []; for ($n = 1; $n <= 10; $n++) { $i[] = ["name" => sprintf("Item%02d", $n), "slug" => "item-$n", "visible" => true, "order" => $n]; } echo json_encode(["collection" => "ref-s6931", "items" => $i]);')" > /dev/null
mcp save_build '{"collection":"ref-s6931","publish":true,"build":{"v":1,"children":[{"id":"rel6931","type":"collection_list","content":{"collection":"ref-s6931","count":3,"pagination":true,"exclude_current":true},"children":[{"type":"heading","content":{"text":"[{{nazev}}]"}}]}]}}' > "$WORK/response"
s6931_page() { curl -s "$B/ref-s6931/$1?s-rel6931=$2" > "$WORK/s6931.html"; grep -oE '\[Item[0-9]+\]' "$WORK/s6931.html" | tr -d '[]\n' || true; }
expect "4.1.5: on the page of the tenth item – three pages of three" "$(s6931_page item-10 1)|$(s6931_page item-10 2)|$(s6931_page item-10 3)|$(grep -c 's-rel6931=4' "$WORK/s6931.html" || true)" "Item01Item02Item03|Item04Item05Item06|Item07Item08Item09|0"
expect "4.1.5: … and on the page of the second one" "$(s6931_page item-2 1)|$(s6931_page item-2 2)|$(s6931_page item-2 3)" "Item01Item03Item04|Item05Item06Item07|Item08Item09Item10"
