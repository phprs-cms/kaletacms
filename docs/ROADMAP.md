# Kaleta roadmap

What is planned next and what the owner has decided about the road to 4.0. Dates are not promised; releases ship when
they are tested. What each released version brought is in the [changelog](CHANGELOG.md); what stays compatible is in the
[release policy](RELEASE-POLICY.md).

## Next

3.55 brought waiting for the customer: Enquiries has three piles – To do, Waiting for the customer (with how long) and
Resolved; the reply form, the enquiry and Claude say when it is the customer's move, and the waiting ends by hand, by
resolving, by a new enquiry from the same address or by the customer's decision on a quote's link; a quote can be duplicated for
another customer, priced from that customer's price list. 3.56 brought collection pages without holes: an element can show
only when a field of the item is filled, and the generated item template leaves out the lines of empty fields; a list
filtered by an empty `{{field}}` directly in an item template shows nothing instead of the whole collection; a no-break
space between two words survives every save; a build or class save says what the cleaning dropped; the migration report
reads the news list's wrapper; and System status, together with every build save, names a list filter nothing can fill.
3.57 brought recovery: Settings → Backups lists the encrypted database copies of the off-site folder (also another site's,
for a new server), downloads one for the guarded restore with the recovery key and brings back the media and private files
the site lacks without overwriting anything; a release that needs a PHP extension the server lacks is no longer offered or
installed. 3.58 brought images and building convenience: a background image follows the focal point marked in Media
unless its style sets a position, backgrounds have a size and a position, an image can be decorative, a text edited on the
canvas has a formatting bar, and building got shorter – categories in `save_collection_items`, underline and calc() in
class states, a site class keeps its layout in `build_from_html`, a link style for texts and a list row's class by a field.
Next: a re-audit. A full-text engine for the site search (FULLTEXT, an ngram parser or an
outside service) waits until measurements ask for it. Each release lists what it brought in the changelog when it ships.

## Path to 4.0 (owner decisions of 13 October 2026, revised on 21 and 22 October and 10 November 2026)

**No English renaming of tables or columns – not in 4.0 and not later.** The owner rejected it on 21 and 22 October 2026
("it doesn't matter to most users") and confirmed it in the plan of 10 November 2026. The Czech tables and columns stay;
`system/sql/names.php` (`Core\Names`) stays as the map of English aliases, so `{news}` and `{novinky}` both work in
queries and add-ons may keep either; new tables and columns get English names. The 3.15 bridge in `Core\Db` (a database
whose tables carry the English names: the marker, the retry after a missing table, the `$english` branch of
`Migration::statements`) is removed by the next major release – no release ever renamed a database. Every promise that
4.0 renames tables is withdrawn; the renaming is cancelled for good.

**The business blocks stay built in (decided with the 4.0 plan, 3.59).** CRM (contacts, companies, the pipeline), quotes and
price lists, bookings, job applications, the newsletter, whistleblowing and the other business features remain built-in
extensions that an administrator switches on and off (`Core\Extensions::CATALOG`). Nothing of them moves into add-ons, in
4.0 or later: their MCP tools keep their names (an add-on's tools carry the `ext_<slug>_` prefix, so a move would rename
them), and their tables stay where they are. Add-ons (`extensions/<slug>/`, `Kaleta\Extension\Api`) are for other
developers' features.

**4.0 installs only over the final 3.x release (3.61).** A site on an older 3.x first updates to 3.61 – as any update, in
one step from its own version – and then gets 4.0. 3.58.1 proved that path from as far back as 3.12.1. From 3.60 the update also waits
until nothing is half-done: migrations, the import recheck, job enquiries moving, private files sealing, an import, a
restore or a newsletter being sent.

| Release | What |
|---|---|
| 4.0 | No date and no fixed content yet. What needs a major: removing the 3.15 bridge, export format 3 by default (format 2 still read), a unique key on `source_norm` once the reported collisions are resolved. Never installed automatically – the administrator starts it, a backup comes first. 4.x is published in `aktualizace-4.json`: 3.15+ reads it and shows the offer, but installs it only from 3.61, the newest 3.x. MCP tools, parameters and Czech aliases unchanged. |
| 4.1 | UTC instants table by table (docs/design/4.0-data-model.md §6 step 2). |

No support window is promised for any 3.x release – administrators are prompted to update to the latest release so
security fixes apply. `zh` means Simplified Chinese (owner, 13 October 2026).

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
