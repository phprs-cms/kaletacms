echo "== 4.0.8 interviews: the e-mail with a calendar file goes once, waits, is withdrawn, and an undelivered one is told"
background_jobs hold; background_jobs settle
M6520_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +applications
M6520_MAIL=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_posta"); M6520_NOTE=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_notifications"); M6520_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
M6520_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events"); M6520_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
sq "DROP TABLE IF EXISTS ka_m6520_set, ka_m6520_user; CREATE TABLE ka_m6520_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('mail_from', 'mail_mode', 'company_name', 'mail_reply_to');
  CREATE TABLE ka_m6520_user AS SELECT idu, email, notify_email FROM ka_uzivatele WHERE idu = $M6520_ADMIN;
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz'), ('company_name', 'Northfield M6520'), ('mail_reply_to', 'jobs-m6520@example.com');
  UPDATE ka_uzivatele SET email = 'petra-m6520@example.com', notify_email = 'off' WHERE idu = $M6520_ADMIN" > /dev/null; smtp_up
M6520_START=$(site_time '+10 days' 'Y-m-d 10:00:00'); M6520_END=$(site_time '+10 days' 'Y-m-d 11:00:00')

# m6520_application <address> [status]: an application; m6520_interview <application> [start] [end]: its interview at Office
m6520_application() { sq "INSERT INTO ka_applications (received_at, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('$(site_time)', 'Welder M6520', 'Olivia Secretname', '$1', '[]', '${2:-new}', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()"; }
m6520_interview() { sq "INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, uid, created_at, updated_at) VALUES ($1, '${2:-$M6520_START}', '${3:-$M6520_END}', 'Office M6520', LEFT(SHA2(CONCAT('m6520', RAND()), 256), 32), '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()"; }
# m6520 <send|known|send_stale|settle|withdraw|compose> <interview>: as the administrator; prints the result or "refused: <message>"
m6520() { app_db_php 'use Kaleta\Core\InterviewMail; $app->auth()->signInAs($db->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $a[2]]));
  $i = Kaleta\Core\Interviews::find($db, (int) $a[1]);
  try { echo match ($a[0]) {
    "compose" => InterviewMail::compose($app, $i)["kind"],
    "send" => (fn (array $c): string => InterviewMail::send($app, $i["id"], $c["subject"], $c["text"], $i["sequence"], $i["told_count"])["status"])(InterviewMail::compose($app, $i)),
    "send_stale" => InterviewMail::send($app, $i["id"], "Interview", "Hello again", $i["sequence"], $i["told_count"] - 1)["status"],
    "known" => InterviewMail::markKnown($app, $i["id"], $i["sequence"], $i["told_count"]) ?? "no status",
    "settle" => InterviewMail::settle($app),
    "withdraw" => (function () use ($app, $i): string { InterviewMail::withdraw($app, [$i["id"]]); return "withdrawn"; })(),
  }; } catch (DomainException $e) { echo "refused: ", $e->getMessage(); }' "$1" "$2" "$M6520_ADMIN"; }
m6520_state() { sq "SELECT CONCAT_WS('|', IFNULL(i.told_state, '-'), IFNULL(i.known_sequence, '-'), i.told_count, a.status) FROM ka_interviews i JOIN ka_applications a ON a.id = i.application_id WHERE i.id = $1"; }
m6520_last() { grep -l "^X-Rcpt-To: $1" "$MAIL_SINK_DIR"/*.eml 2>/dev/null | sort | tail -1; }
# m6520_parts <eml>: the content types of the message, boundaries left out; m6520_ics <eml>: the calendar part, unfolded
m6520_parts() { grep -i '^Content-Type:' "$1" | sed 's/; boundary="[^"]*"//' | tr -d '\r' | paste -sd '#' -; }
m6520_ics() { php -r '$m = (string) file_get_contents($argv[1]); preg_match("/Content-Type: text\/calendar[^\r]*\r\nContent-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+\/=\r\n]+)/", $m, $p);
  echo str_replace("\r\n ", "", base64_decode(preg_replace("/\s+/", "", $p[1] ?? "")));' -- "$1"; }
m6520_line() { m6520_ics "$1" | tr -d '\r' | grep -E "^($2)" | paste -sd '#' -; }
m6520_queue_due() { sq "UPDATE ka_posta SET dalsi_pokus = '$(site_time '-1 minute')' WHERE idp > $M6520_MAIL AND odeslano IS NULL AND telo IS NOT NULL" > /dev/null; app_db_php 'Kaleta\Core\Mail::processQueue($app->settings());' > /dev/null; }
m6520_bells() { sq "SELECT COUNT(*) FROM ka_notifications WHERE id > $M6520_NOTE AND kind = 'reply_failed' AND target = 'application:$1'"; }

# the invitation: one e-mail, the calendar part with its method, the status, a second click sends nothing
M6520_A=$(m6520_application olivia-m6520@example.com); M6520_I=$(m6520_interview "$M6520_A")
expect "4.0.8 e-mail: an invitation goes, the application is invited, the applicant knows version 0" "$(m6520 compose "$M6520_I")|$(m6520 send "$M6520_I")|$(m6520_state "$M6520_I")|$(sink_mails olivia-m6520@example.com)" "invitation|sent|sent|0|1|invited|1"
M6520_EML=$(m6520_last olivia-m6520@example.com)
expect "4.0.8 e-mail: the calendar is the last alternative of the text with its method, and the same file is attached once as application/ics" "$(m6520_parts "$M6520_EML")" \
  'Content-Type: multipart/mixed#Content-Type: multipart/alternative#Content-Type: text/plain; charset=utf-8#Content-Type: text/html; charset=utf-8#Content-Type: text/calendar; charset=utf-8; method=REQUEST#Content-Type: application/ics; name="interview.ics"'
expect "4.0.8 e-mail: the file invites the applicant from the site's reply address (never a person's own), version 0, never a colleague" \
  "$(m6520_line "$M6520_EML" 'METHOD|SEQUENCE|ORGANIZER|ATTENDEE|LOCATION')|$(m6520_ics "$M6520_EML" | grep -c 'Secretname\|admin')" \
  "METHOD:REQUEST#SEQUENCE:0#LOCATION:Office M6520#ORGANIZER:mailto:jobs-m6520@example.com#ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:olivia-m6520@example.com|0"
expect "4.0.8 e-mail: the mail log names the application and the site, never the applicant" "$(sq "SELECT predmet FROM ka_posta WHERE idp > $M6520_MAIL AND komu = 'olivia-m6520@example.com'")" \
  "Interview e-mail for application #$M6520_A: $(app_db_php 'echo $app->settings()->get("site_name");')"
expect "4.0.8 e-mail: a second click with the old numbers sends nothing" "$(m6520 send_stale "$M6520_I" | cut -c1-40)|$(m6520 send "$M6520_I" | cut -c1-30)|$(sink_mails olivia-m6520@example.com)" \
  "refused: This e-mail has already been se|refused: There is nothing to t|1"

# the change and the cancellation: the same UID, a higher SEQUENCE, the status stays
M6520_UID=$(m6520_line "$M6520_EML" 'UID')
sq "UPDATE ka_interviews SET sequence = 1, starts_at = '$(site_time '+11 days' 'Y-m-d 09:00:00')', ends_at = '$(site_time '+11 days' 'Y-m-d 10:00:00')' WHERE id = $M6520_I" > /dev/null
expect "4.0.8 e-mail: a change goes with the same UID and version 1, the status stays" "$(m6520 compose "$M6520_I")|$(m6520 send "$M6520_I")|$(m6520_state "$M6520_I")|$(m6520_line "$(m6520_last olivia-m6520@example.com)" 'METHOD|UID|SEQUENCE')" \
  "change|sent|sent|1|2|invited|METHOD:REQUEST#UID:${M6520_UID#UID:}#SEQUENCE:1"
sq "UPDATE ka_interviews SET sequence = 2, status = 'cancelled', cancelled_at = '$(site_time)' WHERE id = $M6520_I" > /dev/null
expect "4.0.8 e-mail: a cancellation goes with the same UID, version 2, method CANCEL in the part header" "$(m6520 send "$M6520_I")|$(m6520_line "$(m6520_last olivia-m6520@example.com)" 'METHOD|UID|SEQUENCE|STATUS')|$(grep -c 'method=CANCEL' "$(m6520_last olivia-m6520@example.com)")" \
  "sent|METHOD:CANCEL#UID:${M6520_UID#UID:}#SEQUENCE:2#STATUS:CANCELLED|1"

# the mail server is away: the e-mail waits, the retry has the same parts, the interview is told when it goes
M6520_B=$(m6520_application ben-m6520@example.com reviewed); M6520_J=$(m6520_interview "$M6520_B"); smtp_down
expect "4.0.8 queue: refused for now – it waits and nothing more can be sent meanwhile" "$(m6520 send "$M6520_J")|$(m6520_state "$M6520_J")|$(m6520 send "$M6520_J" | cut -c1-40)" "queued|queued|-|1|invited|refused: This e-mail has already been se"
smtp_up; m6520_queue_due
expect "4.0.8 queue: the retry has the same calendar part header and attachment as an e-mail sent at once" "$(m6520_parts "$(m6520_last ben-m6520@example.com)")" "$(m6520_parts "$M6520_EML")"
expect "4.0.8 queue: settled when it went – the applicant knows version 0" "$(m6520 settle "$M6520_J")|$(m6520_state "$M6520_J")|$(m6520_bells "$M6520_B")" "1|sent|0|1|invited|0"

# withdrawn while it waits (a move or a cancellation): nothing goes later, a new invitation can go
M6520_C=$(m6520_application cara-m6520@example.com); M6520_K=$(m6520_interview "$M6520_C"); smtp_down; m6520 send "$M6520_K" > /dev/null
expect "4.0.8 withdraw: the waiting e-mail leaves the queue and the interview has nothing told" "$(m6520 withdraw "$M6520_K")|$(m6520_state "$M6520_K")|$(sq "SELECT CONCAT(telo IS NULL, dalsi_pokus IS NULL) FROM ka_posta WHERE idp = (SELECT told_mail_id FROM ka_interviews WHERE id = $M6520_K)")" \
  "withdrawn|-|-|1|invited|11"
smtp_up; m6520_queue_due
expect "4.0.8 withdraw: nothing goes later; the invitation is offered and goes again" "$(sink_mails cara-m6520@example.com)|$(m6520 compose "$M6520_K")|$(m6520 send "$M6520_K")|$(sink_mails cara-m6520@example.com)|$(m6520_bells "$M6520_C")" "0|invitation|sent|1|0"

# an interview tomorrow and the mail server away for an hour: the sender is told once, the e-mail never goes late
M6520_D=$(m6520_application dan-m6520@example.com); M6520_L=$(m6520_interview "$M6520_D" "$(site_time '+20 hours')" "$(site_time '+21 hours')"); smtp_down; m6520 send "$M6520_L" > /dev/null
expect "4.0.8 settle: within the hour it keeps waiting" "$(m6520 settle "$M6520_L")|$(m6520_state "$M6520_L")|$(m6520_bells "$M6520_D")" "0|queued|-|1|invited|0"
sq "UPDATE ka_interviews SET told_at = '$(site_time '-61 minutes')' WHERE id = $M6520_L" > /dev/null
expect "4.0.8 settle: an hour later, with the interview within a day, it is taken back and the sender gets exactly one notification" "$(m6520 settle "$M6520_L")|$(m6520_state "$M6520_L")|$(m6520_bells "$M6520_D")|$(m6520 settle "$M6520_L")|$(m6520_bells "$M6520_D")" "1|failed|-|1|invited|1|0|1"
smtp_up; m6520_queue_due
expect "4.0.8 settle: … and nothing reaches the applicant later" "$(sink_mails dan-m6520@example.com)" "0"

# given up by the queue: one notification; stopped by a restore: none; the log row gone: none
m6520_given_up() { local app it; app=$(m6520_application "$1"); it=$(m6520_interview "$app"); smtp_down; m6520 send "$it" > /dev/null; smtp_up
  sq "UPDATE ka_posta SET telo = NULL, dalsi_pokus = NULL, pokusu = 5, chyba = '$2' WHERE idp = (SELECT told_mail_id FROM ka_interviews WHERE id = $it)" > /dev/null
  [ "$2" != gone ] || sq "DELETE FROM ka_posta WHERE idp = (SELECT told_mail_id FROM ka_interviews WHERE id = $it)" > /dev/null
  echo "$(m6520 settle "$it")|$(m6520 settle "$it")|$(sq "SELECT told_state FROM ka_interviews WHERE id = $it")|$(m6520_bells "$app")"; }
expect "4.0.8 settle: given up by the queue – failed and one notification, a second run tells nobody again" "$(m6520_given_up eva-m6520@example.com '550 refused')" "1|0|failed|1"
expect "4.0.8 settle: stopped by a restore – failed, nobody is told" "$(m6520_given_up fay-m6520@example.com "$(app_db_php 'echo Kaleta\Core\RestoreLedger::STOPPED;')")" "1|0|failed|0"
expect "4.0.8 settle: its log row erased – failed, nobody is told" "$(m6520_given_up gil-m6520@example.com gone)" "1|0|failed|0"
sq "DELETE FROM ka_posta WHERE komu = 'olivia-m6520@example.com'" > /dev/null
expect "4.0.8 settle: the log cleaned after an e-mail went – it stays told" "$(m6520 settle "$M6520_I")|$(sq "SELECT told_state FROM ka_interviews WHERE id = $M6520_I")" "0|sent"

# no SMTP or no address: sending is refused, "already knows" works and moves only an invitation
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', '')" > /dev/null
M6520_E=$(m6520_application hal-m6520@example.com); M6520_M=$(m6520_interview "$M6520_E")
expect "4.0.8 known: without SMTP the e-mail is refused, marking it as known invites the application" "$(m6520 send "$M6520_M" | cut -c1-40)|$(m6520 known "$M6520_M")|$(m6520_state "$M6520_M")|$(sink_mails hal-m6520@example.com)" \
  "refused: Replies are sent only through a|invited|known|0|1|invited|0"
smtp_up; M6520_F=$(m6520_application '' reviewed); M6520_N=$(m6520_interview "$M6520_F")
expect "4.0.8 known: without an address likewise" "$(m6520 send "$M6520_N" | cut -c1-48)|$(m6520 known "$M6520_N")|$(m6520_state "$M6520_N")" "refused: This application has no e-mail address |invited|known|0|1|invited"
sq "UPDATE ka_applications SET status = 'interview' WHERE id = $M6520_F; UPDATE ka_interviews SET sequence = 1 WHERE id = $M6520_N" > /dev/null
expect "4.0.8 known: after a move it leaves the status alone" "$(m6520 compose "$M6520_N")|$(m6520 known "$M6520_N")|$(m6520_state "$M6520_N")" "change|no status|known|1|2|interview"
expect "4.0.8 known: the change log says what, never who or where" "$(sq "SELECT GROUP_CONCAT(popis ORDER BY idp SEPARATOR ',') FROM ka_protokol WHERE idp > $M6520_LOG AND akce = 'interview'")|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $M6520_LOG AND popis LIKE '%Secretname%' OR idp > $M6520_LOG AND popis LIKE '%Office M6520%'")" \
  "#$M6520_E interview marked as known,#$M6520_F interview marked as known,#$M6520_F interview marked as known|0"

# ---- review of 4.0.8: planning and the e-mail together, through Interviews::save and cancel
# m6520_plan <move|cancel> <interview>: moved two days later or cancelled by the administrator, who takes part; prints tell
m6520_plan() { sq "INSERT IGNORE INTO ka_interview_people (interview_id, user_id) VALUES ($2, $M6520_ADMIN)" > /dev/null; app_db_php 'use Kaleta\Core\Interviews; [$id, $by] = array_map("intval", array_slice($a, 1));
  $app->auth()->signInAs($db->one("SELECT * FROM {uzivatele} WHERE idu = ?", [$by])); $i = Interviews::find($db, $id);
  try { echo json_encode($a[0] === "move" ? Interviews::save($app, $id, 0, ["starts_at" => (new DateTimeImmutable($i["starts_at"]))->modify("+2 days")->format("Y-m-d H:i")], null, $i["sequence"], $by)["tell"]
    : Interviews::cancel($app, $id, $i["sequence"], $by)); } catch (DomainException $e) { echo "refused: ", $e->getMessage(); }' "$1" "$2" "$M6520_ADMIN"; }
m6520_waiting() { sq "SELECT COUNT(*) FROM ka_posta WHERE idp = (SELECT told_mail_id FROM ka_interviews WHERE id = $1) AND telo IS NOT NULL"; }

M6520_P=$(m6520_application pia-m6520@example.com); M6520_Q=$(m6520_interview "$M6520_P"); smtp_down; m6520 send "$M6520_Q" > /dev/null
expect "4.0.8 review: a waiting invitation expires at the start of the interview" "$(sq "SELECT JSON_EXTRACT(telo, '\$.expires') FROM ka_posta WHERE idp = (SELECT told_mail_id FROM ka_interviews WHERE id = $M6520_Q)")" \
  "$(app_db_php 'echo Kaleta\Core\Clock::fromDb($a[0])->getTimestamp();' "$M6520_START")"
expect "4.0.8 review: moving the interview takes the waiting invitation back – told nothing, offered again" "$(m6520_waiting "$M6520_Q")|$(m6520_plan move "$M6520_Q")|$(m6520_waiting "$M6520_Q")|$(m6520_state "$M6520_Q")|$(m6520 compose "$M6520_Q")" "1|true|0|-|-|1|invited|invitation"
M6520_R=$(m6520_application rob-m6520@example.com); M6520_S=$(m6520_interview "$M6520_R"); m6520 send "$M6520_S" > /dev/null
expect "4.0.8 review: cancelling takes the waiting invitation back – nothing to tell the applicant who never got it" "$(m6520_waiting "$M6520_S")|$(m6520_plan cancel "$M6520_S")|$(m6520_waiting "$M6520_S")|$(m6520_state "$M6520_S")" "1|false|0|-|-|1|invited"

# an e-mail claimed while the move was being saved (the move read the row before the claim): the trigger plays the other request
M6520_T=$(m6520_application tia-m6520@example.com); M6520_U=$(m6520_interview "$M6520_T"); m6520 send "$M6520_U" > /dev/null
sq "UPDATE ka_interviews SET told_state = NULL WHERE id = $M6520_U;
  CREATE TRIGGER ka_m6520_claim BEFORE UPDATE ON ka_interviews FOR EACH ROW SET NEW.told_state = IF(NEW.id = $M6520_U AND NEW.sequence > OLD.sequence, 'queued', NEW.told_state),
    NEW.told_sequence = IF(NEW.id = $M6520_U AND NEW.sequence > OLD.sequence, OLD.sequence, NEW.told_sequence)" > /dev/null
expect "4.0.8 review: an invitation claimed while the move was being saved is taken back too" "$(m6520_plan move "$M6520_U")|$(m6520_waiting "$M6520_U")|$(sq "SELECT IFNULL(told_state, '-') FROM ka_interviews WHERE id = $M6520_U")" "true|0|-"
sq "DROP TRIGGER ka_m6520_claim" > /dev/null; smtp_up; m6520_queue_due
expect "4.0.8 review: … and none of the three old invitations reaches the applicant later" "$(sink_mails pia-m6520@example.com)$(sink_mails rob-m6520@example.com)$(sink_mails tia-m6520@example.com)" "000"

# the organiser stays the sender of the first e-mail when a colleague sends the change
M6520_SECOND=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('m6520-second', '', 'Second Sender', 'second-m6520@example.com', 'en', 2, '$(site_time)', '$(site_time)', 0, 'off'); SELECT LAST_INSERT_ID()")
M6520_V=$(m6520_application vic-m6520@example.com); M6520_W=$(m6520_interview "$M6520_V"); m6520 send "$M6520_W" > /dev/null
sq "UPDATE ka_interviews SET sequence = 1 WHERE id = $M6520_W" > /dev/null
app_db_php 'use Kaleta\Core\{InterviewMail, Interviews}; $app->auth()->signInAs($db->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $a[1]])); $i = Interviews::find($db, (int) $a[0]); $c = InterviewMail::compose($app, $i);
  InterviewMail::send($app, $i["id"], $c["subject"], $c["text"], $i["sequence"], $i["told_count"]);' "$M6520_W" "$M6520_SECOND" > /dev/null
expect "4.0.8 review: a change sent by a colleague keeps the organiser of the first e-mail; the reply goes to the colleague" \
  "$(m6520_line "$(m6520_last vic-m6520@example.com)" 'SEQUENCE|ORGANIZER')|$(grep -c '^Reply-To: second-m6520@example.com' "$(m6520_last vic-m6520@example.com)")" "SEQUENCE:1#ORGANIZER:mailto:jobs-m6520@example.com|1"

M6520_X=$(m6520_application xen-m6520@example.com); M6520_Y=$(m6520_interview "$M6520_X" "$(site_time '-1 hour')" "$(site_time '+1 hour')")
expect "4.0.8 review: an interview that has started is not told" "$(m6520 send "$M6520_Y")|$(m6520 known "$M6520_Y")|$(sink_mails xen-m6520@example.com)" \
  "refused: This interview has already started or is over.|refused: This interview has already started or is over.|0"
expect "4.0.8 review: settle – left out of a restored backup: failed, nobody is told" "$(m6520_given_up ivy-m6520@example.com "$(app_db_php 'echo Kaleta\Core\Mail::LEFT_OUT_OF_BACKUP;')")" "1|0|failed|0"
sq "DELETE FROM ka_uzivatele WHERE idu = $M6520_SECOND" > /dev/null

# review of 4.0.8: the organiser is the site's address chosen by the first e-mail and fixed for the series – a later change of
# the setting does not move it, and without a reply address the site e-mail or the sender address is the organiser
M6520_OA=$(m6520_application ora-m6520@example.com); M6520_OI=$(m6520_interview "$M6520_OA")
sq "UPDATE ka_nastaveni SET hodnota = '' WHERE promenna = 'mail_reply_to'" > /dev/null
expect "4.0.8 review: without a reply address the organiser is the site e-mail or the sender address, never the sender's own" \
  "$(m6520 send "$M6520_OI")|$(m6520_line "$(m6520_last ora-m6520@example.com)" 'ORGANIZER')" \
  "sent|ORGANIZER:mailto:$(app_db_php '$s = $app->settings(); echo $s->get("site_email") !== "" ? $s->get("site_email") : $s->get("mail_from");')"
sq "UPDATE ka_nastaveni SET hodnota = 'jobs-m6520@example.com' WHERE promenna = 'mail_reply_to'; UPDATE ka_interviews SET sequence = 1 WHERE id = $M6520_OI" > /dev/null
expect "4.0.8 review: … and stays so for the change, though a reply address is set meanwhile" "$(m6520 send "$M6520_OI")|$(m6520_line "$(m6520_last ora-m6520@example.com)" 'SEQUENCE|ORGANIZER')" \
  "sent|SEQUENCE:1#ORGANIZER:mailto:$(app_db_php '$s = $app->settings(); echo $s->get("site_email") !== "" ? $s->get("site_email") : $s->get("mail_from");')"

# review of 4.0.8: cancelled while the queue was delivering its invitation – the withdrawal came too late (told_state cleared,
# the e-mail went anyway); once the log has it sent, the applicant knows version 0 and the cancellation is offered
M6520_LA=$(m6520_application lia-m6520@example.com); M6520_LI=$(m6520_interview "$M6520_LA"); smtp_down; m6520 send "$M6520_LI" > /dev/null
sq "UPDATE ka_interviews SET told_state = NULL, status = 'cancelled', sequence = 1, cancelled_at = '$(site_time)' WHERE id = $M6520_LI" > /dev/null
smtp_up; m6520_queue_due
expect "4.0.8 review: the invitation went during the cancellation – settled as sent, the cancellation is offered and goes" \
  "$(sink_mails lia-m6520@example.com)|$(m6520 settle "$M6520_LI")|$(m6520_state "$M6520_LI")|$(m6520 compose "$M6520_LI")|$(m6520 send "$M6520_LI")|$(m6520_line "$(m6520_last lia-m6520@example.com)" 'METHOD|SEQUENCE')" \
  "1|1|sent|0|1|invited|cancellation|sent|METHOD:CANCEL#SEQUENCE:1"
M6520_WA=$(m6520_application wyn-m6520@example.com); M6520_WI=$(m6520_interview "$M6520_WA"); smtp_down; m6520 send "$M6520_WI" > /dev/null
expect "4.0.8 review: one truly taken back stays untold – nothing is offered for a cancellation the applicant never heard of" \
  "$(m6520 withdraw "$M6520_WI")|$(sq "UPDATE ka_interviews SET status = 'cancelled', sequence = 1 WHERE id = $M6520_WI"; m6520 settle "$M6520_WI")|$(m6520_state "$M6520_WI")|$(m6520 compose "$M6520_WI" | cut -c1-30)" \
  "withdrawn|0|-|-|1|invited|refused: There is nothing to t"
smtp_up

sq "DELETE FROM ka_applications WHERE name = 'Olivia Secretname'; DELETE FROM ka_notifications WHERE id > $M6520_NOTE; DELETE FROM ka_posta WHERE idp > $M6520_MAIL; DELETE FROM ka_events WHERE id > $M6520_EVENT; DELETE FROM ka_protokol WHERE idp > $M6520_LOG;
  UPDATE ka_uzivatele u JOIN ka_m6520_user g ON g.idu = u.idu SET u.email = g.email, u.notify_email = g.notify_email;
  DELETE FROM ka_nastaveni WHERE promenna IN ('mail_from', 'mail_mode', 'company_name', 'mail_reply_to'); INSERT INTO ka_nastaveni SELECT * FROM ka_m6520_set; DROP TABLE ka_m6520_set, ka_m6520_user" > /dev/null
smtp_up; features --exact "$M6520_EXT"; background_jobs resume
