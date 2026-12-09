echo "== 4.0.8 interviews, the whole path: plan, invite, move, tell, remind, cancel, tell; reject another with one ahead, delete it"
# One recruiter (the administrator) and Kim, a colleague with Pages only, through the admin screens as a person uses them.
# The applicant gets exactly three e-mails, each with the calendar file; Kim hears of each change in the bell, never the name.
background_jobs hold; background_jobs settle
M6550_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +applications
M6550_MAIL=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_posta"); M6550_NOTE=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_notifications"); M6550_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
M6550_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events"); M6550_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
sq "DROP TABLE IF EXISTS ka_m6550_set, ka_m6550_user; CREATE TABLE ka_m6550_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('mail_from', 'mail_mode', 'company_name');
  CREATE TABLE ka_m6550_user AS SELECT idu, email, notify_email, jazyk FROM ka_uzivatele WHERE idu = $M6550_ADMIN;
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz'), ('company_name', 'Northfield M6550');
  UPDATE ka_uzivatele SET email = 'petra-m6550@example.com', notify_email = 'off', jazyk = 'en' WHERE idu = $M6550_ADMIN" > /dev/null; smtp_up
M6550_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")
M6550_KIM=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('m6550-kim', '$M6550_HASH', 'Kim Foreman M6550', 'kim-m6550@example.com', 'en', 1, '$(site_time)', '$(site_time)', 0, 'off'); SELECT LAST_INSERT_ID()")
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($M6550_KIM, 'pages')" > /dev/null
M6550_JK=$(login_jar m6550-kim)
# two applications: Olivia (Czech, her e-mails come from the Czech visitor dictionary) and Bruno, who is rejected later
M6550_A=$(sq "INSERT INTO ka_applications (received_at, job_title, name, email, language, data, status, status_at, last_activity_at) VALUES ('$(site_time)', 'Welder M6550', 'Olivia Quietname', 'olivia-m6550@example.com', 'cs', '[]', 'reviewed', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()")
M6550_B=$(sq "INSERT INTO ka_applications (received_at, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('$(site_time)', 'Welder M6550', 'Bruno Quietname', 'bruno-m6550@example.com', '[]', 'interview', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()")
M6550_DAY=$(site_time '+9 days' 'Y-m-d'); M6550_EVE=$(php -r 'echo date("Y-m-d", strtotime($argv[1] . " -1 day"));' -- "$M6550_DAY")

m6550_open() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" -w '%{http_code}' "$B/admin.php?module=applications&$1"; }
# m6550_do <action> <fields…>: posts with the token of the page last opened; prints the action it leads to
m6550_do() { local action="$1" to; shift; to=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -X POST "$B/admin.php?module=applications&action=$action" -d "_csrf=$(csrf)" "$@"); echo "${to##*action=}"; }
# m6550_send: sends the e-mail exactly as the open e-mail screen offers it (its hidden numbers, subject and text)
m6550_send() { local body; body=$(php -r '$d = new DOMDocument(); @$d->loadHTML((string) file_get_contents($argv[1])); $x = new DOMXPath($d); $f = [];
    foreach ($x->query("//form[contains(@action, \"interview_send\")]//input[@name] | //form[contains(@action, \"interview_send\")]//textarea[@name]") as $n) { $f[$n->getAttribute("name")] = $n->nodeName === "textarea" ? $n->textContent : $n->getAttribute("value"); }
    echo http_build_query($f);' -- "$WORK/response"); m6550_do interview_send --data "$body"; }
m6550_seq() { sq "SELECT sequence FROM ka_interviews WHERE id = $1"; }
m6550_text() { grep -qF -- "$1" "$WORK/response" && echo 1 || echo 0; }
# m6550_mail <n>: the subject, the calendar method and version of the n-th e-mail to Olivia (oldest first)
m6550_mail() { local f; f=$(grep -l "^X-Rcpt-To: olivia-m6550@example.com" "$MAIL_SINK_DIR"/*.eml 2>/dev/null | sort | sed -n "${1}p"); [ -n "$f" ] || { echo none; return; }
  printf '%s|%s|%s' "$(eml "$f" | sed -n 's/^Subject-Decoded: //p')" "$(grep -o 'method=[A-Z]*' "$f" | head -1)" "$(eml "$f" | tr -d '\r' | grep -m1 '^SEQUENCE:')"; }
m6550_bell() { sq "SELECT IFNULL(GROUP_CONCAT(CONCAT(user_id = $M6550_KIM, ':', kind) ORDER BY id SEPARATOR ','), '-') FROM ka_notifications WHERE id > $M6550_NOTE AND target = 'interview:$1'"; }
m6550_kim() { curl -s -b "$M6550_JK" -o "$WORK/m6550-kim.html" "$B/admin.php?module=my_work"; printf '%s|%s' "$(grep -c "data-interview=\"$1\"" "$WORK/m6550-kim.html")" "$(grep -c 'Quietname' "$WORK/m6550-kim.html")"; }

# plan: the recruiter and Kim at 10:00 in the Boardroom; Kim hears of it, the recruiter not; nothing is sent yet
m6550_open "action=interview&application=$M6550_A" > /dev/null
M6550_TO=$(m6550_do interview_save -d "application=$M6550_A" -d "date=$M6550_DAY" -d time=10:00 -d minutes=60 -d place=Boardroom-M6550 -d "people[]=$M6550_ADMIN" -d "people[]=$M6550_KIM")
M6550_I=$(sq "SELECT id FROM ka_interviews WHERE application_id = $M6550_A")
expect "4.0.8 whole path: planned – on to the e-mail, Kim told in the bell without the name, the planner not, Kim's My work shows it nameless, no e-mail yet" \
  "$M6550_TO|$(m6550_bell "$M6550_I")|$(sq "SELECT COUNT(*) FROM ka_notifications WHERE id > $M6550_NOTE AND target = 'interview:$M6550_I' AND CONCAT(actor_name, excerpt) LIKE '%Quietname%'")|$(m6550_kim "$M6550_I")|$(sink_mails olivia-m6550@example.com)" \
  "interview_mail&id=$M6550_I|1:interview_added|0|1|0|0"

# invite: the composed Czech invitation goes as offered, with the calendar file; the application becomes Invited
m6550_open "action=interview_mail&id=$M6550_I" > /dev/null
M6550_TO=$(m6550_send)
expect "4.0.8 whole path: the invitation – one e-mail in Czech with REQUEST version 0, the status Invited to interview" \
  "$M6550_TO|$(sink_mails olivia-m6550@example.com)|$(m6550_mail 1 | sed 's/^Pohovor [^|]* – Welder M6550|/Pohovor DATE – Welder M6550|/')|$(sq "SELECT status FROM ka_applications WHERE id = $M6550_A")" \
  "detail&id=$M6550_A#interviews|1|Pohovor DATE – Welder M6550|method=REQUEST|SEQUENCE:0|invited"

# move to 14:30: Kim hears of it; the applicant does not know yet until the e-mail about the change goes; the status stays
m6550_open "action=interview&id=$M6550_I" > /dev/null
M6550_TO=$(m6550_do interview_save -d "id=$M6550_I" -d "application=$M6550_A" -d "sequence=$(m6550_seq "$M6550_I")" -d "date=$M6550_DAY" -d time=14:30 -d minutes=60 -d place=Boardroom-M6550 -d "people[]=$M6550_ADMIN" -d "people[]=$M6550_KIM")
M6550_STATE=$(app_db_php 'echo Kaleta\Core\Interviews::applicantState(Kaleta\Core\Interviews::find($db, (int) $a[0]));' "$M6550_I")
m6550_open "action=interview_mail&id=$M6550_I" > /dev/null
expect "4.0.8 whole path: moved – the e-mail about the change is offered, the applicant does not know yet, Kim hears of the move" \
  "$M6550_TO|$M6550_STATE|$(m6550_text 'data-interview-mail="change"')|$(m6550_bell "$M6550_I")" \
  "interview_mail&id=$M6550_I|outdated|1|1:interview_added,1:interview_moved"
M6550_TO=$(m6550_send)
expect "4.0.8 whole path: the change goes – the same calendar entry in version 1, the status stays Invited to interview" \
  "$M6550_TO|$(sink_mails olivia-m6550@example.com)|$(m6550_mail 2)|$(sq "SELECT status FROM ka_applications WHERE id = $M6550_A")|$(grep -h '^UID:' "$MAIL_SINK_DIR"/*.eml 2>/dev/null | wc -l | tr -d ' ')" \
  "detail&id=$M6550_A#interviews|2|Změna pohovoru – Welder M6550|method=REQUEST|SEQUENCE:1|invited|0"

# remind: from 07:00 the day before, both colleagues once; nobody is told the applicant's name, nothing goes to the applicant
expect "4.0.8 whole path: the reminder the day before reaches both colleagues once, without the applicant, and sends the applicant nothing" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$id, $eve] = [(int) $a[0], $a[1]]; Clock::freeze($eve . " 06:59:00"); Interviews::remind($app); $early = $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ? AND kind = ?", ["interview:" . $id, "interview_due"]);
  Clock::freeze($eve . " 07:00:00"); Interviews::remind($app); Interviews::remind($app); $rows = $db->all("SELECT actor_name, excerpt FROM {notifications} WHERE target = ? AND kind = ?", ["interview:" . $id, "interview_due"]);
  echo json_encode([$early, count($rows), str_contains(json_encode($rows), "Quietname")]);' "$M6550_I" "$M6550_EVE")|$(sink_mails olivia-m6550@example.com)" '[0,2,false]|2'

# cancel: Kim hears of it and loses it from My work; the cancellation goes with CANCEL version 2
m6550_open "action=detail&id=$M6550_A" > /dev/null
M6550_TO=$(m6550_do interview_cancel -d "id=$M6550_I" -d "sequence=$(m6550_seq "$M6550_I")")
expect "4.0.8 whole path: cancelled – on to the e-mail about it, Kim hears of it and no longer has it in My work" \
  "$M6550_TO|$(sq "SELECT status FROM ka_interviews WHERE id = $M6550_I")|$(m6550_bell "$M6550_I" | sed 's/.*,//')|$(m6550_kim "$M6550_I")" \
  "interview_mail&id=$M6550_I|cancelled|1:interview_cancelled|0|0"
m6550_open "action=interview_mail&id=$M6550_I" > /dev/null
M6550_TO=$(m6550_send)
expect "4.0.8 whole path: the cancellation goes – CANCEL version 2, three e-mails in all, the status still Invited, nothing more to tell" \
  "$M6550_TO|$(sink_mails olivia-m6550@example.com)|$(m6550_mail 3)|$(sq "SELECT status FROM ka_applications WHERE id = $M6550_A")|$(app_db_php 'echo Kaleta\Core\InterviewMail::kind(Kaleta\Core\Interviews::find($db, (int) $a[0])) ?? "nothing";' "$M6550_I")" \
  "detail&id=$M6550_A#interviews|3|Zrušení pohovoru – Welder M6550|method=CANCEL|SEQUENCE:2|invited|nothing"
expect "4.0.8 whole path: none of the planner's own changes rang the planner's bell" "$(sq "SELECT COUNT(*) FROM ka_notifications WHERE id > $M6550_NOTE AND target = 'interview:$M6550_I' AND user_id = $M6550_ADMIN AND kind <> 'interview_due'")" "0"

# reject another: Bruno has an interview ahead (planned, not yet told); rejecting him says so and cancels nothing
m6550_open "action=interview&application=$M6550_B" > /dev/null
m6550_do interview_save -d "application=$M6550_B" -d "date=$M6550_DAY" -d time=16:00 -d minutes=30 -d place=Boardroom-M6550 -d "people[]=$M6550_ADMIN" -d "people[]=$M6550_KIM" > /dev/null
M6550_J=$(sq "SELECT id FROM ka_interviews WHERE application_id = $M6550_B")
M6550_PLANNED=$(app_db_php 'Kaleta\Core\Language::set("en", "admin-"); echo Kaleta\Core\Interviews::stillPlannedText($db, [(int) $a[0]]);' "$M6550_B")
m6550_open "action=detail&id=$M6550_B" > /dev/null
M6550_TO=$(m6550_do status -d "id=$M6550_B" -d status=rejected -d reject_reason=other)
m6550_open "action=detail&id=$M6550_B" > /dev/null
expect "4.0.8 whole path: rejecting Bruno names the interview still planned and cancels nothing; Kim no longer sees it in My work; Bruno got nothing" \
  "$([ -n "$M6550_PLANNED" ] && m6550_text "$M6550_PLANNED")|$(sq "SELECT CONCAT(a.status, '|', i.status) FROM ka_applications a JOIN ka_interviews i ON i.application_id = a.id WHERE a.id = $M6550_B")|$(m6550_kim "$M6550_J")|$(sink_mails bruno-m6550@example.com)" \
  "1|rejected|planned|0|0|0"

# delete Bruno: the interview, its colleagues and its bell entries go with him; nobody is mailed
M6550_BELLS=$(sq "SELECT COUNT(*) FROM ka_notifications WHERE target = 'interview:$M6550_J'")
M6550_TO=$(m6550_do delete -d "id=$M6550_B")
expect "4.0.8 whole path: deleting Bruno takes his interview, its colleagues and its bell entries along; nothing goes to anyone" \
  "$M6550_BELLS|$(sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_applications WHERE id = $M6550_B), (SELECT COUNT(*) FROM ka_interviews WHERE id = $M6550_J), (SELECT COUNT(*) FROM ka_interview_people WHERE interview_id = $M6550_J), (SELECT COUNT(*) FROM ka_notifications WHERE target = 'interview:$M6550_J'))")|$(sink_mails bruno-m6550@example.com)|$(sink_mails kim-m6550@example.com)" \
  "1|0000|0|0"

app_db_php 'Kaleta\Core\Applications::delete($app, [(int) $a[0]], true);' "$M6550_A" > /dev/null
sq "DELETE FROM ka_uzivatele_prava WHERE fk_id_user = $M6550_KIM; DELETE FROM ka_uzivatele WHERE idu = $M6550_KIM;
  DELETE FROM ka_notifications WHERE id > $M6550_NOTE; DELETE FROM ka_posta WHERE idp > $M6550_MAIL; DELETE FROM ka_events WHERE id > $M6550_EVENT; DELETE FROM ka_protokol WHERE idp > $M6550_LOG;
  UPDATE ka_uzivatele u JOIN ka_m6550_user g ON g.idu = u.idu SET u.email = g.email, u.notify_email = g.notify_email, u.jazyk = g.jazyk;
  DELETE FROM ka_nastaveni WHERE promenna IN ('mail_from', 'mail_mode', 'company_name'); INSERT INTO ka_nastaveni SELECT * FROM ka_m6550_set; DROP TABLE ka_m6550_set, ka_m6550_user" > /dev/null
rm -f "$M6550_JK" "$WORK/m6550-kim.html"; smtp_up; features --exact "$M6550_EXT"; background_jobs resume
