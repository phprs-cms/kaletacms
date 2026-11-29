echo "== 3.56 C2: migration_report – the news list's form from its wrapper, no fewer_images for a list, a tag list, news keep their exemption"
C5240_PORT=$((PORT + 10)); C5240_OLD="http://127.0.0.1:$C5240_PORT"
rm -rf "$WORK/old5240"; mkdir -p "$WORK/old5240/novinky/stitek/akce-s5240" "$WORK/old5240/novinky/prvni-s5240"
c5240_page() { printf '<!doctype html><html><head><title>%s</title></head><body><main><h1>%s</h1><p>Text stránky %s je dost dlouhý na to, aby ho čtení vzalo jako obsah stránky.</p><img src="/a.jpg"><img src="/b.jpg"><img src="/c.jpg">%s</main></body></html>' "$1" "$1" "$1" "${2:-}"; }
C5240_SIGNUP='<form action="/odber"><input type="email" name="email"><button>Odebírat</button></form>'
c5240_page "Novinky" "$C5240_SIGNUP" > "$WORK/old5240/novinky/index.html"
c5240_page "Akce" > "$WORK/old5240/novinky/stitek/akce-s5240/index.html"
c5240_page "První S5240" '<form action="/wp-comments-post.php"><input name="author"><textarea name="comment"></textarea></form>' > "$WORK/old5240/novinky/prvni-s5240/index.html"
{ printf '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'; for u in /novinky/ /novinky/stitek/akce-s5240/ /novinky/prvni-s5240/; do printf '<url><loc>%s%s</loc></url>' "$C5240_OLD" "$u"; done; printf '</urlset>'; } > "$WORK/old5240/sitemap.xml"
printf 'User-agent: *\nSitemap: %s/sitemap.xml\n' "$C5240_OLD" > "$WORK/old5240/robots.txt"
(cd "$WORK/old5240" && exec php -S "127.0.0.1:$C5240_PORT" > /dev/null 2>&1) & C5240_PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null "$C5240_OLD/" && break; sleep 0.3; done
c5240_field() { php -r '$r = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? "{}", true); echo is_array($r[$argv[2]] ?? null) ? json_encode($r[$argv[2]]) : ($r[$argv[2]] ?? "");' -- "$WORK/response" "$1"; }
c5240_report() { mcp migration_report "{\"url\":\"$C5240_OLD\"}" > "$WORK/response"; C5240_ID=$(c5240_field report_id)
  for i in $(seq 1 20); do [ "$(c5240_field phase)" = done ] && break; mcp migration_report "{\"report_id\":\"$C5240_ID\"}" > "$WORK/response"; done
  # every old address with its status and problem codes: /novinky=ok:form_missing;…
  php -r '$r = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? "{}", true); $o = [];
    foreach ($r["problems"] ?? [] as $p) { $o[$p["old"]] = $p["status"] . ":" . implode(",", array_column($p["problems"] ?? [], "code")); } ksort($o);
    echo implode(";", array_map(fn ($k, $v) => "$k=$v", array_keys($o), $o));' -- "$WORK/response" > "$WORK/c5240-rows"; }
# a news item and a tag on the new site (the old addresses keep their paths)
mcp create_category '{"name":"Zprávy S5240"}' > "$WORK/response"; C5240_CATEGORY=$(mcp_value id)
mcp create_news '{"title":"První S5240","category":"Zprávy S5240","text":"<p>Text první novinky S5240</p>","tags":"Akce S5240","publish":true}' > "$WORK/response"; C5240_NEWS=$(mcp_value id)
# a News list wrapper of an earlier section waits under another variant name and comes back at the end
sq "UPDATE ka_casti SET varianta = 's5240-kept' WHERE typ IN ('vypis', 'novinka') AND jazyk = '' AND varianta = ''" > /dev/null

# no form in the News list wrapper: the old list's sign-up form is missing; the list's three thumbnails are no fewer_images
c5240_report
C5240_ROWS=$(cat "$WORK/c5240-rows")
# the old post (three images, a comment form) against a text without images: fewer_images, never form_missing (comments are not moved)
expect "3.56 C2: without a wrapper form the old list's form is missing, without fewer_images for the list; the tag list resolves; the news item keeps its exemption" \
  "$(echo "$C5240_ROWS" | grep -o '/novinky=[^;]*')|$(echo "$C5240_ROWS" | grep -c 'akce-s5240=' || true)|$(echo "$C5240_ROWS" | grep -o '/novinky/prvni-s5240=[^;]*')" \
  "/novinky=ok:form_missing|0|/novinky/prvni-s5240=ok:fewer_images"

# the published News list wrapper holds a form: the list's form is not missing any more
sq "INSERT INTO ka_casti (typ, jazyk, varianta, stavba, stavba_koncept, zmeneno) VALUES ('vypis', '', '', '{\"v\":1,\"deti\":[{\"id\":\"o5240\",\"typ\":\"obsah\",\"znacka\":\"div\",\"obsah\":{}},{\"id\":\"f5240\",\"typ\":\"formular\",\"znacka\":\"form\",\"obsah\":{}}]}', NULL, NOW())" > /dev/null
# the news item's lead image and an image of the News item wrapper count: 2 of the old 3 is not "fewer than half"
sq "UPDATE ka_novinky SET obrazek = 'media/s5240.jpg' WHERE idc = ${C5240_NEWS:-0}; INSERT INTO ka_casti (typ, jazyk, varianta, stavba, zmeneno) VALUES ('novinka', '', '', '{\"v\":1,\"deti\":[{\"id\":\"o5241\",\"typ\":\"obsah\",\"znacka\":\"div\",\"obsah\":{}},{\"id\":\"i5241\",\"typ\":\"obrazek\",\"znacka\":\"figure\",\"obsah\":{\"src\":\"media/s5241.jpg\"}}]}', NOW())" > /dev/null
c5240_report
expect "3.56 C2: a form in the published News list wrapper answers the old list's form; the lead image and the wrapper's image count for a news item" \
  "$(grep -c '/novinky=\|/novinky/prvni-s5240=' "$WORK/c5240-rows" || true)|$(c5240_field summary | php -r 'echo json_decode(stream_get_contents(STDIN), true)["missing"] ?? "?";')" "0|0"

kill "$C5240_PID" 2>/dev/null || true; C5240_PID=
sq "DELETE FROM ka_casti WHERE typ IN ('vypis', 'novinka') AND jazyk = '' AND varianta = ''; UPDATE ka_casti SET varianta = '' WHERE typ IN ('vypis', 'novinka') AND jazyk = '' AND varianta = 's5240-kept'" > /dev/null
mcp trash_news "{\"id\":${C5240_NEWS:-0}}" > /dev/null; sq "DELETE FROM ka_stitky WHERE seo_link = 'akce-s5240'" > /dev/null
mcp delete_category "{\"id\":${C5240_CATEGORY:-0}}" > /dev/null
