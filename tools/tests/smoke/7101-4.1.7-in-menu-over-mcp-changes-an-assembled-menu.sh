echo "== 4.1.7: update_page with in_menu changes an assembled menu too"
sq "DROP TABLE IF EXISTS menu_7101; CREATE TABLE menu_7101 AS SELECT * FROM ka_menu; DELETE FROM ka_menu WHERE umisteni = 'hlavni' AND jazyk = ''" > /dev/null
s7101_page() { mcp create_page "{\"title\":\"Menu S7101 $1\",\"slug\":\"menu-s7101-$1\",\"content\":\"<p>S7101</p>\",\"visible\":true,\"in_menu\":false}" > "$WORK/response"; mcp_value id; }
S7101_A=$(s7101_page a); S7101_B=$(s7101_page b)
sq "INSERT INTO ka_menu (umisteni, jazyk, polozky) VALUES ('hlavni', '', '[{\"typ\":\"stranka\",\"text\":\"\",\"ids\":$S7101_A}]')" > /dev/null
s7101_menu() { sq "SELECT JSON_EXTRACT(polozky, '\$[*].ids') FROM ka_menu WHERE umisteni = 'hlavni' AND jazyk = ''"; }
mcp update_page "{\"id\":$S7101_B,\"in_menu\":true}" > /dev/null
expect "4.1.7: in_menu true adds the page at the end" "$(s7101_menu)" "[$S7101_A, $S7101_B]"
mcp update_page "{\"id\":$S7101_A,\"in_menu\":false}" > /dev/null
expect "4.1.7: in_menu false takes the page out" "$(s7101_menu)" "[$S7101_B]"
mcp update_page "{\"id\":$S7101_A,\"title\":\"Menu S7101 c\"}" > /dev/null
expect "4.1.7: an update without in_menu leaves the menu alone" "$(s7101_menu)" "[$S7101_B]"
sq "DELETE FROM ka_stranky WHERE seo_link LIKE 'menu-s7101-%'; DELETE FROM ka_menu; INSERT INTO ka_menu SELECT * FROM menu_7101; DROP TABLE menu_7101" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
