echo "== 4.1.3: behind Cloudflare one visitor over a limit stops only himself; System status says when the setting is missing"
sq "DROP TABLE IF EXISTS ka_t6850_set; CREATE TABLE ka_t6850_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('firewall_proxy')" > /dev/null
sq "DELETE FROM ka_kontrola_ip WHERE typ IN ('hledani', 'odber', 'souhlas')" > /dev/null
# a request in a process of its own: <proxy setting> <remote address> <CF-Connecting-IP> <php>
t6850_as() { setting firewall_proxy "$1"; (cd "$WORK/web" && T6850_IP="$2" T6850_CF="$3" php -r '$_SERVER = ["REQUEST_METHOD" => "GET", "REQUEST_URI" => "/hledani?q=kontakt", "SCRIPT_NAME" => "/index.php", "REMOTE_ADDR" => getenv("T6850_IP"), "HTTP_HOST" => "127.0.0.1"]
  + (getenv("T6850_CF") !== "" ? ["HTTP_CF_CONNECTING_IP" => getenv("T6850_CF")] : []) + $_SERVER; $_GET = ["q" => "kontakt"];
  require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); $app->applyTimezone(); '"$4"); }
T6850_SEARCH='for ($i = 0; $i < 31; $i++) { $status = (new Kaleta\Front\Kernel($app))->handle()->status; } echo $status;'
T6850_ONCE='echo (new Kaleta\Front\Kernel($app))->handle()->status;'
expect "4.1.3: one visitor behind Cloudflare searches too often – refused; another one at the same Cloudflare address still searches" \
  "$(t6850_as cloudflare 173.245.48.5 198.51.100.1 "$T6850_SEARCH")|$(t6850_as cloudflare 173.245.48.5 198.51.100.2 "$T6850_ONCE")" "429|200"
expect "4.1.3: a site without Cloudflare counts the address of the connection, whatever the header says" \
  "$(t6850_as '' 192.0.2.85 '' "$T6850_SEARCH")|$(t6850_as '' 192.0.2.85 198.51.100.9 "$T6850_ONCE")|$(t6850_as '' 192.0.2.86 '' "$T6850_ONCE")" "429|429|200"
T6850_HEALTH='foreach ([[false, null], [true, null], [false, false]] as [$leaving, $details]) { $found = "-"; foreach (Kaleta\Core\Language::runWith("en", fn () => Kaleta\Core\Health::checks($app, $leaving, $details), "admin-") as $c) { if ($c["nazev"] === "Cloudflare") { $found = $c["stav"] . ":" . (str_contains($c["odkazy"][0]["url"] ?? "", "tab=firewall") ? "link" : "no link"); } } echo $found, " "; }'
expect "4.1.3: System status warns an administrator who comes through Cloudflare while the setting is empty – not the monitoring, nobody else, and the setting stays as it was" \
  "$(t6850_as '' 173.245.48.5 198.51.100.1 "$T6850_HEALTH")|$(setting_stored firewall_proxy)|$(t6850_as cloudflare 173.245.48.5 198.51.100.1 "$T6850_HEALTH")|$(t6850_as '' 192.0.2.85 198.51.100.1 "$T6850_HEALTH")" \
  "varovani:link - - ||- - - |- - - "
sq "DELETE FROM ka_kontrola_ip WHERE typ IN ('hledani', 'odber', 'souhlas'); DELETE FROM ka_nastaveni WHERE promenna = 'firewall_proxy'; INSERT INTO ka_nastaveni SELECT * FROM ka_t6850_set; DROP TABLE ka_t6850_set" > /dev/null
