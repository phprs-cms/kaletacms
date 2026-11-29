echo "== 3.55 review: the waiting never outlives the open enquiry – a Waiting reply reopens a resolved one, Reopen and a move back to new leave no mark, a refused update_enquiry writes nothing"
features +poptavky
R5190_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
R5190_FROM=$(sq "SELECT IFNULL((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'mail_from'), '')")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web5190@example.cz')" > /dev/null
R5190_FULL="kaleta_$(openssl rand -hex 24)"
sq "INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) SELECT idu, 'r5190 full', 'full', 'all', SHA2('$R5190_FULL', 256), '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'" > /dev/null
# already sorted (sales, by hand): the triage job after a reply's response would otherwise sort it on its own, and a row it
# puts under spam leaves the list while the test reads it
r5190_new() { sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav, prirazeno, kategorie, triaged_by) VALUES ('$(site_time)', 'Poptávka 5190', 'stranka:1', '/kontakt', '$1', '[[\"Zpráva\",\"Dobrý den 5190\"]]', ${2:-0}, ${3:-NULL}, 'sales', 'admin'); SELECT LAST_INSERT_ID();"; }
r5190_state() { sq "SELECT CONCAT_WS('|', stav, IFNULL(prirazeno, '-'), IF(waiting_since IS NULL, 'no', IF(DATE(waiting_since) = '$(site_date today)', 'today', DATE(waiting_since)))) FROM ka_poptavky WHERE idp = $1"; }
r5190_post() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=$1" -d "_csrf=$(csrf)" "${@:2}"; }
r5190_reply() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries&action=detail&id=$1"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=reply" -d "_csrf=$(csrf)" -d "id=$1" --data-urlencode "subject=Re: 5190" --data-urlencode "text=Dobrý den, ještě doplňujeme." "${@:2}"; }
r5190_mcp() { curl -s -X POST "$B/mcp" -H "Authorization: Bearer $R5190_FULL" -H 'Content-Type: application/json' --data-binary "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"update_enquiry\",\"arguments\":$1}}" > "$WORK/response"; }
r5190_changed() { php -r '$v = json_decode((string) (json_decode(file_get_contents($argv[1]), true)["result"]["content"][0]["text"] ?? ""), true); echo is_array($v) ? json_encode($v["changed"] ?? null) : "error";' -- "$WORK/response"; }

# a follow-up reply sent with Waiting from a resolved enquiry reopens it, so the mark and the flash tell the truth
R5190_A=$(r5190_new a5190@example.cz 2 "$R5190_ADMIN")
r5190_reply "$R5190_A" -d after=waiting
curl -s -b "$JAR" -c "$JAR" -o "$WORK/r5190-detail" "$B/admin.php?module=enquiries&action=detail&id=$R5190_A"
expect "3.55 review: a reply with Waiting on a resolved enquiry reopens it and marks it today – the chip shows it, the Waiting tab lists it" \
  "$(r5190_state "$R5190_A")|$(grep -c 'data-record-waiting' "$WORK/r5190-detail")|$(curl -s -b "$JAR" "$B/admin.php?module=enquiries&status=waiting&search=a5190%40example.cz" | grep -q "action=detail&amp;id=$R5190_A\"" && echo 1 || echo 0)" \
  "1|$R5190_ADMIN|today|1|1"
# diagnostics for a failure seen only in CI: the row, the list's HTTP code and size, and what the list says about it
curl -s -b "$JAR" -o "$WORK/r5190-list" -w '%{http_code}' "$B/admin.php?module=enquiries&status=waiting&search=a5190%40example.cz" > "$WORK/r5190-code"
if ! grep -q "action=detail&amp;id=$R5190_A\"" "$WORK/r5190-list"; then
  echo "  --     5190 diag: row $(sq "SELECT CONCAT_WS('|', idp, stav, IFNULL(waiting_since, '-'), kategorie, triaged_by, IFNULL(anonymizovano, '-'), datum, NOW()) FROM ka_poptavky WHERE idp = $R5190_A")"
  echo "  --     5190 diag: list HTTP $(cat "$WORK/r5190-code"), $(wc -c < "$WORK/r5190-list") bytes, ids: $(grep -o 'action=detail&amp;id=[0-9]*' "$WORK/r5190-list" | head -5 | tr '\n' ' ')"
  echo "  --     5190 diag: $(grep -o '<title>[^<]*' "$WORK/r5190-list" | head -1); empty: $(grep -c 'empty' "$WORK/r5190-list"); waiting OPEN count: $(sq "SELECT COUNT(*) FROM ka_poptavky WHERE stav < 2 AND waiting_since IS NOT NULL")"
fi
R5190_B=$(r5190_new b5190@example.cz 2 "$R5190_ADMIN")
r5190_reply "$R5190_B" -d after=open
expect "3.55 review: a reply with Still open on a resolved enquiry leaves it as it is (resolved, not waiting)" "$(r5190_state "$R5190_B")" "2|$R5190_ADMIN|no"

# Reopen never brings back a date a writer left on the resolved row; Mark as read on a waiting enquiry keeps the mark
sq "UPDATE ka_poptavky SET waiting_since = '$(site_time '-9 days')' WHERE idp = $R5190_B" > /dev/null
r5190_post status -d idp=$R5190_B -d stav=1
expect "3.55 review: Reopen of a resolved enquiry with a stale date – open, not waiting" "$(r5190_state "$R5190_B")" "1|$R5190_ADMIN|no"
r5190_post waiting -d idp=$R5190_B -d waiting=1
r5190_post status -d idp=$R5190_B -d stav=1
expect "3.55 review: stav=1 on an open waiting enquiry (mark as read) keeps the waiting" "$(r5190_state "$R5190_B")" "1|$R5190_ADMIN|today"

# a move back to new ends the waiting – in the admin and over MCP – so the menu badge never counts one To do does not list
r5190_post status -d idp=$R5190_B -d stav=0
expect "3.55 review: stav=0 in the admin ends the waiting (new, not waiting)" "$(r5190_state "$R5190_B")" "0|$R5190_ADMIN|no"
R5190_C=$(r5190_new c5190@example.cz 1 "$R5190_ADMIN")
r5190_mcp "{\"id\":$R5190_C,\"waiting\":true}"
r5190_mcp "{\"id\":$R5190_C,\"status\":\"new\"}"
expect "3.55 review: update_enquiry status new on a waiting enquiry ends the waiting and reports it" "$(r5190_changed)|$(r5190_state "$R5190_C")" "[\"stav\",\"waiting\"]|0|$R5190_ADMIN|no"
r5190_mcp "{\"id\":$R5190_C,\"status\":\"new\"}"
expect "3.55 review: … on an enquiry that does not wait, changed is only stav" "$(r5190_changed)|$(r5190_state "$R5190_C")" "[\"stav\"]|0|$R5190_ADMIN|no"

# everything is validated before anything is written: a wrong category leaves the enquiry as it was
R5190_D=$(r5190_new d5190@example.cz 0)
r5190_mcp "{\"id\":$R5190_D,\"waiting\":true,\"status\":\"read\",\"add_note\":\"Poznámka 5190\",\"category\":\"sale\"}"
expect "3.55 review: update_enquiry with a wrong category is refused before the waiting, the status, the assignee and the note are written" \
  "$(grep -c 'category must be one of' "$WORK/response")|$(r5190_state "$R5190_D")|$(sq "SELECT COUNT(*) FROM ka_comments WHERE target = 'enquiry:$R5190_D'")" "1|0|-|no|0"

sq "DELETE FROM ka_poptavky WHERE email LIKE '%5190@example.cz'; DELETE FROM ka_api_tokeny WHERE nazev = 'r5190 full'; DELETE FROM ka_comments WHERE target LIKE 'enquiry:%' AND text = 'Poznámka 5190'" > /dev/null
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', '$R5190_FROM')" > /dev/null
