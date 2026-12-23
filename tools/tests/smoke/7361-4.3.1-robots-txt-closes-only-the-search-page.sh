echo "== 4.3.1: robots.txt closes the search page, not the pages whose address starts with the same letters"
S7361_INDEXING=$(setting_or_empty indexing); setting indexing 1; curl -s -o "$WORK/response" "$B/robots.txt"
expect "4.3.1: ordinary pages stay open, search results and the administration stay closed" "$(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $r = Kaleta\Core\WebImport::robots((string) file_get_contents($argv[1]));
  foreach (["/", "/hledani-uniku-vody", "/search-engine-optimisation", "/searches/a", "/hledani", "/hledani?q=x", "/hledani/", "/search", "/search?q=x", "/admin.php?module=news", "/a?preview=1"] as $p) { echo Kaleta\Core\WebImport::robotsAllow($r, "https://x.example" . $p) ? "+" : "-"; }' -- "$WORK/response")" "++++-------"
if [ -n "$S7361_INDEXING" ]; then setting indexing "$S7361_INDEXING"; else sq "DELETE FROM ka_nastaveni WHERE promenna = 'indexing'"; fi
