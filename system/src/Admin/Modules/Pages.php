<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\Module;
use Kaleta\Admin\TimeField;
use Kaleta\Core\Response;
use Kaleta\Builder\Publisher;
use Kaleta\Builder\ApplicationForms;
use Kaleta\Builder\Build;
use Kaleta\Core\Routes;
use Kaleta\Core\Clock;
use Kaleta\Core\RedirectStore;

/**
 * Site pages: home, About us, Services, Contact, Privacy policy… The home page is set in Nastavení → Základní (Settings → General).
 * A page has the URL /<seo_link>. The content is either text from the editor, or a build from the builder (column stavba, the draft stavba_koncept).
 */
final class Pages extends Module
{
    use \Kaleta\Admin\BuilderActions {
        actionBuilder as protected openBuilder;
    }
    use \Kaleta\Admin\PageTextsActions; // 4.0.7: the texts of a built page as a form for a phone
    use \Kaleta\Admin\PublishChanges; // 4.3.3: publishing the changes of the selected pages
    use \Kaleta\Admin\CommentActions; // 3.26: the team's thread in the page settings and the Team tab of the builder
    use \Kaleta\Admin\TaskActions; // 3.27: the page's tasks in its settings

    public const string IDENT = 'pages';
    public const string NAME = 'Pages';
    public const string GROUP = 'Content';
    public const string ICON = 'stranky';

    /** Pages in the trash last this many days, then they are deleted permanently (like news). */
    public const int TRASH_DAYS = \Kaleta\Core\Retention::TRASH_DAYS; // 3.48 B: one number for every trash

    /**
     * The status tabs of the list (3.20, C1) – query status=<key>, English like every query value; 'kos' is the trash from
     * before and keeps working. The conditions are the ones the dashboard tiles count by (Admin\Kernel::desktop), so a
     * tile leads to a list with the same number of rows. "Unpublished changes" = a builder draft waiting next to the
     * published build, which is what the badge in the list and the tile mean – a draft made only by opening the builder is
     * none (4.3.2, Core\UntouchedDrafts), so statusCondition takes the SQL that leaves those pages out.
     */
    public const array STATUSES = [
        'published' => 'zobrazit = 1 AND smazano IS NULL',
        'hidden' => 'zobrazit = 0 AND smazano IS NULL',
        'draft' => 'stavba_koncept IS NOT NULL AND smazano IS NULL',
        'kos' => 'smazano IS NOT NULL',
    ];

    /** 3.24: the tab of the pages the signed-in person is responsible for (owner_id) – query status=mine, beside STATUSES. */
    public const string MINE = 'mine';

    /** 3.33: the tab of the imported pages whose layout waits to be rebuilt (Core\ImportLayout::pending) – query status=layout. */
    public const string LAYOUT = 'layout';

    /** 4.7.0: the tab the dashboard row about sample texts leads to (Builder\SamplePages) – query status=sample, there only while it is open. */
    public const string SAMPLE = 'sample';

    /** 3.36: the bulk action (and the row button) that takes imported pages off that tab – Core\ImportLayout::markRebuilt. */
    public const string REBUILT = 'rebuilt';

    /** 4.3.3: the bulk action of the tab Unpublished changes – the builder's Publish on each selected page. */
    public const string PUBLISH_CHANGES = 'publish_changes';

    /** The WHERE of a status tab; '' and an unknown value are "All" – every page that is not in the trash. */
    public static function statusCondition(string $status, string $withoutUntouched = ''): string
    {
        return (self::STATUSES[$status] ?? 'smazano IS NULL') . ($status === 'draft' ? $withoutUntouched : '');
    }

    /**
     * The order of the list (3.20, C11): the trash by the time of deletion; otherwise the last edited first, and pages
     * without a date (never edited: the installer's starters before 3.20, an import) after them in the order from before –
     * language, position, title. Modules\Pages::sortAsTree then keeps a subpage under its parent within that order.
     */
    public static function listOrder(bool $trash, string $titleSort): string
    {
        return $trash ? 'smazano DESC' : 'zmeneno IS NULL, zmeneno DESC, jazyk, poradi, ' . $titleSort;
    }

    /**
     * A free page slug made from $base (o-nas, o-nas-2…): no other page has it – one in the trash keeps its slug reserved;
     * with slugs per language (3.9, Core\Slug) only a page of the same language version counts – and it is not reserved
     * (slugReserved, in every language), unless it is the page's own stored slug. $id = the page itself (0 = a new one).
     */
    public static function freeSlug(\Kaleta\Core\Db $db, string $base, int $id = 0, string $stored = '', int $max = 120, string $language = ''): string
    {
        return \Kaleta\Core\Slug::makeUnique($base, fn (string $a): bool => ($a !== $stored && Routes::slugReserved($a, $db))
            || \Kaleta\Core\Slug::taken($db, 'stranky', $a, $language, $id), $max);
    }

    protected function actionList(): Response
    {
        // T1 (Q5): the threads of pages and items some other path deleted for good are swept by the daily job 'trash', not on this GET
        // status tab (3.20, C1): published | hidden | draft (unpublished changes) | kos (trash); anything else is All
        $status = $this->request->get('status');
        $status = isset(self::STATUSES[$status]) || in_array($status, [self::MINE, self::LAYOUT, self::SAMPLE], true) ? $status : '';
        $trash = $status === 'kos';
        $search = mb_substr(trim($this->request->get('search')), 0, 100);
        [$siteLanguages, $language, $column] = $this->readLanguageFilter();
        $me = $this->app->auth()->id();
        // 3.24: Mine = the pages I am the responsible person for (owner_id), outside the trash
        $waiting = $trash ? [] : \Kaleta\Core\ImportLayout::pending($this->db); // 3.33: imported pages whose layout waits to be rebuilt
        $untouched = \Kaleta\Core\UntouchedDrafts::pages($this->db);
        $withoutUntouched = \Kaleta\Core\UntouchedDrafts::without($untouched);
        $samples = $status === self::SAMPLE ? \Kaleta\Builder\SamplePages::visible($this->db) : [];
        $where = [match ($status) {
            self::MINE => 'owner_id = ' . $me . ' AND smazano IS NULL',
            self::LAYOUT => $waiting === [] ? '0 = 1' : 'ids IN (' . implode(', ', array_keys($waiting)) . ')', // pending() already leaves out the trash
            self::SAMPLE => $samples === [] ? '0 = 1' : 'ids IN (' . implode(', ', $samples) . ')',
            default => self::statusCondition($status, $withoutUntouched),
        }];
        $params = [];
        if ($column !== null) {
            $where[] = 'jazyk = ?';
            $params[] = $column;
        }
        if ($search !== '') {
            // 3.52 (A9): also the SEO title and the text of the page, without regard to diacritics or word order; 3.53 (B4): the text by its index
            [$sql, $words] = \Kaleta\Core\SearchIndex::pageWords($search, \Kaleta\Core\SearchIndex::ready($this->app->settings()));
            $where[] = $sql;
            array_push($params, ...$words);
        }

        // 4.3.3: the draft each row shows, so that the bulk action publishes no other (MySQL 9.6 has no MD5)
        $version = $status === 'draft' ? ', LEFT(SHA2(stavba_koncept, 256), 16) AS verze' : '';
        $pages = $this->db->all('SELECT ' . self::listColumns($this->db) . $version . ' FROM {stranky} WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . self::listOrder($trash, $this->db->sortText('titulek')), $params);

        // column "V navigaci" (In navigation): with a custom menu by the menu items (the page or a link to its URL), otherwise the flag v_menu
        foreach ($pages as &$s) {
            $s['v_menu'] = \Kaleta\Core\Menu::hasPage($this->db, (int) $s['ids'], (string) $s['jazyk'], (string) $s['seo_link']) ?? (bool) $s['v_menu'];
        }
        unset($s);
        // column "Edited" (3.20, C11): the name of the person who edited last (zmenil), looked up once for the listed pages
        $editors = array_values(array_unique(array_filter(array_map('intval', array_column($pages, 'zmenil')))));
        $names = $editors === [] ? [] : array_column($this->db->all('SELECT idu, IF(jmeno = \'\', user, jmeno) AS jmeno FROM {uzivatele} WHERE idu IN (' . implode(', ', array_fill(0, count($editors), '?')) . ')', $editors), 'jmeno', 'idu');
        // the count of every tab, in one query (the whole site, not the language or search filter – the tiles on the dashboard count the same way)
        $row = $this->db->one('SELECT SUM(smazano IS NULL) AS all_pages, SUM(owner_id = ' . $me . ' AND smazano IS NULL) AS mine, ' . implode(', ', array_map(fn (string $key): string => 'SUM(' . self::statusCondition($key, $withoutUntouched) . ') AS `' . $key . '`', array_keys(self::STATUSES))) . ' FROM {stranky}') ?? [];
        $counts = ['' => (int) ($row['all_pages'] ?? 0), self::MINE => (int) ($row['mine'] ?? 0), self::LAYOUT => count($trash ? \Kaleta\Core\ImportLayout::pending($this->db) : $waiting), self::SAMPLE => count($samples)];
        foreach (array_keys(self::STATUSES) as $key) {
            $counts[$key] = (int) ($row[$key] ?? 0);
        }

        return $this->view('list', 'Pages', [
            'pages' => $trash || $search !== '' ? $pages : self::sortAsTree($pages), 'modules' => $this->kernel->modules(),
            'trash' => $trash, 'status' => $status, 'counts' => $counts, 'editors' => $names, 'search' => $search, 'siteLanguages' => $siteLanguages, 'language' => $language,
            'drafts' => $trash ? [] : \Kaleta\Core\DraftAttribution::forPages($this->db, $pages), // 3.24 (N-U6): who made each draft and when
            'comments' => $trash ? [] : \Kaleta\Core\DraftComments::unresolvedCounts($this->db), // unresolved comments from shared previews (2.15)
            'waiting' => $waiting,
            'untouched' => $untouched, // 4.3.2: only opened in the builder – no "unpublished changes"
            'inTrash' => $counts['kos'] ?? 0,
        ]);
    }

    /**
     * The columns of the list (4.0.1): every column but the content – the text is not read and a build is only 1 or NULL,
     * so the list, its labels and DraftAttribution still ask "!== null" without carrying every build of the site.
     */
    private static function listColumns(\Kaleta\Core\Db $db): string
    {
        $columns = array_diff(explode(', ', \Kaleta\Core\SearchIndex::columns($db, 'stranky')), ['`text`', '`stavba`', '`stavba_koncept`']);

        return implode(', ', $columns) . ', IF(stavba IS NULL, NULL, 1) AS stavba, IF(stavba_koncept IS NULL, NULL, 1) AS stavba_koncept';
    }

    /**
     * Pages sorted as a tree: a subpage right after its parent, with the depth (key "uroven") for indentation in the list.
     *
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    private static function sortAsTree(array $pages): array
    {
        $byParent = [];
        foreach ($pages as $s) {
            $byParent[(int) ($s['nadrazena'] ?? 0)][] = $s;
        }
        $ids = array_column($pages, 'ids');
        $result = [];
        $add = function (int $parent, int $level) use (&$add, &$result, $byParent): void {
            foreach ($byParent[$parent] ?? [] as $s) {
                $result[] = $s + ['uroven' => $level];
                if ($level < 4) {
                    $add((int) $s['ids'], $level + 1);
                }
            }
        };
        $add(0, 0);
        // pages whose parent is in the trash or does not exist are shown at the top level
        foreach ($byParent as $parent => $children) {
            if ($parent !== 0 && !in_array($parent, array_map('intval', $ids), true)) {
                foreach ($children as $s) {
                    $result[] = $s + ['uroven' => 0];
                }
            }
        }

        return $result;
    }

    protected function actionNew(): Response
    {
        // from the translation overview (2.14): the language version and the original are filled in
        $language = \Kaleta\Core\Language::column($this->app->settings(), $this->request->get('language'));
        $original = $language !== '' ? $this->db->one("SELECT ids, titulek, popis, text, stavba, stavba_koncept FROM {stranky} WHERE ids = ? AND jazyk = '' AND smazano IS NULL", [$this->request->getInt('translation_of')]) : null;
        // 3.11 (UX310-4): a translation of a builder page starts as a copy of the original's build (the draft, otherwise
        // the published one – as MCP create_page with copy_build), a text page as a copy of its text
        $copyBuild = $original !== null && ($original['stavba_koncept'] ?? $original['stavba']) !== null;

        return $this->form(['ids' => 0, 'seo_link' => '', 'titulek' => $original['titulek'] ?? '', 'popis' => $original['popis'] ?? '', 'seo_titulek' => '', 'obrazek' => '', 'noindex' => 0, 'canonical_url' => '',
            'text' => $original !== null && !$copyBuild ? (string) $original['text'] : '', 'zobrazit' => 1, 'v_menu' => 1, 'poradi' => 100, 'stavba' => null, 'stavba_koncept' => null,
            'nadrazena' => $this->request->getInt('parent') ?: null, 'zverejnit_od' => null, 'valid_until' => null, 'review_by' => null, 'jazyk' => $language, 'preklad_z' => $original['ids'] ?? null,
            'copy_build' => $copyBuild], translationOf: $original === null ? null : (string) $original['titulek']);
    }

    /**
     * Whether the "More settings" of a new page start open (3.50, U56): the form of a new page shows the title and the start
     * choice; everything else folds under "More settings" unless one of its fields has a value other than a new page's
     * default (a parent from the link, an address, a date, the search engine fields, a hidden or unlisted page, another order,
     * a responsible person, a language version) or an error. Pure.
     *
     * @param array<string, mixed> $page the form's values
     * @param array<string, string> $errors field => message
     */
    public static function moreSettingsOpen(array $page, array $errors): bool
    {
        if (array_diff(array_keys($errors), ['titulek', 'text']) !== []) {
            return true;
        }
        foreach (['seo_link', 'popis', 'seo_titulek', 'obrazek', 'canonical_url', 'zverejnit_od', 'valid_until', 'review_by', 'jazyk', 'heslo_hash'] as $field) {
            if ((string) ($page[$field] ?? '') !== '') {
                return true;
            }
        }

        return (int) ($page['nadrazena'] ?? 0) > 0 || !empty($page['noindex']) || (empty($page['zobrazit']) && empty($page['show_on_publish'])) || empty($page['v_menu'])
            || (int) ($page['poradi'] ?? 100) !== 100 || (int) ($page['owner_id'] ?? 0) > 0;
    }

    /** Translation overview (2.14, Core\Translations): what is missing or older than the original in each language version. */
    protected function actionTranslations(): Response
    {
        $auth = $this->app->auth();

        return $this->view('translations', 'Translations', \Kaleta\Core\Translations::matrix($this->app) + [
            'assistant' => (new \Kaleta\Core\Assistant($this->app->settings()))->isReady(),
            'news' => $auth->hasModule('news'), 'collections' => $auth->hasModule('collections'),
        ]);
    }

    /**
     * Actions the list does with ticked pages (2.14): show, hide, language version, trash, and publishing the changes (4.3.3).
     * Each page is checked as if edited alone.
     */
    protected function actionBulk(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $action = $this->request->post('provest');
        if ($action === self::PUBLISH_CHANGES) {
            return $this->publishChanges($this->request->postList('oznacene'));
        }
        if (!in_array($action, ['zobrazit', 'skryt', 'jazyk', 'kos', self::REBUILT], true)) {
            return $this->back('Unknown action.', '', [], 'chyba');
        }
        $ids = array_unique(array_map(intval(...), $this->request->postList('oznacene')));
        if ($ids === []) {
            return $this->nothingSelected();
        }
        $auth = $this->app->auth();
        $home = $this->app->settings()->int('home_page');
        $language = \Kaleta\Core\Language::column($this->app->settings(), $this->request->post('jazyk'));
        $done = 0;
        $skipped = 0;
        $locked = 0; // 3.50.1 review: pages with a job application form, taken off the site only by someone with Applications
        $clashes = 0; // 3.9: with slugs per language a page cannot move where another page of that version has its slug
        $visible = 0; // 4.3.3: "Show on the site" leaves pages that are there as they are – not edited, not logged, not counted
        $shown = $drafts = [];
        foreach ($ids as $id) {
            $page = $this->loadPage($id);
            // authors may only touch hidden pages and never publish; the home page stays visible and out of the trash
            if ($page === null || (!$auth->canPublish() && ($page['zobrazit'] || $action === 'zobrazit')) || ($id === $home && in_array($action, ['skryt', 'kos'], true))) {
                $skipped++;
                continue;
            }
            if ($action === 'zobrazit') {
                if ($page['stavba_koncept'] !== null && \Kaleta\Core\UntouchedDrafts::pages($this->db, [$id]) === []) {
                    $drafts[] = $page['titulek'];
                }
                if ($page['zobrazit']) {
                    $visible++;
                    continue;
                }
                $shown[] = $page['titulek'];
            }
            if ($action === 'skryt' && $page['zobrazit']) { // 3.50.1 review: a page with an application form (the trash checks it in PageTrash)
                try {
                    \Kaleta\Builder\Publisher::guardRemoval($page['stavba'], $this->app);
                } catch (\DomainException) {
                    $locked++;
                    continue;
                }
            }
            if ($action === 'jazyk' && $language !== $page['jazyk'] && \Kaleta\Core\Slug::taken($this->db, 'stranky', (string) $page['seo_link'], $language, $id)) {
                $clashes++;
                continue;
            }
            if ($action === 'kos') { // 3.61 (ADMIN-8): the same trash as a single delete and MCP trash_page
                try {
                    if (!\Kaleta\Core\PageTrash::trash($this->app, $id, fn (?string $build) => Publisher::guardRemoval($build, $this->app))) {
                        $skipped++;
                        continue;
                    }
                } catch (\DomainException $e) {
                    $e->getCode() === \Kaleta\Core\PageTrash::HOME_PAGE ? $skipped++ : $locked++;
                    continue;
                }
            } else {
                match ($action) {
                    'zobrazit' => $this->db->update('stranky', ['zobrazit' => 1, 'show_on_publish' => 0, 'zverejnit_od' => null] + Clock::edited($auth->id()), ['ids' => $id]),
                    'skryt' => $this->db->update('stranky', ['zobrazit' => 0, 'show_on_publish' => 0] + Clock::edited($auth->id()), ['ids' => $id]),
                    'jazyk' => $this->db->update('stranky', ['jazyk' => $language, 'preklad_z' => $language === '' ? null : $page['preklad_z']] + Clock::edited($auth->id()), ['ids' => $id]),
                    self::REBUILT => \Kaleta\Core\ImportLayout::markRebuilt($this->db, $id), // 3.36: off the queue of a move, the page itself unchanged
                };
            }
            \Kaleta\Core\ChangeLog::write($this->app, 'pages', 'bulk ' . ['zobrazit' => 'shown', 'skryt' => 'hidden', 'jazyk' => 'language ' . ($language ?: 'default'), 'kos' => 'moved to trash', self::REBUILT => 'layout marked done'][$action], mb_substr($page['titulek'], 0, 80));
            $done++;
        }
        if ($done > 0 && $action !== self::REBUILT) {
            \Kaleta\Core\PageCache::clear();
        }
        if ($action === 'zobrazit') {
            return $this->shownAnswer($shown, $visible, $skipped, $drafts);
        }
        $message = match ($action) {
            self::REBUILT => t('Pages taken off the list of layouts to rebuild: %d.', $done),
            'skryt' => t('Pages hidden: %d.', $done),
            'jazyk' => t('Pages moved to the language version: %d.', $done), default => t('Pages moved to the trash: %d.', $done),
        };

        return $this->back($message . ($skipped > 0 ? ' ' . t('Skipped: %d (no permission, or the home page).', $skipped) : '')
            . ($clashes > 0 ? ' ' . t('Skipped: %d (that language version already has the address).', $clashes) : '')
            . ($locked > 0 ? ' ' . t('Skipped: %d (a job application form – only a user who may open Applications can take it off the site).', $locked) : ''), '', [], $done > 0 ? 'ok' : 'chyba');
    }

    protected function actionEdit(): Response
    {
        $page = $this->db->one('SELECT * FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$this->request->getInt('id')]);

        return $page === null ? $this->error('Page does not exist.', 404) : $this->form($page);
    }

    /** Saving from editing "directly on the site" (views/front/upravit.php): only the page's name and text. */
    protected function actionSaveText(): Response
    {
        $r = $this->request;
        $page = $r->isPost() ? $this->db->one('SELECT * FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$r->postInt('id')]) : null;
        if ($page === null || (!$this->app->auth()->canPublish() && $page['zobrazit'])) {
            return $this->redirectToSite($r->post('zpet'));
        }
        $title = mb_substr($r->post('titulek'), 0, 200);
        if ($title === '') {
            return $this->redirectToSite($r->post('zpet'), '?edit=text&error=1');
        }
        try {
            $text = \Kaleta\Core\Html::forUserOrFail($r->post('text'), $this->app->auth(), 'text');
        } catch (\Kaleta\Core\HtmlTooLarge) {
            return $this->redirectToSite($r->post('zpet'), '?edit=text&error=limit'); // over a limit of Core\HtmlLimits: nothing saved
        }
        if ($page['titulek'] !== $title || (string) $page['text'] !== $text) {
            $this->saveVersion((int) $page['ids'], $page['titulek'], (string) $page['text']); // an edit directly on the site goes to the history as in the admin
        }
        $this->db->update('stranky', ['titulek' => $title, 'text' => $text] + Clock::edited($this->app->auth()->id()), ['ids' => $page['ids']]);
        \Kaleta\Core\SearchIndex::page($this->db, (int) $page['ids']); // 3.53 (A4)
        \Kaleta\Core\ChangeLog::write($this->app, 'pages', 'edited directly on the site', mb_substr($title, 0, 80));

        return $this->redirectToSite($r->post('zpet'));
    }

    /**
     * Roles at the author level (custom roles without the permission to publish too) can prepare pages, but not publish them,
     * change published ones or delete them. Returns a response with the refusal, or null when allowed.
     */
    private function requirePublishPermission(?array $page = null): ?Response
    {
        if ($this->app->auth()->canPublish() || ($page !== null && !$page['zobrazit'])) {
            return null;
        }

        return $this->back('Only an editor or administrator edits, publishes and deletes published pages. You can prepare a new hidden page.', '', [], 'chyba');
    }

    protected function actionSave(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $r = $this->request;
        $id = $r->postInt('ids');
        if ($id > 0 && ($refusal = $this->requirePublishPermission($this->db->one('SELECT zobrazit FROM {stranky} WHERE ids = ?', [$id]) ?? ['zobrazit' => 1])) !== null) {
            return $refusal;
        }
        // 4.3.1: a page of a version that is switched off keeps its language and its original – the form does not show them
        $kept = $id > 0 ? $this->db->one('SELECT jazyk, preklad_z FROM {stranky} WHERE ids = ?', [$id]) : null;
        $language = \Kaleta\Core\Language::columnFromForm($this->app->settings(), array_key_exists('jazyk', $_POST) ? $r->post('jazyk') : null, $kept['jazyk'] ?? null);
        // parent page: the same language, not the page itself nor its subpage (otherwise a cycle would form)
        $custom = $id > 0 ? (string) $this->db->value('SELECT seo_link FROM {stranky} WHERE ids = ?', [$id]) : '';
        $parent = $r->postInt('nadrazena') > 0 ? $this->db->one('SELECT ids, seo_link FROM {stranky} WHERE ids = ? AND ids <> ? AND jazyk = ? AND smazano IS NULL', [$r->postInt('nadrazena'), $id, $language]) : null;
        if ($parent !== null && $custom !== '' && str_starts_with($parent['seo_link'] . '/', $custom . '/')) {
            $parent = null;
        }
        // 3.33 (M3): an imported nested page whose old parent never came over keeps its directory (Core\ImportPath)
        $prefix = $parent !== null ? $parent['seo_link'] . '/' : ($id > 0 ? \Kaleta\Core\ImportPath::keptPrefix($this->db->one('SELECT seo_link, nadrazena FROM {stranky} WHERE ids = ?', [$id]), $this->db) : '');
        $slug = slugify($r->post('seo_link') !== '' ? basename(str_replace('\\', '/', $r->post('seo_link'))) : $r->post('titulek'), max(20, 118 - strlen($prefix)));
        // 3.24 (N-U3): how a new page starts – builder (an empty builder page), layout (a ready-made layout) or text (a text
        // page); '' is a form or a script from before 3.24, which keeps the template select and "Save and open in the builder"
        $start = $id === 0 && in_array($r->post('start'), ['builder', 'layout', 'text'], true) ? $r->post('start') : '';
        $textError = null;
        try {
            // the text editor is shown for a text page only: whatever it held stays out of a builder page
            $text = in_array($start, ['builder', 'layout'], true) ? '' : \Kaleta\Core\Html::forUserOrFail($r->post('text'), $this->app->auth(), 'text');
        } catch (\Kaleta\Core\HtmlTooLarge $e) {
            $text = $r->post('text'); // only shown again in the form (escaped), never saved
            $textError = $e->localized();
        }
        $data = [
            'titulek' => mb_substr($r->post('titulek'), 0, 200),
            'seo_link' => $prefix . $slug,
            'nadrazena' => $parent !== null ? (int) $parent['ids'] : null,
            'popis' => mb_substr($r->post('popis'), 0, 300),
            'seo_titulek' => mb_substr(trim($r->post('seo_titulek')), 0, 200),
            'obrazek' => mb_substr(trim($r->post('obrazek')), 0, 255),
            'noindex' => (int) $r->postBool('noindex'),
            'canonical_url' => \Kaleta\Core\CanonicalUrl::clean($r->post('canonical_url')) ?? '', // 3.22 (C13); an invalid one is refused below
            'text' => $text,
            'zobrazit' => (int) $r->postBool('zobrazit'),
            'v_menu' => (int) $r->postBool('v_menu'),
            'poradi' => max(0, min(65535, $r->postInt('poradi', 100))),
            ...Clock::edited($this->app->auth()->id()), // when and who (3.20, C11)
            'jazyk' => $language,
            // true until and review by (2.10, Core\Validity): empty or not a date = none
            'valid_until' => \Kaleta\Core\Validity::date($r->post('valid_until')),
            'review_by' => \Kaleta\Core\Validity::date($r->post('review_by')),
        ];
        // 3.24: the responsible person – only when the form has the field (a stored one stays otherwise); a new page starts with nobody
        $storedOwner = $id > 0 ? $this->db->value('SELECT owner_id FROM {stranky} WHERE ids = ?', [$id]) : null;
        $storedOwner = $storedOwner === null ? null : (int) $storedOwner;
        if (array_key_exists('owner_id', $_POST)) {
            $data['owner_id'] = \Kaleta\Core\Assignment::fromForm($this->db, 'page', $r->postInt('owner_id'), $storedOwner);
        }
        if ($this->app->auth()->isAdmin() && !\Kaleta\Core\Demo::active()) {
            // code in <head> of this page only (2.3); never in the public demo – administrators, like the code for the whole site
            $data['kod_hlavicky'] = trim((string) ($_POST['kod_hlavicky'] ?? '')) !== '' ? mb_substr((string) $_POST['kod_hlavicky'], 0, 20000) : null;
            // 3.46.1 (re-audit M3): it runs on the site's own origin like the code for the whole site – a change needs the same
            // recent proof (Admin\FreshProof); saving the page with the code as it is does not ask
            $storedCode = $id > 0 ? (string) ($this->db->value('SELECT kod_hlavicky FROM {stranky} WHERE ids = ?', [$id]) ?? '') : '';
            if ((string) ($data['kod_hlavicky'] ?? '') !== $storedCode && ($reason = \Kaleta\Admin\FreshProof::refusal($this->app->auth())) !== null) {
                return \Kaleta\Admin\FreshProof::page($this->kernel, $reason);
            }
        }
        // scheduled publishing: only for a hidden page with a future time; a past time publishes the page right away
        $errors = $textError !== null ? ['text' => $textError] : [];
        $from = strtotime(str_replace('T', ' ', TimeField::publishAt($r, $errors))) ?: null;
        $data['zverejnit_od'] = !$data['zobrazit'] && $from !== null && $from > time() ? date('Y-m-d H:i:s', $from) : null;
        if (!$data['zobrazit'] && $from !== null && $from <= time()) {
            $data['zobrazit'] = 1;
        }
        if (!$this->app->auth()->canPublish()) {
            $data['zobrazit'] = 0; // without the permission to publish the page stays hidden, an editor publishes it
            $data['zverejnit_od'] = null;
        }
        $data['preklad_z'] = $data['jazyk'] === '' ? null : ($this->db->value("SELECT ids FROM {stranky} WHERE ids = ? AND jazyk = '' AND ids <> ?", [array_key_exists('preklad_z', $_POST) ? $r->postInt('preklad_z') : (int) ($kept['preklad_z'] ?? 0), $id]) ?: null);
        // a page with nothing to show yet stays hidden until its build is published (3.5): a template, the builder, or no text
        $stored = $id > 0 ? $this->db->one('SELECT zobrazit, stavba, valid_until, heslo_hash FROM {stranky} WHERE ids = ?', [$id]) : null;
        // 3.50.1 review: hiding a page with a published application form needs Applications – also an earlier "true until"
        // date (Core\Validity hides the page the day after it) and a new page password (below)
        if (!empty($stored['zobrazit']) && (!$data['zobrazit'] || \Kaleta\Core\Validity::endsEarlier($stored['valid_until'] ?? null, $data['valid_until']))) {
            try {
                \Kaleta\Builder\Publisher::guardRemoval($stored['stavba'], $this->app, \Kaleta\Builder\Publisher::APPLICATION_FORM_OFF_SITE_REFUSED);
            } catch (\DomainException) {
                return $this->back('Only a user who may open Applications can take a job application form off the site – nothing was changed.', 'edit', ['id' => $id], 'chyba');
            }
        }
        $data = self::visibility((bool) $data['zobrazit'], (bool) ($stored['zobrazit'] ?? false), self::hasContent(['stavba' => $stored['stavba'] ?? null, 'text' => $data['text']])) + $data;
        if (isset($errors['zverejnit_od'])) {
            $data['zverejnit_od'] = TimeField::typed(...TimeField::posted($r, 'zverejnit_od')); // only shown again in the form, never saved
        }
        if ($data['titulek'] === '') {
            $errors['titulek'] = 'Enter the page title.';
        }
        if (\Kaleta\Core\CanonicalUrl::clean($r->post('canonical_url')) === null) {
            $errors['canonical_url'] = \Kaleta\Core\CanonicalUrl::REFUSAL;
            $data['canonical_url'] = mb_substr($r->post('canonical_url'), 0, 500); // only shown again in the form (escaped), never saved
        }
        $storedSlug = $id > 0 ? $this->db->value('SELECT seo_link FROM {stranky} WHERE ids = ?', [$id]) : null;
        if ($r->post('seo_link') === '') {
            // slug from the name: a taken or reserved one gets a number (o-nas-2), as with news
            $data['seo_link'] = self::freeSlug($this->db, $data['seo_link'], $id, (string) $storedSlug, language: $language);
        }
        [$sameLanguage, $languageParams] = \Kaleta\Core\Slug::scope($this->db, $language);
        if ($parent === null && $data['seo_link'] !== $storedSlug && Routes::slugReserved($data['seo_link'], $this->db)) {
            $errors['seo_link'] = 'This URL is used by the system, choose another one.';
        } elseif (($other = $this->db->one('SELECT ids, smazano FROM {stranky} WHERE seo_link = ? AND ids <> ?' . $sameLanguage, [$data['seo_link'], $id, ...$languageParams])) !== null) {
            $errors['seo_link'] = $other['smazano'] !== null ? 'A page in the trash uses this address – restore it or delete it permanently.' : 'A page with this URL already exists.';
        }
        // the page password (2.14, Core\PageLock): empty = unchanged, a tick removes it; only its hash is stored
        [$passwordHash, $passwordError] = \Kaleta\Core\PageLock::fromForm($r->post('heslo_stranky'), $r->postBool('heslo_zrusit'));
        if ($passwordError !== '') {
            $errors['heslo_stranky'] = $passwordError;
        } elseif ($passwordHash !== null) {
            $data['heslo_hash'] = $passwordHash === '' ? null : $passwordHash;
            if ($passwordHash !== '' && !empty($stored['zobrazit']) && ($stored['heslo_hash'] ?? null) === null) { // 3.50.1 review: visitors would no longer reach the form
                try {
                    \Kaleta\Builder\Publisher::guardRemoval($stored['stavba'], $this->app, \Kaleta\Builder\Publisher::APPLICATION_FORM_OFF_SITE_REFUSED);
                } catch (\DomainException) {
                    return $this->back('Only a user who may open Applications can take a job application form off the site – nothing was changed.', 'edit', ['id' => $id], 'chyba');
                }
            }
        }
        if ($id > 0 && $id === $this->app->settings()->int('home_page') && !$data['zobrazit']) {
            $errors['zobrazit'] = 'The home page cannot be hidden. First choose another home page in Settings → General.';
        }
        if ($errors !== []) {
            $previous = $id > 0 ? $this->db->one('SELECT stavba, stavba_koncept, heslo_hash FROM {stranky} WHERE ids = ?', [$id]) : null;

            return $this->form(['ids' => $id] + $data + ['copy_build' => $r->postBool('copy_build'), 'start' => $start, 'sablona' => $r->post('sablona')] + ($previous ?? ['stavba' => null, 'stavba_koncept' => null]), $errors);
        }
        $notifyOwner = fn (int $page) => isset($data['owner_id']) && $data['owner_id'] !== $storedOwner
            ? \Kaleta\Core\Assignment::notify($this->app, 'page', $page, (int) $data['owner_id'], $this->app->auth()->id()) : false;
        if ($id > 0) {
            $previous = $this->db->one('SELECT seo_link, zobrazit, titulek, text, jazyk FROM {stranky} WHERE ids = ?', [$id]);
            if ($previous !== null && ($previous['text'] !== $data['text'] || $previous['titulek'] !== $data['titulek'])) {
                $this->saveVersion($id, $previous['titulek'], (string) $previous['text']);
            }
            $this->db->update('stranky', $data, ['ids' => $id]);
            \Kaleta\Core\SearchIndex::page($this->db, $id); // 3.53 (A4): the saved page is searchable with the next request
            if ($previous !== null && $previous['seo_link'] !== $data['seo_link']) {
                self::move($this->db, $previous['seo_link'], $data['seo_link'], (bool) $previous['zobrazit'], $language);
            }
            $notifyOwner($id);
        } else {
            $id = $this->db->insert('stranky', $data);
            \Kaleta\Core\Slug::fromId($this->db, 'stranky', $id); // a title with nothing to transliterate: page-<id>, not n-a
            \Kaleta\Core\SearchIndex::page($this->db, $id); // 3.53 (A4)
            $notifyOwner($id);
            $original = $data['preklad_z'] !== null && $r->postBool('copy_build') ? $this->db->one('SELECT stavba, stavba_koncept FROM {stranky} WHERE ids = ?', [$data['preklad_z']]) : null;
            if ($original !== null && ($original['stavba_koncept'] ?? $original['stavba']) !== null) {
                // 3.11 (UX310-4): the translation of a builder page – the draft is a copy of the original's build and opens
                // in the builder; it goes on the site with its first publish (show_on_publish), as a page from a template
                $this->db->update('stranky', ['stavba_koncept' => $original['stavba_koncept'] ?? $original['stavba']], ['ids' => $id]);
                \Kaleta\Core\Menu::setPage($this->db, $id, $language, (bool) $data['v_menu']);
                $this->app->session->flash('ok', 'The translation starts as a copy of the original – replace the texts, then publish.');

                return \Kaleta\Core\Response::redirect($this->url('builder', ['id' => $id]));
            }
            $template = in_array($start, ['', 'layout'], true) ? \Kaleta\Builder\Library::PAGE_TEMPLATES[$r->post('sablona')] ?? null : null;
            if ($start === 'builder' || ($start === 'layout' && $template === null)) {
                // 3.24 (N-U3, N-U4): an empty builder page starts with the page title band of the library – the same band as
                // the templates, so the builder knows the page has its title and does not offer "Page title" a second time
                $build = \Kaleta\Builder\Library::page($this->db, ['nadpis-stranky'], $data['titulek'], $this->contentLanguage($language));
                $this->db->update('stranky', ['stavba_koncept' => Build::toJson($build)], ['ids' => $id]);
                \Kaleta\Core\Menu::setPage($this->db, $id, $language, (bool) $data['v_menu']);

                return \Kaleta\Core\Response::redirect($this->url('builder', ['id' => $id]));
            }
            if ($template !== null && $template[1] !== []) {
                // new page from a template: sections from the library as a draft and straight into the builder
                $build = \Kaleta\Builder\Library::page($this->db, $template[1], $data['titulek'], $this->contentLanguage($language));
                $this->db->update('stranky', ['stavba_koncept' => Build::toJson($build)], ['ids' => $id]);
                \Kaleta\Core\Menu::setPage($this->db, $id, $language, (bool) $data['v_menu']);

                // 4.7.0: the builder has no room on a narrow screen (image/admin.js says so) – the texts and photos of the layout as a form
                // the message confirms the save, so the browser drops its copy of the submitted form (image/admin.js)
                return $r->post('uzka_obrazovka') === '1' ? $this->back('Page saved.', 'texts', ['id' => $id]) : \Kaleta\Core\Response::redirect($this->url('builder', ['id' => $id]));
            }
            if ($template !== null && $data['text'] === '') {
                // in the page's language, from what the site has switched on (1.9); with the text it may be shown as chosen
                $text = \Kaleta\Core\Language::runWith($this->contentLanguage($language), fn (): string => \Kaleta\Builder\Library::privacyPolicyText($this->app->settings(), \Kaleta\Core\Privacy::mapAtOnce($this->db)));
                $this->db->update('stranky', ['text' => $text] + ($data['show_on_publish'] ? ['zobrazit' => 1, 'show_on_publish' => 0] : []), ['ids' => $id]);
                \Kaleta\Core\SearchIndex::page($this->db, $id);

                return $this->back('The page has been created with a privacy policy outline – fill in the details in square brackets.', 'edit', ['id' => $id]);
            }
        }
        // assembled menu (Vzhled → Menu, Appearance → Menu): the checkbox "v navigaci" (in navigation) adds the page to the menu or removes it
        \Kaleta\Core\Menu::setPage($this->db, $id, $data['jazyk'], (bool) $data['v_menu']);
        if ($r->post('po_ulozeni') === 'stavitel') {
            return \Kaleta\Core\Response::redirect($this->url('builder', ['id' => $id]));
        }

        $message = match (true) { // 4.1.7: what was saved – a hidden page is not taken for a published one
            (bool) $data['show_on_publish'] => 'Page saved. It stays hidden until it has content – add text or publish it in the builder, and it goes on the site.',
            $data['zverejnit_od'] !== null => t('Saved. It will appear on the site on %s.', format_date($data['zverejnit_od'], true)),
            !$data['zobrazit'] => 'Page saved as hidden – visitors do not see it yet.',
            default => 'Page saved.',
        };

        return $r->post('po_ulozeni') === 'zustat' ? $this->back($message, 'edit', ['id' => $id]) : $this->back($message);
    }

    /**
     * Only the responsible person of a page (3.24): responsibility is not an edit of the page, so whoever may open Pages may
     * change it – also on a published page whose settings they may not save (an author-level role). Nothing on the site
     * changes and the page is not stamped as edited; the new person gets one e-mail unless they chose themselves.
     */
    protected function actionOwner(): Response
    {
        $id = $this->request->postInt('ids');
        $stored = $this->request->isPost() ? $this->db->one('SELECT ids, titulek, owner_id FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$id]) : null;
        if ($stored === null) {
            return $this->back();
        }
        $before = $stored['owner_id'] === null ? null : (int) $stored['owner_id'];
        $after = \Kaleta\Core\Assignment::fromForm($this->db, 'page', $this->request->postInt('owner_id'), $before);
        if ($after !== $before) {
            $this->db->update('stranky', ['owner_id' => $after], ['ids' => $id]);
            \Kaleta\Core\ChangeLog::write($this->app, 'pages', 'responsible person', '#' . $id . ' ' . mb_substr((string) $stored['titulek'], 0, 60) . ' → ' . ($after === null ? '—' : (\Kaleta\Core\Assignment::labels($this->db, [$after])[$after] ?? '')));
            if ($after !== null) {
                \Kaleta\Core\Assignment::notify($this->app, 'page', $id, $after, $this->app->auth()->id());
            }
        }

        return $this->back('The responsible person is saved.', 'edit', ['id' => $id]);
    }

    /**
     * Whether a page has something a visitor can see: a published build, or text (an image or an embed counts).
     *
     * @param array<string, mixed> $page stavba, text
     */
    public static function hasContent(array $page): bool
    {
        return ($page['stavba'] ?? null) !== null || trim(strip_tags((string) ($page['text'] ?? ''), '<img><iframe><video><audio><object><embed>')) !== '';
    }

    /**
     * The visibility of a page being saved (3.5): a page that is not on the site yet and has nothing to show is not made
     * visible – a new page from a template, or one opened in the builder before it has text, would be live and in the
     * navigation empty. The wish is kept (show_on_publish) and applied by the first published build (Builder\Publisher::page)
     * or the first save with text. A visible page stays visible, and hiding a page always works.
     *
     * @return array{zobrazit: int, show_on_publish: int}
     */
    public static function visibility(bool $show, bool $visibleNow, bool $hasContent): array
    {
        return $show && !$visibleNow && !$hasContent ? ['zobrazit' => 0, 'show_on_publish' => 1] : ['zobrazit' => (int) $show, 'show_on_publish' => 0];
    }

    /* ---------- builder (actions in Admin\BuilderActions) ---------- */

    /** Editor; a text page is converted to a build on first opening (a narrow section with a heading and the text, the text stays). */
    protected function actionBuilder(): Response
    {
        $page = $this->loadPage($this->request->getInt('id'));
        if ($page !== null) {
            $page = Publisher::followText($this->db, $page); // 4.1.6: a draft nobody has touched
        }
        if ($page !== null && $page['stavba'] === null && $page['stavba_koncept'] === null) {
            $this->db->update('stranky', ['stavba_koncept' => Build::toJson(Build::fromText($page['titulek'], (string) $page['text']))], ['ids' => $page['ids']]);
        }

        return $this->openBuilder();
    }

    protected function loadBuildTarget(): ?array
    {
        $page = $this->loadPage($this->request->getInt('id'));

        return $page === null ? null : $this->buildTarget($page);
    }

    /** @param array<string, mixed> $page row of ka_stranky @return array<string, mixed> what BuilderActions works with */
    private function buildTarget(array $page): array
    {
        return [
            'radek' => $page, 'stavba' => $page['stavba'], 'koncept' => $page['stavba_koncept'], 'jazyk' => $this->contentLanguage($page['jazyk']),
            'titulek' => $page['titulek'], 'revize' => ['ids' => (int) $page['ids']], 'parametry' => ['id' => (int) $page['ids']],
        ];
    }

    protected function saveDraft(array $target, ?string $draft): void
    {
        $this->db->update('stranky', ['stavba_koncept' => $draft], ['ids' => $target['radek']['ids']]);
        if ($draft !== null) {
            \Kaleta\Core\DraftAttribution::record($this->app, (int) $target['radek']['ids'], (string) $target['radek']['titulek']); // 3.24 (N-U6)
        }
    }

    protected function publishTarget(array $target): void
    {
        Publisher::page($this->app, $target['radek']);
    }

    protected function draftAuthor(array $target, ?string $draft): ?string
    {
        return $draft === null ? null : self::draftLabel($this->db, ['stavba_koncept' => $draft] + $target['radek']);
    }

    protected function describeTarget(array $target): array
    {
        $page = $target['radek'];
        $home = $this->app->settings()->int('home_page') === (int) $page['ids'];
        $url = $this->app->url(($page['jazyk'] !== '' ? $page['jazyk'] . '/' : '') . ($home ? '' : $page['seo_link']));

        return [
            'adresa' => $url, 'nahled' => $url . '?build=koncept&editor=1', 'zobrazena' => (bool) $page['zobrazit'], 'casti' => false, 'nadpisy' => true,
            'poPublikovani' => (bool) ($page['show_on_publish'] ?? false), // hidden until the build is published, then shown (3.5)
            'zpet' => ['adresa' => $this->url(), 'text' => t('Pages')], 'nastaveni' => $this->url('edit', ['id' => (int) $page['ids']]),
            'podpis' => 'stranka:' . (int) $page['ids'],
            'texty' => ($page['stavba_koncept'] ?? $page['stavba']) !== null ? $this->url('texts', ['id' => (int) $page['ids']]) : null, // 4.0.7: what a phone offers instead of the builder
            'koncept' => self::draftLabel($this->db, $page), // 3.24 (N-U6): "Draft by Jana, 21:05" in the top bar
        ];
    }

    /**
     * "Draft by Jana, 21:05" for a page with a draft (3.24, N-U6, Core\DraftAttribution); null = no draft or nobody known.
     *
     * @param array<string, mixed> $page ids, zmeneno, stavba_koncept
     */
    public static function draftLabel(\Kaleta\Core\Db $db, array $page): ?string
    {
        $author = \Kaleta\Core\DraftAttribution::forPages($db, [$page])[(int) $page['ids']] ?? null;

        return $author === null ? null : \Kaleta\Core\DraftAttribution::label($author);
    }

    /** The page returns to the text from the editor (the build stays in the versions). */
    protected function actionBuildText(): Response
    {
        $page = $this->request->isPost() ? $this->loadPage($this->request->postInt('ids')) : null;
        // 3.50 review: dropping the build drops its application form – the same lock as a publish (Builder\Publisher::guard)
        if ($page !== null && Build::$purposeAllowed === false && ApplicationForms::droppedApplicationForms($page['stavba'], null) !== []) {
            return $this->back('Only a user who may open Applications can remove a job application form – the page keeps its build.', 'edit', ['id' => (int) $page['ids']], 'chyba');
        }
        if ($page !== null && $page['stavba'] !== null) {
            $this->db->insert('stavba_revize', ['ids' => $page['ids'], 'datum' => date('Y-m-d H:i:s'), 'kdo' => $this->app->auth()->id(), 'stavba' => $page['stavba']]);
            $this->db->update('stranky', ['stavba' => null, 'stavba_koncept' => null] + Clock::edited($this->app->auth()->id()), ['ids' => $page['ids']]);
        }

        return $this->back('The page shows the text from the editor (the build\'s content without the layout). You will find the build in versions when you open the builder.', 'edit', ['id' => (int) ($page['ids'] ?? 0)]);
    }

    /** @return array<string, mixed>|null */
    private function loadPage(int $id): ?array
    {
        return $this->db->one('SELECT * FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$id]);
    }

    /** The previous form of the page text to the history (the last 30 versions). */
    private function saveVersion(int $ids, string $title, string $text): void
    {
        Publisher::textVersion($this->db, $ids, $this->app->auth()->id(), $title, $text);
    }

    /**
     * The page changed its slug: subpages move with it and the old URLs of visible pages are redirected. With slugs per
     * language (3.9) only the subpages of its own language version move – /en/sluzby/web is not a subpage of /sluzby – and
     * the redirects carry the language prefix (Core\Slug::redirectPath).
     */
    public static function move(\Kaleta\Core\Db $db, string $old, string $newVersion, bool $visible, string $language = ''): void
    {
        $redirect = fn (string $path): string => \Kaleta\Core\Slug::redirectPath($db, $path, $language);
        if ($visible) {
            RedirectStore::add($db, $redirect($old), $redirect($newVersion));
        }
        [$sameLanguage, $languageParams] = \Kaleta\Core\Slug::scope($db, $language);
        foreach ($db->all('SELECT ids, seo_link, zobrazit FROM {stranky} WHERE seo_link LIKE ?' . $sameLanguage, [addcslashes($old, '%_\\') . '/%', ...$languageParams]) as $p) {
            $target = $newVersion . substr($p['seo_link'], strlen($old));
            $db->update('stranky', ['seo_link' => $target], ['ids' => $p['ids']]);
            if ($p['zobrazit']) {
                RedirectStore::add($db, $redirect($p['seo_link']), $redirect($target));
            }
        }
    }

    /** Restoring an older version of the page text (the current form goes to the history). */
    protected function actionRestoreVersion(): Response
    {
        $version = $this->request->isPost() ? $this->db->one('SELECT * FROM {stranky_revize} WHERE idr = ?', [$this->request->postInt('idr')]) : null;
        $page = $version !== null ? $this->loadPage((int) $version['ids']) : null;
        if ($page === null) {
            return $this->back();
        }
        if (($refusal = $this->requirePublishPermission($page)) !== null) {
            return $refusal;
        }
        $this->saveVersion((int) $page['ids'], $page['titulek'], (string) $page['text']);
        $this->db->update('stranky', ['titulek' => $version['titulek'], 'text' => $version['text']] + Clock::edited($this->app->auth()->id()), ['ids' => $page['ids']]);
        \Kaleta\Core\SearchIndex::page($this->db, (int) $page['ids']); // 3.53 (A4)

        return $this->back(t('Version from %s restored.', format_date($version['datum'], true)), 'edit', ['id' => (int) $page['ids']]);
    }

    /**
     * The page as a JSON file – for transfer to another site running Kaleta. Version 2 (1.8) also carries the shared
     * classes and the components the build uses (Builder\PagePackage), so the page looks the same there.
     */
    protected function actionExport(): Response
    {
        $s = $this->loadPage($this->request->getInt('id'));
        if ($s === null) {
            return $this->error('Page does not exist.', 404);
        }
        $build = Build::fromJson($s['stavba_koncept'] ?? $s['stavba']);
        $json = (string) json_encode(['format' => 'kaleta-stranka', 'verze' => 2, 'titulek' => $s['titulek'], 'popis' => $s['popis'], 'text' => $s['text'],
            'stavba' => $build] + \Kaleta\Builder\PagePackage::collect($this->db, $build ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return new Response($json, 200, ['Content-Type' => 'application/json; charset=utf-8', 'Content-Disposition' => 'attachment; filename="stranka-' . basename(str_replace('/', '-', $s['seo_link'])) . '.json"']);
    }

    /** Import of a page from a JSON export: a hidden page is created, the build goes through the validator like any other. */
    protected function actionImport(): Response
    {
        $file = $_FILES['soubor']['tmp_name'] ?? '';
        $data = $this->request->isPost() && is_uploaded_file($file) && filesize($file) < 5_000_000 ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($data) || ($data['format'] ?? '') !== 'kaleta-stranka' || trim((string) ($data['titulek'] ?? '')) === '') {
            return $this->back('The file is not a page export.', '', [], 'chyba');
        }
        $title = mb_substr(trim((string) $data['titulek']), 0, 200);
        // never a system address (3.7, N37-2): a page "Subscription" would take over /subscription, so it gets subscription-2
        $wanted = slugify($title, 110);
        try {
            $text = \Kaleta\Core\HtmlLimits::guard(fn (): string => \Kaleta\Core\WpContent::safeHtml((string) ($data['text'] ?? '')));
        } catch (\Kaleta\Core\HtmlTooLarge $e) {
            return $this->back(t('The page was not imported: %s', $e->localized()), '', [], 'chyba');
        }
        $record = ['titulek' => $title, 'seo_link' => self::freeSlug($this->db, $wanted), 'popis' => mb_substr((string) ($data['popis'] ?? ''), 0, 300),
            'text' => $text, 'zobrazit' => 0, 'v_menu' => 0] + Clock::edited($this->app->auth()->id());
        $created = ['tridy' => 0, 'komponenty' => 0];
        if (is_array($data['stavba'] ?? null)) {
            // the classes and components that came with it first: the build then points at this site's components
            [$pageBuild, $created] = \Kaleta\Builder\PagePackage::import($this->app->settings(), $data, $data['stavba'], $this->app->auth()->isAdmin());
            [$build, $errors] = Build::sanitize($pageBuild, $this->app->auth()->isAdmin());
            $record['stavba_koncept'] = Build::toJson($build);
        }
        $id = $this->db->insert('stranky', $record);
        $extra = ($data['tridy'] ?? []) !== [] || ($data['komponenty'] ?? []) !== [];
        $renamed = Routes::slugReserved($wanted, $this->db) ? ' ' . t('The address %s is used by the system, so the page got %s.', '/' . $wanted, '/' . $record['seo_link']) : '';

        return $this->back(match (true) {
            $extra && !$this->app->auth()->isAdmin() => t('The page has been imported as hidden – check it and publish it.') . ' ' . t('Its classes and components were not imported – only an administrator can add them.'),
            $extra => t('The page has been imported as hidden – check it and publish it.') . ' ' . t('New classes: %d, new components: %d (those the site already had were kept).', $created['tridy'], $created['komponenty']),
            default => t('The page has been imported as hidden – check it and publish it.'),
        } . $renamed, 'edit', ['id' => $id]);
    }

    /** Deleting = moving to the trash: the page disappears from the site, the slug stays reserved and the page can be restored. */
    protected function actionDelete(): Response
    {
        $ids = $this->request->postInt('ids');
        if (!$this->request->isPost()) {
            return $this->back();
        }
        if (($refusal = $this->requirePublishPermission()) !== null) {
            return $refusal;
        }
        try { // 3.61 (ADMIN-8): the home page never goes to the trash; a page with a published application form only with Applications (3.50.1 review)
            \Kaleta\Core\PageTrash::trash($this->app, $ids, fn (?string $build) => Publisher::guardRemoval($build, $this->app));
        } catch (\DomainException $e) {
            return $e->getCode() === \Kaleta\Core\PageTrash::HOME_PAGE
                ? $this->back('The home page cannot be deleted. First choose another home page in Settings → General.', '', [], 'chyba')
                : $this->back('Only a user who may open Applications can remove a job application form – nothing was deleted.', '', [], 'chyba');
        }

        return $this->back(t('The page is in the trash. You can restore it for %d days.', self::TRASH_DAYS));
    }

    /** Restore from the trash: the page returns hidden, only the user publishes it. */
    protected function actionRestore(): Response
    {
        if ($this->request->isPost()) {
            $ids = $this->request->postInt('ids');
            $old = \Kaleta\Core\PageTrash::restore($this->db, $ids); // 3.61 (ADMIN-8): only a page in the trash
            if ($old !== null && ($slug = self::freeRestoredSlug($this->db, $ids)) !== null) {
                return $this->back(\Kaleta\Core\Routes::isNewsSlug($old, $this->db)
                    ? t('The page has been restored with the address %s, because the news now uses its old address – publish it in its settings.', '/' . $slug)
                    : t('The page has been restored with the address %s, because its old address %s is used by the system – publish it in its settings.', '/' . $slug, '/' . $old));
            }
        }

        return $this->back('The page has been restored as hidden – publish it in its settings.');
    }

    /**
     * A page back from the trash must not hide behind the news or a system address: when the custom news URL (Settings →
     * General, news_slug) took its slug meanwhile, or the slug is a word of the system (a page "form" from before 3.7 –
     * while it was in the trash the system took the English address back, 3.7 N37-2), the page and its subpages get a free
     * one (blog-2, form-2). Returns the new slug, null = unchanged.
     */
    public static function freeRestoredSlug(\Kaleta\Core\Db $db, int $ids): ?string
    {
        $page = $db->one('SELECT seo_link, jazyk FROM {stranky} WHERE ids = ?', [$ids]);
        [$slug, $language] = [(string) ($page['seo_link'] ?? ''), (string) ($page['jazyk'] ?? '')];
        if (!Routes::slugReserved($slug, $db)) {
            return null;
        }
        $free = \Kaleta\Core\Slug::makeUnique($slug . '-2', fn (string $a): bool => Routes::slugReserved($a, $db) || \Kaleta\Core\Slug::taken($db, 'stranky', $a, $language, $ids)
            || $db->value('SELECT 1 FROM {kolekce} WHERE seo_link = ?', [$a]) !== null, 120);
        $db->update('stranky', ['seo_link' => $free], ['ids' => $ids]);
        self::move($db, $slug, $free, false, $language); // the old address belongs to the news, so it gets no redirect

        return $free;
    }

    protected function actionDeletePermanently(): Response
    {
        if (($refusal = $this->requirePublishPermission()) !== null) {
            return $refusal;
        }
        if ($this->request->isPost()) {
            \Kaleta\Core\PageTrash::purge($this->db, $this->request->postInt('ids')); // its thread goes with it (3.26)
        }

        return $this->back('The page has been permanently deleted.', '', ['status' => 'kos']);
    }

    /**
     * Pages in the trash longer than TRASH_DAYS are deleted permanently (Core\PageTrash::purgeExpired since 3.61). Kept as a
     * forward until 4.1: Core\Scheduler of an older release may call it after an update has copied the new files (CORE-14).
     */
    public static function emptyTrash(\Kaleta\Core\Db $db): int
    {
        return \Kaleta\Core\PageTrash::purgeExpired($db);
    }

    /** 3.26: the page whose thread a comment form posts to – one that exists and is not in the trash. */
    protected function commentTarget(): ?array
    {
        $page = $this->db->one('SELECT ids, titulek FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$this->request->postInt('ids')]);

        return $page === null ? null : ['target' => \Kaleta\Core\Comments::page((int) $page['ids']), 'back' => ['edit', ['id' => (int) $page['ids']]], 'title' => (string) $page['titulek']];
    }

    /** 3.27: the page a task form is about – one that exists and is not in the trash – with its review date. */
    protected function taskTarget(): ?array
    {
        $page = $this->db->one('SELECT ids, titulek, review_by FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$this->request->postInt('ids')]);

        return $page === null ? null : ['target' => \Kaleta\Core\Comments::page((int) $page['ids']), 'back' => ['edit', ['id' => (int) $page['ids']]], 'title' => (string) $page['titulek'],
            'review' => $page['review_by'] !== null ? (string) $page['review_by'] : null];
    }

    /** Copy of the page including the build and the work-in-progress draft – hidden, with a free slug. */
    protected function actionDuplicate(): Response
    {
        $page = $this->request->isPost() ? $this->loadPage($this->request->postInt('ids')) : null;
        if ($page === null) {
            return $this->back();
        }
        $copy = array_diff_key($page, ['ids' => 0, 'smazano' => 0]);
        $copy['titulek'] = mb_substr(t('%s (copy)', $page['titulek']), 0, 200);
        $copy['seo_link'] = self::freeSlug($this->db, mb_substr($page['seo_link'] . '-kopie', 0, 110), language: (string) $page['jazyk']);
        $copy['zobrazit'] = 0;
        $copy['show_on_publish'] = 0;
        $copy['zverejnit_od'] = null; // 4.1.6: the copy never goes on the site by itself with the original
        $copy['v_menu'] = 0; // the copy does not get into the navigation until someone adds it there
        $copy['preklad_z'] = null;
        // 3.24: a copy of a page somebody is responsible for belongs to the person who made it (no e-mail – it is their own);
        // a copy of a page without a responsible person has none either
        $copy['owner_id'] = $page['owner_id'] !== null && $this->app->auth()->id() > 0 ? $this->app->auth()->id() : null;
        $copy = Clock::edited($this->app->auth()->id()) + $copy; // when and who (3.20, C11) – the stamp replaces the original's
        $id = $this->db->insert('stranky', $copy); // never the original's search text (Db::insert leaves it out) – the copy gets its own
        \Kaleta\Core\SearchIndex::page($this->db, $id);

        return $this->back('The copy of the page is hidden – edit it and publish it.', 'edit', ['id' => $id]);
    }

    /**
     * @param array<string, mixed> $page
     * @param array<string, string> $errors
     */
    private function form(array $page, array $errors = [], ?string $translationOf = null): Response
    {
        $language = (string) ($page['jazyk'] ?? '');
        $custom = (string) ($page['seo_link'] ?? '');
        $languageName = \Kaleta\Core\Language::AVAILABLE[$language][0] ?? $language;

        // 3.11 (UX310-4): a new translation says so in its heading – "Translation: Garden design → Português (Brasil)"
        return $this->view('form', $page['ids'] ? 'Edit page' : ($translationOf !== null ? t('Translation: %s → %s', $translationOf, $languageName) : 'New page'), [
            'untouched' => $page['ids'] && \Kaleta\Core\UntouchedDrafts::pages($this->db, [(int) $page['ids']]) !== [], // 4.3.2: a draft made only by opening the builder
            'page' => $page, 'errors' => $errors, 'translationOf' => $translationOf, 'languageName' => $languageName,
            // possible parent pages: the same language, not the page itself nor its subpages
            'parents' => array_values(array_filter($this->db->all('SELECT ids, titulek, seo_link FROM {stranky} WHERE jazyk = ? AND smazano IS NULL AND ids <> ? ORDER BY seo_link', [$language, (int) $page['ids']]),
                fn (array $s): bool => $custom === '' || !str_starts_with($s['seo_link'] . '/', $custom . '/'))),
            'versions' => $page['ids'] ? $this->db->all('SELECT r.idr, r.datum, r.titulek, IF(u.jmeno = \'\', u.user, u.jmeno) AS kdo FROM {stranky_revize} r LEFT JOIN {uzivatele} u ON u.idu = r.kdo WHERE r.ids = ? ORDER BY r.idr DESC LIMIT 30', [(int) $page['ids']]) : [],
            'home' => $page['ids'] > 0 && (int) $page['ids'] === $this->app->settings()->int('home_page'),
            'inMenu' => $page['ids'] > 0 ? \Kaleta\Core\Menu::hasPage($this->db, (int) $page['ids'], (string) ($page['jazyk'] ?? '')) : null,
            'customMenu' => \Kaleta\Core\Menu::load($this->db, 'hlavni', (string) ($page['jazyk'] ?? '')) !== null,
            // content check of the saved version (2.14, Core\ContentCheck); a page not saved yet has nothing to check
            'contentCheck' => $page['ids'] > 0 && !$this->request->isPost() ? \Kaleta\Core\ContentCheck::forPage($page) : [],
            // 3.24: who can be the responsible person – people who can open Pages (the stored one stays, "(former user)" when gone)
            'owners' => \Kaleta\Core\Assignment::candidates($this->db, 'page', (int) ($page['owner_id'] ?? 0)),
            // 3.26: the team's thread (a saved page only)
            'thread' => $page['ids'] ? $this->commentThread(\Kaleta\Core\Comments::page((int) $page['ids']), ['ids' => (int) $page['ids']]) : null,
            // 3.27: the page's tasks (a saved page only), with one click for its review date
            'tasks' => $page['ids'] ? $this->taskPanel(\Kaleta\Core\Comments::page((int) $page['ids']), ['ids' => (int) $page['ids']],
                ['review' => ($page['review_by'] ?? null) ? (string) $page['review_by'] : null, 'title' => (string) $page['titulek']]) : null,
        ], $page['ids'] ? (string) $page['titulek'] : '');
    }
}
