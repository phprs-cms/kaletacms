echo "== 4.1.2: a revision of an expired quote gets a fresh validity; a draft whose validity has passed is not sent"
T6812_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +quotes
smtp_up
T6812_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T6812_PAST=$(site_date '-14 days')
T6812_OUT=$(app_db_php 'use Kaleta\Core\Quotes; use Kaleta\Core\Clock; $me = (int) $a[0];
  $new = fn (): int => Quotes::save($app, null, ["title" => "T6812", "customer" => ["name" => "T6812", "email" => "t6812@example.com"], "lines" => [["name" => "Kus", "quantity" => "1", "unit_price" => "100"]]], $me)["id"];
  $until = fn (int $id): string => (string) $db->value("SELECT IFNULL(valid_until, \"-\") FROM {quotes} WHERE id = ?", [$id]);
  $q = $new(); Quotes::finalise($app, $q, $me); $out = [];
  foreach ([$a[1], Clock::today(), Clock::day("+90 days"), null] as $date) { $db->run("UPDATE {quotes} SET valid_until = ? WHERE id = ?", [$date, $q]); $out[] = $until(Quotes::revise($app, $q, $me)); }
  echo implode("|", [$out[0] === Clock::day("+" . $app->settings()->int("quote_valid_days") . " days") ? "fresh" : $out[0], $out[1] === Clock::today() ? "today" : $out[1], $out[2] === Clock::day("+90 days") ? "same" : $out[2], $out[3]]), "\n";
  $d = $new(); $db->run("UPDATE {quotes} SET valid_until = ? WHERE id = ?", [Clock::today(), $d]); echo Quotes::sendRefusal(Quotes::get($db, $d)) === null ? "today-ok" : "refused", "\n";
  $db->run("UPDATE {quotes} SET valid_until = ? WHERE id = ?", [$a[1], $d]); echo $d;' "$T6812_ADMIN" "$T6812_PAST" 2>&1) || true
T6812_D=$(sed -n 3p <<< "$T6812_OUT"); T6812_D="${T6812_D:-0}"
expect "4.1.2: a revision takes a fresh validity only when the copied one has passed; a validity that ends today may be sent" "$(sed -n 1p <<< "$T6812_OUT")|$(sed -n 2p <<< "$T6812_OUT")" "fresh|today|same|-|today-ok"
T6812_STATE() { sq "SELECT CONCAT_WS('|', status, IFNULL(number, '-'), (SELECT COUNT(*) FROM ka_posta WHERE komu = 't6812@example.com')) FROM ka_quotes WHERE id = $T6812_D"; }
check "4.1.2: the send dialog of a draft whose validity has passed says so and offers no sending" 200 "/admin.php?module=quotes&action=send&id=$T6812_D" 'data-quote-refusal'
T6812_FORM=$(grep -c 'data-quote-send ' "$WORK/response" || true)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=quotes&action=send" -d "_csrf=$(csrf)" -d "id=$T6812_D" -d subject=N -d message=M
T6812_1=$(T6812_STATE)
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=quotes&action=detail&id=$T6812_D"
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$B/admin.php?module=quotes&action=send" -d "_csrf=$(csrf)" -d "id=$T6812_D" -d mode=finalise
expect "4.1.2: neither Send nor Finalise takes such a draft – no number, no e-mail" "$T6812_FORM|$T6812_1|$(T6812_STATE)" "0|draft|-|0|draft|-|0"
mcp send_quote "{\"id\":$T6812_D,\"confirm\":true}" > "$WORK/response"; T6812_MCP=$(grep -c 'The validity of the quote has passed' "$WORK/response" || true)
expect "4.1.2: send_quote refuses it with the reason in English" "$T6812_MCP|$(T6812_STATE)" "1|draft|-|0"
sq "DELETE FROM ka_quote_lines WHERE quote_id IN (SELECT id FROM ka_quotes WHERE title = 'T6812'); DELETE FROM ka_quotes WHERE title = 'T6812'; DELETE FROM ka_posta WHERE komu = 't6812@example.com'" > /dev/null
features --exact "$T6812_EXT"
