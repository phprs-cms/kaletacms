<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\Module;
use Kaleta\Admin\BuilderActions;
use Kaleta\Core\Language;
use Kaleta\Core\Notices;
use Kaleta\Core\Response;
use Kaleta\Builder\Collections as KolekceObsahu;
use Kaleta\Builder\ItemImport;
use Kaleta\Builder\CollectionCategories as CategoryTree;
use Kaleta\Builder\Publisher;
use Kaleta\Core\Routes;
use Kaleta\Core\Clock;

/**
 * Collections – custom content types (references, team, products, branches…). The field definition and the item template
 * are changed by the administrator, the items by anyone with access to the module. The Collection list element in the
 * builder puts them on the site.
 */
final class Collections extends Module
{
    use BuilderActions {
        actionBuilder as protected openBuilder;
    }
    use \Kaleta\Admin\CommentActions; // 3.26: the team's thread in the item form
    use \Kaleta\Admin\TaskActions, \Kaleta\Admin\PositionActions; // 3.27: the item's tasks in its form; 4.0.14: positions of items from their addresses

    public const string IDENT = 'collections';
    public const string NAME = 'Collections';
    public const string GROUP = 'Content';
    public const string ICON = 'kolekce';

    /**
     * 3.18.3 (owner's request): at most this many collections get their own item in the left menu – a direct link to
     * their items (products, job openings). More would push the rest of the menu down; the others stay under Collections.
     * 3.25 (menu design §6.3): 5, then "More…" to the list of collections.
     */
    public const int MENU_LIMIT = 5;
    private const int ITEMS_PER_PAGE = 100; // 3.52 (A6): a collection with hundreds of items is paged, the search and filter kept

    /**
     * The collections for the left menu and the command palette (3.18.3), in the order of their names: id, name and
     * whether the collection wants a menu item (admin_menu) and its icon (3.19; null = the list icon). Call only for a
     * person who may open the module. Never throws – a database without the columns (before the migration ran) gives the
     * links without icons, or none.
     *
     * @return list<array{id: int, name: string, menu: bool, icon: ?string}>
     */
    public static function menuCollections(\Kaleta\Core\App $app): array
    {
        $db = $app->db();
        foreach (['idk, nazev, admin_menu, icon', 'idk, nazev, admin_menu'] as $columns) { // 3.19: icon comes with migration 0104
            try {
                return array_map(static fn (array $r): array => ['id' => (int) $r['idk'], 'name' => (string) $r['nazev'], 'menu' => (bool) $r['admin_menu'],
                    'icon' => KolekceObsahu::icon($r['icon'] ?? null)],
                    $db->all('SELECT ' . $columns . ' FROM {kolekce} ORDER BY ' . $db->sortText('nazev') . ', idk LIMIT 300'));
            } catch (\Throwable) {
                continue;
            }
        }

        return [];
    }

    protected function actionList(): Response
    {
        return $this->view('list', 'Collections', [
            'presets' => \Kaleta\Builder\Presets::all(),
            'collection' => $this->db->all('SELECT k.idk, k.nazev, k.seo_link, k.detail, k.icon, (SELECT COUNT(*) FROM {kolekce_polozky} p WHERE p.idk = k.idk AND p.smazano IS NULL) AS pocet FROM {kolekce} k ORDER BY ' . $this->db->sortText('k.nazev')),
        ]);
    }

    /* ---------- collection definition (administrator) ---------- */

    /** @return array<string, string> collections an item link can point to (2.10): address => name */
    private function otherCollections(int $idk): array
    {
        return $this->db->pairs('SELECT seo_link, nazev FROM {kolekce} WHERE idk <> ? ORDER BY ' . $this->db->sortText('nazev'), [$idk]);
    }

    /** A ready-made collection (2.10, 2.11 Builder\Presets): its fields, item pages, structured data and the redirect of hidden items. */
    protected function actionPreset(): Response
    {
        if (($refusal = $this->admin()) !== null || !$this->request->isPost()) {
            return $refusal ?? $this->back();
        }
        [$id, $pageId] = \Kaleta\Builder\Presets::createWithPage($this->app, $this->request->post('preset')) ?? [null, null];
        if ($id === null) {
            return $this->back('Unknown template.', '', [], 'chyba');
        }
        // 3.11 (UX310-5): the message says what really happened – the list page is made only when its address is free
        $path = '/' . (string) $this->db->value('SELECT seo_link FROM {kolekce} WHERE idk = ?', [$id]);
        $page = $pageId === null ? $this->db->one("SELECT ids, titulek FROM {stranky} WHERE seo_link = ? AND jazyk = '' AND smazano IS NULL", [ltrim($path, '/')]) : null;

        return $this->back(match (true) {
            // 3.20 (C5): the items screen below carries the links – the page, its builder, Publish and the menu
            $pageId !== null => t('Created, with a hidden page %s that lists it – add the first items, then publish the page from the “Listing page” line below.', $path),
            $page !== null => t('Created. The page “%s” already uses the address %s, so no list page was added – open that page in the builder and add the Collection list element.', (string) $page['titulek'], $path),
            default => t('Created. The address %s is taken, so no list page was added – add the Collection list element to a page in the builder.', $path),
        }, 'items', ['id' => $id]);
    }

    protected function actionNew(): Response
    {
        return $this->admin() ?? $this->view('form', 'New collection', ['k' => ['idk' => 0, 'nazev' => '', 'seo_link' => '', 'detail' => 0, 'admin_menu' => 1, 'icon' => null, 'pole' => [
            ['klic' => '', 'popisek' => t('Description'), 'typ' => 'radky'], ['klic' => '', 'popisek' => t('Image'), 'typ' => 'obrazek'],
        ]], 'otherCollections' => $this->otherCollections(0)]);
    }

    protected function actionEdit(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));

        return $this->admin() ?? ($k === null ? $this->error('The collection does not exist.', 404) : $this->view('form', $k['nazev'], ['k' => $k, 'otherCollections' => $this->otherCollections((int) $k['idk'])]));
    }

    protected function actionSave(): Response
    {
        if (($refusal = $this->admin()) !== null || !$this->request->isPost()) {
            return $refusal ?? $this->back();
        }
        $r = $this->request;
        $id = $r->postInt('idk');
        $previous = $id > 0 ? KolekceObsahu::byId($this->db, $id) : null;
        $name = mb_substr(trim($r->post('nazev')), 0, 100);
        if ($name === '') {
            return $this->back('The collection needs a name.', $id > 0 ? 'edit' : 'new', $id > 0 ? ['id' => $id] : [], 'chyba');
        }
        $seo = slugify($r->post('seo_link') !== '' ? $r->post('seo_link') : $name, 110);
        // an unchanged slug stays, also one a later release reserved (3.7)
        if ($seo !== ($previous['seo_link'] ?? null) && (in_array($seo, Routes::RESERVED_SLUGS, true) || isset(Language::AVAILABLE[$seo]) || \Kaleta\Core\Routes::isNewsSlug($seo, $this->db))
            || $this->db->value('SELECT idk FROM {kolekce} WHERE seo_link = ? AND idk <> ?', [$seo, $id]) !== null) {
            return $this->back(t('The address “%s” is already used by the system or another collection.', $seo), $id > 0 ? 'edit' : 'new', $id > 0 ? ['id' => $id] : [], 'chyba');
        }
        // the key of an existing field does not change (item values are stored under it); new fields get it from the label
        $field = KolekceObsahu::sanitizeFields(is_array($_POST['pole'] ?? null) ? array_values($_POST['pole']) : []);
        $redirect = KolekceObsahu::cleanRedirect($r->post('hidden_redirect'));
        if ($redirect === null) {
            return $this->back('The redirect of hidden items must be an address on the site (/team) or https://…', $id > 0 ? 'edit' : 'new', $id > 0 ? ['id' => $id] : [], 'chyba');
        }
        $data = ['nazev' => $name, 'seo_link' => $seo, 'detail' => $r->postBool('detail') ? 1 : 0, 'admin_menu' => $r->postBool('admin_menu') ? 1 : 0,
            'icon' => KolekceObsahu::icon($r->post('icon')), 'hidden_redirect' => $redirect, 'pole' => (string) json_encode($field, JSON_UNESCAPED_UNICODE), 'zmeneno' => date('Y-m-d H:i:s')];
        if (is_array($_POST['schema'] ?? null)) {
            $schema = \Kaleta\Builder\CollectionSchema::sanitize($_POST['schema'], $field);
            $data['schema_org'] = $schema === null ? null : (string) json_encode($schema, JSON_UNESCAPED_UNICODE);
        }
        if ($previous !== null) {
            KolekceObsahu::update($this->db, $previous, $data); // 3.53 (A4): a change of the searched fields empties the items' search text
        } else {
            $id = $this->db->insert('kolekce', $data);
        }
        \Kaleta\Core\PageCache::clear();

        return $this->back('The collection was saved.', $r->post('po_ulozeni') === 'zustat' ? 'edit' : 'items', ['id' => $id]);
    }

    protected function actionDelete(): Response
    {
        if (($refusal = $this->admin()) !== null) {
            return $refusal;
        }
        if ($this->request->isPost()) {
            $k = KolekceObsahu::byId($this->db, $this->request->postInt('idk'));
            // an official notice board keeps its notices for good (2.11, Core\Notices)
            if ($k !== null && ($count = Notices::count($this->db, $k)) > 0) {
                return $this->back(t(Notices::REFUSAL_COLLECTION, $count), 'edit', ['id' => $k['idk']], 'chyba');
            }
            KolekceObsahu::delete($this->db, $this->request->postInt('idk')); // step by step, never one deep cascade (3.12)
        }

        return $this->back('The collection and its items were deleted.');
    }

    /* ---------- items ---------- */

    protected function actionItems(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        if ($k === null) {
            return $this->error('The collection does not exist.', 404);
        }
        [$siteLanguages, $language, $column] = $this->readLanguageFilter();
        $trash = $this->request->get('status') === 'kos';
        $mine = !$trash && $this->request->get('status') === 'mine'; // 3.24: the items I am the responsible person for
        $me = $this->app->auth()->id();
        // 3.18.3: besides the language, the list filters by the category and by each choice field (a job by its kind and workplace, a
        // posting by its state…): ?category=<id>&field_<key>=<option>; an unknown category or option is no filter
        $categories = CategoryTree::has($this->db, (int) $k['idk']) ? CategoryTree::choices($this->db, (int) $k['idk'], $column ?? '') : [];
        $category = in_array($this->request->getInt('category'), array_column($categories, 'id'), true) ? $this->request->getInt('category') : 0;
        // N3183-1: a choice field whose stored key is not a field key (written some other way than sanitizeFields) is no filter
        $choiceFields = array_values(array_filter($k['pole'], fn (array $f): bool => $f['typ'] === 'volba' && is_array($f['moznosti'] ?? null)
            && KolekceObsahu::jsonField((string) ($f['klic'] ?? '')) !== null));
        $fieldFilter = [];
        foreach ($choiceFields as $f) {
            $value = $this->request->get('field_' . $f['klic']);
            if (in_array($value, $f['moznosti'] ?? [], true)) {
                $fieldFilter[$f['klic']] = $value;
            }
        }
        $search = mb_substr(trim($this->request->get('search')), 0, 100);
        [$searchSql, $searchParams] = KolekceObsahu::itemSearch($search, \Kaleta\Core\SearchIndex::ready($this->app->settings())); // as MCP list_collection_items
        $where = 'idk = ? AND ' . $searchSql . ' AND smazano IS ' . ($trash ? 'NOT NULL' : 'NULL') . ($mine ? ' AND owner_id = ' . $me : '');
        $params = [$k['idk'], ...$searchParams];
        if ($column !== null) {
            $where .= ' AND jazyk = ?';
            $params[] = $column;
        }
        foreach ($fieldFilter as $key => $value) {
            $where .= ' AND ' . KolekceObsahu::jsonField((string) $key) . ' = ?'; // checked against KEY_PATTERN above (N3183-1)
            $params[] = $value;
        }
        if ($category > 0) {
            $ids = CategoryTree::withChildren($this->db, $category, false);
            $where .= ' AND idp IN (SELECT idp FROM {collection_item_categories} WHERE category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . '))';
            $params = [...$params, ...$ids];
        }
        $total = (int) $this->db->value('SELECT COUNT(*) FROM {kolekce_polozky} WHERE ' . $where, $params);
        $pageNumber = $this->pageNumber($total, self::ITEMS_PER_PAGE);

        return $this->view('items', $k['nazev'], ['k' => $k, 'languages' => Language::additional($this->app->settings()), 'siteLanguages' => $siteLanguages, 'language' => $language,
            'categories' => $categories, 'category' => $category, 'choiceFields' => $choiceFields, 'fieldFilter' => $fieldFilter,
            'filtered' => $language !== '' || $category > 0 || $fieldFilter !== [] || $mine || $search !== '', 'search' => $search,
            'orderFiltered' => $category > 0 || $fieldFilter !== [] || $mine || $search !== '', // 4.3.1: a language is a whole order of its own
            'total' => $total, 'pageNumber' => $pageNumber, 'pageCount' => (int) ceil($total / self::ITEMS_PER_PAGE),
            'trash' => $trash, 'noticeBoard' => Notices::isNotices($k), 'inTrash' => (int) $this->db->value('SELECT COUNT(*) FROM {kolekce_polozky} WHERE idk = ? AND smazano IS NOT NULL', [$k['idk']]),
            'mine' => $mine, 'mineCount' => (int) $this->db->value('SELECT COUNT(*) FROM {kolekce_polozky} WHERE idk = ? AND smazano IS NULL AND owner_id = ?', [$k['idk'], $me]),
            // 3.20 (C5): the page that lists the collection (a preset makes it hidden) – its state, builder, publishing and the menu
            'listingPage' => $this->app->auth()->hasModule('pages') ? self::listingPage($this->app, $k) : null,
            // a document library (2.11): how often each document was downloaded, and its stable address
            'downloads' => \Kaleta\Core\Documents::fileField($k) !== null ? \Kaleta\Core\Documents::counts($this->db, (int) $k['idk']) : null,
            // 3.34 B: a jobs collection – "Applications: new / all" per job, only for people with the section Applications;
            // 3.41: also any other collection whose items have applications (an application form in its item template)
            'applicationCounts' => isset($this->kernel->modules()[\Kaleta\Core\Applications::SECTION])
                && (($applicationCounts = \Kaleta\Core\Applications::countsByItem($this->db, (int) $k['idk'])) !== [] || ($k['preset'] ?? '') === \Kaleta\Core\Jobs::PRESET)
                ? $applicationCounts : null,
            // 3.14: staff copy their own signature in My account – said on a people collection once someone is linked to a record
            'staffSignatures' => !$trash && \Kaleta\Builder\EmailSignature::isPeople($k)
                && \Kaleta\Builder\TeamRecord::linked($this->db, $this->db->all('SELECT idu, email, team_item_id FROM {uzivatele} WHERE blokovat = 0')) !== [],
            'items' => $this->db->all('SELECT idp, nazev, seo_link, poradi, zobrazit, zverejnit_od, jazyk, datum, smazano, valid_until, review_by FROM {kolekce_polozky} WHERE ' . $where
                . ' ORDER BY ' . ($trash ? 'smazano DESC' : 'jazyk, poradi, ' . $this->db->sortText('nazev')) . ', idp LIMIT ' . self::ITEMS_PER_PAGE . ' OFFSET ' . (($pageNumber - 1) * self::ITEMS_PER_PAGE), $params)]);
    }

    /**
     * The page that lists a collection (3.20, C5): the hidden page a preset made (it has the collection's address) or, failing
     * that, the first page whose build (published or draft) has a Collection list of it. With whether it is published and in
     * the saved main menu (null = the menu is automatic, the page's "in menu" flag applies).
     *
     * @param array<string, mixed> $k the collection
     * @return array{id: int, title: string, path: string, url: string, visible: bool, in_menu: ?bool}|null
     */
    public static function listingPage(\Kaleta\Core\App $app, array $k): ?array
    {
        $db = $app->db();
        $columns = 'ids, titulek, seo_link, jazyk, zobrazit, v_menu';
        // 3.20 (N320-2): only a page whose build lists the collection counts – the preset skips its page when the slug is taken,
        // so a page that merely has the collection's address is somebody else's; the page at that address comes first
        $pattern = '%"kolekce":' . json_encode((string) $k['seo_link'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '%';
        $page = $db->one('SELECT ' . $columns . " FROM {stranky} WHERE smazano IS NULL AND (stavba LIKE ? OR stavba_koncept LIKE ?) ORDER BY seo_link = ? DESC, jazyk = '' DESC, ids LIMIT 1",
            [$pattern, $pattern, (string) $k['seo_link']]);
        if ($page === null) {
            return null;
        }
        $path = '/' . ((string) $page['jazyk'] !== '' ? $page['jazyk'] . '/' : '') . $page['seo_link'];
        $inMenu = \Kaleta\Core\Menu::hasPage($db, (int) $page['ids'], (string) $page['jazyk'], (string) $page['seo_link']);

        return ['id' => (int) $page['ids'], 'title' => (string) $page['titulek'], 'path' => $path,
            'url' => $app->url(ltrim($path, '/')) . ((int) $page['zobrazit'] === 1 ? '' : '?build=koncept'),
            'visible' => (int) $page['zobrazit'] === 1, 'in_menu' => $inMenu ?? ((int) $page['v_menu'] === 1)];
    }

    /** 3.20 (C5): publishes the page that lists the collection from the items screen – the same as "Publish" in Pages. */
    protected function actionPublishPage(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->postInt('id'));
        if (!$this->request->isPost() || $k === null) {
            return $this->back();
        }
        $auth = $this->app->auth();
        if (!$auth->hasModule('pages') || !$auth->canPublish()) {
            return $this->error('You do not have permission to publish pages.', 403);
        }
        $page = self::listingPage($this->app, $k);
        if ($page === null) {
            return $this->back('The collection has no page that lists it.', 'items', ['id' => $k['idk']], 'chyba');
        }
        if (!$page['visible']) {
            // 3.20 (N320-4): stamped like every edit in Pages (when and who), logged as one page shown
            $this->db->update('stranky', ['zobrazit' => 1, 'show_on_publish' => 0, 'zverejnit_od' => null] + Clock::edited($auth->id()), ['ids' => $page['id']]);
            \Kaleta\Core\ChangeLog::write($this->app, 'pages', 'shown', mb_substr($page['title'], 0, 80));
            \Kaleta\Core\PageCache::clear();
        }

        return $this->back(t('The page %s is published.', $page['path']), 'items', ['id' => $k['idk']]);
    }

    protected function actionItem(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        if ($k === null) {
            return $this->error('The collection does not exist.', 404);
        }
        $idp = $this->request->getInt('item');
        // an item in the trash is not edited (saving would publish it again) – it comes back through Restore first
        $p = $idp > 0 ? $this->db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$idp, $k['idk']]) : null;
        if ($idp > 0 && $p === null) {
            return $this->error('The item does not exist.', 404);
        }
        $assigned = $p !== null ? CategoryTree::ofItem($this->db, (int) $p['idp']) : [];
        if ($p === null) {
            // a new translation from the translation overview (2.14): the original's values, hidden, in the chosen language with the same address
            $language = Language::column($this->app->settings(), $this->request->get('language'));
            $original = $language !== '' ? $this->db->one("SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND jazyk = '' AND smazano IS NULL", [$this->request->getInt('original'), $k['idk']]) : null;
            $p = ['idp' => 0, 'nazev' => $original['nazev'] ?? '', 'seo_link' => $original['seo_link'] ?? '', 'data' => $original['data'] ?? '{}', 'poradi' => $original['poradi'] ?? \Kaleta\Builder\Collections::nextOrder($this->db, (int) $k['idk'], $language), 'zobrazit' => $original === null ? 1 : 0,
                'jazyk' => $language, 'datum' => date('Y-m-d H:i:s'), 'seo_titulek' => '', 'popis' => '', 'obrazek' => $original['obrazek'] ?? '', 'noindex' => 0, 'zverejnit_od' => null, 'valid_until' => null, 'review_by' => null];
            $assigned = $original !== null ? CategoryTree::ofItem($this->db, (int) $original['idp']) : ($this->request->getInt('category') > 0 ? [$this->request->getInt('category')] : []);
        }
        $p['data'] = json_decode((string) $p['data'], true) ?: [];

        return $this->view('item', $p['nazev'] !== '' ? $p['nazev'] : t('New item'), ['k' => $k, 'p' => $p,
            // 3.7: the categories to tick, with the names of the item's language
            'categories' => CategoryTree::choices($this->db, (int) $k['idk'], (string) $p['jazyk']), 'assigned' => $assigned,
            'versions' => $p['idp'] > 0 ? \Kaleta\Builder\Publisher::listAll($this->db, ['cast' => 'polozka:' . (int) $p['idp']]) : [],
            'owners' => \Kaleta\Core\Assignment::candidates($this->db, 'item', (int) ($p['owner_id'] ?? 0)), // 3.24: the responsible person
            'thread' => $p['idp'] > 0 ? $this->commentThread(\Kaleta\Core\Comments::item((int) $p['idp']), ['idk' => (int) $k['idk'], 'idp' => (int) $p['idp']]) : null, // 3.26
            // 3.27: the item's tasks, with one click for its review date
            'tasks' => $p['idp'] > 0 ? $this->taskPanel(\Kaleta\Core\Comments::item((int) $p['idp']), ['idk' => (int) $k['idk'], 'idp' => (int) $p['idp']],
                ['review' => ($p['review_by'] ?? null) ? (string) $p['review_by'] : null, 'title' => (string) $p['nazev']]) : null,
            // the audit trail of a notice (2.11, Core\Notices), newest first
            'noticeLog' => $p['idp'] > 0 && Notices::isNotices($k) ? array_reverse(Notices::entries($this->db, (int) $k['idk'], (int) $p['idp'])) : [],
            // 3.38: the box "Internal prices" – only with the feature and the section Quotes, by its own query (null = no box)
            'internalPrices' => \Kaleta\Admin\Modules\Quotes::itemBox($this->app, (int) $p['idp'])]);
    }

    protected function actionSaveItem(): Response
    {
        $r = $this->request;
        $k = $r->isPost() ? KolekceObsahu::byId($this->db, $r->postInt('idk')) : null;
        if ($k === null) {
            return $this->back();
        }
        $idp = $r->postInt('idp');
        $name = mb_substr(trim($r->post('nazev')), 0, 200);
        if ($name === '') {
            return $this->back('The item needs a name.', 'item', ['id' => $k['idk'], 'item' => $idp], 'chyba');
        }
        $errors = [];
        $data = KolekceObsahu::sanitizeData($k['pole'], is_array($_POST['data'] ?? null) ? $_POST['data'] : [], $errors);
        $seo = slugify($r->post('seo_link') !== '' ? $r->post('seo_link') : $name, 150);
        // the slug is unique within a language: a translation of the item can have the same one (/compare/wordpress, /de/compare/wordpress)
        // 4.3.1: an item of a version that is switched off keeps its language – the form does not show it
        $language = Language::columnFromForm($this->app->settings(), array_key_exists('jazyk', $_POST) ? $r->post('jazyk') : null,
            $idp > 0 ? $this->db->value('SELECT jazyk FROM {kolekce_polozky} WHERE idp = ? AND idk = ?', [$idp, $k['idk']]) : null);
        // 3.7: never a category's address – a given one is refused, one made from the name gets a number
        $storedSlug = $idp > 0 ? (string) $this->db->value('SELECT seo_link FROM {kolekce_polozky} WHERE idp = ? AND idk = ?', [$idp, $k['idk']]) : '';
        if ($r->post('seo_link') !== '' && $seo !== $storedSlug && CategoryTree::slugIsCategory($this->db, (int) $k['idk'], $seo, $language)) {
            return $this->back(CategoryTree::itemSlugRefusal($seo), 'item', ['id' => $k['idk'], 'item' => $idp], 'chyba');
        }
        $seo = CategoryTree::freeItemSlug($this->db, (int) $k['idk'], $language, $seo, $idp, $storedSlug);
        // 4.3.1: the untouched number offered for another language than the one chosen in the form is counted again for this one
        $order = $r->postInt('poradi');
        [$offered, $offeredFor] = explode('|', $r->post('order_offered') . '|', 3);
        $order = $idp === 0 && $offered === (string) $order && $offeredFor !== $language ? KolekceObsahu::nextOrder($this->db, (int) $k['idk'], $language) : $order;
        $row = ['idk' => $k['idk'], 'nazev' => $name, 'seo_link' => $seo, 'data' => (string) json_encode($data, JSON_UNESCAPED_UNICODE),
            'poradi' => max(-9999, min(9999, $order)), 'jazyk' => $language, 'zmeneno' => date('Y-m-d H:i:s'),
            'valid_until' => \Kaleta\Core\Validity::date($r->post('valid_until')), 'review_by' => \Kaleta\Core\Validity::date($r->post('review_by'))] // 2.10
            + KolekceObsahu::pageFields($_POST, $r->postBool('zobrazit'));
        if ($k['detail']) {
            // 3.22 (C13): the canonical address of the item page (the field is in the form only for a collection with item pages)
            $canonical = \Kaleta\Core\CanonicalUrl::clean($r->post('canonical_url'));
            if ($canonical === null) {
                return $this->back(\Kaleta\Core\CanonicalUrl::REFUSAL, 'item', ['id' => $k['idk'], 'item' => $idp], 'chyba');
            }
            $row['canonical_url'] = $canonical;
        }
        $previous = $idp > 0 ? $this->db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$idp, $k['idk']]) : null;
        // 3.35 (N107): without the permission to publish (an author-level role) an item is prepared hidden – a new one stays
        // hidden, one on the site (or scheduled) is not changed; an editor publishes it
        if ($idp > 0 && ($refusal = $this->requirePublish($previous ?? ['zobrazit' => 1])) !== null) {
            return $refusal;
        }
        if (!$this->app->auth()->canPublish()) {
            $row['zobrazit'] = 0;
            $row['zverejnit_od'] = null;
        }
        // a notice that is (or was) on the board cannot be hidden (2.11, Core\Notices)
        if (Notices::refusesHiding($k, $data, (bool) $row['zobrazit'])) {
            return $this->back(t(Notices::REFUSAL_HIDE), 'item', ['id' => $k['idk'], 'item' => $idp], 'chyba');
        }
        // 3.24: the responsible person – only when the form has the field; a new item starts with nobody unless chosen
        $storedOwner = ($previous['owner_id'] ?? null) === null ? null : (int) $previous['owner_id'];
        if (array_key_exists('owner_id', $_POST)) {
            $row['owner_id'] = \Kaleta\Core\Assignment::fromForm($this->db, 'item', $r->postInt('owner_id'), $storedOwner);
        }
        if ($previous !== null) {
            KolekceObsahu::saveVersion($this->app, $previous, $row);
            \Kaleta\Builder\CollectionAddresses::saveItem($this->db, $k, $previous, $row); // 4.1.5: a changed address redirects
        } else {
            $idp = $this->db->insert('kolekce_polozky', $row + ['datum' => date('Y-m-d H:i:s')]);
            \Kaleta\Core\Slug::fromId($this->db, 'kolekce_polozky', $idp); // a name with nothing to transliterate: item-<id>
        }
        \Kaleta\Core\SearchIndex::item($this->db, $idp); // 3.53 (A4): the saved item is searchable with the next request
        if ($r->post('kategorie_formular') === '1') {
            CategoryTree::assign($this->db, $idp, (int) $k['idk'], array_map(intval(...), $r->postList('kategorie'))); // 3.7: the ticked categories
        }
        if (isset($row['owner_id']) && $row['owner_id'] !== $storedOwner) {
            \Kaleta\Core\Assignment::notify($this->app, 'item', $idp, (int) $row['owner_id'], $this->app->auth()->id()); // one e-mail, never to oneself
        }
        // 3.12: the first published item shows its hidden categories – the person is told which (N312-3)
        $shown = (bool) $row['zobrazit'] && (int) ($previous['zobrazit'] ?? 0) === 0 ? CategoryTree::showForItems($this->db, [$idp], $this->app) : ['shown' => [], 'waiting' => []];
        Notices::recordSave($this->app, $k, $previous, $row, $idp);
        \Kaleta\Core\PageCache::clear();
        if ($errors !== []) {
            \Kaleta\Core\ChangeLog::changedAnyway(); // the item is saved: the save is logged although the message is an error (3.23.1)
            return $this->back(t('The item is saved, but these fields had an invalid value and were left empty: %s', implode(', ', $errors)), 'item', ['id' => $k['idk'], 'item' => $idp], 'chyba');
        }

        // 3.44 (N168 b): an item whose address is its code in the price list – a changed address is said out loud
        // 3.44 review L4 (b): only for someone who may open Quotes – the warning says that the item has an internal price
        $priceWarning = $previous !== null && \Kaleta\Core\Prices::mayRead($this->db, $this->app->settings(), $this->app->auth()->id())
            ? \Kaleta\Core\Prices::addressChangeWarning($this->db, $idp, (string) $previous['seo_link'], $seo) : null;
        if ($priceWarning !== null) {
            return $this->back(trim(t('The item was saved.') . ' ' . $priceWarning), 'item', ['id' => $k['idk'], 'item' => $idp], 'varovani');
        }

        // 4.0.1: where the button leads – the list, the saved item (zustat, as in News) or the next new one in the same language (dalsi)
        [$action, $next] = match ($r->post('po_ulozeni')) {
            'zustat' => ['item', ['item' => $idp]],
            'dalsi' => ['item', $language !== '' ? ['language' => $language] : []],
            default => ['items', []],
        };

        return $this->back(trim(t('The item was saved.') . ' ' . CategoryTree::shownMessage($shown)), $action, ['id' => $k['idk']] + $next);
    }

    /**
     * 4.0.1: the order of the items typed right in the list, one save per page of it. Only the numbers that differ are
     * written, and only to items of this collection outside the trash; a role that does not publish moves hidden items
     * only (3.35, N107). The content stays as it was, so neither zmeneno (it would mark the translations as outdated) nor
     * a version is written. The address keeps the filter and the page of the list.
     */
    protected function actionSaveOrder(): Response
    {
        $k = $this->request->isPost() ? KolekceObsahu::byId($this->db, $this->request->postInt('idk')) : null;
        if ($k === null) {
            return $this->back();
        }
        $order = self::postedOrder($_POST['poradi'] ?? null);
        $mayPublish = $this->app->auth()->canPublish();
        $changed = 0;
        $items = $order === [] ? [] : $this->db->all('SELECT idp, poradi, zobrazit, zverejnit_od FROM {kolekce_polozky} WHERE idk = ? AND smazano IS NULL AND FIND_IN_SET(idp, ?) > 0',
            [$k['idk'], implode(',', array_keys($order))]);
        foreach ($items as $p) {
            $number = $order[(int) $p['idp']];
            if ((int) $p['poradi'] !== $number && ($mayPublish || self::isDraft($p))) {
                $this->db->update('kolekce_polozky', ['poradi' => $number], ['idp' => (int) $p['idp']]);
                $changed++;
            }
        }
        $list = ['id' => $k['idk']];
        foreach (['status', 'language', 'category', ...array_map(fn (array $f): string => 'field_' . $f['klic'], $k['pole']), 'search', 'page'] as $name) {
            if ($this->request->get($name) !== '') {
                $list[$name] = $this->request->get($name);
            }
        }
        if ($changed === 0) {
            return $this->back('No order number was changed.', 'items', $list, 'chyba'); // as the bulk actions: nothing done, nothing logged
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'collections', 'save_order', mb_substr($k['seo_link'], 0, 80) . ': ' . $changed);
        \Kaleta\Core\PageCache::clear();

        return $this->back('The order of the items was saved.', 'items', $list);
    }

    /**
     * The order numbers of the list form (poradi[<item>] = number): item => number within the limits of the item form. An
     * emptied field or one that is not a whole number is left out – it changes nothing. Pure.
     *
     * @return array<int, int>
     */
    public static function postedOrder(mixed $posted): array
    {
        $order = [];
        foreach (is_array($posted) ? $posted : [] as $idp => $value) {
            if (is_int($idp) && $idp > 0 && is_string($value) && preg_match('/^-?\d{1,9}$/', trim($value))) {
                $order[$idp] = max(-9999, min(9999, (int) trim($value)));
            }
        }

        return $order;
    }

    /** Actions the list does with ticked items (2.14): show, hide, language version, trash. A notice board keeps its notices (2.11). */
    protected function actionBulkItems(): Response
    {
        $idk = $this->request->postInt('idk');
        $k = $this->request->isPost() ? KolekceObsahu::byId($this->db, $idk) : null;
        $action = $this->request->post('provest');
        if ($k === null || !in_array($action, ['zobrazit', 'skryt', 'jazyk', 'kos'], true)) {
            return $this->back('Unknown action.', 'items', ['id' => $idk], 'chyba');
        }
        if (Notices::isNotices($k) && $action !== 'zobrazit') {
            return $this->back(t($action === 'kos' ? Notices::REFUSAL_DELETE : Notices::REFUSAL_HIDE), 'items', ['id' => $idk], 'chyba');
        }
        $ids = array_unique(array_map(intval(...), $this->request->postList('oznacene')));
        if ($ids === []) {
            return $this->nothingSelected('items', ['id' => $idk]);
        }
        $language = Language::column($this->app->settings(), $this->request->post('jazyk'));
        $done = 0;
        $skipped = 0;
        $published = [];
        $mayPublish = $this->app->auth()->canPublish();
        if (!$mayPublish && $action === 'zobrazit') {
            return $this->back(self::LIVE_ITEM_REFUSAL, 'items', ['id' => $idk], 'chyba'); // 3.35 (N107)
        }
        foreach ($ids as $idp) {
            $p = $this->db->one('SELECT idp, nazev, seo_link, jazyk, zobrazit, zverejnit_od FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$idp, $idk]);
            // the address is unique within a language: an item whose address the target language already has stays where it is;
            // 3.35 (N107): without the permission to publish only hidden items are touched
            if ($p === null || (!$mayPublish && !self::isDraft($p))
                || ($action === 'jazyk' && $this->db->value('SELECT 1 FROM {kolekce_polozky} WHERE idk = ? AND jazyk = ? AND seo_link = ? AND idp <> ?', [$idk, $language, $p['seo_link'], $idp]) !== null)) {
                $skipped++;
                continue;
            }
            $now = date('Y-m-d H:i:s');
            match ($action) {
                'zobrazit' => $this->db->update('kolekce_polozky', ['zobrazit' => 1, 'zverejnit_od' => null, 'zmeneno' => $now], ['idp' => $idp]),
                'skryt' => $this->db->update('kolekce_polozky', ['zobrazit' => 0, 'zmeneno' => $now], ['idp' => $idp]),
                'jazyk' => $this->db->update('kolekce_polozky', ['jazyk' => $language, 'zmeneno' => $now], ['idp' => $idp]),
                default => self::trashItem($this->db, $idp, $idk),
            };
            if ($action === 'zobrazit' && (int) $p['zobrazit'] === 0) {
                $published[] = $idp;
            }
            \Kaleta\Core\ChangeLog::write($this->app, 'collections', 'bulk ' . ['zobrazit' => 'shown', 'skryt' => 'hidden', 'jazyk' => 'language ' . ($language ?: 'default'), 'kos' => 'moved to trash'][$action], mb_substr($k['seo_link'] . ': ' . $p['nazev'], 0, 80));
            $done++;
        }
        $shown = CategoryTree::showForItems($this->db, $published, $this->app); // 3.12: the first published items show their hidden categories
        if ($done > 0) {
            \Kaleta\Core\PageCache::clear();
        }
        $message = match ($action) {
            'zobrazit' => t('Items published: %d.', $done), 'skryt' => t('Items hidden: %d.', $done),
            'jazyk' => t('Items moved to the language version: %d.', $done), default => t('Items moved to the trash: %d.', $done),
        };
        $skippedText = $mayPublish ? t('Skipped: %d (the address is taken in that language).', $skipped) : t('Skipped: %d (on the site – only an editor changes it – or the address is taken in that language).', $skipped);

        return $this->back(trim($message . ($skipped > 0 ? ' ' . $skippedText : '') . ' ' . CategoryTree::shownMessage($shown)), 'items', ['id' => $idk], $done > 0 ? 'ok' : 'chyba');
    }

    /* ---------- CSV/JSON import of items (3.7, Builder\ItemImport) ---------- */

    /** The upload form, and the imports of this collection that are not finished. */
    protected function actionImport(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));

        return $k === null ? $this->error('The collection does not exist.', 404)
            : $this->view('import', t('Import items: %s', $k['nazev']), ['k' => $k, 'unfinished' => ItemImport::unfinished((int) $k['idk']), 'finished' => ItemImport::finished((int) $k['idk'])]);
    }

    /** The file is read and kept in storage/import; the preview follows. */
    protected function actionImportUpload(): Response
    {
        $k = $this->request->isPost() ? KolekceObsahu::byId($this->db, $this->request->postInt('idk')) : null;
        if ($k === null) {
            return $this->back();
        }
        $file = $this->request->file('soubor');
        $tmp = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $text = $this->request->post('text');
        $name = 'pasted.csv';
        if ($tmp !== '' && ($file['error'] ?? null) === UPLOAD_ERR_OK && is_uploaded_file($tmp)) {
            if (filesize($tmp) > ItemImport::MAX_BYTES) {
                return $this->back(t('The file is larger than %d MB.', ItemImport::MAX_BYTES >> 20), 'import', ['id' => $k['idk']], 'chyba');
            }
            $text = (string) file_get_contents($tmp);
            $name = (string) ($file['name'] ?? 'items.csv');
        }
        if (strlen($text) > ItemImport::MAX_BYTES) {
            return $this->back(t('The file is larger than %d MB.', ItemImport::MAX_BYTES >> 20), 'import', ['id' => $k['idk']], 'chyba');
        }
        $parsed = ItemImport::parse(Redirects::toUtf8($text), $name); // a CSV from Excel in Czech Windows is Windows-1250
        if (is_string($parsed)) {
            return $this->back(t($parsed), 'import', ['id' => $k['idk']], 'chyba');
        }
        $state = ItemImport::create($k, $name, $parsed[0], $parsed[1], $this->app->auth()->id());

        return $this->back('', 'import_preview', ['id' => $k['idk'], 'import' => $state['id']]);
    }

    /** The mapping of the columns and what saving would do with every row. Nothing is saved yet. */
    protected function actionImportPreview(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        $state = $k === null ? null : ItemImport::load($this->request->get('import'), (int) $k['idk']);
        if ($k === null || $state === null) {
            return $this->back('The import does not exist any more.', $k !== null ? 'import' : '', $k !== null ? ['id' => $k['idk']] : [], 'chyba');
        }
        if ($state['faze'] !== 'nahled') {
            return $this->back('', 'import_progress', ['id' => $k['idk'], 'import' => $state['id']]);
        }
        @set_time_limit(120); // thousands of rows of a moved shop
        $plan = ItemImport::plan($this->app, $k, $state);

        return $this->view('import_preview', t('Import items: %s', $k['nazev']), ['k' => $k, 'state' => $state, 'header' => ItemImport::rows((string) $state['id'])['header'],
            'sample' => array_slice(ItemImport::rows((string) $state['id'])['rows'], 0, 3), 'plan' => $plan,
            'counts' => array_count_values(array_column($plan, 'status')) + ['added' => 0, 'changed' => 0, 'unchanged' => 0, 'refused' => 0],
            'languages' => Language::additional($this->app->settings())]);
    }

    /** The mapping and the options from the preview form: back to the preview (Update preview), or the saving starts (Save). */
    protected function actionImportMap(): Response
    {
        $k = $this->request->isPost() ? KolekceObsahu::byId($this->db, $this->request->postInt('idk')) : null;
        $state = $k === null ? null : ItemImport::load($this->request->post('import'), (int) $k['idk']);
        if ($k === null || $state === null || $state['faze'] !== 'nahled') {
            return $this->back('The import does not exist any more.', type: 'chyba');
        }
        $state['mapovani'] = ItemImport::cleanMapping(ItemImport::rows((string) $state['id'])['header'], is_array($_POST['mapovani'] ?? null) ? $_POST['mapovani'] : [], $k['pole']);
        $state['jazyk'] = Language::column($this->app->settings(), $this->request->post('jazyk'));
        $state['zobrazit'] = $this->request->postBool('zobrazit');
        if ($this->request->post('ulozit') === '') {
            ItemImport::save($state);

            return $this->back('', 'import_preview', ['id' => $k['idk'], 'import' => $state['id']]);
        }
        @set_time_limit(120);
        ItemImport::start($this->app, $k, $state);
        ItemImport::save($state);

        return $this->back('', 'import_progress', ['id' => $k['idk'], 'import' => $state['id']]);
    }

    /** GET shows where the import is; POST does one batch (rows, then images). The page submits itself until done. */
    protected function actionImportProgress(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        $state = $k === null ? null : ItemImport::load($this->request->post('import') ?: $this->request->get('import'), (int) $k['idk']);
        if ($k === null || $state === null) {
            return $this->back('The import does not exist any more.', type: 'chyba');
        }
        if ($this->request->isPost() && in_array($state['faze'], ['ulozeni', 'obrazky'], true)) {
            $lock = fopen(\Kaleta\Core\WpFile::folder() . '/polozky-import.zamek', 'c');
            if ($lock !== false && flock($lock, LOCK_EX | LOCK_NB)) {
                try {
                    @set_time_limit(60);
                    $state = ItemImport::load((string) $state['id'], (int) $k['idk']) ?? $state;
                    ItemImport::step($this->app, $k, $state);
                } finally {
                    ItemImport::save($state);
                    flock($lock, LOCK_UN);
                }
            }
        }

        return $this->view('import_progress', t('Import items: %s', $k['nazev']), ['k' => $k, 'state' => $state]);
    }

    /** Removes the record of an import (and its rows); the saved items stay. */
    protected function actionImportDelete(): Response
    {
        $idk = $this->request->postInt('idk');
        if ($this->request->isPost() && ItemImport::load($this->request->post('import'), $idk) !== null) {
            ItemImport::delete($this->request->post('import'));
        }

        return $this->back('', 'import', ['id' => $idk]);
    }

    /* ---------- categories (3.7, Builder\CollectionCategories) ---------- */

    /** The categories of a collection as a tree, with their language versions. */
    protected function actionCategories(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        if ($k === null) {
            return $this->error('The collection does not exist.', 404);
        }
        $languages = Language::additional($this->app->settings());
        $translated = [];
        foreach ($this->db->all('SELECT t.category_id, t.language FROM {collection_category_texts} t WHERE t.idk = ?', [$k['idk']]) as $t) {
            $translated[(int) $t['category_id']][] = (string) $t['language'];
        }
        // the tree in the default language; a category that has texts only in another language is listed under that name
        $tree = CategoryTree::tree($this->db, (int) $k['idk'], '');
        $listed = array_column($tree, 'id');
        foreach ($languages as $language) {
            foreach (CategoryTree::tree($this->db, (int) $k['idk'], $language) as $row) {
                if (!in_array($row['id'], $listed, true)) {
                    $tree[] = $row;
                    $listed[] = $row['id'];
                }
            }
        }
        $counts = $this->db->pairs('SELECT category_id, COUNT(*) FROM {collection_item_categories} ic JOIN {kolekce_polozky} p ON p.idp = ic.idp WHERE p.idk = ? AND p.smazano IS NULL GROUP BY category_id', [$k['idk']]);

        return $this->view('categories', t('Categories: %s', $k['nazev']), ['k' => $k, 'tree' => $tree, 'translated' => $translated, 'languages' => $languages, 'counts' => $counts]);
    }

    /** A category's form: the shared settings and the texts of one language (?language=; the default language without it). */
    protected function actionCategory(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        if ($k === null) {
            return $this->error('The collection does not exist.', 404);
        }
        $id = $this->request->getInt('category');
        $category = $id > 0 ? CategoryTree::byId($this->db, $id) : null;
        if ($id > 0 && ($category === null || $category['idk'] !== (int) $k['idk'])) {
            return $this->error('The category does not exist in this collection.', 404);
        }
        $language = in_array($this->request->get('language'), Language::additional($this->app->settings()), true) ? $this->request->get('language') : '';
        $category ??= ['id' => 0, 'idk' => (int) $k['idk'], 'parent_id' => $this->request->getInt('parent') ?: null, 'image' => '', 'sort_order' => 100, 'visible' => true, 'texts' => []];
        $parents = array_values(array_filter(CategoryTree::tree($this->db, (int) $k['idk'], ''), fn (array $c): bool => $c['parent_id'] === null && $c['id'] !== $category['id']));
        $texts = $category['texts'][$language] ?? ['name' => '', 'slug' => '', 'description' => '', 'seo_title' => '', 'seo_description' => ''];
        $heading = $texts['name'] !== '' ? $texts['name'] : ($category['texts']['']['name'] ?? t('New category'));

        return $this->view('category', $heading . ($language !== '' ? ' (' . strtoupper($language) . ')' : ''), ['k' => $k, 'category' => $category, 'language' => $language, 'texts' => $texts, 'parents' => $parents,
            'hasChildren' => $category['id'] > 0 && $this->db->value('SELECT 1 FROM {collection_categories} WHERE parent_id = ? LIMIT 1', [$category['id']]) !== null]);
    }

    protected function actionSaveCategory(): Response
    {
        $r = $this->request;
        $k = $r->isPost() ? KolekceObsahu::byId($this->db, $r->postInt('idk')) : null;
        if ($k === null) {
            return $this->back();
        }
        $id = $r->postInt('id');
        $language = in_array($r->post('jazyk'), Language::additional($this->app->settings()), true) ? $r->post('jazyk') : '';
        // 3.35 (N107): a category page is public – without the permission to publish a category is prepared hidden and only
        // hidden ones are changed
        $mayPublish = $this->app->auth()->canPublish();
        if (!$mayPublish && $id > 0 && (CategoryTree::byId($this->db, $id)['visible'] ?? true)) {
            return $this->back(self::LIVE_CATEGORY_REFUSAL, 'categories', ['id' => $k['idk']], 'chyba');
        }
        try {
            $id = CategoryTree::save($this->db, (int) $k['idk'], $id > 0 ? $id : null, $language, [
                'name' => $r->post('name'), 'slug' => $r->post('slug'), 'description' => $r->post('description'), 'seo_title' => $r->post('seo_title'),
                'seo_description' => $r->post('seo_description'), 'image' => $r->post('image'), 'sort_order' => $r->postInt('sort_order'),
                'parent_id' => $r->postInt('parent_id'), 'visible' => $mayPublish && $r->postBool('visible'),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->back($e->getMessage(), 'category', ['id' => $k['idk']] + ($id > 0 ? ['category' => $id] : []) + ($language !== '' ? ['language' => $language] : []), 'chyba');
        }
        CategoryTree::markReview($this->app->settings(), $id, !$this->app->auth()->canPublish()); // a person who may publish has reviewed it (N312-3)
        \Kaleta\Core\ChangeLog::write($this->app, 'collections', 'category saved', mb_substr($k['seo_link'] . ': ' . $r->post('name'), 0, 80));
        \Kaleta\Core\PageCache::clear();

        return $this->back('The category was saved.', 'categories', ['id' => $k['idk']]);
    }

    protected function actionDeleteCategory(): Response
    {
        $r = $this->request;
        $k = $r->isPost() ? KolekceObsahu::byId($this->db, $r->postInt('idk')) : null;
        if ($k === null) {
            return $this->back();
        }
        $language = $r->post('jazyk');
        if (!$this->app->auth()->canPublish() && (CategoryTree::byId($this->db, $r->postInt('id'))['visible'] ?? true)) {
            return $this->back(self::LIVE_CATEGORY_REFUSAL, 'categories', ['id' => $k['idk']], 'chyba'); // 3.35 (N107)
        }
        try {
            if ($language !== '' && in_array($language, Language::additional($this->app->settings()), true)) {
                CategoryTree::deleteLanguage($this->db, (int) $k['idk'], $r->postInt('id'), $language); // only that language version
            } else {
                CategoryTree::delete($this->db, (int) $k['idk'], $r->postInt('id'));
            }
        } catch (\InvalidArgumentException $e) {
            return $this->back($e->getMessage(), 'categories', ['id' => $k['idk']], 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'collections', 'category deleted', $k['seo_link'] . ': #' . $r->postInt('id'));
        \Kaleta\Core\PageCache::clear();

        return $this->back('The category was deleted; its items stay in the collection.', 'categories', ['id' => $k['idk']]);
    }

    /** E-mail signature of a person (2.10, Builder\EmailSignature): the preview, a copy button, the plain text and where to paste it. */
    protected function actionSignature(): Response
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        $p = $k === null ? null : $this->db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$this->request->getInt('item'), $k['idk']]);
        if ($k === null || $p === null) {
            return $this->error('The item does not exist.', 404);
        }
        $p['data'] = json_decode((string) $p['data'], true) ?: [];

        return $this->view('signature', t('E-mail signature: %s', $p['nazev']), ['k' => $k, 'p' => $p, 'signature' => \Kaleta\Builder\EmailSignature::forItem($this->app, $k, $p)]);
    }

    /** Copy of an item (hidden, with a free slug) – a quick start for a similar reference, team member, product. */
    protected function actionDuplicateItem(): Response
    {
        $idk = $this->request->postInt('idk');
        $p = $this->request->isPost() ? $this->db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$this->request->postInt('idp'), $idk]) : null;
        if ($p === null) {
            return $this->back('', 'items', ['id' => $idk]);
        }
        $seo = CategoryTree::freeItemSlug($this->db, $idk, (string) $p['jazyk'], $p['seo_link'] . '-kopie');
        $copy = ['idk' => $idk, 'nazev' => mb_substr(t('%s (copy)', $p['nazev']), 0, 200), 'seo_link' => $seo, 'data' => $p['data'],
            'seo_titulek' => $p['seo_titulek'], 'popis' => $p['popis'], 'obrazek' => $p['obrazek'], 'noindex' => $p['noindex'],
            'poradi' => $p['poradi'], 'zobrazit' => 0, 'jazyk' => $p['jazyk'], 'datum' => date('Y-m-d H:i:s'),
            // 3.24: as with pages – the copy of an item somebody is responsible for is the copier's, otherwise nobody's
            'owner_id' => $p['owner_id'] !== null && $this->app->auth()->id() > 0 ? $this->app->auth()->id() : null];
        $id = $this->db->insert('kolekce_polozky', $copy);
        CategoryTree::assign($this->db, $id, $idk, CategoryTree::ofItem($this->db, (int) $p['idp'])); // the copy is in the same categories (3.7)
        Notices::recordSave($this->app, (array) KolekceObsahu::byId($this->db, $idk), null, $copy, $id);

        return $this->back('The copy of the item is hidden – edit it and publish it.', 'item', ['id' => $idk, 'item' => $id]);
    }

    /** An earlier version of the item back (1.9); the current one goes to the history first. */
    protected function actionRestoreItemVersion(): Response
    {
        $idk = $this->request->postInt('idk');
        $idp = $this->request->postInt('idp');
        $item = $this->request->isPost() ? $this->db->one('SELECT * FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$idp, $idk]) : null;
        $version = $item === null ? null : KolekceObsahu::loadVersion($this->db, $idp, $this->request->postInt('idr'));
        if ($version === null) {
            return $this->back('The version does not exist.', 'items', ['id' => $idk], 'chyba');
        }
        if (($refusal = $this->requirePublish($item)) !== null) {
            return $refusal; // 3.35 (N107): an item on the site changes only with the permission to publish
        }
        // the address of a restored version may be taken by another item or a category in the meantime (3.7, N37-8): the item keeps its current one
        $kept = '';
        if (isset($version['seo_link']) && !CategoryTree::itemSlugFree($this->db, $idk, (string) $item['jazyk'], (string) $version['seo_link'], $idp, (string) $item['seo_link'])) {
            $kept = ' ' . t('Its address %s is taken by another item or a category now, so the item keeps %s.', (string) $version['seo_link'], (string) $item['seo_link']);
            unset($version['seo_link']);
        }
        KolekceObsahu::saveVersion($this->app, $item, $version);
        \Kaleta\Builder\CollectionAddresses::saveItem($this->db, (array) KolekceObsahu::byId($this->db, $idk), $item, $version + ['zmeneno' => date('Y-m-d H:i:s')]);
        \Kaleta\Core\SearchIndex::item($this->db, $idp); // 3.53 (A4)
        Notices::recordSave($this->app, (array) KolekceObsahu::byId($this->db, $idk), $item, $version, $idp);
        \Kaleta\Core\PageCache::clear();

        return $this->back(t('The earlier version of the item is back; the one before it is in the history.') . $kept, 'item', ['id' => $idk, 'item' => $idp]);
    }

    /** To the trash: the item disappears from the site at once and can be restored for 30 days. */
    protected function actionDeleteItem(): Response
    {
        $idk = $this->request->postInt('idk');
        if ($this->request->isPost()) {
            if ($this->isNoticeBoard($idk)) {
                return $this->back(t(Notices::REFUSAL_DELETE), 'items', ['id' => $idk], 'chyba'); // the permanent archive (2.11)
            }
            // 3.35 (N107): without the permission to publish only a hidden item goes to the trash
            $item = $this->db->one('SELECT zobrazit, zverejnit_od FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$this->request->postInt('idp'), $idk]);
            if (($refusal = $this->requirePublish($item ?? ['zobrazit' => 1])) !== null) {
                return $refusal;
            }
            self::trashItem($this->db, $this->request->postInt('idp'), $idk);
        }

        return $this->back('The item is in the trash – it is no longer on the site; you can restore it for 30 days.', 'items', ['id' => $idk]);
    }

    /** Whether a collection is an official notice board (2.11, Core\Notices) – its notices are never deleted. */
    private function isNoticeBoard(int $idk): bool
    {
        return Notices::isNotices((array) KolekceObsahu::byId($this->db, $idk));
    }

    /** The whole audit trail of a notice board as CSV (administrators, 2.11, Core\Notices). */
    protected function actionNoticeLog(): Response
    {
        if (($refusal = $this->admin()) !== null) {
            return $refusal;
        }
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        if ($k === null || !Notices::isNotices($k)) {
            return $this->error('The collection is not an official notice board.', 404);
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'collections', 'notice log CSV', $k['seo_link']);

        return Response::csv(Notices::csv($this->db, $k), $k['seo_link'] . '-log-' . date('Y-m-d') . '.csv');
    }

    /** Back from the trash – hidden, so it does not appear on the site before it is checked. */
    protected function actionRestoreItem(): Response
    {
        $idk = $this->request->postInt('idk');
        if ($this->request->isPost() && self::restoreItem($this->db, $idp = $this->request->postInt('idp'), $idk)
            && ($slug = CategoryTree::freeRestoredItemSlug($this->db, $idp)) !== null) {
            return $this->back(t('The item was restored as hidden with the address %s, because a category of the collection has its old address.', $slug), 'items', ['id' => $idk]);
        }

        return $this->back('The item was restored as hidden.', 'items', ['id' => $idk]);
    }

    protected function actionDeleteItemPermanently(): Response
    {
        $idk = $this->request->postInt('idk');
        if ($this->request->isPost()) {
            if ($this->isNoticeBoard($idk)) {
                return $this->back(t(Notices::REFUSAL_DELETE), 'items', ['id' => $idk, 'status' => 'kos'], 'chyba');
            }
            if (!$this->app->auth()->canPublish()) {
                return $this->back(self::LIVE_ITEM_REFUSAL, 'items', ['id' => $idk, 'status' => 'kos'], 'chyba'); // 3.35 (N107): never undone – as for pages
            }
            if ($this->db->run('DELETE FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NOT NULL', [$this->request->postInt('idp'), $idk])->rowCount() > 0) {
                \Kaleta\Core\Comments::forget($this->db, [\Kaleta\Core\Comments::item($this->request->postInt('idp'))]); // 3.26: its thread goes with it
                \Kaleta\Core\Prices::forgetItems($this->db, [$this->request->postInt('idp')]); // 3.38: and its internal prices
            }
        }

        return $this->back('The item was deleted permanently.', 'items', ['id' => $idk, 'status' => 'kos']);
    }

    /** 3.35 (N107): what a person without the permission to publish hears when an item on the site would change. */
    public const string LIVE_ITEM_REFUSAL = 'Only an editor or administrator publishes, changes and deletes collection items on the site. You can prepare a new hidden item and change hidden ones.';

    /** 3.35 (N107): the same for a category of a collection (its page is public). */
    public const string LIVE_CATEGORY_REFUSAL = 'Only an editor or administrator changes and deletes categories on the site. You can prepare a new hidden category and change hidden ones.';

    /** 3.35 (N107): is the item a draft – hidden and not scheduled to be published? Pure. @param array<string, mixed> $item */
    public static function isDraft(array $item): bool
    {
        return (int) ($item['zobrazit'] ?? 1) === 0 && ($item['zverejnit_od'] ?? null) === null;
    }

    /**
     * 3.35 (N107), as Pages: an author-level role (also a custom one without the permission to publish) prepares items, but
     * never publishes them, changes one on the site or deletes it. The refusal, or null when allowed.
     *
     * @param array<string, mixed> $item the stored item (zobrazit, zverejnit_od)
     */
    private function requirePublish(array $item): ?Response
    {
        return $this->app->auth()->canPublish() || self::isDraft($item) ? null : $this->back(self::LIVE_ITEM_REFUSAL, 'items', ['id' => $this->request->postInt('idk')], 'chyba');
    }

    /** Moves an item to the trash (admin and MCP); returns whether it was there to move. */
    public static function trashItem(\Kaleta\Core\Db $db, int $idp, int $idk): bool
    {
        $moved = $db->run('UPDATE {kolekce_polozky} SET smazano = ?, zobrazit = 0 WHERE idp = ? AND idk = ? AND smazano IS NULL', [\Kaleta\Core\Clock::now(), $idp, $idk])->rowCount() > 0;
        \Kaleta\Core\PageCache::clear();

        return $moved;
    }

    public static function restoreItem(\Kaleta\Core\Db $db, int $idp, int $idk): bool
    {
        return $db->run('UPDATE {kolekce_polozky} SET smazano = NULL, zverejnit_od = NULL WHERE idp = ? AND idk = ? AND smazano IS NOT NULL', [$idp, $idk])->rowCount() > 0; // 4.1.5: hidden, so without its old schedule (as PageTrash::restore)
    }

    /** Items longer than 30 days in the trash are deleted permanently (with pages and news, by the daily trash job of Core\Scheduler), their team threads with them (3.26). */
    public static function emptyTrash(\Kaleta\Core\Db $db): void
    {
        $before = \Kaleta\Core\Clock::at('-' . \Kaleta\Core\Retention::TRASH_DAYS . ' days');
        $ids = array_map(fn (array $r): int => (int) $r['idp'], $db->all('SELECT idp FROM {kolekce_polozky} WHERE smazano < ?', [$before]));
        if ($ids !== []) {
            $db->run('DELETE FROM {kolekce_polozky} WHERE smazano < ?', [$before]);
            \Kaleta\Core\Comments::forget($db, array_map(\Kaleta\Core\Comments::item(...), $ids));
            \Kaleta\Core\Prices::forgetItems($db, $ids); // 3.38: their internal prices leave with them
        }
    }

    /** 3.26: the item whose thread a comment form posts to – one of this collection that is not in the trash. */
    protected function commentTarget(): ?array
    {
        $item = $this->db->one('SELECT idp, idk, nazev FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$this->request->postInt('idp'), $this->request->postInt('idk')]);

        return $item === null ? null : ['target' => \Kaleta\Core\Comments::item((int) $item['idp']), 'back' => ['item', ['id' => (int) $item['idk'], 'item' => (int) $item['idp']]], 'title' => (string) $item['nazev']];
    }

    /** 3.27: the item a task form is about – one of this collection that is not in the trash – with its review date. */
    protected function taskTarget(): ?array
    {
        $item = $this->db->one('SELECT idp, idk, nazev, review_by FROM {kolekce_polozky} WHERE idp = ? AND idk = ? AND smazano IS NULL', [$this->request->postInt('idp'), $this->request->postInt('idk')]);

        return $item === null ? null : ['target' => \Kaleta\Core\Comments::item((int) $item['idp']), 'back' => ['item', ['id' => (int) $item['idk'], 'item' => (int) $item['idp']]],
            'title' => (string) $item['nazev'], 'review' => $item['review_by'] !== null ? (string) $item['review_by'] : null];
    }

    /* ---------- item template in the builder (administrator) ---------- */

    protected function actionBuilder(): Response
    {
        if (($refusal = $this->admin()) !== null) {
            return $refusal;
        }
        $k = $this->template();
        if ($k !== null && $k['stavba'] === null && $k['stavba_koncept'] === null) {
            KolekceObsahu::writeTemplate($this->db, $k, ['stavba_koncept' => KolekceObsahu::initialTemplateDraft($this->db, $k), 'zmeneno' => date('Y-m-d H:i:s')]);
        }

        return $this->openBuilder();
    }

    protected function loadBuildTarget(): ?array
    {
        if (!$this->app->auth()->isAdmin()) {
            return null;
        }
        $k = $this->template();
        if ($k === null) {
            return null;
        }
        $language = $k['sablona_jazyk'];
        $categories = ($k['sablona_druh'] ?? '') === 'kategorie';

        return [
            'radek' => $k, 'stavba' => $k['stavba'], 'koncept' => $k['stavba_koncept'], 'jazyk' => Language::ofContent($this->app->settings(), $language),
            'titulek' => t($categories ? 'Category page: %s' : 'Detail: %s', $k['nazev']) . ($language !== '' ? ' (' . strtoupper($language) . ')' : ''), 'revize' => ['cast' => KolekceObsahu::templateKey($k)],
            'parametry' => ['id' => (int) $k['idk']] + ($language !== '' ? ['language' => $language] : []) + ($categories ? ['template' => 'kategorie'] : []),
        ];
    }

    /**
     * Collection with the template of the language from the URL (?language=de; without it, or with a language the site does
     * not have, the default language) – the item template, or with ?template=kategorie the category template (3.7).
     */
    private function template(): ?array
    {
        $k = KolekceObsahu::byId($this->db, $this->request->getInt('id'));
        $language = $this->request->get('language');
        $language = in_array($language, Language::additional($this->app->settings()), true) ? $language : '';
        if ($k === null) {
            return null;
        }

        return $this->request->get('template') === 'kategorie' ? CategoryTree::template($this->db, $k, $language) : KolekceObsahu::inLanguage($this->db, $k, $language);
    }

    protected function saveDraft(array $target, ?string $draft): void
    {
        KolekceObsahu::writeTemplate($this->db, $target['radek'], ['stavba_koncept' => $draft]);
    }

    protected function publishTarget(array $target): void
    {
        Publisher::collection($this->app, $target['radek']);
    }

    protected function describeTarget(array $target): array
    {
        $k = $target['radek'];
        $language = $k['sablona_jazyk'];
        if (($k['sablona_druh'] ?? '') === 'kategorie') {
            // 3.7: the category template – previewed on the first category of the language, without one on sample values
            $first = array_values(array_filter(CategoryTree::tree($this->db, (int) $k['idk'], $language), fn (array $c): bool => $c['parent_id'] === null))[0] ?? null;
            $url = $this->app->url(($language !== '' ? $language . '/' : '') . $k['seo_link'] . '/' . ($first !== null ? $first['slug'] : '_kategorie'));

            return [
                'adresa' => $url, 'nahled' => $url . '?build=koncept&editor=1', 'zobrazena' => true, 'casti' => false,
                'zpet' => ['adresa' => $this->url('categories', ['id' => (int) $k['idk']]), 'text' => t('Categories: %s', $k['nazev'])], 'nastaveni' => $this->url('categories', ['id' => (int) $k['idk']]), 'textNastaveni' => t('Categories'),
                'kolekce' => ['seo_link' => $k['seo_link'], 'nazev' => t('Category page: %s', $k['nazev']), 'detail' => true, 'pole' => CategoryTree::builderFields()],
                'podpis' => KolekceObsahu::templateKey($k),
            ];
        }
        // preview on the first item in the template's language (an additional language has URLs /<language>/…)
        $seo = $this->db->value('SELECT seo_link FROM {kolekce_polozky} WHERE idk = ? AND jazyk = ? AND zobrazit = 1 AND smazano IS NULL ORDER BY poradi, ' . $this->db->sortText('nazev') . ' LIMIT 1', [$k['idk'], $language]);
        $url = $this->app->url(($language !== '' ? $language . '/' : '') . $k['seo_link'] . '/' . ($seo ?? '_ukazka'));

        return [
            'adresa' => $url, 'nahled' => $url . '?build=koncept&editor=1', 'zobrazena' => (bool) $k['detail'], 'casti' => false,
            'zpet' => ['adresa' => $this->url('items', ['id' => (int) $k['idk']]), 'text' => $k['nazev']], 'nastaveni' => $this->url('edit', ['id' => (int) $k['idk']]), 'textNastaveni' => t('Collection fields and settings'),
            'kolekce' => ['seo_link' => $k['seo_link'], 'nazev' => $k['nazev'], 'pole' => $k['pole'], 'detail' => (bool) $k['detail']],
            'podpis' => KolekceObsahu::templateKey($k),
        ];
    }

    private function admin(): ?Response
    {
        return $this->app->auth()->isAdmin() ? null : $this->error('Only the site administrator can change the collection definition and detail template.', 403);
    }
}
