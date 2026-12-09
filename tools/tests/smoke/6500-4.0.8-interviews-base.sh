echo "== 4.0.8 interviews: the reads on the real tables, the rows go with their application"
S6500_APP=$(sq "INSERT INTO ka_applications (received_at, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('$(site_time)', 'Welder S6500', 'Olivia S6500', 'olivia-s6500@example.com', '[]', 'invited', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()")
S6500_ID=$(sq "INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, uid, created_at, updated_at) VALUES ($S6500_APP, '2099-01-12 10:00:00', '2099-01-12 11:00:00', 'Office', LEFT(SHA2('s6500', 256), 32), '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID()")
sq "INSERT INTO ka_interview_people (interview_id, user_id) VALUES ($S6500_ID, 986500), ($S6500_ID, 986501)" > /dev/null
expect "4.0.8 interviews: of, find, between and forUser read the interview; a colleague without the section gets no applicant" "$(app_db_php '
  use Kaleta\Core\Interviews; $id = (int) $a[0]; $one = Interviews::find($db, $id); $blind = Interviews::forUser($db, 986501, false);
  echo json_encode([$one["name"], $one["people"], $one["known_sequence"], $one["told_count"], Kaleta\Core\InterviewMail::kind($one), array_column(Interviews::of($db, $one["application_id"]), "id") === [$id],
    array_column(Interviews::between($db, "2099-01-12", "2099-01-13", "none", 986500), "id") === [$id], Interviews::between($db, "2099-01-13", "2099-01-14"),
    Interviews::forUser($db, 986501, true)[0]["name"], count($blind), str_contains(json_encode($blind), "livia")]);' "$S6500_ID")" \
  '["Olivia S6500",[986500,986501],null,0,"invitation",true,true,[],"Olivia S6500",1,false]'
sq "DELETE FROM ka_applications WHERE id = $S6500_APP" > /dev/null
expect "4.0.8 interviews: deleting the application alone (as 4.0.7 does) leaves no interview and nobody taking part" \
  "$(sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_interviews WHERE id = $S6500_ID), '|', (SELECT COUNT(*) FROM ka_interview_people WHERE interview_id = $S6500_ID))")" "0|0"
