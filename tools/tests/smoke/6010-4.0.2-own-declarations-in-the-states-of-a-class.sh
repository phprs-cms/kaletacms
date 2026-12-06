echo "== 4.0.2: hover and breakpoint states of a shared class keep safe declarations without a property – MCP, builder, draft look, versions, page package, export"
s6010_stored() { sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(styl, '\$.css.$1')) FROM ka_tridy WHERE nazev = '${2:-s6010}'"; }
s6010_rule() { curl -s "$B/${1:-s6010}" | grep -o '\.s6010:is(:hover, :focus-visible) { [^}]*}' | head -1; }
mcp discard_look '{}' > /dev/null
mcp create_page '{"title":"States S6010","slug":"s6010","content":"<p>x</p>","show":true}' > "$WORK/response"; S6010_PAGE=$(mcp_value id)
mcp build_from_html "{\"id\":${S6010_PAGE:-0},\"html\":\"<style>.s6010 { float: left } .s6010:hover { filter: grayscale(1); color: var(--ka-barva-primarni) } @media (max-width: 767px) { .s6010 { float: none; mask: url(m) } }</style><section><p class='s6010'>States</p></section>\",\"publish\":true}" > "$WORK/response"
expect "4.0.2: build_from_html stores the own declarations of the states and names only the one that is not allowed" \
  "$(s6010_stored hover)|$(s6010_stored mobil)|$(grep -c 'the declaration “mask: url(m)” is not allowed' "$WORK/response")|$(grep -c 'float: none”\|grayscale(1)”' "$WORK/response")" "filter: grayscale(1);|float: none;|1|0"
sq "UPDATE ka_stranky SET zobrazit = 1 WHERE ids = ${S6010_PAGE:-0}" > /dev/null
curl -s "$B/s6010" > "$WORK/s6010.html"
expect "4.0.2: the page draws them after the properties of the same rule, the phone state in its @media, all in the layer of classes" \
  "$(s6010_rule)|$(grep -c '@media (max-width: 767px) { .s6010 { float: none; } }' "$WORK/s6010.html")|$(php -r '$h = file_get_contents($argv[1]); $l = strpos($h, "@layer tridy {"); $p = strpos($h, "@layer prvky {"); $c = strpos($h, ".s6010 { float: none; }"); echo $l !== false && $l < $c && ($p === false || $c < $p) ? "tridy" : "elsewhere";' -- "$WORK/s6010.html")" \
  ".s6010:is(:hover, :focus-visible) { color: var(--ka-barva-primarni); filter: grayscale(1); }|1|tridy"

# save_classes changes one state in the draft look; list_classes shows it with English states, the site after publish_look
mcp save_classes '{"css":".s6010:hover { filter: none }"}' > /dev/null
mcp list_classes '{"name":"s6010"}' > "$WORK/response"
expect "4.0.2: save_classes replaces the hover state in the draft and keeps the phone state; list_classes names the states in English" \
  "$(php -r '$c = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? "[]", true)[0] ?? []; ksort($c["style"]["css"]); echo json_encode([$c["style"], $c["draft"] ?? false]);' -- "$WORK/response")|$(s6010_rule | grep -c grayscale)" \
  '[{"css":{"hover":"filter: none;","mobile":"float: none;"}},true]|1'
mcp publish_look '{}' > /dev/null
expect "4.0.2: publish_look brings it to the site" "$(s6010_rule)|$(s6010_stored mobil)" ".s6010:is(:hover, :focus-visible) { filter: none; }|float: none;"
S6010_VERSION=$(sq "SELECT MAX(id) FROM ka_look_versions")
mcp restore_look_version "{\"id\":${S6010_VERSION:-0}}" > /dev/null; mcp publish_look '{}' > /dev/null
expect "4.0.2: an earlier look comes back with the own declarations it had" "$(s6010_stored hover)|$(s6010_rule | grep -c 'filter: grayscale(1)')" "filter: grayscale(1);|1"

# the class editor of the builder sends the same shape; what is not allowed is left out with a warning
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=pages&action=edit&id=$S6010_PAGE"; S6010_CSRF=$(csrf)
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -X POST "$B/admin.php?module=pages&action=build_class&id=$S6010_PAGE" -d "_csrf=$S6010_CSRF" -d name=s6010 -d 'css=float: left;' \
  --data-urlencode 'styl={"hover":{"barva":"text"},"css":{"hover_mobil":"clip-path: none; width: calc(1px","mobil":"float: none } body { display: none","tablet":""}}'
expect "4.0.2: the class editor keeps the safe declaration of a state, warns about an open bracket and a closed rule" \
  "$(php -r '$j = json_decode(file_get_contents($argv[1]), true); echo json_encode([$j["tridy"]["s6010"]["styl"] ?? null, array_keys($j["chyby"] ?? [])]);' -- "$WORK/response")" \
  '[{"hover":{"barva":"text"},"css":{"hover_mobil":"clip-path: none;"}},["s6010.css.hover_mobil","s6010.css.mobil"]]'
mcp discard_look '{}' > /dev/null

# the page package and the site export carry them; an import of a package cleans them
curl -s -b "$JAR" -o "$WORK/s6010.json" "$B/admin.php?module=pages&action=export&id=$S6010_PAGE"
sed -i.bak -e 's/s6010/s6010b/g' -e 's/"float: none;"/"float: none; mask: url(\/\/x); width: calc(1px"/' "$WORK/s6010.json"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=pages&action=import" -F "_csrf=$S6010_CSRF" -F "soubor=@$WORK/s6010.json;type=application/json"
expect "4.0.2: a page package brings the class with the own declarations of its states, cleaned" "$(s6010_stored hover s6010b)|$(s6010_stored mobil s6010b)" "filter: grayscale(1);|float: none;"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=transfer&action=export" -d "_csrf=$(csrf)"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=transfer"
S6010_EXPORT=$(grep -o 'export-[0-9]*-[0-9]*-[0-9a-f]*\.[a-z]*' "$WORK/response" | head -1)
curl -s -b "$JAR" -o "$WORK/s6010-export" -X POST "$B/admin.php?module=transfer&action=download" -d "_csrf=$(csrf)" -d "soubor=$S6010_EXPORT"
if [ "${S6010_EXPORT##*.}" = zip ]; then unzip -p "$WORK/s6010-export" obsah.json > "$WORK/s6010-content.json" 2>/dev/null || true; else cp "$WORK/s6010-export" "$WORK/s6010-content.json"; fi
# the row as the importer of a new site takes it (Core\SiteImport): read from the file, cleaned, the same declarations again
expect "4.0.2: the site export carries them and the import of a site keeps them" "$(php -r 'require $argv[1] . "/system/bootstrap.php";
  $row = null; foreach (json_decode(file_get_contents($argv[2]), true)["classes"] ?? [] as $r) { if (in_array("s6010", $r, true)) { $row = $r; } }
  $style = null; foreach ($row ?? [] as $v) { $d = is_string($v) ? json_decode($v, true) : $v; if (is_array($d)) { $style = $d; } }
  $in = (new ReflectionClass(Kaleta\Core\SiteImport::class))->newInstanceWithoutConstructor();
  $out = (new ReflectionMethod($in, "sharedClass"))->invoke($in, ["nazev" => "s6010", "styl" => $style, "css" => ""]); $css = json_decode($out["styl"], true)["css"] ?? []; ksort($css); echo json_encode($css);' -- "$ROOT" "$WORK/s6010-content.json")" \
  '{"hover":"filter: grayscale(1);","mobil":"float: none;"}'

# the draft look is one TEXT value: a change that does not fit is refused with a reason, the draft stays whole
mcp discard_look '{}' > /dev/null
S6010_BIG=$(php -r 'echo json_encode(implode(" ", array_map(fn ($i) => "--ka-v$i: " . str_repeat("a ", 90) . "b;", range(1, 170))));')
mcp save_classes '{"css":".s6010 { float: right }"}' > /dev/null
mcp save_classes "$(php -r 'echo json_encode(["css" => ".s6010b { " . json_decode($argv[1]) . " } .s6010b:hover { filter: none }"]);' -- "$S6010_BIG")" > /dev/null
S6010_FITS=$(sq "SELECT LENGTH(hodnota) > 30000 AND JSON_VALID(hodnota) FROM ka_nastaveni WHERE promenna = 'look_draft'")
S6010_DRAFT=$(sq "SELECT SHA2(hodnota, 256) FROM ka_nastaveni WHERE promenna = 'look_draft'")
mcp save_classes "$(php -r 'echo json_encode(["css" => ".s6010 { " . json_decode($argv[1]) . " }"]);' -- "$S6010_BIG")" > "$WORK/response"
S6010_REFUSED=$(grep -c 'does not fit in the draft look' "$WORK/response" || true)
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' -X POST "$B/admin.php?module=pages&action=build_class&id=$S6010_PAGE" -d "_csrf=$S6010_CSRF" -d name=s6010 -d 'styl={}' --data-urlencode "css=$(php -r 'echo json_decode($argv[1]);' -- "$S6010_BIG")" > "$WORK/s6010-status"
expect "4.0.2: a change that would not fit in the draft look is refused in MCP and in the builder, the draft stays as it was" \
  "$S6010_FITS|$S6010_REFUSED|$(cat "$WORK/s6010-status")|$(php -r '$j = json_decode(file_get_contents($argv[1]), true); echo ($j["ok"] ?? null) === false && str_contains($j["chyba"] ?? "", "64 kB") ? "said" : "no";' -- "$WORK/response")|$(sq "SELECT SHA2(hodnota, 256) = '$S6010_DRAFT' FROM ka_nastaveni WHERE promenna = 'look_draft'")" "1|1|400|said|1"
mcp discard_look '{}' > /dev/null
mcp save_classes '{"css":".s6010 { float: right }"}' > /dev/null; mcp publish_look '{}' > /dev/null
mcp restore_look_version "{\"id\":$(sq "SELECT MAX(id) FROM ka_look_versions")}" > /dev/null
expect "4.0.2: an earlier look brings into the draft only the classes that differ from the published ones" "$(sq "SELECT JSON_KEYS(hodnota, '\$.classes') FROM ka_nastaveni WHERE promenna = 'look_draft'")" '["s6010"]'
mcp publish_look '{}' > /dev/null

mcp save_classes '{"delete":["s6010","s6010b"]}' > /dev/null; mcp publish_look '{}' > /dev/null
sq "DELETE FROM ka_stavba_revize WHERE ids IN (SELECT ids FROM ka_stranky WHERE titulek LIKE 'States S6010%'); DELETE FROM ka_stranky WHERE titulek LIKE 'States S6010%'" > /dev/null
