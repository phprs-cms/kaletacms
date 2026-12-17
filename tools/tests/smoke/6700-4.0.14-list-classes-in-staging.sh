echo "== 4.0.14: classes a Collection list names in its content count for the draft look and staged media (N315-1)"
# a group class field ("karta grp414", several names) and "value = class" lines; the drafts-only connection of 0530
S6700_PNG=$(php -r '$i = imagecreatetruecolor(40, 30); imagefill($i, 0, 0, imagecolorallocate($i, 20, 120, 200)); ob_start(); imagepng($i); echo base64_encode(ob_get_clean());')
mcp create_page '{"title":"List classes 414","slug":"list-classes-414","visible":true}' > /dev/null
S6700_PAGE=$(sq "SELECT ids FROM ka_stranky WHERE seo_link = 'list-classes-414'")
sq "UPDATE ka_stranky SET stavba = '{\"v\":1,\"deti\":[{\"id\":\"l414a\",\"typ\":\"sekce\",\"znacka\":\"section\",\"deti\":[{\"id\":\"l414b\",\"typ\":\"kolekce\",\"znacka\":\"div\",\"obsah\":{\"kolekce\":\"none414\",\"skupina_trida\":\"karta grp414\"},\"deti\":[]}]}]}', zobrazit = 1, show_on_publish = 0 WHERE ids = ${S6700_PAGE:-0}" > /dev/null
mcp_as "$DRAFT_TOKEN" save_classes '{"css":".grp414 { padding: 2rem }"}' > "$WORK/response"
curl -s -o "$WORK/list414.html" "$B/list-classes-414"
expect "4.0.14 N315-1: a drafts-only connection's new class named only in a published list's group classes waits in the draft look, the page has no CSS for it" \
  "$(sq "SELECT COUNT(*) FROM ka_tridy WHERE nazev = 'grp414'")|$(sq "SELECT hodnota LIKE '%grp414%' FROM ka_nastaveni WHERE promenna = 'look_draft'")|$(grep -c '\.grp414' "$WORK/list414.html")" "0|1|0"
S6700_BG=$(stage_upload staged-bg414.png "$S6700_PNG")
sq "INSERT INTO ka_tridy (nazev, styl, css, zmeneno) VALUES ('bg414', '{\"zaklad\":{\"obrazek_pozadi\":\"$S6700_BG\"}}', '', '$(site_time)');
  UPDATE ka_stranky SET stavba_koncept = '{\"v\":1,\"deti\":[{\"id\":\"l414c\",\"typ\":\"sekce\",\"znacka\":\"section\",\"deti\":[{\"id\":\"l414d\",\"typ\":\"kolekce\",\"znacka\":\"div\",\"obsah\":{\"kolekce\":\"none414\",\"trida_pole\":\"mesto\",\"tridy_hodnot\":\"Brno = bg414\"},\"deti\":[]}]}]}' WHERE ids = ${S6700_PAGE:-0}" > /dev/null
S6700_BEFORE=$(anon_code "$S6700_BG")
mcp publish_build "{\"id\":${S6700_PAGE:-0}}" > "$WORK/response"
expect "4.0.14: publishing a build whose list names a class only in its value lines makes the class's waiting background public" \
  "$S6700_BEFORE|$(sq "SELECT stavba LIKE '%bg414%' FROM ka_stranky WHERE ids = ${S6700_PAGE:-0}")|$(anon_code "$S6700_BG")|$(sq "SELECT staged_at IS NULL FROM ka_media WHERE obr_poloha = '$S6700_BG'")" "404|1|200|1"
