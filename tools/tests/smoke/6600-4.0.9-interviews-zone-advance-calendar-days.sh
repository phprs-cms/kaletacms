echo "== 4.0.9 interviews: a corrected time zone, Move to Interview, the calendar opens the interview, the days the picker offers"
background_jobs hold; background_jobs settle
M6600_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +applications
M6600_MAIL=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_posta"); M6600_NOTE=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_notifications"); M6600_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
M6600_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events"); M6600_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
sq "DROP TABLE IF EXISTS ka_m6600_set, ka_m6600_user; CREATE TABLE ka_m6600_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('mail_from', 'mail_mode', 'time_zone');
  CREATE TABLE ka_m6600_user AS SELECT idu, email, notify_email, jazyk FROM ka_uzivatele WHERE idu = $M6600_ADMIN;
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz'), ('time_zone', 'Europe/Prague');
  UPDATE ka_uzivatele SET email = 'petra-m6600@example.com', notify_email = 'off', jazyk = 'en' WHERE idu = $M6600_ADMIN" > /dev/null; smtp_up

# m6600_at <relative> <time>: a wall time of the site's clock; m6600_application <address> <status>; m6600_interview <application> <start> <end> [place] [video]
m6600_at() { app_db_php 'echo date("Y-m-d", strtotime($a[0])), " ", $a[1];' "$1" "$2"; }
m6600_application() { sq "INSERT INTO ka_applications (received_at, job_title, name, email, data, status, status_at, last_activity_at) VALUES (NOW(), 'Welder M6600', 'Olivia M6600', '$1', '[]', '$2', NOW(), NOW()); SELECT LAST_INSERT_ID()"; }
m6600_interview() { sq "INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, video_url, uid, created_at, updated_at) VALUES ($1, '$2', '$3', '${4-Room M6600}', '${5:-}', LEFT(SHA2(CONCAT('m6600', RAND()), 256), 32), NOW(), NOW()); SELECT LAST_INSERT_ID()
  ; INSERT INTO ka_interview_people (interview_id, user_id) VALUES (LAST_INSERT_ID(), $M6600_ADMIN)" | head -1; }
m6600_told() { sq "UPDATE ka_interviews SET known_sequence = sequence, told_sequence = sequence, told_state = 'known', told_count = told_count + 1 WHERE id = $1" > /dev/null; }
m6600_kind() { app_db_php 'echo Kaleta\Core\InterviewMail::kind(Kaleta\Core\Interviews::find($db, (int) $a[0])) ?? "none";' "$1"; }
m6600_zone() { # m6600_zone <to> <keep|convert>: through the confirmation screen; the page it leads to is in $WORK/response
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&action=time_zone&zone=$1"
  curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=time_zone" --data-urlencode "_csrf=$(csrf)" --data-urlencode "zone=$1" -d "choice=$2"
  curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=general"; }

# ---------- a corrected time zone: the announced interviews ahead offer the corrected calendar entry ----------
M6600_A=$(m6600_application olivia-m6600@example.com invited)
M6600_TOLD=$(m6600_interview "$M6600_A" "$(m6600_at '+10 days' '10:00:00')" "$(m6600_at '+10 days' '11:00:00')"); m6600_told "$M6600_TOLD"
M6600_NEW=$(m6600_interview "$M6600_A" "$(m6600_at '+11 days' '10:00:00')" "$(m6600_at '+11 days' '11:00:00')")
M6600_PAST=$(m6600_interview "$M6600_A" "$(m6600_at '-3 days' '10:00:00')" "$(m6600_at '-3 days' '11:00:00')"); m6600_told "$M6600_PAST"
M6600_Q=$(m6600_application quinn-m6600@example.com reviewed)
M6600_QUEUED=$(m6600_interview "$M6600_Q" "$(m6600_at '+12 days' '10:00:00')" "$(m6600_at '+12 days' '11:00:00')")
smtp_down
app_db_php '$app->auth()->signInAs($db->one("SELECT * FROM {uzivatele} WHERE idu = ?", [(int) $a[1]])); $i = Kaleta\Core\Interviews::find($db, (int) $a[0]);
  $c = Kaleta\Core\InterviewMail::compose($app, $i); echo Kaleta\Core\InterviewMail::send($app, $i["id"], $c["subject"], $c["text"], $i["sequence"], $i["told_count"])["status"];' "$M6600_QUEUED" "$M6600_ADMIN" > "$WORK/m6600-sent"
smtp_up
M6600_QMAIL=$(sq "SELECT IFNULL(told_mail_id, 0) FROM ka_interviews WHERE id = $M6600_QUEUED")
expect "4.0.9 zone: before – the told interview has nothing to tell, the invitation of the other waits in the mail queue" \
  "$(m6600_kind "$M6600_TOLD")|$(cat "$WORK/m6600-sent")|$(sq "SELECT told_state FROM ka_interviews WHERE id = $M6600_QUEUED")|$([ "$M6600_QMAIL" -gt 0 ] && sq "SELECT telo IS NOT NULL FROM ka_posta WHERE idp = $M6600_QMAIL")" "none|queued|queued|1"
m6600_zone Europe/Berlin keep
expect "4.0.9 zone: Prague → Berlin names the same moments – nothing is touched, no message about interviews" \
  "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'time_zone'")|$(sq "SELECT GROUP_CONCAT(sequence ORDER BY id) FROM ka_interviews WHERE id IN ($M6600_TOLD, $M6600_NEW, $M6600_PAST, $M6600_QUEUED)")|$(response_has_text 'Interviews to announce again')|$(sq "SELECT told_state FROM ka_interviews WHERE id = $M6600_QUEUED")" \
  "Europe/Berlin|0,0,0,0|0|queued"
m6600_zone Europe/London keep
expect "4.0.9 zone: Berlin → London – the message counts the two announced interviews ahead; the clock times stay" \
  "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'time_zone'")|$(response_has_text 'Interviews to announce again: 2.')|$(sq "SELECT TIME(starts_at) FROM ka_interviews WHERE id = $M6600_TOLD")" "Europe/London|1|10:00:00"
expect "4.0.9 zone: … the told one and the waiting one have a new version; the never told, the past one stay; the waiting e-mail is taken out of the queue, nothing was sent" \
  "$(sq "SELECT GROUP_CONCAT(sequence ORDER BY id) FROM ka_interviews WHERE id IN ($M6600_TOLD, $M6600_NEW, $M6600_PAST, $M6600_QUEUED)")|$(sq "SELECT IFNULL(told_state, '-') FROM ka_interviews WHERE id = $M6600_QUEUED")|$(sq "SELECT CONCAT(telo IS NULL, odeslano IS NULL) FROM ka_posta WHERE idp = $M6600_QMAIL")|$(sink_mails olivia-m6600@example.com)|$(sink_mails quinn-m6600@example.com)" \
  "1,0,0,1|-|11|0|0"
applications_get "action=detail&id=$M6600_A" > /dev/null
expect "4.0.9 zone: … the told one offers the e-mail about the change, the one never told still the invitation, the past one nothing; the other an invitation again" \
  "$(m6600_kind "$M6600_TOLD")|$(m6600_kind "$M6600_NEW")|$(m6600_kind "$M6600_PAST")|$(m6600_kind "$M6600_QUEUED")|$(grep -A12 "id=\"interview-$M6600_TOLD\"" "$WORK/response" | grep -c 'data-interview-write')" \
  "change|invitation|none|invitation|1"
expect "4.0.9 zone: … the corrected calendar file names the London moment" \
  "$(app_db_php 'echo preg_match("/DTSTART:(\S+)/", Kaleta\Core\InterviewMail::download($app, Kaleta\Core\Interviews::find($db, (int) $a[0])), $m) ? $m[1] : "";' "$M6600_TOLD")" \
  "$(php -r 'echo (new DateTimeImmutable($argv[1], new DateTimeZone("Europe/London")))->setTimezone(new DateTimeZone("UTC"))->format("Ymd\THis\Z");' -- "$(sq "SELECT starts_at FROM ka_interviews WHERE id = $M6600_TOLD")")"

# 4.0.10: a rejected application's interview is not counted (it still gets its new version: the application can be reopened), a hired one's counts
M6600_R=$(m6600_application rita-m6600@example.com rejected)
M6600_RI=$(m6600_interview "$M6600_R" "$(m6600_at '+13 days' '10:00:00')" "$(m6600_at '+13 days' '11:00:00')"); m6600_told "$M6600_RI"
M6600_H=$(m6600_application hugo-m6600@example.com hired)
M6600_HI=$(m6600_interview "$M6600_H" "$(m6600_at '+14 days' '10:00:00')" "$(m6600_at '+14 days' '11:00:00')"); m6600_told "$M6600_HI"
m6600_zone Europe/Berlin keep
expect "4.0.10 zone: London → Berlin – the rejected application's interview is raised but not counted; the hired one's and the invited one's count" \
  "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'time_zone'")|$(response_has_text 'Interviews to announce again: 2.')|$(sq "SELECT GROUP_CONCAT(sequence ORDER BY id) FROM ka_interviews WHERE id IN ($M6600_TOLD, $M6600_RI, $M6600_HI)")" \
  "Europe/Berlin|1|2,1,1"
# with Applications off the interviews still get their new version (offered once it is on again); only the message is left out
features -applications
m6600_zone Europe/London keep
features +applications
expect "4.0.10 zone: with Applications off – the zone changes, the interviews are raised quietly, no message about them" \
  "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'time_zone'")|$(response_has_text 'The time zone is now Europe/London')|$(response_has_text 'Interviews to announce again')|$(sq "SELECT GROUP_CONCAT(sequence ORDER BY id) FROM ka_interviews WHERE id IN ($M6600_TOLD, $M6600_RI, $M6600_HI)")" \
  "Europe/London|1|0|3,2,2"
# a failure in the interview step: the zone change still completes with its change-log line and message, a warning event says so
M6600_LOG2=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol"); M6600_EVENT2=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events")
curl -s -b "$JAR" -c "$JAR" -o /dev/null "$B/admin.php?module=settings&action=time_zone&zone=Europe/Berlin"
sq "RENAME TABLE ka_interviews TO ka_m6600_interviews" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=settings&action=time_zone" --data-urlencode "_csrf=$(csrf)" --data-urlencode "zone=Europe/Berlin" -d "choice=keep"
sq "RENAME TABLE ka_m6600_interviews TO ka_interviews" > /dev/null
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=general"
expect "4.0.10 zone: the interview step fails – the zone changed, the change log has its line, the message says so, a warning event is recorded" \
  "$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'time_zone'")|$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $M6600_LOG2 AND akce = 'time_zone' AND popis LIKE 'Europe/London → Europe/Berlin%'")|$(response_has_text 'The time zone is now Europe/Berlin')|$(response_has_text 'Interviews were not checked after the time zone change')|$(sq "SELECT CONCAT(COUNT(*), '/', IFNULL(MAX(severity), '-')) FROM ka_events WHERE id > $M6600_EVENT2 AND type = 'interviews.zone_failed'")|$(sq "SELECT GROUP_CONCAT(sequence ORDER BY id) FROM ka_interviews WHERE id IN ($M6600_TOLD, $M6600_RI, $M6600_HI)")" \
  "Europe/Berlin|1|1|1|1/warning|3,2,2"
sq "UPDATE ka_nastaveni SET hodnota = 'Europe/Prague' WHERE promenna = 'time_zone'" > /dev/null

# ---------- the calendar: the exact interview, where it is, Change ----------
M6600_DAY=$(sq "SELECT DATE(starts_at) FROM ka_interviews WHERE id = $M6600_TOLD")
M6600_VIDEO=$(m6600_interview "$M6600_A" "$M6600_DAY 14:00:00" "$M6600_DAY 15:00:00" '' 'https://meet.example.com/m6600')
applications_get "action=interviews&date=$M6600_DAY" > /dev/null
expect "4.0.9 calendar: an entry leads to that interview on the application, shows its place or the video call, and offers Change" \
  "$(response_has_text "action=detail&amp;id=$M6600_A#interview-$M6600_TOLD")|$(grep -A6 "data-interview=\"$M6600_TOLD\"" "$WORK/response" | grep -c 'data-interview-where><span data-interview-type="in_person">In person</span> · <bdi>Room M6600</bdi>')|$(grep -A6 "data-interview=\"$M6600_VIDEO\"" "$WORK/response" | grep -c 'data-interview-where><span data-interview-type="online">Online meeting</span> · <a href="https://meet.example.com/m6600"[^>]*>Video call<')|$(grep -A8 "data-interview=\"$M6600_TOLD\"" "$WORK/response" | grep -c "action=interview&amp;id=$M6600_TOLD\" data-interview-change")" \
  "1|1|1|1"
applications_get "action=interviews&date=$(sq "SELECT DATE(starts_at) FROM ka_interviews WHERE id = $M6600_PAST")" > /dev/null
expect "4.0.9 calendar: a past interview offers no Change" "$(grep -A8 "data-interview=\"$M6600_PAST\"" "$WORK/response" | grep -c 'data-interview-change')|$(response_has_text "#interview-$M6600_PAST")" "0|1"
M6600_D=$(m6600_application dora-m6600@example.com rejected)
M6600_DI=$(m6600_interview "$M6600_D" "$M6600_DAY 16:00:00" "$M6600_DAY 17:00:00")
applications_get "action=interviews&date=$M6600_DAY" > /dev/null
expect "4.0.9 calendar: a decided application's interview offers no Change" "$(grep -A8 "data-interview=\"$M6600_DI\"" "$WORK/response" | grep -c 'data-interview-change')|$(grep -A8 "data-interview=\"$M6600_DI\"" "$WORK/response" | grep -c 'Room M6600')" "0|1"
check "4.0.9 calendar: Change opens the form of that interview" 200 "/admin.php?module=applications&action=interview&id=$M6600_TOLD" 'data-interview-form'

# ---------- the date picker: today up to a year ahead ----------
check "4.0.9 days: a new interview's date picker offers today to a year ahead" 200 "/admin.php?module=applications&action=interview&application=$M6600_A" 'data-interview-form'
expect "4.0.9 days: … min today, max a year ahead" "$(response_has_text "min=\"$(m6600_at 'now' '' | cut -c1-10)\" max=\"$(m6600_at '+1 year' '' | cut -c1-10)\"")" "1"

# ---------- Move to Interview: on the latest interview that took place, a person clicks it ----------
M6600_B=$(m6600_application ben-m6600@example.com invited)
M6600_B1=$(m6600_interview "$M6600_B" "$(m6600_at '-9 days' '10:00:00')" "$(m6600_at '-9 days' '11:00:00')")
M6600_B2=$(m6600_interview "$M6600_B" "$(m6600_at '-2 days' '10:00:00')" "$(m6600_at '-2 days' '11:00:00')")
applications_get "action=detail&id=$M6600_B" > /dev/null
expect "4.0.9 advance: an invited application whose interview took place offers Move to Interview on the latest one, the earlier list open" \
  "$(grep -c 'data-interview-advance' "$WORK/response")|$(grep -A20 "id=\"interview-$M6600_B2\"" "$WORK/response" | grep -m1 -c 'data-interview-advance')|$(response_has_text 'data-interviews-earlier open')|$(response_has_text 'Move to Interview')" "1|1|1|1"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=applications&action=status" -d "_csrf=$(csrf)" -d "id=$M6600_B" -d status=interview -d "advance=$M6600_B2"
applications_get "action=detail&id=$M6600_B" > /dev/null
expect "4.0.9 advance: … clicked: the status is Interview, the button is gone" "$(sq "SELECT status FROM ka_applications WHERE id = $M6600_B")|$(grep -c 'data-interview-advance' "$WORK/response")|$(response_has_text 'data-interviews-earlier open')" "interview|0|0"
M6600_C=$(m6600_application cara-m6600@example.com invited)
m6600_interview "$M6600_C" "$(m6600_at '-2 days' '10:00:00')" "$(m6600_at '-2 days' '11:00:00')" > /dev/null
M6600_C2=$(m6600_interview "$M6600_C" "$(m6600_at '+5 days' '10:00:00')" "$(m6600_at '+5 days' '11:00:00')")
M6600_E=$(m6600_application eve-m6600@example.com reviewed)
m6600_interview "$M6600_E" "$(m6600_at '-2 days' '10:00:00')" "$(m6600_at '-2 days' '11:00:00')" > /dev/null
expect "4.0.9 advance: not offered with another round ahead, nor for an application that is not invited; cancelling the round ahead brings it back" \
  "$(applications_get "action=detail&id=$M6600_C" > /dev/null; grep -c 'data-interview-advance' "$WORK/response")|$(applications_get "action=detail&id=$M6600_E" > /dev/null; grep -c 'data-interview-advance' "$WORK/response")|$(sq "UPDATE ka_interviews SET status = 'cancelled', sequence = sequence + 1 WHERE id = $M6600_C2" > /dev/null; applications_get "action=detail&id=$M6600_C" > /dev/null; grep -c 'data-interview-advance' "$WORK/response")" \
  "0|0|1"
# a click from an old page: the button names its interview, and the status action checks it is still offered
M6600_F=$(m6600_application fay-m6600@example.com invited)
M6600_F1=$(m6600_interview "$M6600_F" "$(m6600_at '-2 days' '10:00:00')" "$(m6600_at '-2 days' '11:00:00')")
M6600_G=$(m6600_application gil-m6600@example.com invited)
M6600_G1=$(m6600_interview "$M6600_G" "$(m6600_at '-2 days' '10:00:00')" "$(m6600_at '-2 days' '11:00:00')")
applications_get "action=detail&id=$M6600_F" > /dev/null; M6600_FSHOWN=$(grep -A20 "id=\"interview-$M6600_F1\"" "$WORK/response" | grep -m1 -c "name=\"advance\" value=\"$M6600_F1\"")
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=applications&action=status" -d "_csrf=$(csrf)" -d "id=$M6600_F" -d status=rejected -d reject_reason=not_suitable
M6600_FDECIDED=$(sq "SELECT CONCAT(status, '/', reject_reason, '/', decided_at IS NOT NULL) FROM ka_applications WHERE id = $M6600_F")
jar_post "$JAR" "module=applications&action=status" -d "_csrf=$(csrf)" -d "id=$M6600_F" -d status=interview -d "advance=$M6600_F1"
expect "4.0.9 advance: a colleague rejected the application after the page was opened – the old button changes nothing and says so" \
  "$M6600_FSHOWN|$M6600_FDECIDED|$(sq "SELECT CONCAT(status, '/', reject_reason, '/', decided_at IS NOT NULL) FROM ka_applications WHERE id = $M6600_F")|$(response_has_text 'The application or its interviews changed meanwhile')" \
  "1|rejected/not_suitable/1|rejected/not_suitable/1|1"
m6600_interview "$M6600_G" "$(m6600_at '+4 days' '10:00:00')" "$(m6600_at '+4 days' '11:00:00')" > /dev/null
jar_post "$JAR" "module=applications&action=status" -d "_csrf=$(csrf)" -d "id=$M6600_G" -d status=interview -d "advance=$M6600_G1"
expect "4.0.9 advance: another round was planned after the page was opened – the old button leaves the application invited" \
  "$(sq "SELECT status FROM ka_applications WHERE id = $M6600_G")|$(response_has_text 'The application or its interviews changed meanwhile')" "invited|1"

sq "DELETE FROM ka_applications WHERE id IN ($M6600_A, $M6600_Q, $M6600_R, $M6600_H, $M6600_B, $M6600_C, $M6600_D, $M6600_E, $M6600_F, $M6600_G);
  DELETE FROM ka_notifications WHERE id > $M6600_NOTE; DELETE FROM ka_posta WHERE idp > $M6600_MAIL; DELETE FROM ka_events WHERE id > $M6600_EVENT; DELETE FROM ka_protokol WHERE idp > $M6600_LOG;
  UPDATE ka_uzivatele u JOIN ka_m6600_user g ON g.idu = u.idu SET u.email = g.email, u.notify_email = g.notify_email, u.jazyk = g.jazyk;
  DELETE FROM ka_nastaveni WHERE promenna IN ('mail_from', 'mail_mode', 'time_zone'); INSERT INTO ka_nastaveni SELECT * FROM ka_m6600_set; DROP TABLE ka_m6600_set, ka_m6600_user" > /dev/null
smtp_up; features --exact "$M6600_EXT"; background_jobs resume
