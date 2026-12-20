echo "== 4.1.7: the dashboard, Redirects and the daily job check only as many missing addresses as they show; the suggestions stay the same"
sq "DROP TABLE IF EXISTS ka_s7046; CREATE TABLE ka_s7046 AS SELECT * FROM ka_nenalezeno; DELETE FROM ka_nenalezeno" > /dev/null
s7046_php() { (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = new Kaleta\Core\App(require "config.php"); $app->applyTimezone(); $db = $app->db();
  use Kaleta\Core\{Clock, NotFound, RedirectMatcher, Language}; $selects = fn (): int => (int) ($db->one("SHOW SESSION STATUS LIKE \"Com_select\"")["Value"] ?? 0);
  $fill = function (int $from, int $to) use ($db): void { foreach (range($from, $to) as $n) { $db->insert("nenalezeno", ["cesta" => "stara-s7046/adresa-" . $n, "pocet" => 1000 - $n, "naposledy" => Clock::now()]); } }; '"$1"); }
expect "4.1.7: five addresses asked for – the same queries over ten waiting as over two hundred, the most visited first" \
  "$(s7046_php '$n = []; $fill(1, 5); NotFound::pending($app, 60, 5); foreach ([[6, 10], [11, 200]] as [$from, $to]) { $fill($from, $to); $a = $selects(); $out = NotFound::pending($app, 60, 5); $n[] = $selects() - $a; }
    echo $n[0] === $n[1] ? "same" : json_encode($n), "|", count($out), "|", $out[0]["cesta"], "|", count(NotFound::pending($app, 60, 500));')" "same|5|stara-s7046/adresa-1|200"
mcp create_page '{"title":"Cenik S7046","slug":"cenik-s7046","content":"<p>x</p>","visible":true}' > "$WORK/response"; S7046_ID=$(mcp_value id)
expect "4.1.7: the suggestions are those of the score of every page" \
  "$(s7046_php '$paths = ["blog/cenik-s7046.html", "sluzby/cenik-s7046", "cenik-s7046-2019", "uplne-jine-xyzq", "a"]; $languages = [Language::defaults($app->settings()), ...Language::additional($app->settings())]; $ok = [];
    $found = RedirectMatcher::suggestions($app, array_map(fn (string $p): array => ["cesta" => $p], $paths));
    foreach ($paths as $p) { $scores = []; foreach (RedirectMatcher::targets($app) as $t) { $scores[$t] = RedirectMatcher::score($p, $t, $languages); } arsort($scores); $best = reset($scores);
      $ok[] = ($found[$p] ?? null) === ($best < RedirectMatcher::MIN_SCORE ? null : ["to" => (string) key($scores), "score" => count(array_keys($scores, $best, true)) > 1 ? min($best, 70) : $best]); }
    echo json_encode($ok), $found["blog/cenik-s7046.html"]["score"], "|", $found["sluzby/cenik-s7046"]["score"];')" "[true,true,true,true,true]95|90"
mcp trash_page "{\"id\":$S7046_ID}" > /dev/null
sq "DELETE FROM ka_nenalezeno; INSERT INTO ka_nenalezeno SELECT * FROM ka_s7046; DROP TABLE ka_s7046" > /dev/null
