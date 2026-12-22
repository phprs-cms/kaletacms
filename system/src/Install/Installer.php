<?php

declare(strict_types=1);

namespace Kaleta\Install;

use Kaleta\Core\Auth;
use Kaleta\Core\Db;
use Kaleta\Core\Migration;
use Kaleta\Core\Request;
use Kaleta\Core\Response;
use Kaleta\Core\Extensions;
use Kaleta\Core\View;
use Kaleta\Builder\Library;
use Kaleta\Builder\Build;

/**
 * Web installer: checks the server, creates the tables and the first administrator and writes config.php. Kaleta is
 * installed like WordPress – upload the files, create a database, open install.php (2.6: no Docker, no command line).
 */
final class Installer
{
    private readonly Request $request;
    private readonly View $view;

    public function __construct()
    {
        $this->request = Request::fromGlobals();
        $this->view = new View([KALETA_SYSTEM . '/views']);
    }

    /** The choice "Empty site for a move" (3.33, M2): the home page placeholder and the privacy policy skeleton, no sample pages. */
    public const string MOVE = 'move';

    /** Installation languages (= admin languages) and the default time zone we offer for them. */
    private const array TIME_ZONES = ['cs' => 'Europe/Prague', 'en' => 'Europe/London', 'de' => 'Europe/Berlin', 'es' => 'Europe/Madrid'];

    private string $language = 'cs';

    /** Form of address of German (formal | informal): the installer's texts, the first account and the site texts for visitors. */
    private string $register = 'formal';

    /** The secret part of the cron address (/tasks?token=, the older /ulohy answers too), shown on the last screen so the owner can add it to the hosting right away (2.8). */
    private string $tasksToken = '';

    /** The public cron path (3.7): tasks, or ulohy when the site holds the English word – the same helper as System status (Routes::publicSystemPath). */
    private string $cronPath = 'tasks';
    /** 3.22 (C14): what became of the .user.ini with larger upload limits (Core\UploadLimit::write). */
    private string $userIni = '';

    /** Installation language: an explicit choice (?language=, hidden form field), otherwise the first known language from the browser header. */
    private function chooseLanguage(): string
    {
        $choice = (string) ($_POST['language'] ?? $_POST['jazyk'] ?? $_GET['language'] ?? $_GET['jazyk'] ?? '');
        if (isset(self::TIME_ZONES[$choice])) {
            return $choice;
        }
        foreach (explode(',', strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''))) as $part) {
            $code = substr(trim($part), 0, 2);
            if (isset(self::TIME_ZONES[$code])) {
                return $code;
            }
        }

        return 'cs';
    }

    /** Form of address: an explicit choice (?register=, hidden form field), only in German. */
    private function chooseRegister(string $language): string
    {
        return $language === 'de' && ($_POST['register'] ?? $_GET['register'] ?? '') === 'informal' ? 'informal' : 'formal';
    }

    public function handle(): Response
    {
        if (is_file(KALETA_ROOT . '/config.php')) {
            $language = $this->chooseLanguage();
            \Kaleta\Core\Language::set($language, 'install-', $this->chooseRegister($language));

            return $this->page('done', ['alreadyInstalled' => true, 'deleted' => $this->deleteSelf(), 'fromExport' => false]);
        }

        $this->language = $this->chooseLanguage();
        $this->register = $this->chooseRegister($this->language);
        \Kaleta\Core\Language::setSiteRegister($this->register); // the sample content for visitors is written in the chosen form of address
        \Kaleta\Core\Language::set($this->language, 'install-', $this->register);
        $requirements = $this->requirements();
        $data = [
            'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_password' => '', 'db_prefix' => 'ka_',
            'nazev_webu' => t('My website'), 'user' => 'admin', 'jmeno' => '', 'email' => '',
            'casove_pasmo' => self::TIME_ZONES[$this->language], 'web' => 'firemni', 'jazyk_webu' => $this->language,
        ];
        $errors = [];
        // extensions enabled after installation: the profile "Website with enquiries" (3.48 – today's default set), after the
        // form is submitted the user's choice (Installer::chosenFeatures)
        $profile = 'enquiries';
        $extensions = Extensions::profile(null, $profile);

        if ($this->request->isPost() && !in_array(false, array_column($requirements, 'ok'), true)) {
            foreach (array_keys($data) as $key) {
                // the database password is not trimmed - it can contain spaces
                $data[$key] = $key === 'db_password' ? (string) ($_POST[$key] ?? '') : $this->request->post($key);
            }
            $data['jazyk_webu'] = isset(\Kaleta\Core\Language::AVAILABLE[$data['jazyk_webu']]) ? $data['jazyk_webu'] : $this->language;
            $profile = $this->request->post('profile');
            $extensions = self::chosenFeatures($profile, $this->request->postList('rozsireni'), $profile !== '');
            $errors = $this->install($data, (string) ($_POST['password'] ?? ''), (string) ($_POST['password2'] ?? ''), $extensions);
            if ($errors === []) {
                return $this->page('done', ['alreadyInstalled' => false, 'deleted' => $this->deleteSelf(), 'fromExport' => $data['web'] === 'export', 'forMove' => $data['web'] === self::MOVE,
                    'mcp' => in_array('claude', $extensions, true) ? $this->request->origin() . $this->request->basePath() . '/mcp' : null,
                    'cron' => '*/5 * * * * curl -s "' . $this->request->origin() . $this->request->basePath() . '/' . $this->cronPath . '?token=' . $this->tasksToken . '" > /dev/null',
                    'userIni' => $this->userIni === 'written' ? \Kaleta\Core\UploadLimit::fileName() : null]);
            }
        }

        return $this->page('form', ['requirements' => $requirements, 'data' => $data, 'errors' => $errors, 'extensions' => $extensions,
            'profile' => isset(Extensions::PROFILES[$profile]) || $profile === 'custom' ? $profile : 'enquiries']);
    }

    /**
     * The features an installation starts with (3.48, decision 3): a profile (Core\Extensions::PROFILES) → its keys;
     * "custom" → the ticked ones closed under Extensions::REQUIRES (none ticked = nothing on); no profile posted (an older
     * script) → the posted list as it is; neither → nothing. Pure.
     *
     * @param list<string> $ticked
     * @return list<string>
     */
    public static function chosenFeatures(string $profile, array $ticked, bool $profilePosted): array
    {
        $known = array_values(array_intersect($ticked, array_keys(Extensions::CATALOG)));
        if ($profilePosted && isset(Extensions::PROFILES[$profile])) {
            return Extensions::profile(null, $profile);
        }

        return $profilePosted ? Extensions::closed($known) : $known;
    }

    /**
     * After installation the installer deletes itself, so the administrator does not have to use FTP. When the hosting does
     * not allow it (file permissions), a prompt to delete it remains and the system health page keeps warning about the file.
     * In a development copy (a .git folder) it is not deleted.
     */
    private function deleteSelf(): bool
    {
        if (is_dir(KALETA_ROOT . '/.git')) {
            return false;
        }

        return !is_file(KALETA_ROOT . '/install.php') || @unlink(KALETA_ROOT . '/install.php');
    }

    /**
     * 3.57: the label and the purpose of each required extension on the installer's list (translated).
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function extensionLabels(): array
    {
        return ['pdo_mysql' => [t('pdo_mysql extension'), t('connection to a MySQL / MariaDB database')], 'mbstring' => [t('mbstring extension'), t('working with accented text (UTF-8)')],
            'sodium' => [t('sodium extension'), t('encrypting stored passwords, CVs and private files')],
            'dom' => [t('dom extension'), t('reading and cleaning the HTML of pages, news and imports')]];
    }

    /**
     * ok = false blocks the installation; varovani = a recommended extension is missing (shown, never blocking – 3.46.2).
     *
     * @return list<array{nazev:string, ok:bool, info:string, varovani?:bool}>
     */
    private function requirements(): array
    {
        $labels = self::extensionLabels();
        $write = fn (string $path): bool => is_writable(KALETA_ROOT . $path);

        return [
            ['nazev' => t('PHP %s or newer', KALETA_MIN_PHP), 'ok' => version_compare(PHP_VERSION, KALETA_MIN_PHP, '>='), 'info' => t('running') . ' ' . PHP_VERSION],
            // 3.57: the required extensions are the installed version's list (KALETA_REQUIRED_EXTENSIONS, Core\PhpExtensions) – the
            // same the updater checks for a new release; each one has its label here (unit 5300 checks it)
            ...array_map(fn (string $extension): array => ['nazev' => $labels[$extension][0] ?? $extension, 'ok' => \Kaleta\Core\PhpExtensions::loaded($extension),
                'info' => $labels[$extension][1] ?? ''], \Kaleta\Core\PhpExtensions::required()),
            ['nazev' => t('fileinfo extension'), 'ok' => true, 'varovani' => !class_exists(\finfo::class),
                'info' => class_exists(\finfo::class) ? t('recognising what uploaded files contain') : t('recommended – recognising what uploaded files contain; without it Kaleta checks file signatures itself')],
            ['nazev' => t('Write access to the root folder'), 'ok' => $write(''), 'info' => t('needed to create config.php')],
            ['nazev' => t('Write access to the storage/ folder'), 'ok' => $write('/storage/log') && $write('/storage/cache'), 'info' => t('logs and cache')],
        ];
    }

    /**
     * @param array<string, string> $d
     * @param list<string> $extensions enabled extensions
     * @return array<string, string> errors; empty array = installed
     */
    private function install(array $d, string $password, string $password2, array $extensions): array
    {
        $errors = [];
        if (!preg_match('/^[a-z][a-z0-9_]{0,15}$/D', $d['db_prefix'])) {
            $errors['db_prefix'] = t('Prefix: lowercase letters, digits and underscore, at most 16 characters (e.g. ka_).');
        }
        if ($d['db_name'] === '' || $d['db_user'] === '') {
            $errors['db_name'] = t('Fill in the database name and user.');
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{2,40}$/D', $d['user'])) {
            $errors['user'] = t('Username: 2–40 characters, letters without accents, digits, dot, hyphen, underscore.');
        }
        if (mb_strlen($password) < 10) {
            $errors['password'] = t('The password must be at least 10 characters long.');
        } elseif ($password !== $password2) {
            $errors['password'] = t('The passwords do not match.');
        }
        if ($d['email'] !== '' && filter_var($d['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = t('The e-mail address is not valid.');
        }
        if ($errors !== []) {
            return $errors;
        }

        $config = [
            'db' => [
                'host' => $d['db_host'] !== '' ? $d['db_host'] : 'localhost',
                'port' => (int) $d['db_port'] ?: 3306,
                'name' => $d['db_name'],
                'user' => $d['db_user'],
                'password' => $d['db_password'],
                'prefix' => $d['db_prefix'],
            ],
            'debug' => false,
            // 3.15 (N42): the key of the encrypted secrets (connectors, whistleblowing) lives here, never in the database
            'vault_key' => \Kaleta\Core\Vault::newKey(),
        ];

        try {
            $db = Db::fromConfig($config['db']);
            $db->pdo();
        } catch (\PDOException $e) {
            return self::connectionError($e);
        }
        $exists = $db->value(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$d['db_prefix'] . 'uzivatele'],
        );
        if ((int) $exists > 0) {
            return ['db_prefix' => t('Tables with this prefix already exist in the database. Choose another prefix or remove them first.')];
        }

        try {
            foreach (Migration::statements((string) file_get_contents(KALETA_SYSTEM . '/sql/schema.sql'), $d['db_prefix']) as $sql) {
                $db->pdo()->exec($sql);
            }
            $this->createDefaultData($db, $d, $password, $extensions);
            // the cron line names the path the site answers the cron on – never a page's (3.7, N37-5)
            $this->cronPath = \Kaleta\Core\Routes::publicSystemPath('ulohy', $db) ?? 'ulohy';
        } catch (\PDOException $e) {
            return ['db_name' => t('Creating the tables failed:') . ' ' . $e->getMessage()];
        }

        $content = "<?php\n/**\n * Kaleta - configuration created by the installer on " . date('Y-m-d') . ".\n */\n\nreturn " . var_export($config, true) . ";\n";
        if (file_put_contents(KALETA_ROOT . '/config.php', $content, LOCK_EX) === false) {
            return ['db_name' => t('The tables were created, but config.php could not be written. Check the write permissions.')];
        }
        // 3.19.1 (N83): the database password and the encryption key are not for the other users of the server – 0600 where
        // PHP runs as the owner of the site's folder. Otherwise the mode stays (N3191-8): 0640 could take the FTP user's read
        // access away; System status warns and offers it with that warning
        if (\Kaleta\Core\Vault::configMode() === 0600) {
            \Kaleta\Core\Vault::protectConfig(KALETA_ROOT . '/config.php');
        }
        // only now: the encrypted data belongs to the key in config.php (Core\Vault) – a config.php made by hand from the
        // sample without the key leaves the site on secret_key, as before 3.15
        $db->insert('nastaveni', ['promenna' => 'vault_check', 'hodnota' => \Kaleta\Core\Vault::check($config['vault_key'])]);
        // 3.22 (C14): phone photos are larger than the usual 2 MB – where PHP reads a .user.ini and none is there, larger limits
        // are written into one (an existing file is never touched, a larger limit never lowered)
        $this->userIni = \Kaleta\Core\UploadLimit::write(KALETA_ROOT);

        return [];
    }

    /**
     * A database connection error in human terms and at the field that needs fixing (MySQL/MariaDB error code); an unknown error with the driver's text.
     *
     * @return array<string, string>
     */
    private static function connectionError(\PDOException $e): array
    {
        return match ((int) ($e->errorInfo[1] ?? $e->getCode())) {
            1045 => ['db_user' => t('The database user name or password is wrong. Check them in your hosting control panel.')],
            1044 => ['db_name' => t('This user has no access to the database. Grant it in your hosting control panel.')],
            1049 => ['db_name' => t('There is no database with this name on the server. Create it in your hosting control panel or correct the name.')],
            2002, 2005, 2006 => ['db_host' => t('Could not connect to the database server. Check the server and port.')],
            default => ['db_name' => t('Could not connect to the database:') . ' ' . $e->getMessage()],
        };
    }

    /**
     * @param array<string, string> $d
     * @param list<string> $extensions
     */
    private function createDefaultData(Db $db, array $d, string $password, array $extensions): void
    {
        // the chosen time zone already applies to the initial content: otherwise the welcome news item could have a date "in the future" and the site would not show it
        $timeZone = in_array($d['casove_pasmo'], \DateTimeZone::listIdentifiers(), true) ? $d['casove_pasmo'] : self::TIME_ZONES[$this->language];
        date_default_timezone_set($timeZone);
        $db->pdo()->exec("SET time_zone = '" . date('P') . "'");
        $d['casove_pasmo'] = $timeZone;
        $this->tasksToken = bin2hex(random_bytes(16));
        $db->transaction(function (Db $db) use ($d, $password, $extensions): void {
            $admin = $db->insert('uzivatele', [
                'user' => $d['user'],
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'jmeno' => $d['jmeno'],
                'email' => $d['email'],
                'admin' => Auth::ADMIN,
                'jazyk' => $this->language === 'cs' ? '' : $this->language, // the admin of the first account in the installation language
                'register' => $this->register === 'informal' ? 'informal' : '',
                'potvrzeno' => date('Y-m-d H:i:s'),
            ]);

            // the site content is created in the site language (the site dictionary), the admin of the first account stays in the installation language
            $siteLanguage = $d['jazyk_webu'];
            if ($d['web'] === 'export') {
                // "Start from an export" (1.8): an empty site – the content, look and settings come with the import (Import and export)
                $settings = ['site_name' => $d['nazev_webu'], 'site_url' => $this->request->origin(), 'site_email' => $d['email'], 'site_language' => $siteLanguage, 'german_register' => $this->register,
                    'time_zone' => $d['casove_pasmo'], 'tasks_token' => $this->tasksToken, 'db_version' => (string) Migration::latest(), 'data_migrations' => implode(',', [...Migration::BASELINE_DATA, ...Migration::DATA]), 'extensions' => $extensions === [] ? '-' : implode(',', $extensions),
                    'slugs_per_language' => '1', // 3.19: schema.sql has no global slug keys – the same address once in each language version
                    \Kaleta\Core\SearchIndex::STATE => \Kaleta\Core\Search::VERSION . ':0', // 3.53: no index of an older version to re-make
                    // 3.33 review H1: an empty record – the pages an export brings are never sample pages (no legacy rule)
                    \Kaleta\Core\StarterPages::SETTING => '{}'];
                foreach ($settings as $key => $value) {
                    $db->insert('nastaveni', ['promenna' => $key, 'hodnota' => $value]);
                }

                return;
            }
            $x = fn (string $text): string => \Kaleta\Core\Language::runWith($siteLanguage, fn (): string => t($text));
            // 3.33 (M2): "Empty site for a move" – only what a site needs to run: the home page as a placeholder (the import of
            // the old home page replaces it), the privacy policy skeleton (hidden, linked from the footer and the cookie bar)
            // and the settings with the default look; no About us, Services, Contact, no news category and no welcome news
            $move = $d['web'] === self::MOVE;
            // skeleton of a typical company site: home, about us, services, contact – the texts are only a guide to what belongs on the page
            $pages = $move ? [[$x('Úvod'), slugify($x('Úvod')), 0, '<p>' . e($x('This site is being moved here. The pages of the old site arrive with the import.')) . '</p>']] : [
                [$x('Úvod'), slugify($x('Úvod')), 0, '<h1>' . e($d['nazev_webu']) . '</h1><p>' . e($x('In one sentence: what you do and for whom. Edit this page in the administration under Pages.')) . '</p>'],
                [$x('About us'), slugify($x('About us')), 1, '<p>' . e($x('Who you are, how long you have been doing it and why customers trust you.')) . '</p>'],
                [$x('Services'), slugify($x('Services')), 1, '<p>' . e($x('What you offer – each service briefly and clearly.')) . '</p>'],
                [$x('Contact'), slugify($x('Contact')), 1, '<p>' . e($x('Address, phone, e-mail and opening hours.')) . '</p>'],
            ];
            // pages straight from builder sections according to the chosen sample site – a new site looks like a site, not like an empty template
            $siteSettings = Library::SITES[$d['web']] ?? Library::SITES['firemni'];
            $home = 0;
            // 3.20 (C11): the starters carry the time of the installation, so the dashboard's "Recently edited" and the Edited
            // column are not empty on a fresh site; zmenil stays NULL – nobody edited them, First steps count a person's edit
            $installed = date('Y-m-d H:i:s');
            $starters = [];
            foreach ($pages as $i => [$title, $url, $inMenu, $text]) {
                $row = ['titulek' => $title, 'seo_link' => $url, 'text' => $text, 'v_menu' => $inMenu, 'poradi' => ($i + 1) * 10, 'zmeneno' => $installed];
                if (!$move && ($siteSettings['stranky'][$i] ?? []) !== []) {
                    // sections with elements of disabled extensions (news list, form) are not put on the initial pages, neither are empty images
                    $build = Library::page($db, $siteSettings['stranky'][$i], $title, $siteLanguage, Build::disabledTypes($extensions), true);
                    $row['stavba'] = Build::toJson($build);
                    $row['text'] = Build::asText($build);
                }
                $id = $db->insert('stranky', $row);
                $starters[] = $id;
                $home = $home ?: $id;
            }

            // privacy policy: a skeleton to fill in, in the site language (the site dictionary, not the installer's), hidden until the
            // administrator fills it in and publishes it (First steps remind of it); outside the main menu, linked from the footer,
            // the cookie bar and the consent in the form
            [$privacyPolicy, $privacyPolicyText] = \Kaleta\Core\Language::runWith($siteLanguage, fn (): array => [t('Privacy policy'), Library::privacyPolicyText()]);
            $privacyPolicyId = $db->insert('stranky', ['titulek' => $privacyPolicy, 'seo_link' => slugify($privacyPolicy), 'text' => $privacyPolicyText, 'zobrazit' => 0, 'v_menu' => 0, 'poradi' => 90, 'zmeneno' => $installed]);
            // 4.2.0: the footer lists what the main menu does (the pages except the home page, then the news) before the policy – not an
            // empty site for a move, its pages come with the import
            $page = fn (int $id): array => ['typ' => 'stranka', 'ids' => $id, 'text' => ''];
            $footer = $move ? [] : array_map($page, array_slice($starters, 1));
            if (!$move && in_array('novinky', $extensions, true)) {
                $footer[] = ['typ' => 'novinky', 'text' => ''];
            }
            \Kaleta\Core\Menu::save($db, 'paticka', '', [...$footer, $page($privacyPolicyId)]);

            $settings = ['site_name' => $d['nazev_webu'], 'site_url' => $this->request->origin(), 'site_email' => $d['email'], 'site_language' => $siteLanguage, 'german_register' => $this->register,
                'design_system' => (string) json_encode(\Kaleta\Builder\DesignSystem::preset($siteSettings['predvolba']), JSON_UNESCAPED_SLASHES),
                'time_zone' => $d['casove_pasmo'], 'tasks_token' => $this->tasksToken, 'home_page' => (string) $home, 'db_version' => (string) Migration::latest(), 'data_migrations' => implode(',', [...Migration::BASELINE_DATA, ...Migration::DATA]),
                'extensions' => $extensions === [] ? '-' : implode(',', $extensions), 'cookies_policy_url' => $this->request->basePath() . '/' . slugify($privacyPolicy),
                'slugs_per_language' => '1', // 3.19: schema.sql has no global slug keys – the same address once in each language version
                \Kaleta\Core\SearchIndex::STATE => \Kaleta\Core\Search::VERSION . ':0', // 3.53: no index of an older version to re-make
                // 3.33 (M2): what the installer wrote on each starter page – an import replaces an untouched one (Core\StarterPages)
                \Kaleta\Core\StarterPages::SETTING => \Kaleta\Core\StarterPages::record($db, $starters)];
            foreach ($settings as $key => $value) {
                $db->insert('nastaveni', ['promenna' => $key, 'hodnota' => $value]);
            }

            if ($move || !in_array('novinky', $extensions, true)) {
                \Kaleta\Core\SearchIndex::complete($db, 10.0); // 3.53: the starter pages are searchable at once

                return; // without news (or a move: the old site's news arrive with the import) – no welcome news item
            }
            $category = $db->insert('kategorie', ['nazev' => $x('Aktuality'), 'seo_link' => slugify($x('Aktuality')), 'popis' => '']);
            $db->insert('novinky', [
                'seo_link' => slugify($x('Our new website is live')),
                'titulek' => $x('Our new website is live'),
                'uvod' => '<p>' . e($x('Welcome to our new website. This is where we will share news about our work, projects and offers.')) . '</p>',
                'text' => '<p>' . e($x('We have rebuilt the website so that it is easier to see what we do and how to get in touch. Have a look around – and if you have a question, just write to us.')) . '</p>',
                'tema' => $category,
                'autor' => $admin,
                'datum' => date('Y-m-d H:i:s'),
                'visible' => 1,
            ]);
            \Kaleta\Core\SearchIndex::complete($db, 10.0); // 3.53: the starter pages and the welcome news item are searchable at once (before 3.53 the news item waited for the job)
        });
    }

    /** @param array<string, mixed> $data */
    private function page(string $template, array $data): Response
    {
        return Response::html($this->view->render('install/' . $template, $data + [
            'base' => $this->request->basePath(), 'language' => \Kaleta\Core\Language::code(), 'register' => $this->register,
            'languages' => array_intersect_key(\Kaleta\Core\Language::ADMIN_LANGUAGES, self::TIME_ZONES),
        ]));
    }
}
