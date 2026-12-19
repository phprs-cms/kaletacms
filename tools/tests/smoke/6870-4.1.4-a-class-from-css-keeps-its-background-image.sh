echo "== 4.1.4: save_classes keeps the background image of a class – a waiting file goes public with it and Media knows where it is used"
S6870_PNG=$(php -r '$i = imagecreatetruecolor(40, 30); imagefill($i, 0, 0, imagecolorallocate($i, 90, 20, 70)); ob_start(); imagepng($i); echo base64_encode(ob_get_clean());')
S6870_BG=$(stage_upload tile6870.png "$S6870_PNG")
mcp save_classes "{\"css\":\".band6870 { padding: 2rem; background-image: url(/$S6870_BG) }\"}" > "$WORK/response"; mcp_text
expect "4.1.4: the class holds the image as its style, nothing was dropped" \
  "$(grep -c dropped "$WORK/text" || true)|$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(styl, '\$.zaklad.obrazek_pozadi')) = '/$S6870_BG', css FROM ka_tridy WHERE nazev = 'band6870'" | tr '\t' '|')" "0|1|padding: 2rem;"
S6870_BEFORE=$(anon_code "$S6870_BG")
mcp create_page '{"title":"Band 6870","slug":"band-6870","visible":true}' > /dev/null
S6870_PAGE=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'band-6870'")
mcp save_build "{\"id\":${S6870_PAGE:-0},\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"classes\":[\"band6870\"],\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"Band\"}}]}]},\"publish\":true}" > /dev/null
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = ${S6870_PAGE:-0}" > /dev/null; rm -f "$WORK"/web/storage/cache/*.html
expect "4.1.4: publishing the page makes the waiting file public and the page draws it as a tile" \
  "$S6870_BEFORE|$(anon_code "$S6870_BG")|$(curl -s "$B/band-6870" | grep '^\.band6870 {' | grep -c "url(\"/$S6870_BG\"); background-size: auto; background-repeat: repeat" || true)" "404|200|1"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=media&search=tile6870"
expect "4.1.4: Media says the class uses it" "$(grep -c 'band6870' "$WORK/response" | sed 's/^[1-9].*/yes/')" "yes"
sq "UPDATE ka_tridy SET styl = JSON_SET(styl, '\$.zaklad.zobrazeni', 'flex') WHERE nazev = 'band6870'" > /dev/null
mcp save_classes '{"css":".band6870 { background-image: url(/media/other.png); background-size: cover }"}' > /dev/null
mcp list_classes '{"name":"band6870"}' > "$WORK/response"; mcp_text
expect "4.1.4: a new image from CSS keeps the layout chosen in the builder and drops the old tile" \
  "$(php -r '$c = json_decode(file_get_contents($argv[1]), true); $c = $c[0] ?? $c["classes"][0] ?? []; echo json_encode($c["style"]["base"] ?? $c, JSON_UNESCAPED_SLASHES);' "$WORK/text")" '{"background_image":"/media/other.png","display":"flex"}'
mcp discard_look '{}' > /dev/null
sq "DELETE FROM ka_stranky WHERE ids = ${S6870_PAGE:-0}; DELETE FROM ka_stavba_revize WHERE ids = ${S6870_PAGE:-0}; DELETE FROM ka_tridy WHERE nazev = 'band6870'" > /dev/null
