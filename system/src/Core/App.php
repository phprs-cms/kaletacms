<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * A simple container of shared services. No magic - what the application can do is visible here.
 */
final class App
{
    public readonly Request $request;
    public readonly Session $session;
    public readonly View $view;

    private ?Db $db = null;
    private ?Auth $auth = null;
    private ?Settings $settings = null;

    /** @param array<string, mixed> $config contents of config.php */
    public function __construct(public readonly array $config, ?Request $request = null)
    {
        $this->request = $request ?? Request::fromGlobals();
        $this->session = new Session($this->request->isHttps(), $this->request->basePath() . '/');
        $this->view = new View([KALETA_SYSTEM . '/views']);
        Demo::configure($config['demo'] ?? null);
        Vault::configure($config['vault_key'] ?? null); // 3.15 (N42): the key of the encrypted secrets, outside the database
    }

    /** Loads config.php; when it is missing, the site is not installed yet. */
    public static function boot(): self
    {
        $file = KALETA_ROOT . '/config.php';
        if (!is_file($file)) {
            $base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
            header('Location: ' . $base . '/install.php');
            exit;
        }
        // while files are being updated the site briefly answers 503 (a lock older than 10 minutes is a leftover and is ignored –
        // except the lock of a rollback that could not put every file back, 3.19.1 N88: it stays until a person removes it);
        // the dictionary is not loaded here yet, so a short English sentence follows the Czech text
        $lock = KALETA_ROOT . '/storage/udrzba.lock';
        // the mark is read here by its literal (Updater::RESTORE_FAILED_MARK), not through Updater: a request during an update
        // must not load Updater.php, which may be half written right now
        $marked = static fn (): bool => str_starts_with((string) @file_get_contents($lock, false, null, 0, 32), 'kaleta-restore-failed');
        if (is_file($lock) && (($fresh = time() - (int) filemtime($lock) < 600) || $marked()) && basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'admin.php') {
            // 4.0.12: a rollback that keeps the site in maintenance for good is still reported – the cron address (with its token)
            // runs the two reporting jobs and nothing else (Core\MaintenanceReport); a running update (no mark) none, a visit none
            $report = null;
            if (isset($_GET['token']) && (!$fresh || $marked())) {
                try {
                    if (class_exists(\Kaleta\Core\MaintenanceReport::class)) {
                        $report = \Kaleta\Core\MaintenanceReport::forRequest($file);
                    }
                } catch (\Throwable) {
                    $report = null; // files of two releases (or one half written): the maintenance page as always
                }
            }
            http_response_code(503);
            header('Retry-After: 60');
            if ($report !== null) {
                header('Content-Type: text/plain; charset=utf-8');
                header('Cache-Control: no-store');
                exit($report);
            }
            header('Content-Type: text/html; charset=utf-8');
            // the site language is not known yet: Czech on purpose only for visitors with Czech or Slovak in the browser (as the error page)
            [$lang, $title, $heading, $help] = preg_match('/^\s*(cs|sk)\b/i', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''))
                ? ['cs', 'Probíhá aktualizace', 'Web se právě aktualizuje', 'Zkuste to prosím za minutu.'] // Czech on purpose
                : ['en', 'Updating', 'The site is being updated', 'Please try again in a minute.'];
            exit('<!doctype html><html lang="' . $lang . '"><meta charset="utf-8"><title>' . $title . '</title><body style="font:16px system-ui,sans-serif;margin:3em"><h1 style="font-size:22px">' . $heading . '</h1><p>' . $help . '</p>');
        }
        $app = new self(require $file);
        $app->installErrorHandler();

        return $app;
    }

    public function db(): Db
    {
        return $this->db ??= Db::fromConfig($this->config['db']);
    }

    public function auth(): Auth
    {
        return $this->auth ??= new Auth($this->db(), $this->session, $this->settings());
    }

    public function settings(): Settings
    {
        return $this->settings ??= new Settings($this->db());
    }

    /** The end of every browser tab title in the administration (4.0.1): the name of the site, so tabs of several sites differ. */
    public function siteTitle(): string
    {
        return trim($this->settings()->get('site_name')) ?: 'Kaleta';
    }

    /**
     * The site time zone from Settings applies to PHP and to the database session (PHP writes the dates, queries compare them with NOW()).
     * Both kernels call it right after start; until then the default zone from the bootstrap applies.
     */
    public function applyTimezone(): void
    {
        $timeZone = $this->settings()->get('time_zone');
        if ($timeZone !== date_default_timezone_get() && in_array($timeZone, \DateTimeZone::listIdentifiers(), true)) {
            date_default_timezone_set($timeZone);
            $this->db()->pdo()->exec("SET time_zone = '" . Clock::offset() . "'");
        }
    }

    public function debug(): bool
    {
        return (bool) ($this->config['debug'] ?? false);
    }

    /** Prefix of the site's language version ("en"); set by Front\Kernel when a visitor browses /en/… */
    public string $languagePrefix = '';

    /**
     * Absolute path within the installation: url('admin.php') -> "/magazin/admin.php".
     * In a language version the URLs of site pages get the language prefix (url('novinky/x') -> "/en/novinky/x");
     * files and services (anything with an extension, the folders image/ and media/, mcp) stay shared.
     */
    public function url(string $path = ''): string
    {
        $path = ltrim($path, '/');
        // 4.0.11: image/ and media/ are folders of files shared by every language version, like the files in them – a folder
        // (image/vendor/leaflet/) or a file without an extension got the language prefix and answered 404 (the Store locator's map)
        if (preg_match('#^(image|media)(/|$)#', $path) === 1) {
            return $this->request->basePath() . '/' . $path;
        }
        $endpoint = false; // a system endpoint keeps one form whatever url_slash says
        if (preg_match('#^(novinky|hledani)(?=$|[/?.])#', $path) && isset($this->config['db'])) {
            // system URLs in the version's language (/news, /search outside Czech) – Core\Routes
            $language = $this->languagePrefix !== '' ? $this->languagePrefix : Language::defaults($this->settings());
            $path = Routes::publicPath($path, $language, $this->db());
        } elseif (preg_match('#^_?[a-z]#', $path) && isset($this->config['db']) && ($public = Routes::publicSystemPath($path, $this->db())) !== null) {
            // 3.7: the English form of a system endpoint (/tasks, /subscription, /form…); the Czech one keeps answering
            $path = $public;
            $endpoint = true;
        }
        if ($this->languagePrefix !== '') {
            $pathOnly = explode('?', $path, 2)[0];
            // a path that already names its language version (a menu link written as /cs/funkce) keeps it – no /cs/cs/…
            $ownPrefix = Language::splitPrefix('/' . $pathOnly) !== null;
            if (!$ownPrefix && (!str_contains($pathOnly, '.') || $pathOnly === 'rss.xml' || $pathOnly === 'feed.json') && $pathOnly !== 'mcp') {
                $path = $this->languagePrefix . ($path === '' ? '/' : '/' . $path);
            }
        }

        // trailing slash preference (setting url_slash): page-like paths only, the query and fragment stay behind it
        if (!$endpoint && isset($this->config['db']) && preg_match('~^([^?#]+)(.*)$~', $path, $m) && !str_ends_with($m[1], '/') && !str_ends_with($m[1], '.html') && Routes::pageLike('/' . $m[1], $this->db())) {
            $path = $m[1] . Routes::suffix($this->settings()->get('url_slash')) . $m[2];
        }

        return $this->request->basePath() . '/' . $path;
    }

    /**
     * URL of a news item in ITS language version – regardless of which version the current request came from
     * (publication notifications are sent in the background of someone else's visit). Any path under the news works
     * the same way: 'stitek/<slug>' is a tag page in the tag's version (the admin tag list, 3.14).
     */
    public function newsItemUrl(string $seo, string $language): string
    {
        return $this->urlIn($language, 'novinky/' . $seo);
    }

    /** url() in a language version of the site ('' or the default language = without a prefix), whatever version is being shown. */
    public function urlIn(string $language, string $path): string
    {
        $previous = $this->languagePrefix;
        $this->languagePrefix = in_array($language, Language::additional($this->settings()), true) ? $language : '';
        try {
            return $this->url($path);
        } finally {
            $this->languagePrefix = $previous;
        }
    }

    /**
     * The PHP error handler: a warning or notice is thrown (the page fails and the error is logged), a deprecation is logged
     * once a day and the page goes on (T1, Q1) – a host's PHP upgrade must not take a site down. The test copies define
     * KALETA_STRICT_DEPRECATIONS in config.php, so a deprecation still fails the tests there.
     */
    public static function handleError(int $severity, string $message, string $file, int $line, ?bool $strict = null): bool
    {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        $strict ??= defined('KALETA_STRICT_DEPRECATIONS') && (bool) constant('KALETA_STRICT_DEPRECATIONS');
        if (($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) && !$strict) {
            ErrorLog::deprecation($message, $file, $line);

            return true;
        }
        throw new \ErrorException($message, 0, $severity, $file, $line);
    }

    private function installErrorHandler(): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        set_error_handler(self::handleError(...));
        set_exception_handler(function (\Throwable $e): void {
            ErrorLog::write(ErrorLog::exception($e)); // T1 (Q13): with the request, user, version and a short trace
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=utf-8');
            }
            // the site language may not be known here yet (an error even at start): Czech on purpose only for visitors with Czech or Slovak in the browser
            $czech = (bool) preg_match('/^\s*(cs|sk)\b/i', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
            [$title, $heading, $help] = $czech // Czech on purpose
                ? ['Error', 'Omlouváme se, na stránce došlo k chybě.', 'Podrobnosti najde správce v souboru storage/log/chyby.log.']
                : ['Error', 'Sorry, something went wrong on this page.', 'The site administrator can find the details in storage/log/chyby.log.'];
            echo '<!doctype html><html lang="' . ($czech ? 'cs' : 'en') . '"><meta charset="utf-8"><title>' . $title . '</title>'
                . '<body style="font:14px Verdana,sans-serif;margin:3em">'
                . '<h1 style="font-size:18px">' . $heading . '</h1>';
            if ($this->debug()) {
                echo '<pre style="white-space:pre-wrap">' . e((string) $e) . '</pre>';
            } else {
                echo '<p>' . $help . '</p>';
            }
        });
    }
}
