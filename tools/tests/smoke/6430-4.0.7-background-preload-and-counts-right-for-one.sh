echo "== 4.0.7: the background image of a page's first section starts loading with the stylesheets; a count sentence is right for one"
H6430_PHOTO=$(app_db_php '$i = imagecreatetruecolor(1500, 1000); imagefill($i, 0, 0, imagecolorallocate($i, 40, 90, 60)); $f = sys_get_temp_dir() . "/h6430-" . getmypid(); imagejpeg($i, $f, 85);
  $saved = Kaleta\Core\Images::saveFile($f, "h6430.jpg"); unlink($f); $db->insert("media", ["nazev" => "h6430", "datum" => Kaleta\Core\Clock::now()] + $saved); echo $saved["obr_poloha"];')
H6430_BASE="{\"zaklad\":{\"obrazek_pozadi\":\"$H6430_PHOTO\"}}"; H6430_TEXT='{"id":"t6430","typ":"nadpis","znacka":"h2","obsah":{"text":"H6430"}}'
# h6430_section <id> <style> [more keys, as ,"tridy":["a"]] [children]
h6430_section() { printf '{"id":"%s","typ":"sekce","znacka":"section","obsah":{"sirka":"obsah"},"styl":%s%s,"deti":[%s]}' "$1" "$2" "${3:-}" "${4:-$H6430_TEXT}"; }
h6430_page() { sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('h6430-$1', 'H6430 $1', '', 0, 1, '{\"v\":1,\"deti\":[$2]}')" > /dev/null; }
# h6430_links <path>: the media and the file of every image preload; "other" = a file the CSS of the page does not name, "-" = the CSS has the photo of this section and nothing is preloaded, "no image" = it has not (a font or an image an earlier section left does not count)
h6430_links() { curl -s -A "Mozilla/5.0 test" -o "$WORK/h6430" "$B$1"
  php -r '$h = (string) file_get_contents($argv[1]); preg_match_all("/<link rel=\"preload\" as=\"image\" href=\"([^\"]+)\"(?: media=\"([^\"]+)\")? fetchpriority=\"high\">/", $h, $m, PREG_SET_ORDER);
    echo substr_count($h, "as=\"image\"") === count($m) ? "" : "malformed ", implode(", ", array_map(fn (array $l): string => ($l[2] ?? "all") . (str_contains($h, "url(\"" . $l[1] . "\")") ? "" : " other"), $m)) ?: (str_contains($h, "url(\"/" . $argv[2] . "\")") ? "-" : "no image");' -- "$WORK/h6430" "$H6430_PHOTO"; }
sq "INSERT INTO ka_tridy (nazev, styl, css, zmeneno) VALUES ('h6430-plain', '{\"zaklad\":{\"odsazeni_y\":\"l\"}}', 'letter-spacing: 1px;', '$(site_time)'), ('h6430-hides', '{\"mobil\":{\"zobrazeni\":\"none\"}}', '', '$(site_time)'),
  ('h6430-forces', '{}', 'background-image: none !important;', '$(site_time)'), ('h6430-photo', '$H6430_BASE', '', '$(site_time)')" > /dev/null
H6430_HERO=$(h6430_section a6430 "$H6430_BASE"); H6430_NONE=$(h6430_section b6430 '{}')
h6430_page hero "$H6430_HERO"; h6430_page second "$H6430_NONE,$H6430_HERO"
# styles and children with a comma stay in variables: bash 3.2 would expand their braces inside "$(…)"
H6430_STYLE="{\"zaklad\":{\"obrazek_pozadi\":\"$H6430_PHOTO\"},\"mobil\":{\"obrazek_pozadi\":\"${H6430_PHOTO%.jpg}-1200.jpg\"}}"; h6430_page phone "$(h6430_section a6430 "$H6430_STYLE")"
h6430_page condition "$(h6430_section a6430 "$H6430_BASE" ',"podminky":{"od":"2020-01-01"}')"
for H6430_CLASS in plain hides forces; do h6430_page "$H6430_CLASS" "$(h6430_section a6430 "$H6430_BASE" ",\"tridy\":[\"h6430-$H6430_CLASS\"]")"; done
h6430_page class "$(h6430_section a6430 '{}' ',"tridy":["h6430-photo"]')"
H6430_IMG="{\"id\":\"i6430\",\"typ\":\"obrazek\",\"znacka\":\"img\",\"obsah\":{\"src\":\"$H6430_PHOTO\",\"alt\":\"A\",\"priorita\":\"\"}}"; h6430_page image "$(h6430_section a6430 "$H6430_BASE" '' "$H6430_IMG")"
H6430_IMG="{\"id\":\"i6430\",\"typ\":\"obrazek\",\"znacka\":\"img\",\"obsah\":{\"src\":\"$H6430_PHOTO\",\"alt\":\"A\",\"priorita\":\"0\"}}"; h6430_page lazy "$(h6430_section a6430 "$H6430_BASE" '' "$H6430_IMG")"
H6430_IDK=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail, stavba, zmeneno) VALUES ('H6430', 'h6430-items', '[]', 1, '{\"v\":1,\"deti\":[$H6430_HERO]}', '$(site_time)'); SELECT LAST_INSERT_ID();")
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, datum) VALUES ($H6430_IDK, 'One', 'one', '{}', 1, '$(site_time)')" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
# 4.0.9: the photo is 1500 px wide, so a phone gets its 1200 px file (smoke 6620): three links whose conditions exclude each other
H6430_ALL="(min-width: 1024px), (min-width: 768px) and (max-width: 1023px), (max-width: 767px)"
expect "4.0.7: a page and an item page preload the image their first section shows, the same from the page cache" "$(h6430_links /h6430-hero)|$(h6430_links /h6430-hero)|$(h6430_links /h6430-items/one)" "$H6430_ALL|$H6430_ALL|$H6430_ALL"
expect "4.0.7: a phone with its own image gets that one; the conditions exclude each other" "$(h6430_links /h6430-phone)" "$H6430_ALL"
expect "4.0.7: nothing for a section lower down, with a display condition or with the image of a class; the home page has none" \
  "$(h6430_links /h6430-second)|$(h6430_links /h6430-condition)|$(h6430_links /h6430-class)|$(h6430_links /)" "-|-|-|no image"
expect "4.0.7: a class that only adds to the section changes nothing; one that hides it or forces a background stops the preload" "$(h6430_links /h6430-plain)|$(h6430_links /h6430-hides)|$(h6430_links /h6430-forces)" "$H6430_ALL|-|-"
expect "4.0.7: the first image of the page keeps its priority alone; an image left for later does not matter" "$(h6430_links /h6430-image)|$(grep -c 'fetchpriority="high"' "$WORK/h6430")|$(h6430_links /h6430-lazy)" "-|1|$H6430_ALL"
curl -s -b "$JAR" -c "$JAR" -A "Mozilla/5.0 test" -o "$WORK/h6430" "$B/h6430-hero?build=koncept&editor=1"
expect "4.0.7: the canvas of the builder has the section and no preload" "$(grep -c 'data-ka-id="a6430"' "$WORK/h6430")|$(grep -c 'as="image"' "$WORK/h6430" || true)" "1|0"

# Bookings with one request waiting
H6430_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +bookings
sq "DROP TABLE IF EXISTS ka_h6430_open; CREATE TABLE ka_h6430_open AS SELECT id FROM ka_bookings WHERE status = 'pending'; UPDATE ka_bookings SET status = 'declined' WHERE status = 'pending'" > /dev/null
H6430_SERVICE=$(sq "INSERT INTO ka_booking_services (name, duration_min, buffer_min, active, requires_confirmation) VALUES ('H6430', 60, 0, 1, 1); SELECT LAST_INSERT_ID();")
H6430_STAFF=$(sq "INSERT INTO ka_booking_staff (name, email, active) VALUES ('Person H6430', 'person-h6430@example.com', 1); SELECT LAST_INSERT_ID();")
sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, token_hash, created_at) VALUES ($H6430_SERVICE, $H6430_STAFF, '$(site_time '+5 days')', '$(site_time '+5 days +1 hour')', 'Customer H6430', 'h6430@example.com', 'pending', SHA2('token-h6430', 256), '$(site_time)')" > /dev/null
expect "4.0.7: the notice about waiting requests is right for one" "$(admin_page_as 'module=bookings')|$(response_has 'Žádosti čekající na vaši odpověď: 1.')" "200|1"
# the People list in English with one person not linked to an account
sq "DROP TABLE IF EXISTS ka_h6430_staff; CREATE TABLE ka_h6430_staff AS SELECT id FROM ka_booking_staff WHERE active = 1 AND id <> $H6430_STAFF; UPDATE ka_booking_staff SET active = 0 WHERE id <> $H6430_STAFF" > /dev/null
H6430_LANG=$(sq "SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'"); sq "UPDATE ka_uzivatele SET jazyk = 'en' WHERE user = 'admin'" > /dev/null
expect "4.0.7: the notice about people without an account is right for one" "$(admin_page_as 'module=bookings&action=staff')|$(response_has 'People not linked to an account: 1 –')" "200|1"
sq "UPDATE ka_uzivatele SET jazyk = '$H6430_LANG' WHERE user = 'admin'; UPDATE ka_booking_staff SET active = 1 WHERE id IN (SELECT id FROM ka_h6430_staff); DROP TABLE ka_h6430_staff" > /dev/null

sq "DELETE FROM ka_bookings WHERE service_id = $H6430_SERVICE; DELETE FROM ka_booking_staff WHERE id = $H6430_STAFF; DELETE FROM ka_booking_services WHERE id = $H6430_SERVICE;
  UPDATE ka_bookings SET status = 'pending' WHERE id IN (SELECT id FROM ka_h6430_open); DROP TABLE ka_h6430_open;
  DELETE FROM ka_kolekce_polozky WHERE idk = $H6430_IDK; DELETE FROM ka_kolekce WHERE idk = $H6430_IDK; DELETE FROM ka_stranky WHERE seo_link LIKE 'h6430-%'; DELETE FROM ka_tridy WHERE nazev LIKE 'h6430-%'; DELETE FROM ka_media WHERE nazev = 'h6430'" > /dev/null
features --exact "$H6430_EXT"
rm -f "$WORK/web/${H6430_PHOTO%.jpg}"* "$WORK/h6430" "$WORK"/web/storage/cache/stranky/*.html
