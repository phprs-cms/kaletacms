echo "== 4.1.2: two people create a deal from one enquiry at the same moment – one open deal"
T6816_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +pipeline +poptavky
T6816_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T6816_ENQ=$(sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav) VALUES ('$(site_time)', 'Kontakt T6816', 'stranka:1', '/kontakt', '', '[]', 1); SELECT LAST_INSERT_ID();")
cat > "$WORK/t6816.php" <<'PHP'
<?php
require getcwd() . '/system/bootstrap.php';
$app = new Kaleta\Core\App(require getcwd() . '/config.php');
$app->applyTimezone();
$app->db()->pdo();
while (microtime(true) < (float) $argv[3]) { usleep(200); }
try { Kaleta\Core\Deals::createFromEnquiry($app, (int) $argv[1], (int) $argv[2]); echo "created\n"; } catch (DomainException $e) { echo "refused\n"; }
PHP
T6816_AT=$(php -r 'echo microtime(true) + 1.5;'); T6816_PIDS=""
for i in 1 2 3 4 5 6; do (cd "$WORK/web" && exec php "$WORK/t6816.php" "$T6816_ENQ" "$T6816_ADMIN" "$T6816_AT") > "$WORK/t6816-$i.txt" 2>&1 & T6816_PIDS="$T6816_PIDS $!"; done
await_pids $T6816_PIDS
expect "4.1.2: of six at once one creates the deal, the others are told it exists" \
  "$(cat "$WORK"/t6816-[1-6].txt | sort | uniq -c | awk '{print $1"x"$2}' | tr '\n' ' ')|$(sq "SELECT COUNT(*) FROM ka_deals WHERE source_enquiry_id = $T6816_ENQ AND closed_at IS NULL")" "1xcreated 5xrefused |1"
sq "DELETE FROM ka_deal_stage_history WHERE deal_id IN (SELECT id FROM ka_deals WHERE source_enquiry_id = $T6816_ENQ); DELETE FROM ka_deals WHERE source_enquiry_id = $T6816_ENQ; DELETE FROM ka_poptavky WHERE idp = $T6816_ENQ" > /dev/null
features --exact "$T6816_EXT"
rm -f "$WORK"/t6816*
