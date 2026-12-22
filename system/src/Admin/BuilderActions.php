<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\ChangeLog;
use Kaleta\Core\Language;
use Kaleta\Core\Preview;
use Kaleta\Core\Response;
use Kaleta\Builder\DesignSystem;
use Kaleta\Builder\Library;
use Kaleta\Builder\Collections;
use Kaleta\Builder\NewsWrapper;
use Kaleta\Builder\Publisher;
use Kaleta\Builder\Build;
use Kaleta\Builder\ElementClipboard;
use Kaleta\Builder\Style;

/**
 * Builder actions shared by pages (Modules\Pages) and site parts (Modules\SiteParts): editor, autosaving the draft,
 * publishing, discarding changes, versions, sections from the library and shared classes. The module supplies what the
 * build "target" is and how to save it.
 *
 * Target: ['radek' => database row, 'stavba' => ?string, 'koncept' => ?string, 'jazyk' => content code, 'titulek' => string,
 *         'revize' => ['ids' => …] | ['cast' => …], 'parametry' => parameters of action URLs (id, or type and language)]
 */
trait BuilderActions
{
    /** @return array<string, mixed>|null the target from the request parameters */
    abstract protected function loadBuildTarget(): ?array;

    /** Saves the work-in-progress draft (null = discard). */
    abstract protected function saveDraft(array $target, ?string $draft): void;

    abstract protected function publishTarget(array $target): void;

    /**
     * Details for the editor: titulek, adresa (public), nahled (canvas), zobrazena, casti (offer site part elements),
     * zpet [adresa, text], nastaveni (URL of the target's settings, or null), podpis (target of the signed preview,
     * e.g. "stranka:12" – Core\Preview).
     *
     * @return array<string, mixed>
     */
    abstract protected function describeTarget(array $target): array;

    /** "Draft by Jana, 21:05" after a save (3.24, N-U6): only pages say who made their draft (Modules\Pages); null elsewhere. */
    protected function draftAuthor(array $target, ?string $draft): ?string
    {
        return null;
    }

    /** Full-screen build editor: canvas with the real site page, tree, properties. */
    protected function actionBuilder(): Response
    {
        $target = $this->loadBuildTarget();
        if ($target === null) {
            return $this->error('Page does not exist.', 404);
        }
        $app = $this->app;
        $e = $this->describeTarget($target);
        $collection = array_map(fn (array $k): array => ['id' => (int) $k['idk'], 'seo_link' => $k['seo_link'], 'nazev' => $k['nazev'], 'pole' => $k['pole'], 'detail' => (bool) $k['detail']], Collections::all($this->db));
        $extensions = \Kaleta\Core\Extensions::enabled($app->settings());
        $schema = Build::schema($app->auth()->isAdmin(), $target['jazyk'], $e['casti'], $extensions);
        $components = \Kaleta\Admin\Modules\Components::listForEditor($this->db);
        $header = str_starts_with((string) ($target['revize']['cast'] ?? ''), 'hlavicka:');
        foreach ($schema['prvky'] as &$element) {
            if ($element['typ'] === \Kaleta\Builder\Elements\Section::TYPE && !$header) {
                // 3.6 (UXA-12): the header options only where they work – in the header site part (Section::scrollMode);
                // a stored value stays in the build, only the editor does not offer it
                $element['vlastnosti'] = array_diff_key($element['vlastnosti'], array_flip(\Kaleta\Builder\Elements\Section::HEADER_ONLY));
            }
            if ($element['typ'] === \Kaleta\Builder\Elements\PageContent::TYPE && !self::isNewsWrapper($target)) {
                unset($element['vlastnosti'][NewsWrapper::WITHOUT_HEADER]); // 4.0.7: nothing to leave out of the news list and the 404 page
            }
            if ($element['typ'] === 'komponenta') {
                $element['vlastnosti']['komponenta'] = ['typ' => 'vyber', 'popisek' => 'Component', 'vychozi' => '',
                    'moznosti' => ['' => '—'] + array_column(array_map(fn (array $k): array => ['id' => (string) $k['id'], 'nazev' => $k['nazev']], $components), 'nazev', 'id')];
            }
            if ($element['typ'] === 'kolekce') {
                // a new Collection list starts with the first collection; the editor offers the site's collections as a choice
                // (3.23, U10: „volby“ – a stored slug of a deleted collection stays shown, marked as not found)
                $element['vlastnosti']['kolekce']['vychozi'] = $collection[0]['seo_link'] ?? '';
            }
        }
        unset($element);
        $schema = self::translateSchema($schema);
        foreach ($schema['prvky'] as &$element) {
            if ($element['typ'] === \Kaleta\Builder\Elements\Form::TYPE && isset($element['vlastnosti']['max_priloha'])) {
                // 3.7: the editor says what this server accepts – a larger limit than that never applies (Form::attachmentLimit)
                $server = \Kaleta\Core\Files::limit();
                $element['vlastnosti']['max_priloha']['popisek'] = $server > 0 && $server < \Kaleta\Builder\Elements\Form::HARD_MAX_ATTACHMENT_MB * 1048576
                    ? t('Attachment size limit per file in MB (1–25). This server accepts files up to %s, so a higher limit applies only up to that.', \Kaleta\Core\Files::limitText())
                    : t('Attachment size limit per file in MB (1–25). This server accepts files up to %s.', $server > 0 ? \Kaleta\Core\Files::limitText() : '25 MB');
            }
        }
        unset($element);
        Library::createClasses($this->db, ['karta']); // card pattern in the Collection list
        $data = [
            'stranka' => ['titulek' => $target['titulek'], 'adresa' => $e['adresa'], 'zobrazena' => $e['zobrazena'], 'publikovana' => $target['stavba'] !== null, 'smiPublikovat' => $app->auth()->canPublish(),
                'poPublikovani' => (bool) ($e['poPublikovani'] ?? false), // a new page waits hidden for its first publish (3.5)
                'koncept' => $e['koncept'] ?? null, // 3.24 (N-U6): "Draft by Jana, 21:05" – pages only, null = no draft or nobody known
                'nadpisy' => (bool) ($e['nadpisy'] ?? false)], // check before publishing: the page should have one h1 and not skip levels
            'vzhled' => ['koncept' => $this->showsDraftLook(), 'adresa' => $app->url('admin.php?module=appearance'), 'smiPublikovat' => $app->auth()->isAdmin()], // 4.1.7
            'stavba' => Build::fromJson($target['koncept'] ?? $target['stavba']),
            // sample content from a starter site or a template (3.11, UX310-1) – the pre-publish check lists it
            'vzory' => \Kaleta\Builder\SampleContent::findings(Build::fromJson($target['koncept'] ?? $target['stavba']) ?? ['deti' => []]),
            // 4.0.1: forms whose notification reaches nobody or not everyone named – the pre-publish check lists them first
            'prijemci' => $this->serverFindings($target, Build::fromJson($target['koncept'] ?? $target['stavba']) ?? ['deti' => []]),
            'zmeny' => $target['koncept'] !== null && $target['koncept'] !== $target['stavba'],
            'verze' => self::computeBuildVersion($target['koncept'] ?? $target['stavba']),
            'schema' => $schema,
            'kolekce' => $collection,
            // 3.23 (U10): the data the choices of dynamic elements offer – only what this person may see in the administration
            'volby' => self::builderChoices($this->db, array_keys($this->kernel->modules()), Language::column($this->app->settings(), (string) $target['jazyk'])),
            'komponenty' => $components,
            'ai' => (new \Kaleta\Core\Assistant($app->settings()))->isReady(),
            'kolekceDetailu' => $e['kolekce'] ?? null,
            'poleKategorie' => \Kaleta\Builder\CollectionCategories::builderFields(true), // 3.56 review: what a row of a list of categories holds (a filled condition can test)
            'knihovna' => Library::listAll($extensions),
            'kategorieKnihovny' => array_map(fn (string $k): string => t($k), Library::CATEGORIES),
            // language versions of the site for the display condition ('' = the default language, as the "jazyk" column has it)
            'jazyky' => [['kod' => '', 'nazev' => t('%s (default language)', Language::AVAILABLE[Language::defaults($app->settings())][0])],
                ...array_map(fn (string $c): array => ['kod' => $c, 'nazev' => Language::AVAILABLE[$c][0]], Language::additional($app->settings()))],
            'tridy' => $this->loadBuilderClasses(),
            'mojeSekce' => self::listMySections($this->db),
            'barvy' => DesignSystem::load($app->settings())['barvy'],
            // options for the link field: site pages (with the language prefix) and news; the editor adds anchors on the page
            'odkazy' => [...array_map(fn (array $s): array => ['/' . ($s['jazyk'] !== '' ? $s['jazyk'] . '/' : '') . ((int) $s['ids'] === $app->settings()->int('home_page') ? '' : $s['seo_link']), $s['titulek'] . ($s['zobrazit'] ? '' : ' (' . t('hidden') . ')')],
                $this->db->all('SELECT ids, titulek, seo_link, jazyk, zobrazit FROM {stranky} WHERE smazano IS NULL ORDER BY jazyk, poradi, ' . $this->db->sortText('titulek') . ' LIMIT 300')), ['/' . \Kaleta\Core\Routes::publicPath('novinky', \Kaleta\Core\Language::defaults($app->settings()), $this->db), t('News')]],
            'nahled' => $e['nahled'],
            'smer' => Language::dir(Language::ofContent($app->settings(), (string) $target['jazyk'])), // rtl: the content fields follow the text (the canvas has its own <html dir>)
            'komentare' => $this->commentsForEditor((string) ($e['podpis'] ?? '')), // comments from shared previews (2.15); null = this target has none (components have no signed preview)
            'tym' => $this->teamForEditor((string) ($e['podpis'] ?? '')), // 3.26: the team's thread on a page (the Team tab next to the comments above); null elsewhere
            'textNastaveni' => $e['textNastaveni'] ?? null, // label of the link to the target's settings (otherwise "Nastavení stránky" – Page settings)
            'zpet' => $e['zpet'],
            'uzivatel' => (int) $this->app->auth()->id(), // 4.1.7 review: a token of another account signed in later is never taken
            'adresy' => array_map(fn (string $action): string => $this->url($action, $target['parametry']), [
                'uloz' => 'build_save', 'publikuj' => 'build_publish', 'zahod' => 'build_discard', 'sekce' => 'build_section', 'trida' => 'build_class',
                'revize' => 'build_versions', 'obnov' => 'build_restore', 'aiSekce' => 'build_ai_section', 'aiText' => 'build_ai_text', 'ulozSekci' => 'build_save_section',
                'sdilet' => 'build_share', 'balicek' => 'build_package', 'vlozeni' => 'build_paste', 'komentarVyrizen' => 'build_comment_resolve',
                'volby' => 'build_choices', 'porovnej' => 'build_compare',
            ]) + ['smazSekci' => $app->auth()->isAdmin() ? $this->url('build_delete_section', $target['parametry']) : null] + ['admin' => $app->url('admin.php'), 'nastaveni' => $e['nastaveni'], 'texty' => $e['texty'] ?? null, // 4.0.7: pages only
                // "Save as component" (3.22, C9): whoever may open Components and publish
                'komponenta' => isset($this->kernel->modules()['components']) && $app->auth()->canPublish() ? $app->url('admin.php?module=components&action=from_element') : null,
                'nahledSekce' => $app->url('_sekce/'),
                'navod' => \Kaleta\Admin\Guide::forScreen(static::IDENT, 'builder', '', \Kaleta\Core\Language::code())]
                // 3.20 (U11, U13): where the data of an element lives – only the screens this person may open
                + self::dataLinks(array_keys($this->kernel->modules()), fn (string $query): string => $app->url('admin.php?' . $query)),
        ];

        // 4.3: the command palette in the builder (Ctrl/⌘+K, the page title) – for whoever may open Pages
        $modules = $this->kernel->modules();
        $palette = !isset($modules['pages']) ? null : ['app' => $app, 'modules' => $modules, 'builder' => true,
            'collections' => isset($modules['collections']) ? \Kaleta\Admin\Modules\Collections::menuCollections($app) : [],
            'page' => array_key_exists('texty', $e) ? [ // pages only
                'n' => $target['titulek'], 'u' => $e['nastaveni'], 'b' => $this->url('builder', $target['parametry'])] : null];

        return Response::html($app->view->render('admin/pages/builder', ['app' => $app, 'data' => $data, 'title' => $target['titulek'], 'palette' => $palette]));
    }

    /** 4.1.7: the canvas shows the unpublished look (Core\Look) – the bar says so; with every answer that can change it. */
    private function showsDraftLook(): bool
    {
        return $this->app->auth()->hasAppearanceArea() && \Kaleta\Core\Look::hasDraft($this->app->settings());
    }

    /**
     * Admin screens the element panels link to (3.20, U11 and U13): Enquiries and the spam protection for a form, the
     * collection behind a list, Business details, the menu behind a navigation, services and people behind a booking,
     * the component behind an instance. Only for the modules the signed-in person may open – an editor without Enquiries
     * sees no link. The collection and component links end with "id=" and the editor appends the number.
     *
     * @param list<string> $modules identifiers of the modules the person may open (Admin\Kernel::modules)
     * @param callable(string): string $url admin.php URL from a query string
     * @return array<string, string>
     */
    public static function dataLinks(array $modules, callable $url): array
    {
        $links = [
            'poptavky' => ['enquiries', 'module=enquiries'],
            'antispam' => ['settings', 'module=settings&tab=cookies'],
            'kolekce' => ['collections', 'module=collections&action=items&id='],
            'novaKolekce' => ['collections', 'module=collections&action=new'],
            'firma' => ['business', 'module=business'],
            'menu' => ['menu', 'module=menu'],
            'sluzby' => ['bookings', 'module=bookings&action=services'],
            'upravKomponentu' => ['components', 'module=components&action=edit&id='],
        ];
        $out = [];
        foreach ($links as $key => [$module, $query]) {
            if (in_array($module, $modules, true)) {
                $out[$key] = $url($query);
            }
        }

        return $out;
    }

    /**
     * The choices of dynamic elements again (3.23, U10; JSON): the builder asks when its window comes back into focus, so a
     * collection, category, service or person added in another tab is offered without reloading the editor.
     */
    protected function actionBuildChoices(): Response
    {
        $target = $this->loadBuildTarget();
        if ($target === null) {
            return Response::json(['ok' => false, 'chyba' => t('Page does not exist.')], 404);
        }

        return Response::json(['ok' => true, 'kolekce' => array_map(fn (array $k): array => ['id' => (int) $k['idk'], 'seo_link' => $k['seo_link'], 'nazev' => $k['nazev'], 'pole' => $k['pole'], 'detail' => (bool) $k['detail']], Collections::all($this->db)),
            'volby' => self::builderChoices($this->db, array_keys($this->kernel->modules()), Language::column($this->app->settings(), (string) $target['jazyk']))]);
    }

    /**
     * What the builder's choices of dynamic elements offer (3.23, U10; Builder\Element „volby“) beyond the collections and their
     * fields the builder already has: the categories of each collection (by its slug), the news categories, the services
     * and people of Bookings, and the collection a Store locator shows without a choice. Only what the person could see in
     * the administration: hidden categories of collections only with the Collections section (without it the categories on
     * the site, as list_collection_categories does), news categories with News or Categories, services and people with
     * Bookings – null = not offered, the editor keeps a free field. Names and ids only, never an e-mail.
     *
     * @param list<string> $modules identifiers of the modules the person may open (Admin\Kernel::modules)
     * @param string $language the language column of the target – '' for the default language, not its code (N323-2)
     * @return array{kategorie: array<string, list<array{adresa: string, nazev: string}>>, kategorieNovinek: ?list<array{adresa: string, nazev: string}>, sluzby: ?list<array{id: int, nazev: string}>, osoby: ?list<array{id: int, nazev: string}>, pobocky: ?string, pozice: list<string>}
     */
    public static function builderChoices(\Kaleta\Core\Db $db, array $modules, string $language): array
    {
        $all = in_array('collections', $modules, true);
        $categories = [];
        foreach (Collections::all($db) as $k) {
            // in the page's language; a category without texts there by its default-language address (CollectionList::category falls back to it)
            $tree = \Kaleta\Builder\CollectionCategories::tree($db, (int) $k['idk'], $language, !$all);
            if ($language !== '') {
                $known = array_column($tree, 'id');
                $tree = [...$tree, ...array_filter(\Kaleta\Builder\CollectionCategories::tree($db, (int) $k['idk'], '', !$all), fn (array $c): bool => !in_array($c['id'], $known, true))];
            }
            $categories[(string) $k['seo_link']] = array_map(fn (array $c): array => ['adresa' => $c['slug'],
                'nazev' => ($c['parent_name'] !== '' ? $c['parent_name'] . ' › ' : '') . $c['name'] . ($c['visible'] ? '' : ' (' . t('hidden') . ')')], $tree);
        }
        $news = null;
        if (in_array('news', $modules, true) || in_array('categories', $modules, true)) {
            $news = [];
            foreach ($db->all('SELECT seo_link, nazev, jazyk FROM {kategorie} ORDER BY jazyk = ? DESC, hodnost DESC, ' . $db->sortText('nazev'), [$language]) as $c) {
                // News::render looks the address up in the site's language first, so one address is one choice
                $news[(string) $c['seo_link']] ??= ['adresa' => (string) $c['seo_link'], 'nazev' => $c['nazev'] . ($c['jazyk'] !== $language ? ' (' . ($c['jazyk'] !== '' ? $c['jazyk'] : t('default language')) . ')' : '')];
            }
            $news = array_values($news);
        }
        $bookings = in_array('bookings', $modules, true);
        $inactive = fn (array $r): string => $r['nazev'] . ($r['active'] ? '' : ' (' . t('inactive') . ')');

        return [
            'kategorie' => $categories,
            'kategorieNovinek' => $news,
            'sluzby' => $bookings ? array_map(fn (array $s): array => ['id' => $s['id'], 'nazev' => $inactive(['nazev' => $s['name'], 'active' => $s['active']])], \Kaleta\Core\Booking::services($db, false)) : null,
            'osoby' => $bookings ? array_map(fn (array $m): array => ['id' => $m['id'], 'nazev' => $inactive(['nazev' => $m['name'], 'active' => $m['active']])], \Kaleta\Core\Booking::staff($db, false)) : null,
            'pobocky' => \Kaleta\Builder\Elements\StoreLocator::defaultCollection($db)['seo_link'] ?? null,
            // 3.34 B: the titles of the open jobs (public on the site anyway) for a form's Position choice; [] = none
            'pozice' => \Kaleta\Core\Applications::openPositions($db, $language),
        ];
    }

    /**
     * What only the server checks before publishing: the recipients of forms (4.0.1), a Booking element fixed to somebody
     * or something switched off (4.1.2), the title of a news item in its wrapper (4.0.7), anchors inside a component and
     * labels over empty fields (4.1.3).
     *
     * @return list<array{id: ?string, zprava: string}>
     */
    private function serverFindings(array $target, array $build): array
    {
        return [...\Kaleta\Builder\Check::formRecipients($build, $this->app->settings()->get('site_email')), ...\Kaleta\Builder\Check::bookings($this->app, $build),
            ...(self::isNewsWrapper($target) ? \Kaleta\Builder\Check::newsWrapper($build) : []),
            ...(str_starts_with((string) ($target['revize']['cast'] ?? ''), 'komponenta:') ? \Kaleta\Builder\Check::componentAnchors($build) : []),
            ...\Kaleta\Builder\Check::emptyLabels($this->db, $build, isset($target['radek']['idk'], $target['radek']['pole']) && ($target['radek']['sablona_druh'] ?? '') !== 'kategorie' ? $target['radek'] : null)]; // 4.1.3
    }

    private static function isNewsWrapper(array $target): bool
    {
        return str_starts_with((string) ($target['revize']['cast'] ?? ''), 'novinka:');
    }

    /** Autosaving the draft from the editor (JSON). Returns the sanitized build and the errors the editor shows. */
    protected function actionBuildSave(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        if ($target === null) {
            return Response::json(['ok' => false, 'chyba' => t('Page does not exist.')], 404);
        }
        $input = json_decode((string) ($_POST['stavba'] ?? ''), true);
        if (!is_array($input)) {
            return Response::json(['ok' => false, 'chyba' => t('The build is not valid JSON.')], 400);
        }
        if (($conflict = $this->checkVersionConflict($target)) !== null) {
            return $conflict;
        }
        [$build, $errors, $dropped] = Build::sanitize($input, $this->app->auth()->isAdmin(), Build::fromJson($target['koncept'] ?? $target['stavba']), Publisher::everyFormIsApplication($this->app, $target['radek']));
        $json = Build::toJson($build);
        $this->saveDraft($target, $json);
        \Kaleta\Builder\DraftHistory::record($this->app, $target['revize'], $json); // 3.25 (U17): draft history

        return Response::json(['ok' => true, 'stavba' => $build, 'chyby' => self::builderNotes($errors), 'zkraceno' => self::cutNotes($dropped), 'zmeny' => $json !== $target['stavba'], 'verze' => self::computeBuildVersion($json),
            'vzory' => \Kaleta\Builder\SampleContent::findings($build), 'prijemci' => $this->serverFindings($target, $build), 'koncept' => $this->draftAuthor($target, $json)]);
    }

    /**
     * What the save cut to the limit of its field (Builder\Dropped), under the same keys as the errors: the editor takes over
     * the shortened value, so it says why (4.1.6).
     *
     * @param list<array<string, string>> $dropped
     * @return array<string, string>
     */
    private static function cutNotes(array $dropped): array
    {
        $notes = [];
        foreach ($dropped as $d) {
            if ($d['why'] === 'cut') {
                $notes[$d['path'] . '.' . $d['field']] = t('Longer than this field allows – the end was left out.');
            }
        }

        return $notes;
    }

    /** Publishing: the draft becomes the build; the previous published version goes to the history. */
    protected function actionBuildPublish(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        if ($target === null || ($target['koncept'] ?? $target['stavba']) === null) {
            return Response::json(['ok' => false, 'chyba' => t('There is nothing to publish.')], 400);
        }
        if (!$this->app->auth()->canPublish()) {
            return Response::json(['ok' => false, 'chyba' => t('Only an editor or administrator can publish. Your changes stay saved as a draft.')], 403);
        }
        // only what the editor saved last is published – not an older draft, nor someone else's work-in-progress changes
        if (($conflict = $this->checkVersionConflict($target)) !== null) {
            return $conflict;
        }
        if (($refusal = $this->publishBuild($target)) !== null) {
            return Response::json(['ok' => false, 'chyba' => $refusal], 403);
        }
        $published = $this->loadBuildTarget();

        // whether the target is on the site now: a page that waited for its first publish is shown by it (3.5)
        return Response::json(['ok' => true, 'zobrazena' => $published !== null && (bool) $this->describeTarget($published)['zobrazena'], 'vzhledKoncept' => $this->showsDraftLook()]);
    }

    /** Publishes the draft and writes the change log; returns why it was refused (Publisher::guard), null = published. */
    protected function publishBuild(array $target): ?string
    {
        try {
            $this->publishTarget($target);
        } catch (\DomainException $e) {
            return match ($e->getMessage()) {
                Publisher::APPLICATION_FORM_REFUSED => t('Only a user who may open Applications can remove or replace a job application form. Nothing was published; your changes stay saved as a draft.'),
                Publisher::APPLICATION_RECIPIENTS_REFUSED => t('Only a user who may open Applications can change the recipients of a job application form. Nothing was published; your changes stay saved as a draft.'),
                Publisher::APPLICATION_FORM_SHADOWED => t('Only a user who may open Applications can hide a job application form or add another form with a file field beside it. Nothing was published; your changes stay saved as a draft.'),
                default => throw $e,
            };
        }
        ChangeLog::write($this->app, static::IDENT, 'build published', mb_substr($target['titulek'], 0, 80));

        return null;
    }

    /**
     * Draft preview link for a colleague or a client: anyone can open it without signing in, it is valid only for this
     * target and the given number of days (1–7). It shows the draft at the moment of opening, not the state when the link
     * was created; search engines do not index it.
     */
    protected function actionBuildShare(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        if ($target === null) {
            return Response::json(['ok' => false, 'chyba' => t('Page does not exist.')], 404);
        }
        $e = $this->describeTarget($target);
        $days = max(1, min(7, $this->request->postInt('dni', 7)));
        // "Allow comments" (2.15, Core\DraftComments): the flag is signed into the key; comments exist for page drafts
        $comments = $this->request->post('komentare') === '1' && \Kaleta\Core\DraftComments::parseTarget((string) ($e['podpis'] ?? '')) !== null;
        $key = Preview::key($this->db, $this->app->settings(), $e['podpis'], $days * 24 * 60, $comments);
        $url = str_replace('&editor=1', '', $e['nahled']);
        ChangeLog::write($this->app, static::IDENT, 'preview shared', mb_substr($target['titulek'], 0, 80) . ' (' . $days . ' d' . ($comments ? ', comments' : '') . ')');

        return Response::json(['ok' => true, 'odkaz' => $this->request->origin() . $url . '&preview_key=' . $key, 'plati_do' => time() + $days * 86400, 'komentare' => $comments]);
    }

    /**
     * One click resolves a comment from a shared preview (2.15, Core\DraftComments); the editor's panel gets the fresh list.
     * The comment must belong to this target – a comment id alone does not reach another page.
     */
    protected function actionBuildCommentResolve(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        if ($target === null) {
            return Response::json(['ok' => false, 'chyba' => t('Page does not exist.')], 404);
        }
        $signature = (string) ($this->describeTarget($target)['podpis'] ?? '');
        $comment = \Kaleta\Core\DraftComments::find($this->db, $this->request->postInt('id'));
        if ($comment === null || $comment['target'] !== $signature) {
            return Response::json(['ok' => false, 'chyba' => t('The comment does not exist.')], 404);
        }
        if (\Kaleta\Core\DraftComments::resolve($this->app, $comment['id'])) {
            ChangeLog::write($this->app, static::IDENT, 'comment resolved', mb_substr($target['titulek'], 0, 80) . ' (#' . $comment['id'] . ')');
        }

        return Response::json(['ok' => true, 'komentare' => $this->commentsForEditor($signature)]);
    }

    /**
     * The Team tab of the builder's comments (3.26): the signed-in colleagues' thread on the page (Core\Comments, target
     * page:<id>), who may be mentioned (not oneself) and where Modules\Pages takes a comment (format=json). Pages only –
     * site parts, collection templates, pop-ups and components have no thread; null there.
     *
     * @return array{komentare: list<array<string, mixed>>, lide: list<array{id: int, user: string, name: string}>, adresa: string, ids: int}|null
     */
    private function teamForEditor(string $signature): ?array
    {
        $page = \Kaleta\Core\DraftComments::parseTarget($signature); // a page draft only ("stranka:<id>")
        if ($page === null) {
            return null;
        }
        $target = \Kaleta\Core\Comments::page($page['id']);
        $me = $this->app->auth()->id();

        return ['komentare' => \Kaleta\Core\Comments::forBuilder($this->app, $target), 'ids' => $page['id'], 'adresa' => $this->app->url('admin.php?module=pages&action=comment'),
            'lide' => array_values(array_filter(\Kaleta\Core\Comments::mentionable($this->db, $target), fn (array $p): bool => $p['id'] !== $me))];
    }

    /**
     * Comments of a page draft for the builder's panel (unresolved first), or null for targets that have no comments (site
     * parts, collection templates, pop-ups, components).
     *
     * @return list<array<string, mixed>>|null
     */
    private function commentsForEditor(string $signature): ?array
    {
        if (\Kaleta\Core\DraftComments::parseTarget($signature) === null) {
            return null;
        }

        return array_map(fn (array $c): array => ['id' => $c['id'], 'prvek' => $c['element'], 'citace' => $c['quote'], 'jmeno' => $c['name'], 'text' => $c['text'],
            'kdy' => format_date($c['created_at'], true), 'vyrizeno' => $c['resolved_at'] !== null], \Kaleta\Core\DraftComments::list($this->db, $signature, false, 200));
    }

    /**
     * The selected elements packed for the system clipboard (JSON): with the shared classes and the components they use, so
     * that the builder of another Kaleta site can paste them (Builder\ElementClipboard). Changes nothing.
     */
    protected function actionBuildPackage(): Response
    {
        $elements = json_decode((string) ($_POST['prvky'] ?? ''), true);
        if (!$this->request->isPost() || !is_array($elements) || !array_is_list($elements) || $elements === []) {
            return Response::json(['ok' => false, 'chyba' => t('Nothing to copy.')], 400);
        }

        $envelope = ElementClipboard::pack($this->db, array_slice($elements, 0, ElementClipboard::MAX_ELEMENTS), $this->request->origin());
        // only an administrator's copy is signed (N3182-8): an editor's signature would let an administrator paste the editor's
        // Custom HTML as their own
        if ($this->app->auth()->isAdmin()) {
            $envelope['sig'] = ElementClipboard::signature($envelope, (new \Kaleta\Core\Antispam($this->db, $this->app->settings()))->key());
        }

        return Response::json(['ok' => true, 'schranka' => $envelope]);
    }

    /**
     * Elements pasted from the clipboard of another Kaleta site (JSON): the envelope is checked, missing classes and
     * components are created like on a page import (an administrator only, existing classes stay), the elements go through
     * the validator and come back with new ids – the editor inserts them at the selected position and saves the draft as
     * usual. Media of the other site are relinked or left out; the editor shows how many. The builder sends every envelope
     * here, also one that claims this site (N3182-2): an administrator's code elements (Custom HTML) stay only in an envelope
     * this site signed when it was copied – code from the clipboard of any other page is left out, as for an editor.
     */
    protected function actionBuildPaste(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        if ($target === null) {
            return Response::json(['ok' => false, 'chyba' => t('Page does not exist.')], 404);
        }
        $raw = (string) ($_POST['schranka'] ?? '');
        $decoded = strlen($raw) <= ElementClipboard::MAX_LENGTH ? json_decode($raw, true) : null;
        $package = ElementClipboard::parse($decoded);
        if ($package === null) {
            return Response::json(['ok' => false, 'chyba' => t('The clipboard does not contain Kaleta elements.')], 400);
        }
        $admin = $this->app->auth()->isAdmin();
        $code = !$admin || ElementClipboard::isSigned($decoded, (new \Kaleta\Core\Antispam($this->db, $this->app->settings()))->key()); // an editor's code elements are dropped by Build::sanitize
        [$elements, $created, $images, $droppedCode] = ElementClipboard::import($this->app->settings(), $package, $this->request->origin(), $admin, $code);
        [$build, $errors] = Build::sanitize(['deti' => $elements], $admin);
        $messages = array_values(self::builderNotes($errors));
        if ($droppedCode > 0) {
            array_unshift($messages, t('Code elements (Custom HTML) left out: %d – code is pasted only from a copy made on this site.', $droppedCode));
        }
        if ($build['deti'] === []) {
            return Response::json(['ok' => false, 'chyba' => t('None of the elements could be inserted.') . ($messages !== [] ? ' ' . implode(' ', array_slice($messages, 0, 3)) : '')], 400);
        }
        if ($created['tridy'] > 0 || $created['komponenty'] > 0) {
            $messages[] = t('New classes: %d, new components: %d (those the site already had were kept).', $created['tridy'], $created['komponenty']);
        } elseif (!$admin && ($package['tridy'] !== [] || $package['komponenty'] !== [])) {
            $messages[] = t('Its classes and components were not imported – only an administrator can add them.');
        }
        if ($images > 0) {
            $messages[] = str_starts_with($package['site'], 'https://')
                ? t('%d images still load from %s – replace them with files from this site’s Media.', $images, $package['site'])
                : t('%d images were left out – the media of the other site are not available here.', $images);
        }

        return Response::json(['ok' => true, 'prvky' => $build['deti'], 'hlaseni' => $messages, 'tridy' => $this->loadBuilderClasses(),
            'komponenty' => \Kaleta\Admin\Modules\Components::listForEditor($this->db)]);
    }

    /** Discards the work-in-progress changes: the editor returns to the published build. */
    protected function actionBuildDiscard(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        if ($target === null || $target['stavba'] === null) {
            return Response::json(['ok' => false, 'chyba' => t('There is no published version yet – nothing to revert to.')], 400);
        }
        $this->saveDraft($target, null);

        return Response::json(['ok' => true, 'stavba' => Build::fromJson($target['stavba']), 'verze' => self::computeBuildVersion($target['stavba'])]);
    }

    /** A section from the library as new elements (JSON) in the target's language; missing classes it uses are created. */
    protected function actionBuildSection(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        $section = $target !== null ? Library::section($this->request->get('key'), $target['jazyk'], $this->db) : null;
        if ($section === null) {
            return Response::json(['ok' => false, 'chyba' => t('The section is not in the Sections library.')], 404);
        }
        Library::createClasses($this->db, $section['tridy']);

        return Response::json(['ok' => true, 'prvek' => $section['prvek'], 'tridy' => $this->loadBuilderClasses()]);
    }

    /** @return list<array{id:int, nazev:string, prvek:array<string, mixed>}> the site's custom sections (panel "Přidat → Moje sekce", Add → My sections) */
    public static function listMySections(\Kaleta\Core\Db $db): array
    {
        return array_values(array_filter(array_map(fn (array $r): ?array => is_array($p = json_decode((string) $r['prvek'], true)) ? ['id' => (int) $r['idx'], 'nazev' => $r['nazev'], 'prvek' => $p] : null,
            $db->all('SELECT idx, nazev, prvek FROM {sekce} ORDER BY ' . $db->sortText('nazev') . ' LIMIT 200'))));
    }

    /** Saves the selected element to the custom section library (it goes through the validator like every build). */
    protected function actionBuildSaveSection(): Response
    {
        $name = mb_substr(trim($this->request->post('name')), 0, 100);
        $element = json_decode((string) ($_POST['prvek'] ?? ''), true);
        if (!$this->request->isPost() || $name === '' || !is_array($element)) {
            return Response::json(['ok' => false, 'chyba' => t('The section needs a name.')], 400);
        }
        [$build] = Build::sanitize(['deti' => [$element]], $this->app->auth()->isAdmin());
        if (($build['deti'][0] ?? null) === null) {
            return Response::json(['ok' => false, 'chyba' => t('The element could not be saved.')], 400);
        }
        $this->db->insert('sekce', ['nazev' => $name, 'prvek' => (string) json_encode($build['deti'][0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'zmeneno' => date('Y-m-d H:i:s')]);
        ChangeLog::write($this->app, static::IDENT, 'section saved to library', $name);

        return Response::json(['ok' => true, 'sekce' => self::listMySections($this->db)]);
    }

    protected function actionBuildDeleteSection(): Response
    {
        if (!$this->request->isPost() || !$this->app->auth()->isAdmin()) {
            return Response::json(['ok' => false, 'chyba' => t('Only an administrator can remove sections.')], 403);
        }
        $this->db->delete('sekce', ['idx' => $this->request->postInt('idx')]);

        return Response::json(['ok' => true, 'sekce' => self::listMySections($this->db)]);
    }

    /** Saving or deleting a shared class (JSON). */
    protected function actionBuildClass(): Response
    {
        if (!$this->request->isPost()) {
            return Response::json(['ok' => false], 405);
        }
        $name = $this->request->post('name');
        if (!preg_match(Build::CLASS_PATTERN, $name)) {
            return Response::json(['ok' => false, 'chyba' => t('Class name: lowercase letters without accents, digits and hyphens (e.g. card, card--highlighted).')], 400);
        }
        if ($this->request->post('pouziti') === '1') {
            return Response::json(['ok' => true, 'pouziti' => $this->findClassUsages($name)]);
        }
        if (!$this->app->auth()->isAdmin()) {
            // a shared class changes the look of all pages (through the draft look) – so only the administrator edits,
            // renames and deletes it
            return Response::json(['ok' => false, 'chyba' => t('Only an administrator edits a shared class – a change applies to the whole website. Set the look of a single element in its style.')], 403);
        }
        if (($new = $this->request->post('novy_nazev')) !== '') {
            // renaming: the class row and all builds that use it (pages, site parts, collection and category templates, pop-ups, components, my sections)
            if (!preg_match(Build::CLASS_PATTERN, $new) || $this->db->value('SELECT 1 FROM {tridy} WHERE nazev = ?', [$new]) !== null) {
                return Response::json(['ok' => false, 'chyba' => t('The new name must be unused and written in lowercase without accents (e.g. card-large).')], 400);
            }
            \Kaleta\Core\Look::renameClass($this->app->settings(), $name, $new); // first: a full draft refuses before anything is renamed
            $this->db->update('tridy', ['nazev' => $new, 'zmeneno' => date('Y-m-d H:i:s')], ['nazev' => $name]);
            foreach (self::BUILD_SOURCES as $table => [$keys, $columns]) {
                foreach ($this->db->all('SELECT ' . implode(', ', [...$keys, ...$columns]) . ' FROM {' . $table . '} WHERE ' . implode(' OR ', array_map(fn (string $s): string => $s . ' LIKE ?', $columns)), array_fill(0, count($columns), '%' . addcslashes($name, '%_\\') . '%')) as $r) {
                    // not only "name": a Collection list's group class field holds up to three names in one text (4.0.13)
                    $change = [];
                    foreach ($columns as $s) {
                        if ($r[$s] !== null && str_contains($r[$s], $name) && ($renamed = self::renameClass((string) $r[$s], $name, $new)) !== self::renameClass((string) $r[$s], $name, $name)) {
                            $change[$s] = $renamed;
                        }
                    }
                    if ($change !== []) {
                        $this->db->update($table, $change, array_intersect_key($r, array_flip($keys)));
                    }
                }
            }
            \Kaleta\Core\PageCache::clear();

            return Response::json(['ok' => true, 'tridy' => $this->loadBuilderClasses(), 'nazev' => $new]);
        }
        // 4.1.6: the editor sends which form of the class it started from; somebody else's later change is not overwritten unasked
        $classes = $this->loadBuilderClasses();
        if (($seen = $this->request->post('verze')) !== '' && $seen !== ($classes[$name]['verze'] ?? null)) {
            return Response::json(['ok' => false, 'konflikt' => true, 'verze' => $classes[$name]['verze'] ?? '', 'tridy' => $classes,
                'chyba' => t('Somebody else has changed this class since you opened the builder.')], 409);
        }
        // the class goes to the draft look (Core\Look): the builder shows it, visitors see it once the look is published
        if ($this->request->post('smazat') === '1') {
            \Kaleta\Core\Look::setClass($this->app->settings(), $name, null);
        } else {
            $errors = [];
            $discarded = [];
            $style = Style::sanitize(json_decode((string) ($_POST['styl'] ?? ''), true), $name, $errors, true);
            $css = Style::customCss($this->request->post('css'), $discarded);
            \Kaleta\Core\Look::setClass($this->app->settings(), $name, ['styl' => $style, 'css' => $css]);
            if ($errors !== [] || $discarded !== []) {
                return Response::json(['ok' => true, 'koncept' => true, 'vzhledKoncept' => $this->showsDraftLook(), 'tridy' => $this->loadBuilderClasses(), 'chyby' => self::builderNotes($errors) + array_map(fn (string $d): string => t('Declaration not allowed: %s', $d), $discarded)]);
            }
        }

        return Response::json(['ok' => true, 'koncept' => true, 'vzhledKoncept' => $this->showsDraftLook(), 'tridy' => $this->loadBuilderClasses()]);
    }

    /** Tables with builds: table => [all columns of the primary key (4.1.6: a site part is type + language + variant), columns with the build JSON]. */
    private const array BUILD_SOURCES = [
        'stranky' => [['ids'], ['stavba', 'stavba_koncept']], 'casti' => [['typ', 'jazyk', 'varianta'], ['stavba', 'stavba_koncept']], 'popupy' => [['idpp'], ['stavba', 'stavba_koncept']],
        'kolekce' => [['idk'], ['stavba', 'stavba_koncept']], 'kolekce_sablony' => [['idk', 'jazyk'], ['stavba', 'stavba_koncept']],
        'collection_category_templates' => [['idk', 'jazyk'], ['stavba', 'stavba_koncept']],
        'komponenty' => [['idm'], ['stavba', 'stavba_koncept']], 'sekce' => [['idx'], ['prvek']],
    ];

    /** Renames the class in the "tridy" array of all build elements (JSON) and in the classes a Collection list names in its content – other occurrences of the text stay. */
    private static function renameClass(string $json, string $old, string $new): string
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return $json;
        }
        $walk = function (array $x) use (&$walk, $old, $new): array {
            if (isset($x['tridy']) && is_array($x['tridy'])) {
                $x['tridy'] = array_map(fn (mixed $t): mixed => $t === $old ? $new : $t, $x['tridy']);
            }
            $x = \Kaleta\Builder\Elements\CollectionList::renameContentClass($x, $old, $new); // 4.0.13: group classes, value = class
            foreach ($x as $k => $v) {
                if (is_array($v)) {
                    $x[$k] = $walk($v);
                }
            }

            return $x;
        };

        return (string) json_encode($walk($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return list<string> where the class is used (names of pages, site parts, collections, pop-ups, components) */
    private function findClassUsages(string $name): array
    {
        // the text as a coarse filter, then the builds' own class lists – a Collection list names classes in its content too (4.0.13)
        $pattern = '%' . addcslashes($name, '%_\\') . '%';
        $uses = fn (array $r): bool => in_array($name, Build::usedClasses((string) $r['stavba']), true)
            || in_array($name, Build::usedClasses((string) $r['stavba_koncept']), true);
        $whereParts = [];
        foreach ($this->db->all('SELECT titulek, stavba, stavba_koncept FROM {stranky} WHERE smazano IS NULL AND (stavba LIKE ? OR stavba_koncept LIKE ?)', [$pattern, $pattern]) as $r) {
            if ($uses($r)) {
                $whereParts[] = t('page') . ' ' . $r['titulek'];
            }
        }
        foreach ($this->db->all('SELECT typ, jazyk, nazev, stavba, stavba_koncept FROM {casti} WHERE stavba LIKE ? OR stavba_koncept LIKE ?', [$pattern, $pattern]) as $r) {
            if ($uses($r)) {
                $whereParts[] = t('site part') . ' ' . ($r['nazev'] !== '' ? $r['nazev'] : $r['typ']) . ($r['jazyk'] !== '' ? ' (' . $r['jazyk'] . ')' : '');
            }
        }
        foreach ([['kolekce', 'nazev', 'kolekce'], ['popupy', 'nazev', 'Pop-up'], ['komponenty', 'nazev', 'komponenta']] as [$table, $column, $kind]) {
            foreach ($this->db->all('SELECT ' . $column . ' AS n, stavba, stavba_koncept FROM {' . $table . '} WHERE stavba LIKE ? OR stavba_koncept LIKE ?', [$pattern, $pattern]) as $r) {
                if ($uses($r)) {
                    $whereParts[] = t($kind) . ' ' . $r['n'];
                }
            }
        }

        foreach (['kolekce_sablony', 'collection_category_templates'] as $table) { // the templates of other languages and of categories (4.1.6)
            foreach ($this->db->all('SELECT k.nazev AS n, s.jazyk, s.stavba, s.stavba_koncept FROM {' . $table . '} s JOIN {kolekce} k ON k.idk = s.idk WHERE s.stavba LIKE ? OR s.stavba_koncept LIKE ?', [$pattern, $pattern]) as $r) {
                if ($uses($r)) {
                    $whereParts[] = t('kolekce') . ' ' . $r['n'] . ($r['jazyk'] !== '' ? ' (' . $r['jazyk'] . ')' : '');
                }
            }
        }

        return array_values(array_unique($whereParts));
    }

    /** Published versions and the draft history (3.25, U17; JSON for the Versions dialog). */
    protected function actionBuildVersions(): Response
    {
        $target = $this->loadBuildTarget();

        // date in the admin format (format_date()), not the browser's – in English it otherwise came out as the American 9/25/2026, 9:43:45 AM
        return Response::json(['revize' => $target === null ? [] : array_map(fn (array $r): array => $r + ['kdy' => format_date($r['datum'], true)], Publisher::listAll($this->db, $target['revize'])),
            'koncepty' => $target === null ? [] : array_map(fn (array $r): array => $r + ['kdy' => \Kaleta\Builder\DraftHistory::when($r['datum'])], \Kaleta\Builder\DraftHistory::listAll($this->db, $target['revize']))]);
    }

    /**
     * 3.25 (C21): a published version or a draft history entry compared with the current draft (the published build when there
     * is no draft) – per top-level section, text only (Core\Diff), read-only (GET ?version=<idr>).
     */
    protected function actionBuildCompare(): Response
    {
        $target = $this->loadBuildTarget();
        $build = $target !== null ? self::loadVersion($this->db, $target['revize'], $this->request->getInt('version')) : null;
        if ($build === null) {
            return Response::json(['ok' => false, 'chyba' => t('The version does not exist.')], 404);
        }

        return Response::json(['ok' => true] + \Kaleta\Builder\DraftHistory::compare($build, $target['koncept'] ?? $target['stavba']));
    }

    /** A published version, otherwise a draft history entry of the target (ids are unique across both). @param array{ids?: int|string, cast?: string} $target */
    private static function loadVersion(\Kaleta\Core\Db $db, array $target, int $idr): ?string
    {
        return Publisher::load($db, $target, $idr) ?? \Kaleta\Builder\DraftHistory::load($db, $target, $idr);
    }

    /**
     * An older version (or a draft history entry, 3.25) is loaded into the draft; it is published only with the Publish button.
     * The draft it replaces stays in the draft history, so the restore can be taken back after a reload too.
     */
    protected function actionBuildRestore(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        $build = $target !== null ? self::loadVersion($this->db, $target['revize'], $this->request->postInt('idr')) : null;
        if ($build === null) {
            return Response::json(['ok' => false, 'chyba' => t('The version does not exist.')], 404);
        }
        // 3.50 review: like every draft write, without Applications the restored version keeps the recipients (and Purpose)
        // of the draft's application forms – Publisher::guard refuses a publish that would change them anyway
        if (Build::$purposeAllowed === false && ($restored = Build::fromJson($build)) !== null) {
            $build = Build::toJson(Build::sanitize($restored, $this->app->auth()->isAdmin(), Build::fromJson($target['koncept'] ?? $target['stavba']), Publisher::everyFormIsApplication($this->app, $target['radek']))[0]);
        }
        $this->saveDraft($target, $build);
        \Kaleta\Builder\DraftHistory::record($this->app, $target['revize'], $build, $target['koncept'] ?? $target['stavba'], true);

        return Response::json(['ok' => true, 'stavba' => Build::fromJson($build), 'verze' => self::computeBuildVersion($build)]);
    }

    /**
     * Notes of the builder (Build, Style, HtmlConverter) are Czech source texts that Mcp\Translator::NOTICES turns into English
     * for Claude; an administration in another language gets the same English instead of Czech (3.5).
     *
     * @param array<array-key, string> $notes
     * @return array<array-key, string>
     */
    private static function builderNotes(array $notes): array
    {
        return Language::code() === 'cs' ? $notes : array_map(\Kaleta\Mcp\Translator::message(...), $notes);
    }

    /** Hash of the content the editor last saw on the server (the draft, otherwise the published build). */
    private static function computeBuildVersion(?string $json): string
    {
        return substr(md5((string) $json), 0, 16);
    }

    /**
     * Protection against overwriting someone else's changes: the editor sends the hash of the version it is based on. When
     * the draft has changed in the meantime (another editor, Claude via MCP, a second tab), it is rejected and the editor
     * offers to load the newer one, or to overwrite.
     */
    private function checkVersionConflict(array $target): ?Response
    {
        $version = $this->request->post('verze');
        $current = self::computeBuildVersion($target['koncept'] ?? $target['stavba']);
        if ($version === '' || $this->request->post('prepsat') === '1' || hash_equals($current, $version)) {
            return null;
        }

        return Response::json(['ok' => false, 'konflikt' => true, 'verze' => $current, 'stavba' => Build::fromJson($target['koncept'] ?? $target['stavba']),
            'chyba' => t('Someone else has edited this page in the meantime (or you opened it in another window).')], 409);
    }

    /**
     * Schema labels (names of elements, fields, style properties and their options) into the admin language. The default
     * content of elements is not translated – it is in the page language (Build::schema).
     */
    private static function translateSchema(array $schema): array
    {
        $field = function (array $properties) use (&$field): array {
            foreach ($properties as $key => $d) {
                $properties[$key]['popisek'] = t((string) ($d['popisek'] ?? ''));
                if (isset($d['moznosti'])) {
                    $properties[$key]['moznosti'] = array_map(fn (string $m): string => t($m), $d['moznosti']);
                }
                foreach (['kratce', 'prazdna'] as $label) { // 3.23 (U10): the labels of a choice from the site's data
                    if (isset($d[$label])) {
                        $properties[$key][$label] = t((string) $d[$label]);
                    }
                }
                if (isset($d['pevne'])) {
                    $properties[$key]['pevne'] = array_map(fn (string $m): string => t($m), $d['pevne']);
                }
                if (isset($d['pole'])) {
                    $properties[$key]['pole'] = $field($d['pole']);
                }
            }

            return $properties;
        };
        foreach ($schema['prvky'] as $i => $p) {
            $schema['prvky'][$i] = ['nazev' => t($p['nazev']), 'popis' => t($p['popis']), 'skupina' => t($p['skupina']), 'vlastnosti' => $field($p['vlastnosti'])] + $p;
        }
        $schema['styl'] = $field($schema['styl']);
        $schema['skupiny_stylu'] = array_map(fn (string $s): string => t($s), $schema['skupiny_stylu']);

        return $schema;
    }

    /** AI assistant: a new section from a description (JSON with elements to insert). */
    protected function actionBuildAiSection(): Response
    {
        $target = $this->request->isPost() ? $this->loadBuildTarget() : null;
        $assistant = new \Kaleta\Core\Assistant($this->app->settings());
        if ($target === null || !$assistant->isReady()) {
            return Response::json(['ok' => false, 'chyba' => t('The writing assistant is not enabled (Features).')], 400);
        }
        try {
            $html = \Kaleta\Core\Language::runWith($target['jazyk'], fn (): string => $assistant->suggestSection($this->request->post('prompt'), $target['jazyk'], $target['titulek']));
        } catch (\RuntimeException $e) {
            return Response::json(['ok' => false, 'chyba' => t($e->getMessage())], 502);
        }
        try {
            // the settings: a new class whose name a published build already lists waits in the draft look (N315-1) – it could
            // otherwise restyle what is on the site at once, a published job application form too (3.50.1 review)
            ['stavba' => $build, 'hlaseni' => $messages] = \Kaleta\Builder\HtmlConverter::saveToSite($this->db, $html, false, false, $this->app->settings());
        } catch (\Kaleta\Core\HtmlTooLarge $e) {
            return Response::json(['ok' => false, 'chyba' => $e->localized()], 502); // the model's HTML over a limit of Core\HtmlLimits
        }
        [$clean] = Build::sanitize($build, $this->app->auth()->isAdmin());
        if ($clean['deti'] === []) {
            return Response::json(['ok' => false, 'chyba' => t('The assistant did not return a usable section. Try refining the description.')], 502);
        }

        return Response::json(['ok' => true, 'prvky' => $clean['deti'], 'tridy' => $this->loadBuilderClasses(), 'hlaseni' => self::builderNotes($messages)]);
    }

    /** AI assistant: rewrite of an element's text (shorter, longer, more formal…). Saves nothing – the editor inserts the text as a regular change. */
    protected function actionBuildAiText(): Response
    {
        $assistant = new \Kaleta\Core\Assistant($this->app->settings());
        if (!$this->request->isPost() || !$assistant->isReady()) {
            return Response::json(['ok' => false, 'chyba' => t('The writing assistant is not enabled (Features).')], 400);
        }
        try {
            $text = $assistant->rewrite((string) ($_POST['text'] ?? ''), $this->request->post('instruction'), $this->request->post('html') === '1');
        } catch (\RuntimeException $e) {
            return Response::json(['ok' => false, 'chyba' => t($e->getMessage())], 502);
        }

        return Response::json(['ok' => true, 'text' => $text]);
    }

    /** @return array<string, array{styl: array<string, mixed>|\stdClass, css: string, verze: string}> verze = the hash actionBuildClass() compares */
    protected function loadBuilderClasses(): array
    {
        // with the draft look: the builder works on what will be published
        return array_map(fn (array $c): array => ['styl' => $c['styl'] ?: new \stdClass(), 'css' => $c['css'],
            'verze' => self::computeBuildVersion(json_encode([$c['styl'], $c['css']]) ?: '')], \Kaleta\Core\Look::classes($this->db, $this->app->settings(), true));
    }

    protected function contentLanguage(string $column): string
    {
        return Language::ofContent($this->app->settings(), $column);
    }
}
