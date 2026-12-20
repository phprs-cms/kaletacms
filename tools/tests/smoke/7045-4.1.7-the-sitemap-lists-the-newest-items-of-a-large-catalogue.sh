echo "== 4.1.7: the sitemap lists a large catalogue up to the 50,000 addresses a file may hold – the newest items, never at the cost of pages"
S7045_CACHE=$(setting_stored page_cache); setting page_cache 0
mcp create_collection '{"name":"Katalog S7045","slug":"katalog-s7045","item_pages":true,"fields":[{"label":"Cena","type":"text"}]}' > /dev/null
S7045_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'katalog-s7045'")
s7045_items() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $db = Kaleta\Core\App::boot()->db(); $now = Kaleta\Core\Clock::now();
  foreach (array_chunk(range((int) $argv[2], (int) $argv[3]), 2500) as $part) { $db->run("INSERT INTO {kolekce_polozky} (idk, nazev, seo_link, data, zobrazit, jazyk, datum) VALUES "
    . implode(",", array_map(fn (int $n): string => "($argv[1], \"V $n\", \"vyrobek-$n\", \"{}\", 1, \"\", \"$now\")", $part))); }' -- "$S7045_IDK" "$1" "$2"); }
s7045_map() { curl -s -m 60 -o "$WORK/s7045.xml" "$B/sitemap.xml"; }
s7045_has() { for s7045_path in "$@"; do printf '%s' "$(grep -c "$s7045_path</loc>" "$WORK/s7045.xml" || true)"; done; }
s7045_map; S7045_OTHERS=$(grep -c '<loc>' "$WORK/s7045.xml"); S7045_PAGES=$(grep '<loc>' "$WORK/s7045.xml" | grep -vc '<priority>0.5')
s7045_items 1 5003; s7045_map
expect "4.1.7: all 5,003 items are there, the first and the last" "$(($(grep -c '<loc>' "$WORK/s7045.xml") - S7045_OTHERS))|$(s7045_has /vyrobek-1 /vyrobek-5003)" "5003|11"
s7045_items 5004 50010; s7045_map
expect "4.1.7: a catalogue over the limit – 50,000 addresses, the newest item in, the oldest out, every page and listing kept" \
  "$(grep -c '<loc>' "$WORK/s7045.xml")|$(s7045_has /vyrobek-50010 /vyrobek-1)|$(grep '<loc>' "$WORK/s7045.xml" | grep -vc '<priority>0.5')|$(tail -1 "$WORK/s7045.xml")" "50000|10|$S7045_PAGES|</urlset>"
sq "DELETE FROM ka_kolekce_polozky WHERE idk = $S7045_IDK" > /dev/null; mcp delete_collection '{"collection":"katalog-s7045","confirm":true}' > /dev/null
setting page_cache "$S7045_CACHE"; rm -f "$WORK/s7045.xml"
