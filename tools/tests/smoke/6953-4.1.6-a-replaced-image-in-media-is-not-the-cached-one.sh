echo "== 4.1.6: after Replace, Media shows the new image and says that other browsers may keep the old one"
mkdir -p "$WORK/s6953"; php -r '$i = imagecreatetruecolor(700, 500); imagejpeg($i, "$argv[1]/s6953.jpg"); imagefill($i, 0, 0, 0xFFCC00); imagejpeg($i, "$argv[1]/new.jpg");' "$WORK/s6953"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=upload" -F "_csrf=$TOKEN" -F "soubory[]=@$WORK/s6953/s6953.jpg"
S6953_ID=$(sq "SELECT MAX(ido) FROM ka_media WHERE obr_poloha LIKE 'media/%/s6953-%'")
s6953_src() { curl -s -b "$JAR" -c "$JAR" "$B/admin.php?module=media&search=s6953" | grep -o 'src="[^"]*s6953-[^"]*"' | sort -u; }
(cd "$WORK/web" && touch -t 202601010000 $(sq "SELECT CONCAT(obr_poloha, ' ', nahl_poloha) FROM ka_media WHERE ido = $S6953_ID"))
S6953_OLD=$(s6953_src)
jar_post "$JAR" 'module=media&action=replace' -F "_csrf=$TOKEN" -F "ido=$S6953_ID" -F "soubor=@$WORK/s6953/new.jpg"
expect "4.1.6: the message speaks of the browsers that have seen the old image" "$(grep -cE 'for up to a month|až měsíc' "$WORK/response" | sed 's/^[1-9][0-9]*$/1/')" "1"
S6953_NEW=$(s6953_src); S6953_URL=$(echo "$S6953_NEW" | sed 's/src="//;s/"$//')
expect "4.1.6: the thumbnail in Media has a new address and opens" "$([ -n "$S6953_OLD" ] && [ "$S6953_OLD" != "$S6953_NEW" ] && echo new)|$(curl -s -o /dev/null -w '%{http_code}' "$B/${S6953_URL#/}")" "new|200"
