echo "== 4.1.8: merging two customers never cuts a summary"
T7124_ADMIN=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'admin'")
T7124_OUT=$(app_db_php 'use Kaleta\Core\Contacts; $me = (int) $a[0];
  $c = fn (string $s): int => Contacts::create($app, ["name" => "T7124", "summary" => $s], $me);
  foreach ([[str_repeat("a", 3000), str_repeat("b", 2990) . " THE END"], ["short a", "short b"]] as [$x, $y]) { $k = $c($x); $m = $c($y); $r = Contacts::merge($app, $k, $m, $me);
    $s = Contacts::find($db, $k)["summary"]; $n = array_column($db->all("SELECT text FROM {contact_activities} WHERE contact_id = ?", [$k]), "text");
    echo $s === $x ? "kept" : ($s === $x . "\n\n" . $y ? "joined" : "cut"), ":", count(array_filter($n, fn (string $t): bool => str_contains($t, $y))), ":", ($r["summary_in_note"] ?? null) === true ? "said" : "-", " "; }' "$T7124_ADMIN" 2>&1) || true
expect "4.1.8: two long summaries – the kept one stays, the other goes whole into a note; short ones are joined as before" "$T7124_OUT" "kept:1:said joined:0:- "
T7124_K=$(app_db_php 'echo Kaleta\Core\Contacts::create($app, ["name" => "T7124", "summary" => str_repeat("a", 3000)], (int) $a[0]), " ", Kaleta\Core\Contacts::create($app, ["name" => "T7124", "summary" => str_repeat("b", 3000)], (int) $a[0]);' "$T7124_ADMIN")
curl -s -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=contacts&action=merge&id=${T7124_K% *}&with=${T7124_K#* }"
curl -s -L -b "$JAR" -c "$JAR" -o "$WORK/response" "$B/admin.php?module=contacts&action=merge" -d "_csrf=$(csrf)" -d "id=${T7124_K% *}" -d "with=${T7124_K#* }" -d confirmed=1
expect "4.1.8: … and the page says so" "$(grep '<p class="hlaska hlaska-ok"' "$WORK/response" | grep -c 'The summary of the merged contact was too long\|Shrnutí sloučeného kontaktu bylo' || true)" "1"
sq "DELETE FROM ka_contact_activities WHERE contact_id IN (SELECT id FROM ka_contacts WHERE name = 'T7124'); DELETE FROM ka_contacts WHERE name = 'T7124'" > /dev/null
