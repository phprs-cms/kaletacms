echo "== 3.58 A: a background image from Media follows its focal point; update_media sets it, list_media shows it"
# A Media row with a focal point (no file is needed: the page's CSS only reads the row), a page whose section has it as background.
sq "INSERT INTO ka_media (vlastnik, nazev, obr_poloha, obr_width, obr_height, nahl_poloha, ohnisko, datum) VALUES
  (1, 'Hero s424', 'media/2026/11/hero-s424.jpg', 1600, 900, 'media/2026/11/hero-s424-nahled.jpg', '30% 40%', NOW()),
  (1, 'Logo s424', 'media/2026/11/logo-s424.svg', 0, 0, '', '', NOW())" > /dev/null
S424_IMG=$(sq "SELECT ido FROM ka_media WHERE obr_poloha = 'media/2026/11/hero-s424.jpg'")
S424_SVG=$(sq "SELECT ido FROM ka_media WHERE obr_poloha = 'media/2026/11/logo-s424.svg'")
mcp create_page '{"title":"Pozadí S424","slug":"pozadi-s424","content":"<p>Úvod</p>","visible":true}' > "$WORK/response"; S424_PAGE=$(mcp_value id)
mcp save_build "{\"id\":${S424_PAGE:-0},\"build\":{\"v\":1,\"children\":[
  {\"type\":\"section\",\"style\":{\"base\":{\"background_image\":\"media/2026/11/hero-s424.jpg\",\"min_height\":\"20rem\"}},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"Ohnisko s424\"}}]},
  {\"type\":\"section\",\"style\":{\"base\":{\"background_image\":\"media/2026/11/hero-s424.jpg\",\"background_position\":\"bottom right\",\"background_size\":\"pattern\"}},\"children\":[{\"type\":\"heading\",\"content\":{\"text\":\"Vzor s424\"}}]}]}}" > "$WORK/response"
S424_SAVE=$(grep -c 'isError' "$WORK/response" || true)
mcp publish_build "{\"id\":${S424_PAGE:-0}}" > /dev/null
s424_css() { curl -s "$B/pozadi-s424" -o "$WORK/s424-page"; grep -o 'background-position: [a-z0-9% ]*' "$WORK/s424-page" | tr '\n' '|'; }
expect "3.58 A: the page's style takes the focal point for the unset position; an explicit position and the pattern stay as chosen" \
  "$S424_SAVE|$(s424_css)|$(grep -c 'background-size: auto; background-repeat: repeat' "$WORK/s424-page")" "0|background-position: 30% 40%|background-position: bottom right||1"

mcp update_media "{\"id\":${S424_IMG:-0},\"focal_point\":\"70% 10%\"}" > "$WORK/response"
S424_CHANGED=$(mcp_value changed)
expect "3.58 A4: update_media sets the focal point; the cached page shows the new one at once (the save clears the page cache)" \
  "$S424_CHANGED|$(sq "SELECT ohnisko FROM ka_media WHERE ido = ${S424_IMG:-0}")|$(s424_css)" '["focal_point"]|70% 10%|background-position: 70% 10%|background-position: bottom right|'

mcp list_media '{"search":"s424"}' > "$WORK/response"
expect "3.58 A4: list_media names the focal point of an image that has one, and nothing for a file without" \
  "$(php -r '$r = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"], true); foreach ($r as $f) { echo $f["name"], "=", $f["focal_point"] ?? "-", ";"; }' -- "$WORK/response")" "Logo s424=-;Hero s424=70% 10%;"

S424_BAD=""
for S424_VALUE in '"120% 0%"' '"30% 40%; color: red"' '"left"' '30' 'null'; do
  mcp update_media "{\"id\":${S424_IMG:-0},\"focal_point\":$S424_VALUE}" > "$WORK/response"; S424_BAD="$S424_BAD$(grep -c '"isError":true' "$WORK/response" || true)"
done
mcp update_media "{\"id\":${S424_SVG:-0},\"focal_point\":\"10% 10%\"}" > "$WORK/response"; S424_BAD="$S424_BAD$(grep -c '"isError":true' "$WORK/response" || true)"
expect "3.58 A4: a value that is not \"x% y%\" in 0–100 is refused and changes nothing; an SVG or a file has no focal point" \
  "$S424_BAD|$(sq "SELECT CONCAT(ohnisko, '/', (SELECT ohnisko FROM ka_media WHERE ido = ${S424_SVG:-0})) FROM ka_media WHERE ido = ${S424_IMG:-0}")" "111111|70% 10%/"

mcp update_media "{\"id\":${S424_IMG:-0},\"focal_point\":\"\"}" > /dev/null
expect "3.58 A4: \"\" is the centre again – stored empty, the background back to the centre as before 3.58" \
  "$(sq "SELECT ohnisko FROM ka_media WHERE ido = ${S424_IMG:-0}")|$(s424_css)" "|background-position: center|background-position: bottom right|"

sq "DELETE FROM ka_stranky WHERE ids = ${S424_PAGE:-0}; DELETE FROM ka_media WHERE ido IN (${S424_IMG:-0}, ${S424_SVG:-0})" > /dev/null
