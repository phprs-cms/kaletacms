echo "== 4.0.9: a phone gets the 1200 px file of a section's background image; a background video keeps the script of its pause button"
# s6620_photo <width> <name> [height]: a photo saved as an upload is (Images::saveFile – the 1200 px variant only when larger), its stored path
s6620_photo() { app_db_php '$i = imagecreatetruecolor((int) $a[0], (int) ($a[2] ?? 800)); imagefill($i, 0, 0, imagecolorallocate($i, 60, 80, 120)); $f = sys_get_temp_dir() . "/s6620-" . getmypid(); imagejpeg($i, $f, 85);
  $saved = Kaleta\Core\Images::saveFile($f, $a[1] . ".jpg"); unlink($f); $db->insert("media", ["nazev" => "s6620", "datum" => Kaleta\Core\Clock::now()] + $saved); echo $saved["obr_poloha"];' "$1" "$2" "${3:-800}"; }
S6620_BIG=$(s6620_photo 1600 s6620-big); S6620_SMALL=$(s6620_photo 900 s6620-small); S6620_TALL=$(s6620_photo 800 s6620-tall 1600)
s6620_page() { sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('s6620-$1', 'S6620 $1', '', 0, 1, '{\"v\":1,\"deti\":[{\"id\":\"a6620\",\"typ\":\"sekce\",\"znacka\":\"section\",\"obsah\":$2,\"styl\":$3,\"deti\":[{\"id\":\"t6620\",\"typ\":\"nadpis\",\"znacka\":\"h2\",\"obsah\":{\"text\":\"S6620\"}}]}]}')" > /dev/null; }
S6620_STYLE="{\"zaklad\":{\"obrazek_pozadi\":\"$S6620_BIG\",\"prekryv\":\"cerna\"}}"; s6620_page big '{"sirka":"obsah"}' "$S6620_STYLE"
S6620_STYLE="{\"zaklad\":{\"obrazek_pozadi\":\"$S6620_SMALL\"}}"; s6620_page small '{"sirka":"obsah"}' "$S6620_STYLE"
S6620_STYLE="{\"zaklad\":{\"obrazek_pozadi\":\"$S6620_TALL\"}}"; s6620_page tall '{"sirka":"obsah"}' "$S6620_STYLE"
S6620_STYLE="{\"zaklad\":{\"obrazek_pozadi\":\"$S6620_BIG\",\"velikost_pozadi\":\"auto\"}}"; s6620_page auto '{"sirka":"obsah"}' "$S6620_STYLE"
sq "INSERT INTO ka_tridy (nazev, styl, css, zmeneno) VALUES ('s6620-photo', '{\"zaklad\":{\"obrazek_pozadi\":\"$S6620_BIG\"}}', '', '$(site_time)')" > /dev/null
S6620_STYLE='{"zaklad":{"odsazeni_y":"l"}}'; s6620_page class '{"sirka":"obsah"}' "$S6620_STYLE"; sq "UPDATE ka_stranky SET stavba = REPLACE(stavba, '\"id\":\"a6620\",', '\"id\":\"a6620\",\"tridy\":[\"s6620-photo\"],') WHERE seo_link = 's6620-class'" > /dev/null
S6620_VIDEO='{"sirka":"obsah","video":"media/2026/12/s6620.mp4"}'; s6620_page video "$S6620_VIDEO" '{}'; s6620_page plain '{"sirka":"obsah"}' '{}'
rm -f "$WORK"/web/storage/cache/stranky/*.html
# s6620_phone <path>: the phone's url() of the section, the preload href of a phone, whether that file exists – "none" when the phone has no rule of its own
s6620_phone() { curl -s -A "Mozilla/5.0 test" -o "$WORK/s6620" "$B$1"
  php -r '$h = (string) file_get_contents($argv[1]); preg_match("/@media \(max-width: 767px\) \{ #s-a6620 \{ background-image: [^}]*url\(\"([^\"]+)\"\); \}/", $h, $css);
    preg_match("/<link rel=\"preload\" as=\"image\" href=\"([^\"]+)\"(?: media=\"([^\"]+)\")? fetchpriority=\"high\">/", $h, $all);
    preg_match("/href=\"([^\"]+)\" media=\"\(max-width: 767px\)\"/", $h, $phone);
    echo ($css[1] ?? "none"), " ", ($phone[1] ?? (isset($all[1]) && !isset($all[2]) ? "all" : "-")), " ", isset($css[1]) && is_file($argv[2] . $css[1]) ? "file" : "no file";' -- "$WORK/s6620" "$WORK/web"; }
S6620_MID="/${S6620_BIG%.jpg}-1200.jpg"
expect "4.0.9: a phone's CSS and its preload name the 1200 px file of a 1600 px photo, which exists – the same from the page cache" "$(s6620_phone /s6620-big)|$(s6620_phone /s6620-big)" "$S6620_MID $S6620_MID file|$S6620_MID $S6620_MID file"
expect "4.0.9: a photo of 900 px has no smaller file – one preload for every width, no phone rule" "$(s6620_phone /s6620-small)" "none all no file"
expect "4.0.9: a portrait photo's variant is narrower than 1200 px (the longer side is measured) – the phone keeps the original" \
  "$(s6620_phone /s6620-tall)|$([ -f "$WORK/web/${S6620_TALL%.jpg}-1200.jpg" ] && echo variant)" "none all no file|variant"
expect "4.0.9: a background at its original size keeps the original file on a phone" "$(s6620_phone /s6620-auto)" "none all no file"
expect "4.0.9: the image of a shared class stays the original on a phone" "$(s6620_phone /s6620-class)|$(grep -c -- '-1200.jpg' "$WORK/s6620" || true)" "none - no file|0"
# language versions keep image/web.js on every page (hreflang – the browser language on the first visit): off for this check,
# as the full run has them on from an earlier section
S6620_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features -jazyky; rm -f "$WORK"/web/storage/cache/stranky/*.html
curl -s -A "Mozilla/5.0 test" -o "$WORK/s6620" "$B/s6620-video"
expect "4.0.9: a page with a section's background video keeps image/web.js (its pause button); a page without one does not" \
  "$(grep -c 'class="ka-video-pozadi"' "$WORK/s6620")|$(grep -c '/image/web.js' "$WORK/s6620")|$(curl -s -A "Mozilla/5.0 test" "$B/s6620-plain" | grep -c '/image/web.js' || true)" "1|1|0"
features --exact "$S6620_EXT"

sq "DELETE FROM ka_stranky WHERE seo_link LIKE 's6620-%'; DELETE FROM ka_tridy WHERE nazev = 's6620-photo'; DELETE FROM ka_media WHERE nazev = 's6620'" > /dev/null
rm -f "$WORK/web/${S6620_BIG%.jpg}"* "$WORK/web/${S6620_SMALL%.jpg}"* "$WORK/web/${S6620_TALL%.jpg}"* "$WORK/s6620" "$WORK"/web/storage/cache/stranky/*.html
