echo "== 4.1.7: a collection moved twice with an item renamed in between – every old address still leads to the item"
mcp create_collection '{"name":"Ref S7003","slug":"aaa-s7003","item_pages":true,"fields":[{"label":"Place","type":"text"}]}' > /dev/null
mcp save_collection_items '{"collection":"aaa-s7003","items":[{"name":"X S7003","slug":"x","visible":true},{"name":"W S7003","slug":"w","visible":true}]}' > /dev/null
s7003_move() { mcp update_collection "{\"collection\":\"$1-s7003\",\"slug\":\"$2-s7003\"}" > /dev/null; }
s7003_rename() { mcp save_collection_item "{\"collection\":\"$1-s7003\",\"id\":$(sq "SELECT idp FROM ka_kolekce_polozky WHERE nazev = '$2 S7003'"),\"slug\":\"$3\"}" > /dev/null; }
s7003_move aaa bbb; s7003_rename bbb X y; s7003_move bbb ccc
expect "4.1.7: the first and the second address of the renamed item, and an item that kept its name" "$(rcode /aaa-s7003/x)|$(rcode /bbb-s7003/x)|$(rcode /aaa-s7003/w)" "301 $B/ccc-s7003/y|301 $B/ccc-s7003/y|301 $B/ccc-s7003/w"
s7003_rename ccc X z; s7003_move ccc ddd
expect "4.1.7: … and after a third move with another rename" "$(rcode /aaa-s7003/x)|$(rcode /bbb-s7003/x)|$(rcode /bbb-s7003/y)|$(rcode /ccc-s7003/y)" \
  "301 $B/ddd-s7003/z|301 $B/ddd-s7003/z|301 $B/ddd-s7003/z|301 $B/ddd-s7003/z"
echo "== 4.1.7: a redirect without a language prefix never sends another language version to a page it does not have"
S7003_LANGS=$(setting_stored additional_languages); setting additional_languages en
mcp create_page '{"title":"Stara S7003","slug":"stara-s7003","content":"<p>x</p>","visible":true}' > "$WORK/response"; S7003_CS=$(mcp_value id)
mcp update_page "{\"id\":${S7003_CS:-0},\"slug\":\"nova-s7003\"}" > /dev/null
expect "4.1.7: the old address of a page of the default language redirects there; the English version never had it" "$(rcode /stara-s7003)|$(rcode /en/stara-s7003)" "301 $B/nova-s7003|404 "
mcp save_redirect '{"from":"/soubor-s7003","to":"/media/x.pdf"}' > /dev/null
expect "4.1.7: the link check says the same" "$(app_db_php 'foreach (["/stara-s7003", "/en/stara-s7003"] as $p) { echo Kaleta\Core\Audit::pathResolves($app->db(), $app->settings(), $p) ? "yes " : "no "; }')" "yes no "
mcp create_page '{"title":"New S7003","slug":"nova-s7003","language":"en","content":"<p>x</p>","visible":true}' > /dev/null
mcp save_redirect '{"from":"/ven-s7003","to":"https://example.org/x"}' > /dev/null
mcp save_redirect '{"from":"/hledat-s7003","to":"/hledani"}' > /dev/null
expect "4.1.7: a rule for every version still answers where its target exists, outside the site, on a system page and for a file" "$(rcode /en/soubor-s7003)|$(rcode /en/stara-s7003)|$(rcode /en/ven-s7003)|$(rcode /en/hledat-s7003)" "301 $B/media/x.pdf|301 $B/en/nova-s7003|301 https://example.org/x|301 $B/en/search"
setting additional_languages "$S7003_LANGS"
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%s7003%'; DELETE FROM ka_stranky WHERE seo_link LIKE '%s7003'" > /dev/null
