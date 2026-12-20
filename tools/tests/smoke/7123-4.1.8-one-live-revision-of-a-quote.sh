echo "== 4.1.8: sending a revision ends every other sent quote of its series, not only the one it was made from"
T7123_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +quotes
T7123_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T7123_OUT=$(app_db_php 'use Kaleta\Core\Quotes; $me = (int) $a[0]; $app->settings()->set("quote_customer_decision", "1");
  $new = fn (): int => Quotes::save($app, null, ["title" => "T7123", "customer" => ["name" => "T7123"], "lines" => [["name" => "A", "quantity" => "1", "unit_price" => "100"]]], $me)["id"];
  $state = fn (int ...$ids): string => implode(",", array_map(fn (int $id): string => Quotes::get($db, $id)["status"], $ids));
  $q = $new(); Quotes::finalise($app, $q, $me); $r1 = Quotes::revise($app, $q, $me); $r2 = Quotes::revise($app, $q, $me); $r3 = Quotes::revise($app, $q, $me);
  Quotes::finalise($app, $r1, $me); $r11 = Quotes::revise($app, $r1, $me); Quotes::finalise($app, $r2, $me);
  $h = Quotes::get($db, $r1)["history"]; $last = end($h);
  echo $state($q, $r1, $r2, $r3, $r11), "|", $last["action"], ":", $last["note"] === Quotes::get($db, $r2)["number"] ? "by the newer" : "?", "|", Quotes::customerDecision($app, $r1, "accepted") ? "yes" : "no", "\n";
  Quotes::finalise($app, $r11, $me); echo $state($q, $r1, $r2, $r3, $r11), "|"; // a revision of a revision ends its uncle
  Quotes::setStatus($app, $r11, "accepted", $me); Quotes::finalise($app, $r3, $me); $other = $new(); Quotes::finalise($app, $other, $me); echo $state($q, $r1, $r2, $r3, $r11, $other), "\n";' "$T7123_ADMIN" 2>&1) || true
expect "4.1.8: the second revision of one quote ends the first; the customer cannot accept both" "$(sed -n 1p <<< "$T7123_OUT")" "expired,expired,sent,draft,draft|replaced:by the newer|no"
expect "4.1.8: … a revision of a revision ends them too; drafts, an accepted quote and other quotes stay" "$(sed -n 2p <<< "$T7123_OUT")" "expired,expired,expired,draft,sent|expired,expired,expired,sent,accepted,sent"
sq "DELETE FROM ka_quote_lines WHERE quote_id IN (SELECT id FROM ka_quotes WHERE title = 'T7123'); DELETE FROM ka_quotes WHERE title = 'T7123'; DELETE FROM ka_nastaveni WHERE promenna = 'quote_customer_decision'" > /dev/null; setting extensions "$T7123_EXT"
