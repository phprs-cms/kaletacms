echo "== 4.0.8 interviews: the screens – plan, the e-mail, the calendar by week and month, the board, the status everywhere"
background_jobs hold; background_jobs settle
M6530_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +applications
M6530_MAIL=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_posta"); M6530_NOTE=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_notifications"); M6530_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
M6530_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events"); M6530_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
sq "DROP TABLE IF EXISTS ka_m6530_set, ka_m6530_user; CREATE TABLE ka_m6530_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('mail_from', 'mail_mode', 'company_street', 'company_city', 'company_postcode');
  CREATE TABLE ka_m6530_user AS SELECT idu, email, notify_email, jazyk FROM ka_uzivatele WHERE idu = $M6530_ADMIN;
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz'), ('company_street', 'Mill Lane 4'), ('company_city', 'Brno'), ('company_postcode', '602 00');
  UPDATE ka_uzivatele SET email = 'petra-m6530@example.com', notify_email = 'off', jazyk = 'en' WHERE idu = $M6530_ADMIN" > /dev/null; smtp_up
# Kim: a colleague with Pages only – takes part, never opens Applications
M6530_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")
M6530_KIM=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('m6530-kim', '$M6530_HASH', 'Kim Colleague M6530', 'kim-m6530@example.com', 'en', 1, '$(site_time)', '$(site_time)', 0, 'off'); SELECT LAST_INSERT_ID()")
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($M6530_KIM, 'pages')" > /dev/null
M6530_JK="$WORK/m6530-kim.jar"
curl -s -c "$M6530_JK" -b "$M6530_JK" -o "$WORK/response" "$B/admin.php"; curl -s -b "$M6530_JK" -c "$M6530_JK" -o /dev/null -X POST "$B/admin.php" -d "_csrf=$(csrf)" -d user=m6530-kim --data-urlencode "password=$PASSWORD"

M6530_A=$(sq "INSERT INTO ka_applications (received_at, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('$(site_time)', 'Welder M6530', 'Olivia Hartwell-Montgomery', 'olivia-m6530@example.com', '[]', 'reviewed', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()")
M6530_DAY=$(site_time '+9 days' 'Y-m-d')
# m6530_post <action> <fields…>: the form token from the page last fetched; prints where it leads
m6530_post() { local action="$1"; shift; curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=applications&action=$action" -d "_csrf=$(csrf)" "$@"; }
m6530_mails() { local n=0 f; for f in "$MAIL_SINK_DIR"/*.eml; do [ -f "$f" ] && [ "$(head -1 "$f" | tr -d '\r')" = "X-Rcpt-To: $1" ] && n=$((n+1)); done; echo "$n"; } # the sink's first line, the address exactly

# the panel and one tap to plan: the record bar, the tab and the status Invited in the list
check "4.0.8 screens: the application shows the panel Interviews with nothing planned and Plan an interview" 200 "/admin.php?module=applications&action=detail&id=$M6530_A" 'data-interviews-none'
expect "4.0.8 screens: Plan an interview in the record bar and in the panel; the tab Interviews and the status Invited" \
  "$(response_has_text 'data-record-interview')|$(response_has_text 'data-interview-plan')|$(applications_get "action=list" > /dev/null; response_has_text 'action=interviews')|$(response_has_text 'status=invited')" "1|1|1|1"
check "4.0.8 screens: the planning form starts with the address from Business details and the planner ticked" 200 "/admin.php?module=applications&action=interview&application=$M6530_A" 'value="Mill Lane 4, 602 00 Brno"'
expect "4.0.8 screens: … Kim is offered and marked as without access to Applications; nothing is sent yet" \
  "$(grep -c "value=\"$M6530_ADMIN\" checked" "$WORK/response")|$(response_has_text 'Kim Colleague M6530')|$(response_has_text 'without access to Applications')|$(response_has_text 'Nothing is sent yet.')" "1|1|1|1"

# a refused save comes back as written, with the reason
M6530_TO=$(m6530_post interview_save -d "application=$M6530_A" -d date=2001-01-01 -d time=10:00 -d minutes=60 -d place=Boardroom-M6530 -d "people[]=$M6530_ADMIN")
applications_get "action=interview&application=$M6530_A" > /dev/null
expect "4.0.8 screens: a past date is refused – the form again, the place kept, the reason shown, nothing stored" \
  "${M6530_TO##*action=}|$(response_has_text 'value="Boardroom-M6530"')|$(response_has_text 'The interview must start in the future, within a year.')|$(sq "SELECT COUNT(*) FROM ka_interviews WHERE application_id = $M6530_A")" "interview&application=$M6530_A|1|1|0"

# saved: on to the e-mail; the invitation goes once and the status is Invited
M6530_TO=$(m6530_post interview_save -d "application=$M6530_A" -d "date=$M6530_DAY" -d time=10:00 -d minutes=45 -d place=Boardroom-M6530 -d "people[]=$M6530_ADMIN" -d "people[]=$M6530_KIM")
M6530_I=$(sq "SELECT id FROM ka_interviews WHERE application_id = $M6530_A")
expect "4.0.8 screens: saving a new interview leads to the e-mail, stores it with both colleagues" \
  "${M6530_TO##*action=}|$(sq "SELECT CONCAT(starts_at, '|', ends_at, '|', place) FROM ka_interviews WHERE id = $M6530_I")|$(sq "SELECT COUNT(*) FROM ka_interview_people WHERE interview_id = $M6530_I")" \
  "interview_mail&id=$M6530_I|$M6530_DAY 10:00:00|$M6530_DAY 10:45:00|Boardroom-M6530|2"
check "4.0.8 screens: the e-mail screen – an invitation to the applicant, editable, with the file and what happens to the status" 200 "/admin.php?module=applications&action=interview_mail&id=$M6530_I" 'data-interview-mail="invitation"'
expect "4.0.8 screens: … the recipient, the calendar file, the status after sending, and the applicant already knows" \
  "$(response_has_text 'olivia-m6530@example.com')|$(response_has_text 'interview.ics')|$(response_has_text 'the status changes to Invited to interview')|$(response_has_text 'data-interview-told')" "1|1|1|1"
M6530_SEQ=$(sq "SELECT CONCAT('sequence=', sequence, '&told_count=', told_count) FROM ka_interviews WHERE id = $M6530_I")
M6530_TO=$(m6530_post interview_send -d "id=$M6530_I" -d "$M6530_SEQ" -d "subject=Interview M6530" --data-urlencode "text=Dear Olivia, see you on $M6530_DAY.")
applications_get "action=detail&id=$M6530_A" > /dev/null
expect "4.0.8 screens: sent once – back on the application with the message, the status Invited, the applicant knows" \
  "${M6530_TO##*action=}|$(m6530_mails olivia-m6530@example.com)|$(sq "SELECT status FROM ka_applications WHERE id = $M6530_A")|$(response_has_text 'The e-mail was sent to olivia-m6530@example.com.')|$(response_has_text 'data-interview-applicant="sent"')" \
  "detail&id=$M6530_A#interviews|1|invited|1|1"
expect "4.0.8 screens: the record bar names the interview, the panel says Planned and offers Change and Cancel, not the e-mail again" \
  "$(grep -c 'data-record-interview>Interview' "$WORK/response")|$(response_has_text 'data-interview-state="planned"')|$(response_has_text 'data-interview-change')|$(response_has_text 'data-interview-cancel')|$(response_has_text 'data-interview-write')" "1|1|1|1|0"
M6530_TO=$(m6530_post interview_send -d "id=$M6530_I" -d "$M6530_SEQ" -d "subject=Interview M6530" -d "text=Again")
expect "4.0.8 screens: the same form sent twice sends nothing more" "${M6530_TO##*action=}|$(m6530_mails olivia-m6530@example.com)" "detail&id=$M6530_A#interviews|1"

# the calendar: the week of the interview, the month, the filters, a wrong date or view
applications_get "action=interviews&date=$M6530_DAY" > /dev/null
expect "4.0.8 calendar: the week shows the time, the applicant, the position and the colleagues, linked to the application" \
  "$(response_has_text 'data-interviews-count="1"')|$(response_has_text '<strong>10:00</strong> <bdi>Olivia Hartwell-Montgomery</bdi>')|$(response_has_text 'Welder M6530')|$(response_has_text 'Kim Colleague M6530')|$(response_has_text "action=detail&amp;id=$M6530_A#interview-$M6530_I")" "1|1|1|1|1"
expect "4.0.8 calendar: the month, the filters No position and Kim keep it; another colleague, another position or the week before show none" \
  "$(applications_get "action=interviews&view=month&date=$M6530_DAY" > /dev/null; response_has_text 'data-interviews-count="1"')|$(applications_get "action=interviews&date=$M6530_DAY&job=none&person=$M6530_KIM" > /dev/null; response_has_text 'data-interviews-count="1"')|$(applications_get "action=interviews&date=$M6530_DAY&person=me" > /dev/null; response_has_text 'data-interviews-count="1"')|$(applications_get "action=interviews&date=$M6530_DAY&job=987654" > /dev/null; response_has_text 'data-interviews-count="0"')|$(applications_get "action=interviews&date=$(php -r 'echo date("Y-m-d", strtotime($argv[1] . " -7 days"));' -- "$M6530_DAY")&person=$M6530_KIM" > /dev/null; response_has_text 'data-interviews-count="0"')" \
  "1|1|1|1|1"
applications_get "action=interviews&date=$(site_time '+400 days' 'Y-m-d')" > /dev/null
expect "4.0.8 calendar: an empty week says so and where to plan" "$(response_has_text 'No interviews in this week.')|$(response_has_text 'Plan one on an application.')" "1|1"
expect "4.0.8 calendar: a wrong date or view falls back to the current week" \
  "$(applications_get "action=interviews&date=2026-13-45&view=year")|$(response_has_text 'data-interviews-calendar="week"')|$(response_has_text 'aria-current="date"')" "200|1|1"

# the board: seven columns, the card names the interview
check "4.0.8 board: the column Invited and the interview on the card" 200 "/admin.php?module=applications&action=board&job=none" 'data-board-interview'
expect "4.0.8 board: seven columns" "$(grep -c 'data-board-status=' "$WORK/response")" "7"

# review of 4.0.8: a past interview the applicant was never told of carries no warning in the calendar (nothing can clear it);
# one ahead does. A start off the 5-minute step (planned over MCP) can be saved again as it is.
M6530_P=$(sq "INSERT INTO ka_applications (received_at, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('$(site_time)', 'Painter M6530', 'Paul Phoned', 'paul-m6530@example.com', '[]', 'reviewed', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()")
m6530_interview() { sq "INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, uid, created_at, updated_at) VALUES ($M6530_P, '$1', '$2', 'Room M6530', LEFT(SHA2(CONCAT('m6530', RAND()), 256), 32), '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()"; }
M6530_PAST=$(m6530_interview "$(site_time '-1 day' 'Y-m-d 10:00:00')" "$(site_time '-1 day' 'Y-m-d 11:00:00')")
M6530_AHEAD=$(m6530_interview "$(site_time '+3 days' 'Y-m-d 10:07:00')" "$(site_time '+3 days' 'Y-m-d 11:07:00')")
m6530_marked() { applications_get "action=interviews&date=$1" > /dev/null; grep -A1 "data-interview=\"$2\"" "$WORK/response" | grep -c 'data-interview-unaware'; }
expect "4.0.8 calendar: a past interview never told shows no warning, one ahead does" "$(m6530_marked "$(site_time '-1 day' 'Y-m-d')" "$M6530_PAST")|$(m6530_marked "$(site_time '+3 days' 'Y-m-d')" "$M6530_AHEAD")" "0|1"
applications_get "action=interview&id=$M6530_AHEAD" > /dev/null
expect "4.0.8 screens: a start at 10:07 is offered with a one-minute step, a start on the 5-minute grid keeps its step" \
  "$(response_has_text 'value="10:07" step="60"')|$(applications_get "action=interview&id=$M6530_I" > /dev/null; response_has_text 'step="300"')" "1|1"
applications_get "action=interview&id=$M6530_AHEAD" > /dev/null
M6530_TO=$(m6530_post interview_save -d "id=$M6530_AHEAD" -d "application=$M6530_P" -d sequence=0 -d "date=$(site_time '+3 days' 'Y-m-d')" -d time=10:07 -d minutes=60 -d place=Room-M6530-B -d "people[]=$M6530_ADMIN")
expect "4.0.8 screens: … saved with a new room and the same start" "${M6530_TO##*action=}|$(sq "SELECT CONCAT(TIME(starts_at), '|', place) FROM ka_interviews WHERE id = $M6530_AHEAD")" "interview_mail&id=$M6530_AHEAD|10:07:00|Room-M6530-B"
sq "DELETE FROM ka_applications WHERE id = $M6530_P" > /dev/null

# a change of the time leads to the e-mail about the change; the applicant already knows keeps the status
applications_get "action=interview&id=$M6530_I" > /dev/null
M6530_TO=$(m6530_post interview_save -d "id=$M6530_I" -d "application=$M6530_A" -d "sequence=$(sq "SELECT sequence FROM ka_interviews WHERE id = $M6530_I")" -d "date=$M6530_DAY" -d time=14:30 -d minutes=45 -d place=Boardroom-M6530 -d "people[]=$M6530_ADMIN" -d "people[]=$M6530_KIM")
check "4.0.8 screens: a moved interview offers the e-mail about the change" 200 "/admin.php?module=applications&action=interview_mail&id=$M6530_I" 'data-interview-mail="change"'
expect "4.0.8 screens: … the status stays Invited when it is sent" "${M6530_TO##*action=}|$(response_has_text 'The status stays Invited to interview.')" "interview_mail&id=$M6530_I|1"
# a refused e-mail comes back as written only for the time it was written for (review: the old date with the new calendar file)
M6530_SEQ=$(sq "SELECT CONCAT('sequence=', sequence, '&told_count=', told_count) FROM ka_interviews WHERE id = $M6530_I")
M6530_OLD=$(sq "SELECT CONCAT('sequence=', sequence - 1, '&told_count=', told_count) FROM ka_interviews WHERE id = $M6530_I")
M6530_TO=$(m6530_post interview_send -d "id=$M6530_I" -d "$M6530_OLD" -d "subject=Stale subject M6530" -d "text=See you at 10:00 M6530")
applications_get "action=interview_mail&id=$M6530_I" > /dev/null
expect "4.0.8 screens: written before the move – refused, the e-mail about the change composed afresh, the old text not restored, nothing sent" \
  "${M6530_TO##*action=}|$(response_has_text 'data-interview-mail="change"')|$(response_has_text 'Stale subject M6530')|$(response_has_text 'See you at 10:00 M6530')|$(m6530_mails olivia-m6530@example.com)" "interview_mail&id=$M6530_I|1|0|0|1"
M6530_TO=$(m6530_post interview_send -d "id=$M6530_I" -d "$M6530_SEQ" -d "subject=Kept subject M6530" -d "text=x")
applications_get "action=interview_mail&id=$M6530_I" > /dev/null
expect "4.0.8 screens: refused for itself (no text) – it comes back as written" "${M6530_TO##*action=}|$(response_has_text 'Kept subject M6530')|$(m6530_mails olivia-m6530@example.com)" "interview_mail&id=$M6530_I|1|1"
M6530_TO=$(m6530_post interview_told -d "id=$M6530_I" -d "$(sq "SELECT CONCAT('sequence=', sequence, '&told_count=', told_count) FROM ka_interviews WHERE id = $M6530_I")")
expect "4.0.8 screens: the applicant already knows – nothing sent, the status stays" "${M6530_TO##*action=}|$(m6530_mails olivia-m6530@example.com)|$(sq "SELECT CONCAT(status, '|', (SELECT told_state FROM ka_interviews WHERE id = $M6530_I)) FROM ka_applications WHERE id = $M6530_A")" "detail&id=$M6530_A#interviews|1|invited|known"
# only the colleagues change: back on the application, nothing to tell
applications_get "action=interview&id=$M6530_I" > /dev/null
M6530_TO=$(m6530_post interview_save -d "id=$M6530_I" -d "application=$M6530_A" -d "sequence=$(sq "SELECT sequence FROM ka_interviews WHERE id = $M6530_I")" -d "date=$M6530_DAY" -d time=14:30 -d minutes=45 -d place=Boardroom-M6530 -d "people[]=$M6530_ADMIN")
expect "4.0.8 screens: only the colleagues changed – back on the application" "${M6530_TO##*action=}|$(sq "SELECT COUNT(*) FROM ka_interview_people WHERE interview_id = $M6530_I")" "detail&id=$M6530_A#interviews|1"
check "4.0.8 screens: the calendar file to attach by hand" 200 "/admin.php?module=applications&action=interview_ics&id=$M6530_I" 'BEGIN:VCALENDAR'

# rejected with an interview ahead: the message says so, the panel warns, Plan is gone; the interview stays
M6530_PLANNED=$(app_db_php 'Kaleta\Core\Language::set("en", "admin-"); echo Kaleta\Core\Interviews::stillPlannedText($db, [(int) $a[0]]);' "$M6530_A")
applications_get "action=detail&id=$M6530_A" > /dev/null
m6530_post status -d "id=$M6530_A" -d status=rejected -d reject_reason=other > /dev/null
applications_get "action=detail&id=$M6530_A" > /dev/null
expect "4.0.8 decision: rejecting says an interview is still planned, the panel warns and offers no new one; nothing is cancelled" \
  "$([ -n "$M6530_PLANNED" ] && response_has_text "$M6530_PLANNED")|$(response_has_text 'data-interview-decided')|$(response_has_text 'data-interview-plan')|$(sq "SELECT status FROM ka_interviews WHERE id = $M6530_I")" "1|1|0|planned"
expect "4.0.8 decision: the delete confirmation names the interview; Cancel stays, Change is gone" "$(response_has_text 'is deleted too: the colleagues taking part are notified, the applicant is not told')|$(response_has_text 'data-interview-cancel')|$(response_has_text 'data-interview-change')" "1|1|0"
M6530_JSON=$(curl -s -b "$JAR" -c "$JAR" -X POST "$B/admin.php?module=applications&action=status" -d "_csrf=$(csrf)" -d "id=$M6530_A" -d status=hired -d format=json)
expect "4.0.8 decision: the board's answer says it too" "$(php -r 'echo str_contains(json_decode($argv[1], true)["zprava"] ?? "", $argv[2]) ? 1 : 0;' -- "$M6530_JSON" "$M6530_PLANNED")" "1"
check "4.0.8 decision: a decided application cannot plan a new interview" 302 "/admin.php?module=applications&action=interview&application=$M6530_A"

# cancelled: the applicant knew, so the e-mail about it is offered; then Past/Cancelled in Earlier
applications_get "action=detail&id=$M6530_A" > /dev/null
M6530_TO=$(m6530_post interview_cancel -d "id=$M6530_I" -d "sequence=$(sq "SELECT sequence FROM ka_interviews WHERE id = $M6530_I")")
check "4.0.8 cancel: cancelling offers to tell the applicant" 200 "/admin.php?module=applications&action=interview_mail&id=$M6530_I" 'data-interview-mail="cancellation"'
expect "4.0.8 cancel: … the interview is cancelled and leaves the calendar" "${M6530_TO##*action=}|$(sq "SELECT status FROM ka_interviews WHERE id = $M6530_I")|$(applications_get "action=interviews&date=$M6530_DAY" > /dev/null; response_has_text 'data-interviews-count="0"')" "interview_mail&id=$M6530_I|cancelled|1"

# only people with Applications: Kim gets 403 on every screen and save; a missing interview is 404
expect "4.0.8 access: without Applications every interview screen is refused" \
  "$(for q in "action=interviews" "action=interview&application=$M6530_A" "action=interview_mail&id=$M6530_I" "action=interview_ics&id=$M6530_I"; do curl -s -b "$M6530_JK" -o /dev/null -w '%{http_code} ' "$B/admin.php?module=applications&$q"; done)" "403 403 403 403 "
expect "4.0.8 access: a missing interview" "$(applications_get "action=interview&id=987654321")|$(applications_get "action=interview_ics&id=987654321")" "404|404"

sq "DELETE FROM ka_applications WHERE id = $M6530_A; DELETE FROM ka_uzivatele_prava WHERE fk_id_user = $M6530_KIM; DELETE FROM ka_uzivatele WHERE idu = $M6530_KIM;
  DELETE FROM ka_notifications WHERE id > $M6530_NOTE; DELETE FROM ka_posta WHERE idp > $M6530_MAIL; DELETE FROM ka_events WHERE id > $M6530_EVENT; DELETE FROM ka_protokol WHERE idp > $M6530_LOG;
  UPDATE ka_uzivatele u JOIN ka_m6530_user g ON g.idu = u.idu SET u.email = g.email, u.notify_email = g.notify_email, u.jazyk = g.jazyk;
  DELETE FROM ka_nastaveni WHERE promenna IN ('mail_from', 'mail_mode', 'company_street', 'company_city', 'company_postcode'); INSERT INTO ka_nastaveni SELECT * FROM ka_m6530_set; DROP TABLE ka_m6530_set, ka_m6530_user" > /dev/null
rm -f "$M6530_JK"; smtp_up; features --exact "$M6530_EXT"; background_jobs resume
