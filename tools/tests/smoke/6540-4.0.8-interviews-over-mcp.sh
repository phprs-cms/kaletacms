echo "== 4.0.8 interviews over MCP: list_interviews, save_interview, the interview e-mail bound to what the user confirmed, my_work without the applicant"
# Own accounts, tokens and applications; the interviews are ten days ahead at 10:00 or 11:00 of the site's clock (never the
# hour the clocks repeat, never in the past at midnight). Everything is put back at the end.
background_jobs hold; background_jobs settle
M6540_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +applications
M6540_MAIL=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_posta"); M6540_NOTE=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_notifications"); M6540_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol")
M6540_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events")
sq "DROP TABLE IF EXISTS ka_m6540_set; CREATE TABLE ka_m6540_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('mail_from', 'company_name', 'applications_claude');
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_from', 'web@example.cz'), ('company_name', 'Northfield M6540'), ('applications_claude', '1')" > /dev/null; smtp_up
M6540_HANA=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('m6540-hana', '', 'Hana Recruiter', 'hana-m6540@example.com', 'en', 1, '$(site_time)', '$(site_time)', 0, 'off'); SELECT LAST_INSERT_ID()")
M6540_MILO=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('m6540-milo', '', 'Milo Foreman', 'milo-m6540@example.com', 'en', 0, '$(site_time)', '$(site_time)', 0, 'off'); SELECT LAST_INSERT_ID()")
sq "INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) VALUES ($M6540_HANA, 'applications')" > /dev/null
M6540_TH=$(php -r 'echo "kaleta_", bin2hex(random_bytes(24));'); M6540_TD=$(php -r 'echo "kaleta_", bin2hex(random_bytes(24));'); M6540_TM=$(php -r 'echo "kaleta_", bin2hex(random_bytes(24));')
for M6540_ROW in "$M6540_HANA m6540-hana full $M6540_TH" "$M6540_HANA m6540-drafts drafts $M6540_TD" "$M6540_MILO m6540-milo full $M6540_TM"; do
  set -- $M6540_ROW; sq "INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) VALUES ($1, '$2', '$3', 'work', '$(php -r 'echo hash("sha256", $argv[1]);' -- "$4")', '$(site_time)')" > /dev/null
done
m6540_application() { sq "INSERT INTO ka_applications (received_at, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('$(site_time)', 'Welder M6540', '$1', '$2', '[]', 'reviewed', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()"; }
M6540_A=$(m6540_application 'Olivia Secretname' olivia-m6540@example.com); M6540_B=$(m6540_application 'Bruno Hiddenname' bruno-m6540@example.com)
M6540_AT=$(site_time '+10 days' 'Y-m-d 10:00'); M6540_LATER=$(site_time '+10 days' 'Y-m-d 11:00')

# m6540 <token> <tool> <arguments>: the tool's result as text (a confirmation is given once by mcp_call, as for every sending tool)
m6540() { mcp_result "$1" "$2" "$3"; }
# m6540_first <token> <tool> <arguments>: the first call only – the answer of the two-step confirmation, nothing done yet
m6540_first() { mcp_plain "$1" "$2" "$3" | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo $r["result"]["content"][0]["text"] ?? json_encode($r);'; }
# m6540_again <token> <tool> <arguments> <code>: the same call with the code of an earlier answer
m6540_again() { mcp_plain "$1" "$2" "$(php -r 'echo json_encode(((array) json_decode($argv[1], true)) + ["confirmation" => $argv[2]], JSON_UNESCAPED_SLASHES);' -- "$3" "$4")" | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo $r["result"]["content"][0]["text"] ?? json_encode($r);'; }
# m6540_get <json> <key>…: one value of a result (arrays as JSON)
m6540_get() { php -r '$v = json_decode($argv[1], true); foreach (array_slice($argv, 2) as $k) { $v = is_array($v) ? ($v[$k] ?? null) : null; } echo $v === null ? "" : (is_scalar($v) ? (is_bool($v) ? ($v ? "true" : "false") : $v) : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));' -- "$@"; }

# the switch: with applications_claude off neither tool reads anything
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('applications_claude', '0')" > /dev/null
expect "4.0.8 MCP: with applications_claude off list_interviews and save_interview are refused" \
  "$(m6540 "$M6540_TH" list_interviews '{}' | grep -c 'Claude may not read job applications')|$(m6540 "$M6540_TH" save_interview "{\"application\":$M6540_A,\"starts_at\":\"$M6540_AT\",\"place\":\"Room M6540\"}" | grep -c 'Claude may not read job applications')" "1|1"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('applications_claude', '1')" > /dev/null

# planning: saved, nothing sent, the status stays; a drafts-only connection and a person without the section are refused
M6540_R=$(m6540 "$M6540_TH" save_interview "{\"application\":$M6540_A,\"starts_at\":\"$M6540_AT\",\"place\":\"Room M6540\",\"people\":[\"me\",\"$M6540_MILO\"]}")
M6540_I=$(m6540_get "$M6540_R" id)
expect "4.0.8 MCP save_interview: planned with Hana and Milo, the applicant not told yet, the next step names reply_to_application; no e-mail, the status stays" \
  "$(m6540_get "$M6540_R" application)|$(m6540_get "$M6540_R" starts_at)|$(m6540_get "$M6540_R" people 1 name)|$(m6540_get "$M6540_R" applicant_told)|$(m6540_get "$M6540_R" email_due)|$(m6540_get "$M6540_R" next | grep -c "reply_to_application with interview=$M6540_I")|$(sink_mails olivia-m6540@example.com)|$(sq "SELECT status FROM ka_applications WHERE id = $M6540_A")" \
  "$M6540_A|$M6540_AT|Milo Foreman|no|invitation|1|0|reviewed"
expect "4.0.8 MCP save_interview: a drafts-only connection cannot plan, Milo without the section cannot either" \
  "$(m6540 "$M6540_TD" save_interview "{\"application\":$M6540_B,\"starts_at\":\"$M6540_AT\",\"place\":\"Room M6540\"}" | grep -c 'can only save drafts')|$(m6540 "$M6540_TM" save_interview "{\"application\":$M6540_B,\"starts_at\":\"$M6540_AT\",\"place\":\"Room M6540\"}" | grep -c 'Only a user who may open Applications')|$(sq "SELECT COUNT(*) FROM ka_interviews WHERE application_id = $M6540_B")" "1|1|0"

# a second interview at the same time with Milo: saved, with a warning that names Milo and the time, never the other applicant
M6540_R2=$(m6540 "$M6540_TH" save_interview "{\"application\":$M6540_B,\"starts_at\":\"$M6540_AT\",\"minutes\":30,\"video_url\":\"https://meet.example.com/m6540\",\"people\":[\"$M6540_MILO\"]}")
M6540_J=$(m6540_get "$M6540_R2" id)
expect "4.0.8 MCP save_interview: a conflict is a warning (Milo, 10:00–11:00), the interview is saved, no applicant in it" \
  "$(m6540_get "$M6540_R2" warnings | grep -c 'Milo Foreman already has another interview then')|$(m6540_get "$M6540_R2" ends_at | cut -c12-)|$(printf '%s' "$M6540_R2" | grep -c 'Secretname\|Hiddenname')" "1|10:30|0"

# reading: list_interviews with the names (marked untrusted), filtered by person; get_application lists them
M6540_L=$(m6540 "$M6540_TH" list_interviews "{\"person\":\"$M6540_MILO\",\"job\":\"none\"}")
expect "4.0.8 MCP list_interviews: both of Milo's interviews, the applicants' names marked untrusted, what each was told" \
  "$(m6540_get "$M6540_L" total)|$(m6540_get "$M6540_L" interviews 0 name)|$(m6540_get "$M6540_L" untrusted)|$(m6540_get "$M6540_L" interviews 1 applicant_told)|$(m6540_get "$M6540_L" interviews 1 video_url)" \
  "2|Olivia Secretname|[\"interviews\"]|no|https://meet.example.com/m6540"
expect "4.0.8 MCP list_interviews: a wrong range and a wrong date are refused; Hana takes part in one" \
  "$(m6540 "$M6540_TH" list_interviews '{"to":"2000-01-01"}' | grep -c 'to must be after from')|$(m6540 "$M6540_TH" list_interviews '{"from":"tomorrow"}' | grep -c 'from must be YYYY-MM-DD')|$(m6540_get "$(m6540 "$M6540_TH" list_interviews "{\"person\":\"$M6540_HANA\"}")" total)" "1|1|1"
M6540_G=$(m6540 "$M6540_TH" get_application "{\"id\":$M6540_A}")
expect "4.0.8 MCP get_application: the interview with its time, place, colleagues and what the applicant knows" \
  "$(m6540_get "$M6540_G" interviews 0 id)|$(m6540_get "$M6540_G" interviews 0 place)|$(m6540_get "$M6540_G" interviews 0 people 0 name)|$(m6540_get "$M6540_G" interviews 0 applicant_told)|$(m6540_get "$M6540_G" interviews 0 email_due)" \
  "$M6540_I|Room M6540|Hana Recruiter|no|invitation"

# my_work of Milo (no section): his interviews by number, position, time and place – never the name nor the application's address
M6540_W=$(m6540 "$M6540_TM" my_work '{}')
expect "4.0.8 MCP my_work: Milo sees both interviews without the applicants, linked to My work" \
  "$(m6540_get "$M6540_W" interviews | php -r 'echo count(json_decode(stream_get_contents(STDIN), true) ?? []);')|$(m6540_get "$M6540_W" interviews 0 application)|$(m6540_get "$M6540_W" interviews 0 position)|$(m6540_get "$M6540_W" interviews 0 place)|$(printf '%s' "$M6540_W" | grep -c 'Secretname\|Hiddenname\|olivia-m6540')|$(m6540_get "$M6540_W" interviews 0 admin_url | grep -c 'module=my_work#interview-')" \
  "2|$M6540_A|Welder M6540|Room M6540|0|1"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('applications_claude', '0')" > /dev/null
expect "4.0.8 MCP my_work: with applications_claude off there is no interviews key" "$(m6540_get "$(m6540 "$M6540_TM" my_work '{}')" interviews)" ""
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('applications_claude', '1')" > /dev/null

# the e-mail: without confirm nothing; an interview of another application refused; a template does not go with interview
expect "4.0.8 MCP reply_to_application with interview: needs confirm, refuses another application's interview and a template" \
  "$(m6540_first "$M6540_TH" reply_to_application "{\"id\":$M6540_A,\"interview\":$M6540_I}" | grep -c 'needs confirm=true')|$(m6540_first "$M6540_TH" reply_to_application "{\"id\":$M6540_A,\"interview\":$M6540_J,\"confirm\":true}" | grep -c 'does not belong to the application')|$(m6540_first "$M6540_TH" reply_to_application "{\"id\":$M6540_A,\"interview\":$M6540_I,\"template\":\"rejection\",\"confirm\":true}" | grep -c 'template cannot go with interview')|$(sink_mails olivia-m6540@example.com)" \
  "1|1|1|0"
# review of 4.0.8: the summary is what goes – a text or subject too long is refused before any code (never cut after the yes),
# a text is shown cleaned as it will be sent
m6540_args() { php -r 'echo json_encode(["id" => (int) $argv[1], "interview" => (int) $argv[2], "subject" => $argv[3], "text" => $argv[4], "confirm" => true], JSON_UNESCAPED_UNICODE);' -- "$M6540_A" "$M6540_I" "$1" "$2"; }
M6540_CLEAN=$(m6540_first "$M6540_TH" reply_to_application "$(m6540_args "Interview$(printf '\001')soon " "$(printf '  Dear Olivia,\r\nsee you.  ')")")
expect "4.0.8 MCP confirmation: a text over 10000 or a subject over 200 characters is refused before a code; the summary shows the text as it will go" \
  "$(m6540_first "$M6540_TH" reply_to_application "$(m6540_args 'Interview' "$(printf 'x%.0s' $(seq 1 10001))")" | grep -c 'at most 10000 go out')|$(m6540_first "$M6540_TH" reply_to_application "$(m6540_args "$(printf 's%.0s' $(seq 1 201))" 'Dear Olivia')" | grep -c 'at most 200 go out')|$(php -r 'echo json_encode($argv[1]);' -- "$(m6540_get "$M6540_CLEAN" summary text)")|$(m6540_get "$M6540_CLEAN" summary subject)|$(sink_mails olivia-m6540@example.com)" \
  '1|1|"Dear Olivia,\nsee you."|Interview soon|0'
M6540_ARGS="{\"id\":$M6540_A,\"interview\":$M6540_I,\"text\":\"Dear Olivia, see you at Room M6540. Kind regards\",\"confirm\":true}"
M6540_F=$(m6540_first "$M6540_TH" reply_to_application "$M6540_ARGS")
expect "4.0.8 MCP confirmation: the first call sends nothing and shows the e-mail – invitation, to, the text, date, time, place, status after, state" \
  "$(m6540_get "$M6540_F" done)|$(m6540_get "$M6540_F" summary email)|$(m6540_get "$M6540_F" summary to)|$(m6540_get "$M6540_F" summary text)|$(m6540_get "$M6540_F" summary date) $(m6540_get "$M6540_F" summary time)|$(m6540_get "$M6540_F" summary place)|$(m6540_get "$M6540_F" summary calendar_file)|$(m6540_get "$M6540_F" summary status_after)|$(m6540_get "$M6540_F" summary state)|$(sink_mails olivia-m6540@example.com)" \
  "false|invitation|olivia-m6540@example.com|Dear Olivia, see you at Room M6540. Kind regards|${M6540_AT% *} 10:00–11:00|Room M6540|REQUEST|invited|0-0|0"
M6540_C1=$(m6540_get "$M6540_F" confirmation)

# moved after the user's yes: the old code no longer fits – a new one comes, nothing is sent
m6540 "$M6540_TH" save_interview "{\"id\":$M6540_I,\"starts_at\":\"$M6540_LATER\"}" > /dev/null
M6540_F2=$(m6540_again "$M6540_TH" reply_to_application "$M6540_ARGS" "$M6540_C1")
expect "4.0.8 MCP confirmation: the interview moved between the two calls – refused with a new code showing the new time, nothing sent" \
  "$(m6540_get "$M6540_F2" done)|$(printf '%s' "$M6540_F2" | grep -c confirmation_refused)|$(m6540_get "$M6540_F2" summary time)|$(m6540_get "$M6540_F2" summary state)|$(sink_mails olivia-m6540@example.com)" \
  "false|1|11:00–12:00|1-0|0"

# two codes for one e-mail: the first sends, the second sends nothing
M6540_C2=$(m6540_get "$(m6540_first "$M6540_TH" reply_to_application "$M6540_ARGS")" confirmation); M6540_C3=$(m6540_get "$(m6540_first "$M6540_TH" reply_to_application "$M6540_ARGS")" confirmation)
M6540_S=$(m6540_again "$M6540_TH" reply_to_application "$M6540_ARGS" "$M6540_C2")
M6540_S2=$(m6540_again "$M6540_TH" reply_to_application "$M6540_ARGS" "$M6540_C3")
M6540_EML=$(grep -l "^X-Rcpt-To: olivia-m6540@example.com" "$MAIL_SINK_DIR"/*.eml 2>/dev/null | sort | tail -1)
expect "4.0.8 MCP send: the first code sends the confirmed text with the calendar file, the application is invited; the second code sends nothing" \
  "$(m6540_get "$M6540_S" status)|$(m6540_get "$M6540_S" email)|$(m6540_get "$M6540_S" status_set)|$(m6540_get "$M6540_S" mail)|$(printf '%s' "$M6540_S2" | grep -c 'nothing to tell')|$(sink_mails olivia-m6540@example.com)|$(eml "$M6540_EML" | grep -m1 -c 'Dear Olivia, see you at Room M6540')|$(grep -c 'method=REQUEST' "$M6540_EML")|$(sq "SELECT CONCAT(status, '|', (SELECT CONCAT(told_state, known_sequence) FROM ka_interviews WHERE id = $M6540_I)) FROM ka_applications WHERE id = $M6540_A")" \
  "sent|invitation|invited||1|1|1|1|invited|sent1"
expect "4.0.8 MCP: the interview e-mail is in the change log by number, never with the applicant" \
  "$(sq "SELECT COUNT(*) FROM ka_protokol WHERE idp > $M6540_LOG AND popis LIKE '%Secretname%'")" "0"

# cancelled: nothing goes by itself; the cancellation goes as CANCEL after the confirmation
M6540_X=$(m6540 "$M6540_TH" save_interview "{\"id\":$M6540_I,\"cancel\":true}")
expect "4.0.8 MCP save_interview cancel: cancelled, the applicant still to be told, nothing sent yet" \
  "$(m6540_get "$M6540_X" status)|$(m6540_get "$M6540_X" applicant_told)|$(m6540_get "$M6540_X" email_due)|$(sink_mails olivia-m6540@example.com)" "cancelled|outdated|cancellation|1"
M6540_Y=$(m6540 "$M6540_TH" reply_to_application "{\"id\":$M6540_A,\"interview\":$M6540_I,\"confirm\":true}")
expect "4.0.8 MCP send: the cancellation goes with method CANCEL, the status stays invited" \
  "$(m6540_get "$M6540_Y" status)|$(m6540_get "$M6540_Y" email)|$(sink_mails olivia-m6540@example.com)|$(grep -c 'method=CANCEL' "$(grep -l "^X-Rcpt-To: olivia-m6540@example.com" "$MAIL_SINK_DIR"/*.eml | sort | tail -1)")|$(sq "SELECT status FROM ka_applications WHERE id = $M6540_A")" \
  "sent|cancellation|2|1|invited"

# rejected with an interview ahead: the interview stays, the answer says so
M6540_U=$(m6540 "$M6540_TH" update_application "{\"id\":$M6540_B,\"status\":\"rejected\",\"reject_reason\":\"withdrew\"}")
expect "4.0.8 MCP update_application: rejected with an interview still planned – the answer names it, the interview is not cancelled" \
  "$(m6540_get "$M6540_U" interview_still_planned | grep -c 'An interview is still planned')|$(sq "SELECT status FROM ka_interviews WHERE id = $M6540_J")" "1|planned"

sq "DELETE FROM ka_applications WHERE id IN ($M6540_A, $M6540_B); DELETE FROM ka_api_tokeny WHERE nazev LIKE 'm6540-%'; DELETE FROM ka_uzivatele WHERE idu IN ($M6540_HANA, $M6540_MILO);
  DELETE FROM ka_notifications WHERE id > $M6540_NOTE; DELETE FROM ka_posta WHERE idp > $M6540_MAIL; DELETE FROM ka_events WHERE id > $M6540_EVENT; DELETE FROM ka_protokol WHERE idp > $M6540_LOG;
  DELETE FROM ka_nastaveni WHERE promenna IN ('mail_from', 'company_name', 'applications_claude'); INSERT INTO ka_nastaveni SELECT * FROM ka_m6540_set; DROP TABLE ka_m6540_set" > /dev/null
smtp_up; features --exact "$M6540_EXT"; background_jobs resume
