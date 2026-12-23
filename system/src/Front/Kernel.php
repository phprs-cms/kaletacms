<?php

declare(strict_types=1);

namespace Kaleta\Front;

use Kaleta\Core\App;
use Kaleta\Core\Language;
use Kaleta\Core\PageCache;
use Kaleta\Core\Response;
use Kaleta\Core\Extensions;
use Kaleta\Core\View;

/**
 * Public part of the site.
 *
 *   /                           home page ("Nastavení → Základní", Settings → Basic), without it the news listing
 *   /novinky                    news listing
 *   /novinky/<seo-link>         news item (+ .md for language models)
 *   /novinky/kategorie/<seo>    news in a category
 *   /novinky/stitek/<seo>       news with a tag
 *   /hledani?q=...              search
 *   /rss.xml                    RSS feed of news
 *   /<slug>                     page (+ .md for language models, 4.0.5)
 *   /screen/<secret>            screen mode for a TV in the reception (2.11, Front\Screen)
 *   /quote/<token>              the customer's quote, a print-ready document (3.38, Front\QuotePage)
 *   /application-consent/<token> keep or delete an application kept for future openings (3.40, Front\ApplicationConsent)
 *   robots.txt, sitemap.xml, llms.txt, feed.json... see Seo
 */
final class Kernel
{
    /**
     * A private page (the whistleblowing channel, 3.15 N46) talks to this site only: a header or footer with a Custom HTML
     * embed, an image or a font from another host cannot tell a third party who opened it. The site's own inline scripts
     * (colour scheme, accessibility toolbar) still run; no address leaves in the Referer either.
     */
    public const string PRIVATE_CSP = "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; "
        . "connect-src 'self'; media-src 'self'; frame-src 'none'; object-src 'none'; form-action 'self'; base-uri 'self'; frame-ancestors 'self'";

    private readonly View $view;
    private readonly NewsRepository $news;

    /** Category or page the request shows - the language switcher uses it to find the counterpart in another version. */
    private ?array $counterpart = null;

    /** Shown collection item [idk, collection slug, item slug]: counterparts in other languages have the same slug. */
    private ?array $collectionItem = null;

    /** @var array{0: int, 1: string, 2: int}|null shown category page (3.7) [idk, collection slug, category id]: counterparts are its texts in other languages */
    private ?array $collectionCategory = null;

    /** The shown page is the home page: in every language version its URL is the root (/, /en/), not its slug (that redirects). */
    private bool $isHome = false;

    /** The news list is shown (4.0.5): its counterpart is the news list of another version. */
    private bool $isNewsList = false;

    /** Shared builder state for the whole page (page build, header, footer, wrapper) – one CSS without repetition. */
    private ?\Kaleta\Builder\Context $context = null;

    /** System URL in a foreign form (/novinky on the English site) – redirect to the valid one (Core\Routes). */
    private ?Response $redirect = null;

    /** The path the visitor asked for (without the language prefix), before Core\Routes made it internal (/blog/x → /novinky/x). */
    private string $requestedPath = '/';

    /** The requested listing page is past its end - the response is 404. */
    private bool $pastEnd = false;

    /** 4.1.7: the content is a list that reads ?page= – only then is the number a page of its own (canonical address, page cache). */
    private bool $paged = false;

    /**
     * 4.2: where the shown page is edited, for the signed-in person allowed to – page() prints the links as the editor's pill.
     *
     * @var list<array{0: string, 1: string, 2?: string}> label, URL and a class (the builder or the texts, by the screen's width)
     */
    private array $editorLinks = [];

    /** 4.2: the state the editor's pill shows when visitors do not see the page (Hidden, Draft, Scheduled …); '' = it is live. */
    private string $editorState = '';

    /** Collection of the shown item page (popup rules „jen v kolekci“, only in collection). */
    private ?string $pageCollection = null;

    /** Popup whose draft the signed preview /_popup/<id> shows (it opens immediately). */
    private int $previewPopup = 0;

    /** A preview of the whole site with all drafts and the draft look (signed link, target "web"). */
    private bool $sitePreview = false;

    /** 4.0 (CORE-13): the database is below the baseline – every answer is the maintenance page (handle()). */
    private bool $belowBaseline = false;

    public function __construct(private readonly App $app)
    {
        $app->request->setOrigin($app->settings()->get('site_url'));
        $app->applyTimezone();
        // 4.0 (CORE-13): on a database older than the baseline (a manual upload over an older site) nothing runs – no add-on,
        // no migration, no query of a table that may not be there yet
        if (\Kaleta\Core\Migration::belowBaseline($app->db()) !== null) {
            $this->belowBaseline = true;
            $this->view = new View([KALETA_SYSTEM . '/views/front']);
            $this->news = new NewsRepository($app->db(), $app->settings(), $app->request->basePath());

            return;
        }
        \Kaleta\Extension\Registry::boot($app); // add-ons (3.0)
        // 3.46 review M2: a restore whose request died is finished before anything else; one under way in another request
        // makes this request send nothing and accept no token (handle())
        \Kaleta\Core\RestoreLedger::guard($app);
        // after a system update (automatic too) the database is updated right on the first visit, not only after the
        // administrator signs in – never from the files of an update cut off half-way (4.0.4), its next run does that
        if (\Kaleta\Core\Migration::pending($app->settings()) && !\Kaleta\Core\InterruptedUpdate::filesUnfinished()) {
            // a failed migration must not bring down the whole site: it is logged and the site keeps running (database
            // changes are additive only); the administrator sees it in the administration and can install a fix
            \Kaleta\Core\Migration::safe($app->db(), $app->settings());
        }
        // language version: /en/novinky/x -> language "en", path "/novinky/x"; URLs from $app->url() then get the prefix
        // automatically
        $language = Language::defaults($app->settings());
        if (($prefix = Language::splitPrefix($app->request->path())) !== null && in_array($prefix[0], Language::additional($app->settings()), true)) {
            $language = $prefix[0];
            $app->languagePrefix = $prefix[0];
            $app->request->setPath($prefix[1]);
        } elseif ($prefix !== null && in_array($prefix[1], ['/subscription', '/odber'], true)) {
            // 4.1.5: links in e-mails already sent outlive their language version – the page opens in the default language; no
            // redirect, it would lose the one-click unsubscribe (POST) of the mail client
            $app->request->setPath($prefix[1]);
        }
        Language::setSite($app->settings(), $language);
        // system URLs in the version's language (/news ↔ /novinky): the internal form is used from here on, a foreign form
        // redirects
        $this->requestedPath = $app->request->path();
        [$internal, $canonicalUrl] = \Kaleta\Core\Routes::internalPath($app->request->path(), $language, $app->db());
        if ($canonicalUrl !== $app->request->path() && !$app->request->isPost()) {
            $query = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
            $this->redirect = Response::redirect($app->url(ltrim($internal, '/')) . ($query !== '' ? '?' . $query : ''), 301);
        }
        // 3.7: the English system paths (/tasks, /subscription, /form, /consent…) answer like the Czech ones, without a
        // redirect – both forms work forever (Core\Routes::SYSTEM_PATHS)
        $internal = \Kaleta\Core\Routes::systemPath($internal, $app->db());
        // an old address with a stored redirect (import, slug change) goes to its target in one step, not through the slash form
        // first; the redirects are looked up only when the slash form would redirect, not on every request
        if ($this->redirect === null && ($slash = $this->slashRedirect($internal)) !== null && $this->redirectRule($internal) === null) {
            $this->redirect = Response::redirect($slash, 301);
        }
        // /page.html is the same page as /page (url_slash = html)
        $app->request->setPath(\Kaleta\Core\Routes::pageLike($internal, $app->db()) ? (string) preg_replace('#\.html$#', '', $internal) : $internal);
        // themeless: the front templates are the system's own, the look comes from the design system and the builder
        $this->view = new View([KALETA_SYSTEM . '/views/front']);
        $this->startSitePreview();
        $this->news = new NewsRepository($app->db(), $app->settings(), $app->request->basePath());
    }

    /** 301 target when the request uses the non-preferred slash form (setting url_slash), else null. */
    private function slashRedirect(string $internal): ?string
    {
        // index.php?path=/page (a server without URL rewriting) has no page-like URL to put into the preferred form
        if ($this->app->request->isPost() || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) || $this->app->request->get('path') !== '') {
            return null;
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');

        return \Kaleta\Core\Routes::slashRedirect($internal, $uri, $this->app->settings()->get('url_slash'), $this->app->db());
    }

    /**
     * 3.50 (Q14): the public addresses after the page cache, tried top to bottom – [method, path, handler]. The method is
     * 'ANY' or 'POST'; the path is an exact path, or an anchored pattern that starts with '#^' (its groups go to the handler).
     * A handler gets the match ([0] = the path) and returns null for "not mine" (a feature switched off, a missing setting,
     * a page that does not exist): the next row is tried, so the order of the rows is the order of the old if chain. The
     * page lookup is one row at its place; whatever no row answers is the not-found page. The gates before the cache
     * (redirects, firewall, restore, demo, OAuth, maintenance, ?p=, staged media, quote) stay as code in handle().
     * A new public route = a row here and a route method below; a one-segment path before the page row is also a reserved
     * page slug (Core\Routes::RESERVED_SLUGS) and news slug (Core\Routes) – unit 4531 holds both.
     *
     * @var list<array{0: 'ANY'|'POST', 1: string, 2: string}>
     */
    private const array ROUTES = [
        ['ANY', '/', 'routeHome'],
        ['ANY', '/index.php', 'routeHome'],
        ['ANY', '#^/(?:novinky(?:/.*)?|rss\.xml|feed\.json)$#Ds', 'routeNewsOff'], // the News feature off: the data stay, not on the site
        ['ANY', '/novinky', 'routeNewsList'],
        ['ANY', '#^/novinky/kategorie/([a-z0-9-]+)$#D', 'routeNewsCategory'],
        ['ANY', '#^/novinky/stitek/([a-z0-9-]+)$#D', 'routeNewsTag'],
        ['ANY', '#^/novinky/([a-z0-9-]+)\.md$#D', 'routeNewsMarkdown'],
        ['ANY', '#^/novinky/([a-z0-9-]+)$#D', 'routeNewsItem'],
        ['ANY', '/hledani', 'routeSearch'],
        ['ANY', '/rss.xml', 'routeRss'],
        ['ANY', '/manifest.webmanifest', 'routeManifest'],
        ['ANY', '/favicon.ico', 'routeFavicon'],
        ['ANY', '#^/og/([a-f0-9]{32})\.png$#D', 'routeShareImage'],
        ['ANY', '/robots.txt', 'routeRobots'],
        ['ANY', '/sitemap.xml', 'routeSitemap'],
        ['ANY', '/feed.json', 'routeFeed'],
        ['ANY', '/.well-known/security.txt', 'routeSecurityTxt'],
        ['ANY', '/llms.txt', 'routeLlms'],
        ['ANY', '#^/.+\.txt$#Ds', 'routeIndexNowKey'],
        ['POST', '/souhlas', 'routeConsentLog'],
        ['POST', '/popup', 'routePopupCounter'],
        ['POST', '/fleet/pair', 'routeFleet'],
        ['POST', '/fleet/heartbeat', 'routeFleet'],
        ['POST', '/fleet/unpair', 'routeFleet'],
        ['POST', '/fleet/kit', 'routeFleet'],
        ['POST', '/fleet/uptime', 'routeFleet'],
        ['ANY', '/fleet/calendar.ics', 'routeFleetCalendar'],
        ['POST', '/hit', 'routeHit'],
        ['POST', '/vitals', 'routeVitals'],
        ['POST', '/konverze', 'routeConversion'],
        ['ANY', '/mcp', 'routeMcp'],
        ['ANY', '#^/download/([A-Za-z0-9._-]{30,900})$#D', 'routeDownload'],
        ['ANY', '/odber', 'routeSubscription'],
        ['ANY', '#^/' . \Kaleta\Core\TalentPool::PATH . '/([a-f0-9]{64})$#D', 'routeApplicationConsent'],
        ['ANY', '/formular', 'routeForm'],
        ['POST', '/_booking', 'routeBooking'],
        ['ANY', '/_booking/days', 'routeBookingAvailability'],
        ['ANY', '/_booking/slots', 'routeBookingAvailability'],
        ['ANY', '#^/_booking/cancel/([a-f0-9]{32})$#D', 'routeBookingCancel'],
        ['ANY', '#^/_booking/choose/([a-f0-9]{32})$#D', 'routeBookingChoose'],
        ['ANY', '#^/_booking/ics/([a-f0-9]{32})$#D', 'routeBookingIcs'],
        ['POST', '/_preorder', 'routePreorder'],
        ['ANY', '#^/_preorder/cancel/([a-f0-9]{32})$#D', 'routePreorderCancel'],
        ['ANY', '/ulohy', 'routeUpdateProbe'], // with ?probe= only
        ['ANY', '/ulohy', 'routeTasks'],
        ['ANY', '#^/screen/([a-f0-9]{32})$#D', 'routeScreen'],
        ['ANY', '/stav.json', 'routeHealth'],
        ['ANY', '#^/.*$#Ds', 'routePage'], // every path: a page of this language version with this slug
        ['ANY', '#^/(.+)\.md$#Ds', 'routePageMarkdown'],
        ['ANY', '#^/_sekce/([a-z0-9-]{1,40})$#D', 'routeSectionPreview'],
        ['ANY', '#^/_popup/(\d+)$#D', 'routePopupPreview'],
        ['ANY', '#^/_komponenta/(\d+)$#D', 'routeComponentPreview'],
        ['ANY', '#^/([a-z0-9-]{1,110})(?:/([a-z0-9-]{1,160}))?\.ics$#D', 'routeCalendarFile'],
        ['ANY', '#^/_testimonial/([a-f0-9]{32})$#D', 'routeTestimonial'],
        ['POST', '/_komentar', 'routeDraftComment'],
        ['ANY', '/_report', 'routeWhistleblowing'],
        ['ANY', '/_report/follow', 'routeWhistleblowing'],
        ['ANY', '#^/([a-z0-9-]{1,110})/(?:_compare|_porovnat)$#D', 'routeCompare'], // 3.7: _compare, the Czech one from 2.11 too
        ['ANY', '#^/([a-z0-9-]{1,110})/([a-z0-9-]{1,160})$#D', 'routeCollectionItem'],
        ['ANY', '#^/([a-z0-9-]{1,110})/([a-z0-9-]{1,160})/latest$#D', 'routeDocumentLatest'],
        ['ANY', '#^/([a-z0-9-]{1,110})/([a-z0-9-]{1,160})/([a-z0-9-]{1,160})$#D', 'routeCollectionCategory'],
        ['ANY', '#^/([a-z0-9-]{1,110})/_kategorie$#D', 'routeCategoryTemplate'],
    ];

    public function handle(): Response
    {
        $request = $this->app->request;
        if ($this->belowBaseline) {
            return $this->routeBelowBaseline();
        }
        if ($this->redirect !== null) {
            // a stored redirect of the requested address wins over the generic one: /blog/old-post from a WordPress import
            // still leads to its target after the news slug changed from blog to another one
            return ($this->app->languagePrefix !== '' ? $this->storedRedirect($this->app->languagePrefix . '/' . trim($this->requestedPath, '/')) : null)
                ?? $this->storedRedirect(trim($this->requestedPath, '/')) ?? $this->redirect;
        }
        // 2.8: the firewall of the public site (off by default; never admin.php)
        if (($refused = \Kaleta\Core\Firewall::check($this->app)) !== null) {
            return $refused;
        }
        // 3.46 review M2: while another request restores the database, no token is accepted and no cron run sends anything
        if (\Kaleta\Core\RestoreLedger::$busy && (preg_match('#^/(mcp|oauth|api|ulohy|tasks|\.well-known/oauth)#', $request->path()) || ($request->serverValues()['HTTP_AUTHORIZATION'] ?? '') !== '')) {
            return new Response('{"error":"A restore of the database is under way – try again in a minute."}', 503, ['Content-Type' => 'application/json', 'Retry-After' => '60']);
        }
        // the public demo (2.6) offers no Claude connection: anyone could connect to the shared admin
        if (\Kaleta\Core\Demo::active() && preg_match('#^/(mcp|oauth|\.well-known/oauth|\.well-known/openid)#', $request->path())) {
            return new Response('{"error":"The Claude connection is switched off in the public demo."}', 403, ['Content-Type' => 'application/json']);
        }
        // OAuth for the Claude connector (metadata, registration, tokens) – runs in maintenance mode too, just like /mcp
        if (($oauth = (new OAuth($this->app))->handle($request->path())) !== null) {
            return $oauth;
        }
        // 3.31.2 (N102): /ulohy runs in maintenance mode like /mcp does – the check after an update (?probe=, a one-time code)
        // and cron (?token=) are not visitors. Before, a site in maintenance mode failed that check, an update was rolled
        // back and background tasks stopped; both addresses still answer 403 without their code.
        if ($this->app->settings()->bool('maintenance') && !in_array($request->path(), ['/mcp', '/ulohy'], true) && $this->app->auth()->user() === null) {
            return $this->routeMaintenance();
        }
        // an old numeric WordPress URL /?p=123 (after import): its path is the home page, which always exists, so the redirect
        // on a 404 error would never be reached – it is therefore looked up by the parameter, even before the cache
        // 3.9: also ?page_id=123 (a WordPress page) and Polylang's language home ?lang=en, stored as ?lang=en by the import
        $post = $request->getInt('p') > 0 ? $request->getInt('p') : $request->getInt('page_id');
        $lang = \Kaleta\Core\Language::isTag($request->get('lang')) ? $request->get('lang') : '';
        if (($post > 0 || $lang !== '') && $request->path() === '/' && Extensions::isEnabled($this->app->settings(), 'presmerovani')
            && ($oldAddress = $this->routeOldWordPressAddress($post > 0 ? '?p=' . $post : '?lang=' . $lang)) !== null) {
            return $oldAddress;
        }
        // 3.15 (N10): a file waiting for approval (Core\MediaStaging) – for a signed-in user and a draft preview; everyone
        // else gets the usual 404, unless published content already shows it
        if (str_starts_with($request->path(), '/media/')
            && ($staged = \Kaleta\Core\MediaStaging::serve($this->app, $request->path(), fn (): bool => $this->sitePreview || \Kaleta\Core\MediaStaging::hasPreview($this->app), (string) ($_SERVER['HTTP_ACCEPT'] ?? ''))) !== null) {
            return $staged;
        }
        // 3.38: the customer's quote (Front\QuotePage) – a bearer link to one sent quote, before the cache and never stored in it;
        // a wrong, withdrawn or expired token is the plain not-found page (no detail, not logged among the addresses not found)
        if (preg_match('#^/quote/([a-f0-9]{64})(\.pdf)?$#D', $request->path(), $m) === 1) { // 3.40: <token>.pdf = the same quote as a PDF
            return $this->routeQuote($m);
        }
        if (($cached = PageCache::load($this->app)) !== null) {
            return $cached;
        }

        return $this->route($request->path(), $request->isPost()) ?? $this->notFound();
    }

    /** The answer of the first row of ROUTES that matches the path and the method and does not pass, or null. */
    private function route(string $path, bool $isPost): ?Response
    {
        foreach (self::ROUTES as [$method, $pattern, $handler]) {
            if ($method === 'POST' && !$isPost) {
                continue;
            }
            $match = [$path];
            if (self::matches($pattern, $path, $match) && ($response = $this->{$handler}($match)) !== null) {
                return $response;
            }
        }

        return null;
    }

    /**
     * Does a row of ROUTES take the path: an exact path is equal, a pattern ('#^…') matches and fills $match with its groups.
     *
     * @param array<int|string, string> $match
     */
    private static function matches(string $pattern, string $path, array &$match): bool
    {
        return str_starts_with($pattern, '#^') ? preg_match($pattern, $path, $match) === 1 : $pattern === $path;
    }

    /** The maintenance page for a visitor (3.31.2 N102): 503, or 200 for the update's own check of the home page. */
    private function routeMaintenance(): Response
    {
        $request = $this->app->request;
        // while an update checks itself (update_probe is set for those few seconds), its own request for the home page
        // gets the maintenance page with 200: the updater of 3.31.1 and older reads a 503 as "the new version is broken"
        // and would roll this very release back. The page is the same; everyone else gets 503 as always.
        $selfCheck = $this->app->settings()->get('update_probe') !== '' && str_starts_with((string) ($request->serverValues()['HTTP_USER_AGENT'] ?? ''), 'Kaleta-update-check/');

        return new Response('<!doctype html><html lang="' . e(Language::tag(Language::code())) . '"' . Language::dirAttribute(Language::code()) . '><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($this->app->settings()->get('site_name')) . '</title>'
            . '<body style="font:18px/1.5 system-ui,sans-serif;display:grid;place-items:center;min-height:90vh;margin:0;padding:24px;text-align:center"><div><h1 style="font-size:28px">' . e($this->app->settings()->get('site_name'))
            . '</h1><p>' . e($this->app->settings()->get('maintenance_text')) . '</p></div>', $selfCheck ? 200 : 503, ['Content-Type' => 'text/html; charset=utf-8', 'Retry-After' => '3600', 'Cache-Control' => 'no-store']);
    }

    /**
     * 4.0 (CORE-13): the answer on a database below the baseline. A client of the Claude connection (/mcp, OAuth) gets a clear
     * JSON-RPC error, everyone else the maintenance page – with 200 for the update's own check of the home page, as always.
     */
    private function routeBelowBaseline(): Response
    {
        $text = 'Kaleta 4.0 cannot run on this database yet. Install the newest Kaleta 3.x first, let it finish updating the database, then 4.0.';
        if (preg_match('#^/(mcp|oauth|\.well-known/oauth|\.well-known/openid)#', $this->app->request->path()) === 1) {
            $message = json_decode((string) file_get_contents('php://input'), true);
            $id = is_array($message) ? $message['id'] ?? null : null;

            return Response::json(['jsonrpc' => '2.0', 'id' => is_int($id) || is_string($id) ? $id : null, 'error' => ['code' => -32000, 'message' => $text]], 503, ['Retry-After' => '3600']);
        }

        return $this->routeMaintenance();
    }

    /** The stored redirect of an old WordPress parameter address (?p=123, ?page_id=123, ?lang=en), or null to go on. */
    private function routeOldWordPressAddress(string $source): ?Response
    {
        // 3.19: the exact address; a row not normalised yet (written by 3.18 after a rollback, a restored backup – N319-5)
        // by its stored address until the job fills it
        $target = $this->app->db()->one('SELECT idp, na_adresu, typ FROM {presmerovani} WHERE source_norm = ? OR (source_norm IS NULL AND z_adresy = ?) ORDER BY source_norm IS NULL, idp LIMIT 1',
            [\Kaleta\Core\RedirectSources::normalize($source), $source]);
        if ($target === null) {
            return null;
        }
        $this->app->db()->run('UPDATE {presmerovani} SET pocet = pocet + 1 WHERE idp = ?', [$target['idp']]);

        return $this->ruleResponse((string) $target['na_adresu'], (int) $target['typ']);
    }

    /** @param array<int|string, string> $m the customer's quote: [1] its token, [2] '.pdf' for the PDF (3.38, 3.40) */
    private function routeQuote(array $m): Response
    {
        $pdf = ($m[2] ?? '') !== '';
        if ($this->app->request->isPost() && !$pdf) {
            return QuoteDecision::response($this->app, $m[1]) ?? $this->notFoundPage(404); // 3.40: the customer accepts or declines (bound to the token)
        }

        return QuotePage::response($this->app, $m[1], $pdf) ?? $this->notFoundPage(404);
    }

    // The handlers of ROUTES, in the order of the rows. Each gets the match of its row: [0] the path, then the groups.

    /** @param array<int|string, string> $m */
    private function routeHome(array $m): Response
    {
        return $this->home();
    }

    /** @param array<int|string, string> $m */
    private function routeNewsOff(array $m): ?Response
    {
        return Extensions::isEnabled($this->app->settings(), 'novinky') ? null : $this->notFound();
    }

    /** @param array<int|string, string> $m */
    private function routeNewsList(array $m): Response
    {
        return $this->showNewsList();
    }

    /** @param array<int|string, string> $m [1] the category's slug */
    private function routeNewsCategory(array $m): Response
    {
        return $this->category($m[1]);
    }

    /** @param array<int|string, string> $m [1] the tag's slug */
    private function routeNewsTag(array $m): Response
    {
        return $this->tag($m[1]);
    }

    /** @param array<int|string, string> $m a news item as Markdown for language models (setting markdown_news): [1] its slug */
    private function routeNewsMarkdown(array $m): ?Response
    {
        if (!$this->app->settings()->bool('markdown_news')) {
            return null;
        }
        $newsItem = $this->news->bySlug($m[1]);

        return $newsItem === null
            ? $this->notFound()
            : new Response((new Seo($this->app))->newsItemMarkdown($newsItem), 200, ['Content-Type' => 'text/markdown; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
    }

    /** @param array<int|string, string> $m [1] the news item's slug */
    private function routeNewsItem(array $m): Response
    {
        return $this->newsItem($m[1]);
    }

    /** @param array<int|string, string> $m */
    private function routeSearch(array $m): Response
    {
        return $this->search();
    }

    /** @param array<int|string, string> $m */
    private function routeRss(array $m): Response
    {
        return $this->rss();
    }

    /** @param array<int|string, string> $m */
    private function routeManifest(array $m): Response
    {
        return new Response(SiteIdentity::manifest($this->app->settings(), $this->app->request->basePath()), 200, ['Content-Type' => 'application/manifest+json; charset=utf-8']);
    }

    /** @param array<int|string, string> $m */
    private function routeFavicon(array $m): Response
    {
        // browsers ask on their own; instead of a full 404 page a link to the site icon, or an empty response
        $icon = is_file(KALETA_ROOT . '/media/ikona-32.png') ? $this->app->url('media/ikona-32.png') : null;

        return $icon !== null ? Response::redirect($icon, 301) : new Response('', 204, ['Cache-Control' => 'public, max-age=86400']);
    }

    /** @param array<int|string, string> $m a share image drawn by the site (2.12, ShareImage): [1] its hash; one the site did not make is a 404 */
    private function routeShareImage(array $m): Response
    {
        return ShareImage::serve($this->app, $m[1]) ?? $this->notFound();
    }

    /** @param array<int|string, string> $m */
    private function routeRobots(array $m): Response
    {
        return new Response((new Seo($this->app))->robotsTxt(), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<int|string, string> $m */
    private function routeSitemap(array $m): Response
    {
        return new Response(PageCache::text($this->app, 'sitemap', (new Seo($this->app))->sitemapXml(...)), 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /** @param array<int|string, string> $m */
    private function routeFeed(array $m): Response
    {
        $seo = new Seo($this->app);
        $json = PageCache::text($this->app, 'feed.json|' . Language::siteColumn(), fn (): string => (string) json_encode($seo->jsonFeed($this->news->listPublished(1, 20, true)[0]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return new Response($json, 200, ['Content-Type' => 'application/feed+json; charset=utf-8']);
    }

    /** @param array<int|string, string> $m security.txt – only with a security contact set */
    private function routeSecurityTxt(array $m): ?Response
    {
        $siteSettings = $this->app->settings();
        if ($siteSettings->get('security_contact') === '') {
            return null;
        }

        return new Response(Seo::securityTxt($siteSettings->get('security_contact'), $this->app->request->origin() . $this->app->url(''),
            array_values(array_unique(array_merge([Language::defaults($siteSettings)], Language::additional($siteSettings)))), time()), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<int|string, string> $m llms.txt – only with the setting llms_txt on */
    private function routeLlms(array $m): ?Response
    {
        if (!$this->app->settings()->bool('llms_txt')) {
            return null;
        }

        return new Response(PageCache::text($this->app, 'llms|' . Language::siteColumn(), (new Seo($this->app))->llmsTxt(...)), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<int|string, string> $m the IndexNow key file: its name and its content are the key; any other .txt passes */
    private function routeIndexNowKey(array $m): ?Response
    {
        $indexNowKey = $this->app->settings()->get('indexnow_key');
        if ($indexNowKey === '' || $m[0] !== '/' . $indexNowKey . '.txt') {
            return null;
        }

        return new Response($indexNowKey, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<int|string, string> $m */
    private function routeConsentLog(array $m): Response
    {
        $request = $this->app->request;
        // cookie consent log: without the IP address, only a random identifier from the visitor's cookie
        $category = implode(',', array_intersect(explode(',', $request->post('kategorie')), ['analytika', 'marketing'])) ?: 'nic';
        $antispam = new \Kaleta\Core\Antispam($this->app->db(), $this->app->settings());
        if ($this->app->settings()->bool('cookies_log') && preg_match('/^[a-f0-9]{32}$/D', $request->post('id')) && $antispam->count(\Kaleta\Core\Firewall::limitKey($request, $this->app->settings()), 'souhlas', 0, 60) < 20) {
            $antispam->write(\Kaleta\Core\Firewall::limitKey($request, $this->app->settings()), 'souhlas', 0);
            $this->app->db()->insert('souhlasy', ['id_souhlasu' => $request->post('id'), 'cas' => date('Y-m-d H:i:s'), 'kategorie' => $category]);
        }

        return new Response('', 204);
    }

    /** @param array<int|string, string> $m */
    private function routePopupCounter(array $m): Response
    {
        $request = $this->app->request;
        // popup counters: views, closes, conversions – without cookies and without data about the visitor
        $column = ['zobrazeni' => 'zobrazeni', 'zavreni' => 'zavreni', 'konverze' => 'konverze'][$request->post('udalost')] ?? null;
        $antispam = new \Kaleta\Core\Antispam($this->app->db(), $this->app->settings());
        if ($column !== null && $request->postInt('id') > 0 && $antispam->count(\Kaleta\Core\Firewall::limitKey($request, $this->app->settings()), 'popup', 0, 60) < 60) {
            $antispam->write(\Kaleta\Core\Firewall::limitKey($request, $this->app->settings()), 'popup', 0);
            $this->app->db()->run('UPDATE {popupy} SET ' . $column . ' = ' . $column . ' + 1 WHERE idpp = ? AND aktivni = 1', [$request->postInt('id')]);
        }

        return new Response('', 204);
    }

    /** @param array<int|string, string> $m [0] the fleet address – only with the Fleet feature on */
    private function routeFleet(array $m): ?Response
    {
        if (!Extensions::isEnabled($this->app->settings(), 'fleet')) {
            return null;
        }
        // the fleet console (2.9): sites pair with it and report to it, every request signed by the site's own key;
        // 2.16: a paired site asks for the shared design kit the same way; 3.26.1: and for its own uptime days
        $body = (string) file_get_contents('php://input', false, null, 0, 1_000_000);
        $signature = (string) ($this->app->request->serverValues()['HTTP_X_KALETA_SIGNATURE'] ?? '');

        return match ($m[0]) {
            '/fleet/pair' => \Kaleta\Fleet\Console::pair($this->app, $body, $signature),
            '/fleet/heartbeat' => \Kaleta\Fleet\Console::heartbeat($this->app, $body, $signature),
            '/fleet/kit' => \Kaleta\Fleet\Kit::answer($this->app, $body, $signature),
            '/fleet/uptime' => \Kaleta\Fleet\Uptime::answer($this->app, $body, $signature),
            default => \Kaleta\Fleet\Console::unpair($this->app, $body, $signature),
        };
    }

    /** @param array<int|string, string> $m 3.30: an administrator's calendar feed of the fleet's expiry dates (Fleet\Calendar) – a secret link, revocable */
    private function routeFleetCalendar(array $m): ?Response
    {
        return Extensions::isEnabled($this->app->settings(), 'fleet') ? \Kaleta\Fleet\Calendar::feed($this->app, $this->app->request->get('token')) : null;
    }

    /**
     * A page view confirmed by the visitor's browser (3.29): image/vitals.js reports it once the page is really shown;
     * rendering a page (or serving it from the page cache) no longer counts anything.
     *
     * @param array<int|string, string> $m
     */
    private function routeHit(array $m): Response
    {
        return Stats::hit($this->app);
    }

    /** @param array<int|string, string> $m real-user speed (2.8): one beacon per page view from image/vitals.js, aggregated per page and day without cookies */
    private function routeVitals(array $m): Response
    {
        return \Kaleta\Core\WebVitals::record($this->app);
    }

    /**
     * Contact clicks (2.12): a beacon from image/web.js for a click on a phone number, an e-mail address or a WhatsApp
     * link, counted as a lead per page and day without cookies.
     *
     * @param array<int|string, string> $m
     */
    private function routeConversion(array $m): Response
    {
        return \Kaleta\Core\Conversions::record($this->app);
    }

    /** @param array<int|string, string> $m */
    private function routeMcp(array $m): Response
    {
        return (new \Kaleta\Mcp\Server($this->app))->handle();
    }

    /** @param array<int|string, string> $m a gated download (2.11, Core\Documents): the file arrives by e-mail after a form is sent, as a signed link; [1] the link */
    private function routeDownload(array $m): Response
    {
        return \Kaleta\Core\Documents::gatedDownload($this->app, $m[1]) ?? $this->notFound();
    }

    /**
     * Odber: sign-up from the element (only with Newsletter enabled); confirmation and unsubscribe by a link from the
     * e-mail always work – even after the extension is disabled, unsubscribing from already sent e-mails must work.
     *
     * @param array<int|string, string> $m
     */
    private function routeSubscription(array $m): ?Response
    {
        $request = $this->app->request;
        $subscriptionLink = $request->get('confirm') !== '' || $request->get('unsubscribe') !== '';
        if (!$subscriptionLink && !Extensions::isEnabled($this->app->settings(), 'newsletter')) {
            return null;
        }
        $subscription = new Subscription($this->app);
        if ($request->isPost() && !$subscriptionLink) {
            $back = $request->post('zpet');
            $back = preg_match('~^/[^\s\\\\?#]*$~D', $back) && !str_starts_with($back, '//') ? $back : $this->app->url('');
            $anchor = preg_match('/^[a-z0-9-]{1,60}$/D', $request->post('kotva')) ? '#' . $request->post('kotva') : '';

            return Response::redirect($back . '?subscription=' . $subscription->subscribe() . $anchor, 303);
        }
        [$heading, $content] = $subscription->link();
        $this->context()->types['tlacitko'] = true; // the look of the site's buttons

        return $this->page($heading, '<header class="vypis-hlavicka"><h1>' . e($heading) . '</h1></header>' . $content . '<p><a href="' . e($this->app->url('')) . '">' . e(t('Zpět na úvod')) . '</a></p>', ['noindex' => true, 'soukroma' => true]);
    }

    /**
     * 3.40: the link of the talent pool's renewal e-mail (Front\ApplicationConsent) – it keeps working when the feature is
     * switched off (an applicant may always ask for the deletion); never cached (noindex), private.
     *
     * @param array<int|string, string> $m [1] its token
     */
    private function routeApplicationConsent(array $m): Response
    {
        [$heading, $content] = ApplicationConsent::page($this->app, $m[1]);
        $this->context()->types['tlacitko'] = true; // the look of the site's buttons

        return $this->page($heading, '<header class="vypis-hlavicka"><h1>' . e($heading) . '</h1></header>' . $content, ['noindex' => true, 'soukroma' => true]);
    }

    /** @param array<int|string, string> $m a sent form – only with the Enquiries feature on */
    private function routeForm(array $m): ?Response
    {
        return Extensions::isEnabled($this->app->settings(), 'poptavky') ? (new Forms($this->app))->process() : null;
    }

    /**
     * Online booking (3.0, Front\Booking): the free days and times as JSON, the booking itself, the customer's cancel page and
     * the .ics file – the links in the e-mails carry a token only the customer has. The booking itself and the free times
     * only while the Bookings feature is on (3.2); the cancel page and the .ics file keep working when it is switched off,
     * so people who booked can still cancel or add the appointment to their calendar (3.2.3).
     *
     * @param array<int|string, string> $m
     */
    private function routeBooking(array $m): ?Response
    {
        return \Kaleta\Core\Booking::isOn($this->app->settings()) ? (new Booking($this->app))->process() : null;
    }

    /** @param array<int|string, string> $m [0] /_booking/days or /_booking/slots – only with the Bookings feature on */
    private function routeBookingAvailability(array $m): ?Response
    {
        return \Kaleta\Core\Booking::isOn($this->app->settings()) ? (new Booking($this->app))->availability(substr($m[0], 10)) : null;
    }

    /** @param array<int|string, string> $m the customer's cancel page of a booking: [1] its token – private (4.1.7), as every page whose address is the customer's key */
    private function routeBookingCancel(array $m): Response
    {
        [$heading, $content, $status] = (new Booking($this->app))->cancelPage($m[1]);
        $this->context()->types['tlacitko'] = true;

        return $this->page($heading, '<header class="vypis-hlavicka"><h1>' . e($heading) . '</h1></header>' . $content . '<p><a href="' . e($this->app->url('')) . '">' . e(t('Zpět na úvod')) . '</a></p>', ['noindex' => true, 'soukroma' => true], $status);
    }

    /** @param array<int|string, string> $m the customer's page to choose one of the proposed times: [1] its token */
    private function routeBookingChoose(array $m): Response
    {
        [$heading, $content, $status] = (new Booking($this->app))->choosePage($m[1]);
        $this->context()->types['tlacitko'] = true;

        return $this->page($heading, '<header class="vypis-hlavicka"><h1>' . e($heading) . '</h1></header>' . $content . '<p><a href="' . e($this->app->url('')) . '">' . e(t('Zpět na úvod')) . '</a></p>', ['noindex' => true, 'soukroma' => true], $status);
    }

    /** @param array<int|string, string> $m the booking's .ics file: [1] its token */
    private function routeBookingIcs(array $m): Response
    {
        return (new Booking($this->app))->ics($m[1]) ?? $this->notFound();
    }

    /** @param array<int|string, string> $m POST /_preorder – only with the Pre-orders feature on */
    private function routePreorder(array $m): ?Response
    {
        return \Kaleta\Core\Preorders::isOn($this->app->settings()) ? (new Preorder($this->app))->process() : null;
    }

    /** @param array<int|string, string> $m the customer's cancel page of a pre-order: [1] its token */
    private function routePreorderCancel(array $m): ?Response
    {
        if (!\Kaleta\Core\Preorders::isOn($this->app->settings())) {
            return null;
        }
        [$heading, $content, $status] = (new Preorder($this->app))->cancelPage($m[1]);
        $this->context()->types['tlacitko'] = true;

        return $this->page($heading, '<header class="vypis-hlavicka"><h1>' . e($heading) . '</h1></header>' . $content . '<p><a href="' . e($this->app->url('')) . '">' . e(t('Zpět na úvod')) . '</a></p>', ['noindex' => true, 'soukroma' => true], $status);
    }

    /** @param array<int|string, string> $m /ulohy?probe= (the first of the two /ulohy rows); without ?probe= it passes to cron */
    private function routeUpdateProbe(array $m): ?Response
    {
        $request = $this->app->request;
        if ($request->get('probe') === '') {
            return null;
        }
        // 2.8: right after an update the Updater asks whether the new version runs – a one-time code, valid only during the update
        $probe = $this->app->settings()->get('update_probe');

        return $probe !== '' && hash_equals($probe, $request->get('probe'))
            ? new Response('KALETA-PROBE ' . KALETA_VERSION . "\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'])
            : new Response(t('Invalid token.') . "\n", 403, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<int|string, string> $m */
    private function routeTasks(array $m): Response
    {
        $request = $this->app->request;
        // background tasks for cron: this way low-traffic sites publish a scheduled news item and send mail on time
        $token = $this->app->settings()->get('tasks_token');
        if ($token === '' || !hash_equals($token, $request->get('token'))) {
            return new Response(t('Invalid token.') . "\n", 403, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $done = [];
        $this->app->settings()->set('tasks_last_run', (string) time()); // newsletters are sent only while cron runs
        @set_time_limit(90);
        try {
            foreach (\Kaleta\Core\Scheduler::run($this->app, 'cron', 50.0) as $job => $result) { // 2.8: every due job (Core\Scheduler)
                $done[] = $job . ': ' . $result;
            }
        } catch (\Throwable $e) {
            $done[] = 'error: ' . $e->getMessage();
        }

        return new Response('OK ' . date('c') . ' ' . implode(', ', $done) . "\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** @param array<int|string, string> $m screen mode (2.11): the kiosk page for a TV in the reception – only with the mode on and the right secret [1], otherwise 404 */
    private function routeScreen(array $m): Response
    {
        return Screen::opens($this->app->settings()->bool('screen_mode'), $this->app->settings()->get('screen_secret'), $m[1]) ? Screen::response($this->app) : $this->notFound();
    }

    /** @param array<int|string, string> $m */
    private function routeHealth(array $m): Response
    {
        $request = $this->app->request;
        $token = $this->app->settings()->get('health_token');
        if ($token === '' || !hash_equals($token, $request->get('token'))) {
            return Response::json(['chyba' => 'Invalid token.'], 403);
        }
        // monitoring always gets the texts in Czech - they must not change with the language of the shown site version
        // N319-7: without the database's own error text and the old addresses of colliding redirects (counts only)
        \Kaleta\Builder\ListFilters::refresh($this->app, 3600); // 3.56 (D3): a monitoring poll scans the list filters at most once an hour
        $checks = Language::runWith('cs', fn (): array => \Kaleta\Core\Health::checks($this->app, false, false));

        return Response::json(['stav' => \Kaleta\Core\Health::summary($checks), 'verze' => KALETA_VERSION, 'cas' => date('c'), 'kontroly' => $checks]);
    }

    /** @param array<int|string, string> $m [0] the path: a page of this language version with this slug, or null */
    private function routePage(array $m): ?Response
    {
        $request = $this->app->request;
        $path = $m[0];
        // a hidden page is visible only in the builder preview (whoever can edit pages) and via a signed preview link
        // (?preview_key=…, Core\Preview)
        $showHidden = $this->sitePreview || ($request->get('build') === 'koncept' && ($this->app->auth()->hasModule('pages') || $request->get('preview_key') !== ''));
        $page = $this->app->db()->one('SELECT * FROM {stranky} WHERE seo_link = ? AND jazyk = ? AND smazano IS NULL' . ($showHidden ? '' : ' AND zobrazit = 1'), [ltrim($path, '/'), Language::siteColumn()]);
        if ($page !== null && !$page['zobrazit'] && !$this->canSeeDraft('stranka:' . (int) $page['ids'])) {
            $page = null;
        }
        if ($page === null) {
            return null;
        }
        if ((int) $page['ids'] === $this->homePageId(Language::siteColumn()) && !$showHidden) {
            return Response::redirect($this->app->url(''), 301); // the home page has only one URL – the site root
        }

        return $this->showPage($page, ltrim($path, '/'));
    }

    /**
     * 4.0.5: a page of this language version as Markdown for language models (setting markdown_news). Whether it may be read
     * is decided in Seo::hasPageMarkdown; a page without a Markdown version passes on to the not-found page. The home page
     * answers here too, under its own slug.
     *
     * @param array<int|string, string> $m [1] the page's slug
     */
    private function routePageMarkdown(array $m): ?Response
    {
        $page = $this->app->db()->one('SELECT * FROM {stranky} WHERE seo_link = ? AND jazyk = ?', [$m[1], Language::siteColumn()]);
        $markdown = $page === null ? null : (new Seo($this->app))->pageMarkdown($page, (int) $page['ids'] === $this->homePageId(Language::siteColumn()));

        return $markdown === null ? null : new Response($markdown, 200, ['Content-Type' => 'text/markdown; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
    }

    /** @param array<int|string, string> $m [1] a library section, for whoever can edit pages; ?template= (4.3) a page layout or a site part template */
    private function routeSectionPreview(array $m): ?Response
    {
        if (($template = $this->app->request->get('template')) !== '') {
            return $this->previewTemplate($m[1], $template);
        }

        return $this->app->auth()->hasModule('pages') ? $this->previewSection($m[1]) : null;
    }

    /** @param array<int|string, string> $m [1] the pop-up's id */
    private function routePopupPreview(array $m): Response
    {
        return $this->previewPopup((int) $m[1]);
    }

    /** @param array<int|string, string> $m [1] the component's id – 3.22 (C9): for the Appearance area too */
    private function routeComponentPreview(array $m): ?Response
    {
        return $this->app->auth()->hasAppearanceArea() ? $this->previewComponent((int) $m[1]) : null;
    }

    /** @param array<int|string, string> $m [1] a collection, [2] an item: its calendar file, or null */
    private function routeCalendarFile(array $m): ?Response
    {
        return $this->calendarFile($m[1], $m[2] ?? '');
    }

    /** @param array<int|string, string> $m [1] the testimonial request's token */
    private function routeTestimonial(array $m): Response
    {
        return $this->testimonialPage($m[1]);
    }

    /** @param array<int|string, string> $m a comment on a draft from a shared preview link that allows comments (2.15, Core\DraftComments) */
    private function routeDraftComment(array $m): Response
    {
        return (new DraftComments($this->app))->post();
    }

    /** @param array<int|string, string> $m [0] /_report or /_report/follow – only with the whistleblowing channel on */
    private function routeWhistleblowing(array $m): ?Response
    {
        if (!\Kaleta\Core\Whistleblowing::isOn($this->app->settings())) {
            return null;
        }
        // the whistleblowing channel (2.14): the report form and the follow-up by case number and code; a private page –
        // no statistics (noindex), no cache, no tracking codes, no cookie bar (meta soukroma)
        [$title, $html, $status] = (new Whistleblowing($this->app))->render($m[0] === '/_report/follow');
        $k = $this->context();
        $k->types['formular'] = true; // the form styles
        $k->withoutCache = true;

        return $this->systemPage($title, $html, ['stavba' => true, 'noindex' => true, 'soukroma' => true], $status);
    }

    /** @param array<int|string, string> $m [1] the collection */
    private function routeCompare(array $m): Response
    {
        return $this->compareProducts($m[1]);
    }

    /** @param array<int|string, string> $m [1] the collection, [2] the item (the news have their own rows) */
    private function routeCollectionItem(array $m): ?Response
    {
        return $m[1] !== 'novinky' ? $this->showCollectionItem($m[1], $m[2]) : null;
    }

    /** @param array<int|string, string> $m the stable address of a document's current file (2.11, Core\Documents): [1] the collection, [2] the item */
    private function routeDocumentLatest(array $m): ?Response
    {
        return $m[1] !== 'novinky' ? \Kaleta\Core\Documents::latest($this->app, $m[1], $m[2]) ?? $this->notFound() : null;
    }

    /** @param array<int|string, string> $m a subcategory page of a collection (3.7): [1] the collection, [2] the category, [3] the subcategory; "latest" is no category address (CollectionCategories::RESERVED_SLUGS) */
    private function routeCollectionCategory(array $m): ?Response
    {
        return $m[1] !== 'novinky' ? $this->showCollectionCategory($m[1], $m[3], $m[2]) ?? $this->notFound() : null;
    }

    /** @param array<int|string, string> $m the category template in the builder before the collection has a category (only with the draft): [1] the collection */
    private function routeCategoryTemplate(array $m): Response
    {
        return $this->showCollectionCategory($m[1], '_kategorie', null) ?? $this->notFound();
    }

    /**
     * Preview of a ready-made library section for the builder panel: only the section in the site's appearance, without
     * header and footer. Library classes are only rendered from their default style – nothing is written to the site.
     */
    private function previewSection(string $key): Response
    {
        // a section of a preset's collection shows the site's own stores – never kept by the browser, they change as they are added
        $section = \Kaleta\Builder\Library::section($key, Language::code(), $this->app->db());
        if ($section === null) {
            return $this->notFound();
        }
        $k = new \Kaleta\Builder\Context($this->app);
        $html = \Kaleta\Builder\Build::html(['deti' => [$section['prvek']]], $k);
        $classes = '';
        foreach ($section['tridy'] as $t) {
            $classes .= \Kaleta\Builder\Style::css('.' . $t, \Kaleta\Builder\Library::CLASSES[$t] ?? []);
        }
        $k->classes = []; // class styles above come from the library, not from the site database (the class may not exist on the site yet)
        $siteSettings = $this->app->settings();
        $css = \Kaleta\Builder\DesignSystem::css(\Kaleta\Builder\DesignSystem::load($siteSettings), $this->app->request->basePath()) . \Kaleta\Builder\Build::css($this->app->db(), $k) . '@layer tridy {' . $classes . '}';
        $layout = $this->app->url('image/sablona.css');

        return new Response('<!doctype html><html lang="' . e(Language::tag(Language::code())) . '"' . Language::dirAttribute(Language::code()) . '><head><meta charset="utf-8"><meta name="robots" content="noindex">'
            . '<link rel="stylesheet" href="' . e($layout) . '"><link rel="stylesheet" href="' . e($this->app->url('image/web.css')) . '"><style>' . $css . 'body{margin:0}</style></head>'
            . '<body><main class="stavba">' . $html . '</main></body></html>', 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => \Kaleta\Builder\Library::showsCollection($key) ? 'no-store' : 'private, max-age=300']);
    }

    /**
     * 4.3: a miniature for the pickers of the administration – a page layout (?template=page, Library::PAGE_TEMPLATES), a site
     * part template (?template=<type>, PartTemplates) or, with the key "current", the part as visitors see it now. The site's
     * published look and its own classes, nothing is written. Never kept, never indexed, and its policy lets nothing act:
     * no script, no form, no frame inside.
     */
    private function previewTemplate(string $key, string $template): ?Response
    {
        [$db, $siteSettings, $auth] = [$this->app->db(), $this->app->settings(), $this->app->auth()];
        $language = Language::code();
        if ($template === 'page') {
            $sections = $auth->hasModule('pages') ? \Kaleta\Builder\Library::PAGE_TEMPLATES[$key][1] ?? [] : [];
            $build = $sections === [] ? null : \Kaleta\Builder\Library::assemble($sections, t('Nadpis stránky'), $language, db: $db)[0];
        } elseif (isset(\Kaleta\Builder\SiteParts::TYPES[$template]) && $auth->hasAppearanceArea()) {
            $build = $key === 'current' ? $this->currentPart($template)
                : \Kaleta\Builder\PartTemplates::build($template, $key, $language, Extensions::enabled($siteSettings));
        } else {
            $build = null;
        }
        if ($build === null) {
            return null;
        }
        $k = $this->context();
        $k->menu = ['hlavni' => $this->menu('hlavni'), 'paticka' => $this->menu('paticka')];
        $k->languageList = $this->languages(null); // the languages of the site, as on its home page
        $k->languages = $k->languageList === [] ? '' : $this->view->render('jazyky', ['jazyky' => $k->languageList]);
        $k->newsItem = $template === 'novinka' ? \Kaleta\Builder\NewsWrapper::values(\Kaleta\Builder\NewsWrapper::sample(), $this->app->url(...)) : null;
        // the place of the system content in a wrapper: a heading and lines of text, drawn without words
        $k->content = implode('', array_map(fn (string $size): string => '<div style="' . $size . ';margin-block:0 1.5rem;border-radius:6px;background:currentColor;opacity:.16"></div>',
            ['width:45%;height:3rem', 'width:95%;height:1.1rem', 'width:88%;height:1.1rem', 'width:92%;height:1.1rem', 'width:60%;height:1.1rem']));
        // a field that takes the focus (the search of a header) must not ask for it in a miniature
        $html = (string) preg_replace('/(<(?:input|textarea|button|select)\b[^>]*?)\sautofocus\b/', '$1', \Kaleta\Builder\Build::html($build, $k));
        // a class of the library the site does not have yet gets its default style; the site's own version of a class wins, as on the new page
        $own = array_column($db->all('SELECT nazev FROM {tridy}'), 'nazev');
        $classes = '';
        foreach (array_diff(array_keys($k->classes), $own) as $name) {
            $classes .= \Kaleta\Builder\Style::css('.' . $name, \Kaleta\Builder\Library::CLASSES[$name] ?? []);
        }
        $css = \Kaleta\Builder\DesignSystem::css(\Kaleta\Builder\DesignSystem::load($siteSettings), $this->app->request->basePath()) . \Kaleta\Builder\Build::css($db, $k) . '@layer tridy {' . $classes . '}';
        $dark = $siteSettings->get('dark_mode');

        return new Response('<!doctype html><html lang="' . e(Language::tag($language)) . '"' . Language::dirAttribute($language) . (in_array($dark, ['auto', 'tmavy'], true) ? ' data-tmavy' : '') . ($dark === 'tmavy' ? ' data-tema="tmavy"' : '')
            . '><head><meta charset="utf-8"><meta name="robots" content="noindex">'
            . '<link rel="stylesheet" href="' . e($this->app->url('image/sablona.css')) . '"><link rel="stylesheet" href="' . e($this->app->url('image/web.css')) . '"><style>' . $css . 'body{margin:0}</style></head>'
            . '<body><main class="stavba">' . $html . '</main></body></html>', 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex',
                'Content-Security-Policy' => "default-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'none'; connect-src 'none'; frame-src 'none'; object-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'"]);
    }

    /** 4.3: the site part visitors see now: the published variant (?variant=), else the published default, else what the system draws. */
    private function currentPart(string $type): array
    {
        $variant = $this->app->request->get('variant');
        $published = fn (string $v): ?array => \Kaleta\Builder\SiteParts::build($this->app->db(), $type, Language::siteColumn(), false, $v);

        return ($variant !== '' ? $published($variant) : null) ?? $published('') ?? (in_array($type, \Kaleta\Builder\SiteParts::WITH_VARIANTS, true)
            ? \Kaleta\Builder\SiteParts::defaults($type, Language::code())
            : ['v' => \Kaleta\Builder\Build::VERSION, 'deti' => [\Kaleta\Builder\Build::fresh(\Kaleta\Builder\Elements\PageContent::TYPE)]]); // without a wrapper only the content
    }

    /** Canvas of the component editor (administrator only): the draft component with default property values. */
    private function previewComponent(int $idm): Response
    {
        $component = \Kaleta\Builder\Components::byId($this->app->db(), $idm);
        if ($component === null) {
            return $this->notFound();
        }
        $k = $this->context();
        $k->item = \Kaleta\Builder\Components::values($component, []);
        $k->editor = $this->app->request->get('editor') === '1';
        $html = \Kaleta\Builder\Build::html(\Kaleta\Builder\Build::fromJson($component['stavba_koncept'] ?? $component['stavba']) ?? ['deti' => []], $k);
        [$k->item, $k->editor] = [null, false];

        return $this->systemPage($component['nazev'], $html, ['stavba' => true, 'noindex' => true]);
    }

    /**
     * The page a customer opens from a testimonial request (2.12, Core\Testimonials): their words, name and role, an optional
     * photo and two separate consents. An unknown, used or expired link is a 404. Never cached, never indexed.
     */
    private function testimonialPage(string $token): Response
    {
        $refuse = $this->app->request->get('refuse');
        if ($refuse !== '') { // 3.51: the refuse link (its code, review) works for used and expired requests too
            [$heading, $content] = (new TestimonialRefusal($this->app))->page($token, $refuse);
            $this->context()->types['tlacitko'] = true; // the look of the site's buttons

            return $this->page($heading, '<header class="vypis-hlavicka"><h1>' . e($heading) . '</h1></header>' . $content . '<p><a href="' . e($this->app->url('')) . '">' . e(t('Zpět na úvod')) . '</a></p>', ['noindex' => true, 'soukroma' => true]);
        }
        $db = $this->app->db();
        $request = \Kaleta\Core\Testimonials::find($db, $token);
        if ($request === null) {
            return $this->notFound();
        }
        $r = $this->app->request;
        $site = (string) $this->app->settings()->get('site_name');
        $consents = \Kaleta\Core\Testimonials::consents($site);
        $error = '';
        if ($r->isPost()) {
            $antispam = new \Kaleta\Core\Antispam($db, $this->app->settings());
            $answer = \Kaleta\Core\Testimonials::clean($_POST);
            $reason = $antispam->verify($r, 'testimonial|' . $token);
            if ($reason !== null) {
                $error = $reason === 'robot' ? t('The form could not be verified. Reload the page and try again.') : $reason;
            } elseif (is_string($answer)) {
                $error = $answer;
            } else {
                \Kaleta\Core\Testimonials::save($this->app, $request, $answer, is_array($_FILES['photo'] ?? null) ? $_FILES['photo'] : null);
                $html = '<div class="ka-porovnani-stranka"><h1>' . e(t('Thank you!')) . '</h1><p>' . e(t('We have received your words. We will publish them after a short check.')) . '</p></div>';

                return $this->systemPage(t('Thank you!'), $html, ['stavba' => true, 'noindex' => true, 'soukroma' => true]);
            }
        }
        $field = fn (string $name): string => e(is_scalar($_POST[$name] ?? null) ? (string) $_POST[$name] : '');
        $antispam = new \Kaleta\Core\Antispam($db, $this->app->settings());
        $title = t('Share your experience with %s', $site);
        $html = '<div class="ka-porovnani-stranka"><h1>' . e($title) . '</h1>'
            . ($error !== '' ? '<p class="ka-formular-chyba" role="alert">' . e($error) . '</p>' : '')
            . '<form class="ka-formular" method="post" enctype="multipart/form-data">' . $antispam->fields('testimonial|' . $token)
            . '<p class="ka-pole"><label for="t-text">' . e(t('Your words')) . ' <span class="ka-povinne" aria-hidden="true">*</span></label><textarea id="t-text" name="text" rows="6" maxlength="3000" required>' . $field('text') . '</textarea></p>'
            . '<p class="ka-pole"><label for="t-name">' . e(t('Your name')) . ' <span class="ka-povinne" aria-hidden="true">*</span></label><input id="t-name" name="name" maxlength="120" autocomplete="name" required value="' . $field('name') . '"></p>'
            . '<p class="ka-pole"><label for="t-role">' . e(t('Role and company (optional)')) . '</label><input id="t-role" name="role" maxlength="160" autocomplete="organization-title" value="' . $field('role') . '"></p>'
            . '<p class="ka-pole"><label for="t-photo">' . e(t('Your photo (optional)')) . '</label><input id="t-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"></p>'
            . '<p class="ka-pole ka-pole-souhlas"><label><input type="checkbox" name="consent_words" value="1" required> <span>' . e($consents['words']) . '</span></label></p>'
            . '<p class="ka-pole ka-pole-souhlas"><label><input type="checkbox" name="consent_photo" value="1"> <span>' . e($consents['photo']) . '</span></label></p>'
            . '<p class="ka-pole"><button class="ka-tlacitko ka-tlacitko--primarni" type="submit">' . e(t('Send')) . '</button></p></form></div>';
        $k = $this->context();
        $k->types['formular'] = true; // the form styles
        $k->withoutCache = true;

        return $this->systemPage($title, $html, ['stavba' => true, 'noindex' => true, 'soukroma' => true]);
    }

    /**
     * Comparison of up to four products (2.11, Builder\Products): /<collection>/_compare?i=a,b,c (or _porovnat) – their pictures, names,
     * prices and every parameter side by side. Not indexed; an unknown collection or no known item is a 404.
     */
    private function compareProducts(string $collectionSlug): Response
    {
        $db = $this->app->db();
        $collection = \Kaleta\Builder\Collections::bySlug($db, $collectionSlug);
        $fields = $collection !== null ? \Kaleta\Builder\Products::fields($collection) : null;
        $slugs = array_slice(array_values(array_unique(array_filter(explode(',', $this->app->request->get('i')), fn (string $s): bool => preg_match('/^[a-z0-9-]{1,160}$/D', $s) === 1))), 0, \Kaleta\Builder\Products::MAX_COMPARE);
        if ($collection === null || $fields === null || $slugs === []) {
            return $this->notFound();
        }
        $items = [];
        foreach ($slugs as $slug) {
            $item = $db->one('SELECT * FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ? AND jazyk = ? AND zobrazit = 1 AND smazano IS NULL', [$collection['idk'], $slug, Language::siteColumn()]);
            if ($item !== null) {
                $item['data'] = json_decode((string) $item['data'], true) ?: [];
                $items[] = $item;
            }
        }
        if ($items === []) {
            return $this->notFound();
        }
        $k = $this->context();
        $head = '';
        foreach ($items as $item) {
            $image = $fields['image'] !== '' ? (string) ($item['data'][$fields['image']] ?? '') : '';
            $price = $fields['price'] !== '' ? trim((string) ($item['data'][$fields['price']] ?? '') . ' ' . ($fields['price_note'] !== '' ? (string) ($item['data'][$fields['price_note']] ?? '') : '')) : '';
            $head .= '<th scope="col">' . ($image !== '' ? '<img src="' . e($k->image($image)) . '" alt="" loading="lazy">' : '')
                . ($collection['detail'] ? '<a href="' . e($this->app->url($collection['seo_link'] . '/' . $item['seo_link'])) . '">' . e($item['nazev']) . '</a>' : e($item['nazev']))
                . ($price !== '' ? '<br><small>' . e($price) . '</small>' : '') . '</th>';
        }
        $rows = '';
        foreach (\Kaleta\Builder\Products::comparison($fields['parameters'], $items) as [$name, $values]) {
            $rows .= '<tr><th scope="row">' . e($name) . '</th>' . implode('', array_map(fn (string $v): string => '<td>' . e($v) . '</td>', $values)) . '</tr>';
        }
        $title = t('Comparison') . ': ' . $collection['nazev'];
        $html = '<div class="ka-porovnani-stranka"><h1>' . e($title) . '</h1><div class="ka-porovnani-obal"><table class="ka-porovnani"><thead><tr><td></td>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table></div>'
            . '<p><a href="' . e($this->app->url($collection['seo_link'])) . '">' . e(t('Back to %s', (string) $collection['nazev'])) . '</a></p></div>';

        return $this->systemPage($title, $html, ['stavba' => true, 'noindex' => true]);
    }

    /**
     * iCalendar of an events collection (2.11, Core\Calendar): /<collection>.ics – upcoming events and those of the last
     * 30 days, to subscribe to; /<collection>/<item>.ics – one event to add. null = not an events collection.
     */
    private function calendarFile(string $collectionSlug, string $itemSlug): ?Response
    {
        $db = $this->app->db();
        $collection = \Kaleta\Builder\Collections::bySlug($db, $collectionSlug);
        $fields = $collection !== null ? \Kaleta\Core\Calendar::fields($collection) : null;
        $start = $fields !== null ? \Kaleta\Builder\Collections::jsonField($fields['start']) : null; // N3183-1
        if ($collection === null || $fields === null || $start === null) {
            return null;
        }
        $rows = $itemSlug !== ''
            ? $db->all('SELECT * FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ? AND jazyk = ? AND zobrazit = 1 AND smazano IS NULL', [$collection['idk'], $itemSlug, Language::siteColumn()])
            : $db->all('SELECT ' . \Kaleta\Core\SearchIndex::columns($db, 'kolekce_polozky') . ' FROM {kolekce_polozky} WHERE idk = ? AND jazyk = ? AND zobrazit = 1 AND smazano IS NULL AND ' . $start . ' >= ? ORDER BY ' . $start . ' LIMIT 500',
                [$collection['idk'], Language::siteColumn(), date('Y-m-d', strtotime('-30 days'))]);
        if ($itemSlug !== '' && $rows === []) {
            return $this->notFound();
        }
        $events = array_map(function (array $r) use ($collection): array {
            $r['data'] = json_decode((string) $r['data'], true) ?: [];

            return [$r, $collection['detail'] ? \Kaleta\Core\Mailing::absolute($this->app, $collection['seo_link'] . '/' . $r['seo_link']) : ''];
        }, $rows);
        $name = $this->app->settings()->get('site_name') . ' – ' . $collection['nazev'];
        $ics = \Kaleta\Core\Calendar::ics($collection, $events, $name, (string) (parse_url(\Kaleta\Core\Mailing::absolute($this->app, ''), PHP_URL_HOST) ?: 'kaleta'));

        return new Response($ics, 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'public, max-age=900']
            + ($itemSlug !== '' ? ['Content-Disposition' => 'attachment; filename="' . $itemSlug . '.ics"'] : []));
    }

    /**
     * Collection item page (/<collection>/<item>) by the item template from the builder. In the editor the administrator
     * sees the template draft (?build=koncept&editor=1), and when the collection has no items yet, a sample with field
     * labels (/<collection>/_ukazka).
     */
    private function showCollectionItem(string $collectionSlug, string $seo): Response
    {
        $db = $this->app->db();
        $r = $this->app->request;
        $collection = \Kaleta\Builder\Collections::bySlug($db, $collectionSlug);
        // item template in the shown site version's language; a language without its own template uses the default language's
        $template = $collection !== null ? \Kaleta\Builder\Collections::inLanguage($db, $collection, Language::siteColumn()) : null;
        // template draft: the administrator, or a signed preview of exactly this template (Core\Preview, target
        // kolekce:<idk>[:<language>])
        $draft = $template !== null && $this->wantsDraft() && ($this->app->auth()->isAdmin() || $this->canSeeDraft(\Kaleta\Builder\Collections::templateKey($template)));
        if ($collection === null) {
            return $this->notFound();
        }
        $item = $collection['detail'] || $draft
            ? $db->one('SELECT * FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ? AND jazyk = ? AND smazano IS NULL' . ($draft ? '' : ' AND zobrazit = 1'), [$collection['idk'], $seo, Language::siteColumn()])
            : null;
        // a category page (3.7) – an item with the same address wins (saving refuses the clash; an import of old data could bring one)
        if ($item === null && $seo !== '_ukazka' && ($categoryPage = $this->showCollectionCategory($collection, $seo, null)) !== null) {
            return $categoryPage;
        }
        if (!$collection['detail'] && !$draft) {
            return $this->notFound();
        }
        if ($item === null && !$draft && ($collection['hidden_redirect'] ?? '') !== ''
            // 4.1.5: 1 = the item is scheduled, its address will be a page – a browser must not remember the redirect
            && ($scheduled = $db->value('SELECT MAX(CASE WHEN smazano IS NULL AND zverejnit_od IS NOT NULL THEN 1 ELSE 0 END) FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ?', [$collection['idk'], $seo])) !== null) {
            // a hidden or deleted item (a person who left, 2.10): its old address leads to the chosen page instead of a 404
            $to = (string) $collection['hidden_redirect'];

            return Response::redirect(str_starts_with($to, 'https://') ? $to : $this->app->url(ltrim($to, '/')), (int) $scheduled === 1 ? 302 : 301);
        }
        if ($item === null && !($draft && $seo === '_ukazka')) {
            return $this->notFound();
        }
        if ($item !== null) {
            $item['data'] = json_decode((string) $item['data'], true) ?: [];
        }
        $build = \Kaleta\Builder\Build::fromJson($draft ? ($template['stavba_koncept'] ?? $template['stavba']) : $template['stavba'])
            ?? \Kaleta\Builder\Build::fromJson($draft ? ($collection['stavba_koncept'] ?? $collection['stavba']) : $collection['stavba'])
            ?? \Kaleta\Builder\Collections::defaultTemplate($collection);
        $this->breadcrumbs($this->collectionCrumb($collection), [$item['nazev'] ?? t('Sample item'), '']);
        $this->collectionItem = $item !== null ? [(int) $collection['idk'], (string) $collection['seo_link'], (string) $item['seo_link']] : null;
        $k = $this->context();
        if (\Kaleta\Core\Notices::isBoard($collection)) {
            $k->withoutCache = true; // {{notice_status}} changes with the day, not with an edit (2.11)
        }
        $k->item = $item !== null ? \Kaleta\Builder\Collections::values($collection, $item, $this->app->url(...), $this->app->db()) + \Kaleta\Core\Documents::values($this->app, $collection, $item) : \Kaleta\Builder\Collections::sample($collection);
        if (isset($k->item['_registration'])) {
            $k->withoutCache = true; // an event's page says whether it is full or over – that changes without an edit (2.11)
        }
        $k->editor = $draft && $r->get('editor') === '1';
        $k->source = 'kolekce:' . (int) $collection['idk'];
        $k->itemPage = $item !== null ? ['kolekce' => $collection, 'polozka' => $item] : null; // Previous / next item, related items by category (3.7)
        $this->pageCollection = (string) $collection['seo_link'];
        $html = \Kaleta\Builder\Build::html($build, $k);
        [$k->item, $k->editor, $k->itemPage] = [null, false, null];
        if ($item !== null && !$draft && $this->app->auth()->hasModule('collections')) {
            $this->editorLinks = [[t('Edit item'), $this->app->url('admin.php?module=collections&action=item&id=' . (int) $collection['idk'] . '&item=' . (int) $item['idp'])]];
        }

        // description and image for search engines and sharing: the item's first longer text and first image
        $description = \Kaleta\Core\ItemDescription::derived($collection['pole'], $item['data'] ?? [], (string) ($collection['schema_org'] ?? ''));
        $image = '';
        foreach ($collection['pole'] as $field) {
            $h = (string) ($item['data'][$field['klic']] ?? '');
            if ($image === '' && $field['typ'] === 'obrazek' && $h !== '') {
                $image = preg_match('#^https?://#', $h) ? $h : $this->app->request->origin() . $this->app->url(ltrim($h, '/'));
            }
        }

        // the item's own SEO fields (1.9) win over what is derived from its fields
        if ($item !== null && $item['popis'] !== '') {
            $description = (string) $item['popis'];
        }
        if ($item !== null && $item['obrazek'] !== '') {
            $image = preg_match('#^https?://#', $item['obrazek']) ? (string) $item['obrazek'] : $this->app->request->origin() . $this->app->url(ltrim((string) $item['obrazek'], '/'));
        }
        $title = $item !== null && $item['seo_titulek'] !== '' ? (string) $item['seo_titulek'] : (string) ($item['nazev'] ?? $collection['nazev']);

        return $this->systemPage($title, $html, [
            'popis' => $description, 'obrazek' => $image, 'stavba' => true, 'noindex' => $draft || !empty($item['noindex']),
            'polozka' => $item !== null ? ['kolekce' => $collection, 'polozka' => $item] : null, 'kanonicka' => (string) ($item['canonical_url'] ?? ''), // 3.22 (C13)
        ]);
    }

    /**
     * The collection level of the breadcrumbs: the page with the same slug (e.g. /navod above /navod/<article>) when it
     * exists on the site – with its title; in another language version its translation (page slugs are unique across
     * languages: /de/vergleich); otherwise the collection name without a link.
     *
     * @return array{0: string, 1: string}
     */
    private function collectionCrumb(array $collection): array
    {
        $db = $this->app->db();
        $parentPage = null;
        // with slugs per language (3.9) the page of the version itself comes first
        $main = $db->one('SELECT ids, preklad_z, jazyk, seo_link, titulek, zobrazit FROM {stranky} WHERE seo_link = ? AND smazano IS NULL ORDER BY jazyk = ? DESC LIMIT 1', [$collection['seo_link'], Language::siteColumn()]);
        if ($main !== null && $main['jazyk'] === Language::siteColumn()) {
            $parentPage = $main['zobrazit'] ? $main : null;
        } elseif ($main !== null) {
            $original = (int) ($main['preklad_z'] ?: $main['ids']);
            $parentPage = $db->one('SELECT seo_link, titulek FROM {stranky} WHERE (ids = ? OR preklad_z = ?) AND jazyk = ? AND zobrazit = 1 AND smazano IS NULL LIMIT 1', [$original, $original, Language::siteColumn()]);
        }

        return [$parentPage !== null && $parentPage['titulek'] !== '' ? (string) $parentPage['titulek'] : (string) $collection['nazev'], $parentPage !== null ? $this->app->url((string) $parentPage['seo_link']) : ''];
    }

    /**
     * A category page of a collection (3.7): /<collection>/<category> or /<collection>/<category>/<subcategory>, drawn by
     * the collection's category template (CollectionCategories::build). null = no such category here (the caller answers
     * 404). A subcategory asked for at the top level redirects to its own address; the administrator in the builder sees
     * the draft template, and /<collection>/_kategorie shows it with sample values.
     *
     * @param array<string, mixed>|string $collection the collection or its slug
     * @param string|null $parentSlug the parent's address in the URL; null = the address was the first level
     */
    private function showCollectionCategory(array|string $collection, string $slug, ?string $parentSlug): ?Response
    {
        $db = $this->app->db();
        $collection = is_string($collection) ? \Kaleta\Builder\Collections::bySlug($db, $collection) : $collection;
        if ($collection === null) {
            return null;
        }
        $language = Language::siteColumn();
        $template = \Kaleta\Builder\CollectionCategories::template($db, $collection, $language);
        $draft = $this->wantsDraft() && ($this->app->auth()->isAdmin() || $this->canSeeDraft(\Kaleta\Builder\Collections::templateKey($template)));
        $category = $slug === '_kategorie' ? null : \Kaleta\Builder\CollectionCategories::bySlug($db, (int) $collection['idk'], $slug, $language);
        if ($category === null ? !($draft && $slug === '_kategorie') : !\Kaleta\Builder\CollectionCategories::isPublic($category) && !$draft) {
            return null;
        }
        if ($category !== null && $parentSlug === null && $category['parent_id'] !== null) {
            if ($category['parent_slug'] === '') {
                return null;
            }

            return Response::redirect($this->app->url(\Kaleta\Builder\CollectionCategories::path((string) $collection['seo_link'], $category)), 301); // the address from the database, never from the request
        }
        if ($category !== null && $parentSlug !== null && ($category['parent_id'] === null || $category['parent_slug'] !== $parentSlug)) {
            return null;
        }
        $build = \Kaleta\Builder\CollectionCategories::build($db, $collection, $language, $draft);
        $levels = [$this->collectionCrumb($collection)];
        if ($category !== null && $category['parent_id'] !== null) {
            $levels[] = [$category['parent_name'], $this->app->url($collection['seo_link'] . '/' . $category['parent_slug'])];
        }
        $this->breadcrumbs(...[...$levels, [$category['name'] ?? t('Category name'), '']]);
        $this->collectionCategory = $category !== null ? [(int) $collection['idk'], (string) $collection['seo_link'], $category['id']] : null;
        $k = $this->context();
        $k->item = $category !== null ? \Kaleta\Builder\CollectionCategories::values($db, $collection, $category, $language, $this->app->url(...)) : \Kaleta\Builder\CollectionCategories::sample();
        $k->category = $category !== null ? ['idk' => (int) $collection['idk'], 'id' => $category['id'], 'ids' => \Kaleta\Builder\CollectionCategories::withChildren($db, $category['id'])] : null;
        $k->editor = $draft && $this->app->request->get('editor') === '1';
        $k->source = \Kaleta\Builder\CollectionCategories::TEMPLATE_PREFIX . (int) $collection['idk'];
        $this->pageCollection = (string) $collection['seo_link'];
        $html = \Kaleta\Builder\Build::html($build, $k);
        [$k->item, $k->editor, $k->category] = [null, false, null];
        if ($k->pastEnd) {
            $this->pastEnd = true; // ?page= past the last page of the category's items
        }
        $this->paged = $k->paged;

        $description = $category === null ? '' : ($category['seo_description'] !== '' ? $category['seo_description']
            : plain_text($category['description'], 300));
        $title = $category === null ? t('Category name') : ($category['seo_title'] !== '' ? $category['seo_title'] : $category['name']);
        $pageNumber = $k->paged ? $this->app->request->getInt('page', 1) : 1;

        return $this->systemPage($pageNumber > 1 ? t('%s – page %d', $title, $pageNumber) : $title, $html, [
            'popis' => $description, 'obrazek' => (string) ($category['image'] ?? ''), 'stavba' => true,
            'noindex' => $draft || $category === null || !\Kaleta\Builder\CollectionCategories::isPublic($category),
            'kategorie_kolekce' => $category !== null ? ['nazev' => $category['name'], 'popis' => $description] : null,
        ]);
    }

    /** Home page ID in a language version ('' = the default one; counterpart of the page from Settings); 0 = the news listing is home. */
    private function homePageId(string $language): int
    {
        return Language::homePageId($this->app->db(), $this->app->settings(), $language);
    }

    /** @return array<string, mixed>|null the page shown at the root of a language version; null = the news list (with News on) */
    private function homePage(string $language): ?array
    {
        $page = ($id = $this->homePageId($language)) > 0 ? $this->app->db()->one('SELECT * FROM {stranky} WHERE ids = ? AND zobrazit = 1', [$id]) : null;

        if ($page === null && !Extensions::isEnabled($this->app->settings(), 'novinky')) {
            // without a home page and without news: the site's first published page
            $page = $this->app->db()->one('SELECT * FROM {stranky} WHERE zobrazit = 1 AND smazano IS NULL AND jazyk = ? ORDER BY poradi, ids LIMIT 1', [$language]);
        }

        return $page;
    }

    private function home(): Response
    {
        $page = $this->homePage(Language::siteColumn());

        return $page !== null ? $this->showPage($page, '', true) : (Extensions::isEnabled($this->app->settings(), 'novinky') ? $this->showNewsList(true) : $this->notFound());
    }

    /** @param array<string, mixed> $page */
    private function showPage(array $page, string $path, bool $home = false): Response
    {
        $this->counterpart = ['stranky', 'ids', $page, ''];
        $this->isHome = $home;
        if (!$home) {
            // subpage: parent pages in the breadcrumbs too (by slug sluzby/kuchyne → sluzby)
            $levels = [];
            $segments = explode('/', (string) $page['seo_link']);
            for ($i = 1; $i < count($segments); $i++) {
                $parent = $this->app->db()->one('SELECT titulek, seo_link FROM {stranky} WHERE seo_link = ? AND jazyk = ? AND zobrazit = 1 AND smazano IS NULL', [implode('/', array_slice($segments, 0, $i)), $page['jazyk']]);
                if ($parent !== null) {
                    $levels[] = [$parent['titulek'], $this->app->url($parent['seo_link'])];
                }
            }
            $this->breadcrumbs(...[...$levels, [$page['titulek'], '']]);
        }
        // a password-protected page (2.14, Core\PageLock): the password form until the visitor enters it; editors see it
        // without one. Protected pages are noindex, so they never enter the page cache
        $locked = \Kaleta\Core\PageLock::isProtected($page);
        if ($locked && !$this->app->auth()->hasModule('pages') && !\Kaleta\Core\PageLock::isUnlocked($this->app, $page)) {
            $error = $this->app->request->isPost() ? \Kaleta\Core\PageLock::unlock($this->app, $page, $this->app->request->post('ka_heslo_stranky')) : '';
            if ($this->app->request->isPost() && $error === '') {
                return Response::redirect($this->app->url($home ? '' : (string) $page['seo_link']), 303);
            }

            $k = $this->context();
            $k->types['formular'] = true; // the form styles
            $k->withoutCache = true;

            return $this->systemPage((string) $page['titulek'], \Kaleta\Core\PageLock::form($page, $error), ['stavba' => true, 'noindex' => true], $error !== '' ? 403 : 200);
        }
        // title and data for search engines and sharing (custom title, image, noindex – as with news)
        $title = $page['seo_titulek'] !== '' ? $page['seo_titulek'] : ($home ? '' : $page['titulek']);
        $meta = [
            'popis' => $page['popis'] !== '' ? $page['popis'] : ($home ? $this->app->settings()->get('site_description') : ''),
            'hlavni' => $home, 'obrazek' => $page['obrazek'], 'noindex' => (bool) $page['noindex'] || $locked,
            'kod_hlavicky' => (string) ($page['kod_hlavicky'] ?? ''), // code in <head> of this page only (2.3)
            'kanonicka' => (string) ($page['canonical_url'] ?? ''), // the page's own canonical address (3.22, C13); '' = itself
            'markdown' => (new Seo($this->app))->hasPageMarkdown($page) ? (string) $page['seo_link'] : '', // <link> to /<slug>.md (4.0.5)
        ];
        // preview of the draft build for the editor: ?build=koncept (only whoever can edit pages), &editor=1 adds markers
        // for selecting elements
        $draft = $this->wantsDraft() && $this->canSeeDraft('stranka:' . (int) $page['ids']);
        $build = \Kaleta\Builder\Build::fromJson($draft ? ($page['stavba_koncept'] ?? $page['stavba']) : $page['stavba']);
        if ($build !== null) {
            $k = $this->context();
            $k->editor = $draft && $this->app->request->get('editor') === '1' && $this->app->request->get('part') === '';
            // comment mode (2.15, Core\DraftComments): a shared link whose key allows comments marks the elements and adds the widget
            $previewKey = $this->app->request->get('preview_key');
            $k->markIds = $draft && !$k->editor && $previewKey !== '' && \Kaleta\Core\Preview::allowsComments($this->app->db(), $this->app->settings(), 'stranka:' . (int) $page['ids'], $previewKey);
            if ($k->markIds) {
                $meta['komentare'] = (new DraftComments($this->app))->widget('stranka:' . (int) $page['ids'], $previewKey, $path);
            }
            $k->source = 'stranka:' . (int) $page['ids'];
            $html = \Kaleta\Builder\Build::html($build, $k);
            $k->editor = false;
            $k->markIds = false;
            // a draft of a live page has the builder's own preview around it; a hidden page has no other address than its draft
            if ((!$draft || !$page['zobrazit']) && $this->app->request->get('editor') !== '1' && !isset($meta['komentare']) && $this->app->auth()->hasModule('pages')) {
                $admin = 'admin.php?module=pages&id=' . (int) $page['ids'] . '&action=';
                $this->editorLinks = [
                    [t('Open in builder'), $this->app->url($admin . 'builder'), 'ka-upravit-builder'],
                    [t('Change the texts'), $this->app->url($admin . 'texts'), 'ka-upravit-texty'], // the builder needs a larger screen than a phone
                    [t('Settings'), $this->app->url($admin . 'edit')],
                ];
                $this->editorState = $this->hiddenState($page);
            }

            if ($meta['popis'] === '') {
                $meta['popis'] = self::descriptionFrom($html);
            }
            if ($draft) {
                unset($meta['markdown']);
            }

            return $this->page($title, $this->view->render('stranka', ['stranka' => $page, 'uvod' => $home, 'stavba' => $html]), [
                'stavba' => true, 'noindex' => $draft || $meta['noindex'],
            ] + $meta);
        }
        if (($form = $this->editInPlace('stranka', $page, $path)) !== null) {
            return $this->page($page['titulek'], $form, ['noindex' => true]);
        }

        if ($meta['popis'] === '') {
            $meta['popis'] = self::descriptionFrom((string) $page['text']);
        }

        return $this->page($title, $this->view->render('stranka', ['stranka' => ['text' => self::authored((string) $page['text'])] + $page, 'uvod' => $home, 'stavba' => null]), $meta);
    }

    /**
     * Add-on tokens {{ext.<slug>.<name>}} (3.0) in HTML an editor wrote – page and news text, a category description. Never over
     * a whole page: a template adds what the visitor sent (the search query), and that must not run an add-on (3.3.2, N38).
     * Builds fill them in Build::html().
     */
    private static function authored(string $html): string
    {
        return \Kaleta\Extension\Registry::fillTokens($html);
    }

    /**
     * A page without its own description (2.1): search engines get the start of its first longer paragraph, as collection
     * items do – better than no description, and the site audit still asks for a real one.
     */
    public static function descriptionFrom(string $html): string
    {
        preg_match_all('#<p\b[^>]*>(.*?)</p>#si', $html, $m);
        foreach ($m[1] as $paragraph) {
            $text = plain_text($paragraph);
            if (mb_strlen($text) >= 50) {
                return mb_strimwidth($text, 0, 160, '…');
            }
        }

        return '';
    }

    private function showNewsList(bool $home = false): Response
    {
        $this->isNewsList = true;
        $this->isHome = $home;
        $this->offerNewNews();
        $pageNumber = max(1, $this->app->request->getInt('page', 1));
        [$news, $total] = $this->news->listPublished($pageNumber);
        if (!$home) {
            $this->breadcrumbs([$this->app->settings()->newsTitle(), '']);
        }

        return $this->page($home ? '' : $this->app->settings()->newsTitle(), $this->view->render('vypis', ['nadpis' => $this->app->settings()->newsTitle(), 'popis' => ''] + $this->listVariables($news, $total, $pageNumber, $home ? '' : 'novinky')), [
            'hlavni' => $home,
            // without a site description: the list's own summary (the site name and the latest headlines)
            'popis' => $this->app->settings()->get('site_description') !== '' ? $this->app->settings()->get('site_description')
                : mb_strimwidth($this->app->settings()->newsTitle() . ' – ' . $this->app->settings()->get('site_name') . ($news !== [] ? ': ' . implode(' · ', array_column(array_slice($news, 0, 3), 'titulek')) : ''), 0, 160, '…'),
            'cast' => 'vypis',
        ]);
    }

    private function category(string $seo): Response
    {
        $category = $this->app->db()->one('SELECT * FROM {kategorie} WHERE seo_link = ? AND jazyk = ?', [$seo, Language::siteColumn()]);
        if ($category === null) {
            return $this->notFound();
        }
        $this->counterpart = ['kategorie', 'idt', $category, 'novinky/kategorie/'];
        $this->offerNewNews();
        $this->breadcrumbs([$this->app->settings()->newsTitle(), $this->app->url('novinky')], [$category['nazev'], '']);
        $pageNumber = max(1, $this->app->request->getInt('page', 1));
        [$news, $total] = $this->news->inCategory((int) $category['idt'], $pageNumber);

        return $this->page(
            $category['nazev'],
            $this->view->render('vypis', ['nadpis' => $category['nazev'], 'popis' => self::authored(\Kaleta\Core\Html::safe((string) $category['popis']))] + $this->listVariables($news, $total, $pageNumber, 'novinky/kategorie/' . $seo)),
            ['popis' => plain_text((string) $category['popis'], 300), 'cast' => 'vypis'],
        );
    }

    private function tag(string $seo): Response
    {
        // 3.19: with slugs per language (every site that could switch) the tag of this language version only – migration 0106
        // gave every version its own tag; on a site that could not switch, as in 3.14: the version's own tag first, then a
        // tag of another version (every tag from before 3.14 is '') – with the global key there is one row per slug anyway
        $tag = \Kaleta\Core\Slug::perLanguage($this->app->db())
            ? $this->app->db()->one('SELECT * FROM {stitky} WHERE seo_link = ? AND jazyk = ?', [$seo, Language::siteColumn()])
            : $this->app->db()->one("SELECT * FROM {stitky} WHERE seo_link = ? ORDER BY jazyk = ? DESC, jazyk = '' DESC LIMIT 1", [$seo, Language::siteColumn()]);
        if ($tag === null) {
            return $this->notFound();
        }
        $pageNumber = max(1, $this->app->request->getInt('page', 1));
        $this->offerNewNews();
        [$news, $total] = $this->news->withTag((int) $tag['ids'], $pageNumber);
        // a tag with a description is a topic page: intro and its own description for search engines
        $colorScheme = trim((string) $tag['popis']) !== '';

        return $this->page($colorScheme ? $tag['nazev'] : t('Štítek') . ' ' . $tag['nazev'], $this->view->render('vypis', [
            'nadpis' => ($colorScheme ? '' : '#') . $tag['nazev'], 'popis' => $colorScheme ? self::authored(\Kaleta\Core\Html::safe((string) $tag['popis'])) : '',
        ] + $this->listVariables($news, $total, $pageNumber, 'novinky/stitek/' . $seo)), [
            'popis' => $colorScheme ? plain_text((string) $tag['popis'], 300) : '',
            'cast' => 'vypis',
        ]);
    }

    private function newsItem(string $seo): Response
    {
        // 3.43 (N159): an unpublished news item only for whoever may edit it – the news section and, for an author, their own
        $preview = $this->app->request->get('preview') === '1' && $this->app->auth()->user() !== null && $this->app->auth()->hasModule('news');
        $newsItem = $this->news->bySlug($seo, $preview);
        if ($preview && $newsItem !== null && !$this->app->auth()->canPreviewArticle($newsItem)) {
            $preview = false;
            $newsItem = $this->news->bySlug($seo);
        }
        if ($newsItem === null) {
            // 4.0.7: the wrapper of a site without news is designed on a sample (NewsWrapper::previewPath)
            return $seo === \Kaleta\Builder\NewsWrapper::SAMPLE_SLUG && $this->app->request->get('part') === 'novinka' && $this->app->request->get('build') === 'koncept' && $this->canSeeDraft('cast:novinka:' . Language::siteColumn())
                ? $this->page(t('News'), ...$this->newsContent(\Kaleta\Builder\NewsWrapper::sample())) : $this->notFound();
        }
        if ($newsItem['jazyk'] !== Language::siteColumn()) {
            // the news item belongs to a different language version than the one the request came from
            if ($newsItem['jazyk'] !== '' && !in_array($newsItem['jazyk'], Language::additional($this->app->settings()), true)) {
                return $this->notFound(); // its language version is disabled: a redirect would lead back to the same URL
            }
            $this->app->languagePrefix = $newsItem['jazyk'];

            return Response::redirect($this->app->url('novinky/' . $newsItem['seo_link']) . ($preview ? '?preview=1' : ''), 301);
        }
        // editing directly on the site works with the raw text from the database (without the outline and embedded players)
        $raw = $this->app->auth()->user() === null ? null : $this->app->db()->one('SELECT * FROM {novinky} WHERE idc = ?', [$newsItem['idc']]);
        if ($raw !== null && ($form = $this->editInPlace('novinka', $raw, 'novinky/' . $newsItem['seo_link'])) !== null) {
            return $this->page($newsItem['titulek'], $form, ['noindex' => true]);
        }
        // the news item's reads are counted with the page view its visitor's browser confirms (3.29, Front\Stats::hit)

        $this->breadcrumbs([$this->app->settings()->newsTitle(), $this->app->url('novinky')], [$newsItem['tema_jm'], $this->app->url('novinky/kategorie/' . $newsItem['tema_seo'])], [$newsItem['titulek'], '']);
        $newsItem['faq_html'] = (new View([KALETA_SYSTEM . '/views/front']))->render('faq', ['faq' => Seo::faq($newsItem['faq'])]);
        $newsItem = (new NewsText($this->app))->complete($newsItem);
        $newsItem['stitky'] = $this->app->db()->all('SELECT s.nazev, s.seo_link FROM {stitky} s JOIN {novinky_stitky} cs ON cs.ids = s.ids WHERE cs.idc = ? ORDER BY ' . $this->app->db()->sortText('s.nazev'), [$newsItem['idc']]);

        [$content, $meta] = $this->newsContent($newsItem, $this->app->settings()->bool('related_news_auto') ? $this->news->similar($newsItem) : []);

        return $this->page($newsItem['seo_titulek'] !== '' ? $newsItem['seo_titulek'] : $newsItem['titulek'], $content, $meta + [
            'clanek' => $newsItem,
            'popis' => $newsItem['seo_popis'] !== '' ? $newsItem['seo_popis'] : plain_text($newsItem['uvod'], 300),
            'klicova_slova' => $newsItem['t_slova'],
            'obrazek' => $newsItem['obrazek'],
            'noindex' => (bool) $newsItem['noindex'],
            'kanonicka' => (string) ($newsItem['canonical_url'] ?? ''), // 3.22 (C13)
            'typ' => 'article',
        ]);
    }

    /**
     * The news item as its view prints it, and what its wrapper needs: the values it may place itself and the news item
     * without its header and cover (4.0.7, Builder\NewsWrapper).
     *
     * @param array<string, mixed> $newsItem
     * @param list<array<string, mixed>> $related
     * @return array{0: string, 1: array<string, mixed>} content and meta for page()
     */
    private function newsContent(array $newsItem, array $related = []): array
    {
        // what the editor wrote, its add-on tokens run once for both renders; the item itself stays as it is for the description and structured data
        $shown = array_map(self::authored(...), array_filter(array_intersect_key($newsItem, ['uvod' => 1, 'text' => 1, 'faq_html' => 1, 'obrazek_popisek_html' => 1]), is_string(...))) + $newsItem;
        $render = fn (bool $header): string => $this->view->render('novinka', [
            'novinka' => $shown,
            'url' => $this->app->url(...),
            'souvisejici' => $related,
            'zahlavi' => $header,
        ]);

        return [$render(true), ['cast' => 'novinka', 'novinka' => ['hodnoty' => \Kaleta\Builder\NewsWrapper::values($newsItem, $this->app->url(...)), 'bez_zahlavi' => fn (): string => $render(false)]]];
    }

    private function search(): Response
    {
        $q = trim(mb_substr($this->app->request->get('q'), 0, 100));
        $searching = \Kaleta\Core\Search::longEnough($q); // 3.53 (A5): two characters, or one CJK character
        // search is the site's most expensive query and is not cached: at most 30 searches per minute from one address
        $antispam = new \Kaleta\Core\Antispam($this->app->db(), $this->app->settings());
        if ($searching) {
            $visitor = \Kaleta\Core\Firewall::limitKey($this->app->request, $this->app->settings());
            if ($antispam->count($visitor, 'hledani', 0, 1) >= 30) {
                return new Response(t('Too many searches in a row. Please try again in a moment.'), 429, ['Content-Type' => 'text/plain; charset=utf-8', 'Retry-After' => '60']);
            }
            $antispam->write($visitor, 'hledani', 0);
        }
        // 3.52 (B1): one list ranked across pages, collection items and news (Core\SiteSearch), one paging; 3.54 (D3): rows
        // that wait for their search text are not found – the page says so and fills a short slice of the index first (heal)
        $found = $searching ? \Kaleta\Core\SiteSearch::find($this->app, $q, Language::siteColumn(), heal: true) : ['results' => [], 'total' => 0, 'partial' => false, 'indexing' => false, 'words' => []];
        $perPage = $this->news->perPage();
        // 3.53 (A5): the total is exact; the paging ends at the ranked results (the best CANDIDATES of each kind)
        $total = $found['total'];
        $pages = max(1, (int) ceil(count($found['results']) / $perPage));
        $pageNumber = min(max(1, $this->app->request->getInt('page', 1)), $pages);
        // 3.52 (B5): what visitors search for, for the Statistics – the first page of the results only, so paging counts once
        if ($searching && $this->app->request->getInt('page', 1) <= 1) {
            \Kaleta\Core\SiteSearch::record($this->app, $q, Language::siteColumn(), $total);
        }
        $shown = array_slice($found['results'], ($pageNumber - 1) * $perPage, $perPage);
        $results = array_map(fn (array $r, array $snippet): array => $r + ['uryvek' => \Kaleta\Core\SiteSearch::snippetHtml($snippet)],
            $shown, \Kaleta\Core\SiteSearch::snippets($this->app, $shown, $found['words']));

        return $this->page(
            $q !== '' ? t('Search: %s', $q) : t('Vyhledávání'),
            $this->view->render('vypis', ['nadpis' => t('Vyhledávání'), 'popis' => '', 'hledano' => $q, 'nalezeneStranky' => $results, 'castecne' => $found['partial'], 'indexuje' => $found['indexing'], 'zobrazeno' => count($found['results']),
                'stranky' => $searching && $total === 0 ? $this->menuPages() : []]
                + $this->listVariables([], $total, $pageNumber, 'hledani', ['q' => $q], $pages)),
            ['noindex' => true],
        );
    }

    private function rss(): Response
    {
        $xml = PageCache::text($this->app, 'rss|' . Language::siteColumn(), fn (): string => $this->view->render('rss', [
            'web' => $this->app->settings(),
            'novinky' => $this->news->listPublished(1, 20)[0],
            'adresa' => $this->app->request->origin() . $this->app->url(''),
            'odkaz' => fn (string $seo): string => $this->app->request->origin() . $this->app->url('novinky/' . $seo), // the news URL of the version (/blog, /news)
        ]));

        return new Response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=utf-8']);
    }

    /**
     * The stored redirect for an old address, null when there is none. Several forms of the address may be given – the one
     * the visitor asked for (/blog/old-post under a custom news slug) and the internal one (novinky/old-post) – and each is
     * tried with and without .html: the url_slash setting may have dropped it, while imports store old addresses as they
     * were (/2019/05/post.html). The first given form wins.
     *
     * @return array<string, mixed>|null
     */
    private function redirectRule(string ...$paths): ?array
    {
        if (!Extensions::isEnabled($this->app->settings(), 'presmerovani')) {
            return null;
        }
        $forms = self::redirectForms(...$this->redirectSources(...$paths));
        // 3.19 (data model §1.3): looked up only by the exact normal form of the old address (source_norm, utf8mb4_bin) –
        // no longer by the Czech collation of z_adresy, which also folded accents (cafe = café). Every writer fills it
        // and the job redirect_sources catches a row written otherwise; old addresses that collide are on System status.
        $normal = array_values(array_unique(array_map(\Kaleta\Core\RedirectSources::normalize(...), $forms)));
        // N319-5: a row whose source_norm is still NULL (written by 3.18 after a rollback to it, a restored older backup, a
        // writer that forgot the column) is found by its stored address as before 3.19 and normalised on the fly – compared
        // by the same exact form – and filled, so redirects never stop answering until the background job reaches it
        $stored = array_values(array_unique([...$forms, ...$normal]));
        // a pattern rule (3.6) is never an exact one, even for a visitor who typed its asterisk
        $rows = array_values(array_filter($this->app->db()->all('SELECT * FROM {presmerovani} WHERE source_norm IN (' . implode(',', array_fill(0, count($normal), '?')) . ')
            OR (source_norm IS NULL AND z_adresy IN (' . implode(',', array_fill(0, count($stored), '?')) . ')) ORDER BY idp', [...$normal, ...$stored]),
            fn (array $r): bool => !\Kaleta\Core\RedirectRules::isPattern((string) $r['z_adresy'])));
        foreach ($rows as $i => $r) {
            if ($r['source_norm'] === null) {
                $rows[$i]['source_norm'] = \Kaleta\Core\RedirectSources::normalize((string) $r['z_adresy']);
                $this->app->db()->run('UPDATE {presmerovani} SET source_norm = ? WHERE idp = ? AND source_norm IS NULL AND z_adresy = ?', [$rows[$i]['source_norm'], (int) $r['idp'], (string) $r['z_adresy']]);
            }
        }
        if (($language = $this->app->languagePrefix) !== '') { // 4.1.7: a rule without the prefix may lead to a page this version does not have
            $rows = array_values(array_filter($rows, fn (array $r): bool => str_starts_with((string) $r['source_norm'], $language . '/') || \Kaleta\Core\Audit::ruleAnswersIn($this->app->db(), $this->app->settings(), $language, (string) $r['na_adresu'])));
        }
        foreach ($forms as $form) { // in the order of preference; the address exactly as stored first, then the oldest row
            $matching = array_values(array_filter($rows, fn (array $r): bool => $r['source_norm'] === \Kaleta\Core\RedirectSources::normalize($form)));
            foreach ($matching as $row) {
                if ($row['z_adresy'] === $form) {
                    return $row;
                }
            }
            if ($matching !== []) {
                return $matching[0];
            }
        }

        return null;
    }

    /**
     * The addresses a redirect for the visited one may be stored under. With slugs per language (3.9, Core\Slug) a version's
     * redirects carry its prefix (en/old – /old may be another page's), so in a language version the prefixed form comes
     * first; the form without it still answers for redirects written before (they were shared by all versions).
     *
     * @return list<string>
     */
    private function redirectSources(string ...$paths): array
    {
        if ($this->app->languagePrefix === '' || !\Kaleta\Core\Slug::perLanguage($this->app->db())) {
            return array_values($paths);
        }

        return [...array_map(fn (string $p): string => $this->app->languagePrefix . '/' . trim($p, '/'), $paths), ...$paths];
    }

    /** The forms of the given addresses a redirect may be stored under: each as it is, without and with .html. @return list<string> */
    private static function redirectForms(string ...$paths): array
    {
        $forms = [];
        foreach ($paths as $path) {
            $path = trim($path, '/');
            $plain = (string) preg_replace('#\.html$#', '', $path);
            foreach ([$path, $plain, $plain . '.html'] as $form) {
                $forms[$form] = true;
            }
        }

        return array_map('strval', array_keys($forms));
    }

    /**
     * A pattern rule (3.6, Core\RedirectRules: /blog/* → /news/*) for an address that no page and no exact redirect
     * answered – so the patterns are read only on the way to a 404. The matched parts are percent-encoded path segments
     * and a path target goes through App::url(), so a visitor's input can never lead to another site.
     */
    private function patternRedirect(string ...$paths): ?Response
    {
        if (!Extensions::isEnabled($this->app->settings(), 'presmerovani')) {
            return null;
        }
        $rows = \Kaleta\Core\RedirectRules::patternRows($this->app->db());
        $found = $rows === [] ? null : \Kaleta\Core\RedirectRules::resolve($rows, self::redirectForms(...$this->redirectSources(...$paths)));
        if ($found === null) {
            return null;
        }
        $this->app->db()->run('UPDATE {presmerovani} SET pocet = pocet + 1 WHERE idp = ?', [$found['row']['idp']]);

        return $this->ruleResponse($found['to'], (int) ($found['row']['typ'] ?? 301));
    }

    /** A redirect saved for the path (Redirects, an import, a changed slug), or else for the other form of it; null = none. */
    private function storedRedirect(string $path, string $otherForm = ''): ?Response
    {
        $target = $this->redirectRule($path, $otherForm !== '' ? $otherForm : $path);
        if ($target === null) {
            return null;
        }
        $this->app->db()->run('UPDATE {presmerovani} SET pocet = pocet + 1 WHERE idp = ?', [$target['idp']]);

        return $this->ruleResponse((string) $target['na_adresu'], (int) ($target['typ'] ?? 301));
    }

    private function notFound(): Response
    {
        // before the site answers 404, it tries a redirect from an old URL (manual, after import and after a slug change):
        // first the address the visitor asked for (/blog/old-post under a custom news slug, as a WordPress import writes it),
        // then its internal form (novinky/old-post, as a changed news slug writes it)
        $requested = trim($this->requestedPath, '/');
        // 3.9: an old address of a language version (/en/kontakt from a WordPress import, stored with its prefix) first
        if ($this->app->languagePrefix !== '' && ($redirect = $this->storedRedirect($this->app->languagePrefix . '/' . $requested)) !== null) {
            return $redirect;
        }
        if (($redirect = $this->storedRedirect($requested, trim($this->app->request->path(), '/'))) !== null) {
            return $redirect;
        }
        // only then the pattern rules (3.6): an exact redirect always wins
        if (($redirect = $this->patternRedirect($requested, trim($this->app->request->path(), '/'))) !== null) {
            return $redirect;
        }

        // overview of not-found URLs for the administrator (Redirects), as the visitor asked for them; bots probing other
        // systems are not recorded
        $path = mb_substr($requested, 0, 255);
        if (($refused = \Kaleta\Core\Firewall::notFound($this->app, $path)) !== null) {
            return $refused; // 2.8: the fifth probe for another system in an hour blocks the address
        }
        if ($path !== '' && $this->app->request->get('part') === '' && !\Kaleta\Core\NotFound::isBot($path) && mb_check_encoding($path, 'UTF-8')
            && !\Kaleta\Core\NotFound::isPrivate($path) && !\Kaleta\Core\NotFound::isPrivate($this->app->request->path())) { // 3.38 review L2: a mangled customer's link carries its token
            try {
                \Kaleta\Core\NotFound::record($this->app->db(), $path);
            } catch (\Throwable) {
                // the overview is only an aid - a write error must not change the response
            }
        }

        return $this->notFoundPage(404);
    }

    /** The page-not-found page; 410 = an address the administrator marked as gone for good (3.6) – search engines drop it. */
    private function notFoundPage(int $status): Response
    {
        return $this->page(t('Page not found'), $this->view->render('nenalezeno', ['url' => $this->app->url(...), 'stranky' => $this->menuPages(), 'novinky' => Extensions::isEnabled($this->app->settings(), 'novinky'), 'newsTitle' => $this->app->settings()->newsTitle()]),
            // 4.1.7: a mangled customer's link still holds its token – this page takes it to no third party either
            ['noindex' => true, 'cast' => 'nenalezeno', 'soukroma' => \Kaleta\Core\NotFound::isPrivate($this->requestedPath) || \Kaleta\Core\NotFound::isPrivate($this->app->request->path())], $status);
    }

    /** Where a stored rule sends the visitor: its target, or for code 410 the not-found page with 410 Gone (3.6). */
    private function ruleResponse(string $to, int $code): Response
    {
        if ($code === 410) {
            return $this->notFoundPage(410);
        }

        return Response::redirect(preg_match('#^https?://#i', $to) ? $to : $this->app->url($to), $code === 302 ? 302 : 301);
    }

    /**
     * @param list<array<string, mixed>> $news
     * @param array<string, string> $params extra parameters of the pagination links
     * @return array<string, mixed>
     */
    private function listVariables(array $news, int $total, int $pageNumber, string $path, array $params = [], ?int $pages = null): array
    {
        $this->pastEnd = $pageNumber > 1 && $news === [] && $pages === null;
        $this->paged = true;

        return [
            'novinky' => array_map(fn (array $n): array => ['uvod' => self::authored((string) $n['uvod'])] + $n, $news),
            'celkem' => $total,
            'strana' => $pageNumber,
            'stran' => $pages ?? max(1, (int) ceil($total / $this->news->perPage())),
            'strankaUrl' => fn (int $s): string => $this->app->url($path) . (($query = http_build_query($params + ($s > 1 ? ['page' => $s] : []))) !== '' ? '?' . $query : ''),
            'hledano' => null,
            'nalezeneStranky' => [],
            'castecne' => false,
            'zobrazeno' => 0,
            'stranky' => [],
            'url' => $this->app->url(...),
        ];
    }

    /**
     * Language switcher for the template: code => [name, url, is active]. For a news item it leads to its translation,
     * otherwise to the counterpart of the page or category, and when there is none, to the version's home page.
     * An empty array = the site has a single language.
     *
     * 'hreflang' (4.0.5) is for search engines only (Seo::head), the switcher does not read it: the version has the counterpart,
     * it may be indexed (not noindex, no password) and the language is finished – so each side of a pair names the other one.
     *
     * @param array<string, mixed>|null $newsItem
     * @return array<string, array{nazev:string, url:string, aktivni:bool, preklad:bool, hreflang:bool}>
     */
    private function languages(?array $newsItem): array
    {
        $siteSettings = $this->app->settings();
        // an unfinished language (without a published translation of the home page) is not offered by the switcher; it stays
        // on its own pages
        $publishedLanguages = Language::published($siteSettings, $this->app->db());
        $additional = array_values(array_filter(Language::additional($siteSettings), fn (string $j): bool => in_array($j, $publishedLanguages, true) || $j === Language::siteColumn()));
        if ($additional === []) {
            return [];
        }
        $translations = [];
        $unlisted = []; // language => true: the counterpart exists, but search engines do not get it
        if ($newsItem !== null) {
            $original = (int) ($newsItem['preklad_z'] ?: $newsItem['idc']);
            foreach ($this->app->db()->all('SELECT jazyk, seo_link, noindex FROM {novinky} WHERE (idc = ? OR preklad_z = ?) AND visible = 1 AND datum <= ?', [$original, $original, \Kaleta\Core\Clock::now()]) as $t) {
                $translations[(string) $t['jazyk']] = 'novinky/' . $t['seo_link'];
                $unlisted[(string) $t['jazyk']] = (bool) $t['noindex'];
            }
        } elseif ($this->collectionItem !== null) {
            [$idk, $collection, $seo] = $this->collectionItem;
            foreach ($this->app->db()->all('SELECT jazyk, seo_link, noindex FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ? AND zobrazit = 1', [$idk, $seo]) as $t) {
                $translations[(string) $t['jazyk']] = $collection . '/' . $t['seo_link'];
                $unlisted[(string) $t['jazyk']] = (bool) $t['noindex'];
            }
        } elseif ($this->collectionCategory !== null) {
            // a category page (3.7): its texts in the other languages – a subcategory only where its parent has an address too
            [, $collection, $id] = $this->collectionCategory;
            foreach ($this->app->db()->all('SELECT t.language, t.slug, pt.slug AS parent_slug, c.parent_id FROM {collection_category_texts} t JOIN {collection_categories} c ON c.id = t.category_id
                    LEFT JOIN {collection_category_texts} pt ON pt.category_id = c.parent_id AND pt.language = t.language WHERE t.category_id = ? AND c.visible = 1', [$id]) as $t) {
                if ($t['parent_id'] === null || $t['parent_slug'] !== null) {
                    $translations[(string) $t['language']] = $collection . '/' . ($t['parent_slug'] !== null ? $t['parent_slug'] . '/' : '') . $t['slug'];
                }
            }
        } elseif ($this->counterpart !== null && !$this->isHome) {
            // category or page: the original + its translations
            [$table, $key, $row, $path] = $this->counterpart;
            $original = (int) ($row['preklad_z'] ?: $row[$key]);
            [$columns, $condition] = $table === 'stranky' ? [', noindex, heslo_hash', ' AND zobrazit = 1'] : ['', ''];
            foreach ($this->app->db()->all("SELECT jazyk, seo_link{$columns} FROM {{$table}} WHERE ({$key} = ? OR preklad_z = ?){$condition}", [$original, $original]) as $t) {
                $translations[(string) $t['jazyk']] = $path . $t['seo_link'];
                $unlisted[(string) $t['jazyk']] = !empty($t['noindex']) || \Kaleta\Core\PageLock::isProtected($t);
            }
        } elseif ($this->isNewsList && !$this->isHome) {
            // 4.0.5: the news list – its counterpart is the list of every version with a published news item (as in the sitemap);
            // the shown list leads to itself even while it is empty, but then search engines get no pair
            foreach ($this->app->db()->all('SELECT DISTINCT jazyk FROM {novinky} WHERE visible = 1 AND datum <= ? AND smazano IS NULL', [\Kaleta\Core\Clock::now()]) as $t) {
                $translations[(string) $t['jazyk']] = 'novinky';
            }
            $unlisted[Language::siteColumn()] = !isset($translations[Language::siteColumn()]);
            $translations[Language::siteColumn()] = 'novinky';
        }
        $root = $this->app->request->basePath() . '/';
        $suffix = \Kaleta\Core\Routes::suffix($siteSettings->get('url_slash')); // hreflang points at the canonical form (url_slash)
        $result = [];
        foreach ([Language::defaults($siteSettings), ...$additional] as $code) {
            $column = Language::column($siteSettings, $code);
            $prefix = $column === '' ? '' : $column . '/';
            // the news paths in the words of that version (/novinky, /en/news, a custom slug): a link never goes through a redirect (4.0.5)
            $path = \Kaleta\Core\Routes::publicPath($translations[$column] ?? '', $code, $this->app->db());
            $listed = isset($translations[$column]) && empty($unlisted[$column]);
            if ($this->isHome) {
                $home = $this->homePage($column);
                $listed = $home !== null ? !$home['noindex'] && !\Kaleta\Core\PageLock::isProtected($home) : Extensions::isEnabled($siteSettings, 'novinky');
            }
            $result[$code] = [
                'nazev' => Language::AVAILABLE[$code][0],
                'url' => $root . $prefix . $path . ($path !== '' && \Kaleta\Core\Routes::pageLike('/' . $path, $this->app->db()) ? $suffix : ''),
                'aktivni' => $code === Language::code(),
                'preklad' => isset($translations[$column]),
                'hreflang' => $listed && ($column === '' || in_array($code, $publishedLanguages, true)),
            ];
        }

        return $result;
    }

    /**
     * Editing a page or news item directly on the site. Without the permission it does nothing; with it, it prepares the
     * links of the editor's pill, and with ?edit=text it returns a form with the editor instead of the content.
     * The administration saves it (action save_text).
     *
     * @param array<string, mixed> $record row of ka_stranky or ka_novinky
     */
    private function editInPlace(string $type, array $record, string $path): ?string
    {
        $auth = $this->app->auth();
        if ($auth->user() === null || !($type === 'novinka' ? $auth->canEditArticle($record) : $auth->hasModule('pages'))) {
            return null;
        }
        $url = $this->app->url($path);
        if ($this->app->request->get('edit') !== 'text') {
            $settings = $this->app->url('admin.php?module=' . ($type === 'novinka' ? 'news' : 'pages') . '&action=edit&id=' . (int) ($record['idc'] ?? $record['ids']));
            if ($type === 'novinka') {
                // a draft is visible only in the preview – without it „Edit text“ would end on the Not found page
                $this->editorLinks = [[t('Edit text'), $url . ($this->app->request->get('preview') === '1' ? '?preview=1&edit=text' : '?edit=text')], [t('All settings'), $settings]];
                $this->editorState = !$record['visible'] ? t('Draft') : (strtotime((string) $record['datum']) > time() ? t('Scheduled %s', format_date($record['datum'], true)) : '');
            } elseif (!$record['zobrazit']) {
                $this->editorLinks = [[t('Edit text'), $settings]]; // a hidden page has no address to edit it on; its form holds the text
                $this->editorState = $this->hiddenState($record);
            } else {
                $this->editorLinks = [...($auth->canPublish() ? [[t('Edit text'), $url . '?edit=text']] : []), [t('Settings'), $settings]]; // only whoever may publish changes a published page
            }

            return null;
        }

        return $this->view->render('upravit', [
            'app' => $this->app, 'typ' => $type, 'zaznam' => $record,
            'zpet' => $url . ($this->app->request->get('preview') === '1' ? '?preview=1' : ''),
            'akce' => $this->app->url('admin.php?module=' . ($type === 'novinka' ? 'news' : 'pages') . '&action=save_text'),
            'chyba' => $this->app->request->get('error') === '1',
            'limit' => $this->app->request->get('error') === 'limit', // 3.8: the text was over a limit of Core\HtmlLimits
        ]);
    }

    /**
     * The state of a page visitors do not see, for the editor's pill; '' = it is on the site.
     *
     * @param array<string, mixed> $page row of ka_stranky
     */
    private function hiddenState(array $page): string
    {
        return $page['zobrazit'] ? '' : ($page['zverejnit_od'] !== null ? t('Scheduled %s', format_date($page['zverejnit_od'], true)) : t('Hidden'));
    }

    /** A list of news (all, a category, a tag): the editor's pill offers a new news item to whoever has the News section. */
    private function offerNewNews(): void
    {
        if ($this->app->auth()->hasModule('news')) {
            $this->editorLinks = [[t('New news item'), $this->app->url('admin.php?module=news&action=new')]];
        }
    }

    /**
     * The editor's pill (4.2): links to where the shown page is edited, and its state when visitors do not see it. '' = nothing
     * to edit here, or nobody signed in who may. The class also keeps image/web.js on the page (page()).
     */
    private function editorPill(): string
    {
        if ($this->editorLinks === []) {
            return '';
        }
        $html = $this->editorState !== '' ? '<span class="ka-upravit-stav">' . e($this->editorState) . '</span>' : '';
        foreach ($this->editorLinks as $link) {
            $html .= '<a' . (isset($link[2]) ? ' class="' . e($link[2]) . '"' : '') . ' href="' . e($link[1]) . '">' . e($link[0]) . '</a>';
        }

        return '<nav class="ka-upravit-zde" aria-label="' . e(t('Editing')) . '">' . $html . '</nav>';
    }

    /** @var list<array{titulek:string, seo_link:string, uvod:bool}>|null */
    private ?array $menuPages = null;

    /** Pages for the template's main navigation (the home page leads to the site root). */
    private function menuPages(): array
    {
        if ($this->menuPages === null) {
            $home = $this->homePageId(Language::siteColumn());
            $this->menuPages = array_map(
                fn (array $s): array => ['titulek' => $s['titulek'], 'seo_link' => (int) $s['ids'] === $home ? '' : $s['seo_link'], 'uvod' => (int) $s['ids'] === $home],
                $this->app->db()->all('SELECT ids, titulek, seo_link FROM {stranky} WHERE zobrazit = 1 AND v_menu = 1 AND jazyk = ? ORDER BY poradi, ' . $this->app->db()->sortText('titulek'), [Language::siteColumn()]),
            );
        }

        return $this->menuPages;
    }

    /** Breadcrumb navigation of the shown page (Breadcrumbs element and BreadcrumbList): Home and the given levels. */
    private function breadcrumbs(array ...$levels): void
    {
        $this->context()->breadcrumbs = [[t('Úvod'), $this->app->url('')], ...$levels];
    }

    /** @var array<string, list<array<string, mixed>>> location => menu items (Core\Menu) */
    private array $menu = [];

    /** @return list<array<string, mixed>> */
    private function menu(string $location): array
    {
        return $this->menu[$location] ??= \Kaleta\Core\Menu::items($this->app, $location, Language::siteColumn(), $this->homePageId(Language::siteColumn()));
    }

    /**
     * Assembles the page: wraps the content in the site layout (header with navigation, footer), adds SEO and saves it to
     * the cache.
     *
     * @param array<string, mixed> $meta
     */
    private function context(): \Kaleta\Builder\Context
    {
        if ($this->context === null) {
            $this->context = new \Kaleta\Builder\Context($this->app);
            $this->context->signedPreview = $this->sitePreview;
            // path of the shown page already for the content (filter and pagination links of a collection list, active
            // navigation item)
            $this->context->path = (string) parse_url($this->app->url(ltrim($this->app->request->path(), '/')), PHP_URL_PATH);
        }

        return $this->context;
    }

    /**
     * Site parts from the builder: the wrapper around the content (news item, listing, 404), header and footer. A part
     * without a published build returns null and the layout renders its own. In the editor the administrator sees the
     * part's draft (?part=<type>&build=koncept&editor=1).
     *
     * @param array<string, mixed> $meta
     * @return array{0: string, 1: array{hlavicka: ?string, paticka: ?string}, 2: array<string, mixed>}
     */
    /**
     * The whole-site preview (Core\Preview target "web", from preview_link or Site appearance): every page, site part and
     * collection template shows its draft and the site uses the draft look. The signed link sets a cookie, so the preview
     * stays while the visitor clicks through the site, until the link expires or ?preview_end=1 ends it. An administrator
     * in the builder (?build=koncept) sees the draft look too.
     */
    private function startSitePreview(): void
    {
        $r = $this->app->request;
        $cookiePath = $r->basePath() . '/';
        if ($r->get('preview_end') === '1') {
            setcookie('ka_nahled', '', ['expires' => 1, 'path' => $cookiePath, 'httponly' => true, 'samesite' => 'Lax']);
            unset($_COOKIE['ka_nahled']);
        }
        $key = $r->get('preview_key') !== '' ? $r->get('preview_key') : ($this->isFramed() ? '' : (string) ($_COOKIE['ka_nahled'] ?? ''));
        if ($key !== '' && \Kaleta\Core\Preview::verify($this->app->db(), $this->app->settings(), 'web', $key)) {
            $this->sitePreview = true;
            if ($r->get('preview_key') === $key && !headers_sent()) {
                setcookie('ka_nahled', $key, ['expires' => (int) strtok($key, '.'), 'path' => $cookiePath, 'httponly' => true, 'samesite' => 'Lax', 'secure' => $r->isHttps()]);
            }
        }
        // 3.5: the preview in Site appearance (?preview=vzhled) shows the saved draft look to whoever edits the appearance –
        // visitors and everyone else get the published look. 3.23: a user with the Appearance area (Auth::hasAppearanceArea,
        // an administrator always) sees it too – the menu draft they saved, in the builder and in the preview; read only,
        // publishing the look stays with the administrator
        if ($this->sitePreview || (($r->get('build') === 'koncept' || $r->get('preview') === 'vzhled') && $this->app->auth()->hasAppearanceArea())) {
            \Kaleta\Core\Look::activate($this->app->settings());
        }
        // 3.41: a draft preview of any kind gets a Content-Security-Policy (Front\Csp) – only the site's own scripts run
        if ($this->sitePreview || $r->get('build') === 'koncept' || $r->get('preview') === 'vzhled' || preg_match('#^/_(popup|komponenta)/#', $r->path()) === 1) {
            Csp::start();
        }
    }

    /**
     * 4.4.0: the preview beside a request in the administration (?framed=1, views/admin/requests/preview.php). "On the website
     * now" never shows drafts there, whatever whole-site preview this browser has open, and the frame is only looked at: no
     * editor's pill, cookie bar, marketing code or pop-up. Without a signed-in person the parameter does nothing.
     */
    private function isFramed(): bool
    {
        return $this->app->request->get('framed') === '1' && $this->app->auth()->user() !== null;
    }

    /** Draft instead of the published build: the builder and single previews (?build=koncept), or the whole-site preview. */
    private function wantsDraft(): bool
    {
        return $this->sitePreview || $this->app->request->get('build') === 'koncept';
    }

    /**
     * Can the visitor see the draft: whoever edits pages (site parts and pop-ups: the Appearance area, collection templates:
     * the administrator), or a valid signed preview
     * link of the target (or of the whole site).
     */
    private function canSeeDraft(string $target): bool
    {
        if ($this->sitePreview) {
            return true;
        }
        $auth = $this->app->auth();
        // 3.22 (C9): site parts and pop-ups also for whoever has the Appearance area
        if (str_starts_with($target, 'cast:') || str_starts_with($target, 'popup:') ? $auth->hasAppearanceArea()
            : (str_starts_with($target, 'kolekce:') || str_starts_with($target, 'kategorie:') ? $auth->isAdmin() : $auth->hasModule('pages'))) {
            return true;
        }
        $key = $this->app->request->get('preview_key');
        if ($key === '' || !\Kaleta\Core\Preview::verify($this->app->db(), $this->app->settings(), $target, $key)) {
            return false;
        }
        $this->context()->signedPreview = true;
        \Kaleta\Core\MediaStaging::previewCookie($this->app, $key); // 3.15: the preview shows the files that wait for approval too

        return true;
    }

    private function siteParts(string $content, array $meta, string $languageSwitcher, string $path): array
    {
        $r = $this->app->request;
        $db = $this->app->db();
        $k = $this->context();
        $k->menu = ['hlavni' => $this->menu('hlavni'), 'paticka' => $this->menu('paticka')];
        $k->path = $path;
        $k->languages = $languageSwitcher;
        $preview = isset(\Kaleta\Builder\SiteParts::TYPES[$r->get('part')]) && $r->get('build') === 'koncept'
            && ($this->app->auth()->hasAppearanceArea() || $this->canSeeDraft('cast:' . $r->get('part') . ':' . Language::siteColumn() . ($r->get('variant') !== '' ? ':' . $r->get('variant') : ''))) ? $r->get('part') : '';
        $editor = $r->get('editor') === '1' && ($preview !== '' || ($r->get('build') === 'koncept' && $r->get('part') === ''));
        $language = Language::siteColumn();
        // a site page can have its own header and footer variant, and since 3.6 a variant may take a kind of content (news
        // items, the news list, item pages of a collection, pages under a parent); in the variant editor ?variant= decides
        $page = ($this->counterpart[0] ?? '') === 'stranky' ? $this->counterpart[2] : null;
        $wrapper = $meta['cast'] ?? null;
        $where = ['ids' => $page !== null ? (int) $page['ids'] : null, 'nadrazena' => $page !== null && is_numeric($page['nadrazena'] ?? null) ? (int) $page['nadrazena'] : null,
            'kolekce' => $this->pageCollection, 'novinka' => $wrapper === 'novinka', 'vypis' => $wrapper === 'vypis'];
        $previewVariant = preg_match(\Kaleta\Builder\SiteParts::VARIANT_PATTERN, $r->get('variant')) ? $r->get('variant') : '';
        $allDrafts = $this->sitePreview;
        $newsItem = $meta['novinka'] ?? null;
        $render = function (string $type) use ($db, $k, $preview, $editor, $language, $where, $previewVariant, $allDrafts, $newsItem): ?string {
            try {
                $variant = $preview === $type ? $previewVariant : \Kaleta\Builder\SiteParts::variantFor($db, $type, $language, $where);
                $build = \Kaleta\Builder\SiteParts::build($db, $type, $language, $preview === $type || $allDrafts, $variant);
            } catch (\Throwable $e) {
                // a site without the table (before migration) renders the parts from the layout; 4.1.3: a page that lost its header
                // or footer is never kept in the page cache – the next visitor gets a whole one
                \Kaleta\Core\ErrorLog::write(\Kaleta\Core\ErrorLog::exception($e));
                $k->withoutCache = true;

                return null;
            }
            if ($build === null) {
                return null;
            }
            $k->editor = $editor && $preview === $type;
            $k->source = 'cast:' . $type . ':' . $language . ($variant !== '' ? ':' . $variant : '');
            if ($type === 'novinka' && $newsItem !== null && \Kaleta\Builder\NewsWrapper::isUsed($build)) {
                $k->newsItem = $newsItem['hodnoty']; // 4.0.7: for this build only, never for the header, the footer or a pop-up
                $k->content = \Kaleta\Builder\NewsWrapper::withoutHeader($build) ? $this->fillContent($newsItem['bez_zahlavi']()) : $k->content;
            }
            $html = \Kaleta\Builder\Build::html($build, $k);
            [$k->editor, $k->newsItem] = [false, null];

            return $html;
        };

        unset($meta['cast'], $meta['novinka']);
        if ($wrapper !== null) {
            $k->content = $content;
            if (($html = $render($wrapper)) !== null) {
                $content = $html;
                $meta['stavba'] = true;
            }
            $k->content = '';
        }
        $parts = ['hlavicka' => $render('hlavicka'), 'paticka' => $render('paticka')];
        $meta['popupy'] = $this->popups($k, in_array($wrapper, ['novinka', 'vypis'], true));
        if ($r->get('popup') !== '' || $this->previewPopup > 0) {
            $meta['noindex'] = true; // preview of a popup draft
        }

        if ($k->types !== []) {
            $meta['css'] = \Kaleta\Builder\Build::css($db, $k)
                // the builder canvas reloads after every change – a page transition would only flicker and report an abort in
                // the browser
                . ($editor ? '@view-transition{navigation:none}' : '');
            $meta['preload'] = $k->preload; // after Build::css(), which checks it against the classes
            if ($k->faq !== [] && !isset($meta['faq'])) {
                $meta['faq'] = $k->faq;
            }
        }
        if ($preview !== '') {
            $meta['noindex'] = true;
        }

        return [$content, $parts, $meta];
    }

    /**
     * Popups for the shown page (Builder\Popups): enabled and published, by the server rules. A draft preview
     * (?popup=<id>&build=koncept or /_popup/<id>) adds the given popup even when disabled and opens it immediately.
     */
    private function popups(\Kaleta\Builder\Context $k, bool $news): string
    {
        $r = $this->app->request;
        if ($r->get('preview') === 'vzhled' || ($r->get('editor') === '1' && !$this->previewPopup)) {
            return ''; // the preview in Appearance and the builder canvas (outside the popup builder) show the page without popups
        }
        $db = $this->app->db();
        $preview = $this->previewPopup ?: ($r->get('build') === 'koncept' && preg_match('/^\d{1,9}$/', $r->get('popup')) && $this->canSeeDraft('popup:' . $r->get('popup')) ? (int) $r->get('popup') : 0);
        try {
            $popups = \Kaleta\Builder\Popups::forPage($db, ['ids' => ($this->counterpart[0] ?? '') === 'stranky' ? (int) $this->counterpart[2]['ids'] : null,
                'kolekce' => $this->pageCollection, 'novinky' => $news, 'jazyk' => Language::code(), 'dnes' => date('Y-m-d')]);
            $draft = $preview > 0 ? \Kaleta\Builder\Popups::byId($db, $preview) : null;
        } catch (\Throwable $e) {
            \Kaleta\Core\ErrorLog::write(\Kaleta\Core\ErrorLog::exception($e)); // site before migration
            $k->withoutCache = true; // 4.1.3: the page without its pop-ups is not kept for the next visitors

            return '';
        }
        if ($draft !== null) {
            $popups = [...array_filter($popups, fn (array $p): bool => $p['idpp'] !== $preview), ['stavba' => $draft['stavba_koncept'] ?? $draft['stavba'], 'nahled' => true] + $draft];
            $k->withoutCache = true;
        }
        $html = '';
        foreach ($popups as $p) {
            $build = \Kaleta\Builder\Build::fromJson($p['stavba']);
            if ($build === null) {
                continue;
            }
            if ($p['pravidla']['od'] !== '' || $p['pravidla']['do'] !== '') {
                $k->withoutCache = true; // a popup with a date range must not stay in the page cache after it ends
            }
            $k->source = 'popup:' . $p['idpp'];
            // signed-in users (administrators, editors) view the popups, but are not counted in the counters
            $html .= \Kaleta\Builder\Popups::wrapper($p, \Kaleta\Builder\Build::html($build, $k), $this->app->auth()->user() === null ? $this->app->url('popup') : '', !empty($p['nahled']));
        }

        return $html;
    }

    /**
     * Popup for the builder and a shared preview: with editor=1 (administrator) the popup stands on the canvas for editing,
     * otherwise the draft opens over an empty site page. Without administrator permission or a valid signed link, 404.
     */
    private function previewPopup(int $idpp): Response
    {
        $p = null;
        try {
            $p = \Kaleta\Builder\Popups::byId($this->app->db(), $idpp);
        } catch (\Throwable) {
            // site before migration
        }
        if ($p === null || $this->app->request->get('build') !== 'koncept' || !$this->canSeeDraft('popup:' . $idpp)) {
            return $this->notFound();
        }
        if ($this->app->request->get('editor') === '1' && $this->app->auth()->hasAppearanceArea()) {
            $k = $this->context();
            $k->editor = true;
            $k->source = 'popup:' . $idpp;
            $html = \Kaleta\Builder\Build::html(\Kaleta\Builder\Build::fromJson($p['stavba_koncept'] ?? $p['stavba']) ?? ['deti' => []], $k);
            $k->editor = false;
            $content = '<div class="ka-popup-platno">' . \Kaleta\Builder\Popups::editorWrapper($p, $html) . '</div>';
        } else {
            $this->previewPopup = $idpp;
            $content = '<div class="ka-popup-platno"></div>';
        }

        return $this->systemPage($p['nazev'], $content, ['stavba' => true, 'noindex' => true]);
    }

    /**
     * A system page (comparison, testimonial, whistleblowing channel, password form, previews, collection items and
     * categories): ready-made HTML without the page heading of the stranka view. Its frame (.ka-porovnani-stranka) is styled in image/web.css.
     */
    private function systemPage(string $title, string $html, array $meta = [], int $status = 200): Response
    {
        return $this->page($title, $this->view->render('stranka', ['stranka' => ['titulek' => ''], 'uvod' => false, 'stavba' => $html]), $meta, $status);
    }

    /** The tokens of a content outside the builder: the cookie table and the business facts. */
    private function fillContent(string $content): string
    {
        $content = \Kaleta\Core\Privacy::fillCookieTable($content, $this->app); // {{cookie_table}} on the cookie policy page (2.14)

        return \Kaleta\Core\Facts::fill($content, $this->app);
    }

    private function page(string $title, string $content, array $meta = [], int $status = 200): Response
    {
        if ($this->pastEnd) {
            $this->pastEnd = false;
            $this->editorLinks = [];

            return $this->notFound();
        }
        $siteSettings = $this->app->settings();
        // business facts (2.10) in the content outside the builder (news, text pages), the title and the description
        $content = $this->fillContent($content);
        // add-on tokens (3.0) are not filled here: the content already holds what a visitor sent (the search query) – they are
        // filled in what editors wrote, in Build::html() and authored() (3.3.2, N38)
        $title = \Kaleta\Core\Facts::fillText($title, $this->app);
        if (is_string($meta['popis'] ?? null)) {
            $meta['popis'] = \Kaleta\Core\Facts::fillText($meta['popis'], $this->app);
        }
        $seo = new Seo($this->app);
        $newsItem = $meta['clanek'] ?? null;
        unset($meta['clanek']);
        if ($status === 200 && empty($meta['noindex'])) {
            // 3.29: the page carries the beacon that counts the view once the visitor's browser shows it (Front\Stats::hit) –
            // never in previews (a single draft, the whole-site preview of drafts, a draft build shown through a shared
            // preview link – ?build=koncept&preview_key, N329-3) or the builder (noindex), and not for signed-in users (their
            // own visits, the editing bar). Real-user speed (2.8) is measured on the same page views.
            $meta['vitals'] = \Kaleta\Core\StatsGate::isOn($this->app) && $this->app->request->get('preview') === '' && !$this->wantsDraft() && $this->app->auth()->user() === null;
        }

        if (($meta['obrazek'] ?? '') !== '' && !preg_match('#^https?://#', $meta['obrazek'])) {
            // social networks accept only a full image URL
            $meta['obrazek'] = $this->app->request->origin() . $this->app->url(ltrim((string) preg_replace('#^' . preg_quote($this->app->request->basePath(), '#') . '/#', '', $meta['obrazek']), '/'));
        }
        $meta['drobecky'] ??= $this->context()->breadcrumbs;
        $languages = $this->languages($newsItem);
        $languageSwitcher = $languages === [] ? '' : $this->view->render('jazyky', ['jazyky' => $languages]);
        // light / dark color scheme switcher for visitors – next to the languages (template, Navigation element)
        $colorScheme = in_array($this->app->settings()->get('dark_mode'), ['auto', 'tmavy'], true) && $this->app->settings()->bool('theme_switcher')
            ? $this->view->render('tema', ['vychozi' => $this->app->settings()->get('dark_mode') === 'tmavy' ? 'tmavy' : 'auto']) : '';
        $languagesHtml = $languageSwitcher . $colorScheme;
        // builder elements: Navigation adds the language switcher (optionally) and the color scheme switcher, Language
        // switcher builds from this list
        $this->context()->languageList = $languages;
        $this->context()->colorScheme = $colorScheme;
        // canonical URL: the path without parameters, with the page number for pagination (page 2 is not a copy of page 1);
        // 4.1.7: only where a list reads the number – /contact?page=7 is the page /contact
        $listPageNumber = $this->paged ? $this->app->request->getInt('page', 1) : 1;
        $canonicalUrl = $this->app->request->origin() . $this->app->url(ltrim($this->app->request->path(), '/')) . ($listPageNumber > 1 ? '?page=' . $listPageNumber : '');
        // 3.22 (C13): a page, a news item or a collection item may name another address as canonical (a copy of the original,
        // an article first published elsewhere) – it replaces the own one, so the page still has exactly one canonical link
        $ownCanonical = \Kaleta\Core\CanonicalUrl::absolute((string) ($meta['kanonicka'] ?? ''), $this->app->request->origin(), $this->app->request->basePath());
        unset($meta['kanonicka']);
        $pathForParts = (string) parse_url($canonicalUrl, PHP_URL_PATH);
        if ($ownCanonical !== '') {
            $canonicalUrl = $ownCanonical;
        }
        if ($this->sitePreview) {
            $meta['noindex'] = true; // the preview of drafts is never indexed nor cached
        }
        [$content, $parts, $meta] = $this->siteParts($content, $meta, $languageSwitcher, $pathForParts);
        $framed = $this->isFramed();
        $popups = $framed ? '' : (string) ($meta['popupy'] ?? '');
        $commentWidget = (string) ($meta['komentare'] ?? ''); // the comment widget of a shared preview (2.15)
        unset($meta['popupy'], $meta['komentare']);
        $html = $this->view->render('base', [
            'web' => $siteSettings,
            'titulek' => $title,
            'meta' => $meta + ['hlavni' => false, 'popis' => '', 'klicova_slova' => $siteSettings->get('keywords'), 'obrazek' => '', 'typ' => 'website', 'noindex' => false],
            'obsah' => $content,
            // add-ons (3.0) may add to <head> and the end of <body> – never on a private page
            'hlava' => $seo->head($title, $meta + ['jazyky' => $languages], $newsItem) . (empty($meta['soukroma']) ? \Kaleta\Extension\Registry::applyFilter('head', '') : ''),
            // a private page (meta soukroma, the whistleblowing channel) carries no marketing code, cookie bar or pop-up; the
            // accessibility toolbar for visitors (2.14) is off by default and tracks nothing
            'pata' => (empty($meta['soukroma']) && !$framed ? $seo->foot() . $popups : '') . ($siteSettings->bool('accessibility_toolbar') ? $this->view->render('pristupnost') : '')
                . ($framed ? '' : $this->editorPill())
                . $commentWidget . (empty($meta['soukroma']) ? \Kaleta\Extension\Registry::applyFilter('footer', '') : ''),
            'menu' => $this->menu('hlavni'),
            'menu_paticka' => $this->menu('paticka'),
            'menu_html' => \Kaleta\Core\Menu::html(...),
            'jazyk' => Language::code(),
            'jazyky_html' => $languagesHtml,
            'sNovinkami' => Extensions::isEnabled($siteSettings, 'novinky'), // News extension enabled (RSS links in the template)
            'casti' => $parts,
            'url' => $this->app->url(...),
            'kanonicka' => $canonicalUrl,
            'cesta' => $pathForParts, // the path of this page for the current menu item – not the canonical address of another one (N322-2)
            'oznameni' => \Kaleta\Core\Hours::noticeBar($this->app), // exceptions to the opening hours, a few days ahead (2.10)
        ]);
        $html = ImageHtml::rootMedia($html, $this->app->request->basePath());
        $html = ImageHtml::complete($this->app->db(), $html); // image dimensions and background color – less page jumping
        if ($this->sitePreview) {
            $html = (string) preg_replace('/<body[^>]*>/', '$0' . $this->previewBar(), $html, 1);
        }
        $html = $this->localizeSystemLinks($html);
        if ($this->app->request->get('editor') !== '1' && $this->app->request->get('edit') !== 'text') { // 4.1.7: what a person edits here goes back into the content
            $html = \Kaleta\Core\ReplacedImages::mark($siteSettings, $html);
        }
        // image/web.js only on pages that need it (gallery and photos in text, video, a section's background video – its pause button, sharing, tabs, carousel, before and after, modal, form,
        // counter, countdown, submenu – Esc closes it, popups, language versions – browser language on the first visit,
        // collection lists with filters or pages – swapped without a reload, the store locator – search, nearest, map, the
        // enquiry basket and comparing products). Contact clicks (2.12, Core\Conversions): a phone number, an e-mail address
        // or a WhatsApp link anywhere on the page – a footer with the phone number is enough – keeps the script too, but only
        // when a click would be counted (the statistics are on, a visitor, no preview: the same switch as the speed beacon).
        // the editor's pill keeps it as well (3.23.1, N-U16): the script skips the page transition into the administration
        $countsClicks = !empty($meta['vitals']) && preg_match(\Kaleta\Core\Conversions::LINK_PATTERN, $html);
        if (!$countsClicks && !preg_match('/data-(vlozit|sdilet|kopirovat|zalozky|karusel|pred-po|formular|file-too-large|rezervace|predobjednavka|odeslano|pocitadlo|odpocet|tema-volba|kolekce|pobocky|produkt|kosik|recaptcha)|class="ka-video-pozadi"|popover role="dialog"|galerie|class="(?:text|perex)[" ][\s\S]*?<img|cookies-|<li class="podmenu|data-popup=|name="ka-versions"|rel="alternate" hreflang=|class="ka-upravit-zde"/', $html)) {
            $html = (string) preg_replace('#<script src="[^"]*/image/web\.js[^"]*"[^>]*></script>\n?#', '', $html);
        }
        if (empty($meta['soukroma'])) {
            $html = \Kaleta\Extension\Registry::applyFilter('page.html', $html); // add-ons (3.0), before the page is cached
        }
        // elements with a display condition (date, sign-in) are assembled anew every time – the cache would show them as they
        // were at the moment of saving
        if ($status === 200 && empty($meta['noindex']) && $this->app->request->get('preview') === '' && !($this->context?->withoutCache ?? false) && !Csp::active() // a preview's nonce never goes into the cache
            && ($this->paged || $this->app->request->getInt('page', 1) <= 1)) { // 4.1.7: a number nothing reads would be one more file with the same page
            PageCache::save($this->app, $html, $newsItem === null ? null : (int) $newsItem['idc']);
        }

        if (!empty($meta['soukroma'])) {
            return new Response($html, $status, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => self::PRIVATE_CSP, 'Referrer-Policy' => 'no-referrer',
                'Cache-Control' => 'private, no-store']); // 3.40 review L1: a private page (a talent-pool link) is never kept by a browser or a proxy
        }

        return Response::html($html, $status);
    }

    /** The bar of the whole-site preview: visitors see the published site; a link ends the preview. */
    private function previewBar(): string
    {
        return '<div class="ka-nahled-lista" role="status" style="position:sticky;top:0;z-index:2147483000;display:flex;gap:1rem;flex-wrap:wrap;justify-content:center;align-items:center;'
            . 'padding:0.5rem 1rem;background:#16181d;color:#fff;font:600 0.875rem/1.4 system-ui,sans-serif">'
            . '<span>' . e(t('Preview of drafts – visitors still see the published site.')) . '</span>'
            . '<a href="?preview_end=1" style="color:#fff;text-decoration:underline">' . e(t('End the preview')) . '</a></div>';
    }

    /**
     * Links to system URLs stored in the content (href="/novinky" from an older build or a starter site) in the form of the
     * version's language, so they do not go through a redirect (Core\Routes).
     */
    private function localizeSystemLinks(string $html): string
    {
        $language = $this->app->languagePrefix !== '' ? $this->app->languagePrefix : Language::defaults($this->app->settings());
        if ((!\Kaleta\Core\Routes::isEnglish($language) && \Kaleta\Core\Routes::newsSlug($this->app->db()) === '') || !preg_match('#href="[^"]*/(?:novinky|hledani)#', $html)) {
            return $html;
        }
        $base = preg_quote($this->app->request->basePath() . ($this->app->languagePrefix !== '' ? '/' . $this->app->languagePrefix : ''), '#');

        return (string) preg_replace_callback('#href="' . $base . '/((?:novinky|hledani)(?:[/?\#][^"]*)?)"#',
            fn (array $m): string => 'href="' . e($this->app->url(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5))) . '"', $html);
    }
}
