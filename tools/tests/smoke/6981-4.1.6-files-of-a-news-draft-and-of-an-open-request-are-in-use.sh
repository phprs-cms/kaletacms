echo "== 4.1.6: Clean-up keeps the files of an autosaved news draft and of an open request to Claude"
S6981_D="$WORK/s6981"; mkdir -p "$S6981_D"
php -r '$i = imagecreatetruecolor(60, 40); foreach (explode(" ", $argv[2]) as $n => $name) { imagefill($i, 0, 0, imagecolorallocate($i, 9 + 20 * $n, 90, 20)); imagejpeg($i, "$argv[1]/s6981-$name.jpg"); }' "$S6981_D" "draft open working done free"
for n in draft open working done free; do
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=upload" -F "_csrf=$TOKEN" -F "soubory[]=@$S6981_D/s6981-$n.jpg"
done
s6981_media() { sq "SELECT $2 FROM ka_media WHERE obr_poloha LIKE 'media/%/s6981-$1-%' ORDER BY ido DESC LIMIT 1"; }
s6981_request() { echo "INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, attachments, status) VALUES ('$(site_time)', '$(site_time)', 1, 'S6981 $1', 'x', '[99999999,$(s6981_media "$1" ido)]', '$2');"; }
sq "INSERT INTO ka_novinky_koncepty (kdo, idc, cas, data) VALUES (6981, 0, '$(site_time)', '$(php -r 'echo addslashes(json_encode(["titulek" => "Rozepsana", "obrazek" => $argv[1]]));' "$(s6981_media draft obr_poloha)")');
  $(s6981_request open new) $(s6981_request working in_progress) $(s6981_request done done)" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=media&search=s6981-open"
expect "4.1.6: Media names the request" "$(response_has_text 'S6981 open')" "1"
S6981_ARGS=(); for i in $(sq "SELECT ido FROM ka_media WHERE obr_poloha LIKE 'media/%/s6981-%'"); do S6981_ARGS+=(-d "oznacene[]=$i"); done
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=media&action=bulk" -d "_csrf=$TOKEN" -d provest=smazat -d zpet=cleanup "${S6981_ARGS[@]}"
expect "4.1.6: the bulk delete removes only the files of the finished request and of nothing" "$(sq "SELECT GROUP_CONCAT(SUBSTRING_INDEX(SUBSTRING_INDEX(obr_poloha, '/s6981-', -1), '-', 1) ORDER BY ido) FROM ka_media WHERE obr_poloha LIKE 'media/%/s6981-%'")" "draft,open,working"
sq "DELETE FROM ka_novinky_koncepty WHERE kdo = 6981; DELETE FROM ka_requests WHERE title LIKE 'S6981 %'" > /dev/null
