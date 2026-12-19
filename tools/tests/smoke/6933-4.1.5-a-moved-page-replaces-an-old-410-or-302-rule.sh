echo "== 4.1.5: a page with a new address redirects from the old one, whatever rule was left there"
mcp create_page '{"title":"Sluzby S6933","slug":"sluzby-s6933","content":"<p>x</p>","visible":true}' > "$WORK/response"; S6933_A=$(mcp_value id)
mcp create_page '{"title":"Nas S6933","slug":"nas-s6933","content":"<p>x</p>","visible":true}' > "$WORK/response"; S6933_B=$(mcp_value id)
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=redirects"; TOKEN=$(csrf)
redirect_form -d z_adresy=/sluzby-s6933 -d na_adresu= -d typ=410
redirect_form -d z_adresy=/nas-s6933 -d na_adresu=/kontakt -d typ=302
expect "4.1.5: the leftover rules are stored" "$(sq "SELECT GROUP_CONCAT(typ ORDER BY typ) FROM ka_presmerovani WHERE z_adresy IN ('sluzby-s6933', 'nas-s6933')")" "302,410"
mcp update_page "{\"id\":${S6933_A:-0},\"slug\":\"sluzby-nove-s6933\"}" > /dev/null
mcp update_page "{\"id\":${S6933_B:-0},\"slug\":\"nas-novy-s6933\"}" > /dev/null
expect "4.1.5: both old addresses redirect for good" "$(rcode /sluzby-s6933)|$(rcode /nas-s6933)" "301 $B/sluzby-nove-s6933|301 $B/nas-novy-s6933"
redirect_form -d z_adresy=/jinde-s6933 -d na_adresu=/kontakt -d typ=302; redirect_form -d z_adresy=/jinde-s6933 -d na_adresu=/z-html -d typ=302
expect "4.1.5: a 302 saved again in the form stays a 302" "$(sq "SELECT CONCAT(na_adresu, ' ', typ) FROM ka_presmerovani WHERE z_adresy = 'jinde-s6933'")" "z-html 302"
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%s6933'" > /dev/null
