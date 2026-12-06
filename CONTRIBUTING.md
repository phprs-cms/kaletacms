# Contributing to Kaleta

Thank you for helping. Kaleta is a small project, so a short, focused change with a test is the easiest to accept.

## Before you start

- **Bugs:** open an [issue](https://github.com/phprs-cms/kaletacms/issues) with the Kaleta version (Admin → Updates), what
  you did, what you expected and what happened. Screenshots and the PHP error log help.
- **Security problems:** do not open a public issue – follow [SECURITY.md](SECURITY.md).
- **New features:** open an issue first and describe the use case. Kaleta has no third-party plugins by design; features
  ship as built-in extensions that are tested together, so not every idea fits.

## Setting up

You need PHP 8.3+ and MySQL 8 or MariaDB 10.6+.

```bash
php -S localhost:8080 system/dev-router.php
```

Open `http://localhost:8080/install.php` and install into an empty database.

## Tests

Every pull request must pass:

```bash
php tools/unit-tests.php          # unit tests, no database
tools/test.sh                # clean install and a walk through site, admin, builder and MCP (needs MySQL;
                             # the database kaleta_test is dropped and created again)
tools/test-english.sh        # the English installer, site and admin must contain no Czech
tools/test-migrations.sh     # database upgrade from 3.61.0 (MySQL and MariaDB in CI)
php tools/contracts.php      # the MCP contract (tools/contracts/) may only grow
```

To reproduce a failing smoke section quickly, run part of `tools/test.sh`: `ONLY=1520 tools/test.sh` (one section by number;
`ONLY=0060,quote` takes several numbers or parts of names), `FROM=1520 tools/test.sh` (that section and all after it). A partial
run continues from a snapshot of the installed site that the previous run on the same checkout, `DB_NAME` and `PORT` saved,
so it skips the install, the syntax check and the unit tests. 0060 (sign-in) and the earlier sections that define a helper or
a variable the selected ones use run too, only to prepare (their failures show as `(prep)`); what an earlier section left in
the database is not tracked – then add that section to `ONLY=` or use `FROM=`. It is never a gate (its last line says
"partial run"), but every `CHYBA` of a selected section fails it. Details at the top of `tools/test.sh`.

CI also runs these; run the one your change touches:

```bash
tools/test-browser.sh        # a clean install walked through in Chrome (admin, builder, site)
tools/test-demo.sh           # the demo mode
tools/test-update.sh         # an update from the previous release with a signed package
tools/test-lighthouse.sh     # the Lighthouse budget of the starter sites
```

Add a test for what you change – a unit test in `tools/tests/unit/`, or a check in `tools/tests/smoke/` for anything that
needs a running site. A new topic is a new numbered file; `php tools/unit-tests.php <number or name>` runs one unit file
(`tools/tests/README.md`).

## Writing tests that pass in CI

CI runs the suites on a fresh runner: the MySQL service in UTC, PHP and the shell in Europe/Prague (a zone with summer time),
two PHP versions side by side. A test that only passes on your machine turns `main` red for everyone, so:

- **No `curl … | grep -q`.** The scripts run with `set -euo pipefail`; `grep -q` stops reading at the first match, `curl`
  dies of SIGPIPE and the check fails at random. Pipe into `contains` (defined in `tools/test.sh`, it reads all the input),
  or save the response with `curl -o "$WORK/response"` and grep the file. The same goes for `mcp …` and `sq …`.
- **No MySQL `NOW()`, `CURDATE()` or `UTC_TIMESTAMP()` in seeded data or comparisons.** The site writes times with PHP's
  `date()` in its own time zone; the database's clock is UTC on CI. Use `site_time` (`'$(site_time)'`,
  `'$(site_time '-1 hour')'`, `$(site_time tomorrow Y-m-d)`) – `INTERVAL` arithmetic on it is fine. The scripts force their
  own MySQL sessions to UTC, so this mistake fails locally too.
- **Background jobs run after a visit.** After any public request (also `/tasks` or the older `/ulohy`) the site runs the due jobs once a minute.
  When a check counts what a queue delivered or compares settings, hold them first: `background_jobs hold` … `background_jobs resume`
  (`settle` waits for a pass already running, `due` lets the next response run one – `tools/tests/smoke/bootstrap.sh`). Never write
  `notification_check` yourself; a unit test looks for it.
- **Test switches only through `Core\TestSeams`.** The `KALETA_*` variables of the test servers and the `*_test_url` settings count only
  where `config.php` defines `KALETA_TEST_SEAMS` (the suites write it; `test_seams <dir>` for a second site). `Clock::freeze()` fixes
  "now" in a unit test – use it for summer time and month ends instead of `time() - N * 86400`.
- **Calendar days are dates, not 86 400 seconds.** `date('Y-m-d', strtotime('-70 days'))`, never `time() - 70 * 86400` (a summer-time
  change in between moves the date). A random value as a grep pattern needs `grep -F -e` (a base64url id may start with `-`).
- **Your own ports and database names.** `tools/test.sh` uses `PORT` to `PORT+21`; run parallel suites with their own
  `PORT` and `DB_NAME` (for example `DB_NAME=mine_op PORT=9850 tools/test.sh`). Kill only the `php -S` you started.
- **Never stop or restart MySQL** from a test or while suites run – other suites share it.
- **No real-looking secrets.** Gitleaks scans the whole history: generate passwords and tokens at run time, or allow-list a
  made-up value in `.gitleaks.toml`.
- **Run PHPStan before you push** if you can (`phpstan analyse -c phpstan.neon.dist` – level 6 – and `-c phpstan-views.neon.dist`
  for the templates, level 2); CI blocks on both and reports the count at level 8 without failing.

## Code

- PHP 8.3 (the oldest supported; PHPStan checks it, CI runs it) with `declare(strict_types=1)`, namespace `Kaleta\`.
  Identifiers and comments are English (since 1.4). Older table and column names, the keys of a build's JSON and a few
  setting values stay Czech and are never renamed; new ones are English. [docs/schema.md](docs/schema.md) gives the
  English meaning of every column.
- Where code belongs, how a request runs and how to add a module, an MCP tool, a setting or a migration:
  [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md). Each namespace may call only certain others
  ([docs/design/code-layers.md](docs/design/code-layers.md), checked by a unit test).
- Comments say why, not when: a version number or an audit id in a comment helps only if it leads somewhere in the
  repository.
- No new runtime dependencies and no build step. CSS goes into the existing layers, JavaScript only where it is really
  needed.
- Anything shown to visitors or administrators goes through `t()` and needs an English translation; `tools/find-czech.php`
  checks that no Czech leaks into the English interface.
- A schema change: run `php tools/schema-doc.php` so `docs/schema.md` stays current (a unit test checks it). A new
  setting: `php tools/settings.php <key>` shows every list that knows it.
- The working rules for AI agents (in Czech) are in [CLAUDE.md](CLAUDE.md); everything a contributor needs is in English
  in the files above.

## Translations

Visitor texts live in `system/jazyky/<code>.php` (for example `de.php`), the admin in `system/jazyky/admin-<code>.php`.
The source text in `t()` is English and the dictionaries – Czech included (`cs.php`, `admin-cs.php`) – map it to the
translation; a few older texts still have a Czech source, and `en.php` / `admin-en.php` translate those. A new language
is one dictionary file; `tools/add-translations.py` adds entries. Languages without
a dictionary fall back to English with dates in their own format. The admin and the installer speak Czech, English, German
and Spanish (`admin-<code>.php`, `image/jazyky/admin-<code>.js`, `install-<code>.php`): a new admin text needs an entry in each,
with the same placeholders – `tools/unit-tests.php` checks it.

## Commits and pull requests

- Write commit messages, pull requests and issues in English.
- Keep one topic per pull request and describe what changed and how you tested it.
- By contributing you agree that your contribution is licensed under GPL-2.0-or-later, the licence of the project.
