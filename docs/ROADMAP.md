# Kaleta roadmap

What is planned next and what the owner has decided. Dates are not promised; releases ship when they are tested. What
each released version brought is in the [changelog](CHANGELOG.md); what stays compatible is in the
[release policy](RELEASE-POLICY.md).

## Next

| Release | What |
|---|---|
| 4.4.x | Improvements of what Kaleta already does, in small releases, as in 4.0.x to 4.3.x: the move from 3.61 to 4.0 and the updates themselves, enquiries and mail that never get lost silently, everyday work in the administration, building and moving sites, the public site. And a clean-up of the code that only guarded against databases older than 4.0's starting point: every 4.0 site has those tables and columns, so the guards go step by step. A guard that also hid real database errors as “nothing there” now lets them show: since 4.0.11 in the administration, the Claude tools and the background jobs (a status chip or card logs the error and stays), the public website next. |
| 4.2.0 | Released 22 December 2026: the administration for a weekly visit – the dashboard, enquiries, one-line lists, Save within reach – and new sites that start finished. |
| 4.3.0 | Released 23 December 2026: collection items in order by dragging, from page to page inside the builder, previews of layouts and site part templates, pictures of the starter sites in the installer. |
| 4.3.1 | Released 23 December 2026: one line per enquiry, typed changes that no longer get lost, and small repairs of the public site. |
| 4.3.2 | Released 23 December 2026: refused forms of collections keep what you typed, long lists are numbered with one button, and only opening the builder is no unpublished change. |
| 4.3.3 | Released 23 December 2026: the administration says how things really are – bulk publishing that publishes, enquiries that wait for an answer, requests to Claude from sending to review and undo. |
| 4.4.0 | Released 23 December 2026: a request to Claude is one screen – the conversation, what Claude changed and a preview, with publishing right there. |
| 4.5.0 | Released 24 December 2026: a calmer menu with the requests to Claude, one top bar on every screen and a Dashboard in one column. |
| 4.6.0 | Released 24 December 2026: Ask Claude at every page, news item and collection item and in the quick search, and an open enquiry with its list beside it. |
| 4.6.1 | Released 24 December 2026: what you typed stays when you were signed out in another tab, Send reply right under the text, lower rows in Pages, the same buttons and names in the lists. |
| 4.7.0 | Released 30 December 2026: interviews in person or online, 24-hour times in the whole administration, old company details and sample texts found, a page photo changed from the phone, News saved and deleted like Pages, a readable change log. |
| Later in 4.x | The unused `relay_*` columns of the fleet console are dropped (its first migration); a unique key on the normalised old address of redirects (`source_norm`), once the collisions System status reports are resolved; UTC instants table by table ([data model](design/4.0-data-model.md), §6 step 2); the entry points kept only for the update request of 3.61 go. |

A full-text engine for the site search (FULLTEXT, an ngram parser or an outside service) waits until measurements ask for
it.

## Decisions of 18 December 2026

- **4.0.x gets no more fixes once 4.1.0 is out.** Fixes come as 4.1.x releases, and a site on any 4.0.x reaches the
  latest 4.1.x in one update (see [SECURITY](../SECURITY.md) and the [release policy](RELEASE-POLICY.md)).

## Decisions of 17 December 2026

- **Pre-orders for pickup ship as 4.1.0**, not as a 4.0.x patch: a new feature with its own tables is a minor
  release under the [release policy](RELEASE-POLICY.md). Geocoding stays 4.0.14. Released in 4.1.0 (18 December 2026),
  the first minor release of 4.x – see the [changelog](CHANGELOG.md).

## Decisions of 16 December 2026

- **Geocoding of store addresses is planned for 4.0.14**, not 4.0.13. 4.0.13 imports positions that a file already has.
  Released in 4.0.14 (18 December 2026), together with what 4.0.13 left: a class used only by a Collection list's group
  fields now goes public with its background image – see the [changelog](CHANGELOG.md).
- **3.61 is no longer supported.** Sites on 3.x update to 4.0.

## Decisions of 5 and 6 December 2026

- **PHP 8.3 stays the minimum of 4.0.** Many hosts still run it and it gets security fixes. A higher minimum would be a
  decision of its own, announced ahead.
- **The focus after 4.0.0 is 4.0.x:** improving what exists comes before new areas.
- **Left for 4.1 on purpose:** dropping the `relay_*` columns and the unique redirect key. The 4.0 update only adds to the
  database, so the 3.61 code that a failed update puts back still works on it.
- **The guards against older databases** are cleaned up during 4.0.x, not in one large change.
- **4.x is published as the normal latest release** on GitHub. Sites on 3.x keep their own update information
  (`aktualizace.json`, the newest 3.61), published next to that of 4.x (`aktualizace-4.json`).

## Path to 4.0 – decisions that stay (13 October to 2 December 2026)

**No English renaming of tables or columns – not in 4.0 and not later.** The owner rejected it on 21 and 22 October 2026
("it doesn't matter to most users") and confirmed it in the plan of 10 November 2026; the renaming is cancelled for good.
The Czech tables and columns stay; `system/sql/names.php` (`Core\Names`) stays as the map of English aliases, so `{news}` and
`{novinky}` both work in queries and add-ons may keep either; new tables and columns get English names.

**The business blocks stay built in (decided with the 4.0 plan, 3.59).** CRM (contacts, companies, the pipeline), quotes and
price lists, bookings, job applications, the newsletter, whistleblowing and the other business features remain built-in
extensions that an administrator switches on and off (`Core\Extensions::CATALOG`). Nothing of them moves into add-ons, in
4.0 or later: their MCP tools keep their names (an add-on's tools carry the `ext_<slug>_` prefix, so a move would rename
them), and their tables stay where they are. Add-ons (`extensions/<slug>/`, `Kaleta\Extension\Api`) are for other
developers' features.

**4.0 installs only over the final 3.x release (3.61).** A site on an older 3.x first updates to 3.61 – as any update, in
one step from its own version – and then gets 4.0. 3.58.1 proved that path from as far back as 3.12.1. The update waits
until nothing is half-done on the site, the administrator starts it and a database backup comes first; a major version
never installs itself.

**3.x is frozen at 3.61.** It gets security and update fixes only (3.61.1, 3.61.2 …), never a feature or a migration. No
support window is promised for any 3.x release – administrators are prompted to update to the latest release so security
fixes apply. Since 16 December 2026 3.61 is no longer supported.

`zh` means Simplified Chinese (owner, 13 October 2026).

## Not planned

- English renames of database tables or columns (21 and 22 October 2026, confirmed on 10 November 2026) – `Core\Names`
  keeps the English aliases for queries instead.
- A second e-mail renderer or an e-mail builder; automations, A/B tests, open tracking or per-recipient click tracking.
  Audiences among confirmed subscribers (language, "is a customer") came in 3.54 (owner decision of 21 November 2026);
  mail to leads without consent never.
- Invoices and HR (owner decision of 21 November 2026).
- A chat with Claude inside the admin that runs on the site's own Anthropic key (decided on 3 October 2026) – "Ask Claude"
  hands the work to Claude through requests instead.
- Multisite in one installation, e-commerce, memberships, a visitor-facing AI chat, a headless or GraphQL API, real-time
  co-editing.
- More style presets, approval workflows, PHP themes.
- A fleet console that reaches into sites – remote commands or Claude tokens held by the console (decided on 2 October 2026).
- Reversed on 2 October 2026 and delivered: form logic (2.12), appointment booking, structured importers and an
  extension API (3.0). Add-ons are installed by copying a folder – never uploaded or downloaded by Kaleta.

## Later

- Visitor dictionaries keyed by English text, like the admin ones (moved from 2.4).
- Legal text templates with a clear disclaimer (privacy policy, terms, cookie policy) per country.
