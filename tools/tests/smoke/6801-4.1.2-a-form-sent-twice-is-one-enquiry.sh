echo "== 4.1.2: a form sent twice (a double click, a POST the browser repeats) is one enquiry and one notification; another message or another file is another enquiry"
T6801_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
sq "DROP TABLE IF EXISTS ka_t6801_set; CREATE TABLE ka_t6801_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('site_email', 'firewall_proxy')" > /dev/null
features +poptavky
setting site_email web-t6801@example.com
T6801_PAGE=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, stavba) VALUES ('t6801', 'T6801', '', 0, '{\"v\":1,\"deti\":[{\"id\":\"s1\",\"typ\":\"sekce\",\"deti\":[{\"id\":\"f6801\",\"typ\":\"formular\",\"obsah\":{\"nazev\":\"Form T6801\",\"prijemce\":\"team-t6801@example.com\",\"potvrzeni\":true,\"pole\":[{\"typ\":\"text\",\"popisek\":\"Name\",\"povinne\":false},{\"typ\":\"email\",\"popisek\":\"E-mail\",\"povinne\":false},{\"typ\":\"textarea\",\"popisek\":\"Message\",\"povinne\":false},{\"typ\":\"soubor\",\"popisek\":\"File\",\"povinne\":false}]}}]}]}'); SELECT LAST_INSERT_ID();")
read -r T6801_TIME T6801_SIG <<< "$(form_signature "formular|stranka:$T6801_PAGE|f6801")"
t6801_submit() { curl -s -o /dev/null -w '%{redirect_url}' -X POST "$B/form" -F "zdroj=stranka:$T6801_PAGE" -F prvek=f6801 -F zpet=/t6801 -F "as_cas=$T6801_TIME" -F "as_podpis=$T6801_SIG" "$@" | { grep -o 'result=[a-z]*' || true; }; }
t6801_counts() { sq "SELECT CONCAT((SELECT COUNT(*) FROM ka_poptavky WHERE formular = 'Form T6801'), '|', (SELECT COUNT(*) FROM ka_posta WHERE komu = 'team-t6801@example.com'), '|', (SELECT COUNT(*) FROM ka_posta WHERE komu = 'eva-t6801@example.com'))"; }
sq "DELETE FROM ka_kontrola_ip WHERE typ IN ('formular', 'form_sent')" > /dev/null
printf 'the first drawing' > "$WORK/t6801-a.txt"; printf 'another drawing!!' > "$WORK/t6801-b.txt" # the same size
T6801_FILES0=$(find "$WORK/web/storage/prilohy" -type f 2>/dev/null | wc -l | tr -d ' ' || true)
T6801_ONE=(-F p0=Eva -F p1=eva-t6801@example.com -F "p2=Please call me" -F "p3=@$WORK/t6801-a.txt;filename=drawing.txt")
T6801_R="$(t6801_submit "${T6801_ONE[@]}") $(t6801_submit "${T6801_ONE[@]}")"
expect "4.1.2: the same form with a file twice – both answers say it arrived; one enquiry, one stored file, one notification, one confirmation to the sender" \
  "$T6801_R|$(t6801_counts)|$(( $(find "$WORK/web/storage/prilohy" -type f | wc -l | tr -d ' ') - T6801_FILES0 ))" "result=ok result=ok|1|1|1|1"
T6801_R="$(t6801_submit "${T6801_ONE[@]:0:4}" -F "p2=Please call me tomorrow" -F "p3=@$WORK/t6801-a.txt;filename=drawing.txt") $(t6801_submit "${T6801_ONE[@]:0:6}" -F "p3=@$WORK/t6801-b.txt;filename=drawing.txt")"
expect "4.1.2: another text, and the same text with another file of the same name and size, are new enquiries" "$T6801_R|$(t6801_counts)" "result=ok result=ok|3|3|3"
# a repeat is recognised for ten minutes only
sq "UPDATE ka_kontrola_ip SET cas = '$(site_time '-11 minutes')' WHERE typ IN ('formular', 'form_sent')" > /dev/null
expect "4.1.2: the same message later is a new enquiry" "$(t6801_submit "${T6801_ONE[@]}")|$(t6801_counts)" "result=ok|4|4|4"

# at the same moment: processes of their own (the test server answers one request at a time)
cat > "$WORK/t6801.php" <<'PHP'
<?php
$_POST = ['zdroj' => $argv[1], 'prvek' => 'f6801', 'zpet' => '/t6801', 'as_cas' => $argv[2], 'as_podpis' => $argv[3], 'p0' => 'Adam', 'p1' => 'adam-t6801@example.com', 'p2' => 'At once'];
$_SERVER = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/form', 'SCRIPT_NAME' => '/index.php', 'REMOTE_ADDR' => '192.0.2.68', 'HTTP_HOST' => '127.0.0.1'] + $_SERVER;
require getcwd() . '/system/bootstrap.php';
$app = Kaleta\Core\App::boot();
$app->applyTimezone();
$app->db()->pdo();
while (microtime(true) < (float) $argv[4]) { usleep(200); }
if (isset($argv[5])) { // the sign-up of one address from several requests
    echo json_encode((new Kaleta\Front\Subscription($app))->request($argv[5], '', '/t6801', [], false)), "\n";
    exit;
}
echo preg_match('/result=([a-z]+)/', (new Kaleta\Front\Forms($app))->process()->headers['Location'] ?? '', $m) ? $m[1] : 'none', "\n";
PHP
t6801_at_once() { local at pids="" i; at=$(php -r 'echo microtime(true) + 1.5;')
  for i in 1 2 3 4; do (cd "$WORK/web" && exec php "$WORK/t6801.php" "stranka:$T6801_PAGE" "$T6801_TIME" "$T6801_SIG" "$at" "$@") > "$WORK/t6801-$i.txt" 2>&1 & pids="$pids $!"; done
  await_pids $pids; cat "$WORK"/t6801-[1-4].txt | sort | uniq -c | awk '{print $1"x"$2}' | tr '\n' ' '; }
T6801_R=$(t6801_at_once)
expect "4.1.2: four at the same moment – one enquiry and one notification, every answer says it arrived" \
  "$T6801_R|$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE email = 'adam-t6801@example.com'")|$(t6801_counts)" "4xok |1|5|5|4"
# 4.1.2 review: answers that name nobody come from different people too (one office, one cached page) – all are stored; behind
# Cloudflare two visitors share its address, and only the same visitor repeats himself
T6801_POLL=$(sq "INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, stavba) VALUES ('t6801-poll', 'T6801 poll', '', 0, '{\"v\":1,\"deti\":[{\"id\":\"s1\",\"typ\":\"sekce\",\"deti\":[{\"id\":\"f6801\",\"typ\":\"formular\",\"obsah\":{\"nazev\":\"Poll T6801\",\"prijemce\":\"poll-t6801@example.com\",\"pole\":[{\"typ\":\"vyber\",\"povinne\":false,\"popisek\":\"Rating\",\"moznosti\":\"1\\\\n5\"},{\"typ\":\"textarea\",\"povinne\":false,\"popisek\":\"Comment\"},{\"typ\":\"email\",\"povinne\":false,\"popisek\":\"E-mail\"}]}}]}]}'); SELECT LAST_INSERT_ID();")
read -r T6801_PTIME T6801_PSIG <<< "$(form_signature "formular|stranka:$T6801_POLL|f6801")"
t6801_poll() { local ip="$1" cf="$2"; shift 2; (cd "$WORK/web" && T6801_IP="$ip" T6801_CF="$cf" php -r '$a = array_slice($argv, 1); $_POST = ["zdroj" => "stranka:$a[0]", "prvek" => "f6801", "zpet" => "/t6801-poll", "as_cas" => $a[1], "as_podpis" => $a[2], "p0" => $a[3], "p1" => $a[4] ?? "", "p2" => $a[5] ?? ""];
  $_SERVER = ["REQUEST_METHOD" => "POST", "REQUEST_URI" => "/form", "SCRIPT_NAME" => "/index.php", "REMOTE_ADDR" => getenv("T6801_IP"), "HTTP_HOST" => "127.0.0.1"] + (getenv("T6801_CF") !== "" ? ["HTTP_CF_CONNECTING_IP" => getenv("T6801_CF")] : []) + $_SERVER;
  require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); $app->applyTimezone(); echo preg_match("/result=([a-z]+)/", (new Kaleta\Front\Forms($app))->process()->headers["Location"] ?? "", $m) ? $m[1] : "none", " ";' -- "$T6801_POLL" "$T6801_PTIME" "$T6801_PSIG" "$@"); }
t6801_polled() { sq "SELECT COUNT(*) FROM ka_poptavky WHERE formular = 'Poll T6801'"; }
T6801_R="$(t6801_poll 192.0.2.81 '' 5)$(t6801_poll 192.0.2.81 '' 5)$(t6801_polled)|$(t6801_poll 192.0.2.82 '' 5 Great)$(t6801_poll 192.0.2.82 '' 5 Great)$(t6801_polled)|$(t6801_poll 192.0.2.83 '' 5 'The lunch was late again on Tuesday')$(t6801_poll 192.0.2.83 '' 5 'The lunch was late again on Tuesday')$(t6801_polled)"
expect "4.1.2: two people with the same answer and no contact, or with the same short comment, are two answers; a whole sentence repeated is one" "$T6801_R" "ok ok 2|ok ok 4|ok ok 5"
setting firewall_proxy cloudflare
T6801_R="$(t6801_poll 173.245.48.5 198.51.100.1 5 '' reception-t6801@example.com)$(t6801_poll 173.245.48.5 198.51.100.2 5 '' reception-t6801@example.com)$(t6801_polled)|$(t6801_poll 173.245.48.5 198.51.100.2 5 '' reception-t6801@example.com)$(t6801_polled)"
expect "4.1.2: behind Cloudflare the visitor counts, not the proxy" "$T6801_R" "ok ok 7|ok 7"

T6801_R=$(t6801_at_once naraz-t6801@example.com)
expect "4.1.2: a sign-up for news sent at the same moment never ends in an error – one row" \
  "$(echo "$T6801_R" | grep -ciE 'exception|error|fatal')|$(sq "SELECT COUNT(*) FROM ka_odberatele WHERE email = 'naraz-t6801@example.com'")" "0|1"

sq "DELETE FROM ka_posta WHERE komu LIKE '%-t6801@example.com'; DELETE FROM ka_poptavky WHERE formular IN ('Form T6801', 'Poll T6801'); DELETE FROM ka_stranky WHERE ids IN (${T6801_PAGE:-0}, ${T6801_POLL:-0}); DELETE FROM ka_odberatele WHERE email LIKE '%-t6801@example.com';
  DELETE FROM ka_contacts WHERE email LIKE '%-t6801@example.com'; DELETE FROM ka_kontrola_ip WHERE typ IN ('formular', 'form_sent');
  DELETE FROM ka_nastaveni WHERE promenna IN ('site_email', 'firewall_proxy'); INSERT INTO ka_nastaveni SELECT * FROM ka_t6801_set; DROP TABLE ka_t6801_set" > /dev/null
features --exact "$T6801_EXT"
rm -f "$WORK"/t6801*
