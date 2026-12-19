echo "== 4.1.4: reopening a closed deal – an enquiry never has two open deals"
T6881_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +pipeline +poptavky
T6881_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T6881_ENQ=$(sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav) VALUES ('$(site_time)', 'Kontakt T6881', 'stranka:1', '/kontakt', '', '[]', 1); SELECT LAST_INSERT_ID();")
cat > "$WORK/t6881.php" <<'PHP'
<?php
require getcwd() . '/system/bootstrap.php';
use Kaleta\Core\Deals;
$app = new Kaleta\Core\App(require getcwd() . '/config.php');
$app->applyTimezone();
[, $enquiry, $user] = array_map('intval', $argv);
$stage = fn (string $kind): string => (string) array_column(array_filter(Deals::stages($app->settings()), fn (array $s): bool => $s['kind'] === $kind), 'key')[0];
$move = function (int $id, string $kind) use ($app, $stage, $user): string {
    try {
        return Deals::move($app, $id, $stage($kind), $user, 'other')['closed_at'] === null ? 'open' : 'closed';
    } catch (DomainException $e) {
        return $e->getMessage();
    }
};
$first = Deals::createFromEnquiry($app, $enquiry, $user);
$out = [$move($first, 'lost'), $move($first, 'open'), $move($first, 'won')];
$second = Deals::createFromEnquiry($app, $enquiry, $user);
$refused = $move($first, 'open');
$out[] = str_contains($refused, '#' . $second) ? 'refused, names the other' : $refused;
$out[] = $move($first, 'lost'); // from one closed stage to another
$out[] = $move($second, 'lost');
$out[] = $move($first, 'open');
echo implode('|', $out);
PHP
expect "4.1.4: a closed deal reopens, not while another deal of the enquiry is open (the refusal names it); once that one closes it does" \
  "$(cd "$WORK/web" && php "$WORK/t6881.php" "$T6881_ENQ" "$T6881_ADMIN")|$(sq "SELECT COUNT(*) FROM ka_deals WHERE source_enquiry_id = $T6881_ENQ AND closed_at IS NULL")" \
  "closed|open|closed|refused, names the other|closed|closed|open|1"
sq "DELETE FROM ka_deal_stage_history WHERE deal_id IN (SELECT id FROM ka_deals WHERE source_enquiry_id = $T6881_ENQ); DELETE FROM ka_deals WHERE source_enquiry_id = $T6881_ENQ; DELETE FROM ka_poptavky WHERE idp = $T6881_ENQ" > /dev/null
features --exact "$T6881_EXT"
rm -f "$WORK/t6881.php"
