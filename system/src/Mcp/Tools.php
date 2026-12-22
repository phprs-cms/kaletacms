<?php

declare(strict_types=1);

namespace Kaleta\Mcp;

use Kaleta\Admin\Modules\Media;
use Kaleta\Admin\Modules\Pages;
use Kaleta\Core\App;
use Kaleta\Core\Language;
use Kaleta\Builder\Build;
use Kaleta\Core\Routes;
use Kaleta\Core\Clock;

/**
 * Tools the MCP server offers to Claude. Every tool respects the permissions of the user whose token Claude signs in with:
 * an author works only with their own news and does not publish, an editor with all content, an administrator also with
 * the site layouts.
 *
 * An error meant for Claude (bad input, missing permission) is reported with an InvalidArgumentException / DomainException.
 *
 * Deliberately without a tool: the whistleblowing channel (2.14, Core\Whistleblowing). No tool reads, lists or answers
 * its cases – a report is for the chosen readers only, never for a connected assistant. site_info says whether it is on.
 */
final class Tools
{
    use Handlers\PageTools, Handlers\BuilderTools, Handlers\LookTools, Handlers\CollectionTools, Handlers\NewsTools, Handlers\MediaTools, Handlers\EnquiryAndPopupTools, Handlers\SettingsTools, Handlers\UpkeepTools, Handlers\NewsletterTools, Handlers\MigrationTools, Handlers\HealthTools, Handlers\FleetTools, Handlers\FactTools, Handlers\BlueprintTools, Handlers\NotebookTools, Handlers\RequestTools, Handlers\AgentRunTools, Handlers\BookingTools, Handlers\PendingReviewTools, Handlers\ReportTools, Handlers\WorkTools, Handlers\CommentTools, Handlers\TaskTools, Handlers\ContactTools, Handlers\DealTools, Handlers\ApplicationTools, Handlers\QuoteTools, Handlers\InternalFileTools, Handlers\GeocodeTools;

    /** The largest file uploaded via MCP (base64 in one tool call). */
    private const int MAX_UPLOAD = 12 * 1024 * 1024;

    /** What upload_file says about a file from a connection limited to drafts (3.15, N10). */
    public const string STAGED_NOTE = 'Staged: the file is not public yet. It shows in previews and goes public with the draft that uses it when that is published, or when a person approves it in Media (Waiting for approval). Unapproved files are deleted after 30 days.';

    /**
     * Records the last import step created (pages, news items, items, categories, redirects, images – 3.7, N37-26): Mcp\Server
     * counts them against the hourly change limit once the step has run (Core\Guardrails::COUNTED_AFTER).
     */
    public int $recordsCreated = 0;

    public function __construct(private readonly App $app)
    {
    }

    /** @return list<array<string, mixed>> tool definitions for tools/list: the tools of switched-off extensions are left out */
    public function listAll(): array
    {
        return [...array_values(array_filter(self::definitions(), fn (array $n): bool => ($extension = Catalog::extension($n['name'])) === ''
            || \Kaleta\Core\Extensions::isEnabled($this->app->settings(), $extension))), ...\Kaleta\Extension\Registry::get()->toolDefinitions()];
    }

    /**
     * The stored names of all tools in the order tools/list gives them (3.49 P0: the definitions sit next to their handlers,
     * Handlers\<Trait>::<trait>Definitions()).
     * 3.60 (MCP-2): this is the published order – Translator::listAll keeps it, unit 5600 compares it with the record.
     */
    public const array ORDER = [
        'info_o_webu', 'seznam_stranek', 'nacti_stranku', 'vytvor_stranku', 'uprav_stranku', 'nacti_menu', 'uloz_menu', 'stavba_schema',
        'stavba_nacti', 'stavba_uprav', 'seznam_trid', 'uloz_tridy', 'stavba_z_html', 'stavba_uloz', 'vloz_sekci', 'publikuj_stavbu', 'stavba_verze',
        'obnov_verzi', 'zahod_koncept', 'seznam_popupu', 'uloz_popup', 'seznam_casti', 'uloz_variantu', 'uprav_design_system', 'seznam_kolekci',
        'vytvor_kolekci', 'uprav_kolekci', 'seznam_polozek_kolekce', 'uloz_polozku_kolekce', 'seznam_novinek', 'nacti_novinku', 'vytvor_novinku',
        'uprav_novinku', 'seznam_kategorii', 'vytvor_kategorii', 'importuj_web', 'seznam_medii', 'nahraj_soubor', 'nahled_odkaz', 'uprav_nastaveni',
        'seznam_poptavek', 'seznam_presmerovani', 'uloz_presmerovani', 'smaz_stranku', 'list_trash', 'restore_from_trash', 'trash_news',
        'delete_collection_item', 'delete_collection', 'update_category', 'delete_category', 'delete_popup', 'list_components', 'save_component',
        'delete_component', 'delete_section', 'update_media', 'delete_media', 'update_enquiry', 'triage_enquiries', 'request_testimonial',
        'reply_to_enquiry', 'find_personal_data', 'list_agent_sessions', 'undo_agent_session', 'erase_personal_data', 'delete_enquiry',
        'save_section', 'apply_part_template', 'publish_look', 'discard_look', 'list_look_versions', 'list_item_versions', 'site_audit',
        'list_changes', 'get_stats', 'ignore_not_found', 'save_redirects', 'save_collection_items', 'list_broken_links', 'suggest_internal_links',
        'restore_item_version', 'get_email_signature', 'restore_look_version', 'list_newsletters', 'draft_newsletter', 'send_test_newsletter',
        'send_newsletter', 'delete_newsletter', 'migration_report', 'read_old_page', 'layout_queue', 'list_layout_queue', 'import_enquiries',
        'import_wordpress', 'get_health', 'list_events', 'list_facts', 'save_fact', 'delete_fact', 'find_claims', 'list_hours',
        'list_collection_presets', 'get_blueprint', 'list_connectors', 'processing_record', 'accessibility_statement', 'get_social_drafts',
        'read_notebook', 'write_notebook', 'delete_notebook_entry', 'update_social_draft', 'apply_blueprint', 'remove_blueprint', 'export_blueprint',
        'list_notice_log', 'list_collection_categories', 'save_collection_category', 'delete_collection_category', 'save_hours_exception',
        'delete_hours_exception', 'list_bookings', 'booking_availability', 'save_booking_service', 'save_booking_staff', 'cancel_booking',
        'confirm_booking', 'decline_booking', 'propose_booking_times', 'list_sites', 'get_site', 'fleet_inbox', 'fleet_report', 'fleet_today',
        'fleet_health', 'fleet_plan', 'fleet_inventory', 'fleet_calendar', 'list_media_without_alt', 'translation_status', 'list_requests',
        'list_pending_review', 'list_monthly_reports', 'get_monthly_report', 'update_request', 'get_due_agent_runs', 'report_agent_run',
        'list_draft_comments', 'resolve_draft_comment', 'my_work', 'list_colleagues', 'team_summary', 'assign', 'list_comments', 'add_comment',
        'list_tasks', 'save_task', 'complete_task', 'list_contacts', 'get_contact', 'save_contact', 'log_activity', 'merge_contacts', 'list_deals',
        'save_deal', 'move_deal', 'pipeline_summary', 'list_prices', 'save_price', 'send_quote', 'list_quotes', 'get_quote', 'save_quote',
        'mark_quote', 'list_applications', 'get_application', 'update_application', 'reply_to_application', 'list_interviews', 'save_interview', 'list_internal_files',
        'get_internal_file', 'save_internal_file', 'search_site', 'hledej', 'geocode_collection_items',
    ];

    /**
     * Definitions of all tools (Czech names of the older tools, parameter types); Translator turns them into the English
     * interface. Nothing here depends on the site, so the contract test (tools/contracts/mcp-tools.json) reads them too.
     * 3.49 P0: each trait in Mcp/Handlers holds the rows of its own tools; tools/contracts/mcp-record holds what clients get.
     * 3.60 (MCP-3): a tool with a Translator row has no Czech description where Translator holds the English one (it never
     * reached a client); the English-only tools carry their texts here.
     *
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        $all = [
            ...self::pageToolsDefinitions(),
            ...self::builderToolsDefinitions(),
            ...self::lookToolsDefinitions(),
            ...self::collectionToolsDefinitions(),
            ...self::newsToolsDefinitions(),
            ...self::mediaToolsDefinitions(),
            ...self::enquiryAndPopupToolsDefinitions(),
            ...self::settingsToolsDefinitions(),
            ...self::upkeepToolsDefinitions(),
            ...self::newsletterToolsDefinitions(),
            ...self::migrationToolsDefinitions(),
            ...self::healthToolsDefinitions(),
            ...self::fleetToolsDefinitions(),
            ...self::factToolsDefinitions(),
            ...self::blueprintToolsDefinitions(),
            ...self::notebookToolsDefinitions(),
            ...self::requestToolsDefinitions(),
            ...self::agentRunToolsDefinitions(),
            ...self::bookingToolsDefinitions(),
            ...self::pendingReviewToolsDefinitions(),
            ...self::reportToolsDefinitions(),
            ...self::workToolsDefinitions(),
            ...self::commentToolsDefinitions(),
            ...self::taskToolsDefinitions(),
            ...self::contactToolsDefinitions(),
            ...self::dealToolsDefinitions(),
            ...self::applicationToolsDefinitions(),
            ...self::quoteToolsDefinitions(),
            ...self::internalFileToolsDefinitions(),
            ...self::geocodeToolsDefinitions(),
        ];

        return array_map(fn (string $name): array => ['name' => $name, 'description' => $all[$name][0], 'inputSchema' => $all[$name][1]], self::ORDER);
    }

    /** @return list<string> Czech names of all tools (including disabled extensions); the tools added in English have only that */
    public function names(): array
    {
        return [...array_map(fn (string $en): string => Translator::czech($en) ?? $en, array_keys(Catalog::TOOLS)),
            ...array_column(\Kaleta\Extension\Registry::get()->toolDefinitions(), 'name')];
    }

    /**
     * MCP annotations of a tool, so a client knows what to confirm with the user: reads, writes, and writes that remove
     * something or cannot be taken back (Catalog). 3.8: the title, idempotentHint on the write tools where it holds, and
     * openWorldHint for the tools that reach outside the site – all by the English name, whichever name is given.
     *
     * @return array{title: string, readOnlyHint: bool, destructiveHint: bool, idempotentHint?: true, openWorldHint: bool}
     */
    public static function annotations(string $name): array
    {
        $english = Catalog::english($name) ?? $name;
        $write = self::isWriteTool($english);

        return ['title' => Catalog::title($english), 'readOnlyHint' => !$write, 'destructiveHint' => Catalog::access($english) === 'destructive']
            + ($write && Catalog::isIdempotent($english) ? ['idempotentHint' => true] : [])
            + ['openWorldHint' => Catalog::isOpenWorld($english)];
    }

    public static function isWriteTool(string $name): bool
    {
        return Catalog::access($name) !== 'read';
    }

    /** @param array<string, mixed> $a */
    public function call(string $name, array $a): mixed
    {
        // an add-on's tool (3.0): the connection's access and the guardrails were checked by Mcp\Server like for any tool;
        // the user's role or section like the built-in tools check theirs (3.3.2)
        $addon = \Kaleta\Extension\Registry::get()->tool($name);
        if ($addon !== null) {
            if (!\Kaleta\Extension\Api::userMay($this->app->auth(), $addon['requires'])) {
                throw new \DomainException('This add-on tool needs ' . (in_array($addon['requires'], \Kaleta\Extension\Api::TOOL_ROLES, true)
                    ? ['author' => 'a signed-in user', 'editor' => 'an editor or an administrator', 'admin' => 'an administrator'][$addon['requires']] : 'access to the ' . $addon['requires'] . ' section') . ' – this connection belongs to a user without it.');
            }

            return ($addon['handler'])($a);
        }
        $english = Catalog::english($name);
        if ($english === null || !method_exists($this, Catalog::method($english))) {
            throw new \InvalidArgumentException('Neznámý nástroj: ' . $name);
        }
        $extension = Catalog::extension($english);
        // the Newsletter tools check the extension together with the user's access (Handlers\Newsletter)
        if ($extension !== '' && $extension !== 'newsletter' && !\Kaleta\Core\Extensions::isEnabled($this->app->settings(), $extension)) {
            // the older news tools answer in Czech as before (Translator turns it into English for English names)
            throw new \DomainException(Translator::czech($english) !== $english ? 'Novinky jsou na tomto webu vypnuté (Funkce).' : 'This tool needs a feature that is switched off on this site (Features).');
        }

        return $this->{Catalog::method($english)}($name, $a);
    }

    // 3.60 (MCP-6): a helper that one trait uses lives in that trait. The ones below are shared by several traits, or wait
    // here for unit tests that pin their text in this file and for the layer table (saveNewsItem, newsItem, page, saveBuild,
    // checkTarget, availableCollectionSlug).

    /**
     * @param array<string, mixed>|null $previous
     * @param array<string, mixed> $a
     * @return array<string, mixed>
     */
    private function saveNewsItem(?array $previous, array $a): array
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        if ($previous !== null && $previous['visible'] && !$auth->canPublish()) {
            throw new \DomainException('Vydanou novinku může upravit jen editor nebo správce.');
        }
        $data = [];
        foreach (['titulek' => 255, 'uvod' => 0, 'text' => 0, 'faq' => 0, 'seo_titulek' => 255, 'seo_popis' => 320, 'obrazek' => 255, 'obrazek_popis' => 300] as $field => $max) {
            if (array_key_exists($field, $a)) {
                $data[$field] = $max > 0 ? mb_substr((string) $a[$field], 0, $max) : (string) $a[$field];
            }
        }
        if (array_key_exists('canonical_url', $a)) { // 3.22 (C13): https://… or a path on the site, '' = the news item itself
            $data['canonical_url'] = \Kaleta\Core\CanonicalUrl::clean($a['canonical_url']) ?? throw new \InvalidArgumentException(\Kaleta\Core\CanonicalUrl::REFUSAL);
        }
        foreach (['uvod', 'text'] as $field) {
            if (isset($data[$field])) {
                // over a limit of Core\HtmlLimits the call is refused: nothing is saved, the error names the parameter and the limit
                $data[$field] = \Kaleta\Core\Html::forUserOrFail($data[$field], $this->app->auth(), $field === 'uvod' ? 'intro' : 'text');
            }
        }
        // 4.2.0: a news item has the language of its category – a language it would not get is refused, never dropped
        $language = trim((string) ($a['language'] ?? '')) !== '' ? $this->languageColumn(trim((string) $a['language'])) : null;
        if (array_key_exists('kategorie', $a)) {
            $data['tema'] = $this->category((string) $a['kategorie'], $language);
            // the news item takes over the category's language version – just like when saved in the administration
            $data['jazyk'] = (string) $db->value('SELECT jazyk FROM {kategorie} WHERE idt = ?', [$data['tema']]);
            if ($previous !== null && $data['jazyk'] !== $previous['jazyk'] && \Kaleta\Core\Slug::taken($db, 'novinky', (string) $previous['seo_link'], $data['jazyk'], (int) $previous['idc'])) {
                throw new \InvalidArgumentException('A news item with the address „' . $previous['seo_link'] . '“ already exists in that language version.');
            }
        }
        if ($language !== null && $language !== ($data['jazyk'] ?? $previous['jazyk'] ?? $language)) {
            throw new \InvalidArgumentException('A news item takes its language from its category, and this category is not in the language “' . trim((string) $a['language'])
                . '”. Use a category of that language (list_categories) or create one: create_category with language and translation_of. Nothing was saved.');
        }
        if (!empty($a['datum'])) {
            $ts = strtotime((string) $a['datum']);
            if ($ts === false) {
                throw new \InvalidArgumentException('Datum nemá platný tvar (RRRR-MM-DD HH:MM).');
            }
            $data['datum'] = date('Y-m-d H:i:s', $ts);
        }
        if (array_key_exists('vydat', $a)) {
            if ($a['vydat'] && !$auth->canPublish()) {
                throw new \DomainException('Uživatel nemá právo vydávat – novinku lze uložit jen jako koncept.');
            }
            $data['visible'] = (int) (bool) $a['vydat'];
        }
        $data += self::validityDates($a);
        if (($data['titulek'] ?? $previous['titulek'] ?? '') === '') {
            throw new \InvalidArgumentException('Novinka musí mít titulek.');
        }
        $data['zmeneno'] = date('Y-m-d H:i:s');

        if ($previous === null) {
            if (!isset($data['tema'])) {
                throw new \InvalidArgumentException('Chybí kategorie.');
            }
            $data += ['uvod' => '', 'text' => '', 'autor' => $auth->id(), 'datum' => date('Y-m-d H:i:s'), 'visible' => 0,
                'seo_link' => $this->availableSlug('novinky', slugify($data['titulek'], 150), (string) ($data['jazyk'] ?? ''))];
            $id = $db->insert('novinky', $data);
            \Kaleta\Core\Slug::fromId($db, 'novinky', $id); // a title with nothing to transliterate: news-<id>, not n-a
        } else {
            $id = (int) $previous['idc'];
            // 4.1.7: the same condition as in the administration – an SEO-only call would push the older texts out of the 20 kept versions
            if ([$previous['titulek'], $previous['uvod'], $previous['text']] !== [$data['titulek'] ?? $previous['titulek'], $data['uvod'] ?? $previous['uvod'], $data['text'] ?? $previous['text']]) {
                \Kaleta\Admin\Modules\News::version($db, $previous, $auth->id());
            }
            $db->update('novinky', $data, ['idc' => $id]);
        }
        \Kaleta\Core\Search::index($db, $id);
        if (array_key_exists('stitky', $a)) {
            \Kaleta\Admin\Modules\News::tags($db, $id, (string) $a['stitky']);
        }
        $saved = $db->one('SELECT * FROM {novinky} WHERE idc = ?', [$id]);
        Media::recordUsage($db, $id, $saved['obrazek'], $saved['uvod'], $saved['text']);

        return ['id' => $id, 'stav' => !$saved['visible'] ? 'koncept' : (strtotime($saved['datum']) > time() ? 'naplánováno' : 'vydáno')]
            + self::validityOutput($saved) + ['nahled' => $this->app->request->origin() . $this->app->url('novinky/' . $saved['seo_link'] . '?preview=1'),
            'uprava_v_administraci' => $this->app->request->origin() . $this->app->url('admin.php?module=news&action=edit&id=' . $id)];
    }

    /** The stored language ('' = the default one) of a language code Claude sent; a language the site does not have on is an error. */
    private function languageColumn(string $code): string
    {
        $settings = $this->app->settings();
        $language = Language::column($settings, $code);
        // 4.2.0: another spelling of a language the site has – EN, en-US
        foreach ([strtolower(str_replace('_', '-', $code)), strtolower((string) strtok($code, '-_'))] as $spelling) {
            if ($language !== '' || $code === Language::defaults($settings) || $spelling === Language::defaults($settings)) {
                return $language;
            }
            $language = Language::column($settings, $spelling);
        }
        if ($language === '' && $code !== '') {
            throw new \InvalidArgumentException('Jazyková verze „' . $code . '“ není zapnutá (Rozšíření → Jazykové verze, jazyky v Nastavení).');
        }

        return $language;
    }

    /**
     * @param array<string, mixed>|null $previous
     * @param array<string, mixed> $a
     * @return array<string, mixed>
     */
    private function savePage(?array $previous, array $a): array
    {
        $db = $this->app->db();
        $data = [];
        foreach (['titulek' => 200, 'text' => 0, 'popis' => 300, 'seo_titulek' => 200, 'obrazek' => 255] as $field => $max) {
            if (array_key_exists($field, $a)) {
                $data[$field] = $max > 0 ? mb_substr((string) $a[$field], 0, $max) : (string) $a[$field];
            }
        }
        if (array_key_exists('canonical_url', $a)) { // 3.22 (C13): https://… or a path on the site, '' = the page itself
            $data['canonical_url'] = \Kaleta\Core\CanonicalUrl::clean($a['canonical_url']) ?? throw new \InvalidArgumentException(\Kaleta\Core\CanonicalUrl::REFUSAL);
        }
        if (array_key_exists('kod_hlavicky', $a)) {
            // code that runs on the site is never written through MCP (2.5.1): the parameter stays in the interface (public contract),
            // the administrator sets the code in the page settings in the administration; removing it is harmless, so an empty value clears it
            if (trim((string) $a['kod_hlavicky']) !== '') {
                throw new \DomainException('Code in the head of a page is set only in the administration (page settings), not through a Claude connection.');
            }
            $data['kod_hlavicky'] = null;
        }
        foreach (['uvod', 'text'] as $field) {
            if (isset($data[$field])) {
                // over a limit of Core\HtmlLimits the call is refused: nothing is saved, the error names the parameter and the limit
                $data[$field] = \Kaleta\Core\Html::forUserOrFail($data[$field], $this->app->auth(), $field);
            }
        }
        foreach (['v_menu', 'zobrazit', 'noindex'] as $field) {
            if (array_key_exists($field, $a)) {
                $data[$field] = (int) (bool) $a[$field];
            }
        }
        if ($previous !== null && ($data['zobrazit'] ?? 1) === 0 && (int) $previous['ids'] === $this->app->settings()->int('home_page')) { // 4.1.7: as in the administration
            throw new \DomainException('The home page cannot be hidden. First choose another home page (update_settings → home_page).');
        }
        if ($previous !== null && $previous['zobrazit'] && ($data['zobrazit'] ?? 1) === 0) { // 3.50.1 review: hiding a page with an application form
            \Kaleta\Builder\Publisher::guardRemoval($db->value('SELECT stavba FROM {stranky} WHERE ids = ?', [(int) $previous['ids']]), $this->app, \Kaleta\Builder\Publisher::APPLICATION_FORM_OFF_SITE_REFUSED);
        }
        if (array_key_exists('poradi', $a)) {
            $data['poradi'] = max(0, min(65535, (int) $a['poradi']));
        }
        if (!$this->app->auth()->canPublish()) {
            // without the publish permission: do not change a published page, keep a new one hidden (same as in the administration)
            if ($previous !== null && $previous['zobrazit']) {
                throw new \DomainException('Zveřejněnou stránku smí upravit jen editor nebo správce.');
            }
            unset($data['zobrazit']);
        }
        if (($data['titulek'] ?? $previous['titulek'] ?? '') === '') {
            throw new \InvalidArgumentException('Stránka musí mít název.');
        }
        $siteSettings = $this->app->settings();
        if (array_key_exists('jazyk', $a)) {
            $data['jazyk'] = $this->languageColumn((string) $a['jazyk']);
        }
        $language = $data['jazyk'] ?? (string) ($previous['jazyk'] ?? '');
        if (array_key_exists('preklad_z', $a) || array_key_exists('jazyk', $a)) {
            $data['preklad_z'] = $language === '' ? null
                : ($db->value("SELECT ids FROM {stranky} WHERE ids = ? AND jazyk = '' AND ids <> ? AND smazano IS NULL", [(int) ($a['preklad_z'] ?? $previous['preklad_z'] ?? 0), (int) ($previous['ids'] ?? 0)]) ?: null);
        }
        // parent page: the same language, not the page itself nor its subpage (that would create a loop); the slug is
        // /parent/page
        $parent = null;
        $parentChanged = array_key_exists('nadrazena', $a) || array_key_exists('jazyk', $a);
        if ($parentChanged) {
            $parentId = (int) ($a['nadrazena'] ?? $previous['nadrazena'] ?? 0);
            $parent = $parentId > 0 ? $db->one('SELECT ids, seo_link FROM {stranky} WHERE ids = ? AND ids <> ? AND jazyk = ? AND smazano IS NULL', [$parentId, (int) ($previous['ids'] ?? 0), $language]) : null;
            if ($parentId > 0 && ($parent === null || ($previous !== null && str_starts_with($parent['seo_link'] . '/', $previous['seo_link'] . '/')))) {
                throw new \InvalidArgumentException('Nadřazená stránka musí existovat, mít stejný jazyk a nesmí to být tahle stránka ani její podstránka.');
            }
            $data['nadrazena'] = $parent !== null ? (int) $parent['ids'] : null;
        } elseif ($previous !== null && $previous['nadrazena'] !== null) {
            // 3.33 review M1: a parent in the trash is no parent – the address is never built from it
            $parent = \Kaleta\Core\ImportPath::liveParent($db, (int) $previous['nadrazena']);
        }
        if (array_key_exists('zverejnit_od', $a)) {
            $from = strtotime(str_replace('T', ' ', (string) $a['zverejnit_od'])) ?: null;
            if (!$this->app->auth()->canPublish()) {
                throw new \DomainException('Zveřejnění naplánuje jen editor nebo správce.');
            }
            $data['zverejnit_od'] = $from !== null && $from > time() && !($data['zobrazit'] ?? $previous['zobrazit'] ?? 0) ? date('Y-m-d H:i:s', $from) : null;
            if ($from !== null && $from <= time()) {
                throw new \InvalidArgumentException('Čas zveřejnění už proběhl – zadej budoucí čas, nebo stránku zveřejni parametrem zobrazit.');
            }
        }
        if (!empty($data['zobrazit'])) {
            $data['zverejnit_od'] = null; // a published page no longer waits for the schedule
        } elseif (($data['zverejnit_od'] ?? null) !== null) {
            $data['show_on_publish'] = 0; // a publish date takes over from "show with the first content" (3.5, N35-1)
        }
        $data += self::validityDates($a);
        if ($previous !== null && $previous['zobrazit'] && \Kaleta\Core\Validity::endsEarlier($previous['valid_until'] ?? null, $data['valid_until'] ?? null)) {
            // 3.50.1 review: an earlier "true until" date hides the page the day after it (Core\Validity) – an application form needs the section
            \Kaleta\Builder\Publisher::guardRemoval($db->value('SELECT stavba FROM {stranky} WHERE ids = ?', [(int) $previous['ids']]), $this->app, \Kaleta\Builder\Publisher::APPLICATION_FORM_OFF_SITE_REFUSED);
        }
        // a page with nothing to show yet is not made visible (3.5, Pages::visibility): its first published build or text
        // shows it – the same end state as before, without an empty page on the site and in the navigation in between
        $stored = $previous !== null ? $db->one('SELECT stavba IS NOT NULL AS built, show_on_publish FROM {stranky} WHERE ids = ?', [(int) $previous['ids']]) : null;
        // the kept wish shows the page only when a publisher's own call gives it content and no publish date waits; text from a
        // connection that may not publish never goes live by itself, so it clears the wish like the admin form does (N35-1, N35-2)
        $schedule = array_key_exists('zverejnit_od', $data) ? $data['zverejnit_od'] : ($previous['zverejnit_od'] ?? null); // null = cancelled now
        $waits = !empty($stored['show_on_publish']) && !isset($data['show_on_publish']) && $schedule === null;
        if (!$this->app->auth()->canPublish()) {
            if ($waits && array_key_exists('text', $data)) {
                $data['show_on_publish'] = 0;
            }
        } elseif (array_key_exists('zobrazit', $data) || ($waits && array_key_exists('text', $data))) {
            $data = Pages::visibility((bool) ($data['zobrazit'] ?? true), (bool) ($previous['zobrazit'] ?? false),
                Pages::hasContent(['stavba' => !empty($stored['built']) ? '1' : null, 'text' => $data['text'] ?? $previous['text'] ?? ''])) + $data;
        }
        if (array_key_exists('adresa', $a) || $previous === null || $parentChanged) {
            $base = ($a['adresa'] ?? '') !== '' ? basename(str_replace('\\', '/', (string) $a['adresa']))
                : ($previous !== null ? basename((string) $previous['seo_link']) : $data['titulek']);
            // 3.33 (M3): an imported nested page whose old parent never came over keeps its directory – unless the call removes a parent
            $prefix = $parent !== null ? $parent['seo_link'] . '/' : ($parentChanged ? '' : \Kaleta\Core\ImportPath::keptPrefix($previous, $db));
            $seo = $prefix . slugify($base, max(20, 118 - strlen($prefix)));
            if ($parent === null && $seo !== ($previous['seo_link'] ?? null) && Routes::slugReserved($seo, $db)) {
                throw new \InvalidArgumentException('Adresu „' . $seo . '“ používá systém, zvol jinou.');
            }
            if (\Kaleta\Core\Slug::taken($db, 'stranky', $seo, $language, (int) ($previous['ids'] ?? 0))) {
                throw new \InvalidArgumentException('Stránka s adresou „' . $seo . '“ už existuje.');
            }
            $data['seo_link'] = $seo;
        }
        $data += Clock::edited($this->app->auth()->id()); // when and who (3.20, C11)
        if ($previous === null) {
            if (!empty($a['kopie_stavby'])) {
                // a translation starts with a copy of the original's build (the draft, otherwise the published one) – the
                // texts are then changed by stavba_uprav by id
                $original = ($data['preklad_z'] ?? null) !== null ? $db->one('SELECT stavba, stavba_koncept FROM {stranky} WHERE ids = ?', [$data['preklad_z']]) : null;
                if ($original === null) {
                    throw new \InvalidArgumentException('Kopie stavby potřebuje preklad_z – ID stránky ve výchozím jazyce, a jazyk překladu.');
                }
                $data['stavba_koncept'] = $original['stavba_koncept'] ?? $original['stavba'];
            }
            $id = $db->insert('stranky', $data + ['text' => '', 'zobrazit' => 0, 'v_menu' => 0]);
            \Kaleta\Core\Slug::fromId($db, 'stranky', $id); // a title with nothing to transliterate: page-<id>, not n-a
            \Kaleta\Core\SearchIndex::page($db, $id); // 3.53 (A4): found by search_site in the same session
            if (!empty($data['v_menu'])) {
                \Kaleta\Core\Menu::setPage($db, $id, $language, true);
            }
        } else {
            $id = (int) $previous['ids'];
            if (($data['titulek'] ?? $previous['titulek']) !== $previous['titulek'] || (string) ($data['text'] ?? $previous['text']) !== (string) $previous['text']) {
                \Kaleta\Builder\Publisher::textVersion($db, $id, $this->app->auth()->id(), $previous['titulek'], (string) $previous['text']); // the previous version into the history
            }
            $db->update('stranky', $data, ['ids' => $id]);
            \Kaleta\Core\SearchIndex::page($db, $id); // 3.53 (A4)
            if (array_key_exists('v_menu', $data)) {
                \Kaleta\Core\Menu::setPage($db, $id, $language, (bool) $data['v_menu']); // 4.1.7: a menu put together in the menu editor too
            }
            if (isset($data['seo_link']) && $data['seo_link'] !== $previous['seo_link']) {
                Pages::move($db, $previous['seo_link'], $data['seo_link'], (bool) $previous['zobrazit'], $language);
            }
        }
        $saved = $this->page($id);
        $waiting = (bool) $db->value('SELECT show_on_publish FROM {stranky} WHERE ids = ?', [$id]);

        return ['id' => $id, 'stav' => $saved['zobrazit'] ? 'zveřejněná' : ($saved['zverejnit_od'] !== null ? 'skrytá, zveřejní se ' . substr((string) $saved['zverejnit_od'], 0, 16)
            : ($waiting ? 'skrytá, zveřejní se s obsahem' : 'skrytá'))]
            + self::validityOutput($saved) + ['adresa' => $this->app->request->origin() . $this->app->url(($saved['jazyk'] !== '' ? $saved['jazyk'] . '/' : '') . $saved['seo_link']),
            'uprava_v_administraci' => $this->app->request->origin() . $this->app->url('admin.php?module=pages&action=edit&id=' . $id)];
    }

    /** @return array<string, mixed> */
    private function page(int $id): array
    {
        $page = $this->app->db()->one('SELECT ids, titulek, seo_link, popis, seo_titulek, obrazek, noindex, canonical_url, text, zobrazit, zverejnit_od, v_menu, poradi, jazyk, preklad_z, nadrazena, valid_until, review_by FROM {stranky} WHERE ids = ? AND smazano IS NULL', [$id]);
        if ($page === null) {
            throw new \InvalidArgumentException('Stránka neexistuje. Použij nástroj seznam_stranek.');
        }

        return $page;
    }

    /**
     * True until and review by (2.10) from the parameters of a save tool: only what was sent changes; an empty string
     * clears the date, anything else must be a YYYY-MM-DD date.
     *
     * @param array<string, mixed> $a
     * @return array{valid_until?: ?string, review_by?: ?string}
     */
    private static function validityDates(array $a): array
    {
        $out = [];
        foreach (['valid_until', 'review_by'] as $key) {
            if (!array_key_exists($key, $a)) {
                continue;
            }
            $value = is_string($a[$key]) ? trim($a[$key]) : $a[$key];
            if ($value !== '' && $value !== null && !\Kaleta\Core\Validity::isDate($value)) {
                throw new \InvalidArgumentException($key . ' must be a date YYYY-MM-DD, or an empty string to clear it.');
            }
            $out[$key] = \Kaleta\Core\Validity::date($value);
        }

        return $out;
    }

    /** The two dates in a tool result – only when set (the output leaves default values out). @param array<string, mixed> $row */
    private static function validityOutput(array $row): array
    {
        return array_filter(['valid_until' => $row['valid_until'] ?? null, 'review_by' => $row['review_by'] ?? null], fn (mixed $v): bool => $v !== null);
    }

    /** Sanitizes and saves the draft (and publishes it if asked); returns what the model needs for further work. */
    private function saveBuild(array $target, array $input, bool $publish, bool $restore = false): array
    {
        $this->mayPublish(['publikovat' => $publish]);
        $db = $this->app->db();
        $before = $target['koncept'] ?? $target['stavba'];
        [$build, $errors, $dropped] = Build::sanitize($input, $this->app->auth()->canWriteCode(), Build::fromJson($before), \Kaleta\Builder\Publisher::everyFormIsApplication($this->app, $target['radek']));
        $r = $target['radek'];
        if ($target['druh'] === 'stranka') {
            $db->update('stranky', ['stavba_koncept' => Build::toJson($build)], ['ids' => $r['ids']]);
            \Kaleta\Core\DraftAttribution::record($this->app, (int) $r['ids'], (string) $r['titulek']); // 3.24 (N-U6): "Draft by Jana via Claude"
        } elseif ($target['druh'] === 'kolekce') {
            \Kaleta\Builder\Collections::writeTemplate($db, $r, ['stavba_koncept' => Build::toJson($build)]);
            $target['koncept'] = Build::toJson($build);
        } elseif ($target['druh'] === 'popup') {
            $db->update('popupy', ['stavba_koncept' => Build::toJson($build)], ['idpp' => $r['idpp']]);
        } elseif ($target['druh'] === 'komponenta') {
            $db->update('komponenty', ['stavba_koncept' => Build::toJson($build)], ['idm' => $r['idm']]);
        } else {
            $this->createSitePart($r);
            $db->update('casti', ['stavba_koncept' => Build::toJson($build)], ['typ' => $r['typ'], 'jazyk' => $r['jazyk'], 'varianta' => $r['varianta']]);
        }
        // 3.25 (U17): draft history, marked as Claude's – a restore keeps the draft it replaces first
        \Kaleta\Builder\DraftHistory::record($this->app, $target['revize'], Build::toJson($build), $before, $restore);
        if ($publish) {
            $this->publishTarget($target);
        }
        $params = match ($target['druh']) {
            'stranka' => 'module=pages&action=builder&id=' . (int) $r['ids'],
            'kolekce' => 'module=collections&action=builder&id=' . (int) $r['idk'] . ($r['sablona_jazyk'] !== '' ? '&language=' . $r['sablona_jazyk'] : '') . (($r['sablona_druh'] ?? '') === 'kategorie' ? '&template=kategorie' : ''),
            'popup' => 'module=popups&action=builder&id=' . (int) $r['idpp'],
            'komponenta' => 'module=components&action=builder&id=' . (int) $r['idm'],
            default => 'module=parts&action=builder&type=' . $r['typ'] . '&language=' . $r['jazyk'],
        };

        return $this->describeTarget($target) + ['stav' => $publish ? 'publikováno' : 'koncept – na webu se ukáže po publikování', 'prvku' => $this->countElements($build['deti']),
            'chyby' => $errors, 'nahled' => $publish ? $this->targetUrl($target) : $this->targetPreviewUrl($target, 60),
            'stavitel' => $this->app->request->origin() . $this->app->url('admin.php?' . $params)] + ($publish ? $this->stillHidden($target) : []) + $this->checkTarget($target, $build)
            // 3.56 (C1): what the sanitizer removed without refusing it; a value may echo imported text (a restored version, a library section)
            + (($removed = \Kaleta\Builder\Dropped::result($dropped)) !== [] ? $removed + Untrusted::mark(['dropped']) : []);
    }

    /**
     * Check before publishing as in the builder (sample content, buttons without a link, images without alt text, the
     * page's heading outline); nothing when there are no findings.
     */
    private function checkTarget(array $target, array $build): array
    {
        // an item template checks its {{fields}} against its collection; a category template has other placeholders
        $collection = $target['druh'] === 'kolekce' && ($target['radek']['sablona_druh'] ?? '') !== 'kategorie'
            ? \Kaleta\Builder\Collections::byId($this->app->db(), (int) $target['radek']['idk']) : null;
        $news = $target['druh'] === 'cast' && $target['radek']['typ'] === 'novinka';
        // 3.56 (D2): the item of a category template is the category, of a component its properties; a page, a part or a pop-up has none
        $placeKeys = match (true) {
            $target['druh'] === 'kolekce' && ($target['radek']['sablona_druh'] ?? '') === 'kategorie' => array_keys(\Kaleta\Builder\CollectionCategories::sample()),
            $target['druh'] === 'komponenta' => array_column(\Kaleta\Builder\Components::byId($this->app->db(), (int) $target['radek']['idm'])['vlastnosti'] ?? [], 'klic'),
            $news && \Kaleta\Builder\NewsWrapper::isUsed($build) => \Kaleta\Builder\NewsWrapper::keys(), // 4.0.7
            default => null,
        };
        // 3.11 (UX310-1): sample content of a starter site or a template first – placeholders and sample texts to replace
        // 4.0.1: a form that notifies nobody comes before everything else – the list is cut to Check::MAX
        // 4.1.0: a Pre-order element before the feature is ready is an empty spot on the site – Claude cannot set it up
        $findings = array_slice([...\Kaleta\Builder\Check::formRecipients($build, $this->app->settings()->get('site_email')), ...\Kaleta\Builder\Check::preorders($this->app, $build, is_string($target['radek']['jazyk'] ?? null) ? $target['radek']['jazyk'] : ''), ...\Kaleta\Builder\Check::bookings($this->app, $build),
            ...($news ? \Kaleta\Builder\Check::newsWrapper($build) : []),
            ...($target['druh'] !== 'kolekce' ? \Kaleta\Builder\SampleContent::findings($build) : []),
            ...\Kaleta\Builder\Check::builds($build, $target['druh'] === 'stranka'),
            ...\Kaleta\Builder\Check::collections($this->app->db(), $build, $collection, \Kaleta\Builder\Check::MAX, $placeKeys),
            ...\Kaleta\Builder\Check::formLimits($build, \Kaleta\Core\Files::limit(), \Kaleta\Core\Files::postLimit()),
            ...($target['druh'] === 'komponenta' ? \Kaleta\Builder\Check::componentAnchors($build) : []), ...\Kaleta\Builder\Check::emptyLabels($this->app->db(), $build, $collection)], 0, \Kaleta\Builder\Check::MAX); // 3.47

        return $findings === [] ? [] : ['kontrola' => $findings];
    }

    /**
     * Signed link to the target's draft (valid only for this target and for a limited time). With $comments the key allows
     * comments on the draft (2.15, Core\DraftComments) – page drafts only, the other targets have no comment widget.
     */
    private function targetPreviewUrl(array $target, int $minutes, bool $comments = false): string
    {
        $r = $target['radek'];
        if ($target['druh'] === 'komponenta') {
            return $this->targetUrl($target); // the component canvas: for a signed-in administrator only
        }
        $signature = match ($target['druh']) {
            'stranka' => 'stranka:' . (int) $r['ids'],
            'kolekce' => \Kaleta\Builder\Collections::templateKey($r),
            'popup' => 'popup:' . (int) $r['idpp'],
            default => 'cast:' . $r['typ'] . ':' . $r['jazyk'] . ($r['varianta'] !== '' ? ':' . $r['varianta'] : ''), // a link to the header would not show the variant's draft
        };
        $key = \Kaleta\Core\Preview::key($this->app->db(), $this->app->settings(), $signature, $minutes, $comments && $target['druh'] === 'stranka');
        if ($target['druh'] === 'popup') {
            return $this->targetUrl($target) . '?build=koncept&preview_key=' . $key;
        }

        $variant = $target['druh'] === 'cast' && $r['varianta'] !== '' ? 'variant=' . rawurlencode($r['varianta']) . '&' : '';

        return $this->targetUrl($target, true) . '?' . ($target['druh'] === 'cast' ? 'part=' . $r['typ'] . '&' : '') . $variant . 'build=koncept&preview_key=' . $key;
    }

    /**
     * Public URL where the target is visible (for a site part the home page, news item detail, listing, 404; for a
     * collection the first item).
     */
    private function targetUrl(array $target, bool $draft = false): string
    {
        $r = $target['radek'];
        if ($target['druh'] === 'popup') {
            return $this->app->request->origin() . $this->app->url('_popup/' . (int) $r['idpp']); // the popup draft over an empty site page
        }
        if ($target['druh'] === 'komponenta') {
            return $this->app->request->origin() . $this->app->url('_komponenta/' . (int) $r['idm']);
        }
        if ($target['druh'] === 'kolekce' && ($r['sablona_druh'] ?? '') === 'kategorie') {
            // 3.7: the category template on the first top-level category of its language, without one on sample values
            $language = $r['sablona_jazyk'];
            $first = array_values(array_filter(\Kaleta\Builder\CollectionCategories::tree($this->app->db(), (int) $r['idk'], $language), fn (array $c): bool => $c['parent_id'] === null))[0] ?? null;

            return $this->app->request->origin() . $this->app->url(($language !== '' ? $language . '/' : '') . $r['seo_link'] . '/' . ($first !== null ? $first['slug'] : '_kategorie'));
        }
        if ($target['druh'] === 'kolekce') {
            $language = $r['sablona_jazyk'];
            $item = $this->app->db()->value('SELECT seo_link FROM {kolekce_polozky} WHERE idk = ? AND jazyk = ? AND smazano IS NULL ORDER BY zobrazit DESC, poradi, idp LIMIT 1', [$r['idk'], $language]);

            return $this->app->request->origin() . $this->app->url(($language !== '' ? $language . '/' : '') . $r['seo_link'] . '/' . ($item ?? '_ukazka'));
        }
        if ($target['druh'] === 'stranka') {
            $home = $this->app->settings()->int('home_page') === (int) $r['ids'];
            $path = $home ? '' : $r['seo_link'];
        } elseif ($r['varianta'] !== '') {
            // the variant is shown on the first page it applies to
            $ids = (int) ((json_decode((string) $r['stranky'], true) ?: [])[0] ?? 0);
            $path = (string) $this->app->db()->value('SELECT seo_link FROM {stranky} WHERE ids = ?', [$ids]);
        } else {
            $path = match ($r['typ']) {
                'novinka' => \Kaleta\Builder\NewsWrapper::previewPath($this->app->db(), (string) $r['jazyk'], $draft), // 4.0.7: the list does not show the wrapper
                'vypis' => 'novinky',
                'nenalezeno' => 'tahle-stranka-neexistuje',
                default => '',
            };
        }

        return $this->app->request->origin() . $this->app->url(($r['jazyk'] !== '' ? $r['jazyk'] . '/' : '') . $path);
    }


    /** Media file for MCP output: URL for the build (media/…), dimensions and whether it is an image. */
    private function medium(array $o): array
    {
        return ['id' => (int) $o['ido'], 'nazev' => $o['nazev'], 'adresa' => $o['obr_poloha'], 'url' => $this->app->request->origin() . $this->app->url($o['obr_poloha']),
            'obrazek' => $o['nahl_poloha'] !== '', 'rozmery' => $o['nahl_poloha'] !== '' ? $o['obr_width'] . '×' . $o['obr_height'] : null]
            + (($o['staged_at'] ?? null) !== null ? ['staged' => true] : []) // 3.15: waiting for approval (Core\MediaStaging)
            + (\Kaleta\Builder\Style::focalValue($o['ohnisko'] ?? null) !== null ? ['focal_point' => $o['ohnisko']] : []); // 3.58 (A4): only when set
    }


    /** @return array<string, mixed> */
    private function uploadFile(array $a): array
    {
        $displayName = basename(str_replace('\\', '/', trim((string) ($a['nazev'] ?? ''))));
        $extension = strtolower(pathinfo($displayName, PATHINFO_EXTENSION));
        if ($extension === '') {
            throw new \InvalidArgumentException('Název souboru musí mít příponu (např. foto.jpg, logo.svg, pismo.woff2).');
        }
        if (is_string($a['url'] ?? null) && $a['url'] !== '') {
            if (!\Kaleta\Mcp\Catalog::mayFetch($this->app->auth()->connection())) {
                throw new \DomainException(\Kaleta\Mcp\Catalog::FETCH_REFUSAL); // 3.35 (N104): only a full connection downloads
            }
            $url = trim($a['url']);
            if (!str_starts_with(strtolower($url), 'https://')) {
                throw new \InvalidArgumentException('Stahovat jde jen z https adresy.');
            }
            try {
                // the "old site" of the downloader is the address itself, so its domain rule only keeps redirects on the host
                // Claude named (S5, documented in 3.15): what protects the site is https only, a public address and the
                // connection pinned to it on every hop, and the size and time limits
                $content = (new \Kaleta\Core\ImageDownloader($url))->download($url, false);
            } catch (\RuntimeException $e) {
                throw new \InvalidArgumentException('Soubor se nepodařilo stáhnout: ' . $e->getMessage());
            }
        } else {
            $content = base64_decode(preg_replace('#^data:[^,]*,#', '', (string) ($a['data'] ?? '')) ?? '', true);
            if ($content === false || $content === '') {
                throw new \InvalidArgumentException('Chybí data souboru v base64 (parametr data), nebo url.');
            }
        }
        if (strlen($content) > self::MAX_UPLOAD) {
            throw new \InvalidArgumentException('Soubor je větší než ' . (self::MAX_UPLOAD >> 20) . ' MB.');
        }
        if ($extension === 'xml') {
            return $this->uploadWordpressExport($content, $displayName); // 3.6: never into Media – kept privately for import_wordpress
        }
        // 3.15 (N10): from a connection limited to drafts the file waits outside the web root until it is approved
        $staged = \Kaleta\Core\MediaStaging::appliesTo($this->app->auth());
        $temporary = tempnam(sys_get_temp_dir(), 'kaleta-mcp-');
        file_put_contents($temporary, $content);
        try {
            $data = match (true) {
                $extension === 'svg' => Media::saveSvgContent($content, $displayName, $staged),
                \Kaleta\Core\Files::isAttachment($displayName) => \Kaleta\Core\Files::saveFile($temporary, $displayName, $staged),
                default => \Kaleta\Core\Images::saveFile($temporary, $displayName, $staged),
            };
        } catch (\RuntimeException $e) {
            throw new \InvalidArgumentException($e->getMessage());
        } finally {
            @unlink($temporary);
        }
        if (is_string($a['popis'] ?? null) && trim($a['popis']) !== '') {
            $data['nazev'] = mb_substr(trim($a['popis']), 0, 150);
        }
        $now = date('Y-m-d H:i:s');
        $data['ido'] = $this->app->db()->insert('media', $data + ['vlastnik' => $this->app->auth()->id(), 'sekce' => null, 'datum' => $now, 'staged_at' => $staged ? $now : null]);

        return $this->medium($data + ['staged_at' => $staged ? $now : null]) + ['pouziti' => match (true) {
            $extension === 'woff2' || $extension === 'woff' => 'uprav_design_system {"ds":{"vlastni_pisma":[{"nazev":"…","soubor":"' . $data['obr_poloha'] . '"}],"pismo_titulky":"vlastni-1"}}',
            $data['nahl_poloha'] !== '' => 'prvek obrazek {"src":"' . $data['obr_poloha'] . '"} nebo styl obrazek_pozadi',
            default => 'odkaz na soubor: /' . $data['obr_poloha'],
        }, 'usage' => match (true) { // 4.2.0: the same in the English vocabulary
            $extension === 'woff2' || $extension === 'woff' => 'update_design_system {"design":{"vlastni_pisma":[{"nazev":"…","soubor":"' . $data['obr_poloha'] . '"}],"pismo_titulky":"vlastni-1"}}',
            $data['nahl_poloha'] !== '' => 'the image element with content {"src":"' . $data['obr_poloha'] . '"}, or the background_image style',
            default => 'a link to the file: /' . $data['obr_poloha'],
        }] + ($staged ? ['note' => self::STAGED_NOTE] : []);
    }

    /** @return array<string, mixed> */
    /** A free collection slug: not a system path, a language code or the slug of another collection. */
    private function availableCollectionSlug(string $given, int $idk): string
    {
        $seo = slugify($given, 110);
        if ($idk > 0 && $seo !== '' && $this->app->db()->value('SELECT 1 FROM {kolekce} WHERE idk = ? AND seo_link = ?', [$idk, $seo]) !== null) {
            return $seo; // an unchanged slug stays, also one a later release reserved (3.7)
        }
        if ($seo === '' || in_array($seo, Routes::RESERVED_SLUGS, true) || isset(Language::AVAILABLE[$seo]) || \Kaleta\Core\Routes::isNewsSlug($seo, $this->app->db())
            || $this->app->db()->value('SELECT idk FROM {kolekce} WHERE seo_link = ? AND idk <> ?', [$seo, $idk]) !== null) {
            throw new \InvalidArgumentException('Adresu „' . $seo . '“ už používá systém nebo jiná kolekce.');
        }

        return $seo;
    }

    /** @return array<string, mixed> news item the user has access to */
    private function newsItem(int $id): array
    {
        $newsItem = $this->app->db()->one('SELECT * FROM {novinky} WHERE idc = ? AND smazano IS NULL', [$id]);
        $authors = $this->app->auth()->managedAuthors();
        if ($newsItem === null || ($authors !== null && !in_array((int) $newsItem['autor'], $authors, true))) {
            throw new \InvalidArgumentException('Novinka neexistuje nebo k ní uživatel nemá přístup.');
        }

        return $newsItem;
    }

}
