echo "== 4.1.7: the log of addresses not found never stops: a full one makes room, the clean-up removes what nobody asked for in 60 days"
sq "DROP TABLE IF EXISTS ka_s7042; CREATE TABLE ka_s7042 AS SELECT * FROM ka_nenalezeno; DELETE FROM ka_nenalezeno" > /dev/null
(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $db = Kaleta\Core\App::boot()->db(); $rows = [];
  for ($i = 0; $i < 1998; $i++) { $rows[] = sprintf("(\"junk-s7042-%d\", 1, \"%s\", NULL)", $i, Kaleta\Core\Clock::at("-" . (3000 - $i) . " minutes")); }
  $rows[] = sprintf("(\"often-s7042\", 9, \"%s\", NULL)", Kaleta\Core\Clock::at("-50 days"));
  $rows[] = sprintf("(\"old-s7042\", 9, \"%s\", NULL)", Kaleta\Core\Clock::at("-61 days"));
  $rows[] = sprintf("(\"ignored-s7042\", 1, \"%s\", \"%1\$s\")", Kaleta\Core\Clock::at("-300 days"));
  $db->run("INSERT INTO {nenalezeno} (cesta, pocet, naposledy, ignorovano) VALUES " . implode(",", $rows));')
s7042_rows() { sq "SELECT CONCAT_WS('|', (SELECT COUNT(*) FROM ka_nenalezeno), COALESCE((SELECT pocet FROM ka_nenalezeno WHERE cesta = 'cenik-s7042'), 0), (SELECT GROUP_CONCAT(cesta ORDER BY cesta) FROM ka_nenalezeno WHERE cesta IN ('junk-s7042-0', 'junk-s7042-49', 'junk-s7042-50', 'often-s7042', 'old-s7042', 'ignored-s7042')))"; }
curl -s -o /dev/null "$B/cenik-s7042"; curl -s -o /dev/null "$B/cenik-s7042"
expect "4.1.7: with 2,000 addresses a new one is recorded and counted; the 50 oldest one-off ones went, the ignored and the often asked ones stay" "$(s7042_rows)" "1952|2|ignored-s7042,junk-s7042-50,often-s7042,old-s7042"
S7042_TOKEN=$(setting_stored tasks_token); setting tasks_token testtoken123
sq "INSERT INTO ka_jobs (name, last_run) VALUES ('cleanup', NULL) ON DUPLICATE KEY UPDATE last_run = NULL" > /dev/null; curl -s -o /dev/null "$B/ulohy?token=testtoken123"
expect "4.1.7: the clean-up removes the address last asked for 61 days ago, not the ignored one" "$(s7042_rows)" "1951|2|ignored-s7042,junk-s7042-50,often-s7042"
setting tasks_token "$S7042_TOKEN"
sq "DELETE FROM ka_nenalezeno; INSERT INTO ka_nenalezeno SELECT * FROM ka_s7042; DROP TABLE ka_s7042" > /dev/null
