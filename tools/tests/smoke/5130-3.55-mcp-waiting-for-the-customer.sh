echo "== 3.55 MCP: update_enquiry waiting (idempotent, self-assigning, refused for drafts and resolved), list_enquiries status=waiting with waiting_since, my_work carries it"
features +poptavky
W5130_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
# a full and a drafts-only connection of their own (the shared token may be limited or gone after earlier sections)
W5130_FULL="kaleta_$(openssl rand -hex 24)"; W5130_DRAFTS="kaleta_$(openssl rand -hex 24)"
sq "INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) SELECT idu, 'w5130 full', 'full', 'all', SHA2('$W5130_FULL', 256), '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'
  UNION ALL SELECT idu, 'w5130 drafts', 'drafts', 'all', SHA2('$W5130_DRAFTS', 256), '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'" > /dev/null
w5130_raw() { curl -s -X POST "$B/mcp" -H "Authorization: Bearer $1" -H 'Content-Type: application/json' --data-binary "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$2\",\"arguments\":$3}}" > "$WORK/response"; }
# w5130_value <key>…: a value of the tool result (the text of the answer as JSON); an error text is printed as it is
w5130_value() { php -r '$t = (string) (json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? ""); $v = json_decode($t, true); if (!is_array($v)) { echo $t; exit; }
  foreach (array_slice($argv, 2) as $k) { $v = is_array($v) ? ($v[$k] ?? null) : null; } echo is_bool($v) ? ($v ? "true" : "false") : (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));' -- "$WORK/response" "$@"; }
# w5130_rows <list key or ""> <id>: of the result rows (the whole result, or one of its lists), how many there are, how many carry waiting_since, and the row <id>'s waiting_since date (or "-")
w5130_rows() { php -r '$v = json_decode((string) (json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? ""), true); $rows = $argv[2] === "" ? $v : ($v[$argv[2]] ?? []);
  $rows = is_array($rows) ? $rows : []; $mine = array_values(array_filter($rows, fn ($r) => (int) ($r["id"] ?? 0) === (int) $argv[3]));
  echo count($rows), "|", count(array_filter($rows, fn ($r) => isset($r["waiting_since"]))), "|", isset($mine[0]["waiting_since"]) ? substr($mine[0]["waiting_since"], 0, 10) : "-";' -- "$WORK/response" "$1" "$2"; }
w5130_new() { sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav, prirazeno) VALUES ('$(site_time)', 'Poptávka 5130', 'stranka:1', '/kontakt', '$1', '[[\"Zpráva\",\"Dobrý den 5130\"]]', ${2:-0}, ${3:-NULL}); SELECT LAST_INSERT_ID();"; }
w5130_state() { sq "SELECT CONCAT_WS('|', stav, IFNULL(prirazeno, '-'), IF(waiting_since IS NULL, 'no', IF(DATE(waiting_since) = '$(site_date today)', 'today', DATE(waiting_since)))) FROM ka_poptavky WHERE idp = $1"; }

# waiting: true on a new enquiry nobody handles – read, taken by the connected user, today; the repeat keeps the date
W5130_A=$(w5130_new a5130@example.cz)
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_A,\"waiting\":true}"
expect "3.55 MCP: update_enquiry waiting=true marks it today, moves it to read and gives it to the connected user – changed names waiting and assignee" \
  "$(w5130_value changed)|$(w5130_state "$W5130_A")" "[\"waiting\",\"assignee\"]|1|$W5130_ADMIN|today"
sq "UPDATE ka_poptavky SET waiting_since = '$(site_time '-3 days')' WHERE idp = $W5130_A" > /dev/null
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_A,\"waiting\":true}"
expect "3.55 MCP: a repeated waiting=true changes nothing (idempotent) – the first date stays" "$(w5130_value changed)|$(w5130_state "$W5130_A")" "[]|1|$W5130_ADMIN|$(site_date '-3 days')"

# list_enquiries status=waiting: only waiting rows, each with waiting_since; the others carry no such key; the Czech alias too
W5130_B=$(w5130_new b5130@example.cz 1 "$W5130_ADMIN")
W5130_WAITING=$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE stav < 2 AND waiting_since IS NOT NULL AND kategorie <> 'spam'")
w5130_raw "$W5130_FULL" list_enquiries '{"status":"waiting","limit":50}'
expect "3.55 MCP: list_enquiries status=waiting returns the waiting enquiries only, every row with waiting_since (YYYY-MM-DD HH:MM), A among them" \
  "$(w5130_rows "" "$W5130_A")|$(w5130_value 0 waiting_since | grep -cE '^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}$')" "$W5130_WAITING|$W5130_WAITING|$(site_date '-3 days')|1"
w5130_raw "$W5130_FULL" list_enquiries '{"stav":"ceka","limit":50}'
expect "3.55 MCP: the Czech alias stav=ceka answers the same" "$(w5130_rows "" "$W5130_A")" "$W5130_WAITING|$W5130_WAITING|$(site_date '-3 days')"
w5130_raw "$W5130_FULL" list_enquiries '{"limit":50}'
expect "3.55 MCP: without the filter a waiting row carries waiting_since and one that does not wait carries none (B, open, newest)" \
  "$(w5130_rows "" "$W5130_B" | cut -d'|' -f3)|$(w5130_rows "" "$W5130_A" | cut -d'|' -f3)" "-|$(site_date '-3 days')"
w5130_raw "$W5130_FULL" my_work '{}'
expect "3.55 MCP: my_work carries waiting_since on the assigned enquiry that waits, not on the one that does not" \
  "$(w5130_rows enquiries_assigned "$W5130_A" | cut -d'|' -f3)|$(w5130_rows enquiries_assigned "$W5130_B" | cut -d'|' -f3)" "$(site_date '-3 days')|-"

# waiting: false ends it, the enquiry stays open; repeated it changes nothing
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_A,\"waiting\":false}"
W5130_OFF="$(w5130_value changed)|$(w5130_state "$W5130_A")"
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_A,\"waiting\":false}"
expect "3.55 MCP: waiting=false ends the waiting (the enquiry stays open and its person), a second false changes nothing" "$W5130_OFF|$(w5130_value changed)" "[\"waiting\"]|1|$W5130_ADMIN|no|[]"

# a drafts-only connection may not say whose move it is – not even waiting: null; nothing changes
w5130_raw "$W5130_DRAFTS" update_enquiry "{\"id\":$W5130_B,\"waiting\":true}"; W5130_D1=$(grep -c 'the waiting state' "$WORK/response")
w5130_raw "$W5130_DRAFTS" update_enquiry "{\"id\":$W5130_B,\"waiting\":null,\"category\":\"sales\"}"; W5130_D2=$(grep -c 'can only save drafts' "$WORK/response")
expect "3.55 MCP: a drafts-only connection is refused for waiting true and null – nothing saved, not even the triage of that call" \
  "$W5130_D1|$W5130_D2|$(w5130_state "$W5130_B")|$(sq "SELECT kategorie FROM ka_poptavky WHERE idp = $W5130_B")" "1|1|1|$W5130_ADMIN|no|"

# refused with status resolved or new and on a resolved enquiry; status: waiting points to the flag
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_B,\"waiting\":true,\"status\":\"resolved\"}"; W5130_R1=$(grep -c 'reopen it first' "$WORK/response")
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_B,\"waiting\":true,\"status\":\"new\"}"; W5130_R2=$(grep -c 'reopen it first' "$WORK/response")
expect "3.55 MCP: waiting=true with status resolved or new is refused before anything is written" "$W5130_R1|$W5130_R2|$(w5130_state "$W5130_B")" "1|1|1|$W5130_ADMIN|no"
W5130_C=$(w5130_new c5130@example.cz 2 "$W5130_ADMIN")
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_C,\"waiting\":true}"
expect "3.55 MCP: a resolved enquiry does not wait – refused, nothing changes" "$(grep -c 'reopen it first' "$WORK/response")|$(w5130_state "$W5130_C")" "1|2|$W5130_ADMIN|no"
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_C,\"status\":\"read\",\"waiting\":true}"
expect "3.55 MCP: status read and waiting=true in one call reopen it and mark it from today" "$(w5130_value changed)|$(w5130_state "$W5130_C")" "[\"stav\",\"waiting\"]|1|$W5130_ADMIN|today"
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_B,\"status\":\"waiting\"}"
expect "3.55 MCP: status: waiting gets an error that points to waiting: true" "$(grep -c 'status must be new, read or resolved – to mark it waiting for the customer use waiting: true' "$WORK/response")|$(w5130_state "$W5130_B")" "1|1|$W5130_ADMIN|no"

# status: resolved – on an enquiry that waits it names waiting; on one that never waited changed is what it was before 3.55
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_C,\"status\":\"resolved\"}"
expect "3.55 MCP: status resolved on a waiting enquiry ends the waiting and says so" "$(w5130_value changed)|$(w5130_state "$W5130_C")" "[\"stav\",\"waiting\"]|2|$W5130_ADMIN|no"
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_B,\"status\":\"resolved\"}"
expect "3.55 MCP: status resolved on an enquiry that never waited returns the changed of before 3.55" "$(w5130_value changed)|$(w5130_state "$W5130_B")" "[\"stav\"]|2|$W5130_ADMIN|no"

# assignee "none" in the same call is respected – the mark does not give the enquiry to the connected user
W5130_E=$(w5130_new e5130@example.cz 1)
w5130_raw "$W5130_FULL" update_enquiry "{\"id\":$W5130_E,\"assignee\":\"none\",\"waiting\":true}"
expect "3.55 MCP: waiting=true with assignee none marks it and leaves it unassigned" "$(w5130_value changed)|$(w5130_state "$W5130_E")" "[\"waiting\"]|1|-|today"

# reply_to_enquiry has no waiting parameter: with keep_open its answer points to update_enquiry waiting=true, and the reply never marks
W5130_FROM=$(sq "SELECT IFNULL((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'mail_from'), '')")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web5130@example.cz')" > /dev/null
W5130_F=$(w5130_new f5130@example.cz 1 "$W5130_ADMIN"); W5130_G=$(w5130_new g5130@example.cz 1 "$W5130_ADMIN")
mcp_call "$W5130_FULL" reply_to_enquiry "{\"id\":$W5130_F,\"text\":\"Dobrý den, posíláme ceník.\",\"keep_open\":true,\"confirm\":true}" > "$WORK/response"
W5130_KEEP="$(w5130_value status)|$(w5130_value next | grep -c 'If you now wait for the customer: update_enquiry waiting=true.')|$(w5130_state "$W5130_F")"
mcp_call "$W5130_FULL" reply_to_enquiry "{\"id\":$W5130_G,\"text\":\"Dobrý den, hotovo.\",\"confirm\":true}" > "$WORK/response"
expect "3.55 MCP: reply_to_enquiry with keep_open names update_enquiry waiting=true and does not mark; a resolving reply does not name it" \
  "$W5130_KEEP|$(w5130_value status)|$(w5130_value next | grep -c 'waiting=true')|$(w5130_state "$W5130_G")" "sent|1|1|$W5130_ADMIN|no|sent|0|2|$W5130_ADMIN|no"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', '$W5130_FROM')" > /dev/null

sq "DELETE FROM ka_poptavky WHERE email LIKE '%5130@example.cz'; DELETE FROM ka_api_tokeny WHERE nazev LIKE 'w5130 %'" > /dev/null
