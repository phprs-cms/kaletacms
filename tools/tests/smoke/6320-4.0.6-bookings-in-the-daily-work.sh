echo "== 4.0.6: booking requests on the Dashboard and in My work, a manual booking from a customer or an enquiry"
K6320_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'"); features +bookings +poptavky +customers
# the front desk has Bookings only, the office Bookings with Enquiries and Customers, the writer neither
K6320_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD")
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, admin, posledni_login, potvrzeno) VALUES ('k6320-desk', '$K6320_HASH', 'Desk', '', 0, '$(site_time)', '$(site_time)'),
    ('k6320-office', '$K6320_HASH', 'Office', '', 0, '$(site_time)', '$(site_time)'), ('k6320-writer', '$K6320_HASH', 'Writer', '', 0, '$(site_time)', '$(site_time)');
  INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT u.idu, m.ident FROM ka_uzivatele u JOIN (SELECT 'bookings' AS ident UNION SELECT 'enquiries' UNION SELECT 'contacts') m
    WHERE u.user = 'k6320-office' OR (u.user = 'k6320-desk' AND m.ident = 'bookings') OR (u.user = 'k6320-writer' AND m.ident <> 'bookings')" > /dev/null
K6320_DESK=$(login_jar k6320-desk); K6320_OFFICE=$(login_jar k6320-office); K6320_WRITER=$(login_jar k6320-writer)

# two requests that wait (the later one entered first), one whose time is over, a confirmed and a declined one
sq "INSERT INTO ka_booking_services (name, duration_min) VALUES ('Visit 6320', 60); INSERT INTO ka_booking_staff (name) VALUES ('Person 6320')" > /dev/null
K6320_SERVICE=$(sq "SELECT id FROM ka_booking_services WHERE name = 'Visit 6320'"); K6320_STAFF=$(sq "SELECT id FROM ka_booking_staff WHERE name = 'Person 6320'")
K6320_N0=$(sq "SELECT COUNT(*) FROM ka_bookings WHERE status = 'pending' AND starts_at > '$(site_time)'")
k6320_booking() { sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, token_hash, created_at) VALUES ($K6320_SERVICE, $K6320_STAFF, '$(site_time "$2")', '$(site_time "$2 +1 hour")', '$1', 'guest-6320@example.com', '$3', SHA2('$1', 256), '$(site_time)')" > /dev/null; sq "SELECT id FROM ka_bookings WHERE name = '$1'"; }
K6320_LATE=$(k6320_booking 'Guest late 6320' '+9 days' pending); K6320_SOON=$(k6320_booking 'Guest soon 6320' '+2 days' pending)
K6320_REST="$(k6320_booking 'Guest over 6320' '-3 days' pending) $(k6320_booking 'Guest sure 6320' '+3 days' confirmed) $(k6320_booking 'Guest no 6320' '+4 days' declined)"
K6320_N=$((K6320_N0 + 2))
k6320_tile() { php -r 'preg_match("~<a[^>]*href=\"[^\"]*module=bookings&amp;status=pending&amp;view=vse\"[^>]*>(.*?)</a>~s", (string) file_get_contents($argv[1]), $m); echo preg_match("~\d+~", strip_tags($m[1] ?? ""), $n) ? $n[0] : "none";' -- "$WORK/response"; }
k6320_list() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\"?>" . file_get_contents($argv[1])); $x = new DOMXPath($d); $ids = [];
  foreach ($x->query("//section[@data-list=\"bookings\"]//tr[@data-booking]") as $tr) { $ids[] = $tr->getAttribute("data-booking"); }
  echo $x->query("//section[@data-list=\"bookings\"]")->length, "|", trim((string) $x->evaluate("string(//section[@data-list=\"bookings\"]/h2/small)")), "|", implode(",", array_values(array_intersect($ids, explode(",", $argv[2]))));' -- "$WORK/response" "$(echo "$K6320_LATE $K6320_SOON $K6320_REST" | tr ' ' ',')"; }
k6320_badge() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); echo Kaleta\Admin\Modules\Bookings::badge($app);'); }
admin_page '' > /dev/null; K6320_TILE=$(k6320_tile); admin_page 'module=my_work' > /dev/null
expect "4.0.6: the Dashboard tile, the menu badge and the list in My work have one number; the list starts with the nearest appointment, without what is over, confirmed or declined" \
  "$K6320_TILE|$(k6320_badge)|$(k6320_list)" "$K6320_N|$K6320_N|1|$K6320_N|$K6320_SOON,$K6320_LATE"
admin_page_as 'module=my_work' "$K6320_DESK" > /dev/null
K6320_ROW="$(k6320_list)|$(grep -c 'Guest soon 6320' "$WORK/response")|$(grep -c "module=bookings&amp;action=detail&amp;id=$K6320_SOON\"" "$WORK/response")"
admin_page_as 'module=my_work' "$K6320_WRITER" > /dev/null
expect "4.0.6: whoever may open Bookings sees everybody's requests with the name and the way to the booking; a user without the section sees nothing of them" \
  "$K6320_ROW|$(k6320_list)|$(grep -c 'Guest soon 6320' "$WORK/response" || true)" "1|$K6320_N|$K6320_SOON,$K6320_LATE|1|1|0|||0"

# MCP my_work: an additive key by number, service and time – never who asked
k6320_mcp() { mcp_as "$1" my_work '{}' > "$WORK/response"; mcp_text; php -r '$w = json_decode((string) file_get_contents($argv[1]), true) ?: []; $r = array_values(array_filter($w["bookings_waiting"] ?? [], fn ($b) => $b["id"] === (int) $argv[2]))[0] ?? null;
  echo isset($w["bookings_waiting"]) ? count($w["bookings_waiting"]) . (str_contains($w["reasons"], "requests of the whole site, counted in total") ? " explained" : "") : "no key", "|", $r === null ? "-" : implode(",", array_keys($r)) . "|" . $r["title"] . "|" . $r["starts_at"], "|", $w["total"] ?? "?";' -- "$WORK/text" "$K6320_SOON"; echo "|$(grep -c 'Guest\|guest-6320' "$WORK/text" || true)"; }
K6320_AT=$(sq "SELECT DATE_FORMAT(starts_at, '%Y-%m-%d %H:%i') FROM ka_bookings WHERE id = $K6320_SOON")
K6320_T=$(api_token f "$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'k6320-desk'")" k6320 all)
K6320_M=$(k6320_mcp "$K6320_T"); sq "UPDATE ka_api_tokeny SET idu = (SELECT idu FROM ka_uzivatele WHERE user = 'k6320-writer') WHERE nazev = 'k6320'" > /dev/null
expect "4.0.6 my_work: bookings_waiting with the number, the service and the time, no name or e-mail of the customer; no key without the section" \
  "$K6320_M|$(k6320_mcp "$K6320_T" | cut -d'|' -f1,2,4)" "$K6320_N explained|id,title,status,starts_at,admin_url|Visit 6320|$K6320_AT|$K6320_N|0|no key|-|0"

# the records a booking can start from; the labels of the form are the site's own
sq "INSERT INTO ka_contacts (email, email_norm, name, phone, source, created_at, updated_at) VALUES ('customer-6320@example.com', 'customer-6320@example.com', 'Customer \"C\" 6320', '+420 606 111 222', 'manual', '$(site_time)', '$(site_time)');
  INSERT INTO ka_contacts (email, name, phone, source, created_at, updated_at, anonymised_at) VALUES ('', 'Gone 6320', '', 'manual', '$(site_time)', '$(site_time)', '$(site_time)');
  INSERT INTO ka_poptavky (datum, formular, email, data, stav, kategorie) VALUES
    ('$(site_time)', 'K6320 ok', 'asker-6320@example.com', '[[\"Firma\",\"Acme 6320\"],[\"Jméno a příjmení\",\"Asker 6320\"],[\"Váš mobil\",\"777 333 444\"],[\"Zpráva\",\"Please call\"]]', 0, ''),
    ('$(site_time)', 'K6320 spam', 'spam-6320@example.com', '[[\"Jméno\",\"Spam 6320\"]]', 0, 'spam');
  INSERT INTO ka_poptavky (datum, formular, email, data, stav, anonymizovano) VALUES ('$(site_time)', 'K6320 gone', 'left-6320@example.com', '[[\"Jméno\",\"Left 6320\"]]', 1, '$(site_time)')" > /dev/null
K6320_C=$(sq "SELECT id FROM ka_contacts WHERE email = 'customer-6320@example.com'"); K6320_CGONE=$(sq "SELECT id FROM ka_contacts WHERE name = 'Gone 6320'")
K6320_E=$(sq "SELECT idp FROM ka_poptavky WHERE formular = 'K6320 ok'"); K6320_ESPAM=$(sq "SELECT idp FROM ka_poptavky WHERE formular = 'K6320 spam'"); K6320_EGONE=$(sq "SELECT idp FROM ka_poptavky WHERE formular = 'K6320 gone'")
# k6320_form <jar> <query>: name/e-mail/phone/note of the new booking form; the whole form without its token is in $WORK/k6320-form
k6320_form() { curl -s -b "$1" -c "$1" -o "$WORK/response" "$B/admin.php?module=bookings&action=new$2"; php -r 'preg_match("~<form class=\"formular\".*?</form>~s", (string) file_get_contents($argv[1]), $m); $f = preg_replace("~name=\"_csrf\" value=\"[^\"]*\"~", "", $m[0] ?? "no form");
  file_put_contents($argv[2], $f); $d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\"?>" . $f); $x = new DOMXPath($d);
  echo implode("/", array_map(fn ($n) => $x->evaluate("string(//input[@name=\"$n\"]/@value)"), ["jmeno", "email", "telefon"])), "/", $x->evaluate("string(//textarea)");' -- "$WORK/response" "$WORK/k6320-form"; }
K6320_LOG="SELECT CONCAT((SELECT COUNT(*) FROM ka_protokol WHERE modul IN ('bookings', 'enquiries', 'contacts')), '/', (SELECT COUNT(*) FROM ka_bookings), '/', (SELECT stav FROM ka_poptavky WHERE idp = $K6320_E), '/', (SELECT updated_at FROM ka_contacts WHERE id = $K6320_C))"
K6320_BEFORE=$(sq "$K6320_LOG")
expect "4.0.6: a new booking starts with the customer's or the enquiry's name, e-mail and phone (escaped, found under the form's own labels)" \
  "$(k6320_form "$K6320_OFFICE" "&contact=$K6320_C")|$(k6320_form "$K6320_OFFICE" "&enquiry=$K6320_E")" "Customer \"C\" 6320/customer-6320@example.com/+420 606 111 222/|Asker 6320/asker-6320@example.com/777 333 444/"
expect "4.0.6: opening the form writes nothing – no log, no booking, the enquiry stays new" "$(sq "$K6320_LOG")" "$K6320_BEFORE"
# a number in the address never reveals anything: without the right, for spam, an anonymised or a missing record the form is the plain empty one
K6320_DIFF=""; for jar in "$K6320_DESK" "$K6320_OFFICE"; do
  k6320_form "$jar" "" > /dev/null; cp "$WORK/k6320-form" "$WORK/k6320-plain"
  queries="&contact=$K6320_CGONE &contact=99999999 &contact=-1 &enquiry=$K6320_ESPAM &enquiry=$K6320_EGONE &enquiry=99999999 &enquiry[]=$K6320_E"
  [ "$jar" = "$K6320_DESK" ] && queries="&contact=$K6320_C &enquiry=$K6320_E $queries"
  for q in $queries; do k6320_form "$jar" "$(printf %s "$q" | sed 's/\[\]/%5B%5D/')" > /dev/null; cmp -s "$WORK/k6320-form" "$WORK/k6320-plain" || K6320_DIFF="$K6320_DIFF $q"; done; done
expect "4.0.6: somebody else's, spam, anonymised and missing records give exactly the empty form" "$(grep -c 'name="jmeno"' "$WORK/k6320-plain")|$K6320_DIFF" "1|"
# a booking joins its customer by the e-mail only: the form says so to whoever may open Customers
k6320_form "$K6320_OFFICE" "&contact=$K6320_C" > /dev/null; K6320_HINT=$(grep -c 'data-booking-customer' "$WORK/k6320-form" || true); k6320_form "$K6320_DESK" "" > /dev/null
expect "4.0.6: the new booking form says that a booking joins the customer by the e-mail; not without Customers" "$K6320_HINT|$(grep -c 'data-booking-customer' "$WORK/k6320-form" || true)" "1|0"
features --exact novinky bookings claude
expect "4.0.6: with Customers and Enquiries switched off the address fills in nothing" "$(k6320_form "$K6320_OFFICE" "&contact=$K6320_C")|$(k6320_form "$K6320_OFFICE" "&enquiry=$K6320_E")" "///|///"
features +bookings +poptavky +customers

# a refused save: what was typed wins over the address, once – the next new booking starts clean
k6320_form "$K6320_OFFICE" "&contact=$K6320_C" > /dev/null
curl -s -b "$K6320_OFFICE" -c "$K6320_OFFICE" -o /dev/null -X POST "$B/admin.php?module=bookings&action=create" -d "_csrf=$(csrf)" -d sluzba=0 -d osoba=0 -d den=2030-01-02 -d cas=10:00 --data-urlencode 'jmeno=Typed 6320' -d email=typed-6320@example.com -d telefon=608111222 -d poznamka=typed-note
expect "4.0.6: after a refused save the form keeps what was typed, then the next one starts from the address or empty" \
  "$(k6320_form "$K6320_OFFICE" "&contact=$K6320_C")|$(k6320_form "$K6320_OFFICE" "&contact=$K6320_C")|$(k6320_form "$K6320_OFFICE" "")" \
  "Typed 6320/typed-6320@example.com/608111222/typed-note|Customer \"C\" 6320/customer-6320@example.com/+420 606 111 222/|///"

# the links: on the customer and the enquiry, only with Bookings, never on spam or an anonymised record
k6320_link() { admin_page_as "$2" "$1" > /dev/null; grep -o 'href="[^"]*" data-record-book' "$WORK/response" | sed 's/.*action=new&amp;//; s/" data-record-book//' || true; }
expect "4.0.6: Book an appointment on the customer and the enquiry; none for spam, an anonymised record or a user without Bookings" \
  "$(k6320_link "$K6320_OFFICE" "module=contacts&action=detail&id=$K6320_C")|$(k6320_link "$K6320_OFFICE" "module=enquiries&action=detail&id=$K6320_E")|$(k6320_link "$K6320_OFFICE" "module=contacts&action=detail&id=$K6320_CGONE")$(k6320_link "$K6320_OFFICE" "module=enquiries&action=detail&id=$K6320_ESPAM")$(k6320_link "$K6320_OFFICE" "module=enquiries&action=detail&id=$K6320_EGONE")|$(k6320_link "$K6320_WRITER" "module=contacts&action=detail&id=$K6320_C")$(k6320_link "$K6320_WRITER" "module=enquiries&action=detail&id=$K6320_E")" \
  "contact=$K6320_C|enquiry=$K6320_E||"

# more requests than the list shows: one number everywhere, the list says it is only the nearest ones and leads to all
sq "INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, status, token_hash, created_at)
  WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 55) SELECT $K6320_SERVICE, $K6320_STAFF, '$(site_time '+20 days')', '$(site_time '+20 days +1 hour')', CONCAT('Crowd 6320 ', i), '', 'pending', SHA2(CONCAT('crowd-6320-', i), 256), '$(site_time)' FROM n" > /dev/null
admin_page '' > /dev/null; K6320_TILE=$(k6320_tile); admin_page 'module=my_work' > /dev/null
expect "4.0.6: above the length of the list the tile, the badge and the heading still have one number; the list names how many it shows" \
  "$K6320_TILE|$(k6320_badge)|$(k6320_list | cut -d'|' -f2)|$(grep -c '<tr data-booking=' "$WORK/response")|$(grep -c 'data-list-more.*module=bookings&amp;status=pending' "$WORK/response" || true)" "$((K6320_N + 55))|$((K6320_N + 55))|$((K6320_N + 55))|50|1"

# nothing waits: no tile; Bookings off: no tile and no list even while requests wait
features -bookings; admin_page '' > /dev/null; K6320_OFF=$(k6320_tile); admin_page 'module=my_work' > /dev/null; K6320_OFF="$K6320_OFF|$(k6320_list)"; features +bookings
sq "DROP TABLE IF EXISTS ka_k6320_wait; CREATE TABLE ka_k6320_wait AS SELECT id FROM ka_bookings WHERE status = 'pending'; UPDATE ka_bookings SET status = 'declined' WHERE status = 'pending'" > /dev/null
admin_page '' > /dev/null
expect "4.0.6: no tile and no list with Bookings off, no tile when nothing waits" "$K6320_OFF|$(k6320_tile)" "none|0|||none"

sq "UPDATE ka_bookings SET status = 'pending' WHERE id IN (SELECT id FROM ka_k6320_wait); DROP TABLE ka_k6320_wait; DELETE FROM ka_bookings WHERE service_id = $K6320_SERVICE; DELETE FROM ka_booking_services WHERE id = $K6320_SERVICE; DELETE FROM ka_booking_staff WHERE id = $K6320_STAFF;
  DELETE FROM ka_contacts WHERE id IN ($K6320_C, $K6320_CGONE); DELETE FROM ka_poptavky WHERE formular LIKE 'K6320 %'; DELETE FROM ka_api_tokeny WHERE nazev = 'k6320';
  DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 'k6320-%'); DELETE FROM ka_uzivatele WHERE user LIKE 'k6320-%'" > /dev/null
features --exact "$K6320_EXT"; rm -f "$WORK/k6320-form" "$WORK/k6320-plain"
