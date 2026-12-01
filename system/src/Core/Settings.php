<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Site settings from the table ka_nastaveni (promenna => hodnota).
 */
final class Settings
{
    /** Default values; at the same time the list of all known settings. */
    public const array DEFAULTS = [
        'site_name' => 'Můj web',
        'site_url' => '',          // https://www.example.cz - links in e-mails, feeds and notifications are built from it (not from the Host header)
        'site_description' => '',
        'keywords' => '',
        'site_email' => '',
        'logo' => '',
        'favicon' => '',
        'company_name' => '',          // registered business name (s.r.o., sole trader…) – "Nastavení → Firma" (Business details); on the site the Company details element, for search engines schema.org
        'company_type' => 'LocalBusiness',
        'company_id' => '',
        'company_vat_id' => '',
        'company_register' => '',       // entry in the commercial register (court and file number, Handelsregister…) – imprint
        'company_representative' => '',       // who represents the company (managing director, Geschäftsführer…) – imprint
        'company_street' => '',
        'company_city' => '',
        'company_postcode' => '',
        'company_country' => '',        // 3.5: empty = not stated (was CZ; a country the site did not set is no longer claimed in the structured data)
        'company_phone' => '',
        'company_email' => '',          // the company's public contact e-mail (Company details element, schema.org); the site e-mail is not published
        'company_hours' => '',         // opening hours by lines: "Po–Pá 8:00–17:00" (Front\Company::openingHoursLines)
        'company_map' => '',
        'company_gps' => '',
        'email_signature_template' => '', // 3.37: the fallback e-mail signature of a person without a Team record, by lines with {name} {position} {phone} {email} {company} {website} {address}; '' = the standard layout (Builder\UserSignature)
        'enquiries_months' => '24',    // form enquiries older than this many months are deleted (personal data should not be kept forever); 0 = do not delete
        'triage_assistant' => '0',      // new enquiries are sorted by the AI assistant (2.12, Core\Triage) – off: the text goes to the AI provider
        'job_applications_months' => '0', // applications to job openings (enquiries from a Job openings item page, Core\Jobs) are deleted after this many months; 0 = like other enquiries
        'applications_months' => '6',   // 3.34 (Core\Applications): a decided application is deleted this many months after the decision, an undecided one after this long without activity; 0 = keep. Migration 0120 (and the first move by form) starts it at job_applications_months when set, otherwise at enquiries_months – an update never shortens the retention (3.34 review H1)
        'applications_retention_confirmed' => '', // 3.34 review H1, second review N8: the highest application id an administrator confirmed by saving Applications → Settings; moved ones above it are never deleted (Core\ApplicationRetention::confirmedUpTo)
        'applications_pool_months' => '12', // 3.34: how long the consent for future openings keeps an application (pool_until)
        'applications_notify_full' => '0', // 3.34: the e-mail about a new application carries the fields (otherwise the position and a link only)
        'applications_claude' => '1',   // 3.34: Claude may read applications through the connection of a user with the section (never the CVs)
        'application_templates' => '',  // 3.34 B: the reply templates rewritten per language – JSON {code: {received|interview|rejection: {subject, text}}}; '' = the built-in ones (Core\ApplicationReplies::TEMPLATES)
        // 3.38 (Core\Prices, Core\Quotes): quotes and internal prices – none of them readable or writable over MCP update_settings
        'quote_number_format' => '{YYYY}-{NNNN}', // the number of a quote: {YYYY} or {YY}, {NNNN} (as many N as digits), a prefix in front (N{YYYY}-{NNNN})
        'quote_next_number' => '',      // the next number to continue an existing series this year (saving it only raises the counter)
        'quote_valid_days' => '30',     // a new quote is valid this many days
        'quote_vat_payer' => '1',       // the firm is a VAT payer; 0 = new quotes are without VAT (vat_mode none)
        'quote_vat_rate' => '',         // the default VAT rate in % (a price without its own rate); '' = not set yet
        'quote_vat_rates' => '',        // the short list of rates offered on a line, comma-separated (e.g. 21,12,0)
        'quote_max_discount' => '20',   // the largest discount in % Claude may save; above it only a person in the admin
        'quote_intro' => '',            // the default text above the lines of a new quote
        'quote_terms' => '',            // the default text below the lines
        'quote_footer' => '',           // the footer of the document
        'quote_link_days' => '30',      // the customer's link stops working this many days after the validity
        'quotes_months' => '36',        // retention: months after the last status change; 0 = keep
        'quote_set_deal_value' => '1',  // sending offers to set the linked deal's value to the net total (ticked by default)
        'quote_customer_decision' => '0', // 3.40: the customer may accept or decline a sent, valid quote on its page (design A-12: off by default)
        'quote_track_opened' => '0',    // 3.40: record when the customer's link is first opened – the time only (a mild form of tracking, off by default)
        'quote_attach_pdf' => '1',      // 3.40: sending attaches the quote as a PDF (the default of the box in the send dialog)
        'quote_price_collections' => '', // 3.42: further collections whose items are products of the price list – JSON [{collection, code, variants}] (Core\Prices::mapping)
        'quote_auto_draft' => '0',      // 3.42: a new enquiry about products gets a draft quote by itself (Core\QuoteIntake::prepareDraft; never sent)
        'contacts_months' => '24',      // 3.28 (Core\Contacts): a contact with no activity for this many months is anonymised by the clean-up; 0 = keep. Migration 0114 starts it at enquiries_months
        'whistleblowing_enabled' => '0',  // the whistleblowing channel at /_report (2.14, Core\Whistleblowing)
        'whistleblowing_readers' => '',   // ids of the users who may open reports (comma-separated); nobody else sees their content
        'whistleblowing_intro' => '',     // the introduction above the report form (plain text)
        'whistleblowing_retention_months' => '24', // closed cases are deleted this many months after closing
        'look_draft' => '',           // draft of the look not published yet (JSON, Core\Look): design system, classes, menus
        'design_system' => '',        // colors, fonts, scale and dimensions of the site (JSON, Builder\DesignSystem); empty = default
        'brand_accent' => '',         // legacy: the site's main color, read only until design_system is saved
        'dark_mode' => 'vypnuto',   // dark appearance of the site: vypnuto (off) | auto (by the visitor's device) | tmavy (always dark)
        'theme_switcher' => '0',      // light / dark / by device switcher for visitors (in the header next to the languages)
        'brand_heading_font' => 'vychozi', // key from Front\SiteIdentity::TITLE_FONTS
        'brand_text_font' => 'vychozi',            // image instead of the text name in the header
        'footer_text' => '',
        'social_facebook' => '',
        'social_instagram' => '',
        'social_x' => '',
        'social_youtube' => '',
        'social_linkedin' => '',
        'time_zone' => 'Europe/Prague', // the site's time zone: news dates, scheduled publishing, statistics (App::applyTimezone)
        'site_language' => 'cs',         // site language: template texts, <html lang>, structured data (Core\Language)
        'german_register' => 'formal',        // form of address in the German texts for visitors: formal (Sie) | informal (du); the administration has its own choice per user
        'additional_languages' => '',         // further language versions at /en/, /de/… (Language versions extension), comma-separated codes
        'home_page' => '0',     // page (ka_stranky.ids) as the site's home page; 0 = news listing
        'news_per_page' => '9',        // news items per listing page
        'maintenance' => '0',              // maintenance mode: visitors see a notice, logged-in administrators see the site
        'maintenance_text' => 'Na webu právě pracujeme. Zkuste to prosím za chvíli.',
        'screen_mode' => '0',          // screen mode (2.11, Front\Screen): the kiosk page /screen/<secret> for a TV in the reception
        'screen_seconds' => '10',      // seconds per slide (5–60)
        'screen_collections' => '',    // addresses of the collections shown, comma-separated
        'screen_news' => '1',          // the latest news with their images
        'screen_hours' => '1',         // today's opening hours with "Open now, until 17:00"
        'screen_clock' => '1',
        'screen_secret' => '',         // the secret part of the address; created when the mode is switched on, shown only in the administration
        'webhook_url' => '',          // where to send the data of a just-published news item (Make, Zapier...)
        'webhook_enquiries' => '',    // where to send a new enquiry from a form (CRM, Make, Zapier, n8n…)
        'webhook_applications' => '', // 3.40: where to send the event application.received – the number and the position only, never the applicant (Core\TalentPool::webhook, Applications → Settings)
        'webhook_secret' => '',       // created by itself; signs webhook calls (X-Kaleta-Signature), shown only to administrators
        'require_2fa' => '',          // '' | spravci (administrators) | vsichni (everyone) – mandatory two-factor login
        'signin_passkey_only' => '',  // 3.35: '1' = accounts with a working passkey sign in with it only (Core\SignInPolicy; config.php KALETA_PASSKEY_ONLY_OFF switches it off)
        'auto_suspend' => '',         // automatic suspension (2.8, Core\SecurityHygiene), a list: ucty = block accounts unused for 90 days, napojeni = revoke Claude connections unused for 60 days
        'page_cache' => '1',       // full-page cache for visitors who are not logged in (5 minutes)
        'link_check' => '1',     // look for broken links in news, page builds and collection items in the background
        'link_check_time' => '0',
        'redirect_auto' => '0',  // create redirects for addresses visitors could not find by itself (2.14, Core\RedirectMatcher)
        'redirect_auto_threshold' => '90', // only candidates with at least this score (50–100)
        'share_buttons' => '1',             // share links under a news item
        'social_networks' => 'facebook,linkedin', // networks a published news item gets social post drafts for (2.13, Core\SocialDrafts)
        'article_outline' => '1',       // table of contents of a news item from subheadings (from three H2)
        'related_news_auto' => '1',    // related news by tags and category
        'tasks_token' => '',          // secret part of the cron URL /tasks (the older /ulohy too)
        'stats' => '1',          // no longer read since 3.2: the Statistics feature (Core\Extensions 'statistika') is the only switch; kept for MCP update_settings
        'secret_key' => '',           // created by itself; signs links and salts the statistics hashes
        'secret_key_previous' => '',  // 3.19.1: the key before the last "new signing key" and when (Vault::previousKey) – opens a value sealed in that moment
        'vault_check' => '',          // 3.15 (N42, Core\Vault): the check value of the vault_key in config.php the encrypted data belongs to; empty = secret_key
        // SEO and GEO
        'indexing' => '1',          // 0 = the whole site noindex + Disallow in robots.txt
        'schema_org' => '1',          // structured data JSON-LD
        'share_image' => '',           // default image for sharing
        'share_image_auto' => '1',     // a page without any share image gets one drawn by the site (2.12, Front\ShareImage)
        'verification_google' => '',
        'verification_bing' => '',
        'robots_extra' => '',
        'ai_crawlers' => 'povolit',   // povolit | zakazat (GPTBot, ClaudeBot, PerplexityBot...)
        'url_slash' => 'bez',         // bez (/path) | s (/path/) | html (/path.html) – the preferred form is canonical, the others redirect
        'llms_txt' => '1',
        'data_migrations' => '',       // PHP data migrations that have run, by name (Core\Migration, 2.2)
        'data_migrations_unfinished' => '', // 3.34 review M3: data migrations that ran out of time and go on with the next request, by name (Core\Migration)
        'applications_seal_after' => '0', // 3.34 review M1: the id cursor of Core\ApplicationFiles::sealPending (the moved CVs are sealed in daily batches)
        'applications_move_until' => '', // 3.34 review M3: migration 0120 moves the job enquiries up to this id; '' = not moving (Core\ApplicationMove::movingCondition)
        'applications_move_deferred' => '', // 3.34 second review N5: '1' = an older release's update request wrote the state of migration 0120, the 3.34 code moves
        'applications_probe_seen' => '', // 3.34 third review F3: sha256 of an update probe without update_probe_at (an older release's updater)|unix time 0120 first saw it
        'private_files_probe_seen' => '', // 3.46: the same for migration 0134 (sealing the private files waits while an update checks itself)
        'private_files_sealing' => '', // 3.46 review H1: the private file a run seals right now (Core\SealedFiles::SEALING) – left set only by a run that died on it
        'private_files_unsealed' => '', // 3.46 review N2: '1' = private files of before 3.46 may still wait for sealing (SealedFiles::UNSEALED) – the admin's requests and the daily job seal and clear it
        'private_files_skipped' => '', // 3.46 review H1: files a run died on, "id|memory_limit" per line – skipped until the limit is raised (SealedFiles::SKIPPED)
        'applications_swept_on' => '', // 3.34 third review F2: the day the clean-up last swept storage/applications for orphans (once a day)
        'applications_files_since' => '', // 3.34 second review N9: unix time of the first sealed CV or move of applications – the restore screen warns about older backups
        'imported_recheck' => '',      // imported content checked again with today's sanitizers, JSON state (Core\ImportRecheck, 3.3.3)
        'agency_name' => '',           // who built the site and looks after it – on the sign-in screen and in the admin (2.4)
        'agency_url' => '',
        'agency_email' => '',
        'agency_phone' => '',
        'agency_logo' => '',           // a path from Media (media/…) or the system (image/…)
        'lead_attribution' => '0',     // remember the first page, campaign and referring site of a visit for its leads – with consent to marketing (2.3)
        'claude_change_limit' => '0',    // guardrails for Claude (2.15, Core\Guardrails): changes per connection and hour, 0 = no limit
        'claude_destructive' => '1',     // 0 = no deleting, trashing or discarding through Claude
        'claude_protected_pages' => '',  // page ids Claude must not change
        'claude_apps_only' => '0',       // 1 = OAuth registration and sign-in only for Claude's own apps (Front\OAuth::CLAUDE_HOSTS, 3.3.4)
        'claude_instructions' => '',   // what the site owner wants Claude to keep to (brand voice, house rules) – every connection gets it (2.2)
        'claude_instructions_notice' => '', // 3.15 (N44, Core\ClaudeInstructions): the last change (JSON) until an administrator looks at it
        'security_contact' => '',      // who takes reports of security problems (e-mail or https page) – /.well-known/security.txt (2.1)
        'news_slug' => '',          // first segment of the news URLs in every language (blog → /blog/x); empty = novinky / news (Core\Routes)
        'news_title' => '',         // 3.18.2: heading of the news list in the default language (Aktuality to go with /aktuality); empty = News in the site language
        'news_slug_previous' => '', // earlier news_slug values, comma-separated: their URLs redirect to the current ones (kept by Settings::set)
        'slugs_per_language' => '0', // 3.9: a page, news item, category or tag may share its slug with another language version (/kontakt, /en/kontakt); '1' on every site since 3.19 (migration 0106, the installer), a missing row = a site before 3.19; changed only by Core\Slug
        'slugs_switch_failed' => '', // 3.19: why migration 0106 could not make addresses unique per language here (JSON: reason, table, slugs or error, at); '' = it could or did not run
        'markdown_news' => '1',     // /novinky/<slug>.md
        'indexnow' => '0',            // after a news item is published, announce its URL to search engines (Bing, Seznam, Yandex)
        'indexnow_key' => '',
        // analytics
        'ga4_id' => '',
        'gtm_id' => '',                // Google Tag Manager container GTM-… (2.6): consent mode and conversion events in the data layer
        'matomo_url' => '',
        'matomo_id' => '0',
        'plausible_domain' => '',
        'head_code' => '',
        // privacy and cookies
        'cookies_mode' => 'vestavena', // zadna | vestavena | externi
        'cookies_external_code' => '',
        'cookies_text' => 'Používáme cookies k měření návštěvnosti. Pomáhají nám zlepšovat web.',
        'cookies_policy_url' => '',
        'marketing_code' => '',
        'cookies_log' => '1',    // record the consents given (evidence for a possible inspection)
        'captcha_provider' => '',      // an extra spam check for forms (2.6): hcaptcha | recaptcha | turnstile; empty = only the built-in protection
        'captcha_site_key' => '',
        'captcha_secret' => '',
        'captcha_fail_open' => '1',    // when the provider cannot be reached, accept the form on the built-in protection alone
        'cookies_log_months' => '36', // consent records older than this many months are deleted; 0 = do not delete
        'accessibility_toolbar' => '0', // the accessibility toolbar for visitors: larger text, contrast, underlined links, reduced motion (2.14, Core\Privacy)
        'enquiries_expiry' => 'delete', // what happens to an enquiry after enquiries_months: delete | anonymise (2.14, Core\Privacy)
        'booking_lead_hours' => '2',       // online booking (3.0, Core\Booking): the earliest time is this many hours ahead
        'booking_horizon_days' => '60',    // how far ahead a visitor may book
        'booking_cancel_hours' => '24',    // the customer's cancel link works until this many hours before the start
        'booking_reminder_hours' => '24',  // the reminder e-mail goes out this many hours before; 0 = none
        'booking_hold_hours' => '48',      // 3.3: a pending booking (a service that needs confirmation) holds its time this many hours
        'booking_pending_mail' => '',      // own text of the acknowledgement e-mail; empty = the built-in one (form of address and tone are yours)
        'booking_declined_mail' => '',     // own text of the decline e-mail; empty = the built-in one
        'booking_pending_thanks' => '',    // own thank-you message after a request; empty = the built-in one
        'health_token' => '',
        'alerts_enabled' => '1',       // alert e-mails when something breaks (2.8, Core\Alerts)
        'alerts_email' => '',          // where to; empty = the site e-mail
        'alerts_cursor' => '',         // the last event reported (internal)
        'alerts_last_sent' => '0',     // when the last alert went out (internal)
        'report_monthly' => '0',       // monthly report by e-mail (2.9, Core\MonthlyReport) – off, so an update never starts e-mailing by itself
        'report_recipients' => '',     // where to, comma or line separated (at most 10); empty = the site e-mail
        'report_last_month' => '',     // the month (Y-m) whose report went out last (internal)
        'firewall_enabled' => '0',     // the firewall of the public site (2.8, Core\Firewall)
        'firewall_proxy' => '',        // '' | cloudflare – where the visitor's address and country come from
        'firewall_ips' => '',          // blocked addresses and networks, one per line
        'firewall_countries' => '',    // blocked countries (ISO codes), only with a known country
        'firewall_rate' => '0',        // requests per minute from one address (0 = no limit)
        'firewall_probes' => '1',      // block for a day an address probing for other systems
        'update_probe' => '',          // one-time code while an update checks that the new version runs (internal, 2.8)
        'update_probe_at' => '',       // unix time the probe above was set (3.34 third review F3: a stale one no longer holds migration 0120 back)
        'site_key_secret' => '',       // this site's Ed25519 key (2.9, Fleet\Keys) – internal, never exported or shown
        'fleet_console_url' => '',     // the fleet console this site reports to (2.9, Fleet\Link)
        'fleet_console_key' => '',     // its public key: the console's answers must be signed by it
        'fleet_console_name' => '',
        'fleet_site_id' => '',         // this site's number on the console
        'fleet_updates' => '0',        // the console decides when new versions install here
        'fleet_update_allowed' => '',  // the version the console allowed in its last answer
        'fleet_answers_bound' => '',   // '1' once the console's answers carried the site and the request time (3.41, N121) – then they must
        'fleet_last_ts' => '',         // the time of the last heartbeat this site signed (3.41, N121) – an unpair request is newer
        'fleet_last_sent' => '',
        'fleet_last_error' => '',
        'fleet_versions' => '',        // console: versions it has seen and when (JSON, staged updates)
        'fleet_kit' => '0',            // receive the console's shared design kit as drafts (2.16, Fleet\Kit) – off by default
        'fleet_kit_version' => '0',    // the kit version applied here
        'fleet_kit_applied_at' => '',
        'fleet_kit_error' => '',       // why the last kit was refused (English, translated where shown)
        'fleet_uptime_days' => '',     // 3.26.1: this site's uptime days from its console (JSON, Fleet\Uptime) – internal, not editable, not exported
        'fleet_request_titles' => '1', // 3.16: the heartbeat carries the titles of Ask Claude requests (Fleet\Heartbeat) – on by default
        // 3.17, the console's side (Fleet\AlertRules, Fleet\Digest; Fleet → Alerts and digest)
        'fleet_alert_rules' => '',     // JSON kind => {on, threshold}; '' = the defaults (site down and site silent on, as before 3.17)
        'fleet_alert_recipients' => '', // up to 10 addresses; '' = alerts_email, otherwise the site e-mail
        'fleet_alert_quiet_hours' => '24', // the same alert for the same site is not sent again within this many hours
        'fleet_digest' => '0',         // the weekly digest e-mail on Monday morning – off by default
        'fleet_digest_titles' => '0',  // the digest names the requests by their titles – off by default (the e-mail leaves the console)
        'fleet_digest_sent' => '',     // the ISO week of the last digest (internal)
        // 3.30, the console's side (Fleet\Rollout, Fleet\Calendar; Fleet → Rollout and Calendar)
        'fleet_ring_pilot_hours' => '0',     // a pilot site may install a new version this many hours after the console first saw it
        'fleet_ring_normal_hours' => '48',   // a normal site: after this many hours (and after the pilots ran it without problems)
        'fleet_ring_careful_hours' => '168', // a careful site: after a week
        'fleet_expiry_reminders' => '30,7',  // reminders of expiring domain registrations (certificates too before 3.31.1), days before (at most 5 numbers, 0–365)
        'fleet_certificate_reminders' => '14,7', // 3.31.1: reminders of expiring certificates, days before (Fleet\Calendar::REMINDER_SETTINGS)
        'fleet_calendar_feeds' => '',  // JSON user id => sha256 of the secret of their calendar link (.ics) – never the secret itself
        'fleet_server_hint' => '',     // the site's side (3.30): the family of its web server last seen on a web request – the heartbeat of a command-line cron reports it (Fleet\Inventory)
        'domain_watch' => '',          // the last domain and mail check (JSON with the time of the check, Core\DomainWatch, 2.8) – internal, not editable
        'remote_backup' => 'vypnuto', // copy of the backup off the server: vypnuto (off) | ftp | s3
        'backup_host' => '',          // FTP server, or the S3 storage URL (s3.eu-central-1.amazonaws.com)
        'backup_user' => '',      // FTP user name / S3 access key
        'backup_password' => '',         // FTP password / S3 secret key (type "tajne")
        'backup_folder' => '',        // folder on FTP / bucket name
        'backup_region' => '',        // region S3 (eu-central-1…)
        'remote_backup_status' => '', // "YYYY-MM-DD HH:MM|ok" or the error text
        'auto_backups' => '1',         // automatic database backup: daily when something changed, otherwise weekly
        'backup_media' => '1',         // copy media/ to the off-site target too, incrementally (1.8)
        'backup_remote_days' => '90',  // 3.46 (N157): off-site database copies older than this many days are deleted after an upload; 0 = keep (a lifecycle rule of the bucket)
        'remote_media_status' => '',   // "YYYY-MM-DD HH:MM|ok or error|files waiting"
        'media_sync_check' => '0',     // when the background media copy last ran
        'backup_site_id' => '',        // 3.46 review L6: this site's mark in its backup names (Backup::siteMark, s + 8 hex) – the off-site prune deletes only names with it
        'remote_private_status' => '', // 3.46: the off-site copy of the private folders, "YYYY-MM-DD HH:MM|ok, paused or error|files waiting"
        'private_sync_check' => '0',   // 3.46: when the background copy of the private folders last ran
        'backup_key_confirmed' => '',  // 3.28 (D-W12, Core\RecoveryKey): "key id|Y-m-d H:i" of the recovery key an administrator confirmed saving – never the key; '' = off-site copies wait
        'update_url' => '',      // URL of the aktualizace.json file; empty = the project's default source
        'update_channel' => 'latest', // 3.8: latest (a new minor every week) or stable (security fixes, a new minor about monthly) – Core\Updater
        'update_cache' => '',
        'update_seen' => '',       // 3.10: the newest signed manifest each update source gave the site (JSON, Core\Updater – a stale one is refused)
        'update_major_cache' => '', // 3.15: the last answer of the next major version's manifest (aktualizace-4.json, Core\Updater – offered, never installed by itself)
        'update_behind_since' => '0', // 3.15: since when a newer release of the site's line has been offered (Unix time, 0 = up to date) – the update prompt
        'auto_updates' => '1',    // install security releases automatically
        'update_attempt' => '',    // the version the background maintenance is done with (announced, or out of tries), or "<version>|<tries>|<next try>" while tries are left (3.31.2, Core\Updater::attempt)
        'extensions' => '',            // enabled extensions (Core\Extensions); empty = default set
        'mail_mode' => 'mail',      // mail = the server's mail() function | smtp = own SMTP server
        'mail_from' => '',             // sender address; empty = the site e-mail
        'mail_reply_to' => '',        // address for replies (Reply-To)
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_encryption' => 'tls',    // tls (STARTTLS, port 587) | ssl (port 465) | zadne
        'smtp_user' => '',
        'smtp_password' => '',           // type "tajne": never written back into the form
        'smtp_provider' => '',         // 3.9: the mail service chosen in Settings → Mail (Core\MailServices); '' = derived from smtp_host
        'notification_check' => '0',   // when the check for newly published news items last ran
        'tasks_last_run' => '0',       // when cron last called /tasks (/ulohy) (newsletters are sent only while cron runs)
        'quote_auto_drafts_day' => '',  // 3.44 review L4: "<date>|<count>" – the drafts Kaleta prepared that day, discarded ones too (Core\QuoteIntake::prepareDraft)
        'newsletter_hourly_limit' => '300', // newsletters: at most this many e-mails per hour (the SMTP relay's limit)
        // 3.51 default wording, pending legal review – plan/texty-pravnik-351.md. Per language; an empty field = the translated
        // default of the reader's language (Settings::wording). Never set by Claude.
        'mail_identity' => 'Sent by {{company}}, {{address}}. {{registration}}', // the sender of a newsletter and a testimonial request (Core\SenderIdentity); {{registration}} = company ID and register entry
        'newsletter_reason' => 'You receive this e-mail because you signed up for news from {{site}} and confirmed it.', // why a newsletter arrived
        'mail_refuse_text' => 'If you do not want e-mails like this from us, tell us here: {{link}}', // the refuse line of a testimonial request
        'data_cleanup' => '0',         // when the daily cleanup of personal data last ran (Core\Notifications)
        'contacts_backfill' => '',     // 3.28 (Core\Contacts::backfill): how far the linking of older enquiries, bookings and subscribers got (JSON of the last ids)
        'default_currency' => '',      // 3.32 (U29, Core\Deals::defaultCurrency): the currency of new deal values; '' = automatic (company country, the deals' most used currency, site language)
        'pipeline_stages' => '',       // 3.31 (Core\Deals::stages): the stages of the pipeline as JSON [{key, label, kind open|won|lost}]; '' = New, Qualified, Proposal, Won, Lost
        'contacts_merged_at' => '',    // 3.28 (N328-3, Core\Contacts::mergedInto): when two contacts were first merged or a linked contact's address changed; '' = never, so linking a new address scans no table
        'categories_pending_review' => '', // collection categories a drafts-only connection wrote, waiting for a person (3.12, N312-3)
        'ai_provider' => 'anthropic', // anthropic | openai | google | mistral (Core\Assistant::PROVIDERS)
        'ai_key' => '',              // API key of the AI assistant (never written back into the form)
        'ai_model' => 'claude-sonnet-5',
        'first_steps_hidden' => '0',      // the administrator hid the first steps on the dashboard
        'office_steps_hidden' => '0',     // 3.45 (CPO 6): the administrator hid the office's first steps on the dashboard
        'quotes_steps_hidden' => '0',     // 3.45 (CPO 3): the administrator hid the first steps of quotes (Admin\Modules\Quotes::STEPS_HIDDEN)
        'appearance_saved' => '',        // the administrator has already saved the site appearance (first steps do not count the appearance from the starter site)
        'claude_first_used' => '',       // when a Claude connection first called the site (3.5, Mcp\Server) – until then the dashboard leads with "Connect Claude"
        'smtp_last_ok' => '',            // when the SMTP server last accepted a message and which one ("Y-m-d H:i:s|host", Core\Mail, 3.23) – Site audit's hand-over checklist
        'server_rules' => '',            // the last check whether the web server refuses storage/ and system/ (JSON, Core\ServerRules, 3.41 N120) – System status
        'stats_confirmed_since' => '', // 3.29 (Front\Stats::hit): the day the counting of page views confirmed by a visitor's browser started; '' = no beacon yet – internal
        'inbox_digest_day' => '',      // the day the daily summary of notifications last went out (3.26, Core\Inbox::run) – internal
        'search_index_at' => '',       // 3.53 (A3, Core\SearchIndex::STATE): "version:cursor" of the news search index; '' = version 1 (3.52 or older) – internal
        'search_index_checked' => '',  // 3.53 (SearchIndex::WAITING): "waiting:done" after the last run of the job with time – internal
        'application_forms_watch' => '', // 3.50.1 (Builder\ApplicationFormWatch): the pages and pop-ups whose application form was reachable / reported at the last hourly run (JSON) – internal
        'list_filters_watch' => '',    // 3.56 (Builder\ListFilters::refresh): the Collection lists whose {{…}} filter nothing fills, as last scanned (JSON) – System status, internal
        'starter_pages' => '',         // 3.33 (M2, Core\StarterPages): the installer's record of its starter pages as JSON {ids: fingerprint}; '' = a site from before 3.33 – internal
        // 3.42 (audit Q9): keys the code read or wrote without declaring them – declared so that every setting has a default here
        'newsletter_service' => '',    // the mailing service of the subscribers (Core\Newsletter): '' | brevo | mailerlite | mailchimp | ecomail | smartemailing | webhook
        'newsletter_key' => '',        // its API key (type "tajne", flag secret in Settings::DECLARATIONS)
        'newsletter_list' => '',       // the list or audience id at the service
        'newsletter_webhook' => '',    // the address of the "webhook" service
        'google_locations' => '',      // the Business Profile locations of the connected Google account (JSON, Core\GoogleBusiness)
        'google_rating' => '',         // the average Google rating last synced (Core\GoogleBusiness, a fact for Core\Facts)
        'google_reviews' => '',        // the number of Google reviews last synced
        'google_reviews_synced' => '', // when the reviews were last synced
        'cookie_scan' => '',           // the last scan of the cookies the site sets (JSON, Core\Privacy::scanCookies) – {{cookie_table}}
        'company_address' => '',       // never written: the address is company_street/city/postcode; read by Core\Privacy and named by Core\Blueprint::SETTINGS
        'company_vat' => '',           // never written (the VAT id is company_vat_id); named by Core\Blueprint::SETTINGS for older blueprints
        'accessibility_statement_page' => '0', // the page the accessibility statement was created on (Core\Privacy); 0 = none yet
        'addons_enabled' => '',        // the add-ons the administrator switched on, comma separated (Extension\Registry)
        'backup_test_url' => '',       // test copies only (Core\TestSeams::ADDRESSES): a local fake S3 server – never set on a real site
        'newsletter_test_url' => '',   // test copies only: a local fake mailing service
        'webhook_test_url' => '',      // test copies only: a local fake webhook receiver
        'cleaned_version' => '',       // the version after whose deployment the one-time cleanup of removed files has already run
        'db_version' => '1',            // number of the last applied migration (system/sql/migrace)
    ];

    /**
     * Settings that can be filled in separately for each additional language version of the site (key_en, key_de…); the
     * visitor's version reads its own value, an empty one falls back to the default language's. 3.9 (UXM-11): the cookie
     * bar text and the privacy policy link too. 3.50: a mirror of keysWith('per_language') kept for code of older releases
     * during an update (unit 4541) – read the declaration.
     * Removed by the first release whose oldest supported update source is 3.50 or later.
     */
    public const array PER_LANGUAGE = ['site_name', 'site_description', 'cookies_text', 'cookies_policy_url', 'mail_identity', 'newsletter_reason', 'mail_refuse_text'];

    /**
     * Large values only one feature reads (3.42, audit Q9): they are left out of the query that loads all settings and
     * read on first use, so a page that never needs them (every public page, the cache hits included) does not carry them.
     * Not the update manifests (update_cache, update_seen…): the background check after every response reads them, so
     * loading them apart would add queries instead of saving them. 3.50: a mirror of keysWith('lazy') (unit 4541).
     * Removed by the first release whose oldest supported update source is 3.50 or later.
     */
    public const array LAZY = ['look_draft', 'domain_watch', 'application_forms_watch', 'list_filters_watch'];

    /**
     * The tabs of the settings forms, in their order (3.50: from Admin\Modules\Settings::FIELDS). vzhled, presmerovani, claude
     * and extensions are saved by screens of their own (Site appearance, Redirects, Claude settings, Extensions) – their
     * types also check values from the Claude connection; sections (links to the settings that live in the sections,
     * Admin\SectionSettings) and console (paired by its own buttons, Fleet\Link) have nothing to save.
     */
    public const array FORM_TABS = ['general', 'languages', 'security', 'agency', 'vzhled', 'presmerovani', 'company', 'seo', 'analytics', 'cookies',
        'sections', 'mail', 'reports', 'claude', 'extensions', 'webhooks', 'backups', 'firewall', 'console', 'health'];

    /** The seconds a screen shows one slide (2.11, Front\Screen reads them): the bounds of screen_seconds. */
    public const int SCREEN_MIN_SECONDS = 5;
    public const int SCREEN_MAX_SECONDS = 60;

    /** Company types for the field company_type (vyber:…). */
    private const string COMPANY_TYPES = 'Organization|LocalBusiness|HomeAndConstructionBusiness|ProfessionalService|LegalService|AccountingService|MedicalBusiness|AutomotiveBusiness|Store|FoodEstablishment|LodgingBusiness|SportsActivityLocation|EducationalOrganization';

    /** 3.32: the currencies of the setting default_currency (Core\Deals::CURRENCIES) for its vyber: type. */
    private const string CURRENCY_CHOICES = 'EUR|CZK|PLN|HUF|RON|BGN|SEK|DKK|NOK|ISK|CHF|GBP|UAH|RSD|TRY|USD|CAD|AUD|NZD|JPY|CNY|INR|SGD|HKD|KRW|BRL|MXN|ZAR|ILS|AED|SAR';

    /**
     * 3.50 (Q9): what the code knows about each setting, declared once beside its default. A row is a key of DEFAULTS:
     *   tab           the settings form that has its field (FORM_TABS); with
     *   type          how the form and update_settings clean its value:
     *                 text | tajne (secret key: not printed back, empty field = no change; tajne:/regex/ also checks the format) |
     *                 radky (multi-line text) | kod (HTML/JS – entered only by the administrator) | url | email | emaily (up to 10
     *                 addresses, comma or line separated) | ano (yes/no) | cislo:min:max (number) | vyber:a|b (choice) |
     *                 seznam:a|b (checkboxes, saved as "a,b") | vzor:/regex/ (pattern) | pasmo (time zone) | hodiny (opening hours)
     * and the flags that are true for it:
     *   secret        sealed with the key from config.php (Core\Vault) – never shown, exported or given to Claude
     *   export        goes into the site export and comes back with an import (Core\SiteExport, Core\SiteImport)
     *   mcp           Claude may change it with update_settings (claudeMaySet; the other ones only in the administration)
     *   per_language  has a value per language version, key_en, key_de… (an empty one falls back to the default language)
     *   lazy          left out of the query that loads all settings, read on first use
     * Every key of a settings form has a row (in the order of the forms), the others only when a flag is true. A new
     * setting: its default in DEFAULTS, its row here and, with a tab, a $field() row in views/admin/settings/<tab>.php. The
     * lists Vault::SECRET_SETTINGS, SiteExport::SETTINGS, PER_LANGUAGE and LAZY are kept equal to keysWith() for code of
     * older releases that runs during an update (unit 4541); nothing new reads them.
     */
    public const array DECLARATIONS = [
        'site_name' => ['tab' => 'general', 'type' => 'text', 'export' => true, 'mcp' => true, 'per_language' => true],
        'site_url' => ['tab' => 'general', 'type' => 'vzor:#^https?://[a-z0-9.-]+(:\d+)?$#i', 'export' => true],
        'site_description' => ['tab' => 'general', 'type' => 'radky', 'export' => true, 'mcp' => true, 'per_language' => true],
        'site_email' => ['tab' => 'general', 'type' => 'email'],
        'footer_text' => ['tab' => 'general', 'type' => 'text', 'export' => true, 'mcp' => true],
        'social_facebook' => ['tab' => 'general', 'type' => 'url', 'export' => true, 'mcp' => true],
        'social_instagram' => ['tab' => 'general', 'type' => 'url', 'export' => true, 'mcp' => true],
        'social_x' => ['tab' => 'general', 'type' => 'url', 'export' => true, 'mcp' => true],
        'social_youtube' => ['tab' => 'general', 'type' => 'url', 'export' => true, 'mcp' => true],
        'social_linkedin' => ['tab' => 'general', 'type' => 'url', 'export' => true, 'mcp' => true],
        'home_page' => ['tab' => 'general', 'type' => 'cislo:0:4294967295', 'export' => true, 'mcp' => true],
        'news_per_page' => ['tab' => 'general', 'type' => 'cislo:1:100', 'export' => true, 'mcp' => true],
        'news_slug' => ['tab' => 'general', 'type' => 'vzor:/^(?:[a-z0-9]+(?:-[a-z0-9]+)*)?$/', 'export' => true, 'mcp' => true],
        'news_title' => ['tab' => 'general', 'type' => 'text', 'export' => true, 'mcp' => true],
        'share_buttons' => ['tab' => 'general', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'social_networks' => ['tab' => 'general', 'type' => 'seznam:facebook|linkedin|x|instagram'], // = SocialDrafts::NETWORK_KEYS (literal: no autoload per request; unit 4542)
        'link_check' => ['tab' => 'general', 'type' => 'ano'],
        'article_outline' => ['tab' => 'general', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'related_news_auto' => ['tab' => 'general', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'page_cache' => ['tab' => 'general', 'type' => 'ano'],
        'maintenance' => ['tab' => 'general', 'type' => 'ano'],
        'maintenance_text' => ['tab' => 'general', 'type' => 'text', 'export' => true],
        // screen mode (2.11, Front\Screen); screen_collections is added by fields() from the site's collections, the secret is created by actionSave
        'screen_mode' => ['tab' => 'general', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'screen_seconds' => ['tab' => 'general', 'type' => 'cislo:' . self::SCREEN_MIN_SECONDS . ':' . self::SCREEN_MAX_SECONDS, 'export' => true, 'mcp' => true],
        'screen_news' => ['tab' => 'general', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'screen_hours' => ['tab' => 'general', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'screen_clock' => ['tab' => 'general', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'time_zone' => ['tab' => 'general', 'type' => 'pasmo', 'export' => true],
        'default_currency' => ['tab' => 'general', 'type' => 'vyber:|' . self::CURRENCY_CHOICES], // 3.32 (U29, Core\Deals::defaultCurrency): '' = automatic
        // 3.23 (C12): the tabs that were part of General – the keys and the field names are the same as before
        'site_language' => ['tab' => 'languages', 'type' => 'vyber:' . Language::CODES, 'export' => true],
        'german_register' => ['tab' => 'languages', 'type' => 'vyber:formal|informal', 'export' => true, 'mcp' => true],
        'additional_languages' => ['tab' => 'languages', 'type' => 'seznam:' . Language::CODES, 'export' => true],
        'slugs_per_language' => ['tab' => 'languages', 'type' => 'ano'], // 3.9: never written directly; 3.19: only switched on, by Core\Slug::enableEverywhere (actionSave)
        'require_2fa' => ['tab' => 'security', 'type' => 'vyber:|spravci|vsichni'],
        'signin_passkey_only' => ['tab' => 'security', 'type' => 'ano'], // 3.35: turned on only by an administrator with a working passkey (actionSave)
        'auto_suspend' => ['tab' => 'security', 'type' => 'seznam:ucty|napojeni'], // = SecurityHygiene::SUSPEND_ACCOUNTS|SUSPEND_CONNECTIONS (unit 4542)
        'agency_name' => ['tab' => 'agency', 'type' => 'text', 'mcp' => true],
        'agency_url' => ['tab' => 'agency', 'type' => 'url', 'mcp' => true],
        'agency_email' => ['tab' => 'agency', 'type' => 'email', 'mcp' => true],
        'agency_phone' => ['tab' => 'agency', 'type' => 'vzor:/^[+()\d\s\/.-]{0,30}$/', 'mcp' => true],
        'agency_logo' => ['tab' => 'agency', 'type' => 'vzor:#^((media|image)/[A-Za-z0-9/_.-]{1,200}\.(svg|png|webp|jpe?g|avif))?$#', 'mcp' => true],
        // the site appearance is saved by the Appearance module; here only types for checking values from the Claude connection (it is not a Settings tab)
        'dark_mode' => ['tab' => 'vzhled', 'type' => 'vyber:vypnuto|auto|tmavy', 'export' => true, 'mcp' => true],
        'theme_switcher' => ['tab' => 'vzhled', 'type' => 'ano', 'export' => true, 'mcp' => true],
        // redirects for missing addresses are set on the Redirects screen (2.14); here only the types for values from the Claude connection
        'redirect_auto' => ['tab' => 'presmerovani', 'type' => 'ano', 'mcp' => true],
        'redirect_auto_threshold' => ['tab' => 'presmerovani', 'type' => 'cislo:50:100', 'mcp' => true],
        'company_name' => ['tab' => 'company', 'type' => 'text', 'export' => true, 'mcp' => true],
        'company_type' => ['tab' => 'company', 'type' => 'vyber:' . self::COMPANY_TYPES, 'export' => true, 'mcp' => true],
        'company_id' => ['tab' => 'company', 'type' => 'vzor:/^((?=.*\d)[A-Za-z0-9 .\/-]{1,24})?$/', 'export' => true, 'mcp' => true],
        'company_register' => ['tab' => 'company', 'type' => 'text', 'export' => true, 'mcp' => true],
        'company_representative' => ['tab' => 'company', 'type' => 'text', 'export' => true, 'mcp' => true],
        'company_vat_id' => ['tab' => 'company', 'type' => 'vzor:/^([A-Z]{2}[A-Z0-9]{6,12})?$/', 'export' => true, 'mcp' => true],
        'company_street' => ['tab' => 'company', 'type' => 'text', 'export' => true, 'mcp' => true],
        'company_city' => ['tab' => 'company', 'type' => 'text', 'export' => true, 'mcp' => true],
        'company_postcode' => ['tab' => 'company', 'type' => 'vzor:/^[A-Z0-9 -]{0,10}$/i', 'export' => true, 'mcp' => true],
        'company_country' => ['tab' => 'company', 'type' => 'vzor:/^([A-Z]{2})?$/', 'export' => true, 'mcp' => true],
        'company_phone' => ['tab' => 'company', 'type' => 'vzor:/^[+()\d\s\/.-]{0,30}$/', 'export' => true, 'mcp' => true],
        'company_email' => ['tab' => 'company', 'type' => 'email', 'export' => true, 'mcp' => true],
        'company_hours' => ['tab' => 'company', 'type' => 'hodiny', 'export' => true, 'mcp' => true],
        'company_map' => ['tab' => 'company', 'type' => 'url', 'export' => true, 'mcp' => true],
        'company_gps' => ['tab' => 'company', 'type' => 'vzor:/^(-?\d{1,2}(\.\d+)?,\s*-?\d{1,3}(\.\d+)?)?$/', 'export' => true, 'mcp' => true],
        'email_signature_template' => ['tab' => 'company', 'type' => 'radky', 'export' => true], // 3.37: the fallback e-mail signature (Builder\UserSignature)
        'indexing' => ['tab' => 'seo', 'type' => 'ano', 'mcp' => true],
        'schema_org' => ['tab' => 'seo', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'share_image' => ['tab' => 'seo', 'type' => 'text', 'export' => true],
        'share_image_auto' => ['tab' => 'seo', 'type' => 'ano', 'export' => true],
        'verification_google' => ['tab' => 'seo', 'type' => 'vzor:/^[A-Za-z0-9_-]{0,100}$/', 'mcp' => true],
        'verification_bing' => ['tab' => 'seo', 'type' => 'vzor:/^[A-Za-z0-9]{0,64}$/', 'mcp' => true],
        'robots_extra' => ['tab' => 'seo', 'type' => 'radky', 'export' => true, 'mcp' => true],
        'ai_crawlers' => ['tab' => 'seo', 'type' => 'vyber:povolit|zakazat', 'mcp' => true],
        'url_slash' => ['tab' => 'seo', 'type' => 'vyber:bez|s|html', 'export' => true, 'mcp' => true],
        'llms_txt' => ['tab' => 'seo', 'type' => 'ano', 'export' => true, 'mcp' => true],
        'markdown_news' => ['tab' => 'seo', 'type' => 'ano', 'mcp' => true],
        'indexnow' => ['tab' => 'seo', 'type' => 'ano', 'mcp' => true],
        'security_contact' => ['tab' => 'seo', 'type' => 'vzor:#^([^\s@<>]+@[^\s@<>]+\.[a-z]{2,}|https://[^\s<>]+)?$#i', 'mcp' => true],
        'ga4_id' => ['tab' => 'analytics', 'type' => 'vzor:/^(G-[A-Z0-9]{4,20})?$/', 'mcp' => true],
        'gtm_id' => ['tab' => 'analytics', 'type' => 'vzor:/^(GTM-[A-Z0-9]{4,12})?$/'],
        'matomo_url' => ['tab' => 'analytics', 'type' => 'url'],
        'matomo_id' => ['tab' => 'analytics', 'type' => 'cislo:0:99999'],
        'plausible_domain' => ['tab' => 'analytics', 'type' => 'vzor:/^([a-z0-9.-]{3,100})?$/', 'mcp' => true],
        'head_code' => ['tab' => 'analytics', 'type' => 'kod'], // 'stats' is no longer here (3.2): the Statistics feature is the only switch
        'cookies_mode' => ['tab' => 'cookies', 'type' => 'vyber:zadna|vestavena|externi', 'mcp' => true],
        'cookies_external_code' => ['tab' => 'cookies', 'type' => 'kod'],
        'cookies_text' => ['tab' => 'cookies', 'type' => 'radky', 'export' => true, 'mcp' => true, 'per_language' => true],
        'cookies_policy_url' => ['tab' => 'cookies', 'type' => 'vzor:#^((/(?![/\\\\])|https://)[^\s"<>\\\\]{0,250})?$#i', 'export' => true, 'mcp' => true, 'per_language' => true],
        'marketing_code' => ['tab' => 'cookies', 'type' => 'kod'],
        'cookies_log' => ['tab' => 'cookies', 'type' => 'ano', 'mcp' => true],
        'lead_attribution' => ['tab' => 'cookies', 'type' => 'ano', 'mcp' => true],
        'cookies_log_months' => ['tab' => 'cookies', 'type' => 'cislo:0:120', 'mcp' => true],
        'accessibility_toolbar' => ['tab' => 'cookies', 'type' => 'ano'],
        'captcha_provider' => ['tab' => 'cookies', 'type' => 'vyber:|hcaptcha|recaptcha|turnstile', 'mcp' => true],
        'captcha_site_key' => ['tab' => 'cookies', 'type' => 'vzor:/^[A-Za-z0-9_.-]{0,100}$/', 'mcp' => true],
        'captcha_secret' => ['tab' => 'cookies', 'type' => 'tajne', 'secret' => true],
        'captcha_fail_open' => ['tab' => 'cookies', 'type' => 'ano', 'mcp' => true],
        // 3.48 B (U40): every retention period in one place (Core\Retention::PERIODS); a shorter one is confirmed on its own
        // screen (actionRetention). The sections' own forms keep saving them under their old field names until 3.50.
        'enquiries_months' => ['tab' => 'cookies', 'type' => 'cislo:0:120'],
        'job_applications_months' => ['tab' => 'cookies', 'type' => 'cislo:0:120'],
        'contacts_months' => ['tab' => 'cookies', 'type' => 'cislo:0:120'],
        'quotes_months' => ['tab' => 'cookies', 'type' => 'cislo:0:120'],
        'applications_months' => ['tab' => 'cookies', 'type' => 'cislo:0:120'],
        'enquiries_expiry' => ['tab' => 'cookies', 'type' => 'vyber:delete|anonymise'],
        'applications_pool_months' => ['tab' => 'cookies', 'type' => 'cislo:1:60'],
        'whistleblowing_retention_months' => ['tab' => 'cookies', 'type' => 'cislo:1:120'],
        'mail_mode' => ['tab' => 'mail', 'type' => 'vyber:mail|smtp'],
        'mail_from' => ['tab' => 'mail', 'type' => 'email'],
        'mail_reply_to' => ['tab' => 'mail', 'type' => 'email'],
        'smtp_host' => ['tab' => 'mail', 'type' => 'vzor:/^[A-Za-z0-9.-]{0,120}$/'],
        'smtp_port' => ['tab' => 'mail', 'type' => 'cislo:1:65535'],
        'smtp_encryption' => ['tab' => 'mail', 'type' => 'vyber:tls|ssl|zadne'],
        'smtp_user' => ['tab' => 'mail', 'type' => 'text'],
        'smtp_password' => ['tab' => 'mail', 'type' => 'tajne', 'secret' => true],
        'newsletter_hourly_limit' => ['tab' => 'mail', 'type' => 'cislo:10:100000'],
        // 3.51: the three texts of the e-mails to visitors – empty = the default wording of the language (Settings::wording)
        'mail_identity' => ['tab' => 'mail', 'type' => 'vzor:/\A(?:(?=.*\{\{company\}\})(?=.*\{\{address\}\}).{1,300})?\z/su', 'export' => true, 'per_language' => true],
        'newsletter_reason' => ['tab' => 'mail', 'type' => 'vzor:/\A.{0,300}\z/su', 'export' => true, 'per_language' => true],
        'mail_refuse_text' => ['tab' => 'mail', 'type' => 'vzor:/\A(?:(?=.*\{\{link\}\}).{1,300})?\z/su', 'export' => true, 'per_language' => true],
        'smtp_provider' => ['tab' => 'mail', 'type' => 'vyber:other|brevo|mailgun|mailgun_eu|ses|postmark|sendgrid|mailersend|smtp2go|mailjet|mandrill'], // = MailServices::CHOICES (unit 4542); 3.9: the mail service; MailServices::settle() fills its server after the save
        // the monthly report (2.9) and its archive (3.16, Core\ReportArchive): the e-mail switch and the recipients moved here from Mail
        'report_monthly' => ['tab' => 'reports', 'type' => 'ano'],
        'report_recipients' => ['tab' => 'reports', 'type' => 'emaily'],
        // Claude's instructions and guardrails (3.2: own screen, Modules\ClaudeSettings – the keys stay)
        'claude_instructions' => ['tab' => 'claude', 'type' => 'radky', 'mcp' => true],
        'claude_change_limit' => ['tab' => 'claude', 'type' => 'cislo:0:10000'],
        'claude_destructive' => ['tab' => 'claude', 'type' => 'ano'],
        'claude_apps_only' => ['tab' => 'claude', 'type' => 'ano'],
        'claude_protected_pages' => ['tab' => 'claude', 'type' => 'vzor:/^[0-9 ,;]{0,500}$/'],
        'ai_provider' => ['tab' => 'extensions', 'type' => 'vyber:anthropic|openai|google|mistral'], // = Assistant::PROVIDER_KEYS (unit 4542)
        'ai_key' => ['tab' => 'extensions', 'type' => 'tajne', 'secret' => true],
        'ai_model' => ['tab' => 'extensions', 'type' => 'vzor:#^[A-Za-z0-9._:/-]{0,80}$#'],
        'newsletter_service' => ['tab' => 'extensions', 'type' => 'vyber:|brevo|mailerlite|mailchimp|ecomail|smartemailing|webhook'],
        'newsletter_key' => ['tab' => 'extensions', 'type' => 'tajne', 'secret' => true],
        'newsletter_list' => ['tab' => 'extensions', 'type' => 'vzor:#^[A-Za-z0-9_-]{0,64}$#'],
        'newsletter_webhook' => ['tab' => 'extensions', 'type' => 'url'],
        'webhook_enquiries' => ['tab' => 'webhooks', 'type' => 'url'],
        'webhook_url' => ['tab' => 'webhooks', 'type' => 'url'],
        'remote_backup' => ['tab' => 'backups', 'type' => 'vyber:vypnuto|ftp|s3'],
        'backup_host' => ['tab' => 'backups', 'type' => 'vzor:#^[A-Za-z0-9.:/-]{0,150}$#'],
        'backup_user' => ['tab' => 'backups', 'type' => 'text'],
        'backup_password' => ['tab' => 'backups', 'type' => 'tajne', 'secret' => true],
        'backup_folder' => ['tab' => 'backups', 'type' => 'vzor:#^[A-Za-z0-9._/-]{0,150}$#'],
        'backup_region' => ['tab' => 'backups', 'type' => 'vzor:/^[a-z0-9-]{0,40}$/'],
        'auto_backups' => ['tab' => 'backups', 'type' => 'ano'],
        'backup_media' => ['tab' => 'backups', 'type' => 'ano'],
        'backup_remote_days' => ['tab' => 'backups', 'type' => 'cislo:0:3650'],
        'auto_updates' => ['tab' => 'backups', 'type' => 'ano'],
        'update_channel' => ['tab' => 'backups', 'type' => 'vyber:latest|stable'],
        'update_url' => ['tab' => 'backups', 'type' => 'url'],
        'firewall_enabled' => ['tab' => 'firewall', 'type' => 'ano'],
        'firewall_proxy' => ['tab' => 'firewall', 'type' => 'vyber:|cloudflare'],
        'firewall_ips' => ['tab' => 'firewall', 'type' => 'radky'],
        'firewall_countries' => ['tab' => 'firewall', 'type' => 'vzor:/^[A-Za-z,;\s]{0,400}$/'],
        'firewall_rate' => ['tab' => 'firewall', 'type' => 'cislo:0:10000'],
        'firewall_probes' => ['tab' => 'firewall', 'type' => 'ano'],
        'health_token' => ['tab' => 'health', 'type' => 'vzor:/^[A-Za-z0-9]{0,64}$/'],
        'alerts_enabled' => ['tab' => 'health', 'type' => 'ano'],
        'alerts_email' => ['tab' => 'health', 'type' => 'email'],
        // keys without a form field
        'keywords' => ['export' => true],
        'logo' => ['export' => true],
        'favicon' => ['export' => true],
        'look_draft' => ['lazy' => true],
        'design_system' => ['export' => true],
        'brand_accent' => ['export' => true],
        'brand_heading_font' => ['export' => true],
        'brand_text_font' => ['export' => true],
        'screen_collections' => ['export' => true],
        'webhook_secret' => ['secret' => true],
        'stats' => ['mcp' => true],
        'news_slug_previous' => ['export' => true],
        'booking_lead_hours' => ['mcp' => true],
        'booking_horizon_days' => ['mcp' => true],
        'booking_cancel_hours' => ['mcp' => true],
        'booking_reminder_hours' => ['mcp' => true],
        'booking_hold_hours' => ['mcp' => true],
        'booking_pending_mail' => ['mcp' => true],
        'booking_declined_mail' => ['mcp' => true],
        'booking_pending_thanks' => ['mcp' => true],
        'site_key_secret' => ['secret' => true],
        'domain_watch' => ['lazy' => true],
        'extensions' => ['export' => true],
        'application_forms_watch' => ['lazy' => true], // 3.50.1: read by the hourly job only
        'list_filters_watch' => ['lazy' => true], // 3.56: read by System status and monitoring only
    ];

    /** @var array<string, list<string>> keysWith() per flag, worked out once per request */
    private static array $withFlag = [];

    /**
     * The keys whose declaration has the flag (secret, export, mcp, per_language, lazy), in the order of DECLARATIONS.
     *
     * @return list<string>
     */
    public static function keysWith(string $flag): array
    {
        return self::$withFlag[$flag] ??= array_keys(array_filter(self::DECLARATIONS, static fn (array $row): bool => ($row[$flag] ?? false) === true));
    }

    /** @var array<string, array<string, string>>|null */
    private static ?array $fields = null;

    /**
     * The fields of the settings forms: tab => [key => type], tabs in the order of FORM_TABS (a tab with nothing to save is
     * empty) and keys in the order of DECLARATIONS. The language variants and the screen collections are added by the form
     * (Admin\Modules\Settings::fields).
     *
     * @return array<string, array<string, string>>
     */
    public static function fields(): array
    {
        if (self::$fields === null) {
            self::$fields = array_fill_keys(self::FORM_TABS, []);
            foreach (self::DECLARATIONS as $key => $row) {
                if (isset($row['tab'], $row['type'])) {
                    self::$fields[$row['tab']][$key] = $row['type'];
                }
            }
        }

        return self::$fields;
    }

    /** Is the flag true in the declaration of the key. */
    private static function has(string $key, string $flag): bool
    {
        return (self::DECLARATIONS[$key][$flag] ?? false) === true;
    }

    /**
     * May Claude change the setting with update_settings (the rule MCP_SETTINGS of Mcp\Tools held until 3.49)? Code that runs
     * on the site (head_code, marketing_code, cookies_external_code) never: a prompt-injected Claude must not put script on
     * every page (2.5.1); nor gtm_id, matomo_url and matomo_id – a GTM container or a Matomo host loads whatever its owner
     * chooses (3.3.2). Besides the keys with the flag mcp, two shapes that are no keys:
     *   - a language variant (site_name_de, cookies_text_en-gb) of a per-language setting Claude may change;
     *   - any company_ key: one that is not declared then gets "invalid value", not "not allowed" (as in 3.49).
     */
    public static function claudeMaySet(string $key): bool
    {
        if ((self::DECLARATIONS[$key]['mcp'] ?? false) === true || preg_match('/^company_[a-z_]+$/D', $key) === 1) {
            return true;
        }
        foreach (self::keysWith('per_language') as $base) {
            if ((self::DECLARATIONS[$base]['mcp'] ?? false) === true && preg_match('/^' . preg_quote($base, '/') . '_' . Language::TAG . '$/D', $key) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the code knows about one setting, from the lists that hold it (3.42, audit Q9): the default, whether it is a
     * secret (Core\Vault), goes into the site export (Core\SiteExport), has a value per language, is loaded lazily, and
     * its older names (Core\OldSettingsKeys) – from DECLARATIONS since 3.50. The form type is fields() and Claude's access
     * claudeMaySet(); `php tools/settings.php <key>` prints all of it. Null for an unknown key.
     *
     * @return array{default: string, secret: bool, export: bool, per_language: bool, lazy: bool, old_names: list<string>}|null
     */
    public static function declaration(string $key): ?array
    {
        if (!array_key_exists($key, self::DEFAULTS)) {
            return null;
        }

        return [
            'default' => self::DEFAULTS[$key],
            'secret' => self::has($key, 'secret'),
            'export' => self::has($key, 'export'),
            'per_language' => self::has($key, 'per_language'),
            'lazy' => self::has($key, 'lazy'),
            'old_names' => array_keys(array_filter(OldSettingsKeys::KEYS, fn (string $new): bool => $new === $key)),
        ];
    }

    /** @var array<string, string>|null */
    private ?array $values = null;

    /** @var array<string, true> lazy settings already looked up in this request (also those with no row) */
    private array $lazyRead = [];

    /** @var array<string, string> secret settings opened in this request (3.39, N106) */
    private array $opened = [];

    public function __construct(private readonly Db $db)
    {
    }

    /** The database the settings come from (the mail queue needs it). */
    public function db(): Db
    {
        return $this->db;
    }

    /** 3.46: forgets what this request read – after a restore replaced the settings table, the next read is fresh. */
    public function reload(): void
    {
        $this->values = null;
        $this->lazyRead = [];
        $this->opened = [];
    }

    /** Default values that are text for visitors – they are translated into the site language until the administrator changes them. */
    private const array TRANSLATED_DEFAULTS = ['maintenance_text', 'cookies_text', ...self::WORDINGS];

    /**
     * 3.51: the texts of the e-mails to visitors that the site may reword per language (Settings → Mail) – default wording,
     * not legal advice. Read them with wording(), never get(): an empty field means the default of the reader's language.
     */
    public const array WORDINGS = ['mail_identity', 'newsletter_reason', 'mail_refuse_text'];

    /**
     * 3.51: a wording in one language ('' or the default language's code = the default language): its own stored value when
     * it is not empty; for the default language the stored base value when it is not empty; otherwise the translated default
     * of THAT language – an English version never shows the Czech base wording, and an emptied field gives the default back.
     */
    public function wording(string $key, string $language): string
    {
        $this->load($key);
        $default = Language::defaults($this);
        $language = $language === $default ? '' : $language;
        $own = $this->values[$language !== '' ? $key . '_' . $language : $key] ?? '';
        if ($own !== '') {
            return $own;
        }

        return Language::runWith($language !== '' ? $language : $default, fn (): string => t(self::DEFAULTS[$key] ?? ''));
    }

    /** 3.51: the stored value of a wording ('' when it was never written or was emptied) – what the form shows. */
    public function storedWording(string $key): string
    {
        $this->load($key);

        return $this->values[$key] ?? '';
    }

    public function get(string $key): string
    {
        $this->load($key);
        // a language version (/en/, /de/…) may have its own site name and description; empty = as in the default language
        if (self::has($key, 'per_language') && ($language = Language::siteColumn()) !== '' && ($this->values[$key . '_' . $language] ?? '') !== '') {
            return $this->values[$key . '_' . $language];
        }

        if (isset($this->values[$key])) {
            // 3.39 (N106): a secret is stored sealed with the key in config.php (Core\Vault) – opened once per request
            return self::has($key, 'secret') && Vault::isSealed($this->values[$key])
                ? ($this->opened[$key] ??= Vault::openSecret($this, 'settings', $this->values[$key])) : $this->values[$key];
        }

        // default texts the visitor sees, in the site language (an English site must not show the Czech maintenance notice or cookie bar)
        return in_array($key, self::TRANSLATED_DEFAULTS, true) ? t(self::DEFAULTS[$key]) : (self::DEFAULTS[$key] ?? '');
    }

    /** All settings but the lazy ones on the first read; a lazy one when it is first asked for (one row, then kept). */
    private function load(string $key): void
    {
        if ($this->values === null) {
            $this->values = $this->db->pairs(
                'SELECT promenna, hodnota FROM {nastaveni} WHERE promenna NOT IN (' . implode(', ', array_fill(0, count(self::keysWith('lazy')), '?')) . ')',
                self::keysWith('lazy'),
            );
        }
        if (self::has($key, 'lazy') && !isset($this->lazyRead[$key])) {
            $value = $this->db->value('SELECT hodnota FROM {nastaveni} WHERE promenna = ?', [$key]);
            if ($value !== null) {
                $this->values[$key] = (string) $value;
            }
            $this->lazyRead[$key] = true;
        }
    }

    /** The heading of the news list (3.18.2): the setting news_title in the default language, otherwise News in the site language. */
    public function newsTitle(): string
    {
        $title = trim($this->get('news_title'));

        return $title !== '' && Language::siteColumn() === '' ? $title : t('Novinky');
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return $this->get($key) === '1';
    }

    /**
     * Is a secret setting stored sealed but unreadable here (3.39 review M1): this config.php lacks its key (state missing)
     * or the value is damaged. Such a value must never be replaced by a new one made by the site itself – putting the
     * vault_key line back would no longer bring it back.
     */
    public function secretUnreadable(string $key): bool
    {
        if (!self::has($key, 'secret')) {
            return false; // and the settings are not loaded for it: set() of any other key must not fill the cache early
        }
        $this->load($key);

        return Vault::isSealed((string) ($this->values[$key] ?? '')) && $this->get($key) === '';
    }

    /**
     * $force: a person replaces a secret on purpose (the secret fields in Settings, a new webhook secret). Without it a
     * secret that is stored sealed but unreadable is never overwritten (3.39 review M1) – it throws instead.
     */
    public function set(string $key, string $value, bool $force = false): void
    {
        if (!$force && $this->secretUnreadable($key)) {
            throw new \RuntimeException('The stored value of ' . $key . ' is sealed with an encryption key this config.php does not have; it is not overwritten.');
        }
        unset($this->opened[$key]);
        if (self::has($key, 'secret')) {
            $value = Vault::sealSecret($this, 'settings', $value); // 3.39 (N106): sealed when the key is in config.php
        }
        if ($key === 'news_slug' && ($old = $this->get('news_slug')) !== $value) {
            // the old news URLs keep redirecting to the new ones (Core\Routes::internalPath)
            $this->set('news_slug_previous', Routes::rememberSlug($this->get('news_slug_previous'), $old, $value));
        }
        $this->db->run(
            'INSERT INTO {nastaveni} (promenna, hodnota) VALUES (?, ?) ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)',
            [$key, $value],
        );
        if ($this->values !== null) {
            $this->values[$key] = $value;
            $this->lazyRead[$key] = true;
        }
        if ($key === 'news_slug' || $key === 'news_slug_previous') {
            Routes::setNewsSlug(null); // read again (and checked) on the next use
        }
        if ($key === 'slugs_per_language') {
            Slug::setPerLanguage(null);
        }
    }
}
