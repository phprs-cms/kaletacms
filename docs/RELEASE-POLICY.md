# Release and support policy

This is what you can rely on when you build sites on Kaleta – for yourself or for clients. It applies from Kaleta
2.1; what changed with 4.0 is said in its place.

## Versions and pace

Kaleta versions are `MAJOR.MINOR.PATCH`.

| Release | What it brings | How often |
| --- | --- | --- |
| **Minor** (4.1, 4.2…) | New features and improvements. Nothing you use stops working. | When it is tested; the Stable channel follows later (from 3.8) |
| **Patch** (4.0.1…) | Fixes, and from 4.0 also small improvements of what is there. Nothing you use stops working. | When it is tested |
| **Security** (a patch marked as security) | A fix for a vulnerability. Installs itself unless the administrator turned that off. | When needed, as fast as possible |
| **Major** (4.0, 5.0…) | Removes what was deprecated earlier (see below). No surprise removals. Started by the administrator, from the final release of the previous major (see [Major versions](#major-versions)). | At most once a year |

Every release is announced in the [GitHub releases](https://github.com/phprs-cms/kaletacms/releases) and in the
[changelog on kaletacms.com](https://kaletacms.com/changelog), in English, Czech and German.

## Which versions are supported

**The latest release.** Within its major version a site reaches it in one step from **Settings → Backups and updates** –
there are no required stops in between. Only a new major version has one: the final release of the previous major. Every
4.x release is tested by updating a real installation of 3.61 on MySQL and MariaDB.

**4.0.x after 4.1.0:** since 18 December 2026 fixes and small improvements come as 4.1.x releases, not as 4.0.x ones. A
site on any 4.0.x release reaches the latest 4.1.x in one step, with the database changes of 4.1 included.

**4.1.x after 4.2.0:** since 22 December 2026 the same holds one step on: fixes come as 4.2.x releases, and a site on any 4.0.x or
4.1.x release reaches the latest one in one step.

**4.2.x after 4.3.0:** since 23 December 2026 the same again: fixes come as 4.3.x releases, and a site on any 4.0.x, 4.1.x or 4.2.x
reaches the latest one in one step.

**4.3.x after 4.4.0:** since 23 December 2026 the same again: fixes come as 4.4.x releases, and a site on any earlier 4.x updates
straight to the latest one.

**4.4.x after 4.5.0:** since 24 December 2026 the same again: fixes come as 4.5.x releases, and a site on any earlier 4.x updates
straight to the latest one.

**4.5.x after 4.6.0:** since 24 December 2026 the same again: fixes come as 4.6.x releases, and a site on any earlier 4.x updates
straight to the latest one.

**4.6.x after 4.7.0:** since 30 December 2026 the same again: fixes come as 4.7.x releases, and a site on any earlier 4.x updates
straight to the latest one.

**3.x after 4.0:** 3.61 is the final 3.x release. Since 16 December 2026 it is no longer supported: no further 3.61.x
release, not even a security fix. Sites on 3.x update to 4.x (see [Major versions](#major-versions)).

**Server:** PHP 8.3 or newer and MySQL 8 or MariaDB 10.6 and newer. A release that needs a newer PHP or a PHP extension the
server lacks is not offered to that site, and the site says what is missing.

**Release channels (from 3.8).** In **Settings → Backups and updates** a site follows one of two channels:

- **Latest** (the default for every site) – every new release of the site's major version.
- **Stable** – the stable line: security fixes only, and a move to a newer minor after that minor has run on
  Latest. The current stable line is the version in the stable manifest of the major version (`aktualizace-stable.json` for
  3.x, `aktualizace-4-stable.json` for 4.x, once the first 4.x release moves to Stable); it gets security patches too, until
  the channel moves on. A site on Stable is never offered an older version than it runs.

Details are in [SECURITY.md](../SECURITY.md#release-channels).

Security releases of the site's own major version install themselves by default: the site backs up its database, verifies
the publisher's signature and the checksum, and replaces the system files. The administrator gets an e-mail. How
vulnerabilities are reported and fixed is in [SECURITY.md](../SECURITY.md).

## Major versions

A major version is never installed by itself – not by automatic updates and not by the fleet console. The way from 3.x to
4.0:

1. **Update to 3.61 first**, in one step from an older 3.x release, and let it finish updating the database. 4.0 refuses an
   older database and changes nothing in it – also when its files are copied over an older site by FTP.
2. **Finish what is in progress.** The update waits while an import, a restore, a change of the time zone or a newsletter is
   half-done; **Settings → Backups and updates** says what to finish.
3. **Back up.** The update makes a database backup before it starts. Keep a copy of the files and of that backup outside the
   server as well: there is no downgrade by a click. Going back means the 3.61 files and the backup made under 3.61.
4. **Start it** in **Settings → Backups and updates**, after reading what changes. When the site does not answer after the
   update, the previous files are put back.

Older backups and exports have to take the same way: 4.0 does not restore a backup made before 3.61 finished updating the
database (restore it in 3.61, then update) and does not import an export of Kaleta 1.x (import it into 3.x and export it
again).

Claude connections, addresses, content and links in e-mails already sent keep working over a major update.

## Deprecation

When something has to go, it is:

1. **announced** in the release notes of a minor release, with what to use instead;
2. **shown on the sites that still use it**, in **Settings → System status**;
3. **kept working for at least two minor releases and at least six months**;
4. **removed only in a major release**.

## What counts as the public contract

These are covered by the rules above. They are recorded in [`tools/contracts/`](../tools/contracts) and the tests fail when
any of them is removed or changed outside a deprecation:

- **The Claude connection (MCP):** tool names, their parameters and parameter types, which parameters are required, and
  each tool's annotations (read, write, destructive). The hidden Czech tool names of older connections keep working too.
  The ready-made tasks (MCP prompts, since 3.13 in the contract): every name, earlier ones included, and its arguments –
  none removed, none made required.
- **The extension API** for add-ons ([`docs/EXTENSIONS.md`](EXTENSIONS.md)): its version, public methods and filters.
- **Design tokens** – both the stored names (`--ka-barva-primarni`) and the English ones (`--ka-color-primary`) – so
  custom CSS in shared classes keeps working.
- **Builder elements** and their content properties, so every saved page keeps rendering.
- **The site export** (Administration → Import and export): an export can be imported into the same or a later release. Only a
  major version may stop reading very old exports, and it says which release still converts them (4.0: exports of 1.x go
  through 3.x).
- **Addresses of your content:** an update never changes the address of a page, news item, collection item or feed.
  When you change the address of a page, news item or category yourself, Kaleta adds a redirect from the old one
  (Redirects extension).
- **The update channel and its signatures**, so installed sites keep receiving updates.

## What is not a contract

- PHP classes, functions and database tables outside the extension API. Add-ons build on the versioned extension API
  (since 3.0, `docs/EXTENSIONS.md`, recorded in `tools/contracts/extension-api.json`); everything else builds on the export,
  the Claude connection, webhooks and feeds.
- The HTML of the admin and the exact HTML of public pages (the look is yours through the design system and classes; the
  markup around it may improve).
- The wording of texts, and anything marked as experimental in its release notes.
