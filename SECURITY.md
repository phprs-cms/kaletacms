# Kaleta security policy

## Reporting a vulnerability

Please **do not report security issues publicly** in Issues. Use GitHub's private reporting
(*Security → Report a vulnerability*) or email **info@kaletacms.com**. Describe the version, the steps
and the impact. We reply within 3 working days and usually release a fix within 14 days; critical issues
are fixed as soon as possible.

## How a fix reaches users

1. The fix ships as a new version marked **security release**.
2. Every installation checks for new versions twice a day. Unless the administrator has turned it off,
   it **installs a security release on its own**: it backs up the database, verifies the checksum and the
   publisher's signature, and replaces the system files.
3. The administrator gets an email and a notice in the admin. Sites with automatic updates turned off
   update with one button.
4. After the fix is released we publish a security advisory (GitHub Security Advisory) with a description
   and credit to the reporter.

Versions 1.0 to 3.60 update to 3.61 in one step, and from there the administrator starts the update to 4.x by hand. Release pace, deprecation and what stays compatible:
[docs/RELEASE-POLICY.md](docs/RELEASE-POLICY.md).

## Release channels

From Kaleta 3.8 a site chooses its update channel in *Settings → Backups and updates*. Both channels are signed with
the same publisher key and verified the same way.

| Channel | What the site is offered | Default |
| --- | --- | --- |
| **Latest** | the newest release of the site's major version (`aktualizace.json` for 3.x, `aktualizace-4.json` for 4.x), and security releases | yes – every site, unless the owner switches |
| **Stable** | only the release in the stable manifest (`aktualizace-stable.json` for 3.x, `aktualizace-4-stable.json` for 4.x – not published yet): security patches of the stable line, and a move to a newer minor about once a month | no |

### Supported versions

| Version | Security fixes |
| --- | --- |
| The latest 4.x (Latest channel) | yes |
| 4.0.x, 4.1.x, 4.2.x, 4.3.x, 4.4.x, 4.5.x, 4.6.x | no – fixes come in the latest 4.x (4.7.x since 30 December 2026); a site on any of them updates to it in one step |
| 3.61.x, the final 3.x | no – no longer supported since 16 December 2026; update to 4.x |
| The current stable line – the minor named in `aktualizace-stable.json` (Stable channel) | yes, as patch releases of that line |
| Any other version | no – update to a supported one |

Until a line has a stable manifest, only its release on Latest is supported.

A site on Stable is never offered a version older than the one it runs. A site that switches from Latest while it runs a
newer minor than the stable line is offered nothing until the stable line passes its version; System status says so,
and security fixes reach such a site only on Latest. A site with a custom update source keeps it: the Stable channel
reads `aktualizace-stable.json` next to that source's `aktualizace.json`.

## Update signatures

Every update manifest (`aktualizace.json`, `aktualizace-stable.json`) is signed with the publisher's Ed25519 key, twice:

- **v1** (`podpis`): the version, the SHA-256 of the package and the security-release flag. Kaleta 1.0 to 3.8 check
  this one, so it stays in every manifest.
- **v2** (`podpis2`, from Kaleta 3.9): every field a site acts on – version, release date, package URL, SHA-256,
  minimum PHP, security flag, channel, key id and the list of changes – in a canonical encoding with byte lengths
  (`Kaleta\Core\Signature::manifestMessage`). Only the key named in the signed key id counts.

A site on Kaleta 3.9 or later checks v2 as soon as it reads the manifest, before it offers anything:

- a manifest with an invalid v2 signature is refused: nothing is offered or installed;
- a manifest of version 3.9.0 or later without v2 is refused (the signature was stripped) – from 3.10 a pre-release of
  3.9.0 (`3.9.0-rc1`, `3.9.0-dev`) counts as 3.9.0 too;
- a manifest of an older version without v2 is read under the v1 rules, but its unsigned channel is ignored, so it is
  never a stable-channel release, and the installation checks the PHP version the package itself requires before it
  writes a file.

The v1 signature and the SHA-256 of the downloaded package are checked at installation, as before. Sites up to 3.8 read
only v1: for them the channel and the minimum PHP stay unsigned (accepted for 3.8; an install on a PHP the release does
not support is rolled back by the post-update check). A mirror of the update source must serve the manifest unchanged –
the package URL is signed.

From Kaleta 3.10 a site also checks that the manifest is fresh: it remembers the newest v2-signed manifest each update
source gave it (version and signed release date) and refuses an older one as a stale manifest – a host or mirror that
replays an old, validly signed file cannot freeze the site on it or offer an older release. The signed channel is
checked first and the memory is kept per channel, so the other channel's genuine manifest served at the wrong address
is an error, never "up to date", and never makes the right one look stale. A signed date more than 2 days in the
future is not remembered, and an administrator can forget the remembered manifests (Settings → Backups and updates). A
version lower than the installed one is never offered. System status warns when the newest update information the site has received is more
than 60 days old (the publisher re-signs the manifests at least that often) or when the checks keep failing. This is a
warning, not an expiry: the signing keys are kept offline, so a manifest cannot expire without stopping updates.

## What the system protects

Prepared statements everywhere, `password_hash` passwords, CSRF protection on every admin action, escaped
output, re-encoded uploaded images, `system/` and `storage/` not reachable from the web, and updates only
with an Ed25519 signature. The system uses no third-party libraries at runtime.
