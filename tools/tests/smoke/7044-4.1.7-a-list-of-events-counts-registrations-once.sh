echo "== 4.1.7: a list of events reads the registrations once, not once per event – and counts the same"
mcp create_collection '{"name":"Akce S7044","slug":"akce-s7044","preset":"events"}' > /dev/null
S7044_IDK=$(sq "SELECT idk FROM ka_kolekce WHERE seo_link = 'akce-s7044'"); S7044_START="$(site_date '+3 days') 18:00"
mcp save_collection_items "$(php -r '$i = []; foreach (["kurz", "kurz-2", "tydenni", "volno", "dalsi", "posledni"] as $s) { $i[] = ["name" => "S7044 $s", "slug" => $s, "visible" => true,
  "values" => ["start" => $argv[1], "capacity" => "5"] + ($s === "tydenni" ? ["repeat" => "weekly"] : [])]; } echo json_encode(["collection" => "akce-s7044", "items" => $i]);' "$S7044_START")" > /dev/null
s7044_sent() { sq "INSERT INTO ka_poptavky (datum, formular, zdroj, stranka, email, data) VALUES ('$2', 'S7044', '${3:-kolekce:$S7044_IDK}', '$1', 's7044@example.cz', '[]')" > /dev/null; }
S7044_NOW=$(site_time)
for s7044_page in /akce-s7044/kurz /en/akce-s7044/kurz '/AKCE-S7044/Kurz?src=mail' '/akce-s7044/kurz-2?src=/x' /x/akce-s7044/akce-s7044/volno /akce-s7044/volno/neco /jina/kurz; do s7044_sent "$s7044_page" "$S7044_NOW"; done
s7044_sent /akce-s7044/kurz "$S7044_NOW" kolekce:999999                                        # another collection's form
s7044_sent /akce-s7044/kurz "$S7044_NOW"; sq "UPDATE ka_poptavky SET kategorie = 'spam' WHERE formular = 'S7044' ORDER BY idp DESC LIMIT 1" > /dev/null
s7044_sent /akce-s7044/tydenni "$(site_time '-30 days')"; s7044_sent /akce-s7044/tydenni "$S7044_NOW"   # last month's class and this week's
s7044_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db();
  use Kaleta\Builder\{Build, Collections}; use Kaleta\Core\Calendar; $c = Collections::bySlug($db, "akce-s7044");
  $selects = fn (): int => (int) ($db->one("SHOW SESSION STATUS LIKE \"Com_select\"")["Value"] ?? 0); '"$1"); }
expect "4.1.7: one event counts what it did – any language version and case, not another event, collection or last month's class" \
  "$(s7044_php '[$items] = Collections::items($db, (int) $c["idk"], "", 50); $f = Calendar::fields($c); $all = Calendar::registrations($db, $c); $n = [];
    foreach ($items as $i) { $n[$i["seo_link"]] = Calendar::registered($db, $c, $i, $f) . "=" . Calendar::registered($db, $c, $i, $f, $all); } ksort($n); echo json_encode($n);')" \
  '{"dalsi":"0=0","kurz":"3=3","kurz-2":"1=1","posledni":"0=0","tydenni":"1=1","volno":"1=1"}'
s7044_list='$list = function (int $count) use ($app): string { [$build] = Build::sanitize(["v" => 1, "deti" => [["typ" => "kolekce", "obsah" => ["kolekce" => "akce-s7044", "pocet" => $count, "razeni" => "nazev"], "deti" => [["typ" => "nadpis", "znacka" => "h3", "obsah" => ["text" => "{{nazev}}: {{places_left}}"]]]]]]);
  return Build::render($app, $build)["html"]; };'
expect "4.1.7: the list shows the places left" "$(s7044_php "$s7044_list"' preg_match_all("#S7044 [a-z0-9-]+: \d#", $list(50), $m); sort($m[0]); echo implode(", ", $m[0]);')" \
  "S7044 dalsi: 5, S7044 kurz-2: 4, S7044 kurz: 2, S7044 posledni: 5, S7044 tydenni: 4, S7044 volno: 4"
expect "4.1.7: six cards ask the database as often as two" "$(s7044_php "$s7044_list"' $list(6); $n = []; foreach ([2, 6] as $count) { $a = $selects(); $list($count); $n[] = $selects() - $a; } echo $n[0] === $n[1] ? "same" : json_encode($n);')" "same"
sq "DELETE FROM ka_poptavky WHERE formular = 'S7044'" > /dev/null; mcp delete_collection '{"collection":"akce-s7044","confirm":true}' > /dev/null
