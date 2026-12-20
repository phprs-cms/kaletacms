echo "== 4.1.7: after a site move Media still knows which images a news item uses"
S3_PORT=$((PORT + 5)); S3="http://127.0.0.1:$S3_PORT"; S3_DB="${DB_NAME}_s333"; S3_JAR="$WORK/cookies-s333.txt"; S3_TOKEN="kaleta_$(printf 'c%.0s' $(seq 1 48))"
[ -d "$WORK/web333" ] || { mkdir "$WORK/web333"; (cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' s; do if [ -e "$s" ]; then printf '%s\0' "$s"; fi; done | tar --null -T - -cf - | tar -xf - -C "$WORK/web333"); }
mkdir -p "$WORK/web333/media" "$WORK/web333/storage/log" "$WORK/web333/storage/cache" "$WORK/web333/storage/import" "$WORK/web333/storage/zalohy"; rm -f "$WORK/web333/storage/log/chyby.log"
s3_install firemni
s3q "DELETE FROM ka_media_pouziti; INSERT INTO ka_media (ido, nazev, obr_poloha, nahl_poloha, datum) VALUES (7101, 'a', 'media/2026/12/a-7002.jpg', 'media/2026/12/a-7002-n.jpg', NOW()), (7102, 'b', 'media/2026/12/b-7002.jpg', '', NOW()), (7103, 'c', 'media/2026/12/c-7002.jpg', '', NOW());
  INSERT INTO ka_novinky (idc, titulek, seo_link, obrazek, uvod, text, tema, autor, datum, visible) SELECT 7201, 'S7002', 's7002', 'media/2026/12/a-7002.jpg', '', '<p><img data-id=\"7102\" src=\"/media/2026/12/b-7002.jpg\"><img data-id=\"9999\" src=\"/media/2026/12/gone.jpg\"></p>', MIN(idt), 1, NOW(), 1 FROM ka_kategorie"
S7002_ZIP=$(s3php 'echo Kaleta\Core\SiteExport::create($app->db(), $app->settings(), 3)["soubor"];'); mv "$WORK/web333/storage/zalohy/$S7002_ZIP" "$WORK/s7002.zip"
s3_install export; cp "$WORK/s7002.zip" "$WORK/web333/storage/import/s7002.zip"
S7002_PHASE=$(s3php 'use Kaleta\Core\SiteImport; $s = SiteImport::newState("s7002.zip"); for ($i = 0; $i < 60 && $s["faze"] !== "hotovo"; $i++) { $import = new SiteImport($app->db(), $app->settings(), 1);
  match ($s["faze"]) { "media" => $import->importMedia($s), "data" => $import->importData($s), default => SiteImport::prepare($s) }; if (in_array($s["faze"], ["nahled"], true)) { $s["faze"] = "data"; } } echo $s["faze"];')
expect "4.1.7: the moved news item lists its main image and the one in its text, not a file that is gone" "$S7002_PHASE|$(s3q "SELECT GROUP_CONCAT(ido ORDER BY ido) FROM ka_media_pouziti WHERE idc = 7201")" "hotovo|7101,7102"
[ -s "$WORK/web333/storage/log/chyby.log" ] && { echo "  CHYBA  errors on the second site:"; cat "$WORK/web333/storage/log/chyby.log"; ERRORS=$((ERRORS+1)); }
kill "$S3_PID" 2>/dev/null || true; wait "$S3_PID" 2>/dev/null || true; S3_PID=; "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$S3_DB\`"
