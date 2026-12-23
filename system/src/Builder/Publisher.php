<?php

declare(strict_types=1);

namespace Kaleta\Builder;

use Kaleta\Core\App;
use Kaleta\Core\Db;

/**
 * Publishing a build draft (page, site part, collection, component or popup) – from the editor and from MCP. The previous published version goes to the history
 * (ka_stavba_revize, the last 20 for each target), the site cache is cleared. Only a person or a connection that may publish
 * gets here, so the files waiting for approval the build uses – its own and those of the shared classes it lists – go public
 * with it (Core\MediaStaging::promoteBuild).
 */
final class Publisher
{
    public const int VERSIONS_KEPT = 20;

    /** 3.50 N132: the refusal of a publish that would remove an application form (Translator::MESSAGES has it in English). */
    public const string APPLICATION_FORM_REFUSED = Build::APPLICATION_FORM_REFUSED;

    /** 3.50 review: the refusal of a publish that would change the recipients of a published application form. */
    public const string APPLICATION_RECIPIENTS_REFUSED = Build::APPLICATION_RECIPIENTS_REFUSED;

    /** 3.50.1: the refusal of a publish that would hide a published application form or put a form with a file field beside it. */
    public const string APPLICATION_FORM_SHADOWED = Build::APPLICATION_FORM_SHADOWED;

    /** 3.50.1: the refusal of deleting a pop-up or component that holds an application form. */
    public const string APPLICATION_FORM_REMOVAL_REFUSED = Build::APPLICATION_FORM_REMOVAL_REFUSED;

    /** 3.50.1 review: the refusal of switching off a pop-up, changing its rules or hiding a page that holds an application form. */
    public const string APPLICATION_FORM_OFF_SITE_REFUSED = Build::APPLICATION_FORM_OFF_SITE_REFUSED;

    /**
     * 3.50 N132: a person who may not open Applications cannot publish a build that drops an application form of the
     * published one – later applications would arrive as ordinary enquiries with their CVs unencrypted, nor one that changes
     * the recipients (or hidden copy) of a published application form (3.50 review), nor (3.50.1, D2) one that hides it or
     * puts another form with a file field beside it (ApplicationForms::shadowedApplicationForms). Saving the draft is never refused.
     * 3.50.1 (D3): Build::$purposeAllowed null with a person signed in resolves from that person; nobody signed in (imports,
     * the CLI) counts as allowed. A person without the section who publishes a build holding an application form leaves a
     * line in the change log of Applications.
     *
     * @throws \DomainException
     */
    public static function guard(array $row, ?App $app = null): void
    {
        if (self::mayChangeApplicationForms($app)) {
            return;
        }
        $published = $row['stavba'] ?? null;
        $new = $row['stavba_koncept'] ?? $published;
        $everyForm = $app !== null && self::everyFormIsApplication($app, $row); // 4.1.2 (N172)
        if ($everyForm) {
            $holding = self::applicationFormComponents($app->db(), true);
            if (isset($row['idm'])) {
                $published ??= $new; // never published: the site shows the draft already (shownComponents), publishing it changes nothing
            }
            [$published, $new] = [ApplicationForms::asApplicationForms($published, $holding), ApplicationForms::asApplicationForms($new, $holding)];
        }
        if (ApplicationForms::droppedApplicationForms($published, $new) !== []) {
            throw new \DomainException(self::APPLICATION_FORM_REFUSED);
        }
        // 3.50 review: nor one that gives a published application form other recipients – sanitize() locks them in every
        // draft write, but a restored older version (or a draft someone with the section left) could still carry old ones
        if (ApplicationForms::changedApplicationRecipients($published, $new, $everyForm) !== []) {
            throw new \DomainException(self::APPLICATION_RECIPIENTS_REFUSED);
        }
        // 3.50.1 release review: with the database at hand a new class counts only when its style hides (on the site or in the draft look)
        if (ApplicationForms::shadowedApplicationForms($published, $new, $app !== null ? self::hidingClasses($app) : null) !== []
            || ($app !== null && self::componentsWithFileForm($app->db(), ApplicationForms::newComponentReferences($published, $new)))) {
            throw new \DomainException(self::APPLICATION_FORM_SHADOWED);
        }
        if ($app !== null && ApplicationForms::droppedApplicationForms($new, null) !== []) { // the trace (A3d): the build holds an application form
            \Kaleta\Core\ChangeLog::write($app, \Kaleta\Core\Applications::SECTION, 'build published',
                mb_substr(t('Published by someone without Applications – it holds a job application form: %s', (string) ($row['titulek'] ?? $row['nazev'] ?? '')), 0, 255));
        }
    }

    /**
     * 3.50.1: removing what holds a published application form (a pop-up, a component) – refused for a person who may not
     * open Applications, by the rule of guard(). $published is the stored build as the database returns it (not a string =
     * no build). 3.50.1 review: also switching off a pop-up, changing its rules and trashing or hiding a page, with
     * $refusal (APPLICATION_FORM_OFF_SITE_REFUSED) when it is not a deletion. 4.1.2 (N172): $row names the component (idm)
     * being deleted – placed in a jobs template, any Form in it takes applications.
     *
     * @param array<string, mixed> $row
     * @throws \DomainException
     */
    public static function guardRemoval(mixed $published, ?App $app = null, string $refusal = self::APPLICATION_FORM_REMOVAL_REFUSED, array $row = []): void
    {
        if (self::mayChangeApplicationForms($app)) {
            return;
        }
        $published = is_string($published) ? $published : null;
        if ($app !== null && self::everyFormIsApplication($app, $row)) {
            $published = ApplicationForms::asApplicationForms($published, self::applicationFormComponents($app->db(), true));
        }
        if (ApplicationForms::droppedApplicationForms($published, null) !== []) {
            throw new \DomainException($refusal);
        }
    }

    /**
     * 4.1.2 (N172): does every Form of this row's build take job applications, whatever its Purpose? The rule is the one
     * Front\Forms receives them by (Applications::isOn and isApplicationForm with the sources of the jobs collections): the
     * item template of a jobs collection ($row with idk), and a component ($row with idm) that a published one places,
     * directly or through another component. False for a person who may change application forms – nothing is locked then.
     *
     * @param array<string, mixed> $row the row of the build's target
     */
    public static function everyFormIsApplication(App $app, array $row): bool
    {
        if ((!isset($row['idk']) && !isset($row['idm'])) || self::mayChangeApplicationForms($app) || !\Kaleta\Core\Applications::isOn($app->settings())) {
            return false;
        }
        $db = $app->db();
        $sources = \Kaleta\Core\Jobs::sources($db);
        if (isset($row['idk'])) {
            return ($row['sablona_druh'] ?? '') !== 'kategorie' && \Kaleta\Core\Applications::isApplicationForm([], 'kolekce:' . (int) $row['idk'], $sources);
        }
        if ($sources === []) {
            return false;
        }
        $embeds = array_map(fn (string $json): array => ApplicationForms::fileFormsAndComponents($json)[1], self::shownComponents($db));
        $placing = self::withEmbedding($embeds, [(int) $row['idm']]);
        foreach (self::jobTemplates($db) as $json) {
            if (array_intersect(ApplicationForms::fileFormsAndComponents($json)[1], $placing) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The published item templates of the jobs collections.
     *
     * @return list<string>
     */
    private static function jobTemplates(Db $db): array
    {
        return array_map('strval', array_column($db->all('SELECT stavba FROM {kolekce} WHERE preset = ? AND stavba IS NOT NULL UNION ALL
            SELECT t.stavba FROM {kolekce_sablony} t JOIN {kolekce} k ON k.idk = t.idk WHERE k.preset = ? AND t.stavba IS NOT NULL', [\Kaleta\Core\Jobs::PRESET, \Kaleta\Core\Jobs::PRESET]), 'stavba'));
    }

    /**
     * 4.1.4: the builds where every Form takes job applications (everyFormIsApplication) – the item templates of the jobs
     * collections and the components they place, also through another component – each read as asApplicationForms() does.
     *
     * @return list<string>
     */
    private static function buildsOfJobs(App $app): array
    {
        $db = $app->db();
        $builds = \Kaleta\Core\Applications::isOn($app->settings()) ? self::jobTemplates($db) : [];
        if ($builds === []) {
            return [];
        }
        $components = self::shownComponents($db);
        for ($i = 0; $i < count($builds); $i++) { // grows by the components placed, each once
            foreach (ApplicationForms::fileFormsAndComponents($builds[$i])[1] as $idm) {
                if (isset($components[$idm])) {
                    $builds[] = $components[$idm];
                    unset($components[$idm]);
                }
            }
        }
        $holding = self::applicationFormComponents($db, true);

        return array_map(fn (string $json): string => (string) ApplicationForms::asApplicationForms($json, $holding), $builds);
    }

    /**
     * The build of every component as the site shows it: the published one, until the first publish its draft (Elements\Component).
     *
     * @return array<int, string> component => build
     */
    private static function shownComponents(Db $db): array
    {
        return array_map('strval', array_column($db->all('SELECT idm, COALESCE(stavba, stavba_koncept) AS stavba FROM {komponenty} WHERE COALESCE(stavba, stavba_koncept) IS NOT NULL'), 'stavba', 'idm'));
    }

    /**
     * The components $ids and every component that embeds one of them, also through another.
     *
     * @param array<int, list<int>> $embeds component => the components its build places
     * @param list<int> $ids
     * @return list<int>
     */
    private static function withEmbedding(array $embeds, array $ids): array
    {
        $found = array_fill_keys($ids, true);
        do {
            $grown = false;
            foreach ($embeds as $id => $inner) {
                if (!isset($found[$id]) && array_intersect($inner, array_keys($found)) !== []) {
                    $found[$id] = true;
                    $grown = true;
                }
            }
        } while ($grown);

        return array_keys($found);
    }

    /**
     * 3.50.1 review: whether one of the components (or a component they embed, published builds only) holds a form with a
     * file field that is not an application form – rule (b) of ApplicationForms::shadowedApplicationForms through a new "komponenta"
     * reference.
     *
     * @param list<int> $components
     */
    private static function componentsWithFileForm(Db $db, array $components): bool
    {
        $seen = [];
        while ($components !== [] && count($seen) < 50) {
            $idm = array_shift($components);
            if (isset($seen[$idm])) {
                continue;
            }
            $seen[$idm] = true;
            $stored = $db->value('SELECT stavba FROM {komponenty} WHERE idm = ?', [$idm]);
            [$file, $inner] = ApplicationForms::fileFormsAndComponents(is_string($stored) ? $stored : null);
            if ($file) {
                return true;
            }
            array_push($components, ...$inner);
        }

        return false;
    }

    /**
     * 3.50.1 review: publishing the draft look (Core\Look::publish) – refused for a person who may not open Applications
     * when a draft class that a published application form or one of its ancestors carries (in any published build,
     * ApplicationForms::applicationFormClasses) would get display none in some state while the class on the site does not hide.
     * 4.1.4: in a jobs item template and a component placed there every Form counts, whatever its Purpose.
     * $classes is the draft's "classes" (name => class, null = deleted).
     *
     * @param array<string, mixed> $classes
     * @throws \DomainException
     */
    public static function guardClasses(array $classes, ?App $app = null): void
    {
        if ($app === null || self::mayChangeApplicationForms($app)) {
            return;
        }
        $db = $app->db();
        $hiding = [];
        foreach ($classes as $name => $class) {
            if (is_array($class) && ApplicationForms::classHides($class)) {
                $stored = $db->one('SELECT styl, css FROM {tridy} WHERE nazev = ?', [(string) $name]);
                if ($stored === null || !ApplicationForms::classHides(['styl' => json_decode((string) $stored['styl'], true), 'css' => (string) $stored['css']])) {
                    $hiding[] = (string) $name;
                }
            }
        }
        if ($hiding === []) {
            return;
        }
        $formComponents = self::applicationFormComponents($db);
        foreach ([...self::publishedBuilds($db), ...self::buildsOfJobs($app)] as $json) {
            if (array_intersect($hiding, ApplicationForms::applicationFormClasses($json, $formComponents)) !== []) {
                throw new \DomainException(self::APPLICATION_FORM_SHADOWED);
            }
        }
    }

    /**
     * 3.50.1 review: rule (b) of ApplicationForms::shadowedApplicationForms for a component that is already placed – a new form with
     * a file field in component $idm (its own or in a component it embeds) shows beside every application form that a
     * published build embedding the component holds. Refused for a person who may not open Applications.
     *
     * @throws \DomainException
     */
    private static function guardPlacedComponent(App $app, int $idm, ?string $published, ?string $new): void
    {
        if (self::mayChangeApplicationForms($app)) {
            return;
        }
        $db = $app->db();
        $hasFile = function (?string $json) use ($db): bool {
            [$file, $inner] = ApplicationForms::fileFormsAndComponents($json);

            return $file || self::componentsWithFileForm($db, $inner);
        };
        if (!$hasFile($new) || $hasFile($published)) {
            return;
        }
        // the component and every component that embeds it (published builds), then any published build holding both it and an application form
        $componentBuilds = [];
        foreach ($db->all('SELECT idm, stavba FROM {komponenty} WHERE stavba IS NOT NULL') as $r) {
            $componentBuilds[(int) $r['idm']] = ApplicationForms::fileFormsAndComponents((string) $r['stavba'])[1];
        }
        $targets = self::withEmbedding($componentBuilds, [$idm]);
        $formComponents = self::applicationFormComponents($db);
        foreach (self::publishedBuilds($db) as $json) {
            $components = ApplicationForms::fileFormsAndComponents($json)[1];
            if (array_intersect($components, $targets) !== []
                && (ApplicationForms::droppedApplicationForms($json, null) !== [] || array_intersect($components, $formComponents) !== [])) {
                throw new \DomainException(self::APPLICATION_FORM_SHADOWED);
            }
        }
    }

    /**
     * The components whose published build holds an application form, directly or through a component it embeds. 4.1.2
     * (N172): with $everyForm those holding any Form in the build the site shows.
     *
     * @return list<int>
     */
    private static function applicationFormComponents(Db $db, bool $everyForm = false): array
    {
        $holding = [];
        $embeds = [];
        $builds = $everyForm ? self::shownComponents($db)
            : array_map('strval', array_column($db->all('SELECT idm, stavba FROM {komponenty} WHERE stavba IS NOT NULL'), 'stavba', 'idm'));
        foreach ($builds as $idm => $json) {
            if (ApplicationForms::droppedApplicationForms($everyForm ? ApplicationForms::asApplicationForms($json) : $json, null) !== []) {
                $holding[] = $idm;
            }
            $embeds[$idm] = ApplicationForms::fileFormsAndComponents($json)[1];
        }

        return self::withEmbedding($embeds, $holding);
    }

    /**
     * Every published build the site can show – the same sources as Core\MediaStaging::classInPublishedBuild (visible pages,
     * site parts, pop-ups, components, collection and category templates).
     *
     * @return \Generator<int, string>
     */
    private static function publishedBuilds(Db $db): \Generator
    {
        foreach (\Kaleta\Core\MediaStaging::PUBLISHED as [$from, $content, $where]) {
            if (str_contains($content, 'stavba')) {
                foreach ($db->all('SELECT stavba FROM ' . $from . ' WHERE ' . $where . ' AND stavba IS NOT NULL') as $r) {
                    yield (string) $r['stavba'];
                }
            }
        }
    }

    /** Build::$purposeAllowed, or when it was not set (null) the person signed in; nobody signed in = allowed (D3). */
    /**
     * 3.50.1 release review: the shared classes whose style hides what carries them – on the site, or in the draft look (it
     * would hide once published).
     *
     * @return list<string>
     */
    private static function hidingClasses(App $app): array
    {
        $db = $app->db();
        $out = [];
        foreach ([\Kaleta\Core\Look::classes($db, $app->settings(), false), \Kaleta\Core\Look::classes($db, $app->settings(), true)] as $classes) {
            foreach ($classes as $name => $class) {
                if (ApplicationForms::classHides($class)) {
                    $out[(string) $name] = true;
                }
            }
        }

        return array_map('strval', array_keys($out));
    }

    private static function mayChangeApplicationForms(?App $app): bool
    {
        return Build::$purposeAllowed ?? ($app === null || $app->auth()->user() === null || $app->auth()->hasModule(\Kaleta\Core\Applications::SECTION));
    }

    /** Page: the content without the layout is saved into the text – search, llms.txt, the API and the return to text draw on it. */
    public static function page(App $app, array $page): void
    {
        self::writePage($app, $page);
        self::pageWritten($app, (int) $page['ids'], (string) ($page['stavba_koncept'] ?? $page['stavba']));
    }

    /** The first half of page(): the guard and the rows. Core\PublishOne runs it in a transaction with the page locked. */
    public static function writePage(App $app, array $page): void
    {
        self::guard($page, $app);
        $new = $page['stavba_koncept'] ?? $page['stavba'];
        self::version($app, ['ids' => $page['ids']], $page['stavba'], $new, $page['zmeneno'] ?? null);
        $build = Build::fromJson($new) ?? [];
        $text = Build::asText($build);
        // an empty text keeps the text of before (a text page's content) – unless the build has text that its display
        // conditions hide (3.57.1): then the text is empty, never the hidden words of an earlier publish
        $keep = $text === '' && Build::asText($build, true) === '';
        if ($page['stavba'] === null && !$keep && trim((string) ($page['text'] ?? '')) !== '' && $page['text'] !== $text) {
            // 4.1.6: the first build replaces a text somebody wrote – it goes to the page's text versions like any other edit
            self::textVersion($app->db(), (int) $page['ids'], $app->auth()->id(), (string) $page['titulek'], (string) $page['text']);
        }
        $app->db()->update('stranky', ['stavba' => $new, 'stavba_koncept' => null] + \Kaleta\Core\Clock::edited($app->auth()->id()) + ($keep ? [] : ['text' => $text]), ['ids' => $page['ids']]); // when and who (3.20, C11)
        // a page that waited hidden for its first build (3.5, Modules\Pages::visibility) goes on the site with it – unless a
        // publisher set a publish date: then the schedule shows it, not this publish (N35-1)
        $now = date('Y-m-d H:i:s');
        $app->db()->run('UPDATE {stranky} SET zobrazit = 1, show_on_publish = 0, zverejnit_od = NULL WHERE ids = ? AND show_on_publish = 1 AND smazano IS NULL AND (zverejnit_od IS NULL OR zverejnit_od <= ?)', [$page['ids'], $now]);
        $app->db()->run('UPDATE {stranky} SET show_on_publish = 0 WHERE ids = ? AND show_on_publish = 1 AND zverejnit_od > ?', [$page['ids'], $now]);
    }

    /** The second half of page(), never inside a transaction: files are moved and that cannot be rolled back. */
    public static function pageWritten(App $app, int $ids, string $build): void
    {
        \Kaleta\Core\SearchIndex::page($app->db(), $ids); // 3.53 (A4): searchable with the next request
        \Kaleta\Core\MediaStaging::promoteBuild($app->db(), $build); // 3.15: its waiting files and those of its classes (N315-1)
        \Kaleta\Core\PageCache::clear();
    }

    /** Does the build still hold sample texts or [placeholders]? */
    public static function hasSamples(string $build): bool
    {
        return SampleContent::find(Build::fromJson($build) ?? []) !== [];
    }

    /** The previous title and text of a page to its text versions (the last 30) – the admin, MCP and the first build. */
    public static function textVersion(Db $db, int $ids, int $who, string $title, string $text): void
    {
        $db->insert('stranky_revize', ['ids' => $ids, 'datum' => date('Y-m-d H:i:s'), 'kdo' => $who ?: null, 'titulek' => $title, 'text' => $text]);
        $db->run('DELETE FROM {stranky_revize} WHERE ids = ? AND idr NOT IN (SELECT idr FROM (SELECT idr FROM {stranky_revize} WHERE ids = ? ORDER BY idr DESC LIMIT 30) t)', [$ids, $ids]);
    }

    /**
     * 4.1.6: a text page whose draft was only made by opening the builder and whose text has changed since: the draft is made
     * again from the present text. Called wherever the draft is taken up – the builder opens, Claude works on the page. Any
     * other draft (a person's, a template's, an imported one) stays.
     *
     * @param array<string, mixed> $page row of ka_stranky
     * @return array<string, mixed> the row with the draft that is in the database now
     */
    public static function followText(Db $db, array $page): array
    {
        if ($page['stavba'] !== null || $page['stavba_koncept'] === null || !self::isStaleTextDraft($db, $page)) {
            return $page;
        }
        $draft = Build::toJson(Build::fromText($page['titulek'], (string) $page['text']));
        // only over the draft that was judged – somebody may be saving right now
        $db->run('UPDATE {stranky} SET stavba_koncept = ? WHERE ids = ? AND stavba_koncept = ?', [$draft, $page['ids'], $page['stavba_koncept']]);

        return ['stavba_koncept' => $db->value('SELECT stavba_koncept FROM {stranky} WHERE ids = ?', [$page['ids']])] + $page;
    }

    /**
     * Somebody saved the draft of a page without a build: the draft history has exactly this draft, or an entry newer than the
     * last published version. Older entries belong to a build the page had before it was returned to its text. Both are asked,
     * because a save within a burst rewrites the older entry in place (DraftHistory::record).
     */
    private static function isSavedDraft(Db $db, array $page): bool
    {
        $published = (int) $db->value('SELECT MAX(idr) FROM {stavba_revize} WHERE ids = ? AND cast IS NULL', [$page['ids']]);
        foreach (DraftHistory::listAll($db, ['ids' => (int) $page['ids']]) as $entry) {
            if ($entry['idr'] > $published || DraftHistory::load($db, ['ids' => (int) $page['ids']], $entry['idr']) === $page['stavba_koncept']) {
                return true;
            }
        }

        return false;
    }

    /** Nobody has saved the draft and it is exactly the build of an older title and text of the page. */
    private static function isStaleTextDraft(Db $db, array $page): bool
    {
        if (trim((string) $page['text']) === '' || self::isSavedDraft($db, $page)) {
            return false;
        }
        $plain = function (?array $build): string { // without the element ids, which are new in every build
            $json = Build::toJson(Build::sanitize($build ?? [])[0]);

            return (string) preg_replace('/"id":"[a-z0-9]{3,16}",/', '', $json);
        };
        $draft = $plain(Build::fromJson($page['stavba_koncept']));
        foreach ($db->all('SELECT titulek, text FROM {stranky_revize} WHERE ids = ? ORDER BY idr DESC', [$page['ids']]) as $r) {
            if (($r['text'] !== $page['text'] || $r['titulek'] !== $page['titulek']) && $plain(Build::fromText($r['titulek'], (string) $r['text'])) === $draft) {
                return true;
            }
        }

        return false;
    }

    public static function part(App $app, array $row): void
    {
        self::guard($row, $app);
        $new = $row['stavba_koncept'] ?? $row['stavba'];
        $variant = (string) ($row['varianta'] ?? '');
        self::version($app, ['cast' => SiteParts::versionKey($row['typ'], $row['jazyk'], $variant)], $row['stavba'], $new, $row['zmeneno'] ?? null);
        $app->db()->update('casti', ['stavba' => $new, 'stavba_koncept' => null, 'zmeneno' => date('Y-m-d H:i:s')], ['typ' => $row['typ'], 'jazyk' => $row['jazyk'], 'varianta' => $variant]);
        \Kaleta\Core\MediaStaging::promoteBuild($app->db(), (string) $new); // 3.15: its waiting files and those of its classes (N315-1)
        \Kaleta\Core\PageCache::clear();
    }

    /**
     * Item template of a collection in the language from Collections::inLanguage (versions under the key „kolekce:<idk>“,
     * for another language „kolekce:<idk>:<jazyk>“).
     */
    public static function collection(App $app, array $collection): void
    {
        self::guard($collection, $app);
        $new = $collection['stavba_koncept'] ?? $collection['stavba'];
        self::version($app, ['cast' => Collections::templateKey($collection)], $collection['stavba'], $new, $collection['zmeneno'] ?? null);
        Collections::writeTemplate($app->db(), $collection, ['stavba' => $new, 'stavba_koncept' => null, 'zmeneno' => date('Y-m-d H:i:s')]);
        \Kaleta\Core\MediaStaging::promoteBuild($app->db(), (string) $new); // 3.15: its waiting files and those of its classes (N315-1)
        \Kaleta\Core\PageCache::clear();
    }

    /** Popup (versions under the key „popup:<idpp>“). */
    public static function popup(App $app, array $popup): void
    {
        self::guard($popup, $app);
        $new = $popup['stavba_koncept'] ?? $popup['stavba'];
        self::version($app, ['cast' => 'popup:' . (int) $popup['idpp']], $popup['stavba'], $new, $popup['zmeneno'] ?? null);
        $app->db()->update('popupy', ['stavba' => $new, 'stavba_koncept' => null, 'zmeneno' => date('Y-m-d H:i:s')], ['idpp' => $popup['idpp']]);
        \Kaleta\Core\MediaStaging::promoteBuild($app->db(), (string) $new); // 3.15: its waiting files and those of its classes (N315-1)
        \Kaleta\Core\PageCache::clear();
    }

    /** Component (versions under the key „komponenta:<idm>“) – the change shows on all pages where it is used. */
    public static function component(App $app, array $component): void
    {
        self::guard($component, $app);
        $new = $component['stavba_koncept'] ?? $component['stavba'];
        self::guardPlacedComponent($app, (int) $component['idm'], $component['stavba'] ?? null, $new); // 3.50.1 review
        self::version($app, ['cast' => 'komponenta:' . (int) $component['idm']], $component['stavba'], $new, $component['zmeneno'] ?? null);
        $app->db()->update('komponenty', ['stavba' => $new, 'stavba_koncept' => null, 'zmeneno' => date('Y-m-d H:i:s')], ['idm' => $component['idm']]);
        \Kaleta\Core\SearchIndex::componentChanged($app->db(), (int) $component['idm']); // the pages using it are found by their new text (3.53, B5)
        \Kaleta\Core\MediaStaging::promoteBuild($app->db(), (string) $new); // 3.15: its waiting files and those of its classes (N315-1)
        \Kaleta\Core\PageCache::clear();
    }

    /** Saves the previous published version to the history. @param array{ids?: int|string, cast?: string} $target */
    public static function version(App $app, array $target, ?string $old, ?string $newVersion, ?string $date): void
    {
        if (!str_starts_with((string) ($target['cast'] ?? ''), 'polozka:')) {
            // 3.56 review: every build publish passes here – the stored list-filter scan is stale now; a collection item's
            // values cannot change which filters nothing fills, so an item save keeps it (review 2)
            ListFilters::invalidate($app->settings());
        }
        // 2.8: every publishing is an event (who: a user id and whether it came through a Claude connection)
        \Kaleta\Core\Events::record($app->db(), 'build.published', 'info', t('Published: %s', isset($target['ids']) ? 'page ' . (int) $target['ids'] : (string) ($target['cast'] ?? '')),
            $target + ['user' => $app->auth()->id() ?: null, 'claude' => $app->auth()->connection() !== null]);
        if ($old === null || $old === $newVersion) {
            return;
        }
        $db = $app->db();
        $db->insert('stavba_revize', $target + ['datum' => $date ?? date('Y-m-d H:i:s'), 'kdo' => $app->auth()->id() ?: null, 'stavba' => $old]);
        [$whereParts, $value] = self::whereClause($target);
        $boundary = $db->value('SELECT idr FROM {stavba_revize} WHERE ' . $whereParts . ' ORDER BY idr DESC LIMIT 1 OFFSET ' . self::VERSIONS_KEPT, [$value]);
        if ($boundary !== null) {
            $db->run('DELETE FROM {stavba_revize} WHERE ' . $whereParts . ' AND idr <= ?', [$value, $boundary]);
        }
    }

    /** @param array{ids?: int|string, cast?: string} $target @return list<array<string, mixed>> */
    public static function listAll(Db $db, array $target): array
    {
        [$whereParts, $value] = self::whereClause($target);

        return $db->all("SELECT r.idr, r.datum, IF(u.jmeno = '' OR u.jmeno IS NULL, u.user, u.jmeno) AS kdo FROM {stavba_revize} r LEFT JOIN {uzivatele} u ON u.idu = r.kdo WHERE r." . $whereParts . ' ORDER BY r.idr DESC', [$value]);
    }

    /** @param array{ids?: int|string, cast?: string} $target */
    public static function load(Db $db, array $target, int $idr): ?string
    {
        [$whereParts, $value] = self::whereClause($target);
        $build = $db->value('SELECT stavba FROM {stavba_revize} WHERE idr = ? AND ' . $whereParts, [$idr, $value]);

        return $build === null ? null : (string) $build;
    }

    /** @return array{0: string, 1: int|string} */
    private static function whereClause(array $target): array
    {
        // a page's draft history (3.25, DraftHistory) shares the table under cast "draft…" – published versions have none
        return isset($target['ids']) ? ['ids = ? AND cast IS NULL', (int) $target['ids']] : ['cast = ?', (string) $target['cast']];
    }
}
