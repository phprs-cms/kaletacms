#!/usr/bin/env bash
# Kaleta – the smoke suite's shared helpers (3.61 TESTS-1), sourced by tools/test.sh right after bootstrap.sh, before the
# first section. A helper that more than one section calls lives here, once, so a partial run (ONLY= / START=) has it
# without running the section that used to define it; a helper only its own section calls stays in that section.
# Only functions: state (variables, rows, files) still comes from the sections, in their order (tools/smoke-needs.php).
# A copy whose body differs from the one here is not a copy – give it its own name in its section.

check() { # over <popis> <očekávaný kód> <adresa> [hledaný text]
  local code; code=$(curl -s -b "$JAR" -c "$JAR" -A "Mozilla/5.0 test" -o "$WORK/response" -w '%{http_code}' "$B$3")
  if [ "$code" != "$2" ] || grep -qE 'Fatal error|Warning:|Deprecated:|Notice:' "$WORK/response" || { [ -n "${4:-}" ] && ! grep -q "$4" "$WORK/response"; }; then
    echo "  CHYBA  $1 ($3): kód $code, čekal jsem $2${4:+, text „$4“}"; ERRORS=$((ERRORS+1))
  else echo "  ok     $1"; fi
}
# 3.2: the Statistics feature is the only switch of the built-in statistics (stats_feature 0|1); cached pages go with it
stats_feature() {
  if [ "$1" = 1 ]; then features +statistika; else features -statistika; fi
  rm -f "$WORK"/web/storage/cache/stranky/*.html
}
# sq <query>: one value from the test database (defined early: the collection menu checks of 3.18.3 use it too)
sq() { "${MYSQL[@]}" --default-character-set=utf8mb4 "$DB_NAME" -N -e "$1"; }
csrf() { grep -o -m1 'name="_csrf" value="[a-f0-9]*"' "$WORK/response" | head -1 | sed 's/.*value="//;s/"//'; }
# 3.19: slugs_global plays a site the update could not switch (the global keys back through Slug::switchPerLanguage, kept
# for the manual schema rollback); slugs_everywhere switches it on again with the checks of migration 0106 (Slug::enableEverywhere)
slugs_global() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); echo json_encode(Kaleta\Core\Slug::switchPerLanguage($app->db(), $app->settings(), false), JSON_UNESCAPED_SLASHES);'); }
slugs_everywhere() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); echo json_encode(Kaleta\Core\Slug::enableEverywhere($app->db(), $app->settings()), JSON_UNESCAPED_SLASHES);') > /dev/null; }
# publish_look: the administrator publishes the draft look (design system, classes, menus – Core\Look) from Site appearance
publish_look() { curl -s -b "$JAR" -o "$WORK/look.html" "$B/admin.php?module=appearance"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=appearance&action=publish_look" -d "_csrf=$(grep -o -m1 'name="_csrf" value="[a-f0-9]*"' "$WORK/look.html" | head -1 | sed 's/.*value="//;s/"//')"; rm -f "$WORK"/web/storage/cache/stranky/*.html; }
expect() { [ "$2" = "$3" ] && echo "  ok     $1" || { echo "  CHYBA  $1: dostal jsem „$2“, čekal jsem „$3“"; ERRORS=$((ERRORS+1)); }; }
# 3.29: a page view counts only when the visitor's browser confirms it – image/vitals.js sends POST /hit with the path the server
# rendered and its signature from the page's script tag. hit_from <saved page> [user agent] [more curl options…] sends that
# beacon like a browser and prints the status.
hit_attr() { { grep -o "data-hit-$2=\"[^\"]*\"" "$1" || true; } | head -1 | sed 's/^[^"]*"//;s/"$//'; }
hit_from() {
  local page="$1" ua="${2:-Mozilla/5.0 test}"; shift; if [ $# -gt 0 ]; then shift; fi
  local news; news=$(hit_attr "$page" news)
  curl -s -o /dev/null -w '%{http_code}' -X POST "$B/hit" -A "$ua" --data-urlencode "path=$(hit_attr "$page" page)" -d "key=$(hit_attr "$page" key)" ${news:+-d "news=$news"} "$@"
}
# leftovers <dictionary> <file>: visible texts of a page (and placeholders, titles, labels, button values) that are a source text
# with a different translation in system/jazyky/<dictionary>.php – shown untranslated (3.13, the Spanish admin and installer)
leftovers() { php -r 'require $argv[3] . "/system/bootstrap.php"; $dictionary = require $argv[3] . "/system/jazyky/" . $argv[1] . ".php";
  $czechKeys = str_starts_with($argv[1], "admin-") ? require $argv[3] . "/system/jazyky/admin-en.php" : []; // Czech keys may match Czech page content
  $d = Dom\HTMLDocument::createFromString((string) file_get_contents($argv[2]), LIBXML_NOERROR | Dom\HTML_NO_DEFAULT_NS); $found = [];
  foreach ((new Dom\XPath($d))->query("//body//text()[not(ancestor::script or ancestor::style or ancestor::textarea or ancestor::option)] | //@placeholder | //@title | //@aria-label | //input[@type=\"submit\"]/@value") as $n) {
    $t = trim((string) preg_replace("/\s+/u", " ", $n->textContent));
    if ($t !== "" && isset($dictionary[$t]) && $dictionary[$t] !== $t && !isset($czechKeys[$t])) { $found[$t] = true; }
  }
  echo implode(" | ", array_slice(array_keys($found), 0, 5));' -- "$1" "$2" "$ROOT"; }
# config_mode: the permissions of config.php (3.19.1, N83 – also 1400-…)
config_mode() { php -r 'clearstatcache(); printf("%o", fileperms($argv[1]) & 0777);' -- "$WORK/web/config.php"; }
# 3.23 (C12): General is split into tabs – each tab's form saved as a browser does (every field as it is) leaves the other tabs alone
settings_form() { # <tab> <file>: the body a browser posts for the form of Settings → <tab>, unchanged
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/settings-form.html" "$B/admin.php?module=settings&tab=$1"
  php -r '$d = new DOMDocument(); @$d->loadHTML(file_get_contents($argv[1])); $x = new DOMXPath($d); $f = $x->query("//form[.//input[@name=\"tab\"]]")->item(0); $q = [];
    foreach ($x->query(".//input|.//select|.//textarea", $f) as $e) { $n = $e->getAttribute("name"); $t = $e->getAttribute("type"); if ($n === "" || $t === "submit" || (in_array($t, ["checkbox", "radio"], true) && !$e->hasAttribute("checked"))) continue;
      $v = $e->nodeName === "select" ? (($o = $x->query(".//option[@selected]", $e)->item(0) ?? $x->query(".//option", $e)->item(0)) ? $o->getAttribute("value") : "") : ($e->nodeName === "textarea" ? $e->textContent : $e->getAttribute("value")); $q[] = rawurlencode($n) . "=" . rawurlencode($v); }
    echo implode("&", $q);' -- "$WORK/settings-form.html" > "$2"
}
# the single General form of 3.22 (no marker – a page opened before the update) still saves everything it showed, as before
setting_stored() { sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = '$1'"; }
# a grep that reads the whole input: „curl | grep -q“ with pipefail fails when grep exits before curl finishes writing (SIGPIPE)
contains() { grep "$@" > /dev/null; }
mcp() { mcp_call "$API_TOKEN" "$1" "$2"; }
sq_plain() { "${MYSQL[@]}" "$DB_NAME" -N -e "$1"; }
# hook_check <n>: is the n-th logged call signed with the site's secret? prints event|signature ok|uri
hook_check() { php -r '$c = json_decode(explode("\n", trim(file_get_contents($argv[1])))[$argv[2] - 1] ?? "null", true); if (!$c) { echo "none"; exit; }
  echo $c["event"], "|", hash_equals("sha256=" . hash_hmac("sha256", $c["ts"] . "." . $c["body"], $argv[3]), $c["sig"]) ? "signed" : "BAD", "|", $c["uri"];' -- "$WORK/hook/calls.log" "$1" "$(setting_plain webhook_secret)"; }
field_value() { grep -o "name=\"$1\" value=\"[^\"]*\"" "$WORK/formular.html" | head -1 | sed 's/.*value="//;s/"$//'; }
# as_backdate <purpose> <time variable> <signature variable> (3.59, TESTS-11): instead of waiting out Antispam::MIN_SECONDS with
# sleep 4, the form's time is signed a minute in the past with the site's secret key – the same HMAC as Core\Antispam::fields,
# the product does not change. The page's own signature must belong to <purpose> first, so a wrong purpose fails here, not later.
as_backdate() {
  local as_key as_out; [ -n "${!2:-}" ] || return 0 # no form on the page: the submit that follows reports it
  as_key=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'secret_key'")
  if as_out=$(php -r '[, $purpose, $time, $signature, $key] = $argv; if (!hash_equals(hash_hmac("sha256", "$purpose|$time", $key), $signature)) { exit(1); }
    $time = time() - 60; echo $time, " ", hash_hmac("sha256", "$purpose|$time", $key);' -- "$1" "${!2}" "${!3:-}" "$as_key"); then
    printf -v "$2" '%s' "${as_out% *}"; printf -v "$3" '%s' "${as_out#* }"
  else echo "  CHYBA  as_backdate: the signature of the form is not one for \"$1\""; ERRORS=$((ERRORS+1)); fi
}
# 3.7: submit_form posts to the English /form, the checks right below to the Czech /formular (forms on pages cached before 3.7)
submit_form() { curl -s -o /dev/null -w '%{redirect_url}' -X POST "$B/form" -d "zdroj=$FORM_SOURCE" -d "prvek=$FORM_ELEMENT" -d zpet=/kontakt -d "as_cas=$FORM_TIME" -d "as_podpis=$FORM_SIGNATURE" "$@"; }
# a value from an MCP response: mcpv key [key…] (arrays and objects as JSON)
mcp_value() { php -r '$v = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"], true); foreach (array_slice($argv, 2) as $k) { $v = $v[$k] ?? null; } echo is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);' -- "$WORK/response" "$@"; }
# the changes counted against a Claude connection's hourly limit in the last hour, like Core\Guardrails (a batch or an import
# step by its "<n> rows"); 3.43 review L1: the limit is per user – every Claude row of the user who owns the connection <via>
claude_used() { sq "SELECT COALESCE(SUM(CASE WHEN akce IN ('save_redirects','save_collection_items','importuj_web','import_wordpress') AND popis REGEXP '^[0-9]+ rows' THEN CAST(SUBSTRING_INDEX(popis, ' ', 1) AS UNSIGNED) ELSE 1 END), 0) FROM ka_protokol WHERE modul = 'claude' AND cas > '$(site_time '-1 hour')'
  AND kdo = (SELECT kdo FROM (SELECT kdo FROM ka_protokol WHERE modul = 'claude' AND via = '$1' AND kdo IS NOT NULL ORDER BY idp DESC LIMIT 1) w)"; }
# the status of an address of the site and where it redirects ("301 http://…/kontakt", "404 ")
rcode() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B$1"; }
redirect_form() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=redirects&action=save" -d "_csrf=$TOKEN" "$@"; }
save_page() { curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=pages&action=save" -d "_csrf=$TOKEN" "$@"; }
tok() { php -r 'echo bin2hex(random_bytes(16));'; }
# sink_mails <address>: how many messages of the suite's mail sink went to the address (4.0.8)
sink_mails() { grep -l "^X-Rcpt-To: $1" "$MAIL_SINK_DIR"/*.eml 2>/dev/null | wc -l | tr -d ' '; }
# eml <file>: headers, the decoded subject and the decoded text and HTML parts of a captured message
eml() { php -r '[$h, $b] = explode("\r\n\r\n", file_get_contents($argv[1]), 2); echo $h, "\n"; preg_match("/^Subject: (.*)$/m", $h, $s); echo "Subject-Decoded: ", mb_decode_mimeheader(trim($s[1] ?? "")), "\n";
  preg_match_all("/base64\r\n\r\n([A-Za-z0-9+\/=\r\n]+)/", $b, $p); foreach ($p[1] as $x) { echo base64_decode($x), "\n"; }
  if ($p[1] === [] && preg_match("/^Content-Transfer-Encoding: base64/mi", $h)) { echo base64_decode(preg_replace("/\s+/", "", $b)), "\n"; }' -- "$1"; }
newsletter_action() { curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=newsletters"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=newsletters&action=$1" -d "_csrf=$(csrf)" "${@:2}"; }
# 3.9 (owner's idea): Settings → Mail → "Send through" a mail service. A configuration from before 3.9 (no smtp_provider) is shown as
# it is and saving the form unchanged keeps every value; a service fills its server, port and encryption only when the server is not
# already its own; the user name and the password are never touched; the test e-mail still reaches the fake SMTP server
mail_form() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=mail"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=save" -d "_csrf=$(csrf)" -d tab=mail -d mail_mode=smtp -d newsletter_hourly_limit=300 -d smtp_password= -d smtp_ses_region=eu-central-1 "$@"; }
# 3.23 (C17): c17_row <key> – done | open | missing: one row of the hand-over checklist in the last site_audit answer ($WORK/c17.json)
c17_row() { php -r '$r = json_decode((string) file_get_contents($argv[1]), true); $t = json_decode((string) ($r["result"]["content"][0]["text"] ?? ""), true);
  foreach ($t["handover_checklist"]["items"] ?? [] as $i) { if ($i["key"] === $argv[2]) { echo $i["done"] ? "done" : "open"; exit; } } echo "missing";' -- "$WORK/c17.json" "$1"; }
# the invitation link opened where another account is signed in still sets the password and signs that browser out;
# the invited user then signs in with the new password by user name and by the e-mail the invitation came to
csrf_of() { grep -o 'name="_csrf" value="[a-f0-9]*"' "$1" | head -1 | sed 's/.*value="//;s/"//' || true; }
# 3.3.4 (N14): the consent page names the request it belongs to; the form sends that nonce back
oauth_nonce() { printf %s "$1" | grep -o 'request=[a-f0-9]*' | sed 's/request=//' || true; }
# oauth_allow <authorize query> [POST fields…]: a sign-in request, then the consent for exactly that request
oauth_allow() { local to; to=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' "$B/oauth/authorize?$1"); shift
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?action=oauth" -d "_csrf=$OAUTH_CSRF" -d "request=$(oauth_nonce "$to")" "$@"; }
# register_client <name> <redirect_uri>: a public client (PKCE only) as Claude registers it; prints its client_id
register_client() { curl -s -X POST "$B/oauth/register" -H 'Content-Type: application/json' -d "{\"client_name\":\"$1\",\"redirect_uris\":[\"$2\"],\"token_endpoint_auth_method\":\"none\"}" | grep -o '"client_id":"[a-f0-9]*"' | sed 's/.*:"//;s/"//' || true; }
authorize_query() { printf 'response_type=code&client_id=%s&redirect_uri=%s&code_challenge=%s&code_challenge_method=S256&state=%s' "$1" "$2" "$CHALLENGE" "$3"; }
mcp_text() { php -r 'echo json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? "";' -- "$WORK/response" > "$WORK/text"; } # the tool result itself
mcp_as() { mcp_call "$1" "$2" "$3"; }
ml_run() { # $1 = fixture: upload, import confirmed with the first call, one call per batch until done
  mcp upload_file "{\"filename\":\"$1.xml\",\"data\":\"$(base64 < "$ROOT/tools/fixtures/$1.xml" | tr -d '\n')\"}" > "$WORK/response"
  ML_FILE=$(mcp_value import_file); [ -n "$ML_FILE" ] && [ "$ML_FILE" != null ] || ML_FILE="$1.xml" # an export already there is never replaced
  mcp import_wordpress "{\"file\":\"$ML_FILE\",\"confirm\":true,\"images\":false${2:-,\"add_languages\":true}}" > "$WORK/response"
  for _ in 1 2 3 4 5; do [ "$(mcp_value phase)" = done ] && break; mcp import_wordpress "{\"import\":\"$ML_FILE\"}" > "$WORK/response"; done
}
# 3.29: visits confirmed by a browser – a page GET (rendered or from the page cache) counts nothing; the beacon POST /hit does,
# for a person only: never a bot, a prefetch, another site, a forged page or a signed-in user; a flood stops adding views
traffic() { sq "SELECT CONCAT(COALESCE(SUM(navstevy), 0), ' ', COALESCE(SUM(zobrazeni), 0)) FROM ka_stat_dny WHERE den = '$(site_date today)'"; }
import_field() { php -r '$r = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? "{}", true); echo is_array($r[$argv[2]] ?? null) ? json_encode($r[$argv[2]]) : ($r[$argv[2]] ?? "");' -- "$WORK/response" "$1"; }
sign_in_2fa() { # prihlas2fa <jar> → vrátí kód odpovědi na zadání druhého kroku <kod>
  local jar="$1" t; t=$(curl -s -c "$jar" -b "$jar" "$B/admin.php" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//' || true)
  curl -s -b "$jar" -c "$jar" -o "$WORK/response" -X POST "$B/admin.php" -d "_csrf=$t" -d user=autor --data-urlencode "password=$PASSWORD"
  grep -q 'name="kod"' "$WORK/response" || echo "bez-druheho-kroku"
  curl -s -b "$jar" -c "$jar" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php" -d "_csrf=$t" -d krok=kod -d "kod=$2"
}
sq3() { "${MYSQL[@]}" --default-character-set=utf8mb4 "$DB3" -N -e "$1"; }
team_key() { sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(pole, '\$[$1].klic')) FROM ka_kolekce WHERE seo_link = '$TEAM'"; }
period() { php -r 'require $argv[1] . "/system/bootstrap.php"; [$sql, $p] = Kaleta\Builder\Collections::periodCondition($argv[2], "od", $argv[3], date("Y-m-d H:i")); echo str_replace("?", "'"'"'" . $p[0] . "'"'"'", $sql);' "$ROOT" "$1" "$2"; }
register() { curl -s -o /dev/null -w '%{redirect_url}' -X POST "$B/formular" -d "zdroj=$FORM_SOURCE" -d "prvek=$FORM_ELEMENT" -d "zpet=/akce-test/joga" -d "as_cas=$FORM_TIME" -d "as_podpis=$FORM_SIGNATURE" -d p0=Eva --data-urlencode "p1=$1" -d p4=1; }
job_field() { grep -o "name=\"$1\" value=\"[^\"]*\"" "$WORK/job.html" | head -1 | sed 's/.*value="//;s/"$//'; }
# a plain-text e-mail: one base64 body (the eml helper above decodes the parts of a multipart newsletter)
gate_mail() { php -r '[$h, $b] = explode("\r\n\r\n", file_get_contents($argv[1]), 2); preg_match("/^Subject: (.*)$/m", $h, $s); echo "Subject-Decoded: ", mb_decode_mimeheader(trim($s[1] ?? "")), "\n", base64_decode($b);' -- "$1"; }
c10_reply() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries&action=detail&id=$1"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=reply" -d "_csrf=$(csrf)" -d "id=$1" "${@:2}"; }
# connect_fake <service>: the site's OAuth app with test credentials, the sign-in through the fake service and back
connect_fake() {
  curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=connectors"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=connectors&action=save" -d "_csrf=$(csrf)" -d "service=$1" -d client_id=test-client --data-urlencode secret=test-client-secret
  curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=connectors"
  local location; location=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=connectors&action=connect" -d "_csrf=$(csrf)" -d "service=$1")
  echo "$location" > "$WORK/authorize-url"
  local state; state=$(printf %s "$location" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -L "$B/admin.php?module=connectors&action=callback&code=test-code&state=$state"
}
setting() { sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('$1', '$2') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)" > /dev/null; }
src_batch() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=transfer&action=source_progress&file=$1" -d "_csrf=$TOKEN"; }
keys39() { sq "SELECT GROUP_CONCAT(INDEX_NAME ORDER BY INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('ka_stranky', 'ka_novinky', 'ka_kategorie') AND INDEX_NAME LIKE 'uq_%seo' AND SEQ_IN_INDEX = 1"; }
get39() { rm -f "$WORK"/web/storage/cache/stranky/*.html; curl -s -o "$WORK/response" -w '%{http_code} %{redirect_url}' "$B$1"; }
general39() { # Settings → Languages (General until 3.23) saved as a browser does (every field as it is), with the switch on (1) or off (0)
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/general39.html" "$B/admin.php?module=settings&tab=languages"
  php -r '$d = new DOMDocument(); @$d->loadHTML(file_get_contents($argv[1])); $x = new DOMXPath($d); $f = $x->query("//form[.//input[@name=\"tab\"]]")->item(0); $q = [];
    foreach ($x->query(".//input|.//select|.//textarea", $f) as $e) { $n = $e->getAttribute("name"); $t = $e->getAttribute("type"); if ($n === "" || $n === "slugs_per_language" || $t === "submit" || (in_array($t, ["checkbox", "radio"], true) && !$e->hasAttribute("checked"))) continue;
      $v = $e->nodeName === "select" ? (($o = $x->query(".//option[@selected]", $e)->item(0) ?? $x->query(".//option", $e)->item(0)) ? $o->getAttribute("value") : "") : ($e->nodeName === "textarea" ? $e->textContent : $e->getAttribute("value")); $q[] = rawurlencode($n) . "=" . rawurlencode($v); }
    echo implode("&", $q), $argv[2] === "1" ? "&slugs_per_language=1" : "";' -- "$WORK/general39.html" "$1" > "$WORK/general39.post"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=save" --data-binary @"$WORK/general39.post"
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/general39.html" "$B/admin.php?module=settings&tab=languages"
}
# 3.14: tags have a language version; switched off a slug is still one tag for every version, as before
tagkey314() { sq "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ka_stitky' AND INDEX_NAME = 'uq_stitky_seo'"; }
REPORT_MAILS() { sq "SELECT COUNT(*) FROM ka_posta WHERE predmet LIKE '%Zpráva o webu%' OR predmet LIKE '%Website report%'"; }
# 3.31.2 (N103): that failure was try 1 of 3 – the version is not done with, it waits an hour for the next try
s3312_attempt() { sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_attempt'"; }
s3312_updates() { sq "UPDATE ka_jobs SET last_run = NULL WHERE name = 'updates'" > /dev/null; curl -s -o "$WORK/tasks.txt" "$B/ulohy?token=testtoken123"; grep -o 'updates: [^,]*' "$WORK/tasks.txt" | head -1; }
s3312_due() { sq "UPDATE ka_nastaveni SET hodnota = CONCAT(SUBSTRING_INDEX(hodnota, '|', 2), '|', UNIX_TIMESTAMP() - 5) WHERE promenna = 'update_attempt' AND hodnota LIKE '%|%|%'" > /dev/null; }
s3312_shape() { s3312_attempt | php -r '$p = explode("|", trim((string) stream_get_contents(STDIN))); echo $p[0], "|", $p[1] ?? "-", "|", isset($p[2]) ? (int) round(((int) $p[2] - time()) / 3600) . "h" : "-";'; }
backups_page() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=backups"; }
c9_sign_in() { rm -f "$WORK/jar-$1"; sq "DELETE FROM ka_kontrola_ip WHERE typ = 'login'" > /dev/null; curl -s -c "$WORK/jar-$1" -o "$WORK/response" "$B/admin.php"
  curl -s -b "$WORK/jar-$1" -c "$WORK/jar-$1" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d "user=$1" --data-urlencode "password=$PASSWORD"; }
c9_code() { curl -s -b "$WORK/jar-$1" -c "$WORK/jar-$1" -o "$WORK/response" -w '%{http_code}' "$B$2"; }
mail_queue_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); $app->applyTimezone(); '"$1"' Kaleta\Core\Mail::processQueue($app->settings(), 50);'); }
text_json() { php -r '$v = json_decode((string) file_get_contents($argv[1]), true); foreach (explode(".", $argv[2]) as $k) { $v = is_array($v) ? ($v[$k] ?? null) : null; } echo is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? ($v ? "true" : "false") : (string) $v);' -- "$WORK/text" "$1"; }
# the number of a user by the name; a new page with a text (4.4.0: <title> <address> [visible]) – prints its number
user_id() { sq "SELECT idu FROM ka_uzivatele WHERE user = '$1'"; }
page_new() { sq "SET sql_mode = ''; INSERT INTO ka_stranky (titulek, seo_link, text, zobrazit) VALUES ('$1', '$2', '<p>Old text of $2</p>', ${3:-1}); SELECT LAST_INSERT_ID();"; }
api_token() { local t="kaleta_$(printf "$1%.0s" $(seq 1 48))"; sq "INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) VALUES ($2, '$3', 'full', '$4', '$(php -r 'echo hash("sha256", $argv[1]);' -- "$t")', '$(site_time)')" > /dev/null; echo "$t"; }
login_jar() { local jar="$WORK/jar-$1"; rm -f "$jar"; curl -s -c "$jar" -o "$WORK/response" "$B/admin.php"; curl -s -b "$jar" -c "$jar" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d "user=$1" --data-urlencode "password=$PASSWORD"; echo "$jar"; }
boot_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); $app->applyTimezone(); '"$1"); }
s3php() { (cd "$WORK/web333" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); '"$1" -- "${@:2}"); }
s3q() { "${MYSQL[@]}" --default-character-set=utf8mb4 "$S3_DB" -N -e "$1"; }
s3mcp() { curl -s -X POST "$S3/mcp" -H "Authorization: Bearer $S3_TOKEN" -H 'Content-Type: application/json' --data-binary "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$1\",\"arguments\":$2}}"; }
s3_install() { # $1 = the starter choice (move | firemni)
  [ -z "${S3_PID:-}" ] || { kill "$S3_PID" 2>/dev/null || true; wait "$S3_PID" 2>/dev/null || true; }
  "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$S3_DB\`; CREATE DATABASE \`$S3_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
  rm -f "$WORK/web333/config.php" "$S3_JAR"; cp "$ROOT/install.php" "$WORK/web333/install.php"
  (cd "$WORK/web333" && KALETA_IMPORT_LOCAL=1 exec php -S "127.0.0.1:$S3_PORT" system/dev-router.php >> "$WORK/server333.log" 2>&1) & S3_PID=$!
  for i in $(seq 1 30); do curl -s -o /dev/null "$S3/install.php" && break; sleep 0.2; done
  curl -s -o "$WORK/response" -X POST "$S3/install.php" --data-urlencode "db_host=$DB_HOST" -d "db_port=$DB_PORT" -d "db_name=$S3_DB" -d "db_user=$DB_USER" --data-urlencode "db_password=$DB_PASS" -d db_prefix=ka_ \
    --data-urlencode "nazev_webu=Stěhování 333" -d "web=$1" -d user=admin -d jmeno=Tester -d email= --data-urlencode "password=$PASSWORD" --data-urlencode "password2=$PASSWORD" \
    -d 'rozsireni[]=novinky' -d 'rozsireni[]=poptavky' -d 'rozsireni[]=customers' -d 'rozsireni[]=pipeline' -d 'rozsireni[]=presmerovani' -d 'rozsireni[]=claude'
  cp "$WORK/response" "$WORK/install333.html"; test_seams "$WORK/web333" # T4: KALETA_IMPORT_LOCAL counts only on a test copy
  s3q "INSERT INTO ka_api_tokeny (idu, nazev, otisk, vytvoren) SELECT idu, 'test', '$(php -r 'echo hash("sha256", $argv[1]);' -- "$S3_TOKEN")', NOW() FROM ka_uzivatele WHERE user = 'admin'"
  curl -s -c "$S3_JAR" -b "$S3_JAR" -o "$WORK/response" "$S3/admin.php"
  curl -s -b "$S3_JAR" -c "$S3_JAR" -o /dev/null -X POST "$S3/admin.php" -d "_csrf=$(csrf)" -d user=admin --data-urlencode "password=$PASSWORD"
}
s3_field() { php -r '$r = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? "{}", true); foreach (array_slice($argv, 2) as $k) { $r = is_array($r) ? ($r[$k] ?? null) : null; } echo is_bool($r) ? ($r ? "true" : "false") : (is_scalar($r) ? $r : json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));' -- "$WORK/response" "$@"; }
old333page() { printf '<!doctype html><html><head><title>%s – Topení Dub</title><meta name="description" content="%s"></head><body><header>Menu</header><main><h1>%s</h1><p>%s</p>%s</main><footer>Patička</footer></body></html>' "$1" "$2" "$1" "Text stránky $1 je dost dlouhý na to, aby ho import vzal jako obsah stránky, a ne jako šum kolem obsahu." "${3:-}"; }
old333_sitemap() { { printf '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'; for u in "$@"; do printf '<url><loc>%s%s</loc></url>' "$OLD333" "$u"; done; printf '</urlset>'; } > "$WORK/old333/sitemap.xml"; }
s3_report() { s3mcp migration_report "{\"url\":\"$1\"}" > "$WORK/response"; S3_REPORT=$(s3_field report_id)
  for i in $(seq 1 20); do [ "$(s3_field phase)" = done ] && break; s3mcp migration_report "{\"report_id\":\"$S3_REPORT\"}" > "$WORK/response"; done; }
app_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); '"$1" -- "${@:2}"); }
t334_post() { local jar="$1" action="$2"; shift 2; curl -s -b "$jar" -o "$WORK/response" "$B/admin.php?module=applications"; curl -s -b "$jar" -c "$jar" -o /dev/null -w '%{http_code}' -X POST "$B/admin.php?module=applications&action=$action" -d "_csrf=$(csrf)" "$@"; }
# the review sections (2210–2249) switch the feature on for themselves and put the site's choice back at their end
r334_on() { R334_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +applications; }
r334_off() { features --exact "$R334_EXT"; }
p335_page() { curl -s -b "$1" -c "$1" -o "$WORK/response" "$B/admin.php${2:-}"; csrf; } # p335_page <jar> [query] → the form token
p335_code() { local t; t=$(csrf); curl -s -b "$1" -c "$1" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php" -d "_csrf=$t" -d krok=kod -d "kod=$2"; }
p335_signed_in() { curl -s -b "$1" -o "$WORK/signed" "$B/admin.php?action=account"; grep -c 'name="co" value="profil"' "$WORK/signed" || true; }
p335_passkey() { # <jar> <state> <flags> <counter> [id] [handle] → HTTP code of the passwordless sign-in (JSON in $WORK/response)
  local t; t=$(p335_page "$1")
  curl -s -b "$1" -c "$1" -o "$WORK/p335-options" -X POST "$B/admin.php" -d "_csrf=$t" -d krok=passkey_options
  php "$WORK/pk335.php" assert "$2" "$P335_ORIGIN" "$3" "$4" "${5:--}" "${6:--}" < "$WORK/p335-options" > "$WORK/p335-assertion"
  curl -s -b "$1" -c "$1" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php" -d "_csrf=$t" -d krok=passkey --data-urlencode "odpoved@$WORK/p335-assertion"; }
p335_account() { curl -s -b "$1" -c "$1" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?action=account" -d "_csrf=$P335_CSRF" "${@:2}"; }
p335_register() { # <jar> <state> <flags> [extra post args…] → "<options code>|<save code>"
  local jar="$1" state="$2" flags="$3" c1 c2; shift 3
  c1=$(p335_account "$jar" -d co=klic_moznosti "$@"); cp "$WORK/response" "$WORK/p335-reg-options"
  php "$WORK/pk335.php" register "$state" "$P335_ORIGIN" "$flags" < "$WORK/p335-reg-options" > "$WORK/p335-reg"
  c2=$(p335_account "$jar" -d co=klic_uloz --data-urlencode "odpoved@$WORK/p335-reg" -d nazev="Laptop 335" "$@"); echo "$c1|$c2"; }
p335_message() { php -r '$j = json_decode(file_get_contents($argv[1]), true); echo $j["chyba"] ?? "";' -- "$WORK/response"; }
mcp_plain() { curl -s -X POST "$B/mcp" -H "Authorization: Bearer $1" -H 'Content-Type: application/json' --data-binary "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$2\",\"arguments\":$3}}"; }
s335e_mcp() { mcp_call "$S335E_TOKEN" "$1" "$2"; }
s335e_enquiry() { sq "INSERT INTO ka_poptavky (datum, formular, stranka, email, data, stav) VALUES ('$(site_time)', 'N94', '/kontakt', '$1', '$2', 0)"; sq "SELECT MAX(idp) FROM ka_poptavky WHERE formular = 'N94'"; }
s335e_contact() { sq "INSERT INTO ka_contacts (email, email_norm, name, source, created_at, updated_at) VALUES ('$1', NULLIF(LOWER('$1'), ''), '$2', 'manual', '$(site_time)', '$(site_time)')"; sq "SELECT MAX(id) FROM ka_contacts"; }
s335e_note() { sq "INSERT INTO ka_contact_activities (contact_id, kind, text, author_name, happened_at, created_at) VALUES ($1, 'note', '$2', 'Admin', '$(site_time)', '$(site_time)')"; }
# session_age_count <jar>: every proof of the session is long gone – verified_at and strong_at in the PHP session file are set back to 1970
session_age_count() { local id dir; id=$(awk '$6 == "kaleta" {print $7}' "$1" | tail -1); dir=$(php -r 'echo session_save_path() ?: sys_get_temp_dir();')
  sed -i.bak -e 's/verified_at|i:[0-9]*;/verified_at|i:1;/' -e 's/strong_at|i:[0-9]*;/strong_at|i:1;/' "$dir/sess_$id" && rm -f "$dir/sess_$id.bak"; grep -c 'verified_at|i:1;' "$dir/sess_$id"; }
session_age() { local id dir; id=$(awk '$6 == "kaleta" {print $7}' "$1" | tail -1); dir=$(php -r 'echo session_save_path() ?: sys_get_temp_dir();')
  sed -i.bak -e 's/verified_at|i:[0-9]*;/verified_at|i:1;/' -e 's/strong_at|i:[0-9]*;/strong_at|i:1;/' "$dir/sess_$id" && rm -f "$dir/sess_$id.bak"; }
r426_set() { sq "SELECT CONCAT(IFNULL((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'require_2fa'), ''), '/', IFNULL((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'signin_passkey_only'), ''))"; }
settings_form_as() { # <jar> <tab> <file>: settings_form of 0060 for another session
  curl -s -b "$1" -c "$1" -o "$WORK/settings-form.html" "$B/admin.php?module=settings&tab=$2"
  php -r '$d = new DOMDocument(); @$d->loadHTML(file_get_contents($argv[1])); $x = new DOMXPath($d); $f = $x->query("//form[.//input[@name=\"tab\"]]")->item(0); $q = [];
    foreach ($x->query(".//input|.//select|.//textarea", $f) as $e) { $n = $e->getAttribute("name"); $t = $e->getAttribute("type"); if ($n === "" || $t === "submit" || (in_array($t, ["checkbox", "radio"], true) && !$e->hasAttribute("checked"))) continue;
      $v = $e->nodeName === "select" ? (($o = $x->query(".//option[@selected]", $e)->item(0) ?? $x->query(".//option", $e)->item(0)) ? $o->getAttribute("value") : "") : ($e->nodeName === "textarea" ? $e->textContent : $e->getAttribute("value")); $q[] = rawurlencode($n) . "=" . rawurlencode($v); }
    echo implode("&", $q);' -- "$WORK/settings-form.html" > "$3"; }
# Q12: the test copy answers every admin request with X-Kaleta-Queries (Core\TestSeams, only with KALETA_TEST_SEAMS in
# config.php). Each busy list stays under its budget, and 30 more customers, deals and enquiries do not add one statement –
# the cheapest guard against a query per row (N+1) creeping into a list
admin_queries() { curl -s -b "$JAR" -D - -o /dev/null "$B/admin.php?$1" | tr -d '\r' | sed -n 's/^[Xx]-[Kk]aleta-[Qq]ueries: //p'; }
# applications_get <query>: an Applications page as the administrator into $WORK/response; prints the HTTP code (4.0.8: 6530, 6550)
applications_get() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' "$B/admin.php?module=applications&$1"; }
app_db_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db(); $a = array_slice($argv, 1); '"$1" -- "${@:2}"); }
app_tz_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $a = array_slice($argv, 1); '"$1" -- "${@:2}"); }
# the count of one cell of the summary table: r341a_cell <file> <data-person> <count>
r341a_cell() { php -r '$d = new DOMDocument(); @$d->loadHTML((string) file_get_contents($argv[1])); $x = new DOMXPath($d);
  $n = $x->query("//table[@data-team-summary]//tr[@data-person=\"" . $argv[2] . "\"]/td[@data-count=\"" . $argv[3] . "\"]");
  echo $n->length === 1 ? trim($n->item(0)->textContent) : "-";' -- "$1" "$2" "$3"; }
boot_php_args() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); $app->applyTimezone(); '"$1" -- "${@:2}"); }
admin_login() { # admin_login <jar> <user>
  "${MYSQL[@]}" "$DB_NAME" -e "DELETE FROM ka_kontrola_ip WHERE typ = 'login'"
  rm -f "$1"; local c; c=$(curl -s -c "$1" "$B/admin.php" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//')
  curl -s -b "$1" -c "$1" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$c" -d "user=$2" --data-urlencode "password=$PASSWORD"; }
internal_files_csrf() { curl -s -b "$1" -c "$1" "$B/admin.php?module=internal_files" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
app_file_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $f = require $argv[1]; echo $f($app, array_slice($argv, 2));' -- "$@"); }
setting_or_empty() { sq "SELECT COALESCE((SELECT hodnota FROM ka_nastaveni WHERE promenna = '$1'), '')"; }
app_db_settings_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db(); $s = $app->settings(); $a = array_slice($argv, 1); '"$1" -- "${@:2}"); }
admin_csrf() { curl -s -b "$JAR" -c "$JAR" "$B/admin.php?${1:-module=internal_files}" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
admin_page() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' "$B/admin.php?$1"; }
admin_page_as() { curl -s -b "${2:-$JAR}" -c "${2:-$JAR}" -o "$WORK/response" -w '%{http_code}' "$B/admin.php?$1"; }
response_has() { grep -c -- "$1" "$WORK/response" | sed 's/^[1-9][0-9]*$/1/'; }
response_has_text() { grep -qF -- "$1" "$WORK/response" && echo 1 || echo 0; } # the text as written, never a pattern
jar_post() { local jar="$1" query="$2"; shift 2; curl -s -b "$jar" -c "$jar" -o "$WORK/response" -L "$B/admin.php?$query" "$@"; } # follows the redirect: the flash is in $WORK/response
jar_csrf() { admin_page_as "${2:-module=dashboard}" "$1" > /dev/null; csrf; }
file_links() { sq "SELECT IFNULL(GROUP_CONCAT(CONCAT(file_id, '@', kind, ':', record_id) ORDER BY file_id, kind, record_id SEPARATOR ' '), '-') FROM ka_internal_file_links WHERE $1"; }
mcp_result() { mcp_call "$1" "$2" "$3" | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo $r["result"]["content"][0]["text"] ?? json_encode($r["error"] ?? $r);'; }
a350_mcp() { mcp_call "$A350_TOKEN" "$1" "$2"; }
a350_site() { # a350_site <comma-separated paths> – (re)starts the fake old site with these pages in its sitemap
  [ -z "${A350_PID:-}" ] || { kill "$A350_PID" 2>/dev/null || true; wait "$A350_PID" 2>/dev/null || true; }
  : > "$A350_LOG"
  (cd "$ROOT/tools" && KALETA_FAKE_SLEEP=3 KALETA_FAKE_LOG="$A350_LOG" KALETA_FAKE_MODE=a350 KALETA_FAKE_PAGES="$1" exec php -S "127.0.0.1:$A350_PORT" fake-old-site.php > /dev/null 2>&1) & A350_PID=$!
  for _ in $(seq 1 30); do curl -s -o /dev/null "$A350/robots.txt" && break; sleep 0.3; done
}
a350_found() { # a new website import of the fake site over MCP, until its preview; A350_ID is its id
  a350_mcp import_website "{\"url\":\"$A350\",\"images\":${1:-true}}" > "$WORK/response"; A350_ID=$(import_field import_id)
  for _ in $(seq 1 20); do [ "$(import_field phase)" = finding ] || break; a350_mcp import_website "{\"import_id\":\"$A350_ID\"}" > "$WORK/response"; done
}
a350_confirm() { [ -n "$1" ] || { head -c 400 "$WORK/response"; echo; return 0; }; (cd "$WORK/web" && exec php -r 'require "system/bootstrap.php"; $s = Kaleta\Core\WebImport::load($argv[1]) ?? exit(1); $s["faze"] = "import"; $s["pozice"] = 0; Kaleta\Core\WebImport::save($s);' -- "$1"); }
a350_batch() { # a350_batch <import id> [seconds] – one batch of the import in the CLI; prints phase:position
  (cd "$WORK/web" && KALETA_IMPORT_LOCAL=1 exec php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone();
    $s = Kaleta\Core\WebImport::load($argv[1]); $admin = (int) $app->db()->value("SELECT idu FROM {uzivatele} WHERE user = ?", ["admin"]); $t = (float) ($argv[2] ?? 15);
    (new Kaleta\Core\WebImport($app->db(), $app->settings(), $admin, new Kaleta\Core\ImageDownloader($s["web"], true)))->step($s, fn (array $x) => Kaleta\Core\WebImport::save($x), $t, $t);
    Kaleta\Core\WebImport::save($s); echo $s["faze"], ":", $s["pozice"];' -- "$@")
}
a350_state() { php -r '$s = json_decode((string) file_get_contents($argv[1]), true); $v = $s; foreach (array_slice($argv, 2) as $k) { $v = $v[$k] ?? null; } echo $v === null ? "" : (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));' -- "$WORK/web/storage/import/web-$A350_ID.json" "$@"; }
login_to() { rm -f "$2"; curl -s -c "$2" -b "$2" -o "$WORK/response" "$B/admin.php"; curl -s -b "$2" -c "$2" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d "user=$1" --data-urlencode "password=$PASSWORD"; }
form_watch() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); echo Kaleta\Builder\ApplicationFormWatch::run($app);'); }
says_when() { if [[ "$1" == *"$2"* ]]; then echo "$3"; else echo "$1"; fi; }
app_db_notz_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $db = $app->db(); '"$1" -- "${@:2}"); }
mails_to() { sq "SELECT COUNT(*) FROM ka_posta WHERE komu = '$1'"; }
send_blocked() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); echo Kaleta\Core\SendRegister::blocked($app->db(), $argv[1]) ?? "none";' -- "$1"); }
smtp_down() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('smtp_port', '1')" > /dev/null; } # nothing listens on port 1
smtp_up() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $MAIL_SINK_VALUES" > /dev/null; }
b351_clear() { find "${B351_DIR:?}" -name '*.eml' -delete; }
# b351_subscribers <address>…: exactly these confirmed subscribers, in this order
b351_subscribers() { local values="" a; for a in "$@"; do values="$values${values:+, }('$a', 1, '$(php -r 'echo bin2hex(random_bytes(16));')', '$(site_time)', '$(site_time)')"; done
  sq "DELETE FROM ka_odberatele; INSERT INTO ka_odberatele (email, stav, token, datum, potvrzeno) VALUES $values"; }
# b351_newsletter <subject>: a draft by the admin; prints its id
b351_newsletter() { sq "INSERT INTO ka_newsletters (subject, intro, news_mode, status, author, created, changed) VALUES ('$1', 'Dobrý den', 'none', 'draft', (SELECT idu FROM ka_uzivatele WHERE user = 'admin'), '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()"; }
b351_alive() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('tasks_last_run', UNIX_TIMESTAMP())"; }
b351_cron() { b351_alive; run_job newsletter_mailing > /dev/null; }
b351_state() { sq "SELECT CONCAT_WS('|', status, recipients, sent_count, failed_count, skipped_count) FROM ka_newsletters WHERE id = $1"; }
b351_sum() { sq "SELECT recipients = sent_count + failed_count + skipped_count FROM ka_newsletters WHERE id = $1"; }
b351_count() { find "${B351_DIR:?}" -name '*.eml' | wc -l | tr -d ' '; }
b351_mails() { grep -l "^X-Rcpt-To: $1" "$B351_DIR"/*.eml 2>/dev/null | wc -l | tr -d ' '; }
# the fake server writes its file a moment after it accepted the message
b351_wait() { local i; for i in $(seq 1 25); do [ "$(b351_count)" -ge "$1" ] && return 0; sleep 0.2; done; }
input_has() { local n; n=$(grep -cF -- "$1" || true); [ "${n:-0}" -gt 0 ] && echo 1 || echo 0; } # reads the whole input (no SIGPIPE under pipefail)
site_search_page() { curl -s -G -A "Mozilla/5.0 test" "$B/hledani" --data-urlencode "q=$1" ${2:+-d "page=$2"}; }
# the hrefs of the results in their order, joined by |
site_search_hrefs() { site_search_page "$1" "${2:-}" | sed -n '/<ul class="vypis-stranky">/,/<\/ul>/p' | grep -o '<a href="[^"]*"' | sed 's/<a href="//; s/"$//' | tr '\n' '|'; }
site_search() { curl -s -G -A "Mozilla/5.0 test" "$B/hledani" --data-urlencode "q=$1"; }
site_search_found() { local n; n=$(site_search "$1" | grep -c "href=\"$2\"" || true); echo "${n:-0}"; }
page_search_text() { sq "SELECT COALESCE(hledani, 'NULL') FROM ka_stranky WHERE ids = ${1:-0}"; }
item_search_text() { sq "SELECT COALESCE(hledani, 'NULL') FROM ka_kolekce_polozky WHERE idp = ${1:-0}"; }
# s354_php '<code>' [args…]: PHP on the test site with $app, $db and the administrator signed in (the sections 5000–5040 share it)
s354_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db();
  $app->auth()->signInAs((array) $db->one("SELECT * FROM {uzivatele} WHERE user = ?", ["admin"])); use Kaleta\Core\Mailing; '"$1" -- "${@:2}"); }
s354_settings_save() { sq "SELECT CONCAT(promenna, '=', REPLACE(TO_BASE64(hodnota), '\\n', '')) FROM ka_nastaveni WHERE promenna IN ($S354_KEYS)" > "$WORK/s354-settings-$1"; }
s354_settings_restore() {
  local line; sq "DELETE FROM ka_nastaveni WHERE promenna IN ($S354_KEYS)" > /dev/null
  while IFS= read -r line; do [ -n "$line" ] && sq "INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('${line%%=*}', FROM_BASE64('${line#*=}'))" > /dev/null; done < "$WORK/s354-settings-$1"
  rm -f "$WORK/s354-settings-$1"
}
# a site that may send: SMTP through the suite's mail sink, cron seen now, the sender named, two more languages
s354_sending_site() {
  sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $MAIL_SINK_VALUES, ('mail_from', 'web@example.cz'), ('tasks_last_run', UNIX_TIMESTAMP()), ('company_name', 'Testovací firma s.r.o.'), ('company_street', 'Dlouhá 12'), ('company_postcode', '110 00'),
    ('company_city', 'Praha'), ('additional_languages', 'en,de'), ('pipeline_stages', '')" > /dev/null
}
# s354_fixture: no newsletters, and subscribers in three languages – cs (default, ''), en, de – with an unconfirmed one, one on the send
# register, two without a contact and three customers (won deals); prints nothing
s354_fixture() {
  s354_php '$db->run("DELETE FROM {newsletter_queue}"); $db->run("DELETE FROM {newsletters}"); $db->run("DELETE FROM {odberatele}"); $db->run("DELETE FROM {deals} WHERE title LIKE ?", ["S354 %"]);
    $now = Kaleta\Core\Clock::now(); $won = (string) Kaleta\Core\Deals::wonContactsSql($app->settings())[1][0];
    foreach ([["s354-cs1", 1, "", true, true], ["s354-cs2", 1, "", true, false], ["s354-cs3", 1, "", false, false], ["s354-cs4", 0, "", true, true], ["s354-bounced", 1, "", true, false],
        ["s354-en1", 1, "en", true, true], ["s354-en2", 1, "en", false, false], ["s354-de1", 1, "de", true, true]] as [$name, $confirmed, $language, $contact, $customer]) {
        $email = $name . "@example.com"; $contactId = null;
        if ($contact) {
            $contactId = (int) ($db->value("SELECT id FROM {contacts} WHERE email_norm = ?", [$email]) ?? $db->insert("contacts", ["email" => $email, "email_norm" => $email, "created_at" => $now, "updated_at" => $now]));
        }
        $db->insert("odberatele", ["email" => $email, "stav" => $confirmed, "token" => bin2hex(random_bytes(16)), "datum" => $now, "potvrzeno" => $confirmed ? $now : null, "language" => $language, "contact_id" => $contactId]);
        if ($customer) {
            $db->insert("deals", ["title" => "S354 " . $name, "contact_id" => $contactId, "stage" => $won, "closed_at" => $now, "created_at" => $now, "updated_at" => $now]);
        }
    }
    Kaleta\Core\SendRegister::record($db, "bounced", "s354-bounced@example.com");'
}
newsletter_state() { sq "SELECT CONCAT(status, '/', recipients, '/', (SELECT COUNT(*) FROM ka_newsletter_queue WHERE newsletter_id = ka_newsletters.id)) FROM ka_newsletters WHERE id = ${1:-0}"; }
# claude_session_new: the next change of Claude starts a new session; claude_undo [arguments]: undoes the newest session, the answer in $WORK/text (4.1.5)
claude_session_new() { sq "UPDATE ka_agent_sessions SET last_at = '2000-01-01 00:00:00'" > /dev/null; }
claude_undo() { mcp undo_agent_session "{\"id\":$(sq "SELECT MAX(id) FROM ka_agent_sessions"),\"confirm\":true${1:-}}" > "$WORK/response"; mcp_text; claude_session_new; }
mcp_to_response() { curl -s -X POST "$B/mcp" -H "Authorization: Bearer $1" -H 'Content-Type: application/json' --data-binary "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$2\",\"arguments\":$3}}" > "$WORK/response"; }
# response_value <key>…: a value of the tool result (the text of the answer as JSON); an error text is printed as it is
response_value() { php -r '$t = (string) (json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? ""); $v = json_decode($t, true); if (!is_array($v)) { echo $t; exit; }
  foreach (array_slice($argv, 2) as $k) { $v = is_array($v) ? ($v[$k] ?? null) : null; } echo is_bool($v) ? ($v ? "true" : "false") : (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));' -- "$WORK/response" "$@"; }
form_signature() { local t; t=$(( $(date +%s) - 10 )); echo "$t $(php -r 'echo hash_hmac("sha256", $argv[1], $argv[2]);' "$1|$t" "$(setting_plain secret_key)")"; }
# enquiry_action <action> [curl args…]: a POST of the Enquiries module with a fresh token (read from the list, so no detail visit marks anything read)
enquiry_action() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=$1" -d "_csrf=$(csrf)" "${@:2}"; }
enquiry_state() { sq "SELECT CONCAT_WS('|', stav, IFNULL(prirazeno, '-'), IF(waiting_since IS NULL, 'no', IF(DATE(waiting_since) = '$(site_date today)', 'today', DATE(waiting_since)))) FROM ka_poptavky WHERE idp = $1"; }

# 3.15 N315-1 (0530) and 4.0.14 (6700): a file uploaded by the drafts-only connection of 0530 waits in staging – its path;
# the HTTP code an anonymous visitor gets for a path
stage_upload() { mcp_as "$DRAFT_TOKEN" upload_file "{\"filename\":\"$1\",\"data\":\"$2\"}" > "$WORK/response"; mcp_text; grep -o "media/[0-9]*/[0-9]*/${1%.*}-[a-f0-9]*\.${1##*.}" "$WORK/text" | head -1 || true; }
anon_code() { curl -s -o /dev/null -w '%{http_code}' "$B/$1"; }
request_shown_state() { admin_page "module=requests&action=detail&id=$1" > /dev/null; { grep -o 'data-request-state="[a-z_]*"' "$WORK/response" || true; } | head -1 | cut -d'"' -f2; } # <request>: the state its screen says
