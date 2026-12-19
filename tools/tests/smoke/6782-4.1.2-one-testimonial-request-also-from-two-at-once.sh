echo "== 4.1.2 N176: two testimonial requests of one enquiry at the same moment – the customer gets one e-mail; a request no e-mail exists for gives its claim back"
T6782_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
sq "DROP TABLE IF EXISTS ka_t6782_set; CREATE TABLE ka_t6782_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('company_name', 'company_street', 'company_postcode', 'company_city', 'company_country', 'site_email')" > /dev/null
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('company_name', 'Firma T6782 s.r.o.'), ('company_street', 'Krátká 2'), ('company_postcode', '602 00'), ('company_city', 'Brno'), ('company_country', 'CZ'), ('site_email', 'web-t6782@example.com')" > /dev/null
features +pipeline
background_jobs hold
smtp_up
t6782_customer() { # <email>: a customer record with a won deal and an enquiry of it; prints the enquiry
  local contact; contact=$(sq "INSERT INTO ka_contacts (email, email_norm, name, source, created_at, updated_at) VALUES ('$1', '$1', 'T6782', 'manual', '$(site_time)', '$(site_time)'); SELECT LAST_INSERT_ID();")
  sq "INSERT INTO ka_deals (title, contact_id, stage, closed_at, created_at, updated_at) VALUES ('Won T6782', $contact, 'won', '$(site_time)', '$(site_time)', '$(site_time)')" > /dev/null
  sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav, contact_id) VALUES ('$(site_time)', 'Kontakt', 'stranka:1', '/kontakt', '$1', '[]', 2, $contact); SELECT LAST_INSERT_ID();"
}
# the request of a process of its own, started at the same moment (the test server answers one request at a time)
cat > "$WORK/t6782.php" <<'PHP'
<?php
require getcwd() . '/system/bootstrap.php';
$app = new Kaleta\Core\App(require getcwd() . '/config.php');
$app->applyTimezone();
$app->db()->pdo();
while (microtime(true) < (float) $argv[2]) { usleep(500); }
$r = Kaleta\Core\Testimonials::request($app, (int) $argv[1], true);
echo json_encode($r['sent']), '|', isset($r['queued']) ? 'queued' : '-', '|', $r['reason'] ?? '-', '|', isset($r['link']) ? 'link' : 'none', "\n";
PHP
T6782_BOTH=$(t6782_customer naraz-t6782@example.com)
T6782_AT=$(php -r 'echo microtime(true) + 1.5;'); T6782_PIDS=""
for i in 1 2 3 4; do (cd "$WORK/web" && exec php "$WORK/t6782.php" "$T6782_BOTH" "$T6782_AT") > "$WORK/t6782-$i.txt" 2>&1 & T6782_PIDS="$T6782_PIDS $!"; done
await_pids $T6782_PIDS
expect "4.1.2 N176: four requests at once – one sends, the others say already_sent and still return a link; one e-mail left and one request row counts as e-mailed" \
  "$(cat "$WORK"/t6782-[1-4].txt | sort | uniq -c | awk '{print $1"x"$2}' | tr '\n' ' ')|$(sq "SELECT COUNT(*) FROM ka_posta WHERE komu = 'naraz-t6782@example.com'")|$(sq "SELECT CONCAT(COUNT(*), '/', SUM(sent_at IS NOT NULL), '/', SUM(refuse_hash IS NOT NULL)) FROM ka_testimonial_requests WHERE idp = $T6782_BOTH")" \
  "3xfalse|-|already_sent|link 1xtrue|-|-|link |1|4/1/1"
# neither delivered nor queued: the claim goes, the next request e-mails the enquiry
T6782_LOST=$(t6782_customer ztracena-t6782@example.com)
smtp_down; sq "RENAME TABLE ka_posta TO ka_posta_t6782" > /dev/null
T6782_FAIL=$(cd "$WORK/web" && php "$WORK/t6782.php" "$T6782_LOST" 0)
sq "RENAME TABLE ka_posta_t6782 TO ka_posta" > /dev/null; smtp_up
T6782_FREE=$(sq "SELECT COUNT(*) FROM ka_testimonial_requests WHERE idp = $T6782_LOST AND sent_at IS NULL AND refuse_hash IS NULL AND mail_id IS NULL")
expect "4.1.2 N176: a failed queue write releases the claim – the next request goes out" "$T6782_FAIL|$T6782_FREE|$(cd "$WORK/web" && php "$WORK/t6782.php" "$T6782_LOST" 0)" "false|-|-|link|1|true|-|-|link"

sq "DELETE FROM ka_posta WHERE komu LIKE '%-t6782@example.com'; DELETE FROM ka_testimonial_requests WHERE idp IN ($T6782_BOTH, $T6782_LOST); DELETE FROM ka_poptavky WHERE idp IN ($T6782_BOTH, $T6782_LOST);
  DELETE FROM ka_deals WHERE title = 'Won T6782'; DELETE FROM ka_contacts WHERE email LIKE '%-t6782@example.com'" > /dev/null
sq "DELETE FROM ka_nastaveni WHERE promenna IN ('company_name', 'company_street', 'company_postcode', 'company_city', 'company_country', 'site_email'); INSERT INTO ka_nastaveni SELECT * FROM ka_t6782_set; DROP TABLE ka_t6782_set" > /dev/null
features --exact "$T6782_EXT"
background_jobs resume
rm -f "$WORK"/t6782*
