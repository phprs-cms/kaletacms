echo "== 4.1.6: a daily clean-up that failed is not called working by the visits that skip it"
# a site without cron: the consents (a view whose table is gone, MySQL 1356) break the retention of every visit's clean-up
background_jobs hold
sq "CREATE TABLE ka_s6973 AS SELECT promenna, hodnota FROM ka_nastaveni WHERE promenna IN ('data_cleanup', 'cookies_months'); UPDATE ka_nastaveni SET hodnota = '0' WHERE promenna = 'data_cleanup'; DELETE FROM ka_jobs WHERE name = 'cleanup'" > /dev/null
sq "RENAME TABLE ka_souhlasy TO ka_s6973_consents; CREATE TABLE ka_s6973_gone (cas DATETIME); CREATE VIEW ka_souhlasy AS SELECT cas FROM ka_s6973_gone; DROP TABLE ka_s6973_gone" > /dev/null
s6973_visit() { app_php '$r = (new ReflectionMethod(Kaleta\Core\Scheduler::class, "runOne"))->invoke(null, $app, "cleanup", Kaleta\Core\Scheduler::jobs()["cleanup"][3], "visit", (int) $app->db()->value("SELECT failures FROM {jobs} WHERE name = ?", ["cleanup"])); echo str_starts_with($r, "error") ? "error" : $r;'; }
s6973_job() { sq "SELECT CONCAT(failures, '|', last_error LIKE '%1356%', '|', last_ok IS NULL) FROM ka_jobs WHERE name = 'cleanup'"; }
s6973_hour() { sq "UPDATE ka_nastaveni SET hodnota = CONCAT(LEFT(hodnota, 10) - 3601, SUBSTRING(hodnota, 11)) WHERE promenna = 'data_cleanup'" > /dev/null; }
expect "4.1.6: the clean-up fails; the next visits skip it and leave it failed" "$(s6973_visit)|$(s6973_job)|$(s6973_visit)|$(s6973_visit)|$(s6973_job)" "error|1|1|1|failed last time, not due yet|failed last time, not due yet|1|1|1"
s6973_hour; S6973_A="$(s6973_visit)|$(s6973_job)"; s6973_hour
expect "4.1.6: it is tried again after an hour – the third failure in a row raises the alert" \
  "$S6973_A|$(s6973_visit)|$(s6973_job)|$(sq "SELECT COUNT(*) FROM ka_events WHERE type = 'task.failed' AND data LIKE '%cleanup%'")" "error|2|1|1|error|3|1|1|1"
sq "DROP VIEW ka_souhlasy; RENAME TABLE ka_s6973_consents TO ka_souhlasy" > /dev/null; s6973_hour
expect "4.1.6: once it works, the job works, and the visits of the day after it too" "$(s6973_visit)|$(s6973_job)|$(s6973_visit)|$(s6973_job)" "ok|0|0|0|ok|0|0|0"
sq "UPDATE ka_nastaveni n JOIN ka_s6973 s ON s.promenna = n.promenna SET n.hodnota = s.hodnota; DROP TABLE ka_s6973; DELETE FROM ka_events WHERE type LIKE 'task.%' AND data LIKE '%cleanup%'" > /dev/null
php -r '$f = $argv[1]; file_put_contents($f, implode("", array_filter(file($f) ?: [], fn ($r) => !str_contains($r, "General error: 1356"))));' -- "$WORK/web/storage/log/chyby.log"
background_jobs resume
