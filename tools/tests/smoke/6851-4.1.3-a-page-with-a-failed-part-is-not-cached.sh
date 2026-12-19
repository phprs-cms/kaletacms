echo "== 4.1.3: a page whose header or pop-ups could not be read is not kept in the page cache; the error log says which request"
T6851_LOG="$WORK/web/storage/log/chyby.log"; cp "$T6851_LOG" "$WORK/t6851-log" 2>/dev/null || : > "$WORK/t6851-log"
# the code of the home page and the number of pages in the cache after it
t6851_load() { curl -s -A "Mozilla/5.0 test" -o "$WORK/response" -w '%{http_code}/' "$B/"; { ls "$WORK/web/storage/cache/stranky" 2>/dev/null | grep -c '\.html$' || true; } | tr -d '\n'; }
# <table>: the load while the table is away and the pages it left in the cache
t6851_broken() { rm -f "$WORK"/web/storage/cache/stranky/*.html; sq "RENAME TABLE ka_$1 TO ka_t6851_kept" > /dev/null; t6851_load; sq "RENAME TABLE ka_t6851_kept TO ka_$1" > /dev/null; }
T6851_R="$(t6851_broken casti)|$(t6851_broken popupy)"
expect "4.1.3: the site parts, then the pop-ups cannot be read – the page is shown and not cached" "$T6851_R" "200/0|200/0"
expect "4.1.3: the next load is cached as always" "$(t6851_load)" "200/1"
expect "4.1.3: the log names the request of both failures" "$(grep 'PDOException' "$T6851_LOG" | grep -c 'GET / · Kaleta.*trace:' | sed 's/^[2-9]$/both/')" "both"
cp "$WORK/t6851-log" "$T6851_LOG"; rm -f "$WORK/t6851-log"
