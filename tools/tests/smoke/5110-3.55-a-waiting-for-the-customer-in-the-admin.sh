echo "== 3.55 A: waiting for the customer in the admin – set by the reply or by hand, its own tab, the badge, ended by every resolve path, no count moves"
features +poptavky
W5110_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
W5110_FROM=$(sq "SELECT IFNULL((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'mail_from'), '')")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web5110@example.cz')" > /dev/null
w5110_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db(); $a = array_slice($argv, 1); '"$1" -- "${@:2}"); }
# w5110_new <e-mail> [stav] [prirazeno]: an enquiry as a form stores it
w5110_new() { sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav, prirazeno) VALUES ('$(site_time)', 'Poptávka 5110', 'stranka:1', '/kontakt', '$1', '[[\"Zpráva\",\"Dobrý den 5110\"]]', ${2:-0}, ${3:-NULL}); SELECT LAST_INSERT_ID();"; }
# w5110_post <action> [curl args…]: a POST of the Enquiries module with a fresh token (read from the list, so no detail visit marks anything read)
w5110_post() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=$1" -d "_csrf=$(csrf)" "${@:2}"; }
w5110_reply() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries&action=detail&id=$1"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=reply" -d "_csrf=$(csrf)" -d "id=$1" --data-urlencode "subject=Re: 5110" --data-urlencode "text=Dobrý den, posíláme nabídku." "${@:2}"; }
w5110_state() { sq "SELECT CONCAT_WS('|', stav, IFNULL(prirazeno, '-'), IF(waiting_since IS NULL, 'no', IF(DATE(waiting_since) = '$(site_date today)', 'today', DATE(waiting_since)))) FROM ka_poptavky WHERE idp = $1"; }
# w5110_counts: the menu badge (new), "Assigned to me", the open ones (team summary, enquiries_open) – none of them knows about waiting
w5110_counts() { echo "$(w5110_php 'echo Kaleta\Admin\Modules\Enquiries::countNew($db, $app->settings()), "|", Kaleta\Admin\Modules\Enquiries::countAssigned($db, (int) $a[0]);' "$W5110_ADMIN")|$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE stav < 2 AND kategorie <> 'spam'")"; }
w5110_work() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/w5110-work" "$B/admin.php?module=my_work"; sed -n '/data-list="assigned"/,/<\/section>/p' "$WORK/w5110-work" | grep -o '<small>[0-9]*</small>' | head -1 | tr -dc '0-9'; }

# a reply with "After sending: Waiting for the customer's answer" – a new enquiry nobody handles
W5110_A=$(w5110_new waiting5110@example.cz)
check "3.55 A2: the reply form offers one choice after sending, Resolved preselected, with the mailbox sentence" 200 "/admin.php?module=enquiries&action=detail&id=$W5110_A" 'data-reply-after'
expect "3.55 A2: the three choices – resolved checked, waiting, open – and no keep_open checkbox any more" \
  "$(grep -c 'name="after" value="resolved" checked' "$WORK/response")|$(grep -c 'name="after" value="waiting"' "$WORK/response")|$(grep -c 'name="after" value="open"' "$WORK/response")|$(grep -c 'name="keep_open"' "$WORK/response")|$(grep -c 'Kaleta vaši poštovní schránku nečte' "$WORK/response")" "1|1|1|0|1"
w5110_reply "$W5110_A" -d after=waiting
expect "3.55 A2: a sent reply with Waiting marks it today, keeps it open (read) and gives it to the sender" "$(w5110_state "$W5110_A")" "1|$W5110_ADMIN|today"
check "3.55 A2: the detail shows the chip, Customer answered, the Details row, and preselects Waiting in the reply form" 200 "/admin.php?module=enquiries&action=detail&id=$W5110_A" 'data-record-waiting'
expect "3.55 A2: … the badge text, the button, the row, Waiting checked, no Wait for the customer in More" \
  "$(grep -c '>čeká na zákazníka od dneška<' "$WORK/response")|$(grep -c 'data-record-answered' "$WORK/response")|$(grep -c 'data-details-waiting' "$WORK/response")|$(grep -c 'name="after" value="waiting" checked' "$WORK/response")|$(grep -c 'data-record-wait>' "$WORK/response")" "1|1|1|1|0"
check "3.55 A5: the Waiting for the customer tab lists it with its count and the badge" 200 "/admin.php?module=enquiries&status=waiting" "action=detail&amp;id=$W5110_A\""
W5110_COUNT=$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE stav < 2 AND waiting_since IS NOT NULL AND kategorie <> 'spam'")
expect "3.55 A5: the tab's count, the badge on the row" "$(grep -o 'data-tab-waiting>[^<]*' "$WORK/response" | grep -c "($W5110_COUNT)")|$(grep -c 'data-enquiry-waiting>čeká na zákazníka od dneška' "$WORK/response")" "1|1"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/w5110-todo" "$B/admin.php?module=enquiries&status=otevrene"
expect "3.55 A5 (owner decision 1): To do no longer lists it" "$(grep -c "action=detail&amp;id=$W5110_A\"" "$WORK/w5110-todo")" "0"
w5110_work > /dev/null
expect "3.55 A5: My work shows the badge on the enquiry assigned to the person" "$(sed -n "/data-enquiry=\"$W5110_A\"/,/<\/tr>/p" "$WORK/w5110-work" | grep -c 'data-work-waiting')" "1"

# a second mark keeps the date; a new reply with Waiting restarts it
sq "UPDATE ka_poptavky SET waiting_since = '$(site_time '-3 days')' WHERE idp = $W5110_A" > /dev/null
w5110_post waiting -d idp=$W5110_A -d waiting=1
expect "3.55 A1: marking an enquiry that already waits keeps the first date (the badge counts 3 days)" \
  "$(w5110_state "$W5110_A")|$(curl -s -b "$JAR" "$B/admin.php?module=enquiries&action=detail&id=$W5110_A" | grep -c '>čeká na zákazníka · dní: 3<')" "1|$W5110_ADMIN|$(site_date '-3 days')|1"
w5110_reply "$W5110_A" -d after=waiting
expect "3.55 A2: a new reply with Waiting counts from that message" "$(w5110_state "$W5110_A")" "1|$W5110_ADMIN|today"
# Customer answered
w5110_post waiting -d idp=$W5110_A -d waiting=0
curl -s -b "$JAR" -c "$JAR" -o "$WORK/w5110-todo" "$B/admin.php?module=enquiries&status=otevrene"
expect "3.55 A2: Customer answered – the enquiry stays open, back in To do, logged" \
  "$(w5110_state "$W5110_A")|$(grep -q "action=detail&amp;id=$W5110_A\"" "$WORK/w5110-todo" && echo 1 || echo 0)|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'enquiries' AND akce = 'customer answered' AND popis = '#$W5110_A'")" "1|$W5110_ADMIN|no|1|1"

# every resolve path clears; reopening does not bring it back
w5110_post waiting -d idp=$W5110_A -d waiting=1
W5110_SET=$(w5110_state "$W5110_A")
w5110_post status -d idp=$W5110_A -d stav=2
W5110_RESOLVED=$(w5110_state "$W5110_A")
w5110_post status -d idp=$W5110_A -d stav=1
expect "3.55 A3: Wait for the customer by hand (logged, as the repeated mark before) → Mark as resolved clears → Reopen does not bring it back" \
  "$W5110_SET|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE modul = 'enquiries' AND akce = 'waiting' AND popis = '#$W5110_A'")|$W5110_RESOLVED|$(w5110_state "$W5110_A")" \
  "1|$W5110_ADMIN|today|2|2|$W5110_ADMIN|no|1|$W5110_ADMIN|no"
w5110_post waiting -d idp=$W5110_A -d waiting=1
w5110_post bulk -d "oznacene[]=$W5110_A" -d provest=vyridit
expect "3.55 A3: the bulk Mark as resolved clears" "$(w5110_state "$W5110_A")" "2|$W5110_ADMIN|no"
w5110_post waiting -d idp=$W5110_A -d waiting=1
expect "3.55 A1: a resolved enquiry cannot be marked (refused, nothing changes)" "$(w5110_state "$W5110_A")|$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE idp = $W5110_A AND waiting_since IS NOT NULL")" "2|$W5110_ADMIN|no|0"
w5110_post status -d idp=$W5110_A -d stav=1
w5110_post waiting -d idp=$W5110_A -d waiting=1
w5110_reply "$W5110_A" -d after=resolved
expect "3.55 A2: a resolving reply clears" "$(w5110_state "$W5110_A")" "2|$W5110_ADMIN|no"
# a resolved row never shows the mark even when a writer forgot to clear it (the readers ask for OPEN)
sq "UPDATE ka_poptavky SET waiting_since = '$(site_time)' WHERE idp = $W5110_A" > /dev/null
check "3.55 A1: a resolved row with a stale date shows no chip" 200 "/admin.php?module=enquiries&action=detail&id=$W5110_A" 'data-record-state'
expect "3.55 A1: … and is not in the Waiting tab" "$(grep -c 'data-record-waiting' "$WORK/response")|$(curl -s -b "$JAR" "$B/admin.php?module=enquiries&status=waiting" | grep -c "action=detail&amp;id=$W5110_A\"")" "0|0"
sq "UPDATE ka_poptavky SET waiting_since = NULL WHERE idp = $W5110_A" > /dev/null

# a reply that waits in the mail queue never marks; keep_open=1 alone keeps it open without waiting
W5110_Q=$(w5110_new odmitnout5110@example.cz 1 "$W5110_ADMIN")
w5110_reply "$W5110_Q" -d after=waiting
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries&action=detail&id=$W5110_Q"
expect "3.55 A2: a queued reply with Waiting does not mark, and the flash says so" \
  "$(w5110_state "$W5110_Q")|$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(replies, '\$[0].status')) FROM ka_poptavky WHERE idp = $W5110_Q")|$(grep -c 'Zatím neoznačeno jako čekající' "$WORK/response")" "1|$W5110_ADMIN|no|queued|1"
W5110_K=$(w5110_new keep5110@example.cz 1 "$W5110_ADMIN")
w5110_post waiting -d idp=$W5110_K -d waiting=1
w5110_reply "$W5110_K" -d keep_open=1
expect "3.55 A2: keep_open=1 without after (a form from before 3.55) keeps it open and – as every reply without Waiting – not waiting" "$(w5110_state "$W5110_K")" "1|$W5110_ADMIN|no"

# counts: marking an enquiry someone handles moves no count; an unassigned new one changes only by the assignment
W5110_OWNED=$(w5110_new owned5110@example.cz 1 "$W5110_ADMIN")
W5110_C0=$(w5110_counts); W5110_W0=$(w5110_work)
w5110_post waiting -d idp=$W5110_OWNED -d waiting=1
expect "3.55 A (counts): marking an assigned enquiry – the menu badge, Assigned to me, the open ones and My work stay the same" "$(w5110_counts)|$(w5110_work)|$(w5110_state "$W5110_OWNED")" "$W5110_C0|$W5110_W0|1|$W5110_ADMIN|today"
W5110_FREE=$(w5110_new free5110@example.cz 0)
W5110_C1=$(w5110_counts)
w5110_post waiting -d idp=$W5110_FREE -d waiting=1
W5110_EXPECT=$(echo "$W5110_C1" | awk -F'|' '{ printf "%d|%d|%d", $1 - 1, $2 + 1, $3 }')
expect "3.55 A (counts): marking a new enquiry nobody handles – read and taken by the person (badge −1, Assigned to me +1), still open" "$(w5110_counts)|$(w5110_state "$W5110_FREE")" "$W5110_EXPECT|1|$W5110_ADMIN|today"

# without SMTP the reply form is not shown – Wait for the customer in More, the Details row says the mailbox sentence
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'mail'), ('smtp_host', '')" > /dev/null
W5110_M=$(w5110_new mailto5110@example.cz 1 "$W5110_ADMIN")
check "3.55 A2: without SMTP the detail offers Wait for the customer in More" 200 "/admin.php?module=enquiries&action=detail&id=$W5110_M" 'data-record-wait>'
w5110_post waiting -d idp=$W5110_M -d waiting=1
check "3.55 A2: … marked, the Details row carries the mailbox sentence" 200 "/admin.php?module=enquiries&action=detail&id=$W5110_M" 'data-details-waiting'
expect "3.55 A2: … the state and the sentence" "$(w5110_state "$W5110_M")|$(sed -n '/data-details-waiting/p' "$WORK/response" | grep -c 'Kaleta vaši poštovní schránku nečte')" "1|$W5110_ADMIN|today|1"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES $MAIL_SINK_VALUES" > /dev/null

# anonymise and Mark as spam clear
w5110_post anonymise -d idp=$W5110_M
W5110_S=$(w5110_new spam5110@example.cz 1 "$W5110_ADMIN")
w5110_post waiting -d idp=$W5110_S -d waiting=1
w5110_post triage -d id=$W5110_S -d kategorie=spam -d prirazeno=$W5110_ADMIN
expect "3.55 A3: anonymising and sorting as spam end the waiting" "$(w5110_state "$W5110_M")|$(sq "SELECT CONCAT(kategorie, '|', IF(waiting_since IS NULL, 'no', 'yes')) FROM ka_poptavky WHERE idp = $W5110_S")" "1|$W5110_ADMIN|no|spam|no"
sq "DELETE FROM ka_poptavky WHERE email LIKE '%5110@example.cz' OR idp IN ($W5110_M, $W5110_S)" > /dev/null
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', '$W5110_FROM')" > /dev/null
