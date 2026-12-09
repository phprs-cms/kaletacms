echo "== 4.0.8 interviews lane A: planning, conflicts, a colleague without the section, the reminder, counting, moving back, deletion"
# Own accounts and applications; the clock is frozen inside each step (no midnight, weekend or clock change can matter).
S6510_EXT=$(app_db_php 'echo $app->settings()->get("extensions");')
app_db_php '$s = $app->settings(); Kaleta\Core\Extensions::save($s, [...Kaleta\Core\Extensions::enabled($s), "applications"]);' > /dev/null
S6510_ORG=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s6510-org', '', 'Olga Planner', 'olga-s6510@example.com', 'en', 2, '$(site_time)', '$(site_time)', 0, 'off'); SELECT LAST_INSERT_ID()")
S6510_MATE=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s6510-mate', '', 'Milan Foreman', 'milan-s6510@example.com', 'en', 0, '$(site_time)', '$(site_time)', 0, 'off'); SELECT LAST_INSERT_ID()")
S6510_GONE=$(sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s6510-gone', '', 'Greta Left', 'greta-s6510@example.com', 'en', 0, '$(site_time)', '$(site_time)', 1, 'off'); SELECT LAST_INSERT_ID()")
S6510_APP=$(sq "INSERT INTO ka_applications (received_at, form, source, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('2027-03-01 10:00:00', 's6510-form', 's6510', 'Welder S6510', 'Viktor Applicant', 'viktor-s6510@example.com', '[]', 'reviewed', '2027-03-01 10:00:00', '2027-03-01 10:00:00'); SELECT LAST_INSERT_ID()")

expect "4.0.8 plan: saved with both colleagues, the applicant is to be told; the colleague is notified, the planner not – no applicant in the bell" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$app6510, $org, $mate] = array_map("intval", $a); Clock::freeze("2027-03-10 09:00:00");
  $r = Interviews::save($app, null, $app6510, ["starts_at" => "2027-03-12 10:00", "minutes" => 60, "place" => "Room S6510"], [$org, $mate], null, $org);
  $i = Interviews::find($db, $r["id"]); $bell = $db->all("SELECT user_id, kind, actor_name, excerpt FROM {notifications} WHERE target = ?", ["interview:" . $r["id"]]);
  echo json_encode([$r["tell"], $i["people"] === [$org, $mate], $i["sequence"], $i["ends_at"], count($bell), (int) $bell[0]["user_id"] === $mate, $bell[0]["kind"], $bell[0]["actor_name"], str_contains(json_encode($bell), "Viktor")]);' "$S6510_APP" "$S6510_ORG" "$S6510_MATE")" \
  '[true,true,0,"2027-03-12 11:00:00",1,true,"interview_added","Olga Planner",false]'
S6510_ID=$(sq "SELECT id FROM ka_interviews WHERE application_id = $S6510_APP")

expect "4.0.8 plan refusals: no place nor link, a plain-http link, the past, a time the clocks skip, nobody" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$app6510, $org] = array_map("intval", $a); Clock::freeze("2027-03-10 09:00:00"); $out = [];
  foreach ([["2027-03-12 10:00", "", "", [$org]], ["2027-03-12 10:00", "", "http://meet.example.com/x", [$org]], ["2027-03-09 10:00", "Room", "", [$org]], ["2027-03-28 02:30", "Room", "", [$org]], ["2027-03-12 10:00", "Room", "", []]] as [$at, $place, $video, $people]) {
    try { Interviews::save($app, null, $app6510, ["starts_at" => $at, "place" => $place, "video_url" => $video], $people, null, $org); $out[] = "saved"; } catch (DomainException $e) { $out[] = $e->getMessage(); }
  }
  echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);' "$S6510_APP" "$S6510_ORG")" \
  '["Fill in a place or a video link.","The video link must start with https://.","The interview must start in the future, within a year.","This time does not exist on that day (the clocks change).","Choose at least one colleague."]'

expect "4.0.8 conflicts: another interview of a colleague then, an account blocked meanwhile – warnings naming people, never the applicant" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$mate, $gone] = array_map("intval", $a); Clock::freeze("2027-03-10 09:00:00");
  $c = Interviews::conflicts($app, [$mate, $gone], "2027-03-12 10:30:00", "2027-03-12 11:30:00");
  echo json_encode([count($c), str_contains($c[0], "Greta Left") && str_contains($c[0], "blocked"), str_contains($c[1], "Milan Foreman") && str_contains($c[1], "10:00–11:00"),
    str_contains(json_encode($c), "Viktor"), Interviews::conflicts($app, [$mate], "2027-03-12 11:00:00", "2027-03-12 12:00:00")]);' "$S6510_MATE" "$S6510_GONE")" \
  '[2,true,true,false,[]]'

expect "4.0.8 move: the sequence grows, the colleague hears of it; a save with the old sequence is refused" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$id, $org, $mate] = array_map("intval", $a); Clock::freeze("2027-03-10 09:05:00");
  $r = Interviews::save($app, $id, 0, ["starts_at" => "2027-03-12 14:00"], null, 0, $org);
  try { Interviews::save($app, $id, 0, ["place" => "Hall"], null, 0, $org); $stale = "saved"; } catch (DomainException $e) { $stale = $e->getMessage(); }
  $i = Interviews::find($db, $id);
  echo json_encode([$r["tell"], $i["sequence"], $i["ends_at"], $stale, $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ? AND kind = ? AND user_id = ?", ["interview:" . $id, "interview_moved", $mate]),
    $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ? AND user_id = ?", ["interview:" . $id, $org])], JSON_UNESCAPED_UNICODE);' "$S6510_ID" "$S6510_ORG" "$S6510_MATE")" \
  '[true,1,"2027-03-12 15:00:00","Someone changed this interview meanwhile – check it and save again.",1,0]'

expect "4.0.8 reminder: nothing before 07:00 of the day before, then once to each; the planner learns the applicant was not told, the colleague without the section nothing of the applicant" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$id, $org, $mate] = array_map("intval", $a);
  Clock::freeze("2027-03-11 06:59:00"); $before = Interviews::remind($app); Clock::freeze("2027-03-11 07:00:00"); $now = Interviews::remind($app); $again = Interviews::remind($app);
  $notes = $db->pairs("SELECT user_id, excerpt FROM {notifications} WHERE target = ? AND kind = ?", ["interview:" . $id, "interview_due"]);
  echo json_encode([$before, $now, $again, $notes[$org] ?? null, $notes[$mate] ?? null]);' "$S6510_ID" "$S6510_ORG" "$S6510_MATE")" \
  '[0,2,0,"The applicant has not been told yet",""]'

expect "4.0.8 My work: the colleague without Applications sees the time, place and position, not the applicant; it counts by the end of tomorrow" "$(app_db_php '
  use Kaleta\Core\{Clock, MyWork}; $mate = (int) $a[0]; Clock::freeze("2027-03-11 07:00:00"); $rows = MyWork::lists($app, [], $mate)["interviews"] ?? [];
  $tile = MyWork::count($app, [], $mate) - MyWork::count($app, [], $mate, ["interviews"]); Clock::freeze("2027-03-05 07:00:00"); $early = MyWork::count($app, [], $mate) - MyWork::count($app, [], $mate, ["interviews"]);
  echo json_encode([count($rows), $rows[0]["place"] ?? null, $rows[0]["job_title"] ?? null, array_key_exists("name", $rows[0] ?? []), str_contains(json_encode($rows), "Viktor"), $tile, $early]);' "$S6510_MATE")" \
  '[1,"Room S6510","Welder S6510",false,false,1,0]'

expect "4.0.8 counting: invited, then interviewed counts one invitation in the month, not two" "$(app_db_php '
  use Kaleta\Core\{Applications, Clock}; [$app6510, $org] = array_map("intval", $a); Clock::freeze("2027-03-11 08:00:00");
  $read = fn (): int => (int) $db->value("SELECT COALESCE(SUM(interview), 0) FROM {application_counts} WHERE month = ?", ["2027-03"]); $before = $read();
  Applications::setStatus($app, $app6510, "invited", "", $org); Applications::setStatus($app, $app6510, "interview", "", $org); $added = $read() - $before;
  $db->run("UPDATE {application_counts} SET interview = GREATEST(interview - ?, 0) WHERE month = ?", [$added, "2027-03"]);
  echo $added;' "$S6510_APP" "$S6510_ORG")" "1"

expect "4.0.8 moving back to Enquiries: an application with an interview ahead stays (counted as interviews, not as kept); still planned is said after a decision" "$(app_db_php '
  use Kaleta\Core\{ApplicationMove, Clock, Interviews}; $app6510 = (int) $a[0]; Clock::freeze("2027-03-11 08:00:00"); $p = ApplicationMove::backPreview($app, "s6510-form", "s6510", false);
  echo json_encode([$p["total"], $p["move"], $p["kept"], $p["interviews"], Interviews::upcomingFor($db, [$app6510]), str_contains(Interviews::stillPlannedText($db, [$app6510]), "still planned"), Interviews::stillPlannedText($db, [$app6510 + 100000])]);' "$S6510_APP")" \
  "[1,0,0,1,{\"$S6510_APP\":\"2027-03-12 14:00:00\"},true,\"\"]"
# the screen (the administrator's Czech) says why it stays and offers no box that would not move it (review: "hired or kept", and the box moved nothing)
applications_get "action=move&back=$(php -r 'echo rawurlencode($argv[1]);' -- 's6510|s6510-form')" > /dev/null
expect "4.0.8 moving back to Enquiries: the review names the planned interview, not hired or kept, and offers no Move them too" \
  "$(grep -o 'data-move-back-interviews="[0-9]*"' "$WORK/response")|$(grep -c 'Nejdřív pohovor zrušte u žádosti' "$WORK/response")|$(grep -c 'přijatí uchazeči a žádosti uchovávané' "$WORK/response")|$(grep -c 'name="include_kept"' "$WORK/response")" \
  'data-move-back-interviews="1"|1|0|0'
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=applications&action=move_run" -d "_csrf=$(csrf)" -d direction=back -d confirmed=1 -d include_kept=1 --data-urlencode 'form=s6510|s6510-form'
applications_get "action=move" > /dev/null
expect "4.0.8 moving back to Enquiries: run with the box ticked anyway – it stays, and the message says it is the interview" \
  "$(sq "SELECT COUNT(*) FROM ka_applications WHERE id = $S6510_APP")|$(grep -c 'protože mají naplánovaný pohovor' "$WORK/response")|$(grep -c 'protože jde o přijaté uchazeče' "$WORK/response")" '1|1|0'

expect "4.0.8 cancel: the colleagues are told, the stale sequence refused; an applicant who never heard of it needs no e-mail" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$id, $org, $mate] = array_map("intval", $a); Clock::freeze("2027-03-11 08:00:00");
  try { Interviews::cancel($app, $id, 0, $org); $stale = "cancelled"; } catch (DomainException $e) { $stale = $e->getMessage(); }
  $tell = Interviews::cancel($app, $id, 1, $org); $i = Interviews::find($db, $id);
  echo json_encode([$stale, $tell, $i["status"], $i["sequence"], $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ? AND kind = ?", ["interview:" . $id, "interview_cancelled"]),
    Interviews::upcomingFor($db, [$i["application_id"]])], JSON_UNESCAPED_UNICODE);' "$S6510_ID" "$S6510_ORG" "$S6510_MATE")" \
  '["Someone changed this interview meanwhile – check it and save again.",false,"cancelled",2,1,[]]'

expect "4.0.8 deletion: deleting the application takes its interviews, the people taking part and every bell entry about them" "$(app_db_php '
  use Kaleta\Core\Applications; [$app6510, $id] = array_map("intval", $a); Applications::delete($app, [$app6510], false);
  echo json_encode([(int) $db->value("SELECT COUNT(*) FROM {interviews} WHERE id = ?", [$id]), (int) $db->value("SELECT COUNT(*) FROM {interview_people} WHERE interview_id = ?", [$id]),
    (int) $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ?", ["interview:" . $id])]);' "$S6510_APP" "$S6510_ID")" \
  '[0,0,0]'

# the owner's decision (review of 4.0.8): a deleted application cancels its planned interview for the colleagues – a notice that
# outlives the interview, with its instant e-mail; never the one who deletes it, never the applicant, nothing for a cancelled or past one
S6510_MAIL=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_posta")
sq "UPDATE ka_uzivatele SET notify_email = 'instant' WHERE idu = $S6510_MATE" > /dev/null
expect "4.0.8 deletion: the colleagues of a planned interview are told it is cancelled – the start and position only, an e-mail too; the deleter and the applicant not" "$(app_db_php '
  use Kaleta\Core\{Applications, Clock, Inbox, Interviews}; [$org, $mate] = array_map("intval", $a); Clock::freeze("2027-05-03 09:00:00");
  $app->auth()->signInAs($db->one("SELECT * FROM {uzivatele} WHERE idu = ?", [$org]));
  $new = fn (): int => (int) $db->insert("applications", ["received_at" => "2027-05-01 10:00:00", "form" => "s6510-del", "source" => "s6510", "job_title" => "Welder S6510", "name" => "Viktor Applicant",
    "email" => "viktor-s6510@example.com", "data" => "[]", "status" => "reviewed", "status_at" => "2027-05-01 10:00:00", "last_activity_at" => "2027-05-01 10:00:00"]);
  [$ahead, $cancelled, $past] = [$new(), $new(), $new()];
  $i = Interviews::save($app, null, $ahead, ["starts_at" => "2027-05-12 10:30", "place" => "Room S6510"], [$org, $mate], null, $org)["id"];
  $c = Interviews::save($app, null, $cancelled, ["starts_at" => "2027-05-13 10:00", "place" => "Room S6510"], [$org, $mate], null, $org)["id"]; Interviews::cancel($app, $c, 0, $org);
  $db->run("INSERT INTO {interviews} (application_id, starts_at, ends_at, place, uid, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)", [$past, "2027-05-02 10:00:00", "2027-05-02 11:00:00", "Room S6510", "s6510past" . $past, Clock::now(), Clock::now()]);
  $db->run("INSERT INTO {interview_people} (interview_id, user_id) VALUES (?, ?)", [(int) $db->value("SELECT id FROM {interviews} WHERE application_id = ?", [$past]), $mate]);
  $since = (int) $db->value("SELECT IFNULL(MAX(id), 0) FROM {notifications}");
  Applications::delete($app, [$ahead, $cancelled, $past]);
  $bell = $db->all("SELECT user_id, kind, target, actor_name, excerpt FROM {notifications} WHERE id > ? ORDER BY id", [$since]);
  $note = Inbox::list($db, $mate)["rows"][0];
  echo json_encode([count($bell), (int) $bell[0]["user_id"] === $mate, $bell[0]["kind"], $bell[0]["target"], $bell[0]["actor_name"], $bell[0]["excerpt"], $db->value("SELECT COUNT(*) FROM {interviews} WHERE id = ?", [$i]),
    $note["place"]["path"] ?? null, Inbox::where($note["place"]) === Inbox::where(["kind" => "interview", "starts_at" => "2027-05-12 10:30:00", "title" => "Welder S6510"]), str_contains(json_encode($bell), "Viktor")], JSON_UNESCAPED_UNICODE);' "$S6510_ORG" "$S6510_MATE")" \
  '[1,true,"interview_removed","","Olga Planner","2027-05-12 10:30 Welder S6510",0,"admin.php?module=my_work",true,false]'
expect "4.0.8 deletion: … the colleague's e-mail names the start and the position, never the applicant or a link to the application" \
  "$(sq "SELECT CONCAT(COUNT(*), '|', MAX(predmet LIKE 'Cancelled: Interview on %10:30 · Welder S6510'), '|', MAX(telo LIKE '%Viktor%' OR telo LIKE '%module=applications%'), '|', MAX(telo LIKE '%the application was removed%')) FROM ka_posta WHERE idp > $S6510_MAIL AND komu = 'milan-s6510@example.com' AND predmet LIKE 'Cancelled: %'")" "1|1|0|1"
expect "4.0.8 deletion: a clean-up of Kaleta's own (the retention) tells everyone taking part, named as Kaleta" "$(app_db_php '
  use Kaleta\Core\{Applications, Clock, Interviews}; [$org, $mate] = array_map("intval", $a); Clock::freeze("2027-05-03 09:00:00");
  $app->auth()->signInAs($db->one("SELECT * FROM {uzivatele} WHERE idu = ?", [$org]));
  $id = (int) $db->insert("applications", ["received_at" => "2027-05-01 10:00:00", "form" => "s6510-del", "source" => "s6510", "job_title" => "", "name" => "Viktor Applicant",
    "email" => "viktor-s6510@example.com", "data" => "[]", "status" => "reviewed", "status_at" => "2027-05-01 10:00:00", "last_activity_at" => "2027-05-01 10:00:00"]);
  Interviews::save($app, null, $id, ["starts_at" => "2027-05-14 09:00", "place" => "Room S6510"], [$org, $mate], null, $org);
  $db->run("UPDATE {applications} SET status = ? WHERE id = ?", ["rejected", $id]); $since = (int) $db->value("SELECT IFNULL(MAX(id), 0) FROM {notifications}");
  Applications::delete($app, [$id], false);
  echo json_encode(array_map(fn (array $r): string => $r["user_id"] . ":" . $r["kind"] . ":" . $r["actor_name"] . ":" . $r["excerpt"], $db->all("SELECT user_id, kind, actor_name, excerpt FROM {notifications} WHERE id > ? ORDER BY user_id", [$since])));' "$S6510_ORG" "$S6510_MATE")" \
  "[\"$(( S6510_ORG < S6510_MATE ? S6510_ORG : S6510_MATE )):interview_removed::2027-05-14 09:00\",\"$(( S6510_ORG < S6510_MATE ? S6510_MATE : S6510_ORG )):interview_removed::2027-05-14 09:00\"]"
sq "UPDATE ka_uzivatele SET notify_email = 'off' WHERE idu = $S6510_MATE; DELETE FROM ka_posta WHERE idp > $S6510_MAIL" > /dev/null


# ---- review of 4.0.8: the seams between planning, the mail, moving back, retention and the bell, through the public entry points
# s6510_app <status> <received_at> [form] [source]: one more application of this section (job title Welder S6510, its own address)
s6510_app() { sq "INSERT INTO ka_applications (received_at, form, source, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('$2', '${3:-s6510-extra}', '${4:-s6510x}', 'Welder S6510', 'Viktor Applicant', 'viktor-s6510@example.com', '[]', '$1', '$2', '$2'); SELECT LAST_INSERT_ID()"; }
S6510_B=$(s6510_app reviewed '2027-03-20 10:00:00')

expect "4.0.8 review: adding a colleague in the same second as the planning saves (a change of colleagues alone changes no column); a double click plans it once" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$b, $org, $mate] = array_map("intval", $a); Clock::freeze("2027-04-01 09:00:00");
  $data = ["starts_at" => "2027-04-05 10:00", "minutes" => 60, "place" => "Room S6510"];
  $r = Interviews::save($app, null, $b, $data, [$org], null, $org);
  try { $two = Interviews::save($app, $r["id"], 0, [], [$org, $mate], 0, $org); $people = Interviews::find($db, $r["id"])["people"] === [$org, $mate]; } catch (DomainException $e) { $two = $e->getMessage(); $people = false; }
  $again = Interviews::save($app, null, $b, $data, [$org, $mate], null, $org);
  echo json_encode([is_array($two) ? $two["tell"] : $two, $people, $again["id"] === $r["id"], $again["tell"], (int) $db->value("SELECT COUNT(*) FROM {interviews} WHERE application_id = ?", [$b]),
    (int) $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ? AND user_id = ?", ["interview:" . $r["id"], $mate])], JSON_UNESCAPED_UNICODE);' "$S6510_B" "$S6510_ORG" "$S6510_MATE")" \
  '[false,true,true,true,1,1]'

expect "4.0.8 review: the night the clocks go back – a start or an end in the hour that occurs twice is refused, an hour later is fine" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$b, $org] = array_map("intval", $a); Clock::freeze("2027-10-20 09:00:00"); $out = [];
  foreach (["2027-10-31 01:30", "2027-10-31 02:30", "2027-10-31 03:00"] as $at) {
    try { $r = Interviews::save($app, null, $b, ["starts_at" => $at, "minutes" => 60, "place" => "Night S6510"], [$org], null, $org); $out[] = Interviews::find($db, $r["id"])["ends_at"]; } catch (DomainException $e) { $out[] = $e->getMessage(); }
  }
  echo json_encode($out, JSON_UNESCAPED_UNICODE);' "$S6510_B" "$S6510_ORG")" \
  '["This time occurs twice that night (the clocks go back) – choose another time.","This time occurs twice that night (the clocks go back) – choose another time.","2027-10-31 04:00:00"]'

S6510_C=$(s6510_app reviewed '2027-05-01 10:00:00'); S6510_D=$(s6510_app reviewed '2027-05-01 10:00:00')
expect "4.0.8 review: the reminder skips the planner who saved it inside the window, a blocked colleague and a rejected application; unblocked in time, the colleague gets it" "$(app_db_php '
  use Kaleta\Core\{Clock, Interviews}; [$c, $d, $org, $mate] = array_map("intval", $a); Clock::freeze("2027-05-10 08:00:00");
  $ic = Interviews::save($app, null, $c, ["starts_at" => "2027-05-11 10:00", "place" => "Room S6510"], [$org, $mate], null, $org)["id"];
  $id = Interviews::save($app, null, $d, ["starts_at" => "2027-05-11 13:00", "place" => "Room S6510"], [$mate], null, $org)["id"];
  $db->run("UPDATE {applications} SET status = ? WHERE id = ?", ["rejected", $d]); $db->run("UPDATE {uzivatele} SET blokovat = 1 WHERE idu = ?", [$mate]);
  $due = fn (): array => array_map("intval", array_column($db->all("SELECT user_id FROM {notifications} WHERE kind = ? AND target IN (?, ?) ORDER BY user_id", ["interview_due", "interview:" . $ic, "interview:" . $id]), "user_id"));
  Interviews::remind($app); $blocked = $due(); $db->run("UPDATE {uzivatele} SET blokovat = 0 WHERE idu = ?", [$mate]); Interviews::remind($app); $after = $due();
  echo json_encode([$blocked, $after === [$mate]]);' "$S6510_C" "$S6510_D" "$S6510_ORG" "$S6510_MATE")" \
  '[[],true]'

S6510_STAFF=$(sq "INSERT INTO ka_booking_services (name) VALUES ('Fitting S6510'); SET @s6510_service = LAST_INSERT_ID(); INSERT INTO ka_booking_staff (name, user_id) VALUES ('Olga S6510', $S6510_ORG); SELECT CONCAT(@s6510_service, ' ', LAST_INSERT_ID())")
expect "4.0.8 review: conflicts name a booking (only while Bookings is on) and an absence – who and when, never the customer or the reason" "$(app_db_php '
  use Kaleta\Core\{Absences, Clock, Extensions, Interviews}; [$org, $mate, $service, $staff] = array_map("intval", $a); Clock::freeze("2027-05-20 09:00:00"); $s = $app->settings();
  $db->insert("bookings", ["service_id" => $service, "staff_id" => $staff, "starts_at" => "2027-06-01 10:00:00", "ends_at" => "2027-06-01 11:00:00", "name" => "Customer S6510", "status" => "confirmed", "token_hash" => hash("sha256", "s6510"), "created_at" => Clock::now()]);
  Absences::add($db, $mate, "2027-06-01", "2027-06-01", null, "holiday", $org); $before = Extensions::enabled($s);
  Extensions::save($s, array_values(array_diff($before, ["bookings"]))); $off = Interviews::conflicts($app, [$org, $mate], "2027-06-01 10:30:00", "2027-06-01 11:30:00");
  Extensions::save($s, [...$before, "bookings"]); $on = Interviews::conflicts($app, [$org, $mate], "2027-06-01 10:30:00", "2027-06-01 11:30:00"); Extensions::save($s, $before);
  echo json_encode([$off, $on, str_contains(json_encode($on), "Customer") || str_contains(json_encode($on), "oliday")], JSON_UNESCAPED_UNICODE);' "$S6510_ORG" "$S6510_MATE" $S6510_STAFF)" \
  '[["Milan Foreman is away that day."],["Olga Planner has a booking then (10:00–11:00).","Milan Foreman is away that day."],false]'
sq "DELETE FROM ka_bookings WHERE name = 'Customer S6510'; DELETE FROM ka_booking_staff WHERE name = 'Olga S6510'; DELETE FROM ka_booking_services WHERE name = 'Fitting S6510'; DELETE FROM ka_absences WHERE user_id = $S6510_MATE" > /dev/null

expect "4.0.8 review: the applicant's own export lists the interviews – when, where, planned, the number of colleagues, no names" "$(app_db_php '
  use Kaleta\Core\Applications; $c = (int) $a[0]; $mine = array_values(array_filter(Applications::ofEmail($app, "viktor-s6510@example.com"), fn (array $x): bool => (int) ($x["id"] ?? 0) === $c))[0] ?? [];
  $i = $mine["interviews"] ?? []; echo json_encode([count($i), $i[0]["starts_at"] ?? null, $i[0]["place"] ?? null, $i[0]["status"] ?? null, $i[0]["colleagues"] ?? null, str_contains(json_encode($i), "Olga") || str_contains(json_encode($i), "Milan")]);' "$S6510_C")" \
  '[1,"2027-05-11 10:00:00","Room S6510","planned",2,false]'

# moving back to Enquiries: one with an interview ahead stays, one with a past interview moves and its bell entries go, one whose move rolls back keeps them
S6510_E=$(s6510_app reviewed '2027-06-20 10:00:00' s6510-move s6510m); S6510_F=$(s6510_app reviewed '2027-06-20 10:00:00' s6510-move s6510m); S6510_G=$(s6510_app reviewed '2027-06-20 10:00:00' s6510-move s6510m)
s6510_past() { sq "INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, uid, created_at, updated_at) VALUES ($1, '2027-06-21 10:00:00', '2027-06-21 11:00:00', 'Room S6510', LEFT(SHA2(CONCAT('s6510', RAND()), 256), 32), '2027-06-20 10:00:00', '2027-06-20 10:00:00'); SET @s6510_i = LAST_INSERT_ID();
  INSERT INTO ka_notifications (user_id, kind, target, actor_name, excerpt, created_at) VALUES ($S6510_MATE, 'interview_added', CONCAT('interview:', @s6510_i), 'Olga Planner', '', '$(site_time)'); SELECT @s6510_i"; }
S6510_FI=$(s6510_past "$S6510_F"); S6510_GI=$(s6510_past "$S6510_G")
# the delete of G fails inside the move's transaction (a scalar subquery of two rows), every other delete passes
sq "CREATE TRIGGER ka_s6510_stop BEFORE DELETE ON ka_applications FOR EACH ROW SET @s6510_stop = (SELECT 1 FROM (SELECT 1 AS x UNION ALL SELECT 2) t WHERE OLD.id = $S6510_G)" > /dev/null
expect "4.0.8 review: moving back keeps the one with an interview ahead, moves the one with a past interview without its bell entries, a rolled-back move keeps them" "$(app_db_php '
  use Kaleta\Core\{ApplicationMove, Clock, Interviews}; [$e, $f, $g, $fi, $gi, $org] = array_map("intval", $a); Clock::freeze("2027-06-24 09:00:00");
  Interviews::save($app, null, $e, ["starts_at" => "2027-06-28 10:00", "place" => "Room S6510"], [$org], null, $org); $r = ApplicationMove::toEnquiries($app, "s6510-move", "s6510m");
  $left = array_map("intval", array_column($db->all("SELECT id FROM {applications} WHERE form = ? ORDER BY id", ["s6510-move"]), "id"));
  $bell = fn (int $i): int => (int) $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ?", ["interview:" . $i]);
  echo json_encode([$r["moved"], $r["skipped"], $r["kept"], $r["interviews"], $left === [$e, $g], $bell($fi), $bell($gi)]);' "$S6510_E" "$S6510_F" "$S6510_G" "$S6510_FI" "$S6510_GI" "$S6510_ORG")" \
  '[1,1,0,1,true,0,1]'
sq "DROP TRIGGER ka_s6510_stop; DELETE FROM ka_comments WHERE target IN (SELECT CONCAT('enquiry:', idp) FROM ka_poptavky WHERE formular = 's6510-move'); DELETE FROM ka_poptavky WHERE formular = 's6510-move'" > /dev/null

# retention: an old undecided application with an interview ahead is kept, one without goes (the other old rows of the suite are parked meanwhile)
S6510_H=$(s6510_app reviewed '2020-01-06 10:00:00' s6510-old); S6510_J=$(s6510_app reviewed '2020-01-06 10:00:00' s6510-old)
S6510_LOG=$(sq "SELECT IFNULL(MAX(idp), 0) FROM ka_protokol"); S6510_EVENT=$(sq "SELECT IFNULL(MAX(id), 0) FROM ka_events")
sq "INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, uid, created_at, updated_at) VALUES ($S6510_H, '$(site_time '+10 days' 'Y-m-d 10:00:00')', '$(site_time '+10 days' 'Y-m-d 11:00:00')', 'Room S6510', LEFT(SHA2(CONCAT('s6510', RAND()), 256), 32), '$(site_time)', '$(site_time)');
  DROP TABLE IF EXISTS ka_s6510_park, ka_s6510_set; CREATE TABLE ka_s6510_set AS SELECT * FROM ka_nastaveni WHERE promenna = 'applications_months';
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('applications_months', '12');
  CREATE TABLE ka_s6510_park AS SELECT id, decided_at, last_activity_at FROM ka_applications WHERE COALESCE(decided_at, last_activity_at) < '$(site_time '-11 months')' AND id NOT IN ($S6510_H, $S6510_J);
  UPDATE ka_applications a JOIN ka_s6510_park p ON p.id = a.id SET a.decided_at = IF(a.decided_at IS NULL, NULL, '$(site_time)'), a.last_activity_at = '$(site_time)'" > /dev/null
expect "4.0.8 review: retention keeps an old undecided application with an interview ahead, deletes the one without" "$(app_db_php 'echo Kaleta\Core\ApplicationRetention::purge($app);')|$(sq "SELECT GROUP_CONCAT(id ORDER BY id) FROM ka_applications WHERE form = 's6510-old'")" "1|$S6510_H"
sq "UPDATE ka_applications a JOIN ka_s6510_park p ON p.id = a.id SET a.decided_at = p.decided_at, a.last_activity_at = p.last_activity_at;
  DELETE FROM ka_nastaveni WHERE promenna = 'applications_months'; INSERT INTO ka_nastaveni SELECT * FROM ka_s6510_set; DROP TABLE ka_s6510_park, ka_s6510_set;
  DELETE FROM ka_protokol WHERE idp > $S6510_LOG; DELETE FROM ka_events WHERE id > $S6510_EVENT" > /dev/null

expect "4.0.8 review: the bell's clean-up drops entries about an interview that no longer exists, keeps the others" "$(app_db_php '
  use Kaleta\Core\Inbox; [$mate, $c] = array_map("intval", $a); $live = (int) $db->value("SELECT id FROM {interviews} WHERE application_id = ?", [$c]);
  foreach ([2147480001, $live] as $i) { $db->insert("notifications", ["user_id" => $mate, "kind" => "interview_added", "target" => "interview:" . $i, "actor_name" => "Olga Planner", "excerpt" => "", "created_at" => Kaleta\Core\Clock::now()]); }
  Inbox::purge($db); echo json_encode([(int) $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ?", ["interview:2147480001"]), (int) $db->value("SELECT COUNT(*) FROM {notifications} WHERE target = ? AND kind = ?", ["interview:" . $live, "interview_added"]) > 0]);' "$S6510_MATE" "$S6510_C")" \
  '[0,true]'
sq "DELETE FROM ka_applications WHERE email = 'viktor-s6510@example.com'" > /dev/null

sq "DELETE FROM ka_applications WHERE id = $S6510_APP; DELETE FROM ka_notifications WHERE user_id IN ($S6510_ORG, $S6510_MATE, $S6510_GONE); DELETE FROM ka_protokol WHERE kdo IN ($S6510_ORG, $S6510_MATE); DELETE FROM ka_uzivatele WHERE idu IN ($S6510_ORG, $S6510_MATE, $S6510_GONE)" > /dev/null
app_db_php '$app->settings()->set("extensions", $a[0]);' "$S6510_EXT" > /dev/null
