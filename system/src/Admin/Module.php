<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\App;
use Kaleta\Core\Db;
use Kaleta\Core\Request;
use Kaleta\Core\Response;

/**
 * Base class of admin modules.
 *
 * The action from the URL (admin.php?module=news&action=edit) calls the method actionEdit().
 * The default action is "list". A new module = one class + templates in views/admin/<ident>/.
 */
abstract class Module
{
    /** Identifier in the URL and in the permissions table. */
    public const string IDENT = '';

    /** Title in the menu. */
    public const string NAME = '';

    /** Group in the menu: Obsah | Vzhled | Správa (Content | Appearance | Administration). */
    public const string GROUP = 'Content';

    /** Icon in the menu (key into the set in views/admin/icons.php). */
    public const string ICON = 'clanek';

    /** Key of the extension (Core\Extensions) the module belongs to; empty = core, cannot be disabled. */
    public const string EXTENSION = '';

    /** Only the administrator sees the module (authors, configuration...). */
    public const bool ADMIN_ONLY = false;

    /** The module belongs under another one (ident): it is not shown separately in the menu, the parent is highlighted (Categories and Tags under News). */
    public const string PARENT = '';

    /** The module is available to every signed-in user without setting permissions. */
    public const bool FOR_ALL_USERS = false;

    /**
     * The section is never a default of a level (3.34, Applications): Users::defaultModules leaves it out, so an editor
     * gets it only when an administrator ticks it for them or their role – job applications are not for everyone with
     * the content sections.
     */
    public const bool GRANTED_EXPLICITLY = false;

    /**
     * A screen of a hub shares the hub's permission (3.2): Facts open for whoever may open Business details, so a role
     * has one checkbox for the hub, not one per screen. Empty = the module's own permission.
     */
    public const string SHARES_PERMISSION_OF = '';

    /** The hub (Admin\Hubs) whose tabs the module's screens show at the top (3.2); empty = none. */
    public const string HUB = '';

    /**
     * Actions that change what visitors see at once, without a draft (3.22, C9): a person who may not publish – a role
     * that only writes its own content – is refused them; drafts stay open to them. Empty = none.
     *
     * @var list<string>
     */
    public const array LIVE_ACTIONS = [];

    /**
     * The rows a choice by search asks for (3.49 C: pick=1 on a search_json action – views/admin/pick.php, image/admin.js);
     * the palette (Ctrl K) keeps its six.
     */
    public const int PICK_ROWS = 8;

    /** The page of a paged list from ?page= (3.52, A8): at least 1, and a page past the end is the last one, never an empty list. */
    protected function pageNumber(int $total, int $perPage): int
    {
        return max(1, min((int) ceil(max(1, $total) / $perPage), $this->request->getInt('page', 1)));
    }

    /** The word a search action looks for (at most 80 characters); '' under two characters (one CJK character is enough) – those answer no rows. */
    protected function searchWord(): string
    {
        $q = mb_substr(trim($this->request->get('q')), 0, 80);

        return \Kaleta\Core\Search::longEnough($q) ? $q : '';
    }

    /**
     * A last check of whom the module is for, after the permission (3.1.1): a module can narrow it further, so the menu
     * never offers what then answers 403 (the whistleblowing channel only for its readers and administrators).
     */
    public static function availableTo(App $app): bool
    {
        return true;
    }

    /**
     * How many things wait in the module for someone to look at them (3.15, owner's report: a new enquiry was invisible
     * from the menu) – the number next to the menu item; 0 = none. One cheap COUNT, called only for modules the user sees.
     */
    public static function badge(App $app): int
    {
        return 0;
    }

    /**
     * The item's name in the menu (3.48): NAME, unless the module stands for a hub whose other screens the person also opens
     * (the Pipeline with Quotes is "Sales", Redirects with Broken links "Addresses"). An English dictionary key.
     *
     * @param array<string, class-string<Module>> $modules the modules the person may open (Kernel::modules())
     */
    public static function menuName(array $modules): string
    {
        return static::NAME;
    }

    protected readonly App $app;
    protected readonly Db $db;
    protected readonly Request $request;

    /** The answer to a LIVE_ACTIONS action of a person who may not publish (3.22, C9). */
    public const string LIVE_REFUSAL = 'Only an editor or an administrator can do this – it changes the site at once. Your drafts stay saved.';

    public function __construct(protected readonly Kernel $kernel)
    {
        $this->app = $kernel->app;
        $this->db = $this->app->db();
        $this->request = $this->app->request;
    }

    public function handle(string $action): Response
    {
        $method = self::methodFor($this, $action);
        if ($method === null) {
            return $this->error('Unknown action.', 404);
        }
        if (self::isLiveAction(static::LIVE_ACTIONS, $method) && $this->request->isPost() && !$this->app->auth()->canPublish()) {
            return $this->back(self::LIVE_REFUSAL, type: 'chyba');
        }

        try {
            return $this->$method();
        } catch (\Kaleta\Core\LookDraftFull $e) { // 4.0.2: the builder talks JSON, the other forms come back with the message
            return str_starts_with($action, 'build_') ? Response::json(['ok' => false, 'chyba' => t($e->getMessage())], 400) : $this->back($e->getMessage(), type: 'chyba');
        }
    }

    /**
     * The method an action name runs, or null (3.43, N155): only the canonical spelling – lower-case words joined by one
     * underscore – and only when it names the method exactly. PHP finds methods case-insensitively, so without the round
     * trip `save_`, `save__` or `de_lete` would run actionSave / actionDelete under a name no gate knows.
     */
    public static function methodFor(object $module, string $action): ?string
    {
        if (!preg_match('/^[a-z]+(?:_[a-z]+)*$/D', $action)) {
            return null;
        }
        $method = 'action' . str_replace('_', '', ucwords($action, '_'));
        if (!method_exists($module, $method) || (new \ReflectionMethod($module, $method))->getName() !== $method) {
            return null;
        }

        return $method;
    }

    /**
     * Whether the resolved method belongs to one of the LIVE_ACTIONS (3.43, N155) – the gate compares methods, the same
     * thing that runs, never the raw text of the request.
     *
     * @param list<string> $live
     */
    public static function isLiveAction(array $live, string $method): bool
    {
        foreach ($live as $action) {
            if (strcasecmp('action' . str_replace('_', '', ucwords($action, '_')), $method) === 0) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $data */
    protected function view(string $template, string $heading, array $data = [], string $record = ''): Response
    {
        $data += ['app' => $this->app, 'module' => $this, 'csrf' => $this->app->session->csrfField()];

        return $this->kernel->page($heading, $this->hubTabs() . $this->app->view->render('admin/' . static::IDENT . '/' . $template, $data), record: $record);
    }

    /**
     * A hint or an intro sentence with menu paths ("Settings → Mail") turned into links to the screens this person may
     * open (3.20, C4: MenuPaths in every module, not only in flashes and Settings). Returns HTML; the text is escaped here.
     */
    public function hint(string $text): string
    {
        return MenuPaths::links($this->app->url('admin.php'), $text, array_keys($this->kernel->modules()));
    }

    /** The tabs of the module's hub for the current screen, or '' (3.2). */
    protected function hubTabs(): string
    {
        return static::HUB === '' ? '' : Hubs::tabs(static::HUB, $this->kernel->modules(), static::IDENT, $this->request->get('action'), $this->app->url(...));
    }

    /**
     * Sends a file straight from the disk in chunks and ends the request – a backup or an export can have hundreds of MB,
     * so it never goes through Response (which holds the whole body in memory).
     */
    protected function sendFile(string $path, string $name, string $type = 'application/octet-stream'): never
    {
        session_write_close();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    protected function error(string $text, int $status = 400): Response
    {
        return $this->kernel->page('Error', $this->app->view->render('admin/error', ['text' => $text]), $status);
    }

    /**
     * A download opened from the link of a notification e-mail (3.46.2, Core\FileLink): null = go on (no link, or a valid
     * one – the section and the record are still checked as for any download), else the answer – 403 for a changed link,
     * 410 with a link to the record for an expired one. The signature never replaces the sign-in or the rights.
     */
    protected function fileLinkRefusal(int $id, int $file, string $detailUrl): ?Response
    {
        if ($this->request->get('sig') === '' && $this->request->get('expires') === '') {
            return null;
        }
        $state = \Kaleta\Core\FileLink::check(\Kaleta\Core\FileLink::key($this->app), static::IDENT, $id, $file, $this->request->getInt('expires'), $this->request->get('sig'), time());
        if ($state === 'ok') {
            return null;
        }
        if ($state === 'invalid') {
            return $this->error('This download link is not valid. Open the record in the administration – the file is there.', 403);
        }

        return $this->kernel->page('Error', $this->app->view->render('admin/error', ['text' => 'This download link has expired. Open the record in the administration – the file is there.',
            'link' => ['text' => t('Open the record'), 'url' => $detailUrl]]), 410);
    }

    /**
     * 3.50 L11: a download opened from another site (Sec-Fetch-Site cross-site or same-site – a link in webmail, or a page
     * that points a signed-in colleague at a guessed record) shows one Download button instead of the file: the file and
     * its change-log line come only with the colleague's own click (a POST with the session's token). A link from the
     * administration itself, and a browser that sends no such header, download at once. Null = download now.
     * $action = what the button does when it is not the opened action (4.1.2: a preview is offered as a download).
     */
    protected function downloadConfirmation(string $action = ''): ?Response
    {
        $site = strtolower(trim((string) ($this->request->serverValues()['HTTP_SEC_FETCH_SITE'] ?? '')));
        if ($this->request->isPost() || !in_array($site, ['cross-site', 'same-site'], true)) {
            return null;
        }
        $query = [];
        foreach (['module', 'action', 'id', 'version', 'index', 'field', 'expires', 'sig'] as $name) {
            if ($this->request->has($name)) {
                $query[$name] = $this->request->get($name);
            }
        }
        if ($action !== '') {
            $query['action'] = $action;
        }

        return $this->kernel->page('Download', '<p>' . e(t('The link came from another page. Download the file with the button – a link elsewhere cannot do it in your name.')) . '</p>'
            . '<form method="post" action="' . e($this->app->url('admin.php?' . http_build_query($query))) . '">' . $this->app->session->csrfField()
            . '<p class="navigace-radek"><button class="tl" type="submit">' . e(t('Download')) . '</button></p></form>');
    }

    public function app(): App
    {
        return $this->app;
    }

    /** @param array<string, scalar> $params */
    public function url(string $action = '', array $params = []): string
    {
        $query = ['module' => static::IDENT] + ($action !== '' ? ['action' => $action] : []) + $params;

        return $this->app->url('admin.php?' . http_build_query($query));
    }

    /** Redirect back to the module with a message (Post/Redirect/Get pattern). */
    /** Return to the site page after editing "directly on the site": only a local path under the site root, never a foreign URL. */
    /**
     * Language version filter in lists (pages, categories, collection items) by ?language=code.
     *
     * @return array{0: list<string>, 1: string, 2: ?string} site languages (empty = single language), selected code, value of the jazyk column (null = all)
     */
    protected function readLanguageFilter(): array
    {
        $siteSettings = $this->app->settings();
        $additional = \Kaleta\Core\Language::additional($siteSettings);
        $languages = $additional === [] ? [] : [\Kaleta\Core\Language::defaults($siteSettings), ...$additional];
        $code = in_array($this->request->get('language'), $languages, true) ? $this->request->get('language') : '';

        return [$languages, $code, $code === '' ? null : \Kaleta\Core\Language::column($siteSettings, $code)];
    }

    protected function redirectToSite(string $target, string $suffix = ''): Response
    {
        $root = $this->app->request->basePath() . '/';
        $isLocal = str_starts_with($target, $root) && !str_starts_with($target, '//') && !str_contains($target, '\\') && !preg_match('#[\x00-\x20\x7F]|^/[/\\\\]#', $target); // 3.19.1 (N76): no tab, control character or space either

        return Response::redirect(($isLocal ? strtok($target, '?#') : $root) . ($isLocal ? $suffix : ''), 303);
    }

    /**
     * 4.1.7: the list remembers its filter for this sign-in, so a record opened from it leads back to the same list. Only the
     * values the list itself checked are kept, never an address from the request; the list opened without a filter forgets it.
     *
     * @param array<string, int|string> $filter parameter => checked value; an empty value is left out
     */
    protected function rememberFilter(array $filter): void
    {
        $this->app->session->set('list_filter_' . static::IDENT, array_filter($filter));
    }

    /** @return array<string, int|string> the filter of the list as it was last shown */
    public function rememberedFilter(): array
    {
        $filter = $this->app->session->get('list_filter_' . static::IDENT);

        return is_array($filter) ? array_filter($filter, fn (mixed $value): bool => is_int($value) || is_string($value)) : [];
    }

    protected function back(string $message = '', string $action = '', array $params = [], string $type = 'ok'): Response
    {
        if ($message !== '') {
            $this->app->session->flash($type, $message);
        } elseif ($action === '' && $params === []) {
            // 4.1.7: the bare answer of an action that refused the record (not theirs, gone) – no row in the change log. An
            // answer without a message that goes on to a screen (a started import) is a finished change and keeps its row
            \Kaleta\Core\ChangeLog::nothingChanged();
        }

        return Response::redirect($this->url($action, $params));
    }

    /**
     * 4.1.7: the answer to an action on the selected rows when nothing is ticked – instead of "…: 0.".
     *
     * @param array<string, mixed> $params
     */
    protected function nothingSelected(string $action = '', array $params = []): Response
    {
        return $this->back('Nothing is selected. Tick the box of at least one item first.', $action, $params, 'chyba');
    }
}
