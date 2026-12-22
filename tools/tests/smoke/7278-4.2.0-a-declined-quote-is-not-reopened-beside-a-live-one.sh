echo "== 4.2.0: a declined quote does not go back to sent while another quote of its series is sent or accepted"
T7278_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +quotes
T7278_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T7278_OUT=$(app_db_php 'use Kaleta\Core\Quotes; $me = (int) $a[0]; $app->settings()->set("quote_customer_decision", "1");
  $new = fn (): int => Quotes::save($app, null, ["title" => "T7278", "customer" => ["name" => "T7278"], "lines" => [["name" => "A", "quantity" => "1", "unit_price" => "100"]]], $me)["id"];
  $state = fn (int ...$ids): string => implode(",", array_map(fn (int $id): string => Quotes::get($db, $id)["status"], $ids));
  $back = function (int $id) use ($app, $me): string { try { return Quotes::setStatus($app, $id, "sent", $me) ? "back" : "same"; } catch (DomainException $e) { return str_contains($e->getMessage(), "/2") ? "refused, names the other" : $e->getMessage(); } };
  $q = $new(); Quotes::finalise($app, $q, $me); $r = Quotes::revise($app, $q, $me); Quotes::setStatus($app, $q, "declined", $me, "other"); Quotes::finalise($app, $r, $me);
  echo $back($q), "|", $state($q, $r), "|", Quotes::customerDecision($app, $q, "accepted") ? "yes" : "no", "|", count(Quotes::get($db, $q)["history"]) === count(array_filter(Quotes::get($db, $q)["history"], fn (array $h): bool => ($h["to"] ?? "") !== "sent" || $h["action"] === "finalised")) ? "no trace" : "?", "\n";
  Quotes::setStatus($app, $r, "accepted", $me); echo $back($q), "|", $state($q, $r), "\n";
  echo $back($r), "|"; Quotes::setStatus($app, $r, "declined", $me, "other"); echo $back($q), "|", $state($q, $r), "|", $back($r) !== "back" ? "refused" : "back", "\n";
  $one = $new(); Quotes::finalise($app, $one, $me); Quotes::revise($app, $one, $me); Quotes::setStatus($app, $one, "accepted", $me); echo $back($one), "\n";' "$T7278_ADMIN" 2>&1) || true
expect "4.2.0: reopening beside a sent revision is refused, nothing changes, the customer cannot accept both" "$(sed -n 1p <<< "$T7278_OUT")" "refused, names the other|declined,sent|no|no trace"
expect "4.2.0: … also beside an accepted one" "$(sed -n 2p <<< "$T7278_OUT")" "refused, names the other|declined,accepted"
expect "4.2.0: a mistake is still taken back: the accepted one itself, and the original once the revision is declined" "$(sed -n 3p <<< "$T7278_OUT")" "back|back|sent,declined|refused"
expect "4.2.0: a draft revision does not stand in the way" "$(sed -n 4p <<< "$T7278_OUT")" "back"
sq "DELETE FROM ka_quote_lines WHERE quote_id IN (SELECT id FROM ka_quotes WHERE title = 'T7278'); DELETE FROM ka_quotes WHERE title = 'T7278'; DELETE FROM ka_nastaveni WHERE promenna = 'quote_customer_decision'" > /dev/null; setting extensions "$T7278_EXT"
