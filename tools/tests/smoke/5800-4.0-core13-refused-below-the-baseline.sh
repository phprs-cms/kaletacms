echo "== 4.0 CORE-13: a database below the baseline (or with an unfinished 3.x data migration) is refused – the site, the administration, MCP"
# 3.51's smoke 4795 (a site one version behind migrates before it serves) is gone with the migrations up to the baseline
C13_DONE=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'data_migrations'")
C13_VERSION=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")
C13_PROBE=$(sq "SELECT IFNULL((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_probe'), '')")
c13_code() { curl -s -o "$WORK/response" -w '%{http_code}' -A "${2:-Mozilla/5.0 c13}" "$B$1"; } # c13_code <path> [user agent]
c13_mcp() { curl -s -X POST "$B/mcp" -H 'Content-Type: application/json' --data-binary '{"jsonrpc":"2.0","id":7,"method":"tools/list"}' | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo ($r["id"] ?? "-") . "|" . ($r["error"]["code"] ?? "-") . "|" . (int) str_contains((string) ($r["error"]["message"] ?? ""), "Install the newest Kaleta 3.x first");'; }
expect "4.0 CORE-13: at the baseline the site and the administration answer as always" "$(c13_code /)|$(c13_code /admin.php)" "200|200"
setting db_version 144
expect "4.0 CORE-13: below the baseline – the visitor gets the maintenance page (503), the administration one page saying what to do (503), MCP a JSON-RPC error; nothing migrated" \
  "$(c13_code /)|$(c13_code /kontakty)|$(c13_code /admin.php)|$(grep -c 'Install the newest Kaleta 3.x first\|Nejdřív nainstalujte nejnovější Kaletu 3.x' "$WORK/response")|$(c13_mcp)|$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")" \
  "503|503|503|1|7|-32000|1|144"
setting update_probe c13probe
expect "4.0 CORE-13: … while an update checks itself its own request for the home page gets the maintenance page with 200; a visitor still 503" \
  "$(c13_code / 'Kaleta-update-check/3.61.0')|$(grep -c '<h1' "$WORK/response")|$(c13_code /)" "200|1|503"
setting update_probe "$C13_PROBE"
setting db_version "$C13_VERSION"
setting data_migrations "$(printf '%s' "$C13_DONE" | sed 's/0120-applications-move,\{0,1\}//')"
expect "4.0 CORE-13: a 3.x data migration that never ran is refused the same way" "$(c13_code /)|$(c13_code /admin.php)" "503|503"
setting data_migrations "$C13_DONE"; setting data_migrations_unfinished '0134-seal-private-files'
expect "4.0 CORE-13: … and one that has not finished" "$(c13_code /)|$(c13_mcp)" "503|7|-32000|1"
setting data_migrations_unfinished ''
expect "4.0 CORE-13: back at the baseline everything answers again" "$(c13_code /)|$(c13_code /admin.php)" "200|200"
