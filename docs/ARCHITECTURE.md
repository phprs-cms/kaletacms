# Architecture

A short map of Kaleta for contributors: how a request runs, which layer code belongs to, and where to look. The rules for
day-to-day work are in [CONTRIBUTING.md](../CONTRIBUTING.md); the database is described table by table in
[schema.md](schema.md).

Kaleta is plain PHP (8.3+) with no framework and no Composer: a PSR-4 autoloader in `system/bootstrap.php` maps
`Kaleta\X\Y` to `system/src/X/Y.php`. MySQL 8 / MariaDB 10.6+ through PDO, server-rendered HTML, a little vanilla
JavaScript, no build step.

## How a request runs

| Entry | What runs | Answer |
|---|---|---|
| `index.php` | `Core\App::boot()` → `Front\Kernel::handle()` | the public site, feeds, `/mcp`, OAuth, forms |
| `admin.php` | `Core\App::boot()` → `Admin\Kernel::handle()` | the administration (`?module=…&action=…`) |
| `install.php` | `Install\Installer::handle()` | the installer of a new site |
| `/mcp` (via `index.php`) | `Mcp\Server` → `Mcp\Tools` and its handlers | the Claude connection (JSON-RPC) |
| cron `/tasks` | `Core\Scheduler` | background jobs; without cron they run after visits |

1. **Boot.** `App::boot()` reads `config.php`, opens the database lazily (`Core\Db`), applies the site's time zone and the
   language. Settings come from `ka_nastaveni` through `Core\Settings` on first use (large values only when asked for).
2. **Public site.** `Front\Kernel::handle()` checks stored redirects, maintenance and the firewall, answers a cache hit from
   `Core\PageCache` (anonymous visitors only), then routes by path through the rows of `Front\Kernel::ROUTES` (3.50): the home page, `/novinky/…` (the news slug is a setting),
   collections, pages by slug (`Core\Routes::RESERVED_SLUGS` are taken), files like `sitemap.xml` or `llms.txt`. A page is
   a build (JSON tree) rendered by `Builder\Build::render()` inside the site parts (header, footer) into
   `system/views/front/base.php`; SEO tags and structured data come from `Front\Seo`.
3. **Administration.** `Admin\Kernel` signs the user in (`Core\Auth`: password, TOTP, passkeys), checks the CSRF token
   and the section rights, and calls `actionX()` of the module class in `Admin\Modules\…`; views are plain PHP in
   `system/views/admin/`. Every POST that can change the site clears the page cache.
4. **After the answer.** `index.php` and `admin.php` send the response first, then run queued work (`Core\AfterResponse`):
   webhooks, mail (`Core\Mail` queue), contact linking, scheduled publishing (`Core\Notifications`) and updates
   (`Core\Updater`).

## Layers

Each namespace may call only the ones listed for it (the rule and today's exceptions: [design/code-layers.md](design/code-layers.md),
kept by a unit test).

| Namespace | What it is | May call |
|---|---|---|
| `Compat` | HTML5 parser for PHP 8.3 | – |
| `Core` | database, settings, the rules of the data (news, CRM, bookings, imports, reports, updates) | Compat, Connectors, Extension |
| `Connectors` | adapters of outside services (Google, CRMs, Bing) | Core, Compat |
| `Extension` | the add-on API (`Extension\Api`) | Core, Compat |
| `Import` | structured importers | Core, Compat, Builder |
| `Builder` | builds, elements, design system, collections, components | Core, Compat, Connectors, Extension, Front |
| `Front` | the public site: routing, rendering, cache, forms | Core, Compat, Connectors, Extension, Builder |
| `Fleet` | the fleet console and the site's heartbeat | the above but Mcp, Install, Admin |
| `Mcp` | the MCP server, its tools and translators | everything but Admin and Install |
| `Install` | the installer | Core, Compat, Builder, Front |
| `Admin` | the administration | everything |

A rule of the data belongs in **Core** even when only one screen uses it today – MCP, the background jobs and the
importers will need it too. An admin module reads the request, calls Core and renders.

## Where things live

| What | Where |
|---|---|
| Classes | `system/src/<Namespace>/` |
| Views (admin, site, e-mail) | `system/views/` |
| Schema of a new site / migrations | `system/sql/schema.sql` / `system/sql/migrace/NNNN-name.sql` (or `.php` for a data migration) |
| English names of tables and columns | `system/sql/names.php` (`Core\Names`), rendered into [schema.md](schema.md) |
| Dictionaries | `system/jazyky/<code>.php` (site), `admin-<code>.php`, `install-<code>.php`; admin scripts `image/jazyky/admin-<code>.js` |
| Admin CSS and JS | `image/admin.css`, `image/admin.js`; the page builder `image/stavitel.js` + `stavitel.css` |
| Site CSS and JS | `image/sablona.css` (frame), `image/web.css` + `image/web.js` (shared elements) |
| MCP contract | `tools/contracts/*.json` (`php tools/contracts.php` – changes must be additive) |
| Job applications | `Core\Applications` (intake, reading, status and deletion) with `Core\ApplicationFiles` (the sealed CVs), `Core\ApplicationRetention` (deadlines and the daily clean-up), `Core\ApplicationReplies` (templates and replies), `Core\ApplicationMove` and `Core\ApplicationCounts`; callers name these classes directly (3.60) |
| Quotes | `Core\Quotes` (identity and rights, reading, saving, the customer block, the status life cycle and the snapshot) with `Core\QuoteLines` (totals, discounts and one line as stored), `Core\QuoteNumbers` (the number format and the counter per year) and `Core\QuoteIntake` (the lines of an enquiry and the prepared draft); callers name these classes directly (3.60; only `Quotes::afterResponse` stays until 4.1); `Quotes::duplicate()` – a new draft for any customer, always through `save()` (3.55). Enquiry reads carry `Core\EnquiryVisibility::visible()`; waiting for the customer is `Core\EnquiryWaiting` (`OPEN`, `set()` / `clear()` / `clearForAddress()`, the column `waiting_since` beside `stav`) (3.55) |
| Replies and attachments | `Core\ReplyMail` (one sender: Reply-To, signature, quotation), `Core\SavedReplies` (the firm's texts per language), `Core\ReplyAttachments` (files a person chooses, never queued) and `Admin\AttachmentBox` (3.49) |
| Choosing by search | `views/admin/pick.php` (an ordinary select or input with `data-pick`) and the "choosing by search" block of `image/admin.js`; the read-only `search_json` actions of the modules answer (3.49) |
| Files on a record | `Core\InternalFileLinks` – the only class naming `ka_internal_file_links`, with the one access rule (3.49) |
| Rules that Core took over in 3.50.1 | `Core\Routes::RESERVED_SLUGS` and `slugReserved()`, `Core\Clock::edited()` (page slugs and the edit stamp), `Core\EnquiryVisibility::NOT_SPAM` and `Core\EnquiryFiles::delete()` (enquiry spam rule and attachment clean-up), `Core\RedirectStore` (`twin`, `add`, `takeOver` – every redirect writer), `Core\StatsGate` (`isOn`, `enabled`, `isBot`, `BOTS`); callers name Core – the forwards on the admin modules and `Front\Stats` are gone (3.60, 4.0; unit 4632) |
| Quote baskets and the price list | basket lines only from the basket field of the published form (`Products::basketLabels`, smoke 3900); a collection is mapped to the price list only in Quotes → Price list settings (`setup`); the office's first steps are `views/admin/first_steps.php` |
| Newsletters and the send register | `Core\Mailing` (start, the queue, pause/resume/cancel, the brake – 5 failed attempts in the last 50 – and the remainder `skipped_count`), `Core\SendRegister` (the fingerprints of addresses that bounced or refused, kinds `bounced` and `refused` in `ka_restore_ledger`; asked by newsletters, testimonial requests and Subscribers), `Core\SenderIdentity` (the sender line of the company name and postal address, null when either is missing) and `Core\Mail::lastResult()` (the stage and reply code of the last delivery); the e-mail texts per language through `Settings::wording()` (3.51); who a newsletter goes to in `Core\Audience::where` (every count, guard and the queue), `Core\RecipientCountChanged` (the confirmed number differs at the start), `Core\NewsletterResults` (unsubscribed and visits) and `Front\Subscription::request` (both sign-up paths, the proof of consent) (3.54) |
| Search | `Core\Db::likeWords()` and `likeJson()` (every admin list and its MCP tool – words in any order, the collation on the column), `Core\RecordSearch` (the palette's `admin.php?action=palette_search` and MCP `search`, each kind with the condition of its list), `Admin\Palette` (quick actions and `KEYWORDS`), `views/admin/paging.php` with `mark_words()`/`mark_snippet()` (one paging, Found and marks), `Core\SiteSearch` (`/hledani` and MCP `search_site`: candidates in SQL, ranking, snippets and the searched terms `ka_search_queries`), `Search::stem()`/`terms()` (word forms) (3.52); the stored search text of pages and items (3.53): `Core\SearchIndex` (`text()` from `CONTENT`, `page()`/`item()` after a save, `complete()`/`reindexNews()` in the job `search_index`, `pending()` for System status, `pageWords()`/`itemWords()` for the lists; 3.54: only the index is searched, `SiteSearch::waiting()` for the notice and `indexing`, `heal()` – a slice from `/hledani`, `afterBatch()` – the end of an import batch), `Core\SearchText` (the text of a published build, a decision per element type, components included), `Core\BuildText` (what `Build::asText` was), the rule in `Db::update()` that empties `hledani` when content changes, `Db::unjournaled()`, `Search::fold()`/`normalize()` version 2, `Search::indexWords()`, `Search::longEnough()` |
| Collection pages without holes | the condition `podminky.vyplneno` (`Collections::filledKeys()` / `anyFilled()`, read in `Build::meetsConditions`), an empty `{{field}}` filter in an item template (`CollectionList::unfilledFilter()`), the rule for a filter nothing can fill `Builder\ListFilters` (`unfillable()` for `Check::collections`, `refresh()` writing `list_filters_watch` for the System status row that `Core\Health` only reads) (3.56) |
| What a sanitizer dropped | `Builder\Dropped` (the third element of `Build::sanitize`; `Tools::saveBuild` and `save_classes` return `dropped`, `Vocabulary::droppedToEnglish()` names the fields); no-break spaces `WpContent::noBreakSpaces()` and `tidy()` in `image/editor.js` (3.56) |
| Images and building convenience | `Style` `velikost_pozadi` / `poloha_pozadi` and `podtrzeni`, the focal point of a background `Context::focalPoint()` passed to `Style::css()`, `Style::focalValue()`; Image `dekorativni` (`Check::builds` and its mirror in `image/stavitel.js`); Text `odkazy` (`Context::$baseCss`); Collection list `trida_pole` / `tridy_hodnot` (`CollectionList::classMap`, `cleanClassLines`, the row class through the `$inner` closure of `repeat()`); `HtmlConverter::withoutDefaultStyle()`; `ItemBatch` `categories`; the canvas formatting bar `canvasFormatBar()` with `window.kaletaOdkazDialog` (`image/editor.js`) (3.58) |
| Restore from the off-site copy | `Core\OffsiteRestore` (`listBackups`, `fetchBackup`, `restoreFiles` with `localTarget` / `missingFiles`; the listings `parseS3Keys`, `parseMlsd`, `walkFolder`); the transport is `RemoteBackup::open()` (`$get`, `$scan`); admin actions `remote_list`, `remote_fetch`, `remote_files`, `remote_files_next` in `Admin\Modules\Settings`, views `settings/offsite.php` and `settings/offsite_files.php` (3.57) |
| PHP extensions of a release | `KALETA_REQUIRED_EXTENSIONS` / `KALETA_RECOMMENDED_EXTENSIONS` (bootstrap) read through `Core\PhpExtensions`; the manifest field `rozsireni` under signature v3 (`Signature::manifestMessageV3`, `podpis3`, written by `tools/release.php`); `Updater::choose` (`vyzaduje_rozsireni`) and `install()`; `Installer::extensionLabels`, `Health::extensionPurposes` and `Health::offeredExtensions` (3.57) |
| Positions from addresses | `Core\Geocoder` (OpenStreetMap Nominatim, cache `storage/geocode/`), `Builder\Geocoding` (`plan`, `step`, `write`), admin `Admin\PositionActions` + `views/admin/collections/positions.php`, MCP `Mcp\Handlers\GeocodeTools`; the switch `"geocoding"` under signature v4 (`Signature::manifestMessageV4`, `podpis4`, `Updater::geocodingState` → setting `geocoding_off`, written by `tools/release.php` from `tools/channel/geocoding-off`, checked by `tools/check-channel.php`) (4.0.14) |
| Pre-orders for pickup | `Core\Preorders` (feature `preorders`; the menu from a collection `menu`, days and slots `days` / `slots` / `orderable`, `place` – the slot row of `ka_preorder_slots` locked for capacity, the counter's `hand` / `savePackaging` / `noShow` / `cancel`, taken back by `Core\PreorderUndo`, the QR payment `qrPayment`, the hourly job `hourly` with `sendDayList`, retention `purge`), the element `Builder\Elements\Preorder` (`predobjednavka`, checked by `Check::builds`), the public side `Front\Preorder` (`POST /_preorder`, `/_preorder/cancel/<token>`), admin `Admin\Modules\Preorders` + `views/admin/preorders/`; personal data and erasure in `Core\PersonalData`, migration 0149 (4.1.0) |
| Claude's limits | the hourly limit of changes counts per user (all of their connections); undo goes by connection name and user (`AgentJournal::connectionLabel`) |
| Add-ons of other developers | `extensions/<slug>/`, talking only to `Kaleta\Extension\Api` ([EXTENSIONS.md](EXTENSIONS.md)) |
| Tests | `tools/tests/unit/` and `tools/tests/smoke/` ([README](../tools/tests/README.md)), browser suite `tools/test-browser.sh` (step files in `tools/tests/browser/`, 3.49) |

## How to add …

- **An admin module:** a class in `Admin\Modules\` (extends `Admin\Module`), its views in `system/views/admin/<module>/`,
  an entry in the menu and the section rights (`Users::defaultModules()`), and the same ability through MCP (the parity
  map in the unit tests lists every admin action).
- **An MCP tool:** the handler and its schema row in one `Mcp\Handlers\…` trait (`<trait>Definitions()`, built with
  `Mcp\Schema`; the name in `Tools::ORDER`), the English description in `Mcp\Translator::TOOLS`, the annotations in
  `Mcp\Catalog`, a contract entry (`php tools/contracts.php --update` records `mcp-tools.json`),
  and never in the catalogue's essentials. Output keys are additive only.
- **A setting:** a key with its default in `Core\Settings::DEFAULTS`, a row in `Core\Settings::DECLARATIONS` (3.50: `tab` and
  `type` for a form field, and the flags `secret`, `export`, `mcp`, `per_language`, `lazy` that are true for it) and, with a tab,
  a `$field(...)` row in `system/views/admin/settings/<tab>.php`. Code asks `Settings::fields()`, `keysWith(flag)` and
  `claudeMaySet(key)` (4.0: the mirror lists of 3.49 are gone; `php tools/settings.php <key>` shows all).
- **A public route:** after the page cache, a row `[method, exact path or anchored pattern, handler]` in
  `Front\Kernel::ROUTES` and a private `route…()` method that returns `null` when the address is not its own (feature off,
  wrong token), so the next row gets a turn. Rows run top to bottom; unit 4531 holds the full ordered list of handlers, so a
  new row means a new line there, and a one-segment path joins `Routes::NEWS_RESERVED`. The gates before the cache (redirects,
  firewall, maintenance …) stay as code in `handle()`.
- **A migration:** the full change in `schema.sql`, a new file in `system/sql/migrace/` with the next number, and
  `KALETA_DB_VERSION` raised in `system/bootstrap.php`; then `php tools/schema-doc.php` and `tools/test-migrations.sh`.
  Write it for MySQL and MariaDB alike. Since 4.0 `schema.sql` is the baseline (`Migration::BASELINE`, 145): the folder
  holds only the migrations after it, and 4.0 refuses an older database (the maintenance page, one page in the admin).
  `tools/test-migrations.sh` therefore starts from v3.61.0. The 3.x line takes no new migration (`tools/check-migrations.php`).
- **A change of what an update calls:** the request that installs a release runs the old release's classes it has already
  loaded together with the new files. What it calls after the copy keeps its name and signature (unit 5522); a data
  migration uses only the members of `Db` and `Settings` that the older code has (unit 5492).
- **A builder element:** a class in `Builder\Elements\` registered in `Build::ELEMENTS`, its content fields, allowed tags
  and base CSS; an English entry in `Mcp\Vocabulary`.
- **A new kind of task target:** `Inbox::TARGETS`, `Inbox::parse`, `Tasks::cleanTarget` and `sweep`, `Assignment::KINDS`
  and its label in `my_work` (a unit test checks all of them).
- **An interface text:** `t('English text')` and the translations through `tools/add-translations.py`.

## Czech and English

Kaleta started as a Czech project. Since 1.4 all identifiers, comments and new interface texts are English; what stays
Czech is the data model that installed sites and MCP connections depend on: older table and column names, the keys of a
build's JSON and of the design system, a few setting values (`dark_mode` = `vypnuto | auto | tmavy`), file names in
`image/` and the admin's CSS classes and `data-` attributes. They are never renamed. New tables, columns, settings,
classes and attributes are English. At the MCP boundary `Mcp\Translator` and `Mcp\Vocabulary` translate the Czech names to
English and back, so Claude sees an English interface. For the meaning of a Czech column see [schema.md](schema.md); for
product terms see [glossary.md](glossary.md).
