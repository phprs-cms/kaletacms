echo "== 4.1.2: pre-orders – the limits per address and per e-mail hold for orders sent at the same moment; behind Cloudflare the visitor is counted, not the proxy"
background_jobs hold
T6790_KEYS="'extensions', 'preorder_collection', 'preorder_hours', 'preorder_capacity', 'preorder_slot_minutes', 'preorder_cutoff_time', 'preorder_payments', 'preorder_paused', 'preorder_horizon_days', 'firewall_proxy', 'mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from'"
sq "DROP TABLE IF EXISTS ka_t6790_set; CREATE TABLE ka_t6790_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ($T6790_KEYS)" > /dev/null
features +preorders
mcp create_collection '{"name":"Menu T6790","slug":"menu-t6790","fields":[{"label":"Cena","type":"text"}]}' > /dev/null
mcp save_collection_item '{"collection":"menu-t6790","name":"Guláš T6790","slug":"gulas-t6790","values":{"cena":"99"},"visible":true}' > /dev/null
T6790_ITEM=$(sq "SELECT idp FROM ka_kolekce_polozky WHERE seo_link = 'gulas-t6790'")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('preorder_collection', 'menu-t6790'), ('preorder_hours', 'Po-Ne 11:00-14:00, 22:00-01:00'), ('preorder_capacity', '50'), ('preorder_slot_minutes', '30'), ('preorder_cutoff_time', '23:59'),
  ('preorder_payments', 'cash'), ('preorder_paused', '0'), ('preorder_horizon_days', '14'), ('firewall_proxy', ''), ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '1'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web@example.cz')" > /dev/null
mcp vytvor_stranku '{"titulek":"Predobjednavka T6790","adresa":"predobjednavka-t6790","zobrazit":true}' > "$WORK/response"; mcp_text
T6790_PAGE=$(grep -o '"id":[0-9]*' "$WORK/text" | head -1 | sed 's/"id"://')
mcp stavba_uloz "{\"id\":${T6790_PAGE:-0},\"publikovat\":true,\"stavba\":{\"v\":1,\"deti\":[{\"typ\":\"sekce\",\"deti\":[{\"id\":\"po6790\",\"typ\":\"predobjednavka\",\"obsah\":{}}]}]}}" > /dev/null
T6790_DAY=$(site_time "+2 days" Y-m-d)
curl -s -o "$WORK/t6790.html" "$B/predobjednavka-t6790"
expect "4.1.2 pre-order: pickup hours that close after midnight offer the evening, nothing at or after midnight" \
  "$(for t in 13:30 22:00 23:30 00:00 00:30 24:00; do grep -c "value=\"$T6790_DAY $t\"" "$WORK/t6790.html"; done | tr '\n' ' ')" "1 1 1 0 0 0 "
# each order in a process of its own, started at the same moment (the test server answers one request at a time)
cat > "$WORK/t6790.php" <<'PHP'
<?php
// <start> <page> <item> <e-mail> <slot> <address> [address from Cloudflare] – the result code of the answer
[, $start, $page, $item, $email, $slot, $ip] = $argv;
require getcwd() . '/system/bootstrap.php';
$config = require getcwd() . '/config.php';
$db = (new Kaleta\Core\App($config))->db();
$key = (string) $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'secret_key'");
$time = time() - 60;
$post = ['zdroj' => 'stranka:' . $page, 'prvek' => 'po6790', 'zpet' => '/predobjednavka-t6790', 'as_cas' => (string) $time,
    'as_podpis' => hash_hmac('sha256', 'predobjednavka|stranka:' . $page . '|po6790|' . $time, $key), 'items' => [$item => '1'], 'platba' => 'cash', 'jmeno' => 'Test', 'telefon' => '+420777000790',
    'souhlas' => '1', 'slot' => $slot, 'email' => $email];
$app = new Kaleta\Core\App($config, new Kaleta\Core\Request([], $post, ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/_preorder', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => $ip] + (isset($argv[7]) ? ['HTTP_CF_CONNECTING_IP' => $argv[7]] : [])));
$app->applyTimezone();
$app->db()->pdo();
while (microtime(true) < (float) $start) { usleep(500); }
$response = (new Kaleta\Front\Preorder($app))->process();
$location = (string) ((new ReflectionClass($response))->getProperty('headers')->getValue($response)['Location'] ?? '');
echo preg_match('/result=([a-z]+)/', $location, $m) ? $m[1] : 'none', "\n";
PHP
t6790_run() { (cd "$WORK/web" && exec php "$WORK/t6790.php" "$@"); }
t6790_results() { cat "$WORK"/t6790-*.txt | sort | uniq -c | awk '{print $1"x"$2}' | tr '\n' ' '; rm -f "$WORK"/t6790-*.txt; }
T6790_AT=$(php -r 'echo microtime(true) + 2;'); T6790_PIDS=""
for i in 1 2 3 4 5 6 7 8 9 10; do t6790_run "$T6790_AT" "$T6790_PAGE" "$T6790_ITEM" "ip$i-t6790@example.cz" "$T6790_DAY 11:00" 203.0.113.9 > "$WORK/t6790-$i.txt" 2>&1 & T6790_PIDS="$T6790_PIDS $!"; done
await_pids $T6790_PIDS
expect "4.1.2 pre-order: ten orders of one address at once – five pass, as many as one after another" \
  "$(t6790_results)|$(sq "SELECT COUNT(*) FROM ka_preorders WHERE email LIKE 'ip%-t6790@example.cz'")" "5xlimit 5xok |5"
T6790_AT=$(php -r 'echo microtime(true) + 2;'); T6790_PIDS=""; i=0
for t in 11:00 11:30 12:00 12:30 13:00 13:30 22:00 22:30; do i=$((i+1)); t6790_run "$T6790_AT" "$T6790_PAGE" "$T6790_ITEM" "$([ $((i % 2)) = 0 ] && echo many || echo MANY)-t6790@example.cz" "$T6790_DAY $t" "198.51.100.$i" > "$WORK/t6790-$i.txt" 2>&1 & T6790_PIDS="$T6790_PIDS $!"; done
await_pids $T6790_PIDS
expect "4.1.2 pre-order: eight orders of one e-mail for different times at once – three pass, the others are sent to the phone" \
  "$(t6790_results)|$(sq "SELECT COUNT(*) FROM ka_preorders WHERE email = 'many-t6790@example.cz'")" "5xmany 3xok |3"
# a refused order and a repeated one are not counted against the address; a lock held by another order is a calm 'retry'
T6790_R=""; for t in 11:00 11:00 11:00; do T6790_R="$T6790_R$(t6790_run 0 "$T6790_PAGE" "$T6790_ITEM" same-t6790@example.cz "$T6790_DAY $t" 198.51.100.50) "; done
T6790_R="$T6790_R$(t6790_run 0 "$T6790_PAGE" "$T6790_ITEM" day-t6790@example.cz "2026-12-32 11:00" 198.51.100.50)"
t6790_count() { app_db_php 'echo $db->value("SELECT COUNT(*) FROM {kontrola_ip} WHERE typ = ? AND ip_adresa = ?", ["predobjednavka", Kaleta\Core\Antispam::hash($a[0])]);' "$1"; }
expect "4.1.2 pre-order: a repeated and a refused order do not count for the address" "$T6790_R|$(t6790_count 198.51.100.50)" "ok ok ok day|1"
(cd "$WORK/web" && exec php -r 'require "system/bootstrap.php"; $db = (new Kaleta\Core\App(require "config.php"))->db(); echo $db->value("SELECT GET_LOCK(?, 5)", [$db->lockName("preorder-email", "busy-t6790@example.cz")]), "\n"; sleep(9);') > "$WORK/t6790lock" & T6790_HOLD=$!
for i in $(seq 1 40); do grep -q 1 "$WORK/t6790lock" 2>/dev/null && break; sleep 0.1; done
T6790_R=$(t6790_run 0 "$T6790_PAGE" "$T6790_ITEM" busy-t6790@example.cz "$T6790_DAY 11:00" 198.51.100.51); wait "$T6790_HOLD"
expect "4.1.2 pre-order: another order of the e-mail takes too long – try again, nothing stored, nothing counted; afterwards it passes" \
  "$T6790_R|$(t6790_count 198.51.100.51)|$(t6790_run 0 "$T6790_PAGE" "$T6790_ITEM" busy-t6790@example.cz "$T6790_DAY 11:00" 198.51.100.51)" "retry|0|ok"
# behind Cloudflare: two customers through one edge address have a counter each; without the setting the header is not trusted
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('firewall_proxy', 'cloudflare')" > /dev/null
T6790_R=""; for i in 1 2 3 4 5 6; do T6790_R="$T6790_R$(t6790_run 0 "$T6790_PAGE" "$T6790_ITEM" "cf$i-t6790@example.cz" "$T6790_DAY 12:00" 173.245.48.1 203.0.113.70) "; done
T6790_R="$T6790_R/ $(t6790_run 0 "$T6790_PAGE" "$T6790_ITEM" cf7-t6790@example.cz "$T6790_DAY 12:00" 173.245.48.1 203.0.113.71)"
expect "4.1.2 pre-order behind Cloudflare: the sixth order of one customer is refused, another customer of the same edge orders" "$T6790_R" "ok ok ok ok ok limit / ok"

sq "DELETE FROM ka_preorders WHERE email LIKE '%-t6790@example.cz'; DELETE FROM ka_preorder_slots WHERE pickup_day = '$T6790_DAY'; DELETE FROM ka_posta WHERE komu LIKE '%-t6790@example.cz'; DELETE FROM ka_kontrola_ip WHERE typ = 'predobjednavka';
  DELETE FROM ka_stranky WHERE ids = ${T6790_PAGE:-0}; DELETE p FROM ka_kolekce_polozky p JOIN ka_kolekce k ON k.idk = p.idk WHERE k.seo_link = 'menu-t6790'; DELETE FROM ka_kolekce WHERE seo_link = 'menu-t6790'" > /dev/null
sq "DELETE FROM ka_nastaveni WHERE promenna IN ($T6790_KEYS); INSERT INTO ka_nastaveni SELECT * FROM ka_t6790_set; DROP TABLE ka_t6790_set" > /dev/null
background_jobs resume
rm -f "$WORK"/t6790*
