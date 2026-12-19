<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Backup;
use Kaleta\Core\Extensions;
use Kaleta\Core\Health;
use Kaleta\Core\Response;
use Kaleta\Core\Updater;

/**
 * The settings form shared by Settings and the screens built on it (3.61, ADMIN-3): Features, Business details, Claude
 * settings and System status. Each screen shows one fixed tab (tab()) of the templates in admin/settings/ and saves it;
 * a test e-mail and the domain check are offered on every one. Everything else stays where it belongs – the backups,
 * updates, console and the other tools on Settings, the opening hours on Business details (Admin\HoursActions) and the
 * server fixes on System status (Admin\SystemStatusActions) – so a screen never answers an action it does not show.
 */
abstract class SettingsForm extends Module
{
    public const string GROUP = 'Administration';
    public const string ICON = 'nastaveni';
    public const bool ADMIN_ONLY = true;

    /** The tab of the form this screen shows and saves. */
    abstract protected function tab(string $tab): string;

    /**
     * Fields of a tab. The Languages tab also has the site name and description for each additional language version
     * (nazev_webu_en, popis_webu_de…) - an empty value means "the same as in the default language".
     *
     * @return array<string, string>
     */
    protected function fields(string $tab): array
    {
        $field = \Kaleta\Core\Settings::fields()[$tab]; // the keys and types of each tab are declared in Core\Settings::DECLARATIONS (3.50)
        if ($tab === 'languages') {
            foreach (\Kaleta\Core\Language::additional($this->app->settings()) as $language) {
                $field += ['nazev_webu_' . $language => 'text', 'popis_webu_' . $language => 'radky'];
            }
        }
        if ($tab === 'general') {
            $field['screen_collections'] = 'seznam:' . implode('|', array_keys($this->screenCollections())); // the screen shows only collections that exist
        }
        if ($tab === 'cookies' || $tab === 'mail') {
            // 3.9 (UXM-11): the cookie bar text and the policy link for each further language version; 3.51: the three texts of
            // the e-mails to visitors on the Mail tab. Empty = as in the default language (the cookie bar) or the default
            // wording of that language (Settings::wording)
            $perLanguage = array_values(array_intersect(array_keys($field), \Kaleta\Core\Settings::keysWith('per_language')));
            foreach (\Kaleta\Core\Language::additional($this->app->settings()) as $language) {
                foreach ($perLanguage as $key) {
                    $field[$key . '_' . $language] = $field[$key];
                }
            }
        }

        return $field;
    }

    /** @return array<string, string> address => name of every collection, for the screen mode checkboxes */
    private function screenCollections(): array
    {
        return array_map('strval', $this->db->pairs('SELECT seo_link, nazev FROM {kolekce} ORDER BY ' . $this->db->sortText('nazev')));
    }

    /** Invalid values: a message with the field names as the user sees them, and the entered values back into the highlighted fields. */
    private function rejectInvalid(string $tab, array $errors, array $given, string $reason = ''): Response
    {
        $template = (string) @file_get_contents(KALETA_SYSTEM . '/views/admin/settings/' . $tab . '.php');
        // the label of a $field() row, or (3.35 re-review N1) of a row written by hand – <label for="key"> or the row id="key" with its caption
        $names = array_map(fn (string $key): string => preg_match('/\$(?:pole|field)\(\s*\'' . preg_quote($key, '/') . '\',\s*\'([^\']+)\'/', $template, $m)
            || preg_match('/(?:<label for="' . preg_quote($key, '/') . '">|id="' . preg_quote($key, '/') . '">\s*<span class="popisek">)<\?= e\(t\(\'([^\']+)\'\)\) \?>/', $template, $m)
            ? '„' . t($m[1]) . '“' : $key, $errors);
        $this->app->session->set('konfigurace_chybne', ['tab' => $tab, 'pole' => $errors, 'hodnoty' => $given]);
        \Kaleta\Core\ChangeLog::changedAnyway(); // the other settings are saved: the save is logged (3.23.1)

        return $this->back(t('These fields have an invalid format and were not saved: %s. Please correct them (they are highlighted); the other settings are saved.', implode(', ', $names))
            . ($reason !== '' ? ' ' . t($reason) : ''), '', static::IDENT === 'settings' ? ['tab' => $tab] : [], 'chyba');
    }

    /** Settings and the screens built on it (Features, Business details, Claude settings, System status) share the templates in admin/settings/. */
    protected function view(string $template, string $heading, array $data = [], string $record = ''): Response
    {
        $data += ['app' => $this->app, 'module' => $this, 'csrf' => $this->app->session->csrfField()];

        return $this->kernel->page(static::IDENT === 'settings' ? $heading : static::NAME, $this->hubTabs() . $this->app->view->render('admin/settings/' . $template, $data), record: $record);
    }

    protected function actionList(): Response
    {
        $tab = $this->tab($this->request->get('tab'));
        $settings = $this->app->settings();
        $values = [];
        foreach ($this->fields($tab) as $key => $type) {
            // 3.51: a wording shows what is stored – empty means the default wording, shown as the field's placeholder
            $values[$key] = in_array($key, \Kaleta\Core\Settings::WORDINGS, true) ? $settings->storedWording($key) : $settings->get($key);
            if (str_starts_with($type, 'tajne') && $values[$key] !== '') {
                $values[$key] = '…' . substr($values[$key], -4); // only the end of the key goes to the page, for checking
            }
        }

        // 3.20 (C22): the privacy policy page the installer made (or one named like it) – the cookie bar link is prefilled
        // with it while the setting is empty, and the hint leads to the page instead of saying "create it"
        $privacyPage = $tab === 'cookies' ? \Kaleta\Core\SettingsRules::privacyPolicyPage($this->db, $this->app->settings()) : null;
        if ($privacyPage !== null && ($values['cookies_policy_url'] ?? '') === '') {
            $values['cookies_policy_url'] = $this->request->basePath() . '/' . $privacyPage['seo_link'];
        }

        $invalid = $this->app->session->get('konfigurace_chybne');
        $this->app->session->set('konfigurace_chybne', null);
        $invalid = is_array($invalid) && ($invalid['tab'] ?? '') === $tab ? $invalid : ['pole' => [], 'hodnoty' => []];

        if ($tab === 'health') {
            \Kaleta\Builder\ListFilters::refresh($this->app, 0); // 3.56 (D3): System status shows the list filters as they are now
        }

        return $this->view('list', 'Settings', [
            'tab' => $tab,
            'invalidFields' => $invalid['pole'],
            'values' => $invalid['hodnoty'] + $values,
            'privacyPage' => $privacyPage,
            'checks' => $tab === 'health' ? Health::checks($this->app) : [],
            'remoteStatus' => $settings->get('remote_backup_status'),
            'mediaStatus' => $settings->get('remote_media_status'),
            'tasksToken' => $settings->get('tasks_token'),
            'errorLog' => $tab === 'health' ? self::readFileTail(\Kaleta\Core\ErrorLog::file(), 40) : [],
            'domainWatch' => in_array($tab, ['health', 'mail'], true) ? \Kaleta\Core\DomainWatch::cached($settings) : null, // Mail (3.9): the SPF and DKIM of the chosen service
            'mail' => $tab === 'mail' ? $this->db->all("SELECT komu, predmet, vytvoreno, odeslano, pokusu, dalsi_pokus, chyba FROM {posta}
                ORDER BY (odeslano IS NOT NULL AND chyba <> '' AND vytvoreno > ?) DESC, idp DESC LIMIT 30", [\Kaleta\Core\Clock::at('-7 days')]) : [], // 4.1.2: first those System status warns about (Mail::partlyRefused)
            'webhookSecret' => $tab === 'webhooks' ? \Kaleta\Core\Webhook::secret($settings) : '',
            'deliveries' => $tab === 'webhooks' ? $this->db->all('SELECT id, event, url, attempts, status, error, created, next_attempt, delivered, body IS NOT NULL AS resendable FROM {webhook_deliveries} ORDER BY id DESC LIMIT 30') : [],
            'enabledExtensions' => Extensions::enabled($settings),
            'pages' => $tab === 'general' ? $this->db->pairs("SELECT ids, titulek FROM {stranky} WHERE zobrazit = 1 AND jazyk = '' ORDER BY poradi, " . $this->db->sortText('titulek')) : [],
            'screenCollections' => $tab === 'general' ? $this->screenCollections() : [],
            'screenUrl' => $tab === 'general' ? \Kaleta\Front\Screen::url($this->app) : '',
            'backups' => $tab === 'backups' ? Backup::listAll() : [],
            'vaultState' => $tab === 'backups' ? \Kaleta\Core\Vault::state($settings) : '', // 3.15 (N42): where the encryption key is
            'recoveryState' => $tab === 'backups' ? \Kaleta\Core\RecoveryKey::state($settings) : '', // 3.28 (D-W12): the recovery key of the off-site copies – never the key
            'update' => $tab === 'backups' ? (new Updater($settings))->state() : null,
            'major' => in_array($tab, ['backups', 'health'], true) ? Updater::nextMajor($settings) : null, // 3.15: Kaleta 4.0 on its own update source
            'siteUrl' => $this->app->request->origin() . $this->app->url(''),
            'proof' => in_array($tab, ['general', 'security'], true) ? $this->proofState() : null, // 3.35 review M3
            'shareImages' => \Kaleta\Front\ShareImage::available(), // the SEO tab says when the server cannot draw them (2.12)
            'firewall' => $tab === 'firewall' ? [
                'blocks' => $this->db->all('SELECT ip, until, reason FROM {firewall_blocks} WHERE until > ? ORDER BY until DESC LIMIT 100', [\Kaleta\Core\Clock::now()]),
                'log' => $this->db->all('SELECT created_at, ip, reason, path FROM {firewall_log} ORDER BY id DESC LIMIT 50'),
                'ip' => \Kaleta\Core\Firewall::visitorIp($this->request->serverValues(), $settings->get('firewall_proxy')),
                'country' => \Kaleta\Core\Firewall::country($this->request->serverValues(), $settings->get('firewall_proxy')),
                'invalid' => \Kaleta\Core\Firewall::parseList($settings->get('firewall_ips'))[1],
            ] : [],
            // 3.16: the archived monthly reports, and the month the archive starts with (nothing exists before 3.16)
            'reports' => $tab === 'reports' ? ['months' => \Kaleta\Core\ReportArchive::months($this->db), 'first' => \Kaleta\Core\ReportArchive::firstMonth($this->db),
                'previous' => \Kaleta\Core\MonthlyReport::previousMonth(new \DateTimeImmutable())->format('Y-m')] : [],
            'hoursExceptions' => $tab === 'company' ? \Kaleta\Core\Hours::exceptions($this->db) : [],
            'hoursProposed' => $tab === 'company' ? \Kaleta\Core\Hours::proposed($this->db) : [], // by a drafts-only Claude connection (3.2)
            'fleet' => $tab === 'console' ? [
                'paired' => \Kaleta\Fleet\Link::isPaired($settings), 'url' => $settings->get('fleet_console_url'), 'name' => $settings->get('fleet_console_name'),
                'fingerprint' => \Kaleta\Fleet\Keys::fingerprint($settings->get('fleet_console_key')), 'own' => \Kaleta\Fleet\Keys::fingerprint(\Kaleta\Fleet\Keys::publicKey($settings)),
                'updates' => $settings->bool('fleet_updates'), 'allowed' => $settings->get('fleet_update_allowed'),
                'sent' => $settings->int('fleet_last_sent'), 'error' => $settings->get('fleet_last_error'),
                // the shared design kit (2.16, Fleet\Kit): opt-in, the version that arrived as drafts, and whether those drafts still wait
                'kit' => $settings->bool('fleet_kit'), 'kitVersion' => $settings->int('fleet_kit_version'), 'kitApplied' => $settings->int('fleet_kit_applied_at'),
                'kitError' => $settings->get('fleet_kit_error'), 'kitWaiting' => \Kaleta\Fleet\Kit::waiting($this->db, $settings),
                'titles' => $settings->bool('fleet_request_titles'), // 3.16: request titles in the heartbeat
            ] : [],
            'retentionRows' => $tab === 'cookies' ? \Kaleta\Core\Retention::rows($settings) : [], // 3.48 B (U40)
            // 3.48 review: applications moved from Enquiries that wait for an administrator's confirmation – the warning and its checkbox
            'applicationsWaiting' => $tab === 'cookies' && Extensions::isEnabled($settings, 'applications') && \Kaleta\Core\ApplicationRetention::unconfirmed($this->app)['count'] > 0
                ? ['count' => \Kaleta\Core\ApplicationRetention::unconfirmed($this->app)['count'], 'awaiting' => \Kaleta\Core\ApplicationRetention::awaitingConfirmation($this->app)] : null,
            'sectionLinks' => $tab === 'sections' ? \Kaleta\Admin\SectionSettings::links(array_keys($this->kernel->modules())) : [], // 3.48 B (U70)
            'consents' => $tab === 'cookies' ? $this->db->all("SELECT kategorie, COUNT(*) AS pocet FROM {souhlasy} WHERE cas > ? GROUP BY kategorie ORDER BY pocet DESC", [\Kaleta\Core\Clock::at('-30 days')]) : [],
            'cookieTable' => $tab === 'cookies' ? \Kaleta\Core\Privacy::cookieTable($this->app) : [],
            'cookieScan' => $tab === 'cookies' ? \Kaleta\Core\Privacy::lastScan($settings) : [],
            'statementPage' => $tab === 'cookies' && $settings->int('accessibility_statement_page') > 0
                ? $this->db->one('SELECT ids, titulek, seo_link, zobrazit, zmeneno FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$settings->int('accessibility_statement_page')]) : null,
        ], static::IDENT === 'settings' ? t(Modules\Settings::TABS[$tab] ?? '') : '');
    }

    protected function actionSave(): Response
    {
        $tab = $this->tab($this->request->post('tab'));
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $settings = $this->app->settings();
        $errors = [];
        $given = [];
        $reason = ''; // why the news URL was refused (Core\Routes::slugError)
        $zoneBefore = $settings->get('time_zone');
        $languageBefore = \Kaleta\Core\Language::defaults($settings);
        $instructionsBefore = $settings->get('claude_instructions'); // 3.15 (N44): a change goes to the change log and the dashboard
        $newZone = ''; // 3.12: a new time zone is confirmed on its own screen (actionTimeZone)
        $retention = []; // 3.48 B: the retention periods posted – compared with the stored ones after the loop (Core\Retention)
        $fields = $this->fields($tab);
        // 3.35 review M3: the changes that decide how people sign in need a confirmation and a fresh proof first; without
        // them those fields are not saved (the others are) and the reason says what is missing
        [$refused, $refusedReason] = $this->signInChangeRefusal($fields);
        $urlBefore = $settings->get('site_url');
        foreach ($fields as $key => $type) {
            if (in_array($key, $refused, true)) {
                $errors[] = $key;
                $given[$key] = mb_substr($this->request->post($key), 0, 2000);
                $reason = $refusedReason;
                continue;
            }
            if (\Kaleta\Core\Demo::active() && \Kaleta\Core\Demo::blocksSetting($key, $type)) {
                continue; // the public demo keeps code fields, secret keys and the site e-mail as they are
            }
            // a field the form did not show (e.g. the instructions for Claude while the extension is off) keeps its value;
            // a missing checkbox or list still means "off" / "none"
            if ($type !== 'ano' && !str_starts_with($type, 'seznam:') && !array_key_exists($key, $_POST)) {
                continue;
            }
            // "kod" is not trimmed or modified in any other way - it is HTML/JS inserted by the administrator
            $value = $type === 'kod' ? (string) ($_POST[$key] ?? '') : $this->request->post($key);
            if ($key === 'site_url') {
                $value = \Kaleta\Core\SignInPolicy::normaliseSiteUrl($value); // 3.35 review L6: no default port, no trailing dot or slash
            }
            if ($key === 'claude_protected_pages' && is_array($_POST[$key] ?? null)) {
                // the page picker of Claude settings (3.12) sends the ticked pages; the setting keeps its "12, 15" form
                $value = implode(', ', array_unique(array_filter(array_map('intval', $this->request->postList($key)))));
            }
            if (str_starts_with($type, 'seznam:')) {
                $settings->set($key, implode(',', array_intersect($this->request->postList($key), explode('|', substr($type, 7)))));
                continue;
            }
            if (str_starts_with($type, 'tajne')) {
                if ($this->request->postBool($key . '_smazat')) {
                    $settings->set($key, '', true); // a person replaces it on purpose, even one this config.php cannot open (3.39 review M1)
                } elseif ($value !== '' && $type !== 'tajne' && !preg_match(substr($type, 6), $value)) {
                    $errors[] = $key; // the value is never printed in the message, only the field name
                } elseif ($value !== '') {
                    $settings->set($key, mb_substr($value, 0, 300), true);
                }
                continue;
            }
            $clean = \Kaleta\Core\SettingsRules::sanitize($type, $value, $this->request->postBool($key), \Kaleta\Core\Language::defaults($settings));
            if ($key === 'signin_passkey_only' && $clean === '1' && $settings->get($key) !== '1' && !$this->canRequirePasskeys()) {
                // 3.35: whoever requires passkeys of the site proves first that one works here for them – so the setting
                // never starts with an administrator who could not sign in with it (it applies to an account only once
                // the account has a working passkey; KALETA_PASSKEY_ONLY_OFF in config.php is the escape hatch)
                $errors[] = $key;
                $reason = t('Register a passkey for your own account in My account and sign in with it once before you require passkeys for the whole site.');
                continue;
            }
            if ($key === 'time_zone' && $clean !== null && $clean !== $zoneBefore) {
                $newZone = $clean; // saved only after the administrator chooses what happens to the dates already saved
                continue;
            }
            if ($key === 'slugs_per_language') {
                // 3.19: on for every site; a site the update could not switch runs the same checks again (migration 0106) –
                // the form never switches it off (absent or unticked = nothing changes); a site that is on but where the
                // migration recorded a failure (a key missing, N319-1) runs it again too, so the key comes back
                if ($clean === '1' && (!\Kaleta\Core\Slug::perLanguage($this->db) || \Kaleta\Core\Slug::failure($settings) !== null)
                    && ($failure = \Kaleta\Core\Slug::enableEverywhere($this->db, $settings)) !== null) {
                    $errors[] = $key;
                    $reason = \Kaleta\Core\Slug::failureText($failure, true, \Kaleta\Core\Slug::perLanguage($this->db));
                }
                continue;
            }
            if ($key === 'news_slug' && ($slugError = \Kaleta\Core\Routes::slugError($clean ?? $value, $this->db)) !== null) {
                $clean = null; // the length and the system addresses are checked here, the message says why
                $reason = $slugError;
            }
            if ($clean === null || (($period = \Kaleta\Core\Retention::keyOf($key)) !== null && !\Kaleta\Core\Retention::allowed(\Kaleta\Core\Retention::PERIODS[$period], (int) $clean))) {
                $errors[] = $key;
                $given[$key] = mb_substr($value, 0, 2000); // returned to the form for correction (secret keys not)
                continue;
            }
            if (\Kaleta\Core\Retention::confirmable($key)) {
                $retention[$key] = $clean; // saved below: at once, or – when the data would go sooner – after the confirmation
                continue;
            }
            if (\Kaleta\Core\Retention::keyOf($key) !== null) {
                // 3.48 review: a period with a screen of its own (off-site backups) is saved here, a shorter one logged
                \Kaleta\Core\Retention::saveUnconfirmed($this->app, 'settings', [$key => $clean]);
                continue;
            }
            $settings->set($key, $clean);
        }
        // 3.48 B (U40): a longer period is saved at once; one that makes data go sooner waits for its own screen (actionRetention)
        $applicationsBefore = $settings->get('applications_months');
        $retentionPending = [];
        $harsher = \Kaleta\Core\Retention::harsherSettings(\Kaleta\Core\Retention::changes($settings, $retention));
        foreach ($retention as $key => $clean) {
            if (in_array($key, $harsher, true)) {
                $retentionPending[$key] = $clean;
            } else {
                $settings->set($key, $clean);
            }
        }
        if (self::confirmsApplications($tab, $errors, $this->request->postBool('applications_retention_confirm'), $retention['applications_months'] ?? null, $applicationsBefore, isset($retentionPending['applications_months']))) {
            // the administrator acted on the period of applications, with the warning of what waits beside it: the applications
            // moved in from Enquiries follow it now (3.34 review H1, N8); any other save of the tab confirms nothing (3.48 review)
            \Kaleta\Core\ApplicationRetention::confirmRetention($this->app);
        }
        if ($retentionPending !== [] && $errors !== []) {
            foreach ($retentionPending as $key => $clean) {
                $errors[] = $key;
                $given[$key] = $clean;
            }
            $reason = t('A shorter retention is confirmed on its own screen – save again once the other fields are correct.');
            $retentionPending = [];
        }
        if (\Kaleta\Core\SignInPolicy::hostChanges($urlBefore, $settings->get('site_url')) && (int) $this->db->value('SELECT COUNT(*) FROM {uzivatele_klice}') > 0) {
            // 3.35 review M3: the passkeys of the old host no longer work – said at once, and in System status until they are replaced
            \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'site_host_change', \Kaleta\Core\Passkey::rpId($urlBefore) . ' → ' . \Kaleta\Core\Passkey::rpId($settings->get('site_url')));
            $this->app->session->flash('info', t('The site moved to another host name: the passkeys registered for the old one no longer work. Their accounts sign in with the password and the second step until they add new passkeys in My account – add yours now.'));
        }
        \Kaleta\Core\ClaudeInstructions::changed($this->app, $instructionsBefore, $settings->get('claude_instructions'));
        // 3.9: a mail service chosen without JavaScript (or switched from another one) gets its server, port and encryption;
        // a server that already is the service's stays as it is – the user name and the password are never touched
        if ($tab === 'mail' && array_key_exists('smtp_provider', $_POST) && array_intersect(['smtp_host', 'smtp_provider'], $errors) === [] && !\Kaleta\Core\Demo::active()) {
            \Kaleta\Core\MailServices::settle($settings, $this->request->post('smtp_ses_region'));
        }
        if ($tab === 'seo' && $settings->bool('indexnow') && $settings->get('indexnow_key') === '') {
            $settings->set('indexnow_key', bin2hex(random_bytes(16)));
        }
        if ($tab === 'extensions') {
            Extensions::save($settings, $this->request->postList('rozsireni'));
            // 3.48: a feature another one needs stays on with it (Extensions::REQUIRES) – said, never silently
            foreach (array_diff(Extensions::enabled($settings), $this->request->postList('rozsireni')) as $kept) {
                $by = array_keys(Extensions::REQUIRES, $kept, true);
                $this->app->session->flash('info', t('“%s” stays switched on – “%s” needs it.', t(Extensions::CATALOG[$kept][0]), implode(', ', array_map(fn (string $k): string => t(Extensions::CATALOG[$k][0]), $by))));
            }
            if (Extensions::isEnabled($settings, 'novinky')) {
                Modules\Categories::createDefault($this->db, $settings); // news enabled after installation: right away with a category, as from the installation
            }
            if (($this->request->post('ai_key') !== '' || $this->request->post('ai_provider') !== $this->request->post('ai_poskytovatel_puvodni')) && $settings->get('ai_key') !== '' && ($keyError = (new \Kaleta\Core\Assistant($settings))->verifyKey()) !== null) {
                \Kaleta\Core\ChangeLog::changedAnyway(); // saved, only the key does not work: the save is logged (3.23.1)
                return $this->back(t('The settings are saved, but the assistant key does not work: %s', t($keyError)), '', static::IDENT === 'settings' ? ['tab' => $tab] : [], 'chyba');
            }
        }
        if ($tab === 'company') {
            \Kaleta\Core\GoogleBusiness::hoursChanged($this->app); // the regular week goes to the Business Profile (2.13)
        }
        // the cron and monitoring tokens are replaced only from System status by an administrator (3.3.2, N41): Business
        // details shares this action with editors, and a new token silently breaks the hosting's cron and the monitoring
        $tokens = $tab === 'health' && $this->app->auth()->isAdmin();
        if ($tokens && $this->request->postBool('novy_token_ulohy')) {
            $settings->set('tasks_token', bin2hex(random_bytes(16)));
        }
        if ($tokens && $this->request->postBool('novy_token')) {
            $settings->set('health_token', bin2hex(random_bytes(16)));
        }
        if ($tab === 'general' && ($settings->bool('screen_mode') || $this->request->postBool('novy_token_obrazovka'))) {
            // the screen address exists as soon as the mode is on; the button replaces it (the old one stops working)
            \Kaleta\Front\Screen::ensureSecret($settings, $this->request->postBool('novy_token_obrazovka'));
        }

        if (isset($fields['site_language']) && $errors === [] && ($english = self::languagesInEnglish($settings)) !== []) {
            // 3.12 (UX310-12): a language Kaleta has no visitor texts for – said right after saving, not only in a help line
            $this->app->session->flash('info', t('Visitors of %s see the site texts (Search, Read more, the cookie bar…) in English – Kaleta has no translation of them yet. Your pages and news are in the language you write them in.',
                implode(', ', $english)));
        }
        if (($warning = \Kaleta\Core\Hours::languageChangeWarning($settings->get('company_hours'), $languageBefore, \Kaleta\Core\Language::defaults($settings))) !== '') {
            $this->app->session->flash('info', t($warning)); // 4.0.2: the day names are read in the site language
        }
        if ($errors === [] && $retentionPending !== []) {
            return $this->back(t('Settings saved. A shorter retention period makes data go sooner – confirm it below.'), 'retention', $retentionPending, 'info');
        }
        if ($errors === [] && $newZone !== '') {
            // 3.12 (data model §6): the dates are wall time – the next screen offers to convert them or to keep their clock time
            return $this->back(t('Settings saved. Now confirm the new time zone and choose what happens to the dates already saved.'), 'time_zone', ['zone' => $newZone], 'info');
        }

        return $errors === []
            ? $this->back('Settings saved.', '', static::IDENT === 'settings' ? ['tab' => $tab] : [])
            : $this->rejectInvalid($tab, $errors, $given, $reason);
    }

    /**
     * 3.35 review M3, L2: which of the posted changes that decide how people sign in may not be saved now, and why. Turning
     * "passkeys only" for the site off, or changing the two-factor rule (require_2fa), needs a fresh proof. A new site
     * address on another host (another domain, www added or taken away) while passkeys exist or the site requires them:
     * passkeys are bound to the host, so those registered for the old one stop working (their accounts sign in with the
     * password and the second step again – SignInPolicy::keysForHost) – it needs the ticked confirmation and a fresh
     * proof of the administrator (Auth::freshProof: a proof within the window or the current password; the strong proof
     * for an administrator who signs in with a passkey only). 3.35 re-review N1: a host change without the confirmation is
     * refused on top of that, never instead of it – the old single General form posts the security fields with the address.
     *
     * @param array<string, string> $fields the fields of the form being saved
     * @return array{0: list<string>, 1: string} the refused keys, the reason
     */
    private function signInChangeRefusal(array $fields): array
    {
        $settings = $this->app->settings();
        $sensitive = [];
        $unconfirmed = []; // 3.35 re-review N1: refused on top of the proof, never instead of checking the other fields
        $newUrl = \Kaleta\Core\SignInPolicy::normaliseSiteUrl($this->request->post('site_url'));
        if (isset($fields['site_url']) && array_key_exists('site_url', $_POST)
            && \Kaleta\Core\SignInPolicy::originChanges($settings->get('site_url'), $newUrl) // 3.50 N137: a scheme or port change too
            && ((int) $this->db->value('SELECT COUNT(*) FROM {uzivatele_klice}') > 0 || $settings->get('signin_passkey_only') === '1')) {
            if ($this->request->postBool('site_url_confirm')) {
                $sensitive[] = 'site_url';
            } else {
                $unconfirmed[] = 'site_url';
            }
        }
        // 3.35 review L2: turning "passkeys only" off and changing the two-factor rule weaken every account's sign-in
        if (isset($fields['signin_passkey_only']) && $settings->get('signin_passkey_only') === '1' && !$this->request->postBool('signin_passkey_only')) {
            $sensitive[] = 'signin_passkey_only';
        }
        if (isset($fields['require_2fa']) && array_key_exists('require_2fa', $_POST) && $this->request->post('require_2fa') !== $settings->get('require_2fa')) {
            $sensitive[] = 'require_2fa';
        }
        $confirmReason = $unconfirmed === [] ? '' : (\Kaleta\Core\SignInPolicy::hostChanges($settings->get('site_url'), $newUrl) ? self::HOST_CHANGE_CONFIRM : self::ORIGIN_CHANGE_CONFIRM);
        if ($sensitive === []) {
            return [$unconfirmed, $confirmReason];
        }
        $proofReason = match ($this->app->auth()->freshProof(is_string($_POST['soucasne'] ?? null) ? $_POST['soucasne'] : '', 'recent')) {
            'ok' => '',
            'passkey' => self::PROOF_PASSKEY,
            'locked' => \Kaleta\Core\Auth::CONFIRM_LOCKED,
            default => self::PROOF_PASSWORD,
        };
        if ($proofReason === '') {
            return [$unconfirmed, $confirmReason];
        }

        return [[...$unconfirmed, ...$sensitive], $confirmReason !== '' ? t($confirmReason) . ' ' . t($proofReason) : $proofReason];
    }

    /** 3.50 N137: the same host with another scheme or port – passkeys check the exact origin of the address. */
    public const string ORIGIN_CHANGE_CONFIRM = 'The new site address keeps the host name but changes the scheme or the port. Passkeys are checked against the exact address: if the site is not really served there, nobody can sign in with a passkey until the address is put back. Tick the confirmation under the address and save again.';

    /** 3.35 review M3: a new site address on another host was posted without the confirmation. */
    public const string HOST_CHANGE_CONFIRM = 'The new site address has another host name. Passkeys work only on the host they were registered on: those of the old address stop working, and their accounts sign in with the password and the second step until they add new ones. Tick the confirmation under the address and save again.';

    /** 3.35 review M3: the answers when a change of how people sign in comes without a fresh proof. */
    public const string PROOF_PASSWORD = 'Enter your current password under the field to save this change.';

    public const string PROOF_PASSKEY = 'You sign in with a passkey only: confirm with your passkey (the button under the field), then save again within 10 minutes.';

    /**
     * 3.35 review M3: the fresh proof a change of how people sign in needs, for the forms of General and Security – the
     * administrator signs in with a passkey only (the passkey confirmation instead of the password field), and whether a
     * proof within the window is there already (nothing to type).
     *
     * @return array{passkeysExist: bool, passkeyOnly: bool, fresh: bool, passkeyRequired: bool}
     */
    private function proofState(): array
    {
        $auth = $this->app->auth();
        $passkeyOnly = $auth->isPasskeyOnly();

        return ['passkeysExist' => (int) $this->db->value('SELECT COUNT(*) FROM {uzivatele_klice}') > 0, 'passkeyOnly' => $passkeyOnly,
            'fresh' => $passkeyOnly ? $auth->isFreshlyVerified() : $auth->recentlyVerified(), 'passkeyRequired' => $this->app->settings()->get('signin_passkey_only') === '1'];
    }

    /**
     * May the signed-in administrator require passkeys of the whole site (3.35)? Only with a working passkey of their own
     * that has signed in at least once (Core\SignInPolicy::hasUsedWorkingPasskey) – a passkey that works on this host.
     */
    private function canRequirePasskeys(): bool
    {
        $keys = $this->app->auth()->workingKeys($this->app->auth()->id()); // 3.35 review M3: a passkey of this host

        return $this->app->auth()->isAdmin() && \Kaleta\Core\SignInPolicy::hasUsedWorkingPasskey($keys);
    }

    /**
     * 3.48 review: does a save of the Privacy tab confirm the retention of the applications moved from Enquiries? Only when
     * the administrator acted on that period – ticked the confirmation beside its warning, or saved a changed period (a
     * shorter one is confirmed on the retention screen instead) – and the save had no invalid field. Pure.
     *
     * @param list<string> $errors
     */
    public static function confirmsApplications(string $tab, array $errors, bool $ticked, ?string $posted, string $before, bool $pending): bool
    {
        if ($tab !== 'cookies' || $errors !== [] || $pending) {
            return false;
        }

        return $ticked || ($posted !== null && $posted !== $before);
    }

    /**
     * Names of the site's languages (the default and the further versions) without visitor texts (3.12, UX310-12).
     *
     * @return list<string>
     */
    public static function languagesInEnglish(\Kaleta\Core\Settings $settings): array
    {
        $codes = array_unique([\Kaleta\Core\Language::defaults($settings), ...\Kaleta\Core\Language::additional($settings)]);

        return array_values(array_map(fn (string $code): string => \Kaleta\Core\Language::AVAILABLE[$code][0],
            array_filter($codes, fn (string $code): bool => \Kaleta\Core\Language::isOffered($code) && !\Kaleta\Core\Language::hasVisitorTexts($code))));
    }

    /**
     * The last N lines of a file without loading the whole file into memory.
     *
     * @return list<string>
     */
    private static function readFileTail(string $file, int $lines): array
    {
        if (!is_file($file) || filesize($file) === 0) {
            return [];
        }
        $f = fopen($file, 'rb');
        fseek($f, -min(filesize($file), 64 * 1024), SEEK_END);
        $end = (string) stream_get_contents($f);
        fclose($f);

        return array_slice(array_values(array_filter(explode("\n", $end), fn (string $r): bool => trim($r) !== '')), -$lines);
    }

    /** Test e-mail to the site e-mail - verifies that the server can send mail. */
    protected function actionTestMail(): Response
    {
        $recipient = $this->app->settings()->get('site_email');
        if (!$this->request->isPost() || $recipient === '') {
            return $this->back('First fill in the Site e-mail on the General tab.', '', ['tab' => $this->request->post('tab') === 'mail' ? 'mail' : 'health'], 'chyba');
        }
        $siteSettings = $this->app->settings()->get('site_name');
        // the site e-mail has no account with a language: the message goes in the site's default language (like the rest of the site's mail)
        [$subject, $text] = \Kaleta\Core\Language::runWith(\Kaleta\Core\Language::defaults($this->app->settings()), fn (): array => [
            t('Test message from %s', $siteSettings),
            t('Hello,') . "\n\n" . t('this message confirms that the website %s can send e-mail.', $siteSettings) . "\n\nKaleta " . KALETA_VERSION,
        ], 'admin-');
        $ok = \Kaleta\Core\Mail::send($this->app->settings(), $recipient, $subject, $text, queueOnFailure: false);
        $back = $this->request->post('tab') === 'mail' ? 'mail' : 'health';
        $service = \Kaleta\Core\MailServices::current($this->app->settings()); // 3.9: a failed sign-in says what this service wants as the password

        return $this->back(
            match (true) {
                !$ok && $service !== null => t('Sending failed: %s', t(\Kaleta\Core\Mail::$error)) . ' ' . t('%s – password: %s', \Kaleta\Core\MailServices::name($service), t(\Kaleta\Core\MailServices::PROVIDERS[$service]['password'])),
                !$ok => t('Sending failed: %s', t(\Kaleta\Core\Mail::$error)),
                $this->app->settings()->get('mail_mode') === 'smtp' => t('The message has been handed over for delivery to %s. If it does not arrive, check your spam folder.', $recipient),
                default => t('The message has been handed over for delivery to %s. If it does not arrive, check your spam folder – or set up sending via SMTP (Settings → Mail).', $recipient),
            },
            '',
            ['tab' => $back],
            $ok ? 'ok' : 'chyba',
        );
    }

    /** Checks the mail DNS records, the certificate and the domain registration right away (2.8, Core\DomainWatch). */
    protected function actionDomainCheck(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'health']);
        }
        $result = (new \Kaleta\Core\DomainWatch())->refresh($this->app);

        return $this->back(!empty($result['local'])
            ? 'The site runs on a local address – the certificate, the domain and the mail records are checked once it has its public address.'
            : 'The domain and mail check has run – the results are in the table above.', '', ['tab' => 'health']);
    }
}
