echo "== 4.0.2: no color behind a transparent WebP, the News element without the item being read, srcset of its images"
# a transparent WebP with the color an older release stored, the same one not looked at yet, an opaque WebP and a JPG – all through Core\Images like an upload
S6030_PATHS=$(app_db_php '
  foreach (["old-alpha" => ["webp", 127, "#aabbcc"], "new-alpha" => ["webp", 127, ""], "opaque" => ["webp", 0, ""], "photo" => ["jpg", 0, "#112233"]] as $name => [$type, $alpha, $color]) {
    $image = imagecreatetruecolor(1500, 1000); imagealphablending($image, false); imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 200, 30, 60, $alpha)); imagefilledrectangle($image, 100, 100, 400, 400, imagecolorallocatealpha($image, 0, 90, 60, 0));
    $file = sys_get_temp_dir() . "/s6030-" . $name . "-" . getmypid(); $type === "webp" ? imagewebp($image, $file, 85) : imagejpeg($image, $file, 85);
    $saved = Kaleta\Core\Images::saveFile($file, "s6030-" . $name . "." . $type); unlink($file);
    $db->insert("media", ["nazev" => "s6030-" . $name, "barva" => $color, "datum" => Kaleta\Core\Clock::now()] + $saved); echo $saved["obr_poloha"], " ";
  }')
read -r S6030_OLD S6030_NEW S6030_OPAQUE S6030_PHOTO <<< "$S6030_PATHS"
sq "INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('S6030', 's6030', '')" > /dev/null; S6030_IDT=$(sq "SELECT idt FROM ka_kategorie WHERE seo_link = 's6030'")
sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, obrazek, tema, datum, visible) VALUES ('s6030-a', 'S6030 A', '', '<p>A</p>', '$S6030_OLD', $S6030_IDT, '2026-01-04 10:00:00', 1), ('s6030-b', 'S6030 B', '', '<p>B</p>', '$S6030_NEW', $S6030_IDT, '2026-01-03 10:00:00', 1),
  ('s6030-c', 'S6030 C', '', '<p>C</p>', '$S6030_OPAQUE', $S6030_IDT, '2026-01-02 10:00:00', 1), ('s6030-d', 'S6030 D', '', '<p>D</p>', '$S6030_PHOTO', $S6030_IDT, '2026-01-01 10:00:00', 1)" > /dev/null
S6030_LIST='{"id":"n6030","typ":"novinky","znacka":"div","obsah":{"pocet":3,"kategorie":"s6030","obrazky":true}}'
sq "UPDATE ka_casti SET varianta = 's6030-kept' WHERE typ = 'novinka' AND jazyk = '' AND varianta = '';
  INSERT INTO ka_casti (typ, jazyk, varianta, stavba, zmeneno) VALUES ('novinka', '', '', '{\"v\":1,\"deti\":[{\"id\":\"o6030\",\"typ\":\"obsah\",\"znacka\":\"div\",\"obsah\":{}},$S6030_LIST]}', '$(site_time)');
  INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('s6030-page', 'Page S6030', '', 0, 1, '{\"v\":1,\"deti\":[$S6030_LIST]}')" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
s6030_cards() { curl -s -A "Mozilla/5.0 test" "$B$1" > "$WORK/s6030"; grep -o '<article class="ka-novinka">.*</article>' "$WORK/s6030" | grep -o '<h3><a href="[^"]*s6030-[a-d]"' | sed 's/.*s6030-//; s/"//' | tr '\n' ' '; }
expect "4.0.2: the News element on a news item leaves out the item being read and still shows its count; the last item and a page of the site get the newest ones" \
  "$(s6030_cards /novinky/s6030-a)|$(s6030_cards /novinky/s6030-b)|$(s6030_cards /novinky/s6030-d)|$(s6030_cards /s6030-page)" "b c d |a c d |a b c |a b c "
expect "4.0.2: the second view comes from the page cache with the same list" "$(s6030_cards /novinky/s6030-a)" "b c d "

# the images of the cards: a on the page (an old color), b (never looked at), c (opaque); d on the page of a
s6030_img() { s6030_cards "$1" > /dev/null; { grep -o '<article class="ka-novinka"><img [^>]*>' "$WORK/s6030" || true; } | grep -F "$2" || true; }
s6030_color() { s6030_img "$1" "$2" | grep -c 'background-color:#[0-9a-f]\{6\}' || true; }
expect "4.0.2: no color behind a WebP with transparency – neither the one an older release stored nor a new one; an opaque WebP and a JPG keep theirs" \
  "$(s6030_color /s6030-page "$S6030_OLD")|$(s6030_color /s6030-page "$S6030_NEW")|$(s6030_color /s6030-page "$S6030_OPAQUE")|$(s6030_color /novinky/s6030-a "$S6030_PHOTO")|$(sq "SELECT GROUP_CONCAT(IF(barva LIKE '#%', 'color', barva) ORDER BY ido) FROM ka_media WHERE nazev LIKE 's6030-%'")" "0|0|1|1|-,-,color,color"
S6030_BASE=${S6030_PHOTO%.jpg}
expect "4.0.2: a news card offers the variants of its image, with one pair of width and height; every offered file answers" \
  "$(s6030_img /novinky/s6030-a "$S6030_PHOTO" | grep -c "srcset=\"/$S6030_BASE-nahled.jpg 640w, /$S6030_BASE-1200.jpg 1200w, /$S6030_BASE.jpg 1500w\" sizes=\"auto, (max-width: 700px) 100vw, 400px\" width=\"1500\" height=\"1000\"" || true)|$(s6030_img /novinky/s6030-a "$S6030_PHOTO" | grep -o ' width=' | wc -l | tr -d ' ')|$(for v in -nahled -1200 ''; do curl -s -o /dev/null -w '%{http_code} ' "$B/$S6030_BASE$v.jpg"; done)" "1|1|200 200 200 "

sq "DELETE FROM ka_stranky WHERE seo_link = 's6030-page'; DELETE FROM ka_casti WHERE typ = 'novinka' AND jazyk = '' AND varianta = ''; UPDATE ka_casti SET varianta = '' WHERE typ = 'novinka' AND jazyk = '' AND varianta = 's6030-kept';
  DELETE FROM ka_novinky WHERE tema = $S6030_IDT; DELETE FROM ka_kategorie WHERE idt = $S6030_IDT; DELETE FROM ka_media WHERE nazev LIKE 's6030-%'" > /dev/null
for S6030_FILE in $S6030_PATHS; do rm -f "$WORK/web/${S6030_FILE%.*}"*; done
rm -f "$WORK/s6030" "$WORK"/web/storage/cache/stranky/*.html
