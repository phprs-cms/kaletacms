echo "== 4.1.6: the heartbeat reports a failed update only while nothing newer says otherwise"
S6971_KEEP=$(sq "SELECT COALESCE(MAX(id), 0) FROM ka_events")
sq "CREATE TABLE ka_s6971 AS SELECT * FROM ka_events WHERE type LIKE 'update.%'; DELETE FROM ka_events WHERE type LIKE 'update.%'" > /dev/null
# s6971_event <type> <version>: one event as Core\Updater records it; s6971_problem: what the console would read
s6971_event() { app_php 'Kaleta\Core\Events::record($app->db(), $argv[1], "info", "S6971 " . $argv[1], ["version" => $argv[2] === "this" ? KALETA_VERSION : $argv[2]]);' "$1" "$2"; }
s6971_problem() { app_php 'echo Kaleta\Fleet\Heartbeat::build($app)["update_problem"] ?? "none";'; }
s6971_event update.rolled_back 99.0.1
expect "4.1.6: an update that was rolled back is a problem" "$(s6971_problem)" "S6971 update.rolled_back"
s6971_event update.applied 99.0.1
expect "4.1.6: … until the next try installs it" "$(s6971_problem)" "none"
s6971_event update.failed 99.0.2
expect "4.1.6: a later failure is a problem again" "$(s6971_problem)" "S6971 update.failed"
sq "DELETE FROM ka_events WHERE type = 'update.failed'" > /dev/null; s6971_event update.failed this
expect "4.1.6: a failure of the version the site runs by now (uploaded over FTP) is none" "$(s6971_problem)" "none"
sq "DELETE FROM ka_events WHERE id > $S6971_KEEP AND type LIKE 'update.%'; INSERT INTO ka_events SELECT * FROM ka_s6971; DROP TABLE ka_s6971" > /dev/null
