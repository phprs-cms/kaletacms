echo "== 4.1.2: merging customers keeps the price list agreed with them and their only e-mail address"
T6810_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +quotes +poptavky
T6810_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T6810_OUT=$(app_db_php 'use Kaleta\Core\Contacts; use Kaleta\Core\Quotes; $me = (int) $a[0]; $now = Kaleta\Core\Clock::now();
  $list = fn (string $n): int => $db->insert("price_lists", ["name" => $n, "currency" => "CZK", "is_default" => 0, "created_at" => $now, "updated_at" => $now]);
  $of = fn (int $id): string => (string) ($db->value("SELECT price_list_id FROM {contacts} WHERE id = ?", [$id]) ?? "-");
  $vip = $list("VIP 6810"); $other = $list("Jiný 6810"); $n = 0;
  $contact = function (array $f) use ($app, $me, &$n): int { return Contacts::create($app, $f + ["name" => "T6810 " . ++$n], $me); };
  // only the merged one has a list; both have another; the kept one has it
  $k = $contact([]); $m = $contact([]); Quotes::setCustomerList($app, "contact", $m, $vip, $me); Contacts::merge($app, $k, $m, $me);
  echo $of($k) === (string) $vip ? "taken" : "lost", "|", Quotes::customerList($db, $k, null)["name"] ?? "-", "|";
  $k = $contact([]); $m = $contact([]); Quotes::setCustomerList($app, "contact", $k, $other, $me); Quotes::setCustomerList($app, "contact", $m, $vip, $me); Contacts::merge($app, $k, $m, $me);
  echo $of($k) === (string) $other ? "kept" : "changed", "|", $db->value("SELECT COUNT(*) FROM {contact_activities} WHERE contact_id = ? AND text LIKE ?", [$k, "%VIP 6810%"]), "\n";
  // the only address moves with the mark that a connection wrote it; a subscription keeps its state
  $k = $contact(["phone" => "777123456"]); $m = $contact(["email" => "Jediny.T6810@example.com"]);
  $db->run("UPDATE {contacts} SET email_by_agent_at = ? WHERE id = ?", [$now, $m]);
  $db->run("INSERT INTO {odberatele} (email, stav, token, datum, contact_id) VALUES (?, 0, ?, ?, ?)", ["jediny.t6810@example.com", bin2hex(random_bytes(16)), $now, $m]);
  Contacts::merge($app, $k, $m, $me);
  $found = Contacts::findByEmail($db, "jediny.t6810@example.com"); $c = Contacts::find($db, $k);
  echo ($found["id"] ?? 0) === $k ? "found" : "nobody", "|", $c["email"], "|", $db->value("SELECT email_by_agent_at IS NOT NULL FROM {contacts} WHERE id = ?", [$k]), "|",
    $db->value("SELECT CONCAT(stav, \":\", contact_id = ?) FROM {odberatele} WHERE email = ?", [$k, "jediny.t6810@example.com"]), "|", implode(",", Contacts::ofPerson($db, "jediny.t6810@example.com")) === (string) $k ? "one" : "more", "\n";
  // two addresses: the kept one stays
  $k = $contact(["email" => "prvni.t6810@example.com"]); $m = $contact(["email" => "druhy.t6810@example.com"]); Contacts::merge($app, $k, $m, $me);
  echo Contacts::find($db, $k)["email"], "|", $db->value("SELECT email_by_agent_at IS NULL FROM {contacts} WHERE id = ?", [$k]);' "$T6810_ADMIN" 2>&1) || true
expect "4.1.2: the kept contact takes the merged one's price list when it has none; its own list stays and a note names the other" "$(sed -n 1p <<< "$T6810_OUT")" "taken|VIP 6810|kept|1"
expect "4.1.2: a kept contact without an e-mail takes the merged one's, the mark of a Claude connection included – the next enquiry finds it; a subscription not confirmed yet stays unconfirmed" \
  "$(sed -n 2p <<< "$T6810_OUT")" "found|Jediny.T6810@example.com|1|0:1|one"
expect "4.1.2: of two addresses the kept contact's own stays" "$(sed -n 3p <<< "$T6810_OUT")" "prvni.t6810@example.com|1"
sq "DELETE FROM ka_contact_activities WHERE contact_id IN (SELECT id FROM ka_contacts WHERE name LIKE 'T6810 %'); DELETE FROM ka_contacts WHERE name LIKE 'T6810 %'; DELETE FROM ka_odberatele WHERE email = 'jediny.t6810@example.com';
  DELETE FROM ka_price_lists WHERE name LIKE '% 6810'" > /dev/null
features --exact "$T6810_EXT"
