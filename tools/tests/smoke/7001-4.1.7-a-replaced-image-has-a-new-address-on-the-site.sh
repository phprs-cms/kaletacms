echo "== 4.1.7: a replaced image has a new address on the site; saved data, the canvas and the feeds keep the plain one"
S7001_MARK=$(setting_stored media_replaced); mkdir -p "$WORK/s7001"; php -r '$i = imagecreatetruecolor(1500, 900); imagejpeg($i, "$argv[1]/s7001.jpg"); imagefill($i, 0, 0, 0xFFCC00); imagejpeg($i, "$argv[1]/new.jpg");' "$WORK/s7001"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=upload" -F "_csrf=$TOKEN" -F "soubory[]=@$WORK/s7001/s7001.jpg"
S7001_ID=$(sq "SELECT MAX(ido) FROM ka_media WHERE obr_poloha LIKE 'media/%/s7001-%'"); S7001_PATH=$(sq "SELECT obr_poloha FROM ka_media WHERE ido = ${S7001_ID:-0}")
mcp create_page '{"title":"S7001","slug":"s7001"}' > "$WORK/response"; S7001_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S7001_PAGE:-0},\"build\":{\"v\":1,\"children\":[{\"type\":\"section\",\"style\":{\"base\":{\"background_image\":\"/$S7001_PATH\"}},\"children\":[{\"type\":\"image\",\"content\":{\"src\":\"/$S7001_PATH\",\"alt\":\"x\"}}]}]},\"publish\":true}" > /dev/null
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = ${S7001_PAGE:-0}" > /dev/null; rm -f "$WORK"/web/storage/cache/*.html
s7001_seen() { # <html file>: addresses of the image without a version | with one | an srcset is there
  php -r '$h = (string) file_get_contents($argv[1]); preg_match_all("#media/\d{4}/\d{2}/s7001-[a-z0-9-]+\.jpg(\?v=\d+)?#", $h, $m); $v = count(array_filter($m[1])); echo (count($m[0]) - $v > 0 ? "plain" : "") . "|" . ($v > 1 ? "versioned" : "") . "|" . (preg_match("#srcset=\"[^\"]*s7001-#", $h) ? "srcset" : "");' -- "$1"; }
curl -s "$B/s7001" -o "$WORK/response"; expect "4.1.7: before Replace the page prints the plain address" "$(s7001_seen "$WORK/response")" "plain||srcset"
jar_post "$JAR" 'module=media&action=replace' -F "_csrf=$TOKEN" -F "ido=$S7001_ID" -F "soubor=@$WORK/s7001/new.jpg"
curl -s "$B/s7001" -o "$WORK/response"; curl -s "$B/s7001" -o "$WORK/response2"
expect "4.1.7: after it every address of the image on the page is new – src, srcset and the background – also from the page cache" "$(s7001_seen "$WORK/response")|$(s7001_seen "$WORK/response2")" "|versioned|srcset||versioned|srcset"
S7001_NEW=$(grep -o "/media/[0-9/]*s7001-[a-z0-9-]*\.jpg?v=[0-9]*" "$WORK/response" | head -1)
expect "4.1.7: … and it opens the new file" "$(curl -s -o /dev/null -w '%{http_code}' "$B$S7001_NEW")" "200"
curl -s -b "$JAR" -c "$JAR" "$B/s7001?build=koncept&editor=1" -o "$WORK/response"
expect "4.1.7: the canvas of the builder and the saved build keep the plain address" "$(s7001_seen "$WORK/response")|$(sq "SELECT stavba LIKE '%?v=%' FROM ka_stranky WHERE ids = ${S7001_PAGE:-0}")" "plain||srcset|0"
sq "DELETE FROM ka_stranky WHERE ids = ${S7001_PAGE:-0}" > /dev/null
curl -s -b "$JAR" -c "$JAR" "$B/admin.php?module=media&action=cleanup" -o "$WORK/response"
expect "4.1.7: the record is no use of the file – clean-up still offers it" "$(grep -c "name=\"oznacene\[\]\" value=\"$S7001_ID\"" "$WORK/response" | sed 's/^[1-9].*/1/')" "1"
mcp delete_media "{\"id\":${S7001_ID:-0}}" > /dev/null; setting media_replaced "$S7001_MARK"
