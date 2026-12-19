echo "== 4.1.5: two collections that swap their addresses leave no endless redirect"
for S6943 in aaa bbb; do
  mcp create_collection "{\"name\":\"$S6943 S6943\",\"slug\":\"$S6943-s6943\",\"item_pages\":true,\"fields\":[{\"label\":\"Place\",\"type\":\"text\"}]}" > /dev/null
  mcp save_collection_items "{\"collection\":\"$S6943-s6943\",\"items\":[{\"name\":\"$S6943\",\"slug\":\"$S6943-one\",\"visible\":true}]}" > /dev/null
done
s6943_move() { mcp update_collection "{\"collection\":\"$1-s6943\",\"slug\":\"$2-s6943\"}" > /dev/null; }
s6943_hops() { curl -s -o /dev/null -L --max-redirs 10 -w '%{http_code}' "$B$1" || true; }
s6943_move aaa tmpx; s6943_move bbb aaa; s6943_move tmpx bbb
expect "4.1.5: an address with no item under either collection is a plain 404" "$(s6943_hops /aaa-s6943/nothing)|$(s6943_hops /bbb-s6943/nothing)" "404|404"
expect "4.1.5: the collection that moved last redirects from both of its old addresses" "$(rcode /aaa-s6943/aaa-one)|$(rcode /tmpx-s6943/aaa-one)" "301 $B/bbb-s6943/aaa-one|301 $B/bbb-s6943/aaa-one"
echo "== 4.1.5: a collection back at its first address keeps the redirect of an item renamed meanwhile"
mcp create_collection '{"name":"Ref S6943","slug":"ref-s6943","item_pages":true,"fields":[{"label":"Place","type":"text"}]}' > /dev/null
mcp save_collection_items '{"collection":"ref-s6943","items":[{"name":"X S6943","slug":"x","visible":true},{"name":"W S6943","slug":"w","visible":true}]}' > /dev/null
s6943_item() { mcp save_collection_item "{\"collection\":\"$1-s6943\",\"id\":$(sq "SELECT idp FROM ka_kolekce_polozky WHERE nazev = '$2 S6943'"),\"slug\":\"$3\"}" > /dev/null; }
s6943_move ref reference; s6943_item reference X y; s6943_item reference W x; s6943_item reference W w2
s6943_move reference ref
expect "4.1.5: the first address of the items leads to them, the address in between too" "$(rcode /ref-s6943/w)|$(rcode /reference-s6943/w)|$(rcode /ref-s6943/y)|$(s6943_hops /ref-s6943/nothing)" \
  "301 $B/ref-s6943/w2|301 $B/ref-s6943/w2|200 |404"
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%s6943%'" > /dev/null
