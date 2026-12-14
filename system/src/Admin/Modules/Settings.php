<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\HoursActions;
use Kaleta\Admin\SettingsForm;
use Kaleta\Admin\SystemStatusActions;
use Kaleta\Core\Updater;
use Kaleta\Core\Response;
use Kaleta\Core\Backup;

/**
 * Site settings (table ka_nastaveni) split into tabs.
 * Each tab has a template views/admin/settings/<tab>.php and a list of fields with a type - the values are cleaned by it.
 */
class Settings extends SettingsForm
{
    use HoursActions;
    use SystemStatusActions;

    public const string IDENT = 'settings';
    public const string NAME = 'Settings';
    public const string GROUP = 'Administration';
    public const string ICON = 'nastaveni';
    public const bool ADMIN_ONLY = true;

    /** Tabs that became screens of their own in 3.2: the old address leads there, a form posted to the old tab still saves. */
    public const array MOVED_TABS = ['company' => 'business', 'health' => 'status'];

    /**
     * 3.23 (C12): General is split into General, Languages, Security and Agency; the console tab (C8) is the last one and
     * shows only when an agency is named or the site is paired (visibleTabs). Every setting key and POST field stays.
     */
    public const array TABS = [
        'general' => 'General', 'sections' => 'Settings of sections', 'languages' => 'Languages', 'company' => 'Company', 'seo' => 'SEO and GEO',
        'analytics' => 'Analytics', 'cookies' => 'Privacy and cookies', 'mail' => 'Mail', 'reports' => 'Reports', 'webhooks' => 'Webhooks', 'backups' => 'Backups and updates',
        'security' => 'Security', 'firewall' => 'Firewall', 'agency' => 'Agency', 'console' => 'Reporting to a console', 'health' => 'System status',
    ];

    public const array SOCIAL_NETWORKS = ['social_facebook' => 'Facebook', 'social_instagram' => 'Instagram', 'social_x' => 'X (Twitter)', 'social_youtube' => 'YouTube', 'social_linkedin' => 'LinkedIn'];

    /**
     * The tabs in the Settings navigation (3.23, C8): without the screens of their own; the console tab only once an agency
     * is named on the Agency tab or the site reports to a console – an active pairing is never hidden. The address of a tab
     * left out still opens it.
     *
     * @return array<string, string>
     */
    public static function visibleTabs(\Kaleta\Core\Settings $settings): array
    {
        $tabs = array_diff_key(self::TABS, self::MOVED_TABS);
        if (trim($settings->get('agency_name')) === '' && $settings->get('fleet_console_url') === '' && !\Kaleta\Fleet\Link::isPaired($settings)) {
            unset($tabs['console']);
        }

        return $tabs;
    }

    /**
     * The admin query of the Settings tab that has a setting, with the field as the fragment (N323-3: Media → Used in) –
     * module=settings&tab=agency#agency_logo, module=business#company_logo for a tab that became a screen of its own; a key
     * of no Settings tab (Site appearance, Claude settings, internal values) gives plain module=settings.
     */
    public static function fieldUrl(string $key): string
    {
        $base = ($m = \Kaleta\Core\Language::settingKey($key, \Kaleta\Core\Settings::keysWith('per_language'))) !== null ? $m[0] : $key;
        foreach (\Kaleta\Core\Settings::fields() as $tab => $fields) {
            if (isset($fields[$base]) && isset(self::TABS[$tab])) {
                return (isset(self::MOVED_TABS[$tab]) ? 'module=' . self::MOVED_TABS[$tab] : 'module=settings&tab=' . $tab) . '#' . rawurlencode($key);
            }
        }

        return 'module=settings';
    }

    /**
     * The fields that left General in 3.23 (C12): element id => their tab. A link of 3.22 or older to
     * tab=general#additional_languages (a bookmark, a note) is taken on to the right tab by image/admin.js.
     *
     * @return array<string, string>
     */
    public static function movedFields(\Kaleta\Core\Settings $settings): array
    {
        $moved = [];
        foreach (['languages', 'security', 'agency'] as $tab) {
            $moved += array_fill_keys(array_keys(\Kaleta\Core\Settings::fields()[$tab]), $tab);
        }
        foreach (\Kaleta\Core\Language::additional($settings) as $language) {
            $moved += ['nazev_webu_' . $language => 'languages', 'popis_webu_' . $language => 'languages'];
        }

        return $moved;
    }

    /** The old addresses of the tabs that became screens of their own lead there (3.2); every other tab is the shared form. */
    protected function actionList(): Response
    {
        if ($this->request->get('tab') === 'extensions') {
            return Response::redirect($this->app->url('admin.php?module=extensions')); // Extensions have their own menu item
        }
        if (isset(self::MOVED_TABS[$this->request->get('tab')])) {
            return Response::redirect($this->app->url('admin.php?module=' . self::MOVED_TABS[$this->request->get('tab')]));
        }

        return parent::actionList();
    }

    /**
     * A new time zone (3.12, docs/design/4.0-data-model.md §6, Core\TimeZoneConversion): the screen asks whether the saved
     * moments move to the new zone's clock ("Convert saved dates") or stay as written ("Keep their clock time"); the POST
     * sets the zone, writes the change log and converts the first batches at once – the background job finishes the rest.
     */
    protected function actionTimeZone(): Response
    {
        $settings = $this->app->settings();
        $from = $settings->get('time_zone');
        $to = $this->request->isPost() ? $this->request->post('zone') : $this->request->get('zone');
        if (static::IDENT !== 'settings' || $to === $from || !in_array($to, \DateTimeZone::listIdentifiers(), true)) {
            return $this->back('', '', ['tab' => 'general']);
        }
        if (\Kaleta\Core\TimeZoneConversion::running($this->db) !== null) {
            return $this->back(t('Saved dates are still being converted after the last time zone change. Change the zone again when that has finished.'), '', ['tab' => 'general'], 'chyba');
        }
        if (!$this->request->isPost()) {
            return $this->view('time_zone', 'Time zone', ['from' => $from, 'to' => $to]);
        }
        if (!in_array($this->request->post('choice'), ['convert', 'keep'], true)) {
            return $this->back('', 'time_zone', ['zone' => $to]);
        }
        $convert = $this->request->post('choice') === 'convert';
        try {
            // 3.12.1 (N312-1): the zone changes only while it is still $from, under a lock, together with the start – a
            // second click or tab finds the new zone and changes nothing
            $started = \Kaleta\Core\TimeZoneConversion::begin($this->db, $settings, $from, $to, $convert, $this->app->auth()->id() ?: null);
        } catch (\Throwable $e) {
            return $this->back(t('The time zone could not be changed: %s', $e->getMessage()), '', ['tab' => 'general'], 'chyba');
        }
        if ($started === null) {
            return $this->back(t('The time zone was not changed: it has just been changed in another window, or saved dates are still being converted.'), '', ['tab' => 'general'], 'chyba');
        }
        $this->app->applyTimezone(); // the rest of this request (the change log, the messages) runs on the new clock
        // 4.0.9: interviews keep their clock time either way, so an applicant's calendar entry now names another moment.
        // 4.0.10: the zone has changed by now – a failure here must not leave it without its change-log line and batches
        try {
            $interviews = \Kaleta\Core\Interviews::afterZoneChange($this->app, $from, $to);
            // with Applications off the interviews still get their new version, only the message is left out
            $retell = $interviews > 0 && \Kaleta\Core\Extensions::isEnabled($settings, \Kaleta\Core\Applications::EXTENSION) ? ' ' . t('Interviews to announce again: %d. Write to the applicant on each sends the corrected calendar entry.', $interviews) : '';
        } catch (\Throwable $e) {
            error_log('Kaleta: interviews after the time zone change: ' . $e->getMessage());
            $failed = t('Interviews were not checked after the time zone change – announce the changed interviews again yourself.');
            \Kaleta\Core\Events::record($this->db, 'interviews.zone_failed', 'warning', $failed, ['from' => $from, 'to' => $to, 'error' => $e::class]);
            $retell = ' ' . $failed; // the person who changed the zone is told at once, not only in System status
        }
        if (!$convert) {
            \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'time_zone', $from . ' → ' . $to . ': saved dates keep their clock time');

            return $this->back(t('The time zone is now %s. Dates already saved keep their clock time.', $to) . $retell, '', ['tab' => 'general']);
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'time_zone', $from . ' → ' . $to . ': converting saved dates');
        // a larger site: the first batches right away, under the background jobs' lock, so no job writes into a table
        // half converted; a failing table is skipped and reported, never an error page (N312-2)
        $state = null;
        if ((int) $this->db->value('SELECT GET_LOCK(?, 10)', [\Kaleta\Core\Scheduler::lockName($this->db)]) === 1) {
            try {
                $state = \Kaleta\Core\TimeZoneConversion::run($this->db, 8.0)
                    ?? \Kaleta\Core\TimeZoneConversion::state($this->db, $started, $from, $to); // converted at once in begin()
            } catch (\Throwable) {
                $state = null; // the background job continues it
            } finally {
                $this->db->value('SELECT RELEASE_LOCK(?)', [\Kaleta\Core\Scheduler::lockName($this->db)]);
            }
        }
        if ($state !== null && ($state['finished_now'] || ($state['done'] && $state['id'] === $started))) { // finished now, or at once in begin()
            \Kaleta\Core\TimeZoneConversion::logFinished($this->app, $state);
        }

        return $this->back(($state !== null && $state['done']
            ? t('The time zone is now %s. Saved dates were converted: %d values in %d tables.', $to, $state['values'], $state['tables'])
                . ($state['out_of_range'] + count($state['failed']) > 0 ? ' ' . t('Some were left as they were – see the time zone below and System status.') : '')
            : t('The time zone is now %s. Saved dates are being converted in the background – the progress is under the time zone below.', $to)) . $retell, '', ['tab' => 'general']);
    }

    /**
     * 3.48 B (U40): a shorter retention period, confirmed on its own screen the way the time zone is. The GET carries the
     * proposed numbers in the address (numbers only, never a session); the screen lists each change, its consequences
     * (bookings follow the enquiries, a job period that inherits them) and how many records are past the new limit today.
     * The POST validates the values again against Core\Retention::PERIODS (the range, the floor – a value outside is refused,
     * never clamped), compares them with what is stored now and saves; every shortened period goes to the change log.
     */
    protected function actionRetention(): Response
    {
        if (static::IDENT !== 'settings') {
            return $this->back();
        }
        $settings = $this->app->settings();
        [$proposed, $invalid] = \Kaleta\Core\Retention::parse($this->request->isPost() ? $_POST : $_GET);
        if ($invalid !== []) {
            return $this->back(t('The retention periods were not changed: a value is outside its range (%s).', implode(', ', $invalid)), '', ['tab' => 'cookies'], 'chyba');
        }
        $changes = \Kaleta\Core\Retention::changes($settings, $proposed);
        if ($proposed === [] || $changes === []) {
            return $this->back($this->request->isPost() ? t('Nothing to change – the retention periods are as proposed.') : '', '', ['tab' => 'cookies']);
        }
        if (!$this->request->isPost()) {
            $past = [];
            foreach ($changes as $change) {
                if ($change['harsher'] && $change['key'] !== 'enquiries_expiry') {
                    $past[$change['key']] = \Kaleta\Core\Retention::pastLimit($this->db, $settings, $change['key'], (int) $change['to']);
                }
            }

            return $this->view('retention_confirm', 'Shorter retention', ['proposed' => $proposed, 'changes' => $changes, 'past' => $past]);
        }
        if ($this->request->post('choice') !== 'apply') {
            return $this->back(t('The retention periods were not changed.'), '', ['tab' => 'cookies']);
        }
        foreach ($proposed as $key => $value) {
            $settings->set($key, $value);
        }
        foreach ($changes as $change) {
            if ($change['harsher'] && !$change['consequence']) {
                \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'retention', \Kaleta\Core\Retention::changeLine($change));
            }
        }
        if (isset($proposed['applications_months'])) {
            \Kaleta\Core\ApplicationRetention::confirmRetention($this->app); // the administrator saw the period of applications on this screen
        }

        return $this->back(t('The shorter retention is saved. The daily clean-up applies it to the data already stored.'), '', ['tab' => 'cookies']);
    }

    protected function actionBackup(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        try {
            $file = Backup::create($this->db);
        } catch (\Throwable $e) {
            return $this->back(t('The backup could not be created: %s', t($e->getMessage())), '', ['tab' => 'backups'], 'chyba');
        }
        $remote = \Kaleta\Core\RemoteBackup::upload($this->app->settings(), (string) Backup::path($file));
        // 3.28: a database copy that waits for the recovery key does not hold up the media (the site's public files)
        $paused = $remote !== null && \Kaleta\Core\RemoteBackup::paused($this->app->settings());
        if ($remote !== null && !$paused) {
            \Kaleta\Core\ChangeLog::changedAnyway(); // the backup exists, only its copy failed: it is logged (3.23.1)
            return $this->back(t('Backup %s is ready, but the off-site copy could not be uploaded: %s', $file, t($remote)), '', ['tab' => 'backups'], 'chyba');
        }
        // the media go along (only new and changed files); what does not fit in this request continues in the background
        // 4.0.4: files given up before are tried again here; a media file that fails does not hold up the private ones (3.46,
        // N165: each encrypted under the recovery key, only new and changed ones)
        $media = \Kaleta\Core\RemoteBackup::syncMedia($this->app->settings(), 20, true);
        $private = \Kaleta\Core\RemoteBackup::syncPrivate($this->app->settings(), 20, true);
        if ($media !== null) {
            \Kaleta\Core\ChangeLog::changedAnyway();
            return $this->back(t('Backup %s is ready, but the media could not be copied: %s', $file, t($media)), '', ['tab' => 'backups'], 'chyba');
        }
        if ($private !== null) {
            \Kaleta\Core\ChangeLog::changedAnyway();
            return $this->back(t('Backup %s is ready, but the private files could not be copied: %s', $file, t($private)), '', ['tab' => 'backups'], 'chyba');
        }
        if ($paused) {
            \Kaleta\Core\ChangeLog::changedAnyway();
            return $this->back(t('Backup %s is ready, but the off-site copy could not be uploaded: %s', $file, (string) $remote), '', ['tab' => 'backups'], 'chyba');
        }

        return $this->back(t('Backup %s is ready.', $file), '', ['tab' => 'backups']);
    }

    /**
     * 3.46 (I39): a backup holds every account and key of the site, so it goes out only on a POST – with the form token and,
     * as every POST of Settings, a recent proof of the administrator (Admin\FreshProof). A link, a GET or a script on the
     * public site in the administrator's browser gets nothing.
     */
    protected function actionDownloadBackup(): Response
    {
        if (Backup::refusedInDemo()) {
            return $this->error(\Kaleta\Core\Demo::refusal(), 403);
        }
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $path = Backup::path($this->request->post('soubor'));
        if ($path === null) {
            return $this->error('Backup does not exist.', 404);
        }
        // a backup holds every account and key of the site: who downloaded which one is in the change log (3.15, N42)
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'backup downloaded', basename($path));
        $this->sendFile($path, basename($path)); // streamed: a large backup does not have to fit in memory
    }

    /**
     * Moves the encryption key out of the database (3.15, N42, Core\Vault::move): into config.php, the stored secrets and
     * reports encrypted again in one transaction. When config.php cannot be written, the line to add is shown once – on
     * this page only, never in a message kept in the session, a log or the change log.
     */
    protected function actionVaultMove(): Response
    {
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $result = \Kaleta\Core\Vault::move($this->app);

        return match ($result['status']) {
            'moved' => $this->back(t('The encryption key is now in config.php and the stored secrets and reports are encrypted with it (%d values).', $result['count'] ?? 0)
                . ' ' . t('Backups made before the move still hold the old key with the data – delete them, or keep them as safe as config.php.'), '', ['tab' => 'backups']),
            'line' => $this->view('vault_line', 'Encryption key', ['line' => $result['line'] ?? '']),
            'already' => $this->back(t('The encryption key is already in config.php.'), '', ['tab' => 'backups']),
            'missing' => $this->back(\Kaleta\Core\Vault::describe('missing'), '', ['tab' => 'backups'], 'chyba'),
            default => $this->back(t('The move failed and nothing has changed in the database: %s', (string) ($result['error'] ?? '')), '', ['tab' => 'backups'], 'chyba'),
        };
    }

    /**
     * 3.28 (D-W12, Core\RecoveryKey): the recovery key of the encrypted off-site backups, shown on a page of its own – made
     * when the site has none yet. Only while its saving has not been confirmed; afterwards the administration never shows
     * it again (a lost key = a new one). The key is never written to a log, the change log, an event or the session.
     */
    protected function actionBackupKey(): Response
    {
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $settings = $this->app->settings();
        if (\Kaleta\Core\RecoveryKey::state($settings) === 'confirmed') {
            return $this->back(t('The recovery key has been saved already, so it is not shown again. If it is lost, make a new one.'), '', ['tab' => 'backups'], 'chyba');
        }
        try {
            $new = \Kaleta\Core\RecoveryKey::load() === null;
            $key = \Kaleta\Core\RecoveryKey::ensure();
        } catch (\Throwable $e) {
            return $this->back($e->getMessage(), '', ['tab' => 'backups'], 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', $new ? 'recovery key created' : 'recovery key shown', 'id ' . \Kaleta\Core\BackupEncryption::keyId($key));

        return $this->view('backup_key', 'Recovery key', ['key' => \Kaleta\Core\RecoveryKey::format($key)]);
    }

    /** 3.28: the recovery key as a text file – only while its saving has not been confirmed (actionBackupKey). */
    protected function actionBackupKeyDownload(): Response
    {
        $key = \Kaleta\Core\RecoveryKey::load();
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin() || $key === null || \Kaleta\Core\RecoveryKey::state($this->app->settings()) === 'confirmed') {
            return $this->back('', '', ['tab' => 'backups']);
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'recovery key downloaded', 'id ' . \Kaleta\Core\BackupEncryption::keyId($key));
        $host = (string) preg_replace('/[^a-z0-9.-]+/', '-', strtolower((string) parse_url($this->app->request->origin(), PHP_URL_HOST)));

        return new Response(\Kaleta\Core\RecoveryKey::document($key, $this->app->request->origin() . $this->app->url('')), 200, [
            'Content-Type' => 'text/plain; charset=utf-8', 'Content-Disposition' => 'attachment; filename="kaleta-recovery-key-' . trim($host, '-') . '.txt"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** 3.28: the administrator has saved the recovery key – off-site copies start with the next backup. */
    protected function actionBackupKeyConfirm(): Response
    {
        $key = \Kaleta\Core\RecoveryKey::load();
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin() || $key === null) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        if (!$this->request->postBool('saved')) {
            return $this->back(t('Tick that you have saved the recovery key – off-site copies start only then.'), '', ['tab' => 'backups'], 'chyba');
        }
        \Kaleta\Core\RecoveryKey::confirm($this->app->settings(), $key);
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'recovery key confirmed', 'id ' . \Kaleta\Core\BackupEncryption::keyId($key));

        return $this->back(t('The recovery key is saved. From the next backup on, the off-site copies are encrypted with it – click “Create backup now” to send one right away.'), '', ['tab' => 'backups']);
    }

    /**
     * 3.28: a new recovery key (the old one was lost or got out). Off-site copies wait until it is saved; the copies already
     * uploaded still need the old key.
     */
    protected function actionBackupKeyNew(): Response
    {
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        try {
            $key = \Kaleta\Core\RecoveryKey::create();
        } catch (\Throwable $e) {
            return $this->back($e->getMessage(), '', ['tab' => 'backups'], 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'new recovery key', 'id ' . \Kaleta\Core\BackupEncryption::keyId($key));

        return $this->view('backup_key', 'Recovery key', ['key' => \Kaleta\Core\RecoveryKey::format($key)]);
    }

    /**
     * 3.28: puts back a recovery key the administrator kept – the site lost its key file (another server, a restored
     * database). Accepted only when it is the key this database confirmed; then the off-site copies go on with it.
     */
    protected function actionBackupKeyUse(): Response
    {
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $key = \Kaleta\Core\RecoveryKey::parse($this->request->post('recovery_key'));
        $settings = $this->app->settings();
        if ($key === null) {
            return $this->back(t('That is not a recovery key – it starts with KBK1 and has 13 groups of four characters after it. Copy it again in full.'), '', ['tab' => 'backups'], 'chyba');
        }
        if (!hash_equals(\Kaleta\Core\RecoveryKey::confirmedId($settings), \Kaleta\Core\BackupEncryption::keyId($key))) {
            return $this->back(t('This recovery key is not the one this site confirmed. Nothing has changed – make a new key if the old one is lost.'), '', ['tab' => 'backups'], 'chyba');
        }
        try {
            \Kaleta\Core\RecoveryKey::save($key);
        } catch (\Throwable $e) {
            return $this->back($e->getMessage(), '', ['tab' => 'backups'], 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'recovery key put back', 'id ' . \Kaleta\Core\BackupEncryption::keyId($key));

        return $this->back(t('The recovery key is back in place – the off-site copies go on with it.'), '', ['tab' => 'backups']);
    }

    /**
     * 3.19.1 (N84): a new signing key (secret_key) – every shared preview link and everything else signed with the old
     * key stops working at once (the confirmation in the Backups tab lists what). Core\SigningKey::rotate does it and keeps
     * the stored secrets readable while the encryption key is still in the database.
     */
    protected function actionNewSigningKey(): Response
    {
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $result = \Kaleta\Core\SigningKey::rotate($this->app);
        if ($result['status'] !== 'rotated') {
            return $this->back(match ($result['status']) {
                'vault' => \Kaleta\Core\Vault::describe(\Kaleta\Core\Vault::state($this->app->settings())) . ' ' . t('Until then a new signing key cannot be made.'),
                // 3.34 second review N10: CV lists held under the key in the database would not open after a new key
                'held' => t('Some CVs of job applications are still encrypted with the key in the database (sealed while the key of config.php was missing) and could not be encrypted again – a new signing key would make them unreadable. Nothing has changed.'),
                default => t('A new signing key could not be made and nothing has changed: %s', (string) ($result['error'] ?? '')),
            }, '', ['tab' => 'backups'], 'chyba');
        }

        return $this->back(t('A new signing key is in place. Every shared preview link and every other link signed with the old key has stopped working.'), '', ['tab' => 'backups']);
    }

    protected function actionDeleteBackup(): Response
    {
        $path = Backup::path($this->request->post('soubor'));
        if ($this->request->isPost() && $path !== null && !Backup::refusedInDemo()) {
            unlink($path);
            // 3.19.1 (N82): which backup went, and who deleted it – also the safety backup made before a restore
            \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'backup deleted', basename($path));
            \Kaleta\Core\Events::record($this->db, 'backup.deleted', 'info', t('Backup %s was deleted.', basename($path)), ['file' => basename($path), 'user' => (int) ($this->app->auth()->user()['idu'] ?? 0)]);
        }

        return $this->back('Backup deleted.', '', ['tab' => 'backups']);
    }

    /** Pairs the site with a fleet console (2.9, Fleet\Link) – the pairing key comes from the console. */
    protected function actionFleetPair(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'console']);
        }
        try {
            \Kaleta\Fleet\Link::pair($this->app, $this->request->post('pairing_key'), $this->request->postBool('fleet_updates'));
        } catch (\RuntimeException $e) {
            return $this->back($e->getMessage(), '', ['tab' => 'console'], 'chyba');
        }

        return $this->back('The site is paired with the console and has sent its first report.', '', ['tab' => 'console']);
    }

    protected function actionFleetSend(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'console']);
        }
        try {
            \Kaleta\Fleet\Link::send($this->app, true); // 3.26.1: and the uptime days asked again
        } catch (\RuntimeException $e) {
            return $this->back($e->getMessage(), '', ['tab' => 'console'], 'chyba');
        }

        return $this->back('The report has been sent to the console.', '', ['tab' => 'console']);
    }

    protected function actionFleetUpdates(): Response
    {
        if ($this->request->isPost()) {
            \Kaleta\Fleet\Link::setManageUpdates($this->app, $this->request->postBool('fleet_updates'));
        }

        return $this->back('The choice about updates is saved.', '', ['tab' => 'console']);
    }

    protected function actionFleetUnpair(): Response
    {
        if ($this->request->isPost()) {
            \Kaleta\Fleet\Link::unpair($this->app);
        }

        return $this->back('The site no longer reports to the console.', '', ['tab' => 'console']);
    }

    /** Opt in to (or out of) the console's shared design kit (2.16, Fleet\Kit) – it arrives as drafts with the next report. */
    protected function actionFleetKit(): Response
    {
        if ($this->request->isPost()) {
            $on = $this->request->postBool('fleet_kit');
            $this->app->settings()->set('fleet_kit', $on ? '1' : '0');
            \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'fleet_kit', $on ? 'on' : 'off');
        }

        return $this->back('The choice about the shared kit is saved.', '', ['tab' => 'console']);
    }

    /** 3.16: whether the heartbeat carries the titles of Ask Claude requests (Fleet\Heartbeat) – the console's inbox across sites. */
    protected function actionFleetTitles(): Response
    {
        if ($this->request->isPost()) {
            $on = $this->request->postBool('fleet_request_titles');
            $this->app->settings()->set('fleet_request_titles', $on ? '1' : '0');
            \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'fleet_request_titles', $on ? 'on' : 'off');
        }

        return $this->back('The choice about request titles is saved.', '', ['tab' => 'console']);
    }

    protected function actionFirewallUnblock(): Response
    {
        if ($this->request->isPost()) {
            $this->db->run('DELETE FROM {firewall_blocks} WHERE ip = ?', [mb_substr($this->request->post('ip'), 0, 45)]);
        }

        return $this->back('The address is no longer blocked.', '', ['tab' => 'firewall']);
    }

    /** Restoring the database from a backup; right before it, a safety backup of the current state is created. */
    protected function actionRestoreBackup(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        // 3.28 (D-W12): an encrypted off-site copy needs the recovery key – the one entered here, or this site's own; a key
        // that does not belong to the backup stops here, before a safety backup or anything else is made
        $file = $this->request->post('soubor');
        $entered = trim($this->request->post('recovery_key')) !== '' ? \Kaleta\Core\RecoveryKey::parse($this->request->post('recovery_key')) : null;
        if (Backup::encrypted($file) && ($path = Backup::path($file)) !== null) {
            if (trim($this->request->post('recovery_key')) !== '' && $entered === null) {
                return $this->back(t('That is not a recovery key – it starts with KBK1 and has 13 groups of four characters after it. Copy it again in full.'), '', ['tab' => 'backups'], 'chyba');
            }
            $key = $entered ?? \Kaleta\Core\RecoveryKey::load();
            try {
                if ($key === null) {
                    throw new \RuntimeException(t('This backup is encrypted. Enter the recovery key of the site it comes from, then click Restore again. Nothing was restored.'));
                }
                if (!hash_equals(\Kaleta\Core\BackupEncryption::inspect($path)['key_id'], \Kaleta\Core\BackupEncryption::keyId($key))) {
                    throw new \RuntimeException(t('The recovery key does not belong to this backup – check that it was copied in full, or use the key of the site the backup comes from. Nothing was restored.'));
                }
            } catch (\RuntimeException $e) {
                return $this->back(t('The restore failed: %s', $e->getMessage()), '', ['tab' => 'backups'], 'chyba');
            }
        }
        // 3.31.1: the backup being restored is held out of the rotation (also from a backup cron makes meanwhile), the safety
        // backup does not rotate, and the rotation runs only once the restore is over – before, the safety backup could delete
        // the very copy about to be restored (an older uploaded .enc, or the oldest of the ten)
        $hold = Backup::hold($file);
        try {
            return $this->restoreHeld($file, $entered, $key ?? null);
        } finally {
            Backup::release($file, $hold);
            Backup::prune([$file]);
        }
    }

    /** The restore itself (actionRestoreBackup, with the backup held out of the rotation). */
    private function restoreHeld(string $file, ?string $entered, ?string $key): Response
    {
        // 3.46 review M2: one restore at a time, and the lock tells every other request that one is under way
        if (!\Kaleta\Core\RestoreLedger::lock($this->db)) {
            return $this->back(t('Another restore is under way. Wait for it to finish, then try again. Nothing was restored.'), '', ['tab' => 'backups'], 'chyba');
        }
        try {
            return $this->restoreLocked($file, $entered, $key);
        } finally {
            \Kaleta\Core\RestoreLedger::unlock($this->db);
        }
    }

    /** restoreHeld() under the restore lock. */
    private function restoreLocked(string $file, ?string $entered, ?string $key): Response
    {
        $ledger = \Kaleta\Core\RestoreLedger::class;
        $madeAt = $ledger::backupTime($file);
        try {
            // 3.46 (N156): the state of today, put back over the restored tables afterwards – review M2: written to a file before
            // a table changes, so a request that dies in the middle leaves it for the next request to finish
            $today = $ledger::capture($this->db, $madeAt, (int) ($this->app->auth()->user()['idu'] ?? 0), \Kaleta\Core\OffsiteRestore::fetched($file));
            $safetyBackup = Backup::create($this->db, 'predobnovou', false);
            $ledger::begin($today, $file, $safetyBackup, $madeAt);
            $statementCount = Backup::restore($this->db, $file, Backup::encrypted($file) ? $key : null);
            $madeAt = $ledger::backupTime($file, Backup::$restoredMadeAt); // review L8: the first line of the restored file too
            $ledger::restored($madeAt);
        } catch (\Throwable $e) {
            if (isset($safetyBackup) && $e instanceof \RuntimeException && $e->getCode() === Backup::UNTOUCHED) {
                // 3.28 (N328-2): an encrypted backup refused before a statement ran (a damaged or cut-off file) – the database never
                // changed, so it is not "reverted" (a whole restore for nothing), and the needless safety backup goes
                $ledger::end();
                @unlink((string) Backup::path($safetyBackup));

                return $this->back(t('The restore failed: %s', $e->getMessage()), '', ['tab' => 'backups'], 'chyba');
            }
            $reverted = false;
            if (isset($safetyBackup)) {
                // failure in the middle of the restore: the database returns by itself to the state before the restore
                try {
                    Backup::restore($this->db, $safetyBackup);
                    $reverted = true;
                } catch (\Throwable) {
                    // the revert failed – the administrator runs it manually from the backup $safetyBackup
                }
            }
            if ($reverted || !isset($today)) {
                $ledger::end(); // today's state is back (or nothing changed) – nothing for a later request to put back
            }
            \Kaleta\Core\PageCache::clear();

            return $this->back(t('The restore failed: %s', t($e->getMessage())) . ' ' . ($reverted ? t('The database is back in its state before the restore.') : (isset($safetyBackup) ? t('The state before the restore is in backup %s – please restore it.', $safetyBackup) : '')), '', ['tab' => 'backups'], 'chyba');
        }
        \Kaleta\Core\PageCache::clear();
        // 3.19.1 (N82): the restore replaced the change log and the events with the backup's copies – the record of the
        // restore itself is written now, into the restored database, so it is not lost with the rest
        $file = (string) basename((string) Backup::path($file));
        // 3.46 review M2: what a restore must never bring back is put back first – the queues, the sign-in state, the rights,
        // the signing key, the newsletters – then an older backup is brought up to this version, then the rest (the people)
        $first = $ledger::reapplyFirst($this->app, $today, $file);
        $ledger::migrate($this->app);
        $kept = $ledger::merge($first, $ledger::reapplyAfter($this->app, $today, $madeAt));
        $ledger::reportFailed($this->db, $kept);
        $ledger::end();
        // 3.28: restored with a recovery key entered here – on a new server (no key of its own) or when it is the key the
        // restored database confirmed, it becomes this site's key, so the off-site copies go on with the key the owner keeps
        if ($entered !== null && Backup::encrypted($file) && (\Kaleta\Core\RecoveryKey::load() === null
            || hash_equals(self::restoredKeyId($this->db), \Kaleta\Core\BackupEncryption::keyId($entered)))) {
            try {
                \Kaleta\Core\RecoveryKey::save($entered);
            } catch (\Throwable) {
                // the restore stands; the Backups tab asks for the key again
            }
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'backup restored', $file . ' (safety backup: ' . $safetyBackup . ')');
        \Kaleta\Core\Events::record($this->db, 'backup.restored', 'warning', t('The database was restored from backup %s; the state before the restore is in backup %s.', $file, $safetyBackup),
            ['file' => $file, 'safety_backup' => $safetyBackup, 'statements' => $statementCount, 'user' => (int) ($this->app->auth()->user()['idu'] ?? 0)] + $kept);

        return $this->back(t('The database has been restored from the backup (statements: %d). The state before the restore is saved in backup %s.', $statementCount, $safetyBackup)
            . ' ' . $ledger::summary($kept), '', ['tab' => 'backups'], !empty($kept['failed']) ? 'chyba' : 'ok');
    }

    /**
     * 3.57: the encrypted database copies in the off-site folder – this site's and other sites' (a new server restores the copy
     * of the site it replaces) – each with a button that downloads it for the restore of the Backups tab.
     */
    protected function actionRemoteList(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $settings = $this->app->settings();
        if (!\Kaleta\Core\RemoteBackup::isOn($settings)) {
            return $this->back(t('Fill in where the off-site copies go (Copy to, Server and the rest) and save the settings first.'), '', ['tab' => 'backups'], 'chyba');
        }
        try {
            $copies = \Kaleta\Core\OffsiteRestore::listBackups($settings);
        } catch (\Throwable $e) {
            return $this->back(t('The off-site copies could not be listed: %s', \Kaleta\Core\RemoteBackup::failureText($e->getMessage(), $settings)), '', ['tab' => 'backups'], 'chyba');
        }

        return $this->view('offsite', 'Restore from the off-site copy', ['copies' => $copies, 'local' => array_column(Backup::listAll(), 'soubor')]);
    }

    /**
     * 3.57: downloads one off-site database copy into storage/zalohy/ – it then waits in the list of backups, marked as an
     * uploaded copy, for the restore with the recovery key (actionRestoreBackup: the safety backup, the ledger). Nothing is
     * restored here.
     */
    protected function actionRemoteFetch(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $settings = $this->app->settings();
        if (!\Kaleta\Core\RemoteBackup::isOn($settings)) {
            return $this->back(t('Fill in where the off-site copies go (Copy to, Server and the rest) and save the settings first.'), '', ['tab' => 'backups'], 'chyba');
        }
        try {
            $file = \Kaleta\Core\OffsiteRestore::fetchBackup($settings, $this->request->post('soubor'));
        } catch (\Throwable $e) {
            return $this->back(t('The off-site copy could not be downloaded: %s', \Kaleta\Core\RemoteBackup::failureText($e->getMessage(), $settings)), '', ['tab' => 'backups'], 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'off-site copy downloaded', $file);

        return $this->back(t('The off-site copy %s is downloaded – it is in the list of backups below, marked “uploaded copy”. Enter the recovery key, then click Restore at it.', $file), '', ['tab' => 'backups']);
    }

    /**
     * 3.57: brings back the media and private files of the off-site copy that the site lacks (OffsiteRestore::restoreFiles) –
     * never overwrites or deletes a file; the page continues by itself in batches (actionRemoteFilesNext).
     */
    protected function actionRemoteFiles(): Response
    {
        return $this->filesBatch(true);
    }

    /** 3.57: the next batch of actionRemoteFiles – continues the run a proven request started (FreshProof::EXEMPT). */
    protected function actionRemoteFilesNext(): Response
    {
        return $this->filesBatch(false);
    }

    /** One batch of the files from the off-site copy, and the page with its progress or its result. */
    private function filesBatch(bool $start): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $settings = $this->app->settings();
        if (!\Kaleta\Core\RemoteBackup::isOn($settings)) {
            return $this->back(t('Fill in where the off-site copies go (Copy to, Server and the rest) and save the settings first.'), '', ['tab' => 'backups'], 'chyba');
        }
        @set_time_limit(120);
        try {
            $state = \Kaleta\Core\OffsiteRestore::restoreFiles($settings, $start);
        } catch (\Throwable $e) {
            return $this->back(t('The files could not be brought back: %s', \Kaleta\Core\RemoteBackup::failureText($e->getMessage(), $settings)), '', ['tab' => 'backups'], 'chyba');
        }
        if ($state['faze'] === 'done') {
            $counts = ['media' => (int) $state['media'], 'private' => (int) $state['private'], 'present' => (int) $state['present'], 'skipped' => (int) $state['skipped'],
                'unused' => (int) ($state['unused'] ?? 0), 'failed' => (int) $state['failed'], 'needs_key' => (int) $state['needs_key'], 'other_key' => (int) $state['other_key'],
                'incomplete' => !empty($state['incomplete']) ? 1 : 0];
            \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'files brought back from off-site copy', implode(', ', array_map(fn (string $k, int $v): string => $k . ' ' . $v, array_keys($counts), $counts)));
            \Kaleta\Core\Events::record($this->db, 'backup.files_restored', $counts['failed'] > 0 || $counts['incomplete'] > 0 ? 'warning' : 'info', t('Files were brought back from the off-site copy: %d media files, %d private files.', $counts['media'], $counts['private']),
                $counts + ['user' => (int) ($this->app->auth()->user()['idu'] ?? 0)]);
        }

        return $this->view('offsite_files', 'Bring back missing files', ['state' => $state]);
    }

    /** The id of the recovery key the database just restored had confirmed (3.28) – read fresh, the settings in memory are older. */
    private static function restoredKeyId(\Kaleta\Core\Db $db): string
    {
        try {
            $id = explode('|', (string) $db->value("SELECT hodnota FROM {nastaveni} WHERE promenna = 'backup_key_confirmed'"), 2)[0];
        } catch (\Throwable) {
            return '';
        }

        return preg_match('/^[0-9a-f]{16}$/D', $id) === 1 ? $id : '';
    }

    /**
     * 3.19.1 (N88): "nothing has changed" only when the rollback put every file back – otherwise the message says what to do.
     * 3.59 (CORE-10): only RESTORE_FAILED says so; a refused update source (SOURCE_REFUSED, before any file is written) has its
     * own code now and gets "nothing has changed" like every other failure.
     */
    private static function updateFailure(\Throwable $e): string
    {
        return $e->getCode() === Updater::RESTORE_FAILED ? t('The update failed: %s', $e->getMessage()) : t('The update failed: %s Nothing has changed on the site.', t($e->getMessage()));
    }

    /** Checks again whether a newer version is available. */
    protected function actionCheck(): Response
    {
        if ($this->request->isPost()) {
            (new Updater($this->app->settings()))->state(true);
        }

        return $this->back('', '', ['tab' => 'backups']);
    }

    /**
     * 3.10 (N310-3): forgets the remembered update information (the newest manifest of each source, Core\Updater::forgetSeen)
     * – the way out when the source really is right again after a stale or future-dated manifest. Logged in the change log.
     */
    protected function actionForgetUpdates(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        (new Updater($this->app->settings()))->forgetSeen();
        \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'forget update information');

        return $this->back(t('The update history was reset; the next check accepts any update information signed by the publisher.'), '', ['tab' => 'backups']);
    }

    /** Downloads, verifies and installs the new version. Before that it backs up the database. */
    protected function actionUpdate(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        try {
            Backup::create($this->db, 'predaktualizaci');
            // the version the administrator saw on the button (3.3.2): another one offered meanwhile is not installed
            $version = (new Updater($this->app->settings()))->install($this->app->db(), $this->request->post('verze') !== '' ? $this->request->post('verze') : null);
        } catch (\Throwable $e) {
            return $this->back(self::updateFailure($e), '', ['tab' => 'backups'], 'chyba');
        }

        return $this->back(t('The system has been updated to version %s.', $version), '', ['tab' => 'backups']); // the database is migrated during the update (2.8)
    }

    /**
     * 3.15: installs the next major version – never by itself, only here: for the version the administrator saw,
     * after they confirmed they read what changes, from the newest release of the current line, and after a fresh backup.
     */
    protected function actionUpdateMajor(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        $version = $this->request->post('verze');
        if ($version === '' || $this->request->post('precteno') !== '1') {
            return $this->back(t('Confirm that you have read what changes, then start the update again.'), '', ['tab' => 'backups'], 'chyba');
        }
        // N315-3: a fresh check of the current line must confirm this is its newest release – fails closed; 3.60 (CORE-2, NEW-4):
        // and nothing on this site may be unfinished – checked before the backup, so a refused update leaves no backup behind
        if (($blocker = Updater::majorBlocker((new Updater($this->app->settings()))->state(true), KALETA_VERSION, $this->app->settings(), $this->app->db())) !== null) {
            return $this->back($blocker, '', ['tab' => 'backups'], 'chyba');
        }
        try {
            $backup = Backup::create($this->db, 'predaktualizaci');
            $installed = (new Updater($this->app->settings(), major: true))->install($this->app->db(), $version);
        } catch (\Throwable $e) {
            return $this->back(self::updateFailure($e), '', ['tab' => 'backups'], 'chyba');
        }

        return $this->back(t('The system has been updated to version %s. The database backup from before the update is %s.', $installed, $backup), '', ['tab' => 'backups']);
    }

    /**
     * Backup of uploaded media: a ZIP of the media/ folder for download. Files are only stored, not compressed (images
     * are compressed already), so even a large library is packed quickly; the ZIP is sent in chunks and deleted after.
     * A library too large for one request belongs to the off-site copy (RemoteBackup::syncMedia) or FTP.
     */
    protected function actionMediaBackup(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'backups']);
        }
        if (!class_exists(\ZipArchive::class) || !is_dir(KALETA_ROOT . '/media')) {
            return $this->back('The zip extension is missing on the server – download the media via FTP.', '', ['tab' => 'backups'], 'chyba');
        }
        $files = [];
        foreach (\Kaleta\Core\SiteExport::mediaFiles() as $path => $size) {
            // variants for srcset and the WebP/AVIF siblings (foto.jpg.webp) can be recreated at any time - only originals go to the backup,
            // including an original uploaded as WebP (foto.webp, one extension)
            if (!preg_match('/(-1200|-nahled)\.[a-z]+$|\.[a-z0-9]+\.(webp|avif)$/i', basename($path))) {
                $files[$path] = $size;
            }
        }
        if ($files === []) {
            return $this->back('There is nothing in the media/ folder yet.', '', ['tab' => 'backups'], 'chyba');
        }
        $free = @disk_free_space(KALETA_ROOT . '/storage/cache');
        if (array_sum($files) > \Kaleta\Core\SiteExport::MAX_MEDIA || ($free !== false && array_sum($files) * 1.1 > $free)) {
            return $this->back('The media are too large to pack in one go. Turn on the off-site copy (it copies the media bit by bit) or download the media/ folder over FTP.', '', ['tab' => 'backups'], 'chyba');
        }
        @set_time_limit(300);
        $file = KALETA_ROOT . '/storage/cache/media-' . bin2hex(random_bytes(6)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::CREATE);
        foreach (array_keys($files) as $path) {
            $zip->addFile(KALETA_ROOT . '/' . $path, $path);
            $zip->setCompressionName($path, \ZipArchive::CM_STORE);
        }
        if (!$zip->close() || !is_file($file)) {
            @unlink($file);

            return $this->back('The archive could not be finished – the disk is probably full.', '', ['tab' => 'backups'], 'chyba');
        }
        register_shutdown_function(static fn () => @unlink($file));
        $this->sendFile($file, 'media-' . date('Ymd') . '.zip', 'application/zip');
    }

    /** The previous month's report as the e-mail shows it, in a new tab (2.9, Core\MonthlyReport) – the owner sees what the recipients get. */
    protected function actionReportPreview(): Response
    {
        $mail = \Kaleta\Core\MonthlyReport::compose($this->app, \Kaleta\Core\MonthlyReport::previousMonth(new \DateTimeImmutable()));

        // the e-mail's own inline styles, nothing else may run – like the newsletter preview
        return new Response($mail['html'], 200, ['Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src * data:; frame-ancestors 'self'; base-uri 'self' https: http:"]);
    }

    /**
     * Sends a month's report to the recipients right away (the public demo never gets here – Demo::blocksAdmin): the previous
     * month, or an archived one chosen in Settings → Reports (3.16).
     */
    protected function actionReportSend(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'reports']);
        }
        $month = $this->request->post('month');
        if ($month !== '' && \Kaleta\Core\ReportArchive::get($this->db, $month) === null) {
            return $this->back('This month is not in the archive.', '', ['tab' => 'reports'], 'chyba');
        }
        $start = $month !== '' ? new \DateTimeImmutable($month . '-01') : \Kaleta\Core\MonthlyReport::previousMonth(new \DateTimeImmutable());
        $sent = \Kaleta\Core\MonthlyReport::sendAndRecord($this->app, $start);

        return $sent === 0
            ? $this->back('There is nobody to send the report to – fill in the recipients, or the site e-mail on the General tab.', '', ['tab' => 'reports'], 'chyba')
            : $this->back(t('The report for %s has been handed over for delivery to %d recipient(s).', \Kaleta\Core\ReportPage::monthName($start->format('Y-m')), $sent), '', ['tab' => 'reports']);
    }

    /** One archived month as the printable page (3.16, Core\ReportPage) – GET that only renders, with its Print button. */
    protected function actionReportView(): Response
    {
        $stored = \Kaleta\Core\ReportArchive::get($this->db, $this->request->get('month'));
        if ($stored === null) {
            return $this->error('This month is not in the archive.', 404);
        }
        $stored['data'] = \Kaleta\Core\MonthlyReport::monthData($this->app, new \DateTimeImmutable($stored['month'] . '-01')); // 3.26.1: as the e-mail reads it (an older month gains its uptime)
        $html = \Kaleta\Core\ReportPage::render($this->app->view, $stored, $this->app->settings(), $this->siteAddress(), [
            'script' => $this->app->url('image/tisk.js') . '?v=' . KALETA_VERSION, 'download' => $this->url('report_download', ['month' => $stored['month']]), 'back' => $this->url('', ['tab' => 'reports'])],
            \Kaleta\Core\MonthlyReport::previousData($this->app, new \DateTimeImmutable($stored['month'] . '-01')));

        // its own inline styles and the Print button script, nothing else may run – like the door sign
        return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: https: http:; script-src 'self'; frame-ancestors 'self'; base-uri 'none'"]);
    }

    /** The same page as an HTML file to keep or attach (3.16): no toolbar, no script, the logo by its full address. */
    protected function actionReportDownload(): Response
    {
        $stored = \Kaleta\Core\ReportArchive::get($this->db, $this->request->get('month'));
        if ($stored === null) {
            return $this->error('This month is not in the archive.', 404);
        }
        $host = (string) preg_replace('/[^a-z0-9.-]+/', '-', strtolower((string) (parse_url($this->siteAddress(), PHP_URL_HOST) ?: 'site')));

        $stored['data'] = \Kaleta\Core\MonthlyReport::monthData($this->app, new \DateTimeImmutable($stored['month'] . '-01')); // 3.26.1: as the e-mail reads it (an older month gains its uptime)
        $previous = \Kaleta\Core\MonthlyReport::previousData($this->app, new \DateTimeImmutable($stored['month'] . '-01'));

        return new Response(\Kaleta\Core\ReportPage::render($this->app->view, $stored, $this->app->settings(), $this->siteAddress(), [], $previous), 200, ['Content-Type' => 'text/html; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="website-report-' . $host . '-' . $stored['month'] . '.html"', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: https: http:; frame-ancestors 'none'; base-uri 'none'"]);
    }

    /**
     * Builds an archived month again from the data still available (3.16) – the administrator's explicit choice after a
     * warning: the sources are kept 30–180 days, so a rebuilt older month can show less than the stored one.
     */
    protected function actionReportRebuild(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'reports']);
        }
        $month = $this->request->post('month');
        if (\Kaleta\Core\ReportArchive::get($this->db, $month) === null) {
            return $this->back('This month is not in the archive.', '', ['tab' => 'reports'], 'chyba');
        }
        \Kaleta\Core\ReportArchive::store($this->app, new \DateTimeImmutable($month . '-01'), true);

        return $this->back(t('The report for %s was rebuilt from the data still available.', \Kaleta\Core\ReportPage::monthName($month)), '', ['tab' => 'reports']);
    }

    /** The site address for the report's links and logo: the setting, not the Host header. */
    private function siteAddress(): string
    {
        return rtrim($this->app->settings()->get('site_url') ?: $this->app->request->origin(), '/') . rtrim($this->app->url(''), '/');
    }

    /** A test call to the webhook addresses, sent right away – the result is in the delivery log below. */
    protected function actionTestWebhook(): Response
    {
        $ids = $this->request->isPost() ? \Kaleta\Core\Webhook::test($this->app) : [];
        if ($ids === []) {
            return $this->back('First fill in and save at least one webhook address (https://).', '', ['tab' => 'webhooks'], 'chyba');
        }
        \Kaleta\Core\Webhook::processQueue($this->app->settings());
        $failed = (int) $this->db->value('SELECT COUNT(*) FROM {webhook_deliveries} WHERE id IN (' . implode(',', $ids) . ') AND delivered IS NULL');

        return $failed === 0
            ? $this->back('The test call has been delivered.', '', ['tab' => 'webhooks'])
            : $this->back('The test call was not delivered – the reason is in the delivery log. It will be retried automatically.', '', ['tab' => 'webhooks'], 'chyba');
    }

    /** Sends a failed webhook call once more. */
    protected function actionRetryWebhook(): Response
    {
        if ($this->request->isPost() && \Kaleta\Core\Webhook::retry($this->db, $this->request->postInt('id'))) {
            \Kaleta\Core\Webhook::processQueue($this->app->settings(), 1);
        }

        return $this->back('', '', ['tab' => 'webhooks']);
    }

    /** A new signing secret – the receivers must get it too, calls signed with the old one stop being accepted. */
    protected function actionNewWebhookSecret(): Response
    {
        if ($this->request->isPost()) {
            $this->app->settings()->set('webhook_secret', '', true); // a person asks for a new one (3.39 review M1)
            \Kaleta\Core\Webhook::secret($this->app->settings());
            \Kaleta\Core\ChangeLog::write($this->app, 'settings', 'new webhook secret');
        }

        return $this->back('A new secret has been created. Paste it into every receiver that checks the signature.', '', ['tab' => 'webhooks']);
    }

    /** Asks the site's own pages what cookies they set (2.14, Core\Privacy::scan) – on demand; cron repeats it daily. */
    protected function actionCookieScan(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'cookies']);
        }
        $scan = \Kaleta\Core\Privacy::scan($this->app);

        return $this->back($scan['error'] !== '' ? t('The scan could not reach the site from the server (%s). The table shows what Kaleta and the known embeds set.', $scan['error'])
            : t('Scanned %d pages: %d cookies set by the server.', $scan['pages'], count($scan['cookies'])), '', ['tab' => 'cookies'], $scan['error'] !== '' ? 'chyba' : 'ok');
    }

    /** The record of processing assembled from the configuration (2.14, Core\Privacy) – a printable page, a template to review. */
    protected function actionProcessingRecord(): Response
    {
        return $this->view('record', 'Record of processing', ['sections' => \Kaleta\Core\Privacy::processingRecord($this->app)]);
    }

    /** Creates or updates the accessibility statement as a hidden draft page from the site audit (2.14, Core\Privacy). */
    protected function actionAccessibilityStatement(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'cookies']);
        }
        $id = \Kaleta\Core\Privacy::saveStatementDraft($this->app);

        return $this->back(t('The accessibility statement is ready as a hidden page – review it, then publish it: %s', $this->app->url('admin.php?module=pages&action=builder&id=' . $id)), '', ['tab' => 'cookies']);
    }

    protected function tab(string $tab): string
    {
        return isset(self::TABS[$tab]) ? $tab : 'general';
    }
}
