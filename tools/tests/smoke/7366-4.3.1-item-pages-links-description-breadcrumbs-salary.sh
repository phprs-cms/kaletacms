echo "== 4.3.1: item pages of ready-made collections – contact links, the description of a branch, breadcrumbs for search engines, a salary with one figure"
for S7366_C in branches people jobs; do mcp create_collection "{\"name\":\"S7366 $S7366_C\",\"slug\":\"s7366-$S7366_C\",\"preset\":\"$S7366_C\"}" > /dev/null; done
S7366_SEO() { sq "SELECT seo_link FROM ka_kolekce WHERE preset = '$1' AND nazev = 'S7366 $1'"; }
S7366_B=$(S7366_SEO branches); S7366_P=$(S7366_SEO people); S7366_J=$(S7366_SEO jobs)
mcp save_collection_item "{\"collection\":\"$S7366_B\",\"name\":\"Alpha\",\"slug\":\"alpha\",\"values\":{\"address\":\"Main Street 1\",\"phone\":\"+420 777 123 456\",\"email\":\"alpha@example.com\",\"hours\":\"Mo-Fr 9-17\",\"note\":\"Parking behind the house\"},\"visible\":true}" > /dev/null
mcp save_collection_item "{\"collection\":\"$S7366_P\",\"name\":\"Jana\",\"slug\":\"jana\",\"values\":{\"phone\":\"ask at the desk\",\"email\":\"jana@example.com\"},\"visible\":true}" > /dev/null
mcp save_collection_item "{\"collection\":\"$S7366_J\",\"name\":\"Joiner\",\"slug\":\"joiner\",\"values\":{\"salary_min\":\"30000\",\"salary_unit\":\"per month\"},\"visible\":true}" > /dev/null
# "3 with 2 addresses" = the levels of BreadcrumbList and how many carry an address
S7366_CRUMBS() { php -r 'preg_match("#<script[^>]*application/ld\+json[^>]*>(.*?)</script>#s", (string) file_get_contents($argv[1]), $m); foreach (json_decode($m[1] ?? "", true)["@graph"] ?? [] as $n) { if ($n["@type"] === "BreadcrumbList") { $l = $n["itemListElement"]; echo implode(",", array_column($l, "position")), " with ", count(array_column($l, "item")), " addresses"; } }' -- "$WORK/response"; }
curl -s -o "$WORK/response" "$B/$S7366_B/alpha"
expect "4.3.1: a branch is called and written to by a tap" "$(response_has_text '<a href="tel:+420777123456">+420 777 123 456</a>')$(response_has_text '<a href="mailto:alpha@example.com">alpha@example.com</a>')" "11"
expect "4.3.1: … it describes itself by its note and address, not by its hours" "$(grep -o '<meta name="description" content="[^"]*"' "$WORK/response")" '<meta name="description" content="Parking behind the house – Main Street 1"'
expect "4.3.1: … with the list page hidden the breadcrumbs for search engines skip it, the item page keeps two levels" "$(S7366_CRUMBS)" "1,2 with 1 addresses"
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE seo_link = '$S7366_B'" > /dev/null; rm -f "$WORK"/web/storage/cache/stranky/*.html
curl -s -o "$WORK/response" "$B/$S7366_B/alpha"
expect "4.3.1: … with a visible list page there are three levels as before" "$(S7366_CRUMBS)" "1,2,3 with 2 addresses"
curl -s -o "$WORK/response" "$B/$S7366_P/jana"
expect "4.3.1: a person's e-mail is a link, a phone that cannot be dialled stays a text" "$(response_has_text '<a href="mailto:jana@example.com">')$(response_has_text '</strong> ask at the desk</p>')$(response_has_text 'href="tel:ask')" "110"
curl -s -o "$WORK/response" "$B/$S7366_J/joiner"
expect "4.3.1: a salary with only the lower figure has no dash after it" "$(response_has_text '000 per month</p>')$(response_has_text '000–')" "10"
for S7366_C in "$S7366_B" "$S7366_P" "$S7366_J"; do
  sq "DELETE FROM ka_stranky WHERE seo_link = '$S7366_C'; DELETE p FROM ka_kolekce_polozky p JOIN ka_kolekce k ON k.idk = p.idk WHERE k.seo_link = '$S7366_C'; DELETE FROM ka_kolekce WHERE seo_link = '$S7366_C'" > /dev/null; done
rm -f "$WORK"/web/storage/cache/stranky/*.html
