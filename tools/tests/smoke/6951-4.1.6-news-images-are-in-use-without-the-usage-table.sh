echo "== 4.1.6: images of news are in use also where the usage table is empty (a site moved from a Kaleta export)"
S6951_D="$WORK/s6951"; mkdir -p "$S6951_D"
php -r '$i = imagecreatetruecolor(60, 40); foreach (["lead", "body", "faq", "free"] as $n => $name) { imagefill($i, 0, 0, imagecolorallocate($i, 10 + 50 * $n, 90, 90)); imagejpeg($i, "$argv[1]/s6951-$name.jpg"); }' "$S6951_D"
for n in lead body faq free; do
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=upload" -F "_csrf=$TOKEN" -F "soubory[]=@$S6951_D/s6951-$n.jpg"
done
s6951_path() { sq "SELECT obr_poloha FROM ka_media WHERE obr_poloha LIKE 'media/%/s6951-$1-%' ORDER BY ido DESC LIMIT 1"; }
s6951_ids() { sq "SELECT ido FROM ka_media WHERE obr_poloha LIKE 'media/%/s6951-%'"; }
s6951_unused() { curl -s -b "$JAR" "$B/admin.php?module=media&unused=1&search=s6951" | grep -o 's6951-[a-z]*-[a-f0-9]*-nahled' | sed 's/s6951-//;s/-.*//' | sort -u | tr '\n' ' '; }
S6951_TOPIC=$(sq "SELECT MIN(idt) FROM ka_kategorie")
sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, obrazek, faq, tema, datum, visible) VALUES ('s6951', 'Zprava S6951', '<p>Uvod</p>', '<p><img src=\"/$(s6951_path body)\" alt=\"\"></p>', '$(s6951_path lead)', 'Otazka
<img src=\"/$(s6951_path faq)\">', $S6951_TOPIC, '$(site_time)', 1)" > /dev/null
S6951_IDC=$(sq "SELECT idc FROM ka_novinky WHERE seo_link = 's6951'")
expect "4.1.6: no usage rows (news images, text, FAQ); only the file nothing uses is listed as unused" "$(sq "SELECT COUNT(*) FROM ka_media_pouziti WHERE idc = $S6951_IDC")|$(s6951_unused)" "0|free "
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=media&action=cleanup"
expect "4.1.6: Clean-up does not offer them for deletion" "$(for n in lead body faq free; do grep -q "oznacene\[\]\" value=\"$(sq "SELECT ido FROM ka_media WHERE obr_poloha = '$(s6951_path $n)'")\"" "$WORK/response" && printf '%s ' "$n"; done)" "free "
sq "INSERT INTO ka_media_pouziti (ido, idc) SELECT ido, $S6951_IDC FROM ka_media WHERE obr_poloha = '$(s6951_path lead)'" > /dev/null
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=media&search=s6951-lead"
expect "4.1.6: with a usage row the news item is named and counted once" "$(grep -o 'Zprava S6951' "$WORK/response" | wc -l | tr -d ' ')|$(grep -c '2×' "$WORK/response")" "1|0"
sq "DELETE FROM ka_media_pouziti WHERE idc = $S6951_IDC" > /dev/null
expect "4.1.6: MCP delete_media names the news item" "$(mcp delete_media "{\"id\":$(sq "SELECT ido FROM ka_media WHERE obr_poloha = '$(s6951_path body)'")}" | grep -o 'used on the site: news item Zprava S6951')" "used on the site: news item Zprava S6951"
S6951_ARGS=(); for i in $(s6951_ids); do S6951_ARGS+=(-d "oznacene[]=$i"); done
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=bulk" -d "_csrf=$TOKEN" -d provest=smazat -d zpet=cleanup "${S6951_ARGS[@]}"
expect "4.1.6: the bulk delete keeps them" "$(s6951_ids | wc -l | tr -d ' ')|$([ -f "$WORK/web/$(s6951_path lead)" ] && echo file)" "3|file"
