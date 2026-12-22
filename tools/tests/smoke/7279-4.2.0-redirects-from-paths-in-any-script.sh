echo "== 4.2.0: one redirect from an old path in any script, over MCP and in the administration, as save_redirects takes it"
S7279_EXT=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); features +presmerovani
S7279_OK=""; for S7279_P in čerpadla řezání/děti größe новости 新闻; do
  mcp save_redirect "{\"from\":\"/s7279-$S7279_P\",\"to\":\"/s7279-new\"}" > "$WORK/response"
  S7279_OK="$S7279_OK$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE z_adresy = 's7279-$S7279_P'")"; done
expect "4.2.0: save_redirect stores Czech, German, Russian and Chinese paths as they are" "$S7279_OK" "11111"
mcp save_redirect '{"from":"https://old.example.org/s7279-účet-č/","to":"/s7279-new"}' > /dev/null
mcp save_redirect '{"from":"/s7279-čerpadla","delete":true}' > /dev/null
expect "4.2.0: … also from a full address, and one is deleted again" "$(sq "SELECT GROUP_CONCAT(z_adresy ORDER BY z_adresy) FROM ka_presmerovani WHERE z_adresy IN ('s7279-účet-č', 's7279-čerpadla')")" "s7279-účet-č"
for S7279_P in /s7279-příčka/ https://old.example.org/s7279-дом; do
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=redirects"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=redirects&action=save" --data-urlencode "_csrf=$(csrf)" --data-urlencode "z_adresy=$S7279_P" -d na_adresu=/s7279-new -d typ=301 -d idp=0; done
expect "4.2.0: the form of the administration stores the path, not a damaged one" "$(sq "SELECT GROUP_CONCAT(z_adresy ORDER BY z_adresy) FROM ka_presmerovani WHERE z_adresy IN ('s7279-příčka', 's7279-дом')")" "s7279-příčka,s7279-дом"
expect "4.2.0: a visitor of the old address is sent on" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B/s7279-p%C5%99%C3%AD%C4%8Dka")" "301 $B/s7279-new"
expect "4.2.0: an address with a query is still refused" "$(mcp save_redirect '{"from":"/s7279-č?id=5","to":"/x"}' | grep -c isError)|$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE z_adresy LIKE 's7279-č%'")" "1|0"
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE 's7279-%'" > /dev/null; features --exact "$S7279_EXT"
