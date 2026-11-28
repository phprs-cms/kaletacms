echo "== 3.55 A4: a new enquiry from the same address ends the waiting – never failing the visitor's form; a customer's quote decision ends it too"
W5120_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +poptavky +applications +quotes
w5120_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db(); $a = array_slice($argv, 1); '"$1" -- "${@:2}"); }
W5120_PAGE=$(w5120_php '[$b] = Kaleta\Builder\Build::sanitize(["deti" => [
    ["typ" => "formular", "id" => "wf5120", "obsah" => ["nazev" => "Waiting 5120", "pole" => [["popisek" => "Name", "typ" => "text", "povinne" => true], ["popisek" => "E-mail", "typ" => "email", "povinne" => false]]]],
    ["typ" => "formular", "id" => "wj5120", "obsah" => ["nazev" => "Job 5120", "ucel" => "uchazec", "pole" => [["popisek" => "Name", "typ" => "text", "povinne" => true], ["popisek" => "E-mail", "typ" => "email", "povinne" => true]]]]]]);
  echo $db->insert("stranky", ["seo_link" => "w5120-form", "titulek" => "Form 5120", "text" => "", "zobrazit" => 1, "v_menu" => 0, "zmeneno" => date("Y-m-d H:i:s"), "stavba" => json_encode($b, JSON_UNESCAPED_UNICODE)]);')
W5120_SOURCE="stranka:$W5120_PAGE"
rm -f "$WORK"/web/storage/cache/stranky/*.html
w5120_sign() { local t; t=$(( $(date +%s) - 10 )); echo "$t $(php -r 'echo hash_hmac("sha256", $argv[1], $argv[2]);' "$1|$t" "$(setting_plain secret_key)")"; }
# w5120_form <element> <e-mail>: the form as the browser sends it; prints the redirect
w5120_form() {
  local sig; sq "DELETE FROM ka_kontrola_ip WHERE typ = 'formular'" > /dev/null; sig=$(w5120_sign "formular|$W5120_SOURCE|$1")
  curl -s -o /dev/null -w '%{redirect_url}' -X POST "$B/form" -d "zdroj=$W5120_SOURCE" -d "prvek=$1" -d zpet=/w5120-form -d "as_cas=${sig% *}" -d "as_podpis=${sig#* }" -d "p0=Pat 5120" --data-urlencode "p1=$2"
}
w5120_ok() { printf '%s' "$1" | grep -q 'result=ok' && echo ok || echo "$1"; }
# w5120_waiting <e-mail> [idp]: an open enquiry of that address waiting since two days
w5120_waiting() { sq "INSERT INTO ka_poptavky (datum, formular, email, data, stav, waiting_since) VALUES ('$(site_time '-3 days')', 'Earlier 5120', '$1', '[]', 1, '$(site_time '-2 days')'); SELECT LAST_INSERT_ID();"; }
w5120_waits() { sq "SELECT IF(waiting_since IS NULL, 'no', 'yes') FROM ka_poptavky WHERE idp = $1"; }

W5120_A=$(w5120_waiting 'Jana.Waits5120@Example.cz')
W5120_OTHER=$(w5120_waiting 'someone.else5120@example.cz')
W5120_NOADDR=$(sq "INSERT INTO ka_poptavky (datum, formular, email, data, stav, waiting_since) VALUES ('$(site_time '-3 days')', 'Earlier 5120', '', '[]', 1, '$(site_time '-2 days')'); SELECT LAST_INSERT_ID();")
W5120_R1=$(w5120_form wf5120 'jana.waits5120@example.CZ')
W5120_NEW=$(sq "SELECT MAX(idp) FROM ka_poptavky WHERE formular = 'Waiting 5120'")
expect "3.55 A4: a submission from the same address in another letter case ends the waiting; another address and an enquiry without one keep waiting; the new one does not wait" \
  "$(w5120_ok "$W5120_R1")|$(w5120_waits "$W5120_A")|$(w5120_waits "$W5120_OTHER")|$(w5120_waits "$W5120_NOADDR")|$(w5120_waits "$W5120_NEW")" "ok|no|yes|yes|no"
W5120_R2=$(w5120_form wf5120 '')
expect "3.55 A4: a submission without an address ends nothing" "$(w5120_ok "$W5120_R2")|$(w5120_waits "$W5120_OTHER")|$(w5120_waits "$W5120_NOADDR")" "ok|yes|yes"
# a job application through Applications returns before the enquiry is stored – it ends nothing
W5120_R3=$(w5120_form wj5120 'someone.else5120@example.cz')
expect "3.55 A4: a job application stored in Applications ends nothing" "$(w5120_ok "$W5120_R3")|$(w5120_waits "$W5120_OTHER")" "ok|yes"
# import_enquiries is not a customer answering
mcp import_enquiries '{"source":"breakdance","entries":[{"date":"2026-11-01 09:30","form":"Contact","fields":{"Name":"Old 5120","E-mail":"someone.else5120@example.cz"}}]}' > "$WORK/response"
expect "3.55 A4: an imported old entry from the address ends nothing" "$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE zdroj = 'import:breakdance' AND email = 'someone.else5120@example.cz'")|$(w5120_waits "$W5120_OTHER")" "1|yes"

# the clearing fails (the column missing, as while a migration waits): the visitor still gets ok and the notification is queued
W5120_MAIL0=$(sq "SELECT COUNT(*) FROM ka_posta")
w5120_form wf5120 'baseline5120@example.cz' > /dev/null
W5120_MAIL1=$(sq "SELECT COUNT(*) FROM ka_posta")
sq "ALTER TABLE ka_poptavky DROP KEY ix_poptavky_waiting, CHANGE waiting_since waiting_since_5120 DATETIME NULL" > /dev/null
W5120_R4=$(w5120_form wf5120 'someone.else5120@example.cz')
W5120_MAIL2=$(sq "SELECT COUNT(*) FROM ka_posta")
sq "ALTER TABLE ka_poptavky CHANGE waiting_since_5120 waiting_since DATETIME NULL, ADD KEY ix_poptavky_waiting (waiting_since)" > /dev/null
expect "3.55 A4: with the clearing failing the form answers ok, the enquiry is stored and its notification queued as without the failure" \
  "$(w5120_ok "$W5120_R4")|$(sq "SELECT COUNT(*) FROM ka_poptavky WHERE formular = 'Waiting 5120' AND email = 'someone.else5120@example.cz'")|$((W5120_MAIL2 - W5120_MAIL1))|$(w5120_waits "$W5120_OTHER")" \
  "ok|1|$((W5120_MAIL1 - W5120_MAIL0))|yes"
expect "3.55 A4: the column is back as the schema has it" "$(sq "SELECT CONCAT(column_type, '|', is_nullable) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ka_poptavky' AND column_name = 'waiting_since'")" "datetime|YES"

# a customer's decision on a quote made from the enquiry ends its waiting
W5120_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('quote_customer_decision', '1')" > /dev/null
W5120_Q_ENQ=$(w5120_waiting 'quote5120@example.cz')
W5120_LINK=$(w5120_php '$q = Kaleta\Core\Quotes::save($app, null, ["enquiry_id" => (int) $a[0], "customer" => ["name" => "Quote 5120", "email" => "quote5120@example.cz"],
    "lines" => [["name" => "Service 5120", "quantity" => 1, "unit" => "h", "unit_price" => 100, "vat_rate" => 21]]], (int) $a[1]);
  $f = Kaleta\Core\Quotes::finalise($app, $q["id"], (int) $a[1]); echo Kaleta\Core\QuoteDelivery::issueLink($app, $f["id"], 0);' "$W5120_Q_ENQ" "$W5120_ADMIN")
W5120_TOKEN="${W5120_LINK##*/}"
W5120_BEFORE=$(w5120_waits "$W5120_Q_ENQ")
W5120_DECIDED=$(curl -s -o /dev/null -w '%{redirect_url}' -X POST "$B/quote/$W5120_TOKEN" -d decision=accept | sed 's/.*?//')
expect "3.55 A3: the customer accepts a quote made from the waiting enquiry – the enquiry no longer waits and stays open" \
  "$W5120_BEFORE|$W5120_DECIDED|$(sq "SELECT status FROM ka_quotes WHERE enquiry_id = $W5120_Q_ENQ")|$(w5120_waits "$W5120_Q_ENQ")|$(sq "SELECT stav FROM ka_poptavky WHERE idp = $W5120_Q_ENQ")" "yes|decision=done|accepted|no|1"

sq "DELETE FROM ka_quotes WHERE enquiry_id = $W5120_Q_ENQ; DELETE FROM ka_nastaveni WHERE promenna = 'quote_customer_decision';
  DELETE FROM ka_poptavky WHERE formular IN ('Waiting 5120', 'Earlier 5120') OR (zdroj = 'import:breakdance' AND email = 'someone.else5120@example.cz');
  DELETE FROM ka_applications WHERE email = 'someone.else5120@example.cz'; DELETE FROM ka_stranky WHERE ids = $W5120_PAGE" > /dev/null
features --exact "$W5120_EXT"
