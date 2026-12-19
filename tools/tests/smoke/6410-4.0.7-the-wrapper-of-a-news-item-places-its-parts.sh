echo "== 4.0.7: the News item wrapper places the title, date, category and cover itself; Page content without the header"
background_jobs hold
# own wrappers, language, category, cover and news; the wrappers and settings of earlier sections wait and come back at the end
S6410_KEYS="'extensions', 'additional_languages', 'news_slug', 'url_slash', 'markdown_news', 'indexing', 'maintenance', 'addons_enabled'"
sq "DROP TABLE IF EXISTS ka_s6410_set, ka_s6410_news; CREATE TABLE ka_s6410_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ($S6410_KEYS);
  DELETE FROM ka_nastaveni WHERE promenna IN ('news_slug', 'url_slash', 'markdown_news', 'maintenance');
  UPDATE ka_casti SET varianta = CONCAT('s6410-', typ) WHERE varianta = '' AND jazyk IN ('', 'en')" > /dev/null
setting indexing 1; setting additional_languages en; features +novinky +poptavky +jazyky
S6410_SRC=$(app_db_php '$image = imagecreatetruecolor(1500, 1000); imagefill($image, 0, 0, imagecolorallocate($image, 20, 90, 160)); $file = sys_get_temp_dir() . "/s6410-" . getmypid(); imagejpeg($image, $file, 85);
  $saved = Kaleta\Core\Images::saveFile($file, "s6410-cover.jpg"); unlink($file); $db->insert("media", ["nazev" => "Dva tučňáci S6410", "datum" => Kaleta\Core\Clock::now()] + $saved); echo $saved["obr_poloha"];')
S6410_CAT=$(sq "INSERT INTO ka_kategorie (nazev, popis, seo_link, jazyk) VALUES ('Zprávy & S6410', '', 'zpravy-s6410', ''); SELECT LAST_INSERT_ID()")
S6410_CAT_EN=$(sq "INSERT INTO ka_kategorie (nazev, popis, seo_link, jazyk, preklad_z) VALUES ('Reports S6410', '', 'reports-s6410', 'en', $S6410_CAT); SELECT LAST_INSERT_ID()")
# s6410_news <slug> <title> <language> <category> <cover> <visible>
s6410_news() { app_db_php '$db->insert("novinky", ["seo_link" => $a[0], "titulek" => $a[1], "jazyk" => $a[2], "tema" => (int) $a[3], "obrazek" => $a[4], "obrazek_popis" => $a[4] === "" ? "" : "Popisek S6410", "visible" => (int) $a[5], "datum" => "2026-03-05 10:00:00", "uvod" => "<p>Perex S6410</p>", "text" => "<p>Telo S6410</p>"]);' "$@"; }
s6410_news s6410-a 'Tom & "Jerry" S6410' '' "$S6410_CAT" "$S6410_SRC" 1
s6410_news s6410-b 'Bez fotky S6410' '' "$S6410_CAT" '' 1
s6410_news s6410-en 'Item S6410' en "$S6410_CAT_EN" "$S6410_SRC" 1
s6410_news s6410-draft 'Koncept S6410' '' "$S6410_CAT" "$S6410_SRC" 0
s6410_fresh() { app_db_php 'Kaleta\Core\PageCache::clear();'; }
# s6410_get <path> [curl option …]: the page into $WORK/s6410, not from the page cache
s6410_get() { s6410_fresh; curl -s -A "Mozilla/5.0 test" -o "$WORK/s6410" "${@:2}" "$B$1"; }
# s6410_has <text> …: how many times each is on the page
s6410_has() { php -r '$h = file_get_contents($argv[1]); echo implode(" ", array_map(fn ($t) => substr_count($h, $t), array_slice($argv, 2)));' -- "$WORK/s6410" "$@"; }
s6410_text_of() { mcp_text; cp "$WORK/text" "$WORK/s6410"; } # the answer of an MCP tool for s6410_has
# s6410_part <type> <language> <children as JSON>: the published part
s6410_part() { app_db_php '$db->run("DELETE FROM {casti} WHERE typ = ? AND jazyk = ? AND varianta = ?", [$a[0], $a[1], ""]); [$build, $errors] = Kaleta\Builder\Build::sanitize(["v" => 1, "deti" => json_decode($a[2], true, 64, JSON_THROW_ON_ERROR)]);
  if ($errors !== []) { echo json_encode($errors); } $db->insert("casti", ["typ" => $a[0], "jazyk" => $a[1], "varianta" => "", "stavba" => json_encode($build, JSON_UNESCAPED_UNICODE), "zmeneno" => Kaleta\Core\Clock::now()]);' "$@"; }
S6410_OFF='{"id":"cont","typ":"obsah"}'; S6410_ON='{"id":"cont","typ":"obsah","obsah":{"bez_zahlavi":true}}'
s6410_head() { printf '{"id":"%s","typ":"nadpis","znacka":"%s","obsah":{"text":"%s"}}' "$1" "$2" "$3"; }

# a wrapper without the placeholders and the switch: the news item as it is, unknown tokens untouched, a "filled" condition on a field it does not have never met
s6410_part novinka '' "[$(s6410_head h1x h2 'Pod {{author}} {{s6410_neznamy}}'),{\"id\":\"cond\",\"typ\":\"nadpis\",\"znacka\":\"h2\",\"obsah\":{\"text\":\"Podminka\"},\"podminky\":{\"vyplneno\":[\"author\"]}},$S6410_OFF]"
s6410_get /novinky/s6410-a
expect "4.0.7: a wrapper that places nothing leaves the news item whole: its date line, h1 and cover, the tokens as written, no filled condition met" \
  "$(s6410_has '<h1' 'class="novinka-info"' 'class="novinka-obrazek"' 'Pod {{author}} {{s6410_neznamy}}' 'Podminka')" "1 1 1 1 0"
# nothing but a condition on the cover or the category: it reads the news item, which stays whole
s6410_cond() { printf '{"id":"%s","typ":"nadpis","znacka":"h2","obsah":{"text":"%s"},"podminky":{"vyplneno":["%s"]}}' "$@"; }
s6410_part novinka '' "[$(s6410_cond cond 'Ma obrazek' image),$(s6410_cond ccat 'Ma kategorii' kategorie),$S6410_OFF]"
s6410_get /novinky/s6410-a; S6410_FILLED=$(s6410_has 'Ma obrazek' 'Ma kategorii' '<h1' 'class="novinka-obrazek"'); s6410_get /novinky/s6410-b
expect "4.0.7: shown only when filled works without any placeholder and switch – with a cover, without one, with a category" "$S6410_FILLED|$(s6410_has 'Ma obrazek' 'Ma kategorii' '<h1')" "1 1 1 1|0 1 1"

# every placeholder, English and Czech
S6410_WRAP="[$(s6410_head ttl h1 '{{title}}'),{\"id\":\"meta\",\"typ\":\"text\",\"obsah\":{\"html\":\"<p>D:{{date}} K:<a href=\\\"{{category_url}}\\\">{{category}}</a> N:{{author}} {{s6410_neznamy}}</p>\"}},{\"id\":\"pict\",\"typ\":\"obrazek\",\"obsah\":{\"src\":\"{{image}}\",\"popisek\":\"{{image_caption}}\"}},{\"id\":\"cond\",\"typ\":\"nadpis\",\"znacka\":\"h2\",\"obsah\":{\"text\":\"Ma obrazek\"},\"podminky\":{\"vyplneno\":[\"image\"]}},$S6410_ON]"
s6410_part novinka '' "$S6410_WRAP"; s6410_get /novinky/s6410-a
expect "4.0.7: the wrapper prints the title once, as the only h1; the header and cover of the item are gone, its lead and text stay" \
  "$(grep -o '<h1[^>]*>[^<]*</h1>' "$WORK/s6410" | sed 's/<h1[^>]*>/<h1>/')|$(s6410_has '<h1' 'class="novinka-info"' 'class="novinka-obrazek"' 'class="perex"><p>Perex S6410' 'Telo S6410</p>' '{{title}}')" '<h1>Tom &amp; &quot;Jerry&quot; S6410</h1>|1 0 0 1 1 0'
expect "4.0.7: the date as the site writes it, the category with its address; what is no placeholder of a news item stays" \
  "$(s6410_has "D:$(app_db_php 'echo format_date("2026-03-05 10:00:00");') K:<a href=\"/novinky/kategorie/zpravy-s6410\">Zprávy &amp; S6410</a> N:{{author}} {{s6410_neznamy}}")|$(curl -s -o /dev/null -w '%{http_code}' "$B/novinky/kategorie/zpravy-s6410")" "1|200"
S6410_IMG=$(grep -o "<img [^>]*$(basename "$S6410_SRC" .jpg)[^>]*>" "$WORK/s6410" | head -1)
expect "4.0.7: the cover has its description, its variants, its size and loads first; its caption is the one of the news item; the condition on a cover is met" \
  "$(grep -c 'alt="Dva tučňáci S6410"' <<<"$S6410_IMG" || true)|$(grep -c 'srcset="[^"]*640w[^"]*1500w' <<<"$S6410_IMG" || true)|$(grep -c ' width="1500" height="1000"' <<<"$S6410_IMG" || true)|$(grep -c 'fetchpriority="high"' <<<"$S6410_IMG" || true)|$(grep -c 'loading="lazy"' <<<"$S6410_IMG" || true)|$(s6410_has '>Popisek S6410' 'Ma obrazek')" "1|1|1|1|0|1 1"
expect "4.0.7: structured data and the share preview keep the title and the cover" \
  "$(php -r 'echo (int) (preg_match("~\"headline\":\"Tom (&|\\\\u0026) ~", file_get_contents($argv[1])) === 1);' -- "$WORK/s6410")|$(grep -c 'property="og:title" content="Tom &amp; &quot;Jerry&quot; S6410' "$WORK/s6410" || true)|$(grep -o 'property="og:image" content="[^"]*"' "$WORK/s6410" | grep -c "$(basename "$S6410_SRC" .jpg)" || true)" "1|1|1"
s6410_fresh; curl -s -A "Mozilla/5.0 test" -o "$WORK/s6410-first" "$B/novinky/s6410-b"; curl -s -A "Mozilla/5.0 test" -o "$WORK/s6410" "$B/novinky/s6410-b"
expect "4.0.7: a news item without a cover has no image and no empty figure, the condition hides its element; the page cache keeps its own title" \
  "$(s6410_has '<h1' 'Bez fotky S6410</h1>' 'Ma obrazek' 'src=""' '<figure')|$(cmp -s "$WORK/s6410" "$WORK/s6410-first" && echo same)" "1 1 0 0 0|same"
s6410_part novinka '' "[$(s6410_head ttl h1 '{{nazev}}'),$(s6410_head dat h2 'K {{kategorie}} – {{kategorie_url}}'),{\"id\":\"pict\",\"typ\":\"obrazek\",\"obsah\":{\"src\":\"{{obrazek}}\",\"alt\":\"Vlastní popis\"}},$S6410_ON]"; s6410_get /novinky/s6410-a
expect "4.0.7: the same in Czech; an own description of the image wins" "$(s6410_has 'S6410</h1>' 'K Zprávy &amp; S6410 – /novinky/kategorie/zpravy-s6410' 'alt="Vlastní popis"' 'alt="Dva')" "1 1 1 0"

# the tokens of an add-on, in the wrapper and in the news item: each runs once in a view, also without the header of the item
mkdir -p "$WORK/web/extensions/scounter" && printf '%s' '{"name":"Counter","class":"SCounter\\Ext","requires":{"api":1}}' > "$WORK/web/extensions/scounter/extension.json"
printf '%s\n' '<?php namespace SCounter; final class Ext implements \Kaleta\Extension\ExtensionInterface { public function register(\Kaleta\Extension\Api $api): void { $api->token("calls", function (array $a): string { file_put_contents(KALETA_ROOT . "/storage/s6410-calls", "x", FILE_APPEND); return "Counted"; }); } }' > "$WORK/web/extensions/scounter/Extension.php"
setting addons_enabled scounter; sq "UPDATE ka_novinky SET text = '<p>Telo {{ext.scounter.calls}}</p>' WHERE seo_link = 's6410-b'" > /dev/null
s6410_part novinka '' "[$(s6410_head ttl h1 '{{title}}'),$(s6410_head tok h2 'Obalka {{ext.scounter.calls}}'),$S6410_ON]"; rm -f "$WORK/web/storage/s6410-calls"; s6410_get /novinky/s6410-b
expect "4.0.7: the token of an add-on is filled in the wrapper and in the news item, once each" "$(s6410_has 'Telo Counted' 'Obalka Counted' '<h1')|$(cat "$WORK/web/storage/s6410-calls" 2>/dev/null)" "1 1 1|xx"
sq "DELETE FROM ka_nastaveni WHERE promenna = 'addons_enabled'" > /dev/null; rm -rf "$WORK/web/extensions/scounter" "$WORK/web/storage/s6410-calls"

# the additional language: its wrapper, its date and its category address
s6410_part novinka en "$S6410_WRAP"; s6410_get /en/news/s6410-en
S6410_LINK=$({ grep -o 'K:<a href="[^"]*"' "$WORK/s6410" || true; } | sed 's/.*href="//; s/"//')
expect "4.0.7: English – the title, the date as its own view writes it, the category at an address that answers" \
  "$(s6410_has 'Item S6410</h1>' '>Reports S6410</a>' 'D:5. 3. 2026' 'D:')|$(curl -sL -o /dev/null -w '%{http_code}' "$B$S6410_LINK")|$(grep -c '^/en/' <<<"$S6410_LINK" || true)" "1 1 0 1|200|1"

# what else is on the page: the header, the footer, a pop-up, a component, a collection list, a button and a form
s6410_part hlavicka '' "[{\"id\":\"hsec\",\"typ\":\"sekce\",\"znacka\":\"header\",\"deti\":[$(s6410_head htx h2 'HLAVICKA {{title}}')]}]"
s6410_part paticka '' "[{\"id\":\"fsec\",\"typ\":\"sekce\",\"znacka\":\"footer\",\"deti\":[$(s6410_head ftx h2 'PATICKA {{nazev}}')]}]"
S6410_POP=$(sq "INSERT INTO ka_popupy (nazev, adresa, spoustec, hodnota, pravidla, stavba, aktivni) VALUES ('s6410', 's6410', 'cas', 5, '{\"kde\":\"vse\"}', '{\"v\":1,\"deti\":[$(s6410_head ptx h2 'OKNO {{title}}')]}', 1); SELECT LAST_INSERT_ID()")
S6410_COMP=$(sq "INSERT INTO ka_komponenty (nazev, vlastnosti, stavba) VALUES ('s6410', '[{\"klic\":\"headline\",\"popisek\":\"H\",\"typ\":\"text\",\"vychozi\":\"\"}]', '{\"v\":1,\"deti\":[$(s6410_head ctx h1 'KOMP {{headline}} {{title}}')]}'); SELECT LAST_INSERT_ID()")
S6410_COLL=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole) VALUES ('S6410', 's6410-tym', '[]'); SELECT LAST_INSERT_ID()")
sq "INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit) VALUES ($S6410_COLL, 'Polozka S6410', 'polozka-s6410', '{}', '$(site_time)', 1)" > /dev/null
S6410_LIST="{\"id\":\"list\",\"typ\":\"kolekce\",\"obsah\":{\"kolekce\":\"s6410-tym\"},\"deti\":[$(s6410_head ltx h3 'SEZNAM {{nazev}} {{title}}')]}"
S6410_FORM='{"id":"form","typ":"formular","obsah":{"nazev":"S6410","pole":[{"typ":"text","popisek":"Jmeno","povinne":false},{"typ":"skryte","popisek":"Clanek","hodnota":"{{title}}"},{"typ":"skryte","popisek":"Zdroj","hodnota":"vlastni-s6410"}]}}'
s6410_part novinka '' "[{\"id\":\"comp\",\"typ\":\"komponenta\",\"obsah\":{\"komponenta\":$S6410_COMP,\"hodnoty\":{\"headline\":\"{{title}}\"}}},$S6410_LIST,{\"id\":\"butt\",\"typ\":\"tlacitko\",\"obsah\":{\"text\":\"Vice: {{category}}\",\"odkaz\":\"{{category_url}}\"}},$S6410_FORM,$S6410_ON]"
s6410_get /novinky/s6410-a
# s6410_after <word>: what follows the word up to the next tag, with the title of the news item shortened to T
s6410_after() { php -r 'preg_match("~" . $argv[2] . " ?([^<]*)<~", file_get_contents($argv[1]), $m); echo str_replace("Tom &amp; &quot;Jerry&quot; S6410", "T", trim($m[1] ?? "none"));' -- "$WORK/s6410" "$1"; }
expect "4.0.7: the header, the footer and a pop-up never get the values of the news item" "$(s6410_after HLAVICKA)|$(s6410_after PATICKA)|$(s6410_after OKNO)" "{{title}}|{{nazev}}|{{title}}"
expect "4.0.7: a component gets the title through its property only; the items of a collection list keep their own {{nazev}}; a button links to the category" \
  "$(s6410_after KOMP)|$(s6410_after SEZNAM)|$(grep -c 'href="/novinky/kategorie/zpravy-s6410"[^>]*>.*Vice: Zprávy &amp; S6410' "$WORK/s6410" || true)" "T|Polozka S6410|1"
S6410_SOURCE=$(grep -o 'name="zdroj" value="[^"]*"' "$WORK/s6410" | head -1 | sed 's/.*value="//; s/"//'); read -r S6410_TIME S6410_SIGN <<< "$(form_signature "formular|$S6410_SOURCE|form")"; sq "DELETE FROM ka_kontrola_ip WHERE typ IN ('formular', 'form_sent')" > /dev/null
S6410_SENT=$(curl -s -o /dev/null -w '%{redirect_url}' -X POST "$B/form" -d "zdroj=$S6410_SOURCE" -d prvek=form -d zpet=/novinky/s6410-a -d "as_cas=$S6410_TIME" -d "as_podpis=$S6410_SIGN" -d p0=Eva --data-urlencode 'p1=Tom & "Jerry" S6410')
expect "4.0.7: a form tells which news item it was sent from; its other hidden value stays out of the page and arrives too" \
  "$(s6410_has 'name="p1" value="Tom &amp; &quot;Jerry&quot; S6410"' 'vlastni-s6410')|$(grep -c 'result=ok' <<<"$S6410_SENT" || true)|$(app_db_php 'echo implode(",", array_column(json_decode((string) $db->value("SELECT data FROM {poptavky} WHERE formular = ? ORDER BY idp DESC LIMIT 1", ["S6410"]), true) ?: [], 1));')" '1 0|1|Eva,Tom & "Jerry" S6410,vlastni-s6410'
sq "DELETE FROM ka_popupy WHERE idpp = ${S6410_POP:-0}; DELETE FROM ka_komponenty WHERE idm = ${S6410_COMP:-0}; DELETE FROM ka_kolekce_polozky WHERE idk = ${S6410_COLL:-0}; DELETE FROM ka_kolekce WHERE idk = ${S6410_COLL:-0};
  DELETE FROM ka_poptavky WHERE formular = 'S6410'; DELETE FROM ka_casti WHERE typ IN ('hlavicka', 'paticka') AND varianta = ''" > /dev/null

# the switch means nothing in the other wrappers
s6410_part vypis '' "[$(s6410_head vtx h2 'VYPIS {{title}}'),$S6410_ON]"; s6410_part nenalezeno '' "[$(s6410_head ntx h2 'NENI {{title}}'),$S6410_ON]"
s6410_get /novinky; S6410_HEADS=$(s6410_has '<h1' 'VYPIS {{title}}'); s6410_get /neexistuje-s6410
expect "4.0.7: the news list and the page not found keep their h1 and their tokens with the switch on" "$S6410_HEADS|$(s6410_has '<h1' 'NENI {{title}}')" "1 1|1 1"
sq "DELETE FROM ka_casti WHERE typ IN ('vypis', 'nenalezeno') AND varianta = ''" > /dev/null

# editing on the site, the plain text, a news item that is not out yet
s6410_part novinka '' "$S6410_WRAP"; s6410_get '/novinky/s6410-a?edit=text' -b "$JAR"
expect "4.0.7: Edit here still offers the title; the plain text of a news item has its title and text" \
  "$(s6410_has 'name="titulek" value="Tom &amp; &quot;Jerry&quot; S6410"')|$(curl -s -o "$WORK/s6410" "$B/novinky/s6410-a.md"; s6410_has '# Tom & "Jerry" S6410' 'Telo S6410')" "1|1 1"
S6410_KEY=$(app_db_settings_php 'echo Kaleta\Front\NewsRepository::class;'); s6410_get '/novinky/s6410-draft?preview=1' -b "$JAR"
expect "4.0.7: a news item that is not out yet shows in the same wrapper to its editor, a visitor gets 404" "$(s6410_has 'Koncept S6410</h1>' '<h1' 'class="novinka-info"')|$(curl -s -o /dev/null -w '%{http_code}' "$B/novinky/s6410-draft?preview=1")" "1 1 0|404"

# MCP: the English names, the check, the preview address, the schema, build_from_html
s6410_save() { mcp save_build "{\"part\":\"news_item\",\"build\":{\"v\":1,\"children\":[$1{\"id\":\"cont\",\"type\":\"page_content\",\"content\":{\"without_header\":true}}]}}" > "$WORK/response"; s6410_text_of; }
s6410_save ''; S6410_MISSING=$(s6410_has 'no main heading (h1) of the wrapper holds {{title}}'); s6410_save '{"type":"heading","tag":"h1","content":{"text":"{{title}}"}},'
S6410_URL=$(php -r 'preg_match("~https?://[^\"]*preview_key=[^\"]*~", file_get_contents($argv[1]), $m); echo $m[0] ?? "";' -- "$WORK/s6410")
expect "4.0.7 MCP: without {{title}} in an h1 the save warns in English, with it there is no such finding" "$S6410_MISSING|$(s6410_has 'main heading')" "1|0"
mcp save_build '{"part":"news_item","build":{"v":1,"children":[{"type":"heading","tag":"h2","content":{"text":"Photo"},"conditions":{"filled":["image"]}},{"type":"page_content"}]}}' > "$WORK/response"
s6410_text_of; S6410_KNOWN=$(s6410_has 'preview_key=' 'never show' | sed 's/^[1-9][0-9]*/saved/'); s6410_save '{"type":"heading","tag":"h1","content":{"text":"{{title}}"}},'
expect "4.0.7 MCP: a condition on the cover alone is not reported as one that never shows" "$S6410_KNOWN" "saved 0"
expect "4.0.7 MCP: the preview opens a news item in the draft wrapper, for whoever has the link" "$(grep -c '/novinky/[a-z0-9-]*?part=novinka&build=koncept&preview_key=' <<<"$S6410_URL" || true)|$(curl -sL -o "$WORK/s6410" "$S6410_URL"; s6410_has '<h1' 'class="novinka-info"')" "1|1 0"
mcp get_build '{"part":"news_item"}' > "$WORK/response"; s6410_text_of; S6410_GOT=$(s6410_has '"without_header":true'); mcp builder_schema '{}' > "$WORK/response"; s6410_text_of
expect "4.0.7 MCP: the switch reads back; the schema tells about the placeholders and the switch" "$S6410_GOT|$(s6410_has '{{title}}' 'without_header' | tr ' ' '\n' | grep -c '^[1-9]')" "1|2"
mcp build_from_html '{"part":"news_item","html":"<section><h1>{{title}}</h1><p>{{date}} <a href=\"{{category_url}}\">{{category}}</a></p><img src=\"{{image}}\" alt=\"\"></section>"}' > "$WORK/response"
s6410_text_of; mcp get_build '{"part":"news_item"}' > "$WORK/response"; cat "$WORK/s6410" > "$WORK/s6410-first"; s6410_text_of; cat "$WORK/s6410-first" >> "$WORK/s6410"
expect "4.0.7 MCP: build_from_html keeps the placeholders in the text, the link and the image" "$(s6410_has '"text":"{{title}}"' '{{date}}' '{{category_url}}' '"src":"{{image}}"' | tr ' ' '\n' | grep -c '^[1-9]')" "4"

# the audit, the builder and the sample of a site without news
s6410_part novinka '' "[$S6410_ON]"; mcp site_audit '{}' > "$WORK/response"; s6410_text_of
expect "4.0.7: the site audit reports the published wrapper without a title" "$(s6410_has 'holds {{title}}')" "1"
sq "CREATE TABLE ka_s6410_news AS SELECT idc FROM ka_novinky WHERE visible = 1; UPDATE ka_novinky SET visible = 0;
  UPDATE ka_casti SET stavba_koncept = '{\"v\":1,\"deti\":[$(s6410_head ttl h1 '{{title}}'),{\"id\":\"cont\",\"typ\":\"obsah\",\"znacka\":\"div\",\"obsah\":{\"bez_zahlavi\":true}}]}' WHERE typ = 'novinka' AND jazyk = '' AND varianta = ''" > /dev/null
admin_page 'module=parts&action=builder&type=novinka&language=' > /dev/null; cp "$WORK/response" "$WORK/s6410"; S6410_BUILDER=$(s6410_has 'novinky/ukazka' 'image_caption' | tr ' ' '\n' | grep -c '^[1-9]')
s6410_get '/novinky/ukazka?part=novinka&build=koncept&editor=1' -b "$JAR"
expect "4.0.7: without any news the builder opens a sample, with the placeholders to choose from; a visitor gets 404" \
  "$S6410_BUILDER|$(grep -o '<h1[^>]*>[^<]*</h1>' "$WORK/s6410" | sed 's/<h1[^>]*>/<h1>/')|$(curl -s -o /dev/null -w '%{http_code}' "$B/novinky/ukazka?part=novinka&build=koncept") $(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' "$B/novinky/ukazka")" "2|<h1>[Titulek]</h1>|404 404"
sq "UPDATE ka_novinky SET visible = 1 WHERE idc IN (SELECT idc FROM ka_s6410_news)" > /dev/null
admin_page 'module=parts&action=builder&type=vypis&language=' > /dev/null; cp "$WORK/response" "$WORK/s6410"; S6410_OTHER=$(s6410_has '"bez_zahlavi":{"typ"')
admin_page 'module=parts&action=builder&type=novinka&language=' > /dev/null; cp "$WORK/response" "$WORK/s6410"
expect "4.0.7: only the News item wrapper offers the switch in the builder" "$S6410_OTHER|$(s6410_has '"bez_zahlavi":{"typ"')" "0|1"

sq "DELETE FROM ka_casti WHERE varianta = '' AND jazyk IN ('', 'en'); UPDATE ka_casti SET varianta = '' WHERE varianta = CONCAT('s6410-', typ);
  DELETE FROM ka_novinky WHERE seo_link LIKE 's6410-%'; DELETE FROM ka_kategorie WHERE idt IN ($S6410_CAT, $S6410_CAT_EN); DELETE FROM ka_media WHERE nazev = 'Dva tučňáci S6410';
  DELETE FROM ka_nastaveni WHERE promenna IN ($S6410_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_s6410_set; DROP TABLE ka_s6410_set, ka_s6410_news" > /dev/null
s6410_fresh; background_jobs resume
