echo "== 3.56 C1: save_build, edit_build and save_classes say what the sanitizer dropped; a clean save has no such key"
# a JSON value of the last response's text: c5230_get dropped 0 field
c5230_get() { php -r '$v = json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? "null", true); foreach (array_slice($argv, 2) as $k) { $v = is_array($v) ? ($v[$k] ?? null) : null; } echo is_scalar($v) || $v === null ? var_export($v, true) : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);' -- "$WORK/response" "$@"; }
c5230_keys() { php -r 'echo implode(",", array_keys(json_decode(json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? "[]", true) ?: []));' -- "$WORK/response"; }
mcp create_page '{"title":"Stranka S5230","slug":"stranka-s5230","content":"<p>x</p>"}' > "$WORK/response"; C5230_PAGE=$(mcp_value id)

# a clean save: the keys of 3.55 and no "dropped"
mcp save_build "{\"id\":${C5230_PAGE:-0},\"build\":{\"v\":1,\"children\":[{\"id\":\"s5230\",\"type\":\"section\",\"children\":[{\"id\":\"h5230\",\"type\":\"heading\",\"content\":{\"text\":\"Hello\"}}]}]}}" > "$WORK/response"
C5230_CLEAN_KEYS=$(c5230_keys)
expect "3.56 C1: a clean save_build has no dropped and no untrusted key" "$(echo "$C5230_CLEAN_KEYS" | grep -c 'dropped\|untrusted' || true)|$(c5230_get errors)" "0|[]"

# a misspelt content key and two forbidden declarations: dropped names them by id and path, every earlier key is unchanged
mcp save_build "{\"id\":${C5230_PAGE:-0},\"build\":{\"v\":1,\"children\":[{\"id\":\"s5230\",\"type\":\"section\",\"css\":\"color: red; behavior: url(x); -moz-binding: url(y)\",\"children\":[{\"id\":\"h5230\",\"type\":\"heading\",\"content\":{\"text\":\"Hello\",\"subtitle\":\"lost\"}}]}]}}" > "$WORK/response"
expect "3.56 C1: save_build returns dropped – two declarations and the unknown key, by id and path, marked untrusted" \
  "$(c5230_get dropped 0 why)|$(c5230_get dropped 0 value)|$(c5230_get dropped 1 value)|$(c5230_get dropped 2 id)|$(c5230_get dropped 2 path)|$(c5230_get dropped 2 field)|$(c5230_get dropped 2 why)|$(c5230_get untrusted)" \
  "'declaration'|'behavior: url(x)'|'-moz-binding: url(y)'|'h5230'|'deti[0].deti[0]'|'content.subtitle'|'unknown_key'|[\"dropped\"]"
expect "3.56 C1: every key of the clean save is still there, errors keep their one slot" "$(c5230_keys | grep -c "^${C5230_CLEAN_KEYS},dropped,untrusted\$" || true)|$(c5230_get errors deti[0].css)" \
  "1|'Declaration not allowed: -moz-binding: url(y)'"

# edit_build re-sanitizes the draft: a replaced option is named, the draft itself had nothing else to drop
mcp edit_build "{\"id\":${C5230_PAGE:-0},\"operations\":[{\"op\":\"insert\",\"elements\":[{\"id\":\"b5230\",\"type\":\"button\",\"content\":{\"text\":\"Go\",\"variant\":\"neon\"}}],\"into\":\"s5230\",\"position\":1}]}" > "$WORK/response"
expect "3.56 C1: edit_build returns dropped with the replaced option in English" "$(c5230_get dropped 0 id)|$(c5230_get dropped 0 field)|$(c5230_get dropped 0 why)|$(c5230_get dropped 0 value)|$(c5230_get dropped 1)" \
  "'b5230'|'content.variant'|'replaced'|'neon'|NULL"

# the Czech alias gets the same list with the stored field names
mcp stavba_uloz "{\"id\":${C5230_PAGE:-0},\"stavba\":{\"v\":1,\"deti\":[{\"id\":\"s5230\",\"typ\":\"sekce\",\"deti\":[{\"id\":\"h5230\",\"typ\":\"nadpis\",\"obsah\":{\"text\":\"Ahoj\",\"podtitul\":\"x\"}}]}]}}" > "$WORK/response"
expect "3.56 C1: the Czech alias names the stored field" "$(c5230_get dropped 0 field)|$(c5230_get dropped 0 why)" "'obsah.podtitul'|'unknown_key'"

# save_classes: the declarations the converter left out, with the class and the state
mcp save_classes '{"css":".karta-s5230 { color: red; behavior: url(x) } @media (max-width: 767px) { .karta-s5230 { mask: url(#m) } }"}' > "$WORK/response"
expect "3.56 C1: save_classes returns dropped with class, state and declaration" "$(c5230_get dropped 0 class)|$(c5230_get dropped 0 state)|$(c5230_get dropped 1 value)|$(c5230_get untrusted)" \
  "'karta-s5230'|'mobile'|'behavior: url(x)'|[\"dropped\"]"
mcp save_classes '{"css":".karta2-s5230 { color: red }"}' > "$WORK/response"
expect "3.56 C1: a clean save_classes has no dropped" "$(c5230_get dropped)" "NULL"

mcp save_classes '{"delete":["karta-s5230","karta2-s5230"]}' > /dev/null
sq "DELETE FROM ka_stavba_revize WHERE ids = ${C5230_PAGE:-0}; DELETE FROM ka_stranky WHERE ids = ${C5230_PAGE:-0}" > /dev/null
