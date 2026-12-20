echo "== 4.1.7: an old address with a query no redirect can use is refused, never saved as its path alone"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=redirects"; TOKEN=$(csrf)
redirect_form --data-urlencode "z_adresy=/index-s7006.php?id=5" -d na_adresu=/s7006 -d typ=301
redirect_form --data-urlencode "z_adresy=https://old.example/clanek-s7006?id=5" -d na_adresu=/s7006 -d typ=301
mcp save_redirect '{"from":"/index-s7006.php?id=5","to":"/s7006"}' > "$WORK/response"
expect "4.1.7: neither the form nor save_redirect saves it, and Claude reads which addresses with a question mark work" "$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE na_adresu = 's7006'")|$(grep -c 'page_id=12' "$WORK/response")" "0|1"
mcp save_redirect '{"from":"/index-s7006.php","to":"/s7006"}' > /dev/null
mcp save_redirect '{"from":"/index-s7006.php?id=5","to":"","delete":true}' > /dev/null
expect "4.1.7: deleting by such an address deletes no other redirect" "$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE z_adresy = 'index-s7006.php'")" "1"
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%s7006%'" > /dev/null
