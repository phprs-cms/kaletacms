# Tests

The two suites keep their commands; their checks live here, one file per topic.

| Command | Files | What |
|---|---|---|
| `php tools/unit-tests.php [filter …]` | `tests/unit/bootstrap.php`, then `tests/unit/NNNN-<topic>.php` | no database |
| `tools/test.sh` | `tests/smoke/bootstrap.sh`, `tests/smoke/lib.sh`, then `tests/smoke/NNNN-<topic>.sh` | clean install, site, admin, MCP (MySQL) |
| `tools/test-browser.sh` | `tests/browser/lib.mjs`, then `tests/browser/NNNN-<topic>.mjs` | an English install walked in Chrome (3.49) |

Both runners take the files in number order. A file whose name does not match `NNNN-<topic>.php` / `.sh`
(lower case, digits, dots and hyphens) or two files with the same number stop the run, so nothing is skipped silently.

## How to add a test

- **A new topic is a new file.** Take the next free number after the highest one (step 10, e.g. `1790-3.33-invoices.php`),
  start it with the section's one-line header as the existing files do. Do not append to someone else's file just because
  it is the last one – that is what made the old single files a merge conflict in every release.
- **Unit file:** `<?php`, `declare(strict_types=1);`, the `use` imports it needs, then `check('label', $actual, $expected);`
  calls. Every file is self-contained (3.59): never read a variable another file set. What several files need is a named
  function in `tools/tests/unit/fixtures.php` (`unit_settings()`, `unit_report_data()`, `unit_admin_parity()` …); prefix
  your variables (`$i333…`) as before. `php tools/unit-tests.php 1790` runs just that file (any part of a file name works,
  e.g. `fleet`), in any order; 5550 fails when a file reads a variable it never sets.
- **Partial smoke runs (3.45):** `ONLY=<number or part of a name>[,…]` and `START=<number or part of a name>` run part of
  `tools/test.sh` on the snapshot of the installed site (top of `tools/test.sh`, `smoke_snapshot_*` in `bootstrap.sh`); the
  sections defining a helper (`name() {` at the start of a line) or an upper-case variable a selected one uses join the run to
  prepare it (`tools/smoke-needs.php`); a helper of `lib.sh` pulls in no section, only the variables its body reads.
- **Smoke file:** plain bash, sourced into the one shell of `tools/test.sh` – the same site, cookie jar and database as
  every section before it. Start with `echo "== <topic>"`, report with `check`, `expect` or `echo "  ok     …"` /
  `ERRORS=$((ERRORS+1))`. A section that needs state of an earlier one simply gets a higher number; the order is the
  contract. **Helpers (3.61):** a helper only its own section calls stays in that section; one that another section calls
  goes to `lib.sh` (sourced before the first section), once – look there before writing a new one, and give a helper whose
  body differs its own name. `5765-…` fails on a helper another section calls, or on the same body under two names.
  `bootstrap.sh` keeps the settings, the clean-up and the helpers the suite itself needs (`features`, `background_jobs` …).
- **Browser steps (3.49):** `tools/test-browser.mjs` is only the runner – it takes `tests/browser/NNNN-<topic>.mjs` in number order
  (a wrong name or a number used twice stops it) on one site, so a step may use what an earlier one left and a partial run
  is no gate. A file is `export default async (t) => { const { page, step, visit, … } = t; … };` – `lib.mjs` holds the browser,
  the page, `step()`, `proof()`, `visit()`, `sql()` and the helpers several files use. A value one step leaves for a later one
  goes into `t.state` (the five of 3.48: `where`, `inertHandlers`, `steps`, `newsItem`, `equipment`), never into a variable of
  the module. A new topic is a new file (the next free number by 10); cut on topic boundaries, never inside a step.
  `STEPS_FILE=<path> tools/test-browser.sh` writes every step's name with its number of `proof()` calls – compare two lists to
  prove that moving steps kept every one (the 3.49 split was proved so, with the run log and a second run).
- **Paths:** the checkout is `KALETA_ROOT` (or `dirname(__DIR__, 3)`) in a unit file and `$ROOT` in a smoke file.
- A guard that reads the smoke suite as text uses `smoke_test_source()` (bootstrap.php), not `tools/test.sh`.
- `KALETA_UNIT_LABELS=<file> php tools/unit-tests.php` writes every check's file and label – compare two lists to prove
  that a refactoring kept every check.
- **No new source pins (3.36 T3).** A check that searches the text of a product file (`str_contains(file_get_contents(KALETA_SYSTEM …), …)`)
  passes when the behaviour is broken and fails when a correct refactoring moves a line. The existing ones carry `[source-pin]` in their
  label, the runner prints how many there are, and `2610-…` fails when a new one appears (`unit_source_pins()` in bootstrap.php finds
  them; a rule that walks the whole tree is no pin). Test the behaviour instead; when you replace a pin, lower `UNIT_SOURCE_PIN_CEILING`.
- **A database error is an error (3.36 T3).** A `catch (\PDOException …)` calls `Db::rethrowUnlessMissing($e)` when it only covers the
  time before a migration, uses the error, or says "any database error" and why – `2600-…` checks every catch in `system/`.
  A `catch (\Throwable)` never stands in for "before the N.N migration" (4.0.11): a job or a data tool lets the error through, a
  status read for a chip or a card logs it (`ErrorLog::write(ErrorLog::exception($e))`) and keeps its fallback – `6680-…` lists the rest.
- **Background jobs and the clock (3.36 T4).** In a smoke section, `background_jobs hold|resume|due|settle` (bootstrap.sh) instead of
  writing `notification_check`; a second site gets `test_seams <dir>`. In a unit file `Clock::freeze('2026-03-29 01:30:00')` … `Clock::freeze(null)`.
- **Query budgets (3.36 T3).** The test copy answers every admin request with `X-Kaleta-Queries` (`Core\TestSeams`); `2610-…` keeps the busy
  lists under their budgets and checks that more rows add no statement.
