echo "== 4.1.4: applications past a shorter period are counted the way the clean-up deletes them"
S6893_USER=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
S6893_EXT=$(setting_or_empty extensions)
app_db_php '$s = $app->settings(); Kaleta\Core\Extensions::save($s, [...Kaleta\Core\Extensions::enabled($s), "applications"]);' > /dev/null
s6893_app() { sq "INSERT INTO ka_applications (received_at, form, source, job_title, name, email, data, status, status_at, decided_at, last_activity_at) VALUES ('2020-01-01 10:00:00', 's6893', 's6893', 'S6893', 'S6893', '$1@example.com', '[]', '$2', '2020-01-01 10:00:00', $3, '2020-01-01 10:00:00'); SELECT LAST_INSERT_ID()"; }
s6893_count() { app_db_php 'echo Kaleta\Core\Retention::pastLimit($db, $app->settings(), "applications", 24);'; }
S6893_BEFORE=$(s6893_count)
S6893_A=$(s6893_app s6893-waiting reviewed NULL); S6893_B=$(s6893_app s6893-ahead reviewed NULL); S6893_C=$(s6893_app s6893-decided rejected "'2020-01-01 10:00:00'")
for S6893_ID in "$S6893_B" "$S6893_C"; do
  sq "INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, status, uid, created_by, created_at, updated_at) VALUES ($S6893_ID, '2099-01-01 10:00:00', '2099-01-01 11:00:00', 'Room', 'planned', '$(printf %032d "$S6893_ID")', $S6893_USER, '$(site_time)', '$(site_time)')" > /dev/null
done
expect "4.1.4 records past the new limit: an undecided application with an interview ahead is not counted, a decided one is" "$(($(s6893_count) - S6893_BEFORE))" "2"
curl -s -b "$JAR" -o "$WORK/response" "$B/admin.php?module=settings&tab=cookies"
expect "4.1.4 the period of applications says so" "$(response_has data-retention-interviews)" "1"
expect "4.1.4 and the record of processing too" "$(app_db_php 'echo (int) in_array(t("An undecided application with an interview ahead is not deleted before the interview."), array_merge(...array_column(Kaleta\Core\Privacy::processingRecord($app), "lines")), true);')" "1"
sq "DELETE FROM ka_interviews WHERE application_id IN ($S6893_B, $S6893_C); DELETE FROM ka_applications WHERE source = 's6893'" > /dev/null
setting extensions "$S6893_EXT"
