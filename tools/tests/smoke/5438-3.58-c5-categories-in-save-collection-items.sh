echo "== 3.58 C5: save_collection_items sets categories by slug – unknown ones reported, dry_run saves nothing, a left-out key keeps them, [] clears"
mcp create_collection '{"name":"Kategorie S438","slug":"kategorie-s438","fields":[{"label":"Cena","type":"text"}]}' > /dev/null
mcp save_collection_category '{"collection":"kategorie-s438","name":"Stoly","slug":"stoly-s438","visible":true}' > /dev/null
mcp save_collection_category '{"collection":"kategorie-s438","name":"Židle","slug":"zidle-s438","visible":true}' > /dev/null
S438_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'kategorie-s438'")
s438_cats() { sq "SELECT COALESCE(GROUP_CONCAT(t.slug ORDER BY t.slug), '-') FROM ka_kolekce_polozky p LEFT JOIN ka_collection_item_categories ic ON ic.idp = p.idp LEFT JOIN ka_collection_category_texts t ON t.category_id = ic.category_id AND t.language = '' WHERE p.idk = ${S438_IDK:-0} AND p.seo_link = '$1'"; }
s438_result() { php -r '$r = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"], true); foreach ($r["results"] ?? [] as $x) { echo $x["status"], ":", json_encode($x["categories"] ?? null, JSON_UNESCAPED_UNICODE), ":", json_encode($x["unknown_categories"] ?? [], JSON_UNESCAPED_UNICODE), ";"; }' -- "$WORK/response"; }

mcp save_collection_items '{"collection":"kategorie-s438","dry_run":true,"items":[{"name":"Dub","slug":"dub-s438","categories":["stoly-s438","nic-s438"]}]}' > "$WORK/response"
expect "3.58 C5: dry_run says what the categories would be and which slugs are unknown – and saves nothing" \
  "$(s438_result)|$(sq "SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idk = ${S438_IDK:-0}")" 'added:["stoly-s438"]:["nic-s438"];|0'

mcp save_collection_items '{"collection":"kategorie-s438","items":[{"name":"Dub","slug":"dub-s438","categories":["stoly-s438","zidle-s438"]},{"name":"Buk","slug":"buk-s438","values":{"cena":"10"},"categories":"zidle-s438, 7"}]}' > "$WORK/response"
expect "3.58 C5: a new item gets its categories (a list or a comma text); a number is no slug and is reported, never dropped silently" \
  "$(s438_result)|$(s438_cats dub-s438)|$(s438_cats buk-s438)" 'added:["stoly-s438","zidle-s438"]:[];added:["zidle-s438"]:["7"];|stoly-s438,zidle-s438|zidle-s438'

mcp save_collection_items '{"collection":"kategorie-s438","items":[{"slug":"dub-s438","values":{"cena":"20"}},{"slug":"buk-s438","categories":["zidle-s438"]},{"slug":"dub-s438x","name":"Jasan","categories":{"a":1}}]}' > "$WORK/response"
expect "3.58 C5: a row without categories keeps them; the same categories again are unchanged; categories that are not a list or text refuse the row" \
  "$(s438_result | cut -d';' -f1-2)|$(grep -c 'categories must be a list' "$WORK/response" || true)|$(s438_cats dub-s438)" 'changed:null:[];unchanged:["zidle-s438"]:[]|1|stoly-s438,zidle-s438'

mcp save_collection_items '{"collection":"kategorie-s438","items":[{"slug":"dub-s438","categories":[]},{"slug":"buk-s438","categories":["stoly-s438"]}]}' > "$WORK/response"
expect "3.58 C5: [] removes every category (changed, though no field changed); another slug replaces them" \
  "$(s438_result)|$(s438_cats dub-s438)|$(s438_cats buk-s438)" 'changed:[]:[];changed:["stoly-s438"]:[];|-|stoly-s438'

mcp save_collection_items '{"collection":"kategorie-s438","items":[{"slug":"buk-s438","categories":["stoly-s438","stoly-s438"]},{"slug":"dub-s438","categories":"zidle-s438,zidle-s438"}]}' > "$WORK/response"
expect "3.58 review: a slug sent twice is one category – the same category again stays unchanged" \
  "$(s438_result)|$(s438_cats dub-s438)" 'unchanged:["stoly-s438"]:[];changed:["zidle-s438"]:[];|zidle-s438'

mcp save_collection_items '{"collection":"kategorie-s438","items":[{"slug":"dub-s438","categories":{}}]}' > "$WORK/response"
expect "3.58 review: {} arrives as [] (the message is decoded into arrays) and removes the categories, as the description says" \
  "$(s438_result)|$(s438_cats dub-s438)" 'changed:[]:[];|-'

mcp delete_collection '{"collection":"kategorie-s438"}' > /dev/null
