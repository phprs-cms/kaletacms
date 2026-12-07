echo "== 4.0.5: AI crawlers in three ways – robots.txt, Settings → SEO and GEO, update_settings"
R6230_KEYS="'ai_crawlers', 'indexing', 'robots_extra'"
sq "DROP TABLE IF EXISTS ka_r6230_backup; CREATE TABLE ka_r6230_backup AS SELECT * FROM ka_nastaveni WHERE promenna IN ($R6230_KEYS)" > /dev/null
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('indexing', '1'), ('ai_crawlers', 'povolit'), ('robots_extra', 'User-agent: OwnBot\nDisallow: /own/')" > /dev/null

# r6230_robots: robots.txt read as a robot reads it (RFC 9309: its own group, otherwise "*") – for each robot what it may open:
# p = a page, a = the administration. Search robots must keep the rules of "*", so "p" and never "pa".
r6230_robots() { curl -s "$B/robots.txt" | php -r '
  $groups = []; $names = []; $rules = false;
  foreach (explode("\n", stream_get_contents(STDIN)) as $line) {
    if (!preg_match("~^\s*(user-agent|disallow|allow)\s*:\s*(\S*)~i", $line, $m)) { continue; }
    if (strtolower($m[1]) === "user-agent") { if ($rules) { $names = []; $rules = false; } $names[] = strtolower($m[2]); $groups[strtolower($m[2])] ??= []; continue; }
    $rules = true; foreach ($names as $n) { $groups[$n][] = $m[2]; }
  }
  $may = fn (string $bot, string $path): bool => array_filter($groups[strtolower($bot)] ?? $groups["*"], fn (string $r): bool => $r !== "" && str_starts_with($path, $r)) === [];
  echo implode(" ", array_map(fn (string $bot): string => $bot . "=" . ($may($bot, "/o-nas") ? "p" : "") . ($may($bot, "/admin.php") ? "a" : ""), array_slice($argv, 1)));' -- Googlebot Bingbot Applebot OAI-SearchBot Claude-SearchBot PerplexityBot ChatGPT-User GPTBot ClaudeBot Google-Extended CCBot OwnBot; }
expect "AI crawlers: allow – every robot reads the pages and none the administration (the site's own rule applies)" "$(r6230_robots)" \
  "Googlebot=p Bingbot=p Applebot=p OAI-SearchBot=p Claude-SearchBot=p PerplexityBot=p ChatGPT-User=p GPTBot=p ClaudeBot=p Google-Extended=p CCBot=p OwnBot=pa"

# the form: the third choice is there, is saved and comes back selected
proof_fresh; check "AI crawlers: the third choice is offered in plain words" 200 "/admin.php?module=settings&tab=seo" "jen odpovědi – AI smí web citovat s odkazem"
R6230_FIELDS=$(php -r 'libxml_use_internal_errors(true); $d = new DOMDocument(); $d->loadHTML("<?xml encoding=\"utf-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $out = [];
  $form = $x->query("//select[@id=\"ai_crawlers\"]/ancestor::form")->item(0);
  foreach ($x->query(".//input[@name]|.//select[@name]|.//textarea[@name]", $form) as $f) { $type = $f->getAttribute("type"); if (($type === "checkbox" || $type === "radio") && !$f->hasAttribute("checked")) { continue; }
    $out[] = [$f->getAttribute("name"), match ($f->nodeName) { "select" => ($x->query(".//option[@selected]", $f)->item(0) ?? $x->query(".//option", $f)->item(0))->getAttribute("value"), "textarea" => $f->textContent, default => $f->getAttribute("value") }]; }
  echo $form->getAttribute("action"), "\n", implode("&", array_map(fn (array $p): string => rawurlencode($p[0]) . "=" . rawurlencode($p[0] === "ai_crawlers" ? "jen_hledani" : $p[1]), $out));' -- "$WORK/response")
R6230_ACTION=$(echo "$R6230_FIELDS" | head -1 | sed 's/.*admin\.php/admin.php/')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/$R6230_ACTION" --data "$(echo "$R6230_FIELDS" | tail -1)"
check "AI crawlers: the saved third choice is selected in the form" 200 "/admin.php?module=settings&tab=seo" '<option value="jen_hledani" selected>'
expect "AI crawlers: answers only – training robots may read nothing, search robots read the pages and still not the administration" "$(setting_plain ai_crawlers)|$(r6230_robots)" \
  "jen_hledani|Googlebot=p Bingbot=p Applebot=p OAI-SearchBot=p Claude-SearchBot=p PerplexityBot=p ChatGPT-User=p GPTBot= ClaudeBot= Google-Extended= CCBot= OwnBot=pa"

# MCP: block as before, search_only new, an unknown value refused
R6230_TOKEN="kaleta_$(openssl rand -hex 24)"
sq "INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) SELECT idu, 'r6230', 'full', 'all', SHA2('$R6230_TOKEN', 256), '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'" > /dev/null
r6230_set() { mcp_call "$R6230_TOKEN" update_settings "{\"settings\":{\"ai_crawlers\":\"$1\"}}" | php -r '$r = json_decode(stream_get_contents(STDIN), true); $t = json_decode((string) ($r["result"]["content"][0]["text"] ?? "{}"), true) ?: []; echo count($t["errors"] ?? []), "|", $t["settings"]["ai_crawlers"] ?? "?";'; }
expect "AI crawlers: update_settings block stores disallow" "$(r6230_set block)" "0|zakazat"
expect "AI crawlers: disallow – no AI robot reads anything, ordinary search does" "$(r6230_robots)" \
  "Googlebot=p Bingbot=p Applebot=p OAI-SearchBot= Claude-SearchBot= PerplexityBot= ChatGPT-User= GPTBot= ClaudeBot= Google-Extended= CCBot= OwnBot=pa"
expect "AI crawlers: update_settings takes search_only; an unknown value is refused and changes nothing" "$(r6230_set search_only) $(r6230_set training_only)" "0|jen_hledani 1|jen_hledani"

sq "DELETE FROM ka_api_tokeny WHERE nazev = 'r6230'; DELETE FROM ka_nastaveni WHERE promenna IN ($R6230_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_r6230_backup; DROP TABLE ka_r6230_backup" > /dev/null
rm -f "$WORK"/web/storage/cache/stranky/*.html
