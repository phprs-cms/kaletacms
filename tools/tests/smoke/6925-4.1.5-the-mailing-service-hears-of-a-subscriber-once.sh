echo "== 4.1.5: two runs of the mailing-service queue at the same time tell the service about each subscriber once"
F6925_EXT=$(setting_stored extensions); features +newsletter; background_jobs hold
F6925_PORT=$((PORT + 2)); mkdir -p "$WORK/f6925"
cat > "$WORK/f6925/router.php" <<'PHP'
<?php
if ($_SERVER['REQUEST_URI'] === '/_up') { return true; }
file_put_contents(__DIR__ . '/calls.log', (json_decode((string) file_get_contents('php://input'), true)['email'] ?? '?') . "\n", FILE_APPEND);
usleep(700000);
echo '{}';
PHP
(cd "$WORK/f6925" && exec php -S "127.0.0.1:$F6925_PORT" router.php > /dev/null 2>&1) & F6925_PID=$!
for _ in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$F6925_PORT/_up" && break; sleep 0.2; done
setting newsletter_service webhook; setting newsletter_webhook https://hook.example.com/f6925; setting newsletter_test_url "http://127.0.0.1:$F6925_PORT"
sq "DELETE FROM ka_odber_fronta; DELETE FROM ka_odberatele; INSERT INTO ka_odberatele (email, stav, token, datum, potvrzeno) VALUES ('f6925-a@example.com', 1, SUBSTRING(SHA2('f6925a', 256), 1, 32), NOW(), NOW()), ('f6925-b@example.com', 1, SUBSTRING(SHA2('f6925b', 256), 1, 32), NOW(), NOW()), ('f6925-c@example.com', 1, SUBSTRING(SHA2('f6925c', 256), 1, 32), NOW(), NOW())" > /dev/null
f6925_run() { s354_php 'echo Kaleta\Core\Newsletter::processQueue($app);' > "$WORK/f6925/$1"; }
s354_php 'Kaleta\Core\Newsletter::enqueueAll($app);'
f6925_run one & F6925_ONE=$!; sleep 0.4; f6925_run two & F6925_TWO=$!; sleep 0.2
# the button pressed while they run: the row being sent is not queued again
F6925_GOING=$(s354_php 'echo Kaleta\Core\Newsletter::enqueueAll($app);')
await_pids "$F6925_ONE" "$F6925_TWO"; f6925_run rest
expect "4.1.5: three subscribers, three events – also with the button pressed in the middle, which counts them as going" \
  "$(sort "$WORK/f6925/calls.log" | tr '\n' ',')|$([ "$F6925_GOING" -ge 1 ] && echo going)|$(sq "SELECT CONCAT(SUM(sync = 'ok'), '/', (SELECT COUNT(*) FROM ka_odber_fronta)) FROM ka_odberatele")" \
  "f6925-a@example.com,f6925-b@example.com,f6925-c@example.com,|going|3/0"
kill "$F6925_PID" 2>/dev/null || true; wait "$F6925_PID" 2>/dev/null || true
for F6925_KEY in service webhook test_url; do setting "newsletter_$F6925_KEY" ''; done
sq "DELETE FROM ka_odber_fronta; DELETE FROM ka_odberatele" > /dev/null
features --exact "$F6925_EXT"; background_jobs resume
