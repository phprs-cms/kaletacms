echo "== 4.1.5: what visitors send brings the daily backup; a blueprint of a site with a deleted fact can be applied"
S3_PORT=$((PORT + 5)); S3="http://127.0.0.1:$S3_PORT"; S3_DB="${DB_NAME}_s333"; S3_JAR="$WORK/cookies-s333.txt"; S3_TOKEN="kaleta_$(printf 'c%.0s' $(seq 1 48))"
[ -d "$WORK/web333" ] || { mkdir "$WORK/web333"; (cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' s; do if [ -e "$s" ]; then printf '%s\0' "$s"; fi; done | tar --null -T - -cf - | tar -xf - -C "$WORK/web333"); }
mkdir -p "$WORK/web333/media" "$WORK/web333/storage/log" "$WORK/web333/storage/cache" "$WORK/web333/storage/import"; rm -f "$WORK/web333/storage/log/chyby.log"
s3_install firemni
kill "$S3_PID" 2>/dev/null || true; wait "$S3_PID" 2>/dev/null || true; S3_PID= # only the code below runs: no background job makes a backup
# b415 <SQL>: the last backup is three days old, nothing is in the change log, then the SQL; prints how many backups createAutomatic made
b415() { (cd "$WORK/web333" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); use Kaleta\Core\Backup; $db = $app->db();
  $app->settings()->set("auto_backups", "1"); foreach (Backup::listAll() as $b) { unlink(Backup::FOLDER . "/" . $b["soubor"]); }
  touch(Backup::FOLDER . "/" . Backup::create($db, "auto"), time() - 3 * 86400); clearstatcache();
  foreach (["protokol", "poptavky", "preorders", "bookings", "applications", "odberatele", "whistleblowing_messages", "whistleblowing_cases", "testimonial_requests"] as $t) { $db->run("DELETE FROM {" . $t . "}"); }
  if ($argv[1] !== "") { $db->run($argv[1]); } Backup::createAutomatic($db, $app->settings()); clearstatcache(); echo count(Backup::listAll()) - 1;' -- "$1"); }
B415_OLD="NOW() - INTERVAL 5 DAY"
B415_BOOKING="INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, token_hash, created_at, cancelled_at) VALUES (1, 1, NOW(), NOW(), 'x', "
B415_SUBSCRIBER="INSERT INTO ka_odberatele (email, token, datum, potvrzeno) VALUES ('a@example.com', 'x', "
expect "4.1.5 backup: nothing new and only older rows make no backup before the week is over" "$(b415 "")$(b415 "$B415_BOOKING $B415_OLD, NULL)")$(b415 "$B415_SUBSCRIBER $B415_OLD, $B415_OLD)")" "000"
expect "4.1.5 backup: a booking, its cancellation, a job application, a sign-up and its confirmation, a report, the reporter's message and a testimonial each bring the daily backup" \
  "$(b415 "$B415_BOOKING NOW(), NULL)")$(b415 "$B415_BOOKING $B415_OLD, NOW())")$(b415 "INSERT INTO ka_applications (received_at, data, status_at, last_activity_at) VALUES (NOW(), '[]', NOW(), NOW())")$(b415 "$B415_SUBSCRIBER NOW(), NULL)")$(b415 "$B415_SUBSCRIBER $B415_OLD, NOW())")$(b415 "INSERT INTO ka_whistleblowing_cases (number, created_at, feedback_due, text, code_hash) VALUES ('2026-6911', NOW(), NOW(), 'x', 'x')")$(b415 "INSERT INTO ka_whistleblowing_messages (case_id, sender, text, created_at) VALUES (1, 'reporter', 'x', NOW())")$(b415 "INSERT INTO ka_testimonial_requests (token_hash, created_at, expires_at, used_at) VALUES ('x', $B415_OLD, NOW(), NOW())")" "11111111"
expect "4.1.5 backup: a pre-order and its cancellation too" \
  "$(b415 "INSERT INTO ka_preorders (pickup_day, pickup_time, name, token_hash, created_at, updated_at) VALUES (CURDATE(), '11:00', 'x', 'x', NOW(), NOW())")$(b415 "INSERT INTO ka_preorders (pickup_day, pickup_time, name, token_hash, created_at, updated_at, cancelled_at) VALUES (CURDATE(), '11:00', 'x', 'x', $B415_OLD, NOW(), NOW())")" "11"

expect "4.1.5 blueprint: the site as a blueprint leaves out the questions and checks of a deleted fact, keeps the others and can be applied" \
  "$(cd "$WORK/web333" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); use Kaleta\Core\Blueprint;
    [$m, $e] = Blueprint::sanitize(["kaleta_blueprint" => 1, "key" => "bp6911", "name" => "Test", "presets" => [], "facts" => [["key" => "insurers", "label" => "Insurers"], ["key" => "founded", "label" => "Founded", "type" => "year"]],
      "questions" => [["question" => "Which?", "fact" => "insurers"], ["question" => "When?", "fact" => "founded"]],
      "audit" => [["check" => "fact", "fact" => "insurers", "message" => "a"], ["check" => "fact", "fact" => "founded", "message" => "b"], ["check" => "fact", "fact" => "company_phone", "message" => "c"], ["check" => "setting", "setting" => "company_hours", "message" => "d"]]]);
    Blueprint::apply($app, $m ?? exit(json_encode($e))); Kaleta\Core\Facts::delete($app, "insurers");
    [$x, $errors] = Blueprint::sanitize(json_decode((string) json_encode(Blueprint::export($app, "next6911", "Next")), true));
    echo json_encode([$errors, array_column($x["questions"] ?? [], "fact"), array_map(fn ($r) => $r["fact"] ?? $r["check"], $x["audit"] ?? [])]);')" '[[],["founded"],["founded","company_phone","setting"]]'
[ -s "$WORK/web333/storage/log/chyby.log" ] && { echo "  CHYBA  errors on the second site:"; cat "$WORK/web333/storage/log/chyby.log"; ERRORS=$((ERRORS+1)); }
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$S3_DB\`"
