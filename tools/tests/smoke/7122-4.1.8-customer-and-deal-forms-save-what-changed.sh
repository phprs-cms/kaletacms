echo "== 4.1.8: the forms of a deal, a customer and a company save only what was changed in them; a value a colleague changed meanwhile is not taken back"
T7122_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +pipeline +poptavky
T7122_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
read -r T7122_K T7122_F T7122_D <<< "$(app_db_php 'use Kaleta\Core\Contacts; $me = (int) $a[0]; $f = Contacts::saveCompany($app, null, ["name" => "Firma 7122", "note" => "old"], $me);
  $k = Contacts::create($app, ["name" => "T7122", "email" => "t7122@example.com", "summary" => "first\nsecond"], $me); echo $k, " ", $f, " ", Kaleta\Core\Deals::save($app, null, ["title" => "T7122", "value" => "100", "currency" => "CZK", "contact_id" => $k], $me);' "$T7122_ADMIN")"
# t7122_post <file of the screen> <module&action> <form mark> <field=value>…: the body a browser posts for the form, with the typed fields
t7122_post() { local page="$1" target="$2" mark="$3"; shift 3
  php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"UTF-8\">" . file_get_contents($argv[1])); $x = new DOMXPath($d); $p = [];
    foreach ($x->query("//form[@" . $argv[2] . "]//*[@name]") as $n) { $k = $n->getAttribute("name"); $v = $n->getAttribute("value");
      if ($n->nodeName === "select") { $o = $x->query(".//option[@selected]", $n)->item(0) ?? $x->query(".//option", $n)->item(0); $v = $o?->getAttribute("value") ?? ""; }
      elseif ($n->nodeName === "textarea") { $v = str_replace("\n", "\r\n", $n->textContent); } $p[$k] = $v; }
    foreach (array_slice($argv, 3) as $f) { [$k, $v] = explode("=", $f, 2); $p[$k] = $v; } echo http_build_query($p);' "$page" "$mark" "$@" > "$WORK/t7122-body"
  curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?$target" --data-binary "@$WORK/t7122-body"; }
t7122_open() { curl -s -b "$JAR" -c "$JAR" -o "$WORK/t7122-$1" "$B/admin.php?$2"; }
t7122_deal() { sq "SELECT CONCAT_WS('/', value, currency, title) FROM ka_deals WHERE id = ${T7122_D:-0}"; }
t7122_open deal "module=pipeline&action=detail&id=$T7122_D"; t7122_open contact "module=contacts&action=detail&id=$T7122_K"; t7122_open company "module=contacts&action=company&id=$T7122_F"
app_db_php 'use Kaleta\Core\Contacts; [$me, $k, $f, $d] = array_map("intval", $a); Kaleta\Core\Deals::save($app, $d, ["value" => "777"], $me); Contacts::update($app, $k, ["summary" => "by A"], $me); Contacts::saveCompany($app, $f, ["note" => "by A"], $me);' "$T7122_ADMIN" "$T7122_K" "$T7122_F" "$T7122_D" > /dev/null
t7122_post "$WORK/t7122-deal" "module=pipeline&action=save" data-deal-form "title=Retitled"
t7122_post "$WORK/t7122-contact" "module=contacts&action=save" data-contact-form "phone=+420111"
t7122_post "$WORK/t7122-company" "module=contacts&action=company_save" data-company-form "vat_id=CZ7122"
expect "4.1.8: an older form that changes another field keeps the colleague's value, summary and note" \
  "$(t7122_deal)|$(sq "SELECT CONCAT_WS('/', summary, phone, email) FROM ka_contacts WHERE id = ${T7122_K:-0}")|$(sq "SELECT CONCAT_WS('/', note, vat_id, name) FROM ka_companies WHERE id = ${T7122_F:-0}")" \
  "777.00/CZK/Retitled|by A/+420111/t7122@example.com|by A/CZ7122/Firma 7122"
# both changed the same field: refused, theirs is named, what was typed stays in the form; saving it again is a decision
t7122_post "$WORK/t7122-deal" "module=pipeline&action=save" data-deal-form "value=500"
expect "4.1.8: the same field changed by both is refused, the message shows the saved value and the form the typed one" \
  "$(t7122_deal)|$(grep 'hlaska-chyba' "$WORK/response" | grep -c '777.00' || true)|$(grep -c 'name="value"[^>]*value="500"' "$WORK/response" || true)" "777.00/CZK/Retitled|1|1"
cp "$WORK/response" "$WORK/t7122-deal"; t7122_post "$WORK/t7122-deal" "module=pipeline&action=save" data-deal-form
expect "4.1.8: … saved once more on purpose" "$(t7122_deal)" "500.00/CZK/Retitled"
T7122_COMPANIES=$(sq "SELECT COUNT(*) FROM ka_companies")
t7122_post "$WORK/t7122-contact" "module=contacts&action=save" data-contact-form "summary=by B" "company_new=Nová 7122"
t7122_post "$WORK/t7122-company" "module=contacts&action=company_save" data-company-form "note=by B"
expect "4.1.8: … a customer and a company alike; no company is made by the refused form" \
  "$(sq "SELECT summary FROM ka_contacts WHERE id = ${T7122_K:-0}")|$(sq "SELECT note FROM ka_companies WHERE id = ${T7122_F:-0}")|$(($(sq "SELECT COUNT(*) FROM ka_companies") - T7122_COMPANIES))" "by A|by A|0"
sq "DELETE FROM ka_deal_stage_history WHERE deal_id = ${T7122_D:-0}; DELETE FROM ka_deals WHERE id = ${T7122_D:-0}; DELETE FROM ka_contacts WHERE id = ${T7122_K:-0}; DELETE FROM ka_companies WHERE id = ${T7122_F:-0}" > /dev/null; setting extensions "$T7122_EXT"
