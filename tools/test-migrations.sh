#!/usr/bin/env bash
# Kaleta – database upgrade test: the database of the release a major starts from plus the current migrations must give the
# same structure as a fresh install (tables, columns, types, indexes, character sets and collations), the migrations must be
# repeatable, and a database below that floor must be refused untouched.
# 4.0 (TESTS-6): every 4.x site comes from the final 3.x release – Migration::BASELINE, the database of v3.61.0. The 1.x–3.x
# history (migrations 0001–0145 and their data checks) went with the migration files; a database below the baseline is
# CORE-13's: the code of the working tree refuses it and changes nothing (the last part of this test, from FLOOR_FROM).
# Same env as tools/test.sh: DB_HOST DB_PORT DB_USER DB_PASS; DB_NAME is used as a prefix (…_old, …_new, …_floor).
# FROM = the release tag of the floor (v3.61.0); FLOOR_FROM = a release below it (v3.60.0, database version 144).
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DB_HOST="${DB_HOST:-127.0.0.1}"; DB_PORT="${DB_PORT:-3306}"; DB_USER="${DB_USER:-root}"; DB_PASS="${DB_PASS:-}"
DB_NAME="${DB_NAME:-kaleta_test_mig}"; FROM="${FROM:-v3.61.0}"; FLOOR_FROM="${FLOOR_FROM:-v3.60.0}"
MYSQL=(mysql -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" --init-command="SET time_zone = '+00:00'"); [ -n "$DB_PASS" ] && MYSQL+=(-p"$DB_PASS")
# the database session runs in UTC (as the MySQL service on CI), seeded times come from the site's clock (Europe/Prague)
site_time() { php -d date.timezone=Europe/Prague -r 'echo date($argv[2], strtotime($argv[1]));' -- "${1:-now}" "${2:-Y-m-d H:i:s}"; }
OLD="${DB_NAME}_old"; NEW="${DB_NAME}_new"; FLOOR="${DB_NAME}_floor"; ERRORS=0
cleanup() { "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$OLD\`; DROP DATABASE IF EXISTS \`$NEW\`; DROP DATABASE IF EXISTS \`$FLOOR\`" 2>/dev/null; }
trap cleanup EXIT

# the migration-number guard: on CI it runs once per push in the guards job of kontrola.yml (3.60, TESTS-5), so the three
# database jobs skip it (GitHub Actions sets CI); a local run before a release keeps it (docs/RELEASING.md, step 0)
if [ -z "${CI:-}" ]; then
  echo "== migration numbers (T1, Q12)"
  php "$ROOT/tools/check-migrations.php" || ERRORS=$((ERRORS+1))
fi

# the database version and the data migrations a release's own installer records (Install\Installer: db_version, data_migrations)
db_version_of() { git -C "$ROOT" show "${1}:system/bootstrap.php" | sed -nE 's/^const KALETA_DB_VERSION = ([0-9]+);/\1/p'; }
data_migrations_of() { # from 4.0 the installer also records the data migrations of 3.x whose files are gone (Migration::BASELINE_DATA)
  { case "$1" in v[123].*) ;; *) php -r 'require $argv[1] . "/system/bootstrap.php"; echo implode("\n", Kaleta\Core\Migration::BASELINE_DATA), "\n";' -- "$ROOT" ;; esac
    git -C "$ROOT" ls-tree --name-only "$1" system/sql/migrace/ | sed -n 's#.*/\([0-9]\{4\}-.*\)\.php$#\1#p'; } | paste -sd, -; }
# a site as its release left it: the settings the floor reads (Migration::baselineProblem) and two of the site's own
seed_site() { # <database> <release>
  "${MYSQL[@]}" "$1" -e "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('db_version', '$(db_version_of "$2")'), ('data_migrations', '$(data_migrations_of "$2")'),
    ('site_email', 'owner@example.com'), ('site_name', 'Northfield')"
}
migrate() { # <database>: Core\Migration::apply of the working tree, as the first request of the new code runs it; prints "<applied>|<floor>"
  php -r '
    require $argv[1] . "/system/bootstrap.php";
    $db = new Kaleta\Core\Db(sprintf("mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4", $argv[2], (int) $argv[3], $argv[6]), $argv[4], $argv[5]);
    try { echo implode(",", Kaleta\Core\Migration::apply($db, new Kaleta\Core\Settings($db))), "|", Kaleta\Core\Migration::belowBaseline($db) ?? "ok", "\n"; }
    catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
  ' -- "$ROOT" "$DB_HOST" "$DB_PORT" "$DB_USER" "$DB_PASS" "$1"
}
structure() {
  "${MYSQL[@]}" -N -e "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COALESCE(COLUMN_DEFAULT, 'NULL') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '$1' ORDER BY TABLE_NAME, COLUMN_NAME;
    SELECT TABLE_NAME, INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX), NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '$1' GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE ORDER BY TABLE_NAME, INDEX_NAME"
}
# the structure check compares types, not character sets: a language column in ASCII (3.9) or a token column in utf8mb4_bin
# (3.12) on a fresh install only would pass it – so every column's character set and collation, every table's engine and collation
charsets() {
  "${MYSQL[@]}" -N -e "SELECT TABLE_NAME, COLUMN_NAME, COALESCE(CHARACTER_SET_NAME, '-'), COALESCE(COLLATION_NAME, '-') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '$1' ORDER BY TABLE_NAME, COLUMN_NAME;
    SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$1' ORDER BY TABLE_NAME"
}
expect_sql() { local got; got=$("${MYSQL[@]}" "$OLD" -N -e "$2"); [ "$got" = "$3" ] && echo "  ok     $1" || { echo "  CHYBA  $1: $got"; ERRORS=$((ERRORS+1)); }; }
expect_value() { [ "$2" = "$3" ] && echo "  ok     $1" || { echo "  CHYBA  $1: $2 (expected $3)"; ERRORS=$((ERRORS+1)); }; }

echo "== database upgrade from $FROM"
OLD_DB_VERSION=$(db_version_of "$FROM"); OLD_DATA=$(data_migrations_of "$FROM")
[ -n "$OLD_DB_VERSION" ] || { echo "  CHYBA  cannot read the database version of $FROM"; exit 1; }
BASELINE=$(php -r 'require $argv[1] . "/system/bootstrap.php"; echo Kaleta\Core\Migration::BASELINE;' -- "$ROOT")
[ "$OLD_DB_VERSION" -ge "$BASELINE" ] || { echo "  CHYBA  $FROM has database version $OLD_DB_VERSION, below the floor $BASELINE – FROM is the final release of the previous major or later"; exit 1; }
"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$OLD\`; DROP DATABASE IF EXISTS \`$NEW\`; CREATE DATABASE \`$OLD\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci; CREATE DATABASE \`$NEW\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
git -C "$ROOT" show "${FROM}:system/sql/schema.sql" | "${MYSQL[@]}" "$OLD" || { echo "  CHYBA  old schema"; exit 1; }
"${MYSQL[@]}" "$NEW" < "$ROOT/system/sql/schema.sql" || { echo "  CHYBA  current schema"; exit 1; }
seed_site "$OLD" "$FROM"
# what the 4.0 migrations touch: a paired site of the fleet console (4.0 is additive – its relay_* columns stay, because 3.61
# code put back by a failed update still reads them; 4.1 drops them) and the settings rows and the job row the 3.x data
# migrations left behind (0146) – a finished import recheck reads as done
"${MYSQL[@]}" "$OLD" -e "INSERT INTO ka_fleet_sites (id, name, url, public_key, relay_token, relay_access, paired_at) VALUES (9146, 'Paired', 'https://paired.example', REPEAT('k', 43), 'kaleta_x', 'read', '$(site_time)');
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('imported_recheck', '{\"after\":null,\"checked\":3,\"changed\":0,\"done\":true}'), ('applications_move_until', ''), ('applications_move_deferred', '1'),
    ('applications_probe_seen', ''), ('private_files_probe_seen', ''), ('private_files_unsealed', ''), ('data_migrations_unfinished', ''), ('update_probe_at', '');
  INSERT INTO ka_jobs (name, last_run, runs) VALUES ('import_recheck', '$(site_time '-1 day')', 4), ('updates', '$(site_time '-1 hour')', 9)"
# a database made by loading a Kaleta backup with another tool has no ka_restore_ledger (a backup never holds it): 0147 brings
# it back – the comparison with a fresh install below fails without it
"${MYSQL[@]}" "$OLD" -e "DROP TABLE ka_restore_ledger"

if OUTPUT=$(migrate "$OLD" 2>&1); then
  expect_value "the floor admits the database of $FROM, and the migrations of the working tree ran: ${OUTPUT%|*}" "${OUTPUT##*|}" "ok"
else echo "  CHYBA  migration failed: $OUTPUT"; ERRORS=$((ERRORS+1)); fi
# once more from the version of FROM: every .sql migration runs again over what it already did (a dropped column is 1091,
# Migration::ALREADY_APPLIED; a delete finds nothing) – the state an update request killed half-way leaves behind
"${MYSQL[@]}" "$OLD" -e "UPDATE ka_nastaveni SET hodnota = '$OLD_DB_VERSION' WHERE promenna = 'db_version'"
if OUTPUT=$(migrate "$OLD" 2>&1); then echo "  ok     migrations are repeatable"; else echo "  CHYBA  second run failed: $OUTPUT"; ERRORS=$((ERRORS+1)); fi

DIFF=$(diff <(structure "$OLD") <(structure "$NEW"))
[ -z "$DIFF" ] && echo "  ok     upgraded database = fresh install (columns and indexes)" || { echo "  CHYBA  upgraded database differs from a fresh install:"; echo "$DIFF" | head -30; ERRORS=$((ERRORS+1)); }
DIFF=$(diff <(charsets "$OLD") <(charsets "$NEW"))
[ -z "$DIFF" ] && echo "  ok     upgraded database = fresh install (character set and collation of every column, engine and collation of every table)" || { echo "  CHYBA  character sets or collations differ from a fresh install:"; echo "$DIFF" | head -30; ERRORS=$((ERRORS+1)); }

LAST_MIGRATION=$(ls "$ROOT"/system/sql/migrace/[0-9]*-*.sql "$ROOT"/system/sql/migrace/[0-9]*-*.php 2>/dev/null | sed 's/.*\/\([0-9]*\)-.*/\1/' | sort -n | tail -1 | sed 's/^0*//')
LAST_MIGRATION="${LAST_MIGRATION:-$BASELINE}" # a folder with no migration past the floor yet: the version is the floor
expect_sql "db_version = $LAST_MIGRATION" "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'" "$LAST_MIGRATION"
expect_sql "the data migrations of $FROM stay recorded as done (the floor reads them on every request), the site's own settings stay" \
  "SELECT CONCAT((SELECT hodnota LIKE '$OLD_DATA%' FROM ka_nastaveni WHERE promenna = 'data_migrations'), '|', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'site_email'), '|', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'site_name'))" "1|owner@example.com|Northfield"
expect_sql "4.0: the paired fleet site keeps its row and its three relay columns (a rollback to 3.61 still finds them; 4.1 drops them)" \
  "SELECT CONCAT((SELECT COUNT(*) FROM ka_fleet_sites WHERE id = 9146 AND url = 'https://paired.example'), '|', (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ka_fleet_sites' AND COLUMN_NAME LIKE 'relay%'))" "1|3"
if [ "$LAST_MIGRATION" -ge 146 ] && [ "$OLD_DB_VERSION" -lt 146 ]; then # a 4.x FROM ran 0146 already
  expect_sql "4.0 (0146): the settings and the job row of the 3.x data migrations are gone, the other jobs stay" \
    "SELECT CONCAT((SELECT COUNT(*) FROM ka_nastaveni WHERE promenna IN ('imported_recheck', 'applications_move_until', 'applications_move_deferred', 'applications_probe_seen', 'private_files_probe_seen', 'private_files_unsealed', 'data_migrations_unfinished', 'update_probe_at')),
      '|', (SELECT GROUP_CONCAT(name ORDER BY name) FROM ka_jobs WHERE name IN ('import_recheck', 'updates')))" "0|updates"
fi

# 4.0 (NEW-2, CORE-13): the database of a release below the floor – v3.60.0, one migration behind – under the code of the
# working tree. Nothing migrates and nothing changes: the newest 3.x release must come first (smoke 5800 and the REFUSAL
# mode of tools/test-update.sh check what the site, the administration and MCP answer then).
echo "== a database of $FLOOR_FROM under the working tree (below the floor)"
FLOOR_DB_VERSION=$(db_version_of "$FLOOR_FROM")
if [ -z "$FLOOR_DB_VERSION" ] || [ "$FLOOR_DB_VERSION" -ge "$BASELINE" ]; then
  echo "  CHYBA  $FLOOR_FROM must be a release below the floor $BASELINE (its database version: ${FLOOR_DB_VERSION:-unknown})"; ERRORS=$((ERRORS+1))
else
  "${MYSQL[@]}" -e "DROP DATABASE IF EXISTS \`$FLOOR\`; CREATE DATABASE \`$FLOOR\` CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci"
  git -C "$ROOT" show "${FLOOR_FROM}:system/sql/schema.sql" | "${MYSQL[@]}" "$FLOOR" || { echo "  CHYBA  schema of $FLOOR_FROM"; exit 1; }
  seed_site "$FLOOR" "$FLOOR_FROM"
  floor_state() { echo "$(structure "$FLOOR" | cksum)|$("${MYSQL[@]}" "$FLOOR" -N -e "SELECT GROUP_CONCAT(CONCAT(promenna, '=', hodnota) ORDER BY promenna SEPARATOR ';') FROM ka_nastaveni")"; }
  FLOOR_BEFORE=$(floor_state)
  if OUTPUT=$(migrate "$FLOOR" 2>&1); then
    expect_value "4.0 CORE-13: Migration::apply runs nothing on a database of $FLOOR_FROM (version $FLOOR_DB_VERSION) and names it below the floor" "$OUTPUT" "|database"
  else echo "  CHYBA  4.0 CORE-13: Migration::apply threw on a database below the floor: $OUTPUT"; ERRORS=$((ERRORS+1)); fi
  expect_value "4.0 CORE-13: … the structure and every settings row stay exactly as $FLOOR_FROM left them" "$(floor_state)" "$FLOOR_BEFORE"
fi

[ "$ERRORS" = 0 ] && echo "VŠE V POŘÁDKU" || { echo "NALEZENO CHYB: $ERRORS"; exit 1; }
