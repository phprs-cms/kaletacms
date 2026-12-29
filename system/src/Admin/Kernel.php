<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\ChangeLog;
use Kaleta\Core\App;
use Kaleta\Core\Migration;
use Kaleta\Core\Response;
use Kaleta\Core\Extensions;

/**
 * Administration. URLs: admin.php?module=<ident>&action=<action>
 */
final class Kernel
{
    /**
     * Modules whose actions write their own change-log row under another area (3.23.1, N3231-2): an exception to the opening
     * hours in Business details is a 'settings' row (Core\Hours), a menu published from Menu or an import an 'appearance' row
     * (Core\Look), the accessibility statement made in Settings and the listing page published from a collection a 'pages' row
     * (Core\Privacy, Collections::actionPublishPage), the enquiry resolved from its closed deal an 'enquiries' row (4.0.6,
     * Pipeline::actionResolveEnquiry) – the generic row would repeat it.
     */
    private const array LOGS_AS = ['business' => ['settings'], 'menu' => ['appearance'], 'transfer' => ['appearance'], 'settings' => ['pages'], 'collections' => ['pages'], 'pipeline' => ['enquiries']];

    /**
     * Modules in the order they appear in the menu, by group (3.25): Content, Workspace, Appearance, Claude, Site care,
     * Administration – the modules of one group stay together (Admin\MenuGroups, a unit test checks it). Dashboard and
     * My work come first in the layout.
     *
     * @var list<class-string<Module>>
     */
    public const array MODULES = [
        Modules\MyWork::class, // 3.24: the layout puts it first for everyone but administrators (after the Dashboard for them)
        Modules\Pages::class,
        Modules\News::class,
        Modules\Collections::class,
        Modules\Media::class,
        Modules\Newsletters::class, // 3.25: the Newsletter hub – Newsletters · Subscribers
        Modules\Subscribers::class,
        Modules\Categories::class,
        Modules\Tags::class,
        Modules\Business::class, // 3.25: moved from the Company group
        Modules\Facts::class,
        Modules\Blueprints::class,
        Modules\Enquiries::class, // 3.25: the Workspace group (formerly Customers) – the daily inboxes
        Modules\Contacts::class, // 3.28: Customers – the contacts and companies the enquiries, bookings and subscriptions come from
        Modules\Pipeline::class, // 3.31: Pipeline – the deals of the customers, right after Customers
        Modules\Quotes::class, // 3.38: quotes and internal prices, after the Pipeline (the feature "quotes", given only explicitly)
        Modules\Applications::class, // 3.34: job applications apart from enquiries (the feature "applications", given only explicitly)
        Modules\Bookings::class,
        Modules\Preorders::class, // 4.1.0
        Modules\InternalFiles::class, // 3.42: the team's document library, never public (given only explicitly)
        Modules\Appearance::class,
        Modules\SiteParts::class,
        Modules\Menu::class,
        Modules\Components::class,
        Modules\Popups::class,
        Modules\Requests::class,
        Modules\ClaudeSettings::class,
        Modules\Schedules::class,
        Modules\Notebook::class,
        Modules\Audit::class,
        Modules\Stats::class, // 3.25: website traffic, moved from Customers to Site care
        Modules\Redirects::class,
        Modules\BrokenLinks::class, // 3.20 (C20): the site-wide link check next to Redirects; News keeps its shortcut
        Modules\ChangeLog::class,
        Modules\Status::class,
        Modules\Users::class,
        Modules\Roles::class,
        Modules\Settings::class,
        Modules\Connectors::class,
        Modules\Extensions::class,
        Modules\Addons::class,
        Modules\Transfer::class,
        Modules\Whistleblowing::class,
        Modules\Fleet::class,
    ];

    /**
     * Requests of the editors' ongoing work (unsaved state, assistant, build draft): they do not change the site, so they
     * neither clear the page cache nor publish waiting files (admin.php, Core\MediaStaging).
     */
    public const array DRAFT_ACTIONS = ['draft', 'assistant', 'build_save', 'preview', 'build_ai_text'];

    /**
     * 3.15 (N315-5): the sections whose changes can put content on the site (pages, news, collections, the look, settings,
     * the author box of My account…). Only their changes look for waiting files published content now uses (admin.php,
     * Core\MediaStaging::promotePublished) – a save in Enquiries or Users never pays for that scan.
     */
    public const array PUBLISHING_MODULES = ['pages', 'news', 'collections', 'categories', 'tags', 'parts', 'popups', 'components', 'menu',
        'appearance', 'business', 'settings', 'facts', 'bookings', 'newsletters', 'media', 'blueprints', 'transfer', 'extensions', 'changelog', 'users'];

    /**
     * 3.24 (T1): the page cache while a team works. Every POST of the admin used to empty the whole page cache, so with a few
     * people answering enquiries the site ran uncached all day. A POST now clears it only when it can change what visitors
     * see. Every section is in exactly one of the two lists below – tools/unit-tests.php checks it, so a new section has to
     * choose – and anything not classified (an unknown section, an add-on page) clears, as before.
     *
     * The sections whose changes never reach the site: enquiries, subscribers, statistics, requests to Claude and their
     * schedules, the notebook, the audit and the link check, roles, newsletters (an e-mail, no page on the site), the
     * fleet console (it publishes to other sites), the customers (3.28 – the site never reads contacts), the pipeline
     * (3.31 – nor deals), the job applications (3.34 – nor applications), quotes with internal prices (3.38 – no page reads them) and
     * internal files (3.42 – never public).
     */
    public const array SITE_NEUTRAL_MODULES = ['my_work', 'enquiries', 'subscribers', 'stats', 'requests', 'schedules', 'notebook', 'audit', 'broken_links', 'roles',
        'newsletters', 'fleet', 'contacts', 'pipeline', 'applications', 'quotes', 'internal_files'];

    /** The sections whose changes can alter the site: their POSTs clear the page cache, except the SITE_NEUTRAL_ACTIONS. */
    public const array SITE_CHANGING_MODULES = ['pages', 'news', 'collections', 'media', 'categories', 'tags', 'business', 'facts', 'blueprints', 'bookings', 'preorders',
        'appearance', 'parts', 'menu', 'components', 'popups', 'claude_settings', 'redirects', 'changelog', 'status', 'users', 'settings', 'connectors',
        'extensions', 'addons', 'transfer', 'whistleblowing'];

    /** The builder's requests that change no published content: a share link, a resolved comment, the saved-sections library. */
    private const array BUILDER_NEUTRAL = ['build_share', 'build_comment_resolve', 'build_save_section', 'build_delete_section'];

    /**
     * The actions of Settings (and of the screens that share its class, System status and Claude settings) that change
     * nothing a visitor sees: backups, the vault, checks, the console pairing, test e-mails and webhooks, reports, logs. Not
     * here: the time zone (dates on pages), a new signing key (the signed forms of cached pages), restoring a backup,
     * updates, the opening hours, the accessibility statement and the cookie scan (the cookies it finds are rows of the
     * {{cookie_table}} on the cookie policy page, Core\Privacy::cookieTable).
     */
    private const array SETTINGS_NEUTRAL = ['backup', 'download_backup', 'vault_move', 'config_permissions', 'user_ini', 'delete_backup', 'fleet_pair', 'fleet_send',
        'fleet_updates', 'fleet_unpair', 'fleet_kit', 'fleet_titles', 'firewall_unblock', 'delete_log', 'check', 'forget_updates', 'media_backup', 'test_mail',
        'report_preview', 'report_send', 'report_view', 'report_download', 'report_rebuild', 'domain_check', 'test_webhook', 'retry_webhook',
        'new_webhook_secret', 'processing_record', 'backup_key', 'backup_key_download', 'backup_key_confirm', 'backup_key_new', 'backup_key_use', // 3.28: the recovery key
        'retention']; // 3.48 B: a shorter retention period – no visitor sees it

    /**
     * 3.45: the lists of first steps Hide can hide (action hide_first_steps, POST list) => [the setting, where to go back].
     * Hiding a list never reaches the site (SITE_NEUTRAL_ACTIONS).
     */
    public const array FIRST_STEP_LISTS = [
        '' => ['first_steps_hidden', 'admin.php'],
        'office' => ['office_steps_hidden', 'admin.php'],
        'claude' => ['claude_connect_hidden', 'admin.php'], // 4.2: Not now on the Connect Claude card
        'quotes' => [Modules\Quotes::STEPS_HIDDEN, 'admin.php?module=' . Modules\Quotes::IDENT],
    ];

    /**
     * In a section of SITE_CHANGING_MODULES, the actions that never reach the site ('' = the screens outside a section:
     * signing out, consent to an app, hiding First steps, the notifications behind the bell (3.26); My account is decided by
     * its form, see clearsPageCache). Each is a real action of its section (tools/unit-tests.php).
     */
    public const array SITE_NEUTRAL_ACTIONS = [
        '' => ['logout', 'oauth', 'hide_first_steps', 'token', 'inbox'],
        'pages' => [...self::BUILDER_NEUTRAL, 'export', 'owner', 'comment', 'task'], // 3.24: the responsible person is never on the site; 3.26: nor the team's comments; 3.27: nor its tasks
        'news' => ['social_save', 'social_posted', 'social_suggest', 'links'], // the social post drafts are never on the site
        'collections' => [...self::BUILDER_NEUTRAL, 'signature', 'comment', 'task'], // 3.26: the team's comments on an item; 3.27: its tasks
        'components' => self::BUILDER_NEUTRAL,
        'popups' => self::BUILDER_NEUTRAL,
        'parts' => self::BUILDER_NEUTRAL,
        'bookings' => ['anonymise'], // the person is removed, the booking keeps its time – the free times on the site stay
        'preorders' => ['status', 'packaging', 'hand', 'noshow', 'undo', 'cancel'], // 4.1.0: the counter's work – a page with the Pre-order element is never cached
        'redirects' => ['ignore', 'ignore_all', 'clear'], // the list of addresses not found
        'users' => ['password_link', 'reactivate', 'revoke_connection'], // a saved or deleted account changes author names
        'whistleblowing' => ['detail', 'reply', 'status', 'attachment'], // the reports; the channel's setup and footer link are public
        'transfer' => ['report_start', 'report', 'report_delete', 'export', 'download', 'delete_export'], // reading the old site, exports
        'settings' => self::SETTINGS_NEUTRAL,
        'status' => ['save', 'config_permissions', 'user_ini', 'delete_log', 'test_mail', 'domain_check'], // its form saves the System status tab only
        'claude_settings' => ['save', 'instructions_seen', 'test_mail', 'domain_check'], // the instructions and guardrails of Claude
    ];

    /** The Settings tabs no visitor sees; a save of any other tab (or of the old single General form) clears the page cache. */
    public const array SITE_NEUTRAL_TABS = ['mail', 'reports', 'webhooks', 'backups', 'security', 'console', 'health'];

    /** Does this admin POST clear the page cache? Yes unless it is known to change nothing visitors see (3.24, T1). */
    public static function clearsPageCache(\Kaleta\Core\Request $request): bool
    {
        $module = $request->get('module');
        $action = $request->get('action');
        if (in_array($action, self::DRAFT_ACTIONS, true) || in_array($module, self::SITE_NEUTRAL_MODULES, true)
            || in_array($action, self::SITE_NEUTRAL_ACTIONS[$module] ?? [], true)) {
            return false;
        }
        if ($module === '' && $action === 'account') {
            return $request->post('co') === 'profil'; // the name, photo and bio are the author box on the site; passwords, 2FA and tokens are not
        }
        if ($module === 'settings' && $action === 'save') {
            return !in_array($request->post('tab'), self::SITE_NEUTRAL_TABS, true);
        }

        return true;
    }

    /** @var list<array{id: int, title: string, status: string, state: string, updated_at: string, words: string, todo: string}>|null what the dashboard read, for the menu beside it */
    private ?array $waitingRequests = null;

    public function __construct(public readonly App $app)
    {
    }

    public function handle(): Response
    {
        $app = $this->app;
        $request = $app->request;
        // 4.0 (CORE-13): a database older than the baseline gets one clear page – no sign-in, no add-on, no migration
        if (Migration::belowBaseline($app->db()) !== null) {
            return $this->belowBaseline();
        }
        \Kaleta\Extension\Registry::boot($app); // add-ons (3.0): their admin pages and tools
        // 3.46 review M2, 3.46.1 (re-audit M2): before any sign-in is read – a restore whose request died is finished first
        // (and the account row read before it forgotten); while another request restores, the accounts are the backup's,
        // so the administration answers nothing until it is over
        $app->applyTimezone();
        $restore = \Kaleta\Core\RestoreLedger::guard($app);
        if ($restore === 'running') {
            return $this->restoring();
        }
        if ($restore === 'finished') {
            $app->auth()->forgetUser();
        }

        // admin language: the user's choice (My account); the sign-in page follows the site language. It is set first so that even the message about an expired form is translated
        // (a regional site language such as de-at gives the administration of its language)
        $language = \Kaleta\Core\Language::base((string) ($app->auth()->user()['jazyk'] ?? '') ?: \Kaleta\Core\Language::defaults($app->settings()));
        \Kaleta\Core\Language::setAdminRegister((string) ($app->auth()->user()['register'] ?? ''));
        \Kaleta\Core\Language::setSiteRegister($app->settings()->get('german_register'));
        \Kaleta\Core\Language::set(isset(\Kaleta\Core\Language::ADMIN_LANGUAGES[$language]) ? $language : 'cs', 'admin-');
        if ($request->bodyTooLarge()) {
            // 3.49 A (finding 9): the body never arrived – say why instead of "the form has expired", and lead back to the form
            $back = parse_url($request->referer());
            $back = is_array($back) && str_ends_with((string) ($back['path'] ?? ''), '/admin.php') ? 'admin.php' . (isset($back['query']) ? '?' . $back['query'] : '') : null;

            return $this->page('Invalid request', $app->view->render('admin/error', [
                'text' => t('The upload was larger than this server accepts (%s). Nothing was saved – go back and choose smaller files.', \Kaleta\Core\Files::postLimitText()),
            ] + ($back !== null ? ['link' => ['text' => t('Back to the form'), 'url' => $back]] : [])), 413);
        }
        if ($request->isPost() && !$app->session->csrfValid($request)) {
            return $this->page('Invalid request', $app->view->render('admin/error', [
                'text' => 'The form has expired and nothing was saved. Copy what you typed before you reload the page.',
            ]), 400);
        }

        // a change in the admin that can reach the site invalidates the page cache; the editors' ongoing requests (unsaved state,
        // assistant, build draft) and the team's work that never reaches the site (enquiries, notes, requests…, 3.24) do not –
        // otherwise the cache would be cold all the time during work. Signing in changes nothing either.
        $clears = $request->isPost() && $app->auth()->user() !== null && self::clearsPageCache($request);
        if ($clears) {
            \Kaleta\Core\PageCache::clear();
        }
        $action = $request->get('action');
        // site URL: older installs do not have it yet - it is written from the URL the signed-in administrator works on
        if ($app->settings()->get('site_url') === '' && $app->auth()->isAdmin()) {
            $app->settings()->set('site_url', $request->origin());
        }
        $request->setOrigin($app->settings()->get('site_url'));
        $app->applyTimezone();
        \Kaleta\Core\Collation::setLanguage(\Kaleta\Core\Language::defaults($app->settings())); // lists sort in the site's alphabet (3.12)
        if ($app->auth()->user() === null) {
            if (!$request->isPost()) {
                $this->rememberLink();
            }

            return $action === 'password' ? (new PasswordReset($app))->handle() : $this->login();
        }
        if ($action === 'password' && ($request->get('token') !== '' || $request->post('token') !== '')) {
            // a link from an invitation or a password e-mail opened where someone is signed in (an administrator trying the
            // invitation, a shared computer): it still sets the password, and that signs this browser out (PasswordReset)
            return (new PasswordReset($app))->handle();
        }
        if ($action === 'logout' && $request->isPost()) {
            $app->auth()->logout();

            return Response::redirect($app->url('admin.php'));
        }

        // after moving to a new version, clean up the legacy copies of removed classes once (see Updater::cleanUpRemoved)
        $newVersion = $app->auth()->isAdmin() && $app->settings()->get('cleaned_version') !== KALETA_VERSION;
        if ($newVersion) {
            \Kaleta\Core\Updater::cleanUpRemoved(KALETA_ROOT);
            $app->settings()->set('cleaned_version', KALETA_VERSION);
        }

        // update of the database structure after a new system version is uploaded – complete: an update that is still copying its
        // files, or was cut off then (4.0.4), has its migrations run only after the last file. 4.0.10: a rollback cut off on the new
        // release whose files are complete again (uploaded over FTP, the mark deleted) goes on right here, not at the job's turn
        if ($app->auth()->isAdmin() && Migration::pending($app->settings(), Migration::latest()) && \Kaleta\Core\InterruptedUpdate::filesUnfinished()) {
            \Kaleta\Core\InterruptedUpdate::resume();
        }
        if ($app->auth()->isAdmin() && Migration::pending($app->settings(), Migration::latest()) && !\Kaleta\Core\InterruptedUpdate::filesUnfinished()) {
            try {
                foreach (Migration::apply($app->db(), $app->settings()) as $migration) {
                    $app->session->flash('info', t('The database has been updated: %s', $migration));
                }
            } catch (\Throwable $e) {
                // the admin must stay usable so that a fix can be installed (Nastavení → Zálohy a aktualizace, Settings → Backups and updates)
                Migration::writeError($e);
                $app->session->flash('chyba', t('The database update failed: %s. The site keeps running; install the fix in Settings → Backups and updates, or write to info@kaletacms.com.', $e->getMessage()));
            }
        }

        // 3.39 (N106): the first administrator request of a new version seals the secrets still in plain text (the daily
        // security task does it too) – after the migrations, which widen the TOTP column (0126)
        if ($newVersion && !Migration::pending($app->settings(), Migration::latest())) {
            \Kaleta\Core\Vault::sealStored($app->db(), $app->settings());
        }

        if ($app->auth()->isAdmin() && !\Kaleta\Core\Demo::active()) {
            \Kaleta\Core\Backup::createAutomatic($app->db(), $app->settings());
        }
        // T1 (Q5): the trash (30 days) is emptied by the daily background job 'trash' (Core\Scheduler), not on every admin request

        // 3.34 review low (f): only someone who may open Applications changes a Form's Purpose (Builder\Build::sanitize, the schema)
        \Kaleta\Builder\Build::$purposeAllowed = $app->auth()->hasModule(\Kaleta\Core\Applications::SECTION);
        $ident = $request->get('module');
        if (\Kaleta\Core\Demo::active() && \Kaleta\Core\Demo::blocksAdmin($ident, $action, $request->post('tab') ?: $request->get('tab'), $request->isPost())) {
            $app->session->flash('chyba', \Kaleta\Core\Demo::refusal());

            return Response::redirect($app->url('admin.php' . ($ident !== '' ? '?module=' . rawurlencode($ident) : '')));
        }
        // mandatory two-factor sign-in: whoever does not have it yet can only go to My account (and sign out) until they enable it
        if ($app->auth()->isMissingRequired2fa($app->settings()) && !in_array($action, ['account', 'token'], true)) {
            $app->session->flash('chyba', t('This site requires two-factor sign-in. Please turn it on below – until then the administration is locked.'));

            return Response::redirect($app->url('admin.php?action=account&tab=security#two-factor')); // 3.47 (U68): its tab
        }
        if (\Kaleta\Core\SignInPolicy::escapeHatch() && $app->auth()->isAdmin() && !$request->isPost()) {
            // 3.35 review L1: the escape hatch takes the passkey rules away for administrators too – said on every page
            $app->session->flash('chyba', t(self::ESCAPE_HATCH_WARNING, "define('" . \Kaleta\Core\SignInPolicy::ESCAPE_HATCH . "', true);"));
        }
        if ($action === 'token') {
            // after a new sign-in in another tab, the editor takes the valid form token here and continues saving
            // 4.1.7 review: with the account, so that a page opened by somebody else never takes a token of the person signed in now
            return Response::json(['csrf' => $app->session->csrfToken(), 'user' => (int) $app->auth()->id()]);
        }
        if ($action === 'link_targets' && $ident === '') {
            // 3.22 (U6): the link dialog of the text editor – pages, news, collection items, files and language versions
            return Response::json(['groups' => LinkTargets::search($app, $request->get('q'))]);
        }
        if ($action === 'palette_search' && $ident === '') {
            // 3.52 (A4): the command palette – every kind of record the person may open, in one answer; it only reads, so the
            // session is let go at once (the next click does not wait for it)
            session_write_close();

            return Response::json(['groups' => \Kaleta\Core\RecordSearch::search($app, $request->get('q'), array_keys($this->modules()))], 200, Response::NO_STORE);
        }
        if ($action === 'account') {
            $response = (new Account($this))->handle();
            if ($clears) {
                \Kaleta\Core\PageCache::clear();
            }

            return $response;
        }
        if ($action === 'inbox' && $ident === '') {
            return (new InboxPage($this))->handle(); // 3.26: the notifications behind the bell – every signed-in user, no menu item
        }
        if ($action === 'guide' && $ident === '') {
            return (new GuidePage($this))->handle(); // 3.45: the guide to the office – every signed-in user, no menu item, GET only
        }
        if ($action === 'oauth') {
            return $this->handleOAuthConsent();
        }
        if ($action === 'confirm' && $ident === '') {
            return FreshProof::confirm($this); // 3.46: the recent proof alone, after a form with files (FreshProof::page)
        }
        if ($action === 'hide_first_steps' && $request->isPost() && $app->auth()->isAdmin()) {
            // 3.45: one action for the lists – the website's, the office's (CPO 6) and the first steps of quotes (CPO 3), 4.2: and the Connect Claude card
            // 3.45 review L6: no list = the website's; an unknown one is refused, never the website's by mistake
            $list = self::FIRST_STEP_LISTS[$request->post('list')] ?? null;
            if ($list === null) {
                return $this->page('Error', $app->view->render('admin/error', ['text' => 'This page does not exist.']), 400);
            }
            $app->settings()->set($list[0], '1');

            return Response::redirect($app->url($list[1]));
        }
        if ($ident === '') {
            $update = $app->auth()->isAdmin() ? (new \Kaleta\Core\Updater($app->settings()))->state() : null;
            $newVersion = $update['nova'] ?? null;
            // 3.15: a regular release waiting for BEHIND_DAYS and more is the quiet prompt among the warnings below instead
            $behind = $update !== null && empty($newVersion['bezpecnostni']) && (\Kaleta\Core\Updater::behindDays($update) ?? 0) >= \Kaleta\Core\Updater::BEHIND_DAYS;
            if ($newVersion !== null && !$behind) {
                // the text is translated here (with the version number); the menu path is turned into a link only when the message is rendered (Admin\MenuPaths)
                $app->session->flash(!empty($newVersion['bezpecnostni']) ? 'chyba' : 'info', !empty($newVersion['bezpecnostni'])
                    ? t('A SECURITY update %s is available – install it in Settings → Backups and updates.', (string) $newVersion['verze'])
                    : t('A new version %s is available – install it in Settings → Backups and updates.', (string) $newVersion['verze']));
            }

            return $this->page('Dashboard', $app->view->render('admin/dashboard', $this->desktop()));
        }
        $class = $this->modules()[$ident] ?? null;
        if ($class === null) {
            // 3.11 (UX310-30): a mistyped section is not a matter of access
            $known = array_values(array_filter(self::MODULES, fn (string $c): bool => $c::IDENT === $ident));
            if ($known !== [] && !Extensions::isEnabled($app->settings(), $known[0]::EXTENSION)) {
                // 3.19.2 (C7): a module whose feature is off is "switched off", not "no access" – a guide link or an old
                // bookmark used to send the administrator to Users; the path to Features becomes a link
                $feature = t(Extensions::CATALOG[$known[0]::EXTENSION][0] ?? $known[0]::NAME);
                $text = $app->auth()->isAdmin() ? t('The feature “%s” is switched off – switch it on in Features.', $feature) : t('The feature “%s” is switched off on this site.', $feature);

                return $this->page('Error', $app->view->render('admin/error', ['app' => $app, 'text' => $text, 'modules' => array_keys($this->modules())]), 403);
            }

            return $known !== [] ? $this->page('Error', $app->view->render('admin/error', ['text' => 'You do not have access to this module.']), 403)
                : $this->page('Error', $app->view->render('admin/error', ['text' => 'This page does not exist.']), 404);
        }

        // 3.46 (N127, N136): every POST of an administrator's section needs a recent proof, except what FreshProof::EXEMPT names
        if ($request->isPost() && (FreshProof::required($ident, $class::ADMIN_ONLY, $action) || FreshProof::requiredNow($ident, $action)) && ($reason = FreshProof::refusal($app->auth())) !== null) {
            return FreshProof::page($this, $reason);
        }
        ChangeLog::forget();
        $flashes = $request->isPost() ? count($app->session->flashTypes()) : 0;
        $response = (new $class($this))->handle($action === '' ? 'list' : $action);
        if ($clears) {
            \Kaleta\Core\PageCache::clear(); // 4.1.7: once more after the change – a visitor who came meanwhile still read the old data
        }
        if ($request->isPost() && $response->status === 302 && $action !== 'poradi' && !ChangeLog::isNothingChanged() && !ChangeLog::wrote($ident, ...self::LOGS_AS[$ident] ?? [])
            && (ChangeLog::isChangedAnyway() || !in_array('chyba', array_slice($app->session->flashTypes(), $flashes), true))) {
            // every change made in the admin goes to the change log – once: a module that wrote its own row (with what it did,
            // e.g. "reply #3") is not logged again, and an action the module refused (an error message) is no change (3.23.1,
            // N-C3) – unless it says it changed something anyway ("saved, but …", ChangeLog::changedAnyway); the generic row
            // carries the record number when the form has one
            $description = $request->post('titulek') ?: ($request->post('nazev') ?: ($request->post('user') ?: $request->post('tab')));
            $record = self::recordId($request);
            ChangeLog::write($app, $ident, $action, trim(($record > 0 ? '#' . $record . ' ' : '') . $description));
        }

        return $response;
    }

    /** The record a form of the admin changes: the first positive of its usual id fields (id, idp, ids…), 0 when none. */
    public static function recordId(\Kaleta\Core\Request $request): int
    {
        foreach (['id', 'idp', 'ids', 'idc', 'idk', 'idr', 'idu', 'ido', 'idt', 'idpp', 'idm'] as $field) {
            if ($request->postInt($field) > 0) {
                return $request->postInt($field);
            }
        }

        return 0;
    }

    /**
     * Modules available to the signed-in user.
     *
     * @return array<string, class-string<Module>> ident => class
     */
    public function modules(): array
    {
        $auth = $this->app->auth();
        $modules = [];
        foreach (self::MODULES as $class) {
            if (!Extensions::isEnabled($this->app->settings(), $class::EXTENSION)) {
                continue;
            }
            $allowed = $class::ADMIN_ONLY ? $auth->isAdmin() : $auth->hasModule($class::SHARES_PERMISSION_OF !== '' ? $class::SHARES_PERMISSION_OF : $class::IDENT, $class::FOR_ALL_USERS);
            // 4.1.6: an appointed reader reads the reports whatever sections the account's role has (a role saved again writes only its own)
            $allowed = $allowed || ($class === Modules\Whistleblowing::class && \Kaleta\Core\Whistleblowing::isReader($this->app));
            if ($allowed && $class::availableTo($this->app)) {
                $modules[$class::IDENT] = $class;
            }
        }

        return $modules;
    }

    /**
     * 3.46.1 (re-audit M2): the answer to every administration request while another request restores the database – no
     * account is read (they are the backup's until the restore puts today's back), in the site's language.
     */
    private function restoring(): Response
    {
        $this->app->auth()->forgetForBackground(); // nothing after this answer (admin.php) reads an account either
        $code = \Kaleta\Core\Language::base(\Kaleta\Core\Language::defaults($this->app->settings()));
        \Kaleta\Core\Language::set(isset(\Kaleta\Core\Language::ADMIN_LANGUAGES[$code]) ? $code : 'cs', 'admin-');
        $text = t('A restore of the database is under way. Try again in a minute.');
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            return new Response((string) json_encode(['ok' => false, 'chyba' => $text], JSON_UNESCAPED_UNICODE), 503, ['Content-Type' => 'application/json', 'Retry-After' => '60']);
        }

        return new Response('<!doctype html><html lang="' . e(\Kaleta\Core\Language::code()) . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . e($text) . '</title><p style="font-family: system-ui, sans-serif; max-width: 40rem; margin: 3rem auto; padding: 0 1rem">' . e($text) . '</p></html>',
            503, ['Content-Type' => 'text/html; charset=utf-8', 'Retry-After' => '60']);
    }

    /**
     * 4.0 (CORE-13): the only page of the administration on a database below the baseline (a manual upload of 4.0 over an
     * older site, an unfinished 3.x data migration or check of imported content). In the site's language.
     */
    private function belowBaseline(): Response
    {
        $code = \Kaleta\Core\Language::base(\Kaleta\Core\Language::defaults($this->app->settings()));
        \Kaleta\Core\Language::set(isset(\Kaleta\Core\Language::ADMIN_LANGUAGES[$code]) ? $code : 'cs', 'admin-');
        $text = t('Kaleta 4.0 cannot run on this database yet. Install the newest Kaleta 3.x first, let it finish updating the database, then 4.0.');
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            return new Response((string) json_encode(['ok' => false, 'chyba' => $text], JSON_UNESCAPED_UNICODE), 503, ['Content-Type' => 'application/json', 'Retry-After' => '3600']);
        }

        return new Response('<!doctype html><html lang="' . e(\Kaleta\Core\Language::code()) . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Kaleta</title><p style="font-family: system-ui, sans-serif; max-width: 40rem; margin: 3rem auto; padding: 0 1rem">' . e($text) . '</p></html>',
            503, ['Content-Type' => 'text/html; charset=utf-8', 'Retry-After' => '3600']);
    }

    /**
     * Wraps the content in the common admin frame (menu, sign-in bar, messages). $record (4.0.1) is what the browser tab
     * names before the heading – the title of the open page or news item, the tab of Settings; printed as it is, never translated.
     */
    public function page(string $heading, string $content, int $status = 200, string $record = ''): Response
    {
        $app = $this->app;
        // 3.19 (N3183-2): a user held at the required two-factor gate sees My account only – no module menu, no collection
        // links and no quick-search palette (page titles, collection names) before the second factor is set up
        $gated = $app->auth()->user() !== null && $app->auth()->isMissingRequired2fa($app->settings());

        return Response::html($app->view->render('admin/layout', [
            'app' => $app,
            'heading' => t($heading),
            'record' => $record,
            'content' => $content,
            'modules' => $app->auth()->user() !== null && !$gated ? $this->modules() : [],
            'gated' => $gated,
            'active' => $app->request->get('module'),
            'user' => $app->auth()->user(),
            'flashes' => $app->session->takeFlashes(),
            'waitingRequests' => $this->waitingRequests,
        ]), $status);
    }

    /**
     * Data of the start screen: site overview.
     *
     * @return array<string, mixed>
     */
    private function desktop(): array
    {
        $data = ['app' => $this->app, 'modules' => $this->modules()];
        $db = $this->app->db();
        $scope = ' AND c.smazano IS NULL' . $this->app->auth()->articleScope('c.'); // news in the trash is not counted
        $userId = $this->app->auth()->id();
        $modules = $this->modules();
        $admin = $this->app->auth()->isAdmin();
        $stats = Extensions::isEnabled($this->app->settings(), 'statistika') && isset($modules['stats']);
        // visits of 14 whole days and today (own measurement without cookies)
        $visits = $stats ? array_map(intval(...), $db->pairs('SELECT den, navstevy FROM {stat_dny} WHERE den > ?', [\Kaleta\Core\Clock::day('-15 days')])) : [];
        $badge = function (string $ident) use ($modules): int { // the number the menu shows there; as in the menu, an error is no number
            try {
                return isset($modules[$ident]) ? $modules[$ident]::badge($this->app) : 0;
            } catch (\Throwable $e) {
                \Kaleta\Core\ErrorLog::write(\Kaleta\Core\ErrorLog::exception($e));

                return 0;
            }
        };
        // what waits for a person, in one list (4.2, 4.5.0: every count too – Core\Attention orders and words it)
        $facts = [
            // drafts and proposals that wait for a person (3.2) – only what this person may open
            'pending' => \Kaleta\Core\PendingReview::all($this->app, $modules),
            // only addresses that still end in 404 and nobody ignored (Core\NotFound cleans the rest up)
            'not_found' => isset($modules['redirects']) ? count(\Kaleta\Core\NotFound::pending($this->app)) : 0,
            // 4.7.0: sample texts visitors read – for those who can publish a page without them
            'samples' => isset($modules['pages']) && $this->app->auth()->canPublish() ? count(\Kaleta\Builder\SamplePages::visible($db)) : 0,
            // 4.5.0: read once for the menu too (page()); where the menu has no section (the public demo), neither has the list
            'requests' => $this->waitingRequests = MenuRequests::shown($modules) ? self::waitingRequests($db, $userId) : [],
            'news_awaiting' => isset($modules['news']) ? Modules\News::countAwaitingPublication($this->app) : 0,
            // 4.0.6: the booking requests the Bookings screen lists as waiting; the pre-orders of today; reports nobody has confirmed
            'bookings' => $badge('bookings'),
            'preorders' => $badge('preorders'),
            'whistleblowing' => $badge('whistleblowing'),
            // 3.24, N324-3: the rest of My work (Core\MyWork) – without what has rows of its own here: enquiries, booking requests,
            // requests to Claude and drafts
            'my_work' => isset($modules['my_work']) ? \Kaleta\Core\MyWork::count($this->app, $modules, $userId, ['assigned', 'unassigned', 'bookings', 'requests', 'drafts']) : 0,
        ];
        if (isset($modules['enquiries'])) {
            ['count' => $facts['enquiries'], 'oldest' => $facts['oldest']] = Modules\Enquiries::waiting($db, $this->app->settings()); // spam left out, as in the list (N315-10)
            // 4.3.3: read, but nobody has answered
            ['count' => $facts['unanswered'], 'oldest' => $facts['unanswered_oldest']] = Modules\Enquiries::waiting($db, $this->app->settings(), Modules\Enquiries::unansweredCondition());
            $facts['assigned'] = Modules\Enquiries::assignedParts($db, $this->app->settings(), $userId); // 3.24: handed to me, or taken
        }
        if (isset($modules['news']) && !in_array('news_drafts', array_column($facts['pending'], 'kind'), true)) {
            $facts['news_drafts'] = (int) $db->value('SELECT COUNT(*) FROM {novinky} c WHERE c.visible = 0' . $scope); // a news author's own
        }
        if ($admin) {
            $instructions = \Kaleta\Core\ClaudeInstructions::notice($this->app->settings());
            $update = (new \Kaleta\Core\Updater($this->app->settings()))->state(); // remembered by the check before this page
            $behind = \Kaleta\Core\Updater::behindDays($update);
            $security = !empty($update['nova']['bezpecnostni']);
            $facts += [
                'restore_failed' => \Kaleta\Core\Updater::restoreFailed() !== null,
                'health' => self::health($this->app),
                'instructions' => $instructions !== null ? \Kaleta\Core\ClaudeInstructions::who($instructions) : null,
                // 3.15: security fixes land only in the newest release (no support window for older ones) – a site that has not
                // updated for BEHIND_DAYS is reminded here, quietly, until it does; no e-mail
                'update' => $behind !== null && $behind >= \Kaleta\Core\Updater::BEHIND_DAYS && !$security ? ['version' => (string) $update['nova']['verze'], 'days' => $behind] : null,
                'security_update' => $security,
                'up_to_date' => $update['nastaveno'] && $update['chyba'] === null && $update['overeno'] > 0 && $update['nova'] === null
                    && $update['vyzaduje_php'] === null && $update['vyzaduje_rozsireni'] === null && \Kaleta\Core\Updater::staleDays($update) === null,
                'backup' => (int) (\Kaleta\Core\Backup::listLocal()[0]['cas'] ?? 0), // 3.31.1: an uploaded copy (….enc) does not hide a missing backup
            ];
        }
        // recently edited content: pages, news and collection items together; a page with a build opens in the builder (4.0.1)
        $edited = [];
        if (isset($modules['pages'])) {
            $pages = $db->all('SELECT ids, titulek, zmeneno, zobrazit, stavba_koncept IS NOT NULL AS koncept, stavba IS NOT NULL OR stavba_koncept IS NOT NULL AS builder FROM {stranky} WHERE smazano IS NULL AND zmeneno IS NOT NULL ORDER BY zmeneno DESC LIMIT 3');
            $untouched = \Kaleta\Core\UntouchedDrafts::pages($db, array_map(intval(...), array_column($pages, 'ids'))); // 4.3.2: only opened in the builder
            foreach ($pages as $r) {
                $edited[] = ['druh' => t('Page'), 'titulek' => $r['titulek'], 'kdy' => (string) $r['zmeneno'], 'url' => $this->app->url('admin.php?module=pages&action=' . ($r['builder'] ? 'builder' : 'edit') . '&id=' . (int) $r['ids']),
                    'stav' => !$r['zobrazit'] ? t('hidden') : ($r['koncept'] && !in_array((int) $r['ids'], $untouched, true) ? t('unpublished changes') : '')];
            }
        }
        if (isset($modules['news'])) {
            foreach ($db->all('SELECT c.idc, c.titulek, COALESCE(c.zmeneno, c.datum) AS kdy, c.visible, c.datum > ? AS plan FROM {novinky} c WHERE 1 = 1' . $scope . ' ORDER BY COALESCE(c.zmeneno, c.datum) DESC LIMIT 3', [\Kaleta\Core\Clock::now()]) as $r) {
                $edited[] = ['druh' => t('News item'), 'titulek' => $r['titulek'], 'kdy' => (string) $r['kdy'], 'url' => $this->app->url('admin.php?module=news&action=edit&id=' . (int) $r['idc']),
                    'stav' => !$r['visible'] ? t('draft') : ($r['plan'] ? t('naplánovaná') : '')];
            }
        }
        if (isset($modules['collections'])) {
            foreach ($db->all('SELECT p.idp, p.idk, p.nazev, p.zobrazit, k.nazev AS kolekce, COALESCE(p.zmeneno, p.datum) AS kdy FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE p.smazano IS NULL ORDER BY COALESCE(p.zmeneno, p.datum) DESC LIMIT 3') as $r) {
                $edited[] = ['druh' => $r['kolekce'], 'titulek' => $r['nazev'], 'kdy' => (string) $r['kdy'], 'url' => $this->app->url('admin.php?module=collections&action=item&id=' . (int) $r['idk'] . '&item=' . (int) $r['idp']),
                    'stav' => !$r['zobrazit'] ? t('hidden') : ''];
            }
        }
        usort($edited, fn (array $a, array $b): int => strcmp($b['kdy'], $a['kdy']));

        // "Ask Claude" (3.1): a front door to the requests inbox – only with the section and the Claude connection on
        // (not in the public demo, where the Claude connection is refused); 3.18: it knows whether a connection exists now
        // and how requests reach Claude (Core\ClaudeConnection)
        $claudeOn = Extensions::isEnabled($this->app->settings(), 'claude') && !\Kaleta\Core\Demo::active();
        $claude = null;
        if ($claudeOn) {
            \Kaleta\Core\AskClaude::connected($db, $this->app->settings()); // remembers the first use of a site connected before 3.5 (claude_first_used)
            $claude = \Kaleta\Core\ClaudeConnection::status($db, $this->app->settings());
        }
        // "Connect Claude" (3.5): while no connection exists (3.18 – also after every connection was revoked) or the only one was
        // never used – the address with Copy, three steps and a note without HTTPS – until an administrator says Not now (4.2)
        $connect = $claude !== null && \Kaleta\Core\ClaudeConnection::needsConnecting($claude) && !$this->app->settings()->bool('claude_connect_hidden')
            ? ['url' => \Kaleta\Core\AskClaude::mcpUrl($this->app), 'admin' => $admin] : null;
        // 4.2: a box that reaches nobody is not offered here – a request for later is written in Requests
        $ask = isset($modules['requests']) && $claude !== null && $connect === null && \Kaleta\Core\ClaudeConnection::reachable($claude) ? [
            'status' => $claude,
            'examples' => \Kaleta\Core\AskClaude::examples($modules),
            'routine' => \Kaleta\Core\AskClaude::routine($db),
            'prompt' => \Kaleta\Core\AskClaude::prompt(\Kaleta\Core\AskClaude::siteUrl($this->app), \Kaleta\Core\Language::visitorAddress($this->app->settings())),
            'admin' => $this->app->auth()->isAdmin(),
        ] : null;

        return $data + [
            'ask' => $ask,
            'connect' => $connect,
            'attention' => \Kaleta\Core\Attention::of($facts, time()),
            'firstSteps' => $this->firstSteps(),
            'officeSteps' => $this->officeSteps($modules), // 3.45 (CPO 6)
            'visits' => \Kaleta\Front\Stats::lastWeek($visits, \Kaleta\Core\Clock::today(), $visits !== [] ? $db->value('SELECT MIN(den) FROM {stat_dny}') : null,
                $visits !== [] ? \Kaleta\Front\Stats::confirmedSince($this->app->settings(), $db) : null),
            'newEnquiries' => $facts['enquiries'] ?? 0,
            'enquiries' => isset($modules['enquiries']) ? $db->all('SELECT idp, datum, formular, tema, zdroj, email, data, anonymizovano, stav FROM {poptavky} WHERE ' . \Kaleta\Core\EnquiryVisibility::NOT_SPAM . ' AND ' . \Kaleta\Core\EnquiryVisibility::visible($db, $this->app->settings(), isset($modules[\Kaleta\Core\Applications::SECTION])) . ' ORDER BY idp DESC LIMIT 3') /* 3.32 review: spam stays out, as in the enquiry list */ : [],
            'edited' => array_slice($edited, 0, 3),
        ];
    }

    /**
     * The requests to Claude that wait for a person, with their state in words (4.5.0). An error is logged and leaves the
     * dashboard with their number only (Core\PendingReview), never without the page.
     *
     * @return list<array{id: int, title: string, status: string, state: string, updated_at: string, words: string, todo: string}>|null
     */
    private static function waitingRequests(\Kaleta\Core\Db $db, int $userId): ?array
    {
        try {
            return array_map(fn (array $r): array => $r + ['words' => RequestState::waiting($r['state']), 'todo' => RequestState::todo($r['state'])], \Kaleta\Core\Requests::waiting($db, $userId));
        } catch (\Throwable $e) {
            \Kaleta\Core\ErrorLog::write(\Kaleta\Core\ErrorLog::exception($e));

            return null;
        }
    }

    /**
     * The checks of System status for the dashboard (4.2) – without the walk through media/. A check that fails is logged
     * and leaves the dashboard without the row, never without the page.
     *
     * @return list<array{skupina: string, nazev: string, stav: string, info: string}>
     */
    private static function health(App $app): array
    {
        try {
            return \Kaleta\Core\Health::checks($app, sizes: false);
        } catch (\Throwable $e) {
            \Kaleta\Core\ErrorLog::write(\Kaleta\Core\ErrorLog::exception($e));

            return [];
        }
    }

    /**
     * First steps after installation: what is already done is recognized from the data. Only the administrator sees them,
     * until they hide or complete them.
     *
     * @return list<array{nazev:string, popis:string, url:string, hotovo:bool}>
     */
    private function firstSteps(): array
    {
        $app = $this->app;
        $s = $app->settings();
        if (!$app->auth()->isAdmin() || $s->bool('first_steps_hidden')) {
            return [];
        }
        $db = $app->db();
        // 3.23.1 (N-C9): the step leads to the privacy policy page itself (the installer makes it hidden), not to the list of pages
        $privacyPage = \Kaleta\Core\SettingsRules::privacyPolicyPage($db, $s);
        $steps = [
            // done only after the user's own choice: appearance and pages from the starter site do not count
            ['Give your site a face', 'Logo, main colour and fonts.', 'admin.php?module=appearance', $s->get('logo') !== '' || $s->bool('appearance_saved')], // a colour of the older Identity: 0145 set appearance_saved
            ['Fill in business details', 'Address, phone and opening hours appear on the contact page, in the footer and to search engines.', 'admin.php?module=business', $s->get('company_street') !== '' && ($s->get('company_phone') !== '' || $s->get('company_email') !== '' || $s->get('site_email') !== '')],
            // 3.45 (CPO 6, O3): a site being moved here gets the move instead of "Prepare your pages" (moveStep)
            self::moveStep($app) ?? ['Prepare your pages', 'About us, Services, Contact – and pick the home page in Settings.', 'admin.php?module=pages', (int) $db->value('SELECT COUNT(*) FROM {stranky} WHERE smazano IS NULL AND zobrazit = 1') >= 3 && $s->int('home_page') > 0
                // 3.20 (C11): a person's edit (zmenil) – the installer stamps zmeneno on the starters now
                && $db->value('SELECT 1 FROM {stranky} WHERE smazano IS NULL AND zobrazit = 1 AND zmenil IS NOT NULL LIMIT 1') !== null],
            ['Complete the privacy policy', 'The enquiry form collects personal data – visitors must know how you handle it. The page is prepared as a hidden draft: fill in the details in square brackets and publish it.', $privacyPage !== null ? 'admin.php?module=pages&action=edit&id=' . $privacyPage['ids'] : 'admin.php?module=pages',
                // done once the page exists and no longer contains the square brackets of the skeleton from the installation ([NÁZEV FIRMY]…)
                $db->value("SELECT 1 FROM {stranky} WHERE smazano IS NULL AND zobrazit = 1 AND (" . implode(' OR ', array_map(fn (string $w): string => "seo_link LIKE '%" . $w . "%'", ['soukromi', 'osobni', 'osobnych', 'gdpr', 'dsgvo', 'privacy', 'datenschutz', 'privacidad', 'confidentialite', 'riservatezza', 'prywatnosc', 'prywatnosci'])) . ") AND text NOT LIKE '%[%]%' LIMIT 1") !== null],
            ['Set up e-mail', 'Where the site sends e-mail from (forms, password reset).', 'admin.php?module=settings&tab=mail', $s->get('mail_mode') === 'smtp' || $s->get('mail_from') !== ''],
            // 3.2: a suggestion, not an installer question – done once a blueprint is applied
            ['Your kind of business', 'Twenty ready-made setups – from a software company or a restaurant to a clinic or a trade – add the collections, facts and checks such a business needs; Claude can make one for any other.', 'admin.php?module=blueprints',
                $db->value('SELECT 1 FROM {blueprints} LIMIT 1') !== null],
        ];
        // 2.2: Claude is the main way to build and edit a Kaleta site – done once any user has connected it; the first step
        // since 3.1.1, because "Ask Claude" on the dashboard and the scheduled runs depend on it
        // 3.12 (UX310-26): while the "Connect Claude" card leads the dashboard (not connected, not the demo), the step would
        // repeat it – it shows once connected (ticked), in the demo, where there is no card, and (4.2) once the card is put away
        // 3.18: done = a connection exists that was used (Core\ClaudeConnection::needsConnecting is the card's own test)
        $connected = \Kaleta\Core\AskClaude::connected($db, $s) && !\Kaleta\Core\ClaudeConnection::needsConnecting(\Kaleta\Core\ClaudeConnection::status($db, $s));
        if (\Kaleta\Core\Extensions::isEnabled($s, 'claude') && ($connected || $s->bool('claude_connect_hidden') || \Kaleta\Core\Demo::active())) {
            array_unshift($steps, ['Connect Claude', 'Build and edit the site by talking to Claude. In the Claude app, add a custom connector with your site address followed by /mcp – My account shows the exact address.',
                // 3.20 (C6): once connected the dashboard card is gone, so the step leads to the one "how to connect" place
                \Kaleta\Core\Demo::active() ? 'admin.php?action=account&tab=claude' : (isset($this->modules()['claude_settings']) ? 'admin.php?module=claude_settings#how-to-connect' : 'admin.php#pripojit-claude'), $connected]);
        }
        $result = array_map(fn (array $k): array => ['nazev' => $k[0], 'popis' => $k[1], 'url' => $app->url($k[2]), 'hotovo' => (bool) $k[3]], $steps);
        if (array_filter($result, fn (array $k): bool => !$k['hotovo']) === []) {
            $s->set('first_steps_hidden', '1'); // 3.45 review L7: once complete, the facts are not read again on every visit

            return [];
        }

        return $result;
    }

    /**
     * 3.45 (CPO 6, O3): the step of a site being moved here, in place of "Prepare your pages" – null for a site built here.
     * A move is an import that has run (Core\MoveStatus, the block of Site audit) or the empty install for a move that has not
     * imported yet (no sample pages recorded, only the Home placeholder). Done once every row of the move block is done.
     *
     * @return array{0: string, 1: string, 2: string, 3: bool}|null
     */
    public static function moveStep(App $app): ?array
    {
        $move = \Kaleta\Core\MoveStatus::summary($app);
        if ($move === null) {
            $emptyForMove = $app->settings()->get(\Kaleta\Core\StarterPages::SETTING) === '{}'
                && (int) $app->db()->value('SELECT COUNT(*) FROM {stranky} WHERE smazano IS NULL') <= 2; // the Home placeholder and the privacy policy skeleton

            return $emptyForMove ? ['Move your old site', 'Import the pages, news and addresses of the old site – ask Claude, or use Import and export (WordPress or any site).', 'admin.php?module=transfer', false] : null;
        }
        $open = array_values(array_filter($move['rows'], fn (array $r): bool => !$r['done']));

        return ['Finish the move', $open === [] ? 'Every check of the move is done.' : t('Still open: %s.', implode('; ', array_column($open, 'label'))), 'admin.php?module=audit', $open === []];
    }

    /**
     * 3.45 (CPO 6): the first steps of the office – shown to an administrator once the first enquiry has arrived (spam does
     * not count), until they are done or hidden: invite a colleague, check the e-mail signature, answer an enquiry, set a
     * follow-up. What is done is read from the data.
     *
     * @param array<string, class-string<Module>> $modules the sections the person may open
     * @return list<array{nazev: string, popis: string, url: string, hotovo: bool}>
     */
    private function officeSteps(array $modules): array
    {
        $app = $this->app;
        $done = $app->auth()->isAdmin() ? self::officeFacts($app, $modules, $app->auth()->user() ?? []) : null;

        if ($done === null) {
            return [];
        }
        $steps = self::officeChecklist($done);
        if ($steps === []) {
            $app->settings()->set('office_steps_hidden', '1'); // 3.45 review L7: complete – remembered, the facts stop being read
        }

        return array_map(fn (array $k): array => ['nazev' => $k['title'], 'popis' => $k['text'], 'url' => $app->url($k['url']), 'hotovo' => $k['done']], $steps);
    }

    /** 3.45 review M2: an enquiry that was answered – handled (status 2) or with a reply sent; status 1 is only "read". */
    public const string OFFICE_REPLIED = "(stav = 2 OR (replies IS NOT NULL AND replies NOT IN ('', '[]')))";

    /** 3.45 review M2: a follow-up – a task about an enquiry, a deal or a quote (Core\Tasks targets). */
    public const string OFFICE_FOLLOW_UP = "(target LIKE 'enquiry:%' OR target LIKE 'deal:%' OR target LIKE 'quote:%')";

    /**
     * 3.45 (CPO 6): what the office has done – null while the list is not offered (hidden, Enquiries off or no enquiry yet).
     *
     * @param array<string, class-string<Module>> $modules the sections the person may open
     * @param array<string, mixed> $me the signed-in account (a row of ka_uzivatele)
     * @return array{colleague: bool, signature: bool, reply: bool, follow_up: bool}|null
     */
    public static function officeFacts(App $app, array $modules, array $me): ?array
    {
        $s = $app->settings();
        $db = $app->db();
        $real = \Kaleta\Core\EnquiryVisibility::NOT_SPAM . ' AND ' . \Kaleta\Core\EnquiryVisibility::visible($db, $s, isset($modules[\Kaleta\Core\Applications::SECTION]));
        if ($s->bool('office_steps_hidden') || !isset($modules['enquiries'])
            || $db->value('SELECT 1 FROM {poptavky} WHERE ' . $real . ' LIMIT 1') === null) {
            return null;
        }

        return [
            'colleague' => (int) $db->value('SELECT COUNT(*) FROM {uzivatele} WHERE blokovat = 0') > 1,
            // the fallback signature is made from the account: with a position (or a template, or a Team record) it is the person's own
            'signature' => trim((string) ($me['pozice'] ?? '')) !== '' || $s->get('email_signature_template') !== '' || \Kaleta\Builder\TeamRecord::forUser($db, $me) !== null,
            // 3.45 review M2: answered = handled (status 2) or a reply sent – opening an enquiry only marks it read (status 1);
            // spam and the enquiry twins of job applications do not count, as the gate above
            'reply' => $db->value('SELECT 1 FROM {poptavky} WHERE ' . $real . ' AND ' . self::OFFICE_REPLIED . ' LIMIT 1') !== null,
            // a follow-up is a task about an enquiry, a deal or a quote – not any task (a page's, or one from before)
            'follow_up' => $db->value('SELECT 1 FROM {tasks} WHERE ' . self::OFFICE_FOLLOW_UP . ' LIMIT 1') !== null,
        ];
    }

    /**
     * 3.45 (CPO 6): the office's first steps in their order with their links (relative to admin.php); empty once every step
     * is done. Pure – the facts come from officeSteps.
     *
     * @param array<string, bool> $done
     * @return list<array{key: string, title: string, text: string, url: string, done: bool}>
     */
    public static function officeChecklist(array $done): array
    {
        $steps = [
            ['colleague', 'Invite a colleague', 'Give whoever answers enquiries their own account – Roles has a ready-made Office / sales role.', 'admin.php?module=users&action=new'],
            ['signature', 'Check your e-mail signature', 'Replies sent from Kaleta carry it – your position and phone make it yours.', 'admin.php?action=account&tab=signature'],
            ['reply', 'Answer an enquiry', 'Open an enquiry and reply to it right here; the customer gets an e-mail and the enquiry is marked as handled.', 'admin.php?module=enquiries'],
            ['follow_up', 'Set a follow-up', 'With a reply, choose “Follow up if they do not answer”, or add a task to an enquiry – it appears in My work on its day.', 'admin.php?module=enquiries'],
        ];
        $out = array_map(fn (array $k): array => ['key' => $k[0], 'title' => $k[1], 'text' => $k[2], 'url' => $k[3], 'done' => (bool) ($done[$k[0]] ?? false)], $steps);

        return array_filter($out, fn (array $k): bool => !$k['done']) === [] ? [] : $out;
    }

    /** Where to go after sign-in: if an app connection via OAuth (the Claude connector) is waiting, straight to the consent, otherwise to the overview. */
    private function resolveAfterSignIn(): string
    {
        if (\Kaleta\Front\OAuth::pendingRequests($this->app->session) !== []) {
            return $this->app->url('admin.php?action=oauth');
        }
        $link = $this->app->session->get(self::LINK_AFTER_SIGN_IN);
        if (is_string($link)) {
            $this->app->session->set(self::LINK_AFTER_SIGN_IN, null);
            parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
            $again = \Kaleta\Core\FileLink::fromQuery($query); // rebuilt once more – only a file link of the administration
            if ($again !== null) {
                return $this->app->url($again);
            }
            // 4.1.7: a screen of a section the person may open – otherwise their home screen, not "no access"
            $again = self::screenLink($query);
            $module = $query['module'] ?? '';
            if ($again !== null && ($module === '' || (is_string($module) && isset($this->modules()[$module])))) {
                return $this->app->url($again);
            }
        }

        return $this->app->url(self::landsOnMyWork($this->app->auth()->isAdmin(), $this->modules()) ? 'admin.php?module=my_work' : 'admin.php');
    }

    /**
     * The landing rule (3.32, U36/A2): after sign-in a person who sees no content section – only Workspace (Customers,
     * Pipeline, Enquiries…) and the rest – lands on My work, not on the Dashboard. Media (offered to every user, for the
     * upload in the text editor) and My work itself do not count as content. Administrators always land on the Dashboard.
     *
     * @param array<string, class-string<Module>> $modules the sections the person may open (modules())
     */
    public static function landsOnMyWork(bool $admin, array $modules): bool
    {
        if ($admin || !isset($modules['my_work'])) {
            return false;
        }
        foreach ($modules as $ident => $class) {
            if ($class::GROUP === 'Content' && !in_array($ident, ['my_work', 'media'], true)) {
                return false;
            }
        }

        return true;
    }

    /** The session key of the link a signed-out user opened (3.46.2 a download, 4.1.7 a screen): the sign-in goes on to it. */
    private const string LINK_AFTER_SIGN_IN = 'link_after_sign_in';

    /**
     * A signed-out user opened the download link of a notification e-mail (Core\FileLink) or a link to a screen: it is kept –
     * rebuilt from its own parameters, so only a link of the administration – and the sign-in goes on to it (resolveAfterSignIn).
     */
    private function rememberLink(): void
    {
        $query = [];
        foreach (['module', 'action', 'id', 'open', 'index', 'field', 'expires', 'sig'] as $name) {
            if ($this->app->request->has($name)) {
                $query[$name] = $this->app->request->get($name);
            }
        }
        $link = \Kaleta\Core\FileLink::rememberable(\Kaleta\Core\FileLink::key($this->app), $query, time()) // 3.50 L9: only a live, true link
            ?? self::screenLink($query);
        if ($link !== null) {
            $this->app->session->set(self::LINK_AFTER_SIGN_IN, $link);
        }
    }

    /**
     * 4.1.7: the address of a plain screen of the administration (pure) – a section, the detail or the editing of its record,
     * the notifications – rebuilt from checked parts, so always relative and never an action; null for anything else.
     *
     * @param array<array-key, mixed> $query the query of the request
     */
    public static function screenLink(array $query): ?string
    {
        $part = [];
        foreach (['module', 'action', 'id', 'open'] as $name) {
            $value = $query[$name] ?? '';
            if (!is_string($value)) {
                return null;
            }
            $part[$name] = $value;
        }
        ['module' => $module, 'action' => $action, 'id' => $id, 'open' => $open] = $part;
        if ($module === '' && $action === 'inbox' && preg_match('/^\d{0,10}$/D', $open) === 1) {
            return 'admin.php?action=inbox' . ($open !== '' ? '&open=' . $open : '');
        }
        $known = array_map(fn (string $class): string => $class::IDENT, self::MODULES);
        if (!in_array($module, $known, true) || !in_array($action, ['', 'detail', 'edit'], true) || preg_match('/^\d{0,10}$/D', $id) !== 1) {
            return null;
        }

        return 'admin.php?module=' . $module . ($action !== '' ? '&action=' . $action : '') . ($id !== '' ? '&id=' . $id : '');
    }

    private function login(): Response
    {
        $app = $this->app;
        $error = null;
        // the sign-in limits count the visitor's address behind the configured proxy, an IPv6 address by its /64 (3.3.3, N54)
        $address = \Kaleta\Core\Firewall::visitorKey($app->request, $app->settings());
        $url = $app->settings()->get('site_url') ?: $app->request->origin();
        // 3.35: the sign-in without a password – the button and the user-name autofill (conditional UI) of image/klice.js
        // ask for a challenge (the same for everyone) and send the passkey's signature; the server finds the account
        if ($app->request->isPost() && in_array($app->request->post('krok'), ['passkey_options', 'passkey'], true)) {
            if ($app->request->post('krok') === 'passkey_options') {
                return Response::json($app->auth()->passkeyChallenge($url));
            }
            $error = $app->auth()->signInWithPasskey((array) json_decode((string) ($_POST['odpoved'] ?? ''), true), $url, $address);
            if ($error === null) {
                ChangeLog::write($app, 'prihlaseni', 'login', t('with a passkey, without a password'));
                $this->noticesAfterSignIn();
            } else {
                $account = $app->auth()->passkeyAccount();
                ChangeLog::write($app, 'prihlaseni', 'neuspech', 'passkey' . ($account !== '' ? ', account: ' . mb_substr($account, 0, 40) : ''));
            }

            return Response::json($error === null ? ['ok' => true, 'kam' => $this->resolveAfterSignIn()] : ['chyba' => $error], $error === null ? 200 : 401);
        }
        // second step with a passkey (fingerprint, Face ID): the script image/klice.js asks for a challenge and sends the device signature
        if ($app->request->isPost() && in_array($app->request->post('krok'), ['klic_moznosti', 'klic'], true)) {
            if ($app->request->post('krok') === 'klic_moznosti') {
                $options = $app->auth()->keyChallenge($url);

                return Response::json($options ?? ['chyba' => t('The sign-in has expired, please start again.')], $options === null ? 400 : 200);
            }
            $error = $app->auth()->verifyKey((array) json_decode((string) ($_POST['odpoved'] ?? ''), true), $url, $address);
            if ($error === null) {
                ChangeLog::write($app, 'prihlaseni', 'login', t('with a passkey'));
                $this->noticesAfterSignIn();
            } else {
                $this->logFailedSecondStep('passkey');
            }

            return Response::json($error === null ? ['ok' => true, 'kam' => $this->resolveAfterSignIn()] : ['chyba' => $error], $error === null ? 200 : 401);
        }
        // 4.1.6: the sign-in form posts to plain admin.php; any other form came after its sign-in had expired – its fields (a
        // user name and a new password in Users) are no attempt to sign in
        $expired = $app->request->isPost() && ($app->request->get('module') !== '' || $app->request->get('action') !== '');
        if ($expired) {
            $error = t('Your sign-in has expired and nothing was saved. Sign in and try again.');
        } elseif ($app->request->isPost()) {
            $secondStep = $app->request->post('kod') !== '' || $app->request->post('krok') === 'kod';
            $error = $secondStep
                ? $app->auth()->verifyCode($app->request->post('kod'), $address)
                // the password as typed, not trimmed – as every place that sets one reads it (3.3.3, N61)
                : $app->auth()->login($app->request->post('user'), is_string($_POST['password'] ?? null) ? $_POST['password'] : '', $address);
            if ($error === null && $app->auth()->user() !== null) {
                ChangeLog::write($app, 'prihlaseni', 'login', $secondStep ? t('two-factor') : '');
                $this->noticesAfterSignIn();

                return Response::redirect($this->resolveAfterSignIn());
            }
            if ($error !== null && !$secondStep) {
                // 3.41 (N117): only the name of an existing account – what was typed may be a password typed into the wrong field
                $account = $app->auth()->failedAccount();
                ChangeLog::write($app, 'prihlaseni', 'neuspech', $account !== '' ? 'account: ' . mb_substr($account, 0, 40) : 'unknown account');
            } elseif ($error !== null) {
                $this->logFailedSecondStep('code');
            }
        }

        $steps = $app->auth()->awaitingSteps();

        return Response::html($app->view->render('admin/login', [
            'app' => $app,
            'error' => $error,
            'login' => $expired ? '' : $app->request->post('user'),
            'code' => $app->auth()->isAwaitingCode(),
            'keys' => $steps['passkey'],
            'steps' => $steps,
            // 3.35: passkeys are bound to the site's canonical host – another host name of the site gets a link there instead
            'passkeyHost' => \Kaleta\Core\SignInPolicy::hostMatches((string) ($app->request->serverValues()['HTTP_HOST'] ?? ''), $url),
            'canonicalAdmin' => rtrim($url, '/') . $app->url('admin.php'),
        ]), $error === null ? 200 : 401);
    }

    /**
     * 3.43 (N160): a wrong second step (a code, a backup code, a passkey) is in the change log like a wrong password – the
     * kind and the account the password step found, never what was typed. Ten in a row lock the account (Auth::countError).
     * Only an attempt the account counted is logged (3.43 review L2).
     */
    private function logFailedSecondStep(string $kind): void
    {
        if (!$this->app->auth()->countedSecondStep()) {
            return; // 3.43 review (L2): "sign-in expired" and "too many attempts" are not attempts – nothing to log
        }
        $account = $this->app->auth()->failedAccount();
        ChangeLog::write($this->app, 'prihlaseni', 'neuspech', 'second step (' . $kind . ')' . ($account !== '' ? ', account: ' . mb_substr($account, 0, 40) : ''));
    }

    /**
     * After a completed sign-in (3.35): a site that requires passkeys tells an account without a working one to add it;
     * an account that has just used a backup code instead of its passkey is sent to register a new passkey.
     */
    private function noticesAfterSignIn(): void
    {
        $app = $this->app;
        $user = $app->auth()->user();
        if ($user === null) {
            return;
        }
        $keys = $app->auth()->workingKeys((int) $user['idu']); // 3.35 review M3: the passkeys of this host
        if ($app->settings()->get('signin_passkey_only') === '1' && !\Kaleta\Core\SignInPolicy::escapeHatch() && !\Kaleta\Core\SignInPolicy::hasWorkingPasskey($keys)) {
            $app->session->flash('info', t('This site asks everyone to sign in with a passkey. Add one for this device in My account – until then you sign in as before.'));
        } elseif ($keys !== [] && $app->auth()->isFreshlyVerified() && $app->request->post('krok') === 'kod') {
            $app->session->flash('info', t('You signed in with a backup code. If you lost your passkey, remove it in My account and register a new one now – no password is needed for the next few minutes.'));
        }
    }

    /**
     * Consent to connecting an app via OAuth (the Claude connector): shows who is asking, where it returns and with which
     * permissions, and after confirmation returns a one-time code to the app. Each request waits in the session under its
     * own nonce (Front\OAuth::authorize) for at most 15 minutes; the form names the nonce, and the consent goes only to the
     * request the person saw (3.3.4, N14).
     */
    private function handleOAuthConsent(): Response
    {
        $app = $this->app;
        $isPost = $app->request->isPost();
        $siteUrl = $app->settings()->get('site_url') ?: $app->request->origin();
        // 3.35: "Confirm with your passkey" (image/klice.js, data-klic-potvrdit) – the fresh proof of an account that signs
        // in with a passkey: a challenge for the account's own passkeys, then their signature (Auth::confirmWithPasskey,
        // markVerified). The page then reloads with the proof and the consent asks for nothing more.
        if ($isPost && in_array($app->request->post('krok'), ['passkey_confirm_options', 'passkey_confirm'], true)) {
            if ($app->request->post('krok') === 'passkey_confirm_options') {
                $options = $app->auth()->confirmChallenge($siteUrl);

                return Response::json($options ?? ['chyba' => t('This account has no passkey.')], $options === null ? 400 : 200);
            }
            $result = $app->auth()->confirmWithPasskey((array) json_decode((string) ($_POST['odpoved'] ?? ''), true), $siteUrl, \Kaleta\Core\Firewall::visitorKey($app->request, $app->settings()));
            if ($result === 'ok') {
                ChangeLog::write($app, 'ucet', 'passkey_confirm');
            }
            $back = $app->url('admin.php?action=oauth' . (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $app->request->get('request')) === 1 ? '&request=' . $app->request->get('request') : ''));

            return Response::json($result === 'ok' ? ['ok' => true, 'kam' => $back] : ['chyba' => t($result === 'locked' ? self::PASSKEY_CONFIRM_LOCKED : self::PASSKEY_CONFIRM_FAILED)], $result === 'ok' ? 200 : 401);
        }
        // a GET without a nonce (the page after sign-in) shows the newest request; the consent itself needs the nonce
        $found = \Kaleta\Front\OAuth::pendingRequest($app->session, $isPost ? $app->request->post('request') : $app->request->get('request'));
        if ($found === null || ($isPost && $app->request->post('request') === '')) {
            return $this->page('Connect an application', $app->view->render('admin/error', ['text' => 'The request to connect the application has expired or does not exist. Start connecting again in the application.']), 400);
        }
        [$nonce, $pending] = $found;
        $oauth = new \Kaleta\Front\OAuth($app);
        $passwordError = null;
        if ($isPost) {
            if (!$app->request->postBool('povolit')) {
                \Kaleta\Front\OAuth::forgetRequest($app->session, $nonce);

                return Response::redirect($oauth->deny($pending));
            }
            $access = \Kaleta\Front\OAuth::access($app->request->post('access') ?: 'drafts'); // no choice sent: drafts only, the default of the page (3.11, N311-3)
            // 3.10: the tool set (essentials by default on the page); a consent page from before 3.10 sends none: all tools, as before
            $toolSet = \Kaleta\Mcp\Catalog::toolSet($app->request->post('tool_set'));
            $toolSet = in_array($toolSet, \Kaleta\Mcp\Catalog::offered($app->settings()), true) ? $toolSet : 'essentials'; // 3.36: the fleet set only on a fleet site
            // 3.46 (N158, owner decision 7 of 16 Nov 2026, replacing the one of 11 Nov): EVERY new connection – drafts and
            // read too, not only full access – needs a fresh proof: the current password typed here, or a sign-in, a
            // confirmed password or a passkey within Auth::VERIFIED_WINDOW (an account that signs in without a password
            // signs in again). A held session alone (a stolen cookie, an unattended computer) must not mint a connection
            // that outlives the sign-in. The request waits in the session for another try; nothing is issued until the
            // proof is there. Connections that exist keep working: their refresh never comes here.
            $passwordError = self::connectRefusal($app->auth());
            if ($passwordError === null) {
                \Kaleta\Front\OAuth::forgetRequest($app->session, $nonce);
                ChangeLog::write($app, 'claude', 'app_connect', mb_substr((string) $pending['nazev'] . ' (' . $access . ($toolSet !== 'all' ? ', ' . $toolSet : '') . ')', 0, 100));
                // a new application of this account: no token of it, and no code still waiting to be redeemed
                $known = (int) $app->db()->value('SELECT (SELECT COUNT(*) FROM {api_tokeny} WHERE klient = ? AND idu = ?) + (SELECT COUNT(*) FROM {oauth_kody} WHERE client_id = ? AND idu = ?)',
                    [(string) $pending['client_id'], $app->auth()->id(), (string) $pending['client_id'], $app->auth()->id()]) > 0;
                $to = $oauth->issueCode($pending, $app->auth()->id(), $access, $toolSet);
                if (!$known) {
                    $this->noticeOfNewConnection((string) $pending['nazev'], \Kaleta\Front\OAuth::host((string) $pending['redirect_uri']), $access);
                }

                return Response::redirect($to);
            }
        }

        $host = \Kaleta\Front\OAuth::host((string) $pending['redirect_uri']);
        $claudeHost = \Kaleta\Front\OAuth::isClaudeHost($host);
        // 3.11 (UX310-8): a focused frame without the admin menu and the draft-look bar – a stray Publish has no place here
        $page = Response::html($app->view->render('admin/bare', ['app' => $app, 'heading' => t('Connect an application'), 'content' => $app->view->render('admin/oauth', [
            'app' => $app, 'csrf' => $app->session->csrfField(), 'pending' => $pending, 'nonce' => $nonce, 'user' => $app->auth()->user(),
            'url' => $host, 'claudeHost' => $claudeHost, 'approved' => $oauth->isApprovedClient((string) $pending['client_id']),
            'registered' => $oauth->registeredAt((string) $pending['client_id']), // 3.41 (N123)
            // 3.11 (UX310-2, owner decision 11 Oct 2026): every new connection starts at drafts only – the "drafts you
            // approve" the installer and the site promise; publishing is one click away. Connections that exist keep their access.
            // 3.46: a refused consent keeps the access the person chose
            'selected' => $passwordError !== null ? \Kaleta\Front\OAuth::access($app->request->post('access') ?: 'drafts') : 'drafts',
            // 3.35, 3.46: why the connection was refused just now, and whether a fresh proof is there
            'passwordError' => $passwordError, 'verified' => $app->auth()->isPasskeyOnly() ? $app->auth()->isFreshlyVerified() : $app->auth()->recentlyVerified(),
            // 3.35: an account with a passkey may confirm with it (on the site's own host); one that signs in with a passkey
            // only is offered nothing else
            'passkeyConfirm' => $app->auth()->workingKeys($app->auth()->id()) !== [] && \Kaleta\Core\SignInPolicy::hostMatches((string) ($app->request->serverValues()['HTTP_HOST'] ?? ''), $siteUrl),
            'passkeyOnly' => $app->auth()->isPasskeyOnly(), // 3.35 review M2: on every host – the password is no proof for it anywhere
            // 3.10: a new connection lists the essentials – a shorter tools/list in every conversation; the rest is a find_tools away
            // (3.36, owner decision 10: new Claude connections start on the essentials); a refused try keeps the set chosen –
            // 3.36 review L4: only a set this site offers (the fleet set on a fleet site), as the approval itself does
            'toolSet' => $isPost && $app->request->post('tool_set') !== ''
                && in_array(\Kaleta\Mcp\Catalog::toolSet($app->request->post('tool_set')), \Kaleta\Mcp\Catalog::offered($app->settings()), true)
                ? \Kaleta\Mcp\Catalog::toolSet($app->request->post('tool_set')) : 'essentials',
        ])]));
        // sending the consent ends with a redirect to the app – CSP form-action must allow it (admin.php)
        $target = parse_url((string) $pending['redirect_uri']);
        $origin = ($target['scheme'] ?? '') . '://' . ($target['host'] ?? '') . (isset($target['port']) ? ':' . $target['port'] : '');

        return new Response($page->body, $passwordError !== null ? 403 : $page->status, $page->headers + ['X-Kaleta-Form-Action' => $origin]);
    }

    /**
     * 3.46 (N158, owner decision 7): an e-mail to the account when an application connects to it for the first time – who,
     * where it returns and with which access, and what to do when it was not the owner. One message per new application of
     * the account; reconnecting one it already has sends none.
     */
    private function noticeOfNewConnection(string $name, string $host, string $access): void
    {
        $app = $this->app;
        $user = $app->auth()->user();
        if ($user === null || (string) $user['email'] === '') {
            return;
        }
        $site = $app->settings()->get('site_name');
        $language = (string) ($user['jazyk'] ?? '') !== '' ? (string) $user['jazyk'] : \Kaleta\Core\Language::defaults($app->settings());
        [$subject, $text] = \Kaleta\Core\Language::runWith($language, fn (): array => [
            t('A new application was connected to your account') . ' – ' . $site,
            t('Hello,') . "\n\n" . t('the application %s (%s) was connected with the access “%s” to the account %s in the administration of %s.', mb_substr($name, 0, 100), $host, t(\Kaleta\Front\OAuth::ACCESS_LABELS[$access] ?? $access), (string) $user['user'], $site)
                . "\n\n" . t('If you did not connect it, disconnect it in My account → Connected applications and change your password – someone else may be using your account.'),
        ], 'admin-');
        \Kaleta\Core\Mail::send($app->settings(), (string) $user['email'], $subject, $text);
    }

    /**
     * 3.35, 3.46: why approving a new connection is refused now – null when the person proved who they are within
     * Auth::VERIFIED_WINDOW or typed the right current password into the consent form (Auth::confirmPassword: the
     * sign-in's counter and lock).
     */
    private static function connectRefusal(\Kaleta\Core\Auth $auth): ?string
    {
        // 3.35 review M2: Auth::freshProof – any proof within the window or the current password; an account that signs in
        // with a passkey only needs the strong proof (a passkey or backup-code step, or "Confirm with your passkey") on
        // every host – a right password typed elsewhere (verified_at) does not count for it
        return match ($auth->freshProof(is_string($_POST['soucasne'] ?? null) ? $_POST['soucasne'] : '', 'recent')) {
            'ok' => null,
            'passkey' => self::CONNECT_PASSKEY, // an account that signs in with a passkey only confirms with it, never with a password
            'locked' => \Kaleta\Core\Auth::CONFIRM_LOCKED,
            default => self::CONNECT_PASSWORD,
        };
    }

    /** 3.35 review L1: the warning on every admin page while the escape hatch is in config.php. */
    public const string ESCAPE_HATCH_WARNING = 'Passkey sign-in rules are switched off: %s is in config.php, so passwords sign in without passkeys – administrators too. Register a passkey again in My account and then remove the line from config.php.';

    /** 3.46 (N158): the answer when an account that signs in with a passkey only approves a connection without a fresh proof. */
    public const string CONNECT_PASSKEY = 'Connecting an application needs a recent confirmation that it is you – confirm with your passkey to allow it.';

    /** 3.35: the answers of a passkey confirmation that did not succeed. */
    public const string PASSKEY_CONFIRM_FAILED = 'The passkey did not confirm it. Try again.';

    public const string PASSKEY_CONFIRM_LOCKED = 'Too many failed attempts in a row – confirming is locked for 15 minutes. You stay signed in; nothing was changed.';

    /** 3.46 (N158): the answer when a connection is approved without a fresh proof. */
    public const string CONNECT_PASSWORD = 'Connecting an application needs a recent confirmation that it is you – enter your current password to allow it. An account without a password signs in again and then starts connecting again in the application.';
}
