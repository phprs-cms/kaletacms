echo "== 4.1.4: an old address with ?page_id= or ?lang= is redirected when typed by hand – the admin form, MCP save_redirect and save_redirects"
S6890_USER=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
S6890_TOKEN=$(api_token 6 "$S6890_USER" 's6890' 'all')
S6890_RED=$(setting_or_empty extensions)
app_db_php '$s = $app->settings(); Kaleta\Core\Extensions::save($s, [...Kaleta\Core\Extensions::enabled($s), "presmerovani"]);' > /dev/null
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE '?%'" > /dev/null
s6890_form() { curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=redirects"; jar_post "$JAR" "module=redirects&action=save" -d "_csrf=$(csrf)" "$@"; }
s6890_visit() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B/?$1"; }
s6890_form --data-urlencode "z_adresy=/?page_id=689012" -d na_adresu=/s6890-page -d typ=301
s6890_form --data-urlencode "z_adresy=https://old.example/?p=689013" -d na_adresu=/s6890-post -d typ=302
s6890_form --data-urlencode "z_adresy=/?lang=xx" -d na_adresu=/s6890-lang -d typ=301
expect "4.1.4 the admin form stores them the way the WordPress import does" "$(sq "SELECT GROUP_CONCAT(CONCAT(z_adresy, '>', na_adresu, ' ', typ) ORDER BY z_adresy SEPARATOR '|') FROM ka_presmerovani WHERE z_adresy LIKE '?%'")" "?lang=xx>s6890-lang 301|?p=689012>s6890-page 301|?p=689013>s6890-post 302"
expect "4.1.4 a visitor of ?page_id=, ?p= and ?lang= is taken to the new address, with the chosen code" "$(s6890_visit page_id=689012)|$(s6890_visit p=689013)|$(s6890_visit lang=xx)" "301 $B/s6890-page|302 $B/s6890-post|301 $B/s6890-lang"
S6890_ID=$(sq "SELECT idp FROM ka_presmerovani WHERE z_adresy = '?p=689012'")
s6890_form -d "idp=$S6890_ID" --data-urlencode "z_adresy=/?p=689012" -d na_adresu=/s6890-edited -d typ=301
expect "4.1.4 such a redirect can be edited too (the form refused its own address)" "$(sq "SELECT CONCAT(z_adresy, '>', na_adresu) FROM ka_presmerovani WHERE idp = $S6890_ID")" "?p=689012>s6890-edited"
s6890_form --data-urlencode "z_adresy=/?product=x" -d na_adresu=/s6890-shop -d typ=301
expect "4.1.4 another address with a question mark is refused and nothing is saved" "$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE na_adresu = 's6890-shop'")" "0"
mcp_call "$S6890_TOKEN" save_redirect '{"from":"/?page_id=689014","to":"/s6890-mcp"}' > /dev/null
mcp_call "$S6890_TOKEN" save_redirects '{"redirects":[{"from":"/?page_id=689015","to":"/s6890-batch"},{"from":"/?lang=xy","to":"/s6890-xy"},{"from":"/?cat=3","to":"/s6890-cat"}]}' > /dev/null
expect "4.1.4 Claude can set them as well, one by one and in a batch; ?cat= stays refused" "$(s6890_visit page_id=689014)|$(s6890_visit page_id=689015)|$(s6890_visit lang=xy)|$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE na_adresu = 's6890-cat'")" "301 $B/s6890-mcp|301 $B/s6890-batch|301 $B/s6890-xy|0"
mcp_call "$S6890_TOKEN" save_redirect '{"from":"/?page_id=689014","to":"","delete":true}' > /dev/null
expect "4.1.4 and delete one" "$(sq "SELECT COUNT(*) FROM ka_presmerovani WHERE z_adresy = '?p=689014'")" "0"
sq "DELETE FROM ka_presmerovani WHERE na_adresu LIKE 's6890-%'; DELETE FROM ka_api_tokeny WHERE nazev = 's6890'" > /dev/null
setting extensions "$S6890_RED"
