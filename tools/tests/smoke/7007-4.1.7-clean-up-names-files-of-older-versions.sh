echo "== 4.1.7: the media clean-up says when only an older version of a page, news item or look uses a file"
S7007_PNG=$(php -r '$i = imagecreatetruecolor(40, 30); imagefill($i, 0, 0, imagecolorallocate($i, 20, 90, 70)); ob_start(); imagepng($i); echo base64_encode(ob_get_clean());')
s7007_row() { sq "SELECT $2 FROM ka_media WHERE obr_poloha LIKE '%$1%' ORDER BY ido DESC LIMIT 1"; }
for n in build7007 text7007 news7007 look7007 free7007; do mcp upload_file "{\"filename\":\"$n.png\",\"data\":\"$S7007_PNG\"}" > /dev/null; done
mcp create_page '{"title":"S7007","slug":"s7007"}' > "$WORK/response"; S7007_PAGE=$(mcp_value id); S7007_NEWS=$(sq "SELECT MIN(idc) FROM ka_novinky")
sq "INSERT INTO ka_stavba_revize (ids, datum, stavba) VALUES (${S7007_PAGE:-0}, NOW(), REPLACE('{\"v\":1,\"deti\":[{\"obsah\":{\"src\":\"$(s7007_row build7007 obr_poloha)\"}}]}', '/', CONCAT(CHAR(92), '/')));
  INSERT INTO ka_stranky_revize (ids, datum, titulek, text) VALUES (${S7007_PAGE:-0}, NOW(), 'x', '<img src=\"/$(s7007_row text7007 nahl_poloha)\">');
  INSERT INTO ka_novinky_revize (idc, datum, titulek, uvod, text) VALUES (${S7007_NEWS:-0}, NOW(), 'S7007', '<img src=\"/$(s7007_row news7007 obr_poloha)\">', '');
  INSERT INTO ka_look_versions (data, created) VALUES ('{\"classes\":{\"s7007\":{\"css\":\"/$(s7007_row look7007 obr_poloha)\"}}}', NOW())"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=media&action=cleanup"
s7007_said() { php -r 'preg_match_all("#<tr>.*?</tr>#s", (string) file_get_contents($argv[1]), $m); foreach (["build7007", "text7007", "news7007", "look7007", "free7007"] as $n) { $rows = array_filter($m[0], fn ($r) => str_contains($r, $n) && str_contains($r, "oznacene[]")); echo $rows === [] ? "-" : (str_contains(implode($rows), "data-older-version") ? "1" : "0"); }' -- "$WORK/response"; }
expect "4.1.7: files of older versions are offered with the note, a file nothing uses without it" "$(s7007_said)" "11110"
mcp delete_media "{\"id\":$(s7007_row build7007 ido)}" > "$WORK/response"; mcp_text; S7007_TOLD=$(text_json older_versions)
mcp delete_media "{\"id\":$(s7007_row free7007 ido)}" > "$WORK/response"; mcp_text
expect "4.1.7: delete_media deletes both and says which one an older version still names" "$S7007_TOLD|$(text_json older_versions)|$(sq "SELECT COUNT(*) FROM ka_media WHERE obr_poloha LIKE '%build7007%' OR obr_poloha LIKE '%free7007%'")" "true||0"
for n in text7007 news7007 look7007; do mcp delete_media "{\"id\":$(s7007_row $n ido)}" > /dev/null; done
sq "DELETE FROM ka_stranky WHERE ids = ${S7007_PAGE:-0}; DELETE FROM ka_novinky_revize WHERE titulek = 'S7007'; DELETE FROM ka_look_versions WHERE data LIKE '%s7007%'" > /dev/null
