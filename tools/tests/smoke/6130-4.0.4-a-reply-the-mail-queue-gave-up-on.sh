echo "== 4.0.4: a reply or a quote the mail queue gave up on – its sender is told once and the enquiry is open again"
background_jobs hold; background_jobs settle
G6130_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +poptavky +quotes
G6130_MAIL=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_posta"); G6130_ENQ=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_poptavky"); G6130_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events")
G6130_NOTE=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_notifications"); G6130_QUOTE=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_quotes"); G6130_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
G6130_COMMENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_comments"); G6130_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
sq "DROP TABLE IF EXISTS ka_g6130_set, ka_g6130_user; CREATE TABLE ka_g6130_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('mail_from', 'reply_failed_event'); CREATE TABLE ka_g6130_user AS SELECT idu, email, notify_email FROM ka_uzivatele WHERE idu = $G6130_ADMIN;
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz'); DELETE FROM ka_nastaveni WHERE promenna = 'reply_failed_event';
  UPDATE ka_uzivatele SET email = 'sender-g6130@example.com', notify_email = 'instant' WHERE idu = $G6130_ADMIN;
  INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, blokovat) VALUES ('g6130-owner', '-', 'Owner G6130', 'owner-g6130@example.com', 1, 0), ('g6130-none', '-', 'None G6130', 'none-g6130@example.com', 0, 0)" > /dev/null
G6130_OWNER=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'g6130-owner'"); G6130_NONE=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'g6130-none'")
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($G6130_OWNER, 'enquiries')" > /dev/null

# g6130_back <enquiry>: its last reply was an hour ago, so what a person does next is later. g6130_last <mail>: the next attempt
# is the last one. g6130_bells <target>: the users who were told
g6130_enquiry() { sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav) VALUES ('$(site_time)', 'Contact G6130', 'stranka:1', '/kontakt', '$1', '[[\"Message\",\"Secret words G6130\"]]', 0); SELECT LAST_INSERT_ID();"; }
g6130_reply() { c10_reply "$1" --data-urlencode "subject=Re: G6130" --data-urlencode "text=Answer G6130." "${@:2}"; }
g6130_back() { sq "UPDATE ka_poptavky SET replies = JSON_SET(replies, CONCAT('\$[', JSON_LENGTH(replies) - 1, '].at'), '$(site_time '-1 hour')') WHERE idp = $1;
  UPDATE ka_protokol SET cas = '$(site_time '-1 hour')' WHERE idp > $G6130_LOG AND popis LIKE '#$1%'" > /dev/null; }
g6130_mail_of() { sq "SELECT JSON_EXTRACT(replies, CONCAT('\$[', JSON_LENGTH(replies) - 1, '].mail')) FROM ka_poptavky WHERE idp = $1"; }
g6130_last() { sq "UPDATE ka_posta SET pokusu = 4, dalsi_pokus = '$(site_time '-1 minute')' WHERE idp = $1" > /dev/null; }
g6130_bells() { sq "SELECT IFNULL(GROUP_CONCAT(user_id ORDER BY id), 'nobody') FROM ka_notifications WHERE id > $G6130_NOTE AND kind = 'reply_failed' AND target = '$1'"; }
g6130_waits() { app_db_php 'echo (int) $db->value("SELECT COUNT(*) FROM {poptavky} WHERE idp = ? AND " . Kaleta\Admin\Modules\Enquiries::unansweredCondition(), [(int) $a[0]]);' "$1"; } # 4.3.3: in Waiting for your answer
g6130_state() { sq "SELECT stav FROM ka_poptavky WHERE idp = $1"; }

# a failure from before the update: older than two days, its reply the last thing on a resolved enquiry – history
G6130_OLD=$(g6130_enquiry odmitnout-old-g6130@example.com); g6130_reply "$G6130_OLD"; G6130_M=$(g6130_mail_of "$G6130_OLD")
sq "UPDATE ka_posta SET telo = NULL, dalsi_pokus = NULL, pokusu = 5, vytvoreno = '$(site_time '-4 days')' WHERE idp = $G6130_M; UPDATE ka_events SET created_at = '$(site_time '-4 days')' WHERE id > $G6130_EVENT AND type = 'enquiry.replied';
  INSERT INTO ka_events (created_at, type, severity, message, data) VALUES ('$(site_time '-3 days')', 'mail.failed', 'error', 'old', '{\"mail\":$G6130_M}')" > /dev/null
run_job mail > /dev/null
expect "4.0.4: a message given up on three days before the first run rings for nobody and changes nothing" "$(g6130_bells "enquiry:$G6130_OLD")|$(g6130_state "$G6130_OLD")" "nobody|2"

# the whole way: the administrator's reply is refused, waits, and the last attempt fails
G6130_A=$(g6130_enquiry odmitnout-a-g6130@example.com); g6130_reply "$G6130_A"; run_job mail > /dev/null
expect "4.0.4: while the reply waits in the queue nobody is told and the enquiry stays resolved" "$(g6130_bells "enquiry:$G6130_A")|$(g6130_state "$G6130_A")" "nobody|2"
g6130_back "$G6130_A"; g6130_last "$(g6130_mail_of "$G6130_A")"; run_job mail > /dev/null
expect "4.0.4: given up on – its sender gets one notification, the enquiry is in progress again and the change log says Kaleta did it" \
  "$(g6130_bells "enquiry:$G6130_A")|$(g6130_state "$G6130_A")|$(sq "SELECT CONCAT_WS('|', COUNT(*), MAX(jmeno), MAX(popis)) FROM ka_protokol WHERE idp > $G6130_LOG AND akce = 'reopened' AND popis LIKE '#$G6130_A %'")" \
  "$G6130_ADMIN|1|1|Kaleta|#$G6130_A (the reply could not be delivered)"
expect "4.3.3: … and it waits for our answer again" "$(g6130_waits "$G6130_A")" "1"
sq "UPDATE ka_poptavky SET stav = 2 WHERE idp = $G6130_A" > /dev/null; run_job mail > /dev/null
expect "4.0.4: the next run neither rings nor reopens it again" "$(g6130_bells "enquiry:$G6130_A")|$(g6130_state "$G6130_A")" "$G6130_ADMIN|2"
# 4.0.8: the texts no longer say "customer" (an applicant gets them too) – read from the Czech administration dictionary, whatever it says
G6130_SAYS=$(app_db_php 'echo Kaleta\Core\Language::runWith("cs", fn (): string => t("An e-mail could not be delivered") . "|" . t("E-mail not delivered: %s", ""), "admin-");')
check "4.0.4: the notification on its screen" 200 "/admin.php?action=inbox" "${G6130_SAYS%%|*}"
G6130_EML=$(grep -l '^X-Rcpt-To: sender-g6130@example.com' "$MAIL_SINK_DIR"/*.eml 2>/dev/null | sort | tail -1 || true); if [ -n "$G6130_EML" ]; then eml "$G6130_EML" > "$WORK/g6130.txt"; else : > "$WORK/g6130.txt"; fi
expect "4.0.4: its e-mail names the enquiry by its number – never the customer's address, the message or the reply" \
  "$(grep -c "${G6130_SAYS#*|}Poptávka č. $G6130_A · Contact G6130" "$WORK/g6130.txt")|$(grep -c 'odmitnout-a\|Secret words\|Answer G6130' "$WORK/g6130.txt")" "1|0"

# the notification's own e-mail fails for good: an event, no further notification
sq "UPDATE ka_uzivatele SET email = 'odmitnout-bell-g6130@example.com' WHERE idu = $G6130_ADMIN" > /dev/null
G6130_B=$(g6130_enquiry odmitnout-b-g6130@example.com); g6130_reply "$G6130_B"; g6130_back "$G6130_B"; g6130_last "$(g6130_mail_of "$G6130_B")"; run_job mail > /dev/null
G6130_M=$(sq "SELECT MAX(idp) FROM ka_posta WHERE komu = 'odmitnout-bell-g6130@example.com'"); g6130_last "${G6130_M:-0}"; run_job mail > /dev/null; run_job mail > /dev/null
expect "4.0.4: a notification whose own e-mail is given up on rings no second time" \
  "$(sq "SELECT COUNT(*) FROM ka_events WHERE id > $G6130_EVENT AND type = 'mail.failed' AND data = '{\"mail\":${G6130_M:-0}}'")|$(g6130_bells "enquiry:$G6130_B")|$(sq "SELECT COUNT(*) FROM ka_notifications WHERE id > $G6130_NOTE")" "1|$G6130_ADMIN|2"
sq "UPDATE ka_uzivatele SET notify_email = 'off', email = 'sender-g6130@example.com' WHERE idu = $G6130_ADMIN" > /dev/null

# g6130_case <label> <expected "who|status"> <SQL with ENQ and MAIL>: the administrator's reply is given up on, the SQL changes
# something before the background job runs
g6130_given_up() { # <mail>: what the queue writes when the last attempt failed, so a case can change the rest first
  sq "UPDATE ka_posta SET telo = NULL, dalsi_pokus = NULL, pokusu = 5, chyba = '550 refused' WHERE idp = $1; INSERT INTO ka_events (created_at, type, severity, message, data) VALUES ('$(site_time)', 'mail.failed', 'error', 'G6130', '{\"mail\":$1}')" > /dev/null; }
g6130_case() {
  local enq mail sql; enq=$(g6130_enquiry odmitnout-c-g6130@example.com); g6130_reply "$enq"; g6130_back "$enq"; mail=$(g6130_mail_of "$enq"); g6130_given_up "$mail"
  sql="${3//ENQ/$enq}"; sq "${sql//MAIL/$mail}" > /dev/null; run_job mail > /dev/null
  expect "4.0.4: $1" "$(g6130_bells "enquiry:$enq")|$(sq "SELECT IFNULL((SELECT stav FROM ka_poptavky WHERE idp = $enq), 'gone')")" "$2"
}
G6130_STOPPED=$(app_db_notz_php 'echo Kaleta\Core\RestoreLedger::STOPPED;'); G6130_LEFT=$(app_db_notz_php 'echo Kaleta\Core\Mail::LEFT_OUT_OF_BACKUP;')
g6130_case "the plain case of the list below" "$G6130_ADMIN|1" "SELECT 1"
g6130_case "a message a restore stopped rings for nobody" "nobody|2" "UPDATE ka_posta SET chyba = '$G6130_STOPPED' WHERE idp = MAIL"
g6130_case "a message left out of the backup neither" "nobody|2" "UPDATE ka_posta SET chyba = '$G6130_LEFT' WHERE idp = MAIL"
g6130_case "a failure from before a restore neither" "nobody|2" "INSERT INTO ka_events (created_at, type, severity, message, data) VALUES ('$(site_time)', 'backup.restored', 'warning', 'G6130', '{}')"
g6130_case "an erased person (the message is gone) neither" "nobody|2" "DELETE FROM ka_posta WHERE idp = MAIL"
g6130_case "an anonymised enquiry neither" "nobody|2" "UPDATE ka_poptavky SET anonymizovano = datum WHERE idp = ENQ"
g6130_case "an enquiry sorted as spam neither" "nobody|2" "UPDATE ka_poptavky SET kategorie = 'spam' WHERE idp = ENQ"
g6130_case "a deleted enquiry neither" "nobody|gone" "DELETE FROM ka_poptavky WHERE idp = ENQ"
g6130_case "a note written after the reply – the sender is told, the status stays" "$G6130_ADMIN|2" "INSERT INTO ka_comments (target, text, created_at) VALUES ('enquiry:ENQ', 'Called them', '$(site_time)')"
g6130_case "a later reply – the status stays" "$G6130_ADMIN|2" "UPDATE ka_poptavky SET replies = JSON_ARRAY_APPEND(replies, '\$', JSON_OBJECT('at', '$(site_time)', 'mail', 0, 'status', 'sent')) WHERE idp = ENQ"
g6130_case "Claude changed the enquiry after the reply – the status stays" "$G6130_ADMIN|2" "INSERT INTO ka_protokol (cas, modul, akce, popis) VALUES ('$(site_time)', 'claude', 'update_enquiry', 'ENQ')"
g6130_case "an enquiry that was open anyway keeps its status" "$G6130_ADMIN|0" "UPDATE ka_poptavky SET stav = 0 WHERE idp = ENQ"
g6130_case "a sender without access to Enquiries – the responsible person is told" "$G6130_OWNER|1" "UPDATE ka_poptavky SET prirazeno = $G6130_OWNER, replies = JSON_SET(replies, '\$[0].by_id', $G6130_NONE) WHERE idp = ENQ"
g6130_case "a sender whose account is gone – likewise" "$G6130_OWNER|1" "UPDATE ka_poptavky SET prirazeno = $G6130_OWNER, replies = JSON_SET(replies, '\$[0].by_id', 99999999) WHERE idp = ENQ"
sq "UPDATE ka_uzivatele SET blokovat = 1 WHERE idu = $G6130_OWNER" > /dev/null
g6130_case "a blocked sender and a responsible person without access – nobody, the enquiry is open again all the same" "nobody|1" "UPDATE ka_poptavky SET prirazeno = $G6130_NONE, replies = JSON_SET(replies, '\$[0].by_id', $G6130_OWNER) WHERE idp = ENQ"
sq "UPDATE ka_uzivatele SET blokovat = 0 WHERE idu = $G6130_OWNER" > /dev/null

# a person resolved it by hand on the screen after the reply: the status is theirs
G6130_D=$(g6130_enquiry odmitnout-d-g6130@example.com); g6130_reply "$G6130_D" -d keep_open=1; g6130_back "$G6130_D"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries&action=detail&id=$G6130_D"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=status" -d "_csrf=$(csrf)" -d "idp=$G6130_D" -d stav=2
G6130_BEFORE=$(g6130_state "$G6130_D"); g6130_given_up "$(g6130_mail_of "$G6130_D")"; run_job mail > /dev/null
expect "4.0.4: an enquiry a person resolved after the reply stays resolved, its sender is told" "$G6130_BEFORE|$(g6130_bells "enquiry:$G6130_D")|$(g6130_state "$G6130_D")" "2|$G6130_ADMIN|2"
G6130_F=$(g6130_enquiry odmitnout-f-g6130@example.com); g6130_reply "$G6130_F" -d keep_open=1; g6130_back "$G6130_F"
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=bulk" -d "_csrf=$(csrf)" -d "oznacene[]=$G6130_F" -d provest=vyrizeno
G6130_BEFORE=$(g6130_state "$G6130_F"); g6130_given_up "$(g6130_mail_of "$G6130_F")"; run_job mail > /dev/null
expect "4.0.4: … and so does one resolved from the list" "$G6130_BEFORE|$(g6130_bells "enquiry:$G6130_F")|$(g6130_state "$G6130_F")" "2|$G6130_ADMIN|2"
G6130_I=$(g6130_enquiry odmitnout-i-g6130@example.com); g6130_reply "$G6130_I" -d after=open; g6130_back "$G6130_I"
G6130_BEFORE=$(g6130_waits "$G6130_I"); g6130_given_up "$(g6130_mail_of "$G6130_I")"; run_job mail > /dev/null
expect "4.3.3: a reply left Still open – answered while it is in the queue, waiting for us once it was given up on" "$G6130_BEFORE|$(g6130_state "$G6130_I")|$(g6130_waits "$G6130_I")" "0|1|1"
# "resolve" and "delete the selected ones" on other enquiries say nothing of this one
G6130_H=$(g6130_enquiry odmitnout-h-g6130@example.com); g6130_reply "$G6130_H"; g6130_back "$G6130_H"; G6130_X=$(g6130_enquiry x-g6130@example.com); G6130_Y=$(g6130_enquiry y-g6130@example.com)
for n in "$G6130_X vyrizeno" "$G6130_Y smazat"; do
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=enquiries"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=enquiries&action=bulk" -d "_csrf=$(csrf)" -d "oznacene[]=${n% *}" -d "provest=${n#* }"
done
g6130_given_up "$(g6130_mail_of "$G6130_H")"; run_job mail > /dev/null
expect "4.0.4: other enquiries resolved and deleted from the list – this one is open again; the change log names each of them" \
  "$(g6130_state "$G6130_X")|$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE idp = $G6130_Y")|$(sq "SELECT GROUP_CONCAT(akce, ' ', popis ORDER BY idp) FROM ka_protokol WHERE idp > $G6130_LOG AND modul = 'enquiries' AND akce IN ('bulk', 'delete') AND popis <> '#$G6130_F'")|$(g6130_bells "enquiry:$G6130_H")|$(g6130_state "$G6130_H")" \
  "2|0|bulk #$G6130_X,delete #$G6130_Y|$G6130_ADMIN|1"

# Claude's reply belongs to the user of the connection
G6130_TOKEN=$(api_token 6 "$G6130_OWNER" g6130 all); G6130_E=$(g6130_enquiry odmitnout-e-g6130@example.com)
mcp_call "$G6130_TOKEN" reply_to_enquiry "{\"id\":$G6130_E,\"text\":\"Hello from Claude\",\"confirm\":true}" > "$WORK/response"
g6130_back "$G6130_E"; g6130_given_up "$(g6130_mail_of "$G6130_E")"; run_job mail > /dev/null
expect "4.0.4: a reply sent by Claude – the user of the connection is told, the enquiry is open again" \
  "$(sq "SELECT JSON_UNQUOTE(JSON_EXTRACT(replies, '\$[1].via')) FROM ka_poptavky WHERE idp = $G6130_E")|$(g6130_bells "enquiry:$G6130_E")|$(g6130_state "$G6130_E")" "mcp|$G6130_OWNER|1"

# six runs at the same moment: each of the four messages rings once
G6130_SET=""; for n in 1 2 3 4; do e=$(g6130_enquiry odmitnout-p-g6130@example.com); g6130_reply "$e"; g6130_back "$e"; G6130_SET="$G6130_SET $e"; done
for e in $G6130_SET; do g6130_given_up "$(g6130_mail_of "$e")"; done
G6130_PIDS=(); G6130_AT=$(($(date +%s) + 2)); for n in 1 2 3 4 5 6; do (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $app->db()->value("SELECT 1"); time_sleep_until((int) $argv[1]); Kaleta\Core\ReplyGivenUp::settle($app);' -- "$G6130_AT") > "$WORK/g6130-run$n" 2>&1 & G6130_PIDS+=($!); done
await_pids "${G6130_PIDS[@]}" || true
expect "4.0.4: six runs at the same moment ring once for each message" "$(for e in $G6130_SET; do printf '%s %s,' "$(g6130_bells "enquiry:$e")" "$(g6130_state "$e")"; done)$(cat "$WORK"/g6130-run* | head -c 200)" "$(for n in 1 2 3 4; do printf '%s 1,' "$G6130_ADMIN"; done)"

# a run that dies in the middle leaves nothing half done and the next one finishes it
G6130_E=$(g6130_enquiry odmitnout-g-g6130@example.com); g6130_reply "$G6130_E"; g6130_back "$G6130_E"; g6130_given_up "$(g6130_mail_of "$G6130_E")"
sq "CREATE TRIGGER ka_g6130_stop BEFORE INSERT ON ka_notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'G6130 stop'" > /dev/null
run_job mail > /dev/null 2>&1 || true; G6130_BEFORE=$(g6130_state "$G6130_E"); sq "DROP TRIGGER ka_g6130_stop" > /dev/null; run_job mail > /dev/null
expect "4.0.4: a run that fails in the middle changes nothing and the next one finishes it" "$G6130_BEFORE|$(g6130_bells "enquiry:$G6130_E")|$(g6130_state "$G6130_E")" "2|$G6130_ADMIN|1"
[ ! -f "$WORK/web/storage/log/chyby.log" ] || { sed -i.bak '/G6130 stop/d' "$WORK/web/storage/log/chyby.log"; rm -f "$WORK/web/storage/log/chyby.log.bak"; }

# the queue loses its connection just when it gives up: the message is not lost without its event, the next run finishes it
G6130_E=$(g6130_enquiry odmitnout-k-g6130@example.com); g6130_reply "$G6130_E"; g6130_back "$G6130_E"; G6130_M=$(g6130_mail_of "$G6130_E"); g6130_last "$G6130_M"
sq "CREATE TRIGGER ka_g6130_kill BEFORE INSERT ON ka_events FOR EACH ROW KILL CONNECTION_ID()" > /dev/null
app_db_php 'try { Kaleta\Core\Mail::processQueue($app->settings()); } catch (Throwable) { }' > /dev/null 2>&1 || true
sq "DROP TRIGGER ka_g6130_kill" > /dev/null; G6130_BEFORE=$(sq "SELECT CONCAT(pokusu, ' ', telo IS NOT NULL) FROM ka_posta WHERE idp = $G6130_M"); run_job mail > /dev/null; run_job mail > /dev/null
expect "4.0.4: a process that dies while giving up leaves the message in the queue – the next run gives up with one event and rings once" \
  "$G6130_BEFORE|$(sq "SELECT COUNT(*) FROM ka_events WHERE id > $G6130_EVENT AND type = 'mail.failed' AND data = '{\"mail\":$G6130_M}'")|$(g6130_bells "enquiry:$G6130_E")|$(g6130_state "$G6130_E")" "5 1|1|$G6130_ADMIN|1"

# quotes: the same notification, the status stays; a withdrawn one tells nobody
g6130_quote() { local id; id=$(app_db_php 'echo Kaleta\Core\Quotes::save($app, null, ["customer" => ["name" => "Customer G6130", "email" => "odmitnout-q-g6130@example.com"], "enquiry_id" => (int) ($a[1] ?? 0), "title" => "Quote G6130", "lines" => [["name" => "Work", "quantity" => "1", "unit" => "h", "unit_price" => "100", "vat_rate" => "21"]], "valid_days" => 21], (int) $a[0])["id"];' "$G6130_ADMIN" "${1:-0}")
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=send&id=$id"; curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=quotes&action=send" -d "_csrf=$(csrf)" -d "id=$id" --data-urlencode "subject=Quote {number}" --data-urlencode "message=Hello" -d other_address=1
  echo "$id"; }
G6130_Q1=$(g6130_quote); G6130_Q2=$(g6130_quote)
G6130_M1=$(sq "SELECT IFNULL(sent_mail, 0) FROM ka_quotes WHERE id = $G6130_Q1"); G6130_M2=$(sq "SELECT IFNULL(sent_mail, 0) FROM ka_quotes WHERE id = $G6130_Q2")
g6130_last "$G6130_M1"; g6130_given_up "$G6130_M2"; sq "UPDATE ka_quotes SET token_hash = NULL WHERE id = $G6130_Q2" > /dev/null; run_job mail > /dev/null; run_job mail > /dev/null
expect "4.0.4: a quote the queue gave up on tells its sender once and stays sent; a withdrawn one tells nobody" \
  "$([ "$G6130_M1" -gt 0 ] && echo queued)|$(g6130_bells "quote:$G6130_Q1")|$(g6130_bells "quote:$G6130_Q2")|$(sq "SELECT GROUP_CONCAT(status) FROM ka_quotes WHERE id IN ($G6130_Q1, $G6130_Q2)")" "queued|$G6130_ADMIN|nobody|sent,sent"

G6130_J=$(g6130_enquiry odmitnout-q-g6130@example.com); sq "UPDATE ka_poptavky SET stav = 1 WHERE idp = $G6130_J" > /dev/null; G6130_Q1=$(g6130_quote "$G6130_J"); G6130_BEFORE=$(g6130_waits "$G6130_J")
sq "UPDATE ka_quotes SET sent_at = '$(site_time '-1 hour')' WHERE id = $G6130_Q1" > /dev/null; g6130_last "$(sq "SELECT IFNULL(sent_mail, 0) FROM ka_quotes WHERE id = $G6130_Q1")"; run_job mail > /dev/null; run_job mail > /dev/null
expect "4.3.3: a quote made from an enquiry answers it; given up on, the enquiry waits for us again" "$G6130_BEFORE|$(sq "SELECT enquiry_id FROM ka_quotes WHERE id = $G6130_Q1")|$(g6130_waits "$G6130_J")" "0|$G6130_J|1"

sq "DELETE FROM ka_notifications WHERE id > $G6130_NOTE; DELETE FROM ka_quote_lines WHERE quote_id > $G6130_QUOTE; DELETE FROM ka_quotes WHERE id > $G6130_QUOTE; DELETE FROM ka_comments WHERE id > $G6130_COMMENT; DELETE FROM ka_poptavky WHERE idp > $G6130_ENQ;
  DELETE FROM ka_posta WHERE idp > $G6130_MAIL; DELETE FROM ka_events WHERE id > $G6130_EVENT; DELETE FROM ka_protokol WHERE idp > $G6130_LOG; DELETE FROM ka_api_tokeny WHERE nazev = 'g6130'; DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN ($G6130_OWNER, $G6130_NONE);
  DELETE FROM ka_uzivatele WHERE idu IN ($G6130_OWNER, $G6130_NONE); UPDATE ka_uzivatele u JOIN ka_g6130_user g ON g.idu = u.idu SET u.email = g.email, u.notify_email = g.notify_email;
  DELETE FROM ka_nastaveni WHERE promenna IN ('mail_from', 'reply_failed_event'); INSERT INTO ka_nastaveni SELECT * FROM ka_g6130_set; DROP TABLE ka_g6130_set, ka_g6130_user" > /dev/null
features --exact "$G6130_EXT"; rm -f "$WORK"/g6130*; background_jobs resume
