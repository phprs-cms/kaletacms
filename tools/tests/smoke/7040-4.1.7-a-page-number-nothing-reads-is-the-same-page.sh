echo "== 4.1.7: a ?page= number that nothing on the page reads is the same page – one cache file, one canonical address"
s7040_files() { ls "$WORK"/web/storage/cache/stranky/*.html 2>/dev/null | wc -l | tr -d ' '; }
s7040_canonical() { { curl -s "$B$1" | grep -o '<link rel="canonical" href="[^"]*"' || true; } | sed "s/.*href=\"//;s/\"//;s#$B##"; }
S7040_CACHE=$(setting_stored page_cache); setting page_cache 1
mcp create_page '{"title":"Strana S7040","slug":"strana-s7040","content":"<p>Obsah</p>","visible":true}' > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
for n in 7 1000 99999 -3 -4 0 1; do s7040_code="${s7040_code:-}$(curl -s -o /dev/null -w '%{http_code} ' "$B/strana-s7040?page=$n")"; done
expect "4.1.7: seven numbers of an ordinary page all answer with it and leave one cache file" "$s7040_code|$(s7040_files)" "200 200 200 200 200 200 200 |1"
expect "4.1.7: its canonical address has no page number" "$(s7040_canonical '/strana-s7040?page=7')|$(s7040_canonical '/strana-s7040?page=-3')" "/strana-s7040|/strana-s7040"
# a list that does read the number keeps its pages: the category page of a collection
mcp create_collection '{"name":"Zbozi S7040","slug":"zbozi-s7040","item_pages":true,"fields":[{"label":"Cena","type":"text"}]}' > /dev/null
mcp save_collection_category '{"collection":"zbozi-s7040","name":"Stoly","slug":"stoly","visible":true}' > /dev/null
mcp save_collection_items "$(php -r '$i = []; for ($n = 1; $n <= 13; $n++) { $i[] = ["name" => "Stul $n", "slug" => "stul-$n", "categories" => ["stoly"], "visible" => true]; } echo json_encode(["collection" => "zbozi-s7040", "items" => $i]);')" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
expect "4.1.7: the second page of a category is its own page and is kept, a page past the end is a 404" \
  "$(s7040_canonical '/zbozi-s7040/stoly?page=2')|$(curl -s -D - -o /dev/null "$B/zbozi-s7040/stoly?page=2" | grep -ci '^x-cache: kaleta')|$(rcode '/zbozi-s7040/stoly?page=9')|$(s7040_files)" "/zbozi-s7040/stoly?page=2|1|404 |1"
expect "4.1.7: the news list past its end stays a 404" "$(rcode '/novinky?page=999')" "404 "
setting page_cache "$S7040_CACHE"
