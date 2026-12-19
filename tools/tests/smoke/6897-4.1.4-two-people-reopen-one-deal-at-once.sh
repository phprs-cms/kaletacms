echo "== 4.1.4: two people move one deal at the same moment – the second sees what the first did"
T6897_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +pipeline +poptavky
T6897_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T6897_ENQ=$(sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data, stav) VALUES ('$(site_time)', 'Kontakt T6897', 'stranka:1', '/kontakt', '', '[]', 1); SELECT LAST_INSERT_ID();")
cat > "$WORK/t6897.php" <<'PHP'
<?php
require getcwd() . '/system/bootstrap.php';
use Kaleta\Core\Deals;
$app = new Kaleta\Core\App(require getcwd() . '/config.php');
$app->applyTimezone();
$db = $app->db();
$user = (int) $argv[2];
if (($argv[3] ?? '') !== '') { // a colleague: moves deal $argv[3] to the stage $argv[4]
    try {
        echo Deals::move($app, (int) $argv[3], $argv[4], $user)['stage'];
    } catch (DomainException $e) {
        echo $e->getMessage();
    }
    exit;
}
$enquiry = (int) $argv[1];
$open = array_column(array_filter(Deals::stages($app->settings()), fn (array $s): bool => $s['kind'] === 'open'), 'key');
$won = array_column(array_filter(Deals::stages($app->settings()), fn (array $s): bool => $s['kind'] === 'won'), 'key')[0];
// the colleagues read the deal and wait for the enquiry, which this process holds; $meanwhile happens before it lets go
$together = function (int $people, int $deal, string $stage, callable $meanwhile) use ($db, $enquiry, $user): array {
    $pipes = [];
    $running = [];
    $db->transaction(function () use (&$pipes, &$running, $people, $deal, $stage, $meanwhile, $db, $enquiry, $user): void {
        $db->value('SELECT 1 FROM {poptavky} WHERE idp = ? FOR UPDATE', [$enquiry]);
        for ($i = 0; $i < $people; $i++) {
            $running[$i] = proc_open([PHP_BINARY, __FILE__, (string) $enquiry, (string) $user, (string) $deal, $stage], [1 => ['pipe', 'w']], $pipes[$i]);
        }
        usleep(1_500_000);
        $meanwhile();
    });
    $said = array_map(fn (array $p): string => (string) stream_get_contents($p[1]), $pipes);
    array_map(proc_close(...), $running);

    return $said;
};
$first = Deals::createFromEnquiry($app, $enquiry, $user);
Deals::move($app, $first, $won, $user);
$said = $together(2, $first, $open[0], fn () => null);
echo implode(',', array_map(fn (string $s): string => $s === $open[0] ? 'open' : $s, $said)), '|',
    $db->value('SELECT COUNT(*) FROM {deal_stage_history} WHERE deal_id = ? AND from_stage = ?', [$first, $won]), '|';
// read as open, then closed and followed by a second deal before the move is written
$second = 0;
$said = $together(1, $first, $open[1], function () use ($db, $first, $won, $enquiry, &$second): void {
    $now = Kaleta\Core\Clock::now();
    $db->update('deals', ['stage' => $won, 'closed_at' => $now], ['id' => $first]);
    $second = $db->insert('deals', ['title' => 'T6897', 'stage' => Kaleta\Core\Deals::get($db, $first)['stage'], 'source_enquiry_id' => $enquiry, 'created_at' => $now, 'updated_at' => $now]);
});
echo str_contains($said[0], '#' . $second) ? 'refused, names the other' : $said[0];
PHP
expect "4.1.4: reopening twice at once succeeds for both with one line of history; a deal closed and followed by another meanwhile is not reopened" \
  "$(cd "$WORK/web" && php "$WORK/t6897.php" "$T6897_ENQ" "$T6897_ADMIN")|$(sq "SELECT COUNT(*) FROM ka_deals WHERE source_enquiry_id = $T6897_ENQ AND closed_at IS NULL")" \
  "open,open|1|refused, names the other|1"
sq "DELETE FROM ka_deal_stage_history WHERE deal_id IN (SELECT id FROM ka_deals WHERE source_enquiry_id = $T6897_ENQ); DELETE FROM ka_deals WHERE source_enquiry_id = $T6897_ENQ; DELETE FROM ka_poptavky WHERE idp = $T6897_ENQ" > /dev/null
features --exact "$T6897_EXT"
rm -f "$WORK/t6897.php"
