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

expect "4.0.8 moving back to Enquiries: an application with an interview ahead stays (counted as kept); still planned is said after a decision" "$(app_db_php '
  use Kaleta\Core\{ApplicationMove, Clock, Interviews}; $app6510 = (int) $a[0]; Clock::freeze("2027-03-11 08:00:00"); $p = ApplicationMove::backPreview($app, "s6510-form", "s6510", false);
  echo json_encode([$p["total"], $p["move"], $p["kept"], Interviews::upcomingFor($db, [$app6510]), str_contains(Interviews::stillPlannedText($db, [$app6510]), "still planned"), Interviews::stillPlannedText($db, [$app6510 + 100000])]);' "$S6510_APP")" \
  "[1,0,1,{\"$S6510_APP\":\"2027-03-12 14:00:00\"},true,\"\"]"

expect "4.0.8 retention: an undecided application with an interview ahead is filtered out before the warning and the deletion" \
  "$(grep -c 'Interviews::upcomingFor($db, array_map(fn (array $r): int => (int) $r\[.id.\], array_filter($rows' "$WORK/web/system/src/Core/ApplicationRetention.php")" "1"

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

sq "DELETE FROM ka_applications WHERE id = $S6510_APP; DELETE FROM ka_notifications WHERE user_id IN ($S6510_ORG, $S6510_MATE, $S6510_GONE); DELETE FROM ka_protokol WHERE kdo IN ($S6510_ORG, $S6510_MATE); DELETE FROM ka_uzivatele WHERE idu IN ($S6510_ORG, $S6510_MATE, $S6510_GONE)" > /dev/null
app_db_php '$app->settings()->set("extensions", $a[0]);' "$S6510_EXT" > /dev/null
