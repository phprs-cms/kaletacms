echo "== 4.0.11: a database failure behind an old guard shows – logged on a status read, an error everywhere else"
# the guards "before the N.N migration" of the administration, the Claude tools and the background jobs no longer read a
# real database error – here a view whose table is gone (MySQL/MariaDB 1356) in the place of a baseline table – as "nothing"
background_jobs hold; background_jobs settle # the jobs after a response would fail on the broken tables too – and a pass still running must not log into the counts below
g11_code() { curl -s -b "$JAR" -o "$WORK/g11.html" -w '%{http_code}' "$B/$1"; }
# g11_mcp <tool> <arguments>: the HTTP status of the call (the body in $WORK/response); a tool with the two-step confirmation
# (erase_personal_data) is repeated with its code, as mcp_call does
g11_mcp() {
  local code body=$2 confirm
  code=$(curl -s -o "$WORK/response" -w '%{http_code}' -X POST "$B/mcp" -H "Authorization: Bearer $API_TOKEN" -H 'Content-Type: application/json' \
    --data-binary "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$1\",\"arguments\":$body}}")
  if [ "$code" = 200 ] && grep -q confirmation_required "$WORK/response"; then
    confirm=$(php -r '$r = json_decode((string) file_get_contents($argv[1]), true); echo json_decode((string) ($r["result"]["content"][0]["text"] ?? "{}"), true)["confirmation"] ?? "";' -- "$WORK/response")
    body=$(php -r 'echo json_encode(((array) json_decode($argv[1], true)) + ["confirmation" => $argv[2]], JSON_UNESCAPED_SLASHES);' -- "$body" "$confirm")
    code=$(curl -s -o "$WORK/response" -w '%{http_code}' -X POST "$B/mcp" -H "Authorization: Bearer $API_TOKEN" -H 'Content-Type: application/json' \
      --data-binary "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$1\",\"arguments\":$body}}")
  fi
  echo "$code"
}
g11_logged() { echo $(( $(grep -c 'General error: 1356' "$WORK/web/storage/log/chyby.log" || true) - G11_LOGGED )); }
g11_break() { sq "RENAME TABLE ka_$1 TO ka_g11_$1; CREATE TABLE ka_g11_gone (id INT); CREATE VIEW ka_$1 AS SELECT id FROM ka_g11_gone; DROP TABLE ka_g11_gone" > /dev/null; G11_LOGGED=0; G11_LOGGED=$(g11_logged); }
g11_mend() { sq "DROP VIEW ka_$1; RENAME TABLE ka_g11_$1 TO ka_$1" > /dev/null; }
G11_FEATURES=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +claude +bookings

# a status read on the dashboard (the Claude connection): the page stays, the error is one line of the log
g11_break oauth_rotated
expect "4.0.11: with the refresh records of Claude broken the dashboard still opens and the failure is one line of the error log" "$(g11_code 'admin.php')|$(g11_logged)" "200|1"
g11_mend oauth_rotated
g11_break agent_schedules
expect "4.0.11: … with the schedules broken the dashboard and Requests still open (the connection status and the Ask Claude card log it)" \
  "$(g11_code 'admin.php')|$(g11_code 'admin.php?module=requests')|$( [ "$(g11_logged)" -ge 2 ] && echo logged)" "200|200|logged"
g11_mend agent_schedules

# the notebook of Claude is data: an error, never "no notes"
g11_break notebook
expect "4.0.11: with the notebook broken read_notebook answers an error, never an empty notebook, and site_info still opens the conversation" \
  "$(g11_mcp read_notebook '{}')|$(grep -c '"count' "$WORK/response" || true)|$(g11_mcp site_info '{}')" "500|0|200"
g11_mend notebook
expect "4.0.11: … mended, both answer again" "$(g11_mcp read_notebook '{}')|$(g11_mcp site_info '{}')" "200|200"

# the personal data of a person: a failing search of the bookings stops the erasure, it never reports success without them
sq "INSERT INTO ka_poptavky (datum, formular, email, data) VALUES ('$(site_time)', 'G11', 'g11.person@example.com', '[[\"Name\",\"G11 Person\"]]')" > /dev/null
g11_break bookings
expect "4.0.11: with the bookings broken find_personal_data and erase_personal_data answer an error – the enquiry of the person is still there, nothing was reported erased" \
  "$(g11_mcp find_personal_data '{"email":"g11.person@example.com"}')|$(g11_mcp erase_personal_data '{"email":"g11.person@example.com","confirm":true}')|$(grep -c 'erased' "$WORK/response" || true)|$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE formular = 'G11'")" \
  "500|500|0|1"

# a background job: the reminder job fails and System status lists it, the next healthy run clears it
G11_JOB=$(app_php '$m = new ReflectionMethod(Kaleta\Core\Scheduler::class, "runOne"); echo $m->invoke(null, $app, "booking_reminders", Kaleta\Core\Scheduler::jobs()["booking_reminders"][3], "cron", 0);')
expect "4.0.11: … the booking reminder job is recorded as failed, with its error (it used to read as skipped)" \
  "${G11_JOB:0:7}|$(sq "SELECT failures >= 1 AND last_error <> '' FROM ka_jobs WHERE name = 'booking_reminders'")" "error: |1"
# … the retention clean-up of the bookings fails its job the same way (Notifications::runEach logs the step and rethrows)
G11_MONTHS=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'enquiries_months'")
setting enquiries_months 24
expect "4.0.11: … the retention clean-up of the bookings fails its step and the error is logged (it used to read as nothing to delete)" \
  "$(app_php 'try { Kaleta\Core\Notifications::runEach(["bookings" => fn () => Kaleta\Core\Booking::purge($app)]); echo "done"; } catch (Throwable $e) { echo "thrown"; }')|$( [ "$(g11_logged)" -ge 1 ] && echo logged)" "thrown|logged"
if [ -n "$G11_MONTHS" ]; then setting enquiries_months "$G11_MONTHS"; else sq "DELETE FROM ka_nastaveni WHERE promenna = 'enquiries_months'" > /dev/null; fi
g11_mend bookings
G11_JOB=$(app_php '$m = new ReflectionMethod(Kaleta\Core\Scheduler::class, "runOne"); echo $m->invoke(null, $app, "booking_reminders", Kaleta\Core\Scheduler::jobs()["booking_reminders"][3], "cron", 1);')
[ "${G11_JOB:0:5}" != "error" ] && [ "$(sq "SELECT failures FROM ka_jobs WHERE name = 'booking_reminders'")" = 0 ] \
  && echo "  ok     4.0.11: … mended, the next run of the reminder job works and clears the failure" || { echo "  CHYBA  4.0.11: the mended reminder job: $G11_JOB"; ERRORS=$((ERRORS+1)); }
# … and a table that is really missing (a half-restored database) still lets the other sources be found and erased
sq "RENAME TABLE ka_bookings TO ka_g11_bookings" > /dev/null
expect "4.0.11: … with the bookings table missing the person is still found and erased" \
  "$(g11_mcp find_personal_data '{"email":"g11.person@example.com"}')|$(g11_mcp erase_personal_data '{"email":"g11.person@example.com","confirm":true}')|$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE formular = 'G11'")" "200|200|0"
sq "RENAME TABLE ka_g11_bookings TO ka_bookings" > /dev/null

# the announcement of a published news item: failing post drafts are logged, the item is still marked announced
sq "INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, datum, visible) SELECT 'g11-announced', 'G11 announced', '', '', MIN(idt), '$(site_time '-1 minute')', 1 FROM ka_kategorie" > /dev/null
G11_HOOK=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'webhook_url'")
setting webhook_url 'https://g11.example.invalid/hook' # only stored here: the calls after a response are held and the rows deleted below
g11_break social_drafts
G11_RUN=$(app_php 'try { Kaleta\Core\Notifications::process($app); echo "done"; } catch (Throwable $e) { echo "thrown: " . $e->getMessage(); }')
expect "4.0.11: with the post drafts broken the announcement of a news item still completes – marked announced, its webhook call stored – and the failure logged" \
  "$G11_RUN|$(sq "SELECT oznameno IS NOT NULL FROM ka_novinky WHERE seo_link = 'g11-announced'")|$(sq "SELECT COUNT(*) FROM ka_webhook_deliveries WHERE event = 'novinka_vydana' AND url LIKE 'https://g11.%' AND body LIKE '%G11 announced%'")|$( [ "$(g11_logged)" -ge 1 ] && echo logged)" "done|1|1|logged"
sq "DELETE FROM ka_webhook_deliveries WHERE url LIKE 'https://g11.%'" > /dev/null
setting webhook_url "$G11_HOOK"
# … and the edit form of that published news item still opens; making its drafts fails into the log
G11_BEFORE=$(g11_logged)
expect "4.0.11: … the edit form of the published news item still opens and the failure of its drafts is logged" \
  "$(g11_code "admin.php?module=news&action=edit&id=$(sq "SELECT idc FROM ka_novinky WHERE seo_link = 'g11-announced'")")|$( [ "$(g11_logged)" -gt "$G11_BEFORE" ] && echo logged)" "200|logged"
g11_mend social_drafts
sq "DELETE FROM ka_novinky WHERE seo_link = 'g11-announced'" > /dev/null

php -r '$f = $argv[1]; file_put_contents($f, implode("", array_filter(file($f) ?: [], fn ($r) => !str_contains($r, "General error: 1356"))));' -- "$WORK/web/storage/log/chyby.log"
features --exact "$G11_FEATURES"
background_jobs resume
