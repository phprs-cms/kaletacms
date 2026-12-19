<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Export of the whole site into one archive – so that the content never stays locked in Kaleta.
 *
 * The archive storage/zalohy/export-YYYYMMDD-HHMMSS.zip contains obsah.json (pages, categories, tags, news, redirects,
 * the media library and public settings), README.txt describing the format and the folder media/.
 *
 * What is NEVER in the export: passwords, API keys, tokens, SMTP and FTP details, admin user accounts.
 * That is why settings are picked from an allowlist (the flag export of Settings::DECLARATIONS), not by exclusion.
 * It is not a backup for restoring Kaleta (the database backup is that), but a portable open format.
 *
 * The format of obsah.json is versioned (Core\ExportFormat): 4.0 writes format 3 – an English header (with the site's
 * time zone) and English table keys, the column names as keys; format 2 (Czech header and table keys, 1.8–3.61) only on
 * request (create(…, 2)). SiteImport reads both.
 */
final class SiteExport
{
    /** Upper limit of the media size in the archive; above it (or when disk space is short) the export is created without media. */
    public const int MAX_MEDIA = 1024 * 1024 * 1024;
    private const int KEEP = 3;

    /** Version of obsah.json written by default: 3 (4.0, English header and table keys) – see Core\ExportFormat. */
    public const int FORMAT_VERSION = ExportFormat::DEFAULT;

    /** News item columns that are only operational (search index, link check…) and do not belong in the export. */
    private const array EXCLUDED_ARTICLE_COLUMNS = ['hledani', 'odkazy_cas', 'oznameno', 'autor', 'autor_jmeno'];

    /**
     * Page columns never in the export: derived data (3.53: the search text, made again on the receiving site), the hash of
     * the page password and the code in the head of the page (4.1.5).
     */
    public const array EXCLUDED_PAGE_COLUMNS = ['hledani', 'heslo_hash', 'kod_hlavicky'];

    /**
     * @param int $format the version of obsah.json: FORMAT_VERSION (3), or 2 with the Czech header and table keys of 1.8–3.61 (ExportFormat)
     * @return array{soubor:string, media:bool, duvod:string} name of the created file; media = false when it contains only data (duvod says why)
     * @throws \RuntimeException
     */
    public static function create(Db $db, Settings $settings, int $format = self::FORMAT_VERSION): array
    {
        if ($format < ExportFormat::OLDEST || $format > ExportFormat::NEWEST) {
            throw new \InvalidArgumentException('Unknown export format ' . $format);
        }
        if (!is_dir(Backup::FOLDER) && !mkdir(Backup::FOLDER, 0775, true)) {
            throw new \RuntimeException('The folder storage/zalohy cannot be created - check the write permissions.');
        }
        @set_time_limit(300);
        // 3.41 (N120): a random part, like the backups have – on a server that does not refuse storage/ (nginx or Caddy
        // without the example rules) a name made of the date and time alone could be guessed
        $base = Backup::FOLDER . '/export-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6));
        $json = $base . '.json';
        self::writeContent($db, $json, $format);
        if (!class_exists(\ZipArchive::class)) {
            self::cleanUp();

            return ['soubor' => basename($json), 'media' => false, 'duvod' => 'The PHP zip extension is missing on the server, so the export contains data only (JSON). Download the media/ folder over FTP.'];
        }

        $files = self::mediaFiles();
        $size = array_sum($files);
        $freeSpace = @disk_free_space(Backup::FOLDER);
        $reason = match (true) {
            $size > self::MAX_MEDIA => 'The media exceed 1 GB, so the export contains data only (JSON). Download the media/ folder over FTP.',
            $freeSpace !== false && $size * 1.1 + (int) filesize($json) > $freeSpace => 'There is not enough disk space for an archive with media, so the export contains data only (JSON). Download the media/ folder over FTP.',
            default => '',
        };
        $zip = new \ZipArchive();
        if ($zip->open($base . '.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('The archive could not be created – check write permissions for storage/zalohy.');
        }
        $zip->addFile($json, 'obsah.json');
        $zip->addFromString('README.txt', self::readme($reason === '', $format));
        if ($reason === '') {
            // file by file; images are already compressed, so they are only stored (CM_STORE) – the archive is then done quickly
            foreach (array_keys($files) as $path) {
                $zip->addFile(KALETA_ROOT . '/' . $path, $path);
                $zip->setCompressionName($path, \ZipArchive::CM_STORE);
            }
        }
        if (!$zip->close()) {
            @unlink($base . '.zip');
            throw new \RuntimeException('The archive could not be finished – the disk is probably full.');
        }
        unlink($json);
        self::cleanUp();

        return ['soubor' => basename($base) . '.zip', 'media' => $reason === '', 'duvod' => $reason];
    }

    /** @return list<array{soubor:string, velikost:int, cas:int}> newest on top */
    public static function listAll(): array
    {
        $exports = [];
        foreach (glob(Backup::FOLDER . '/export-*') ?: [] as $path) {
            if (self::path(basename($path)) !== null) {
                $exports[] = ['soubor' => basename($path), 'velikost' => (int) filesize($path), 'cas' => (int) filemtime($path)];
            }
        }
        usort($exports, fn (array $a, array $b): int => [$b['cas'], $b['soubor']] <=> [$a['cas'], $a['soubor']]); // T4: two files of one second in a fixed order

        return $exports;
    }

    /** Path to an existing export by the name from the URL; null = invalid name. */
    public static function path(string $file): ?string
    {
        return preg_match('/^export-\d{8}-\d{6}(-[a-f0-9]{12})?\.(zip|json)$/D', $file) && is_file(Backup::FOLDER . '/' . $file) ? Backup::FOLDER . '/' . $file : null;
    }

    /* ---------- obsah.json ---------- */

    /** Written straight into the file and row by row from the database – so even a site with tens of thousands of articles need not fit in memory. */
    private static function writeContent(Db $db, string $path, int $format): void
    {
        $f = fopen($path, 'wb');
        if ($f === false) {
            throw new \RuntimeException('Cannot write to storage/zalohy – check write permissions.');
        }
        // the header on the first line (SiteImport reads it alone), each table after it: its key, then one row per line;
        // format 3 names the zone of the wall time every date of the export is written in (App::applyTimezone set it)
        $header = ExportFormat::headerOut(['format' => 'kaleta-export', 'verze_formatu' => $format, 'kaleta' => KALETA_VERSION, 'vytvoreno' => date('c'), 'nastaveni' => self::settings($db)]
            + ($format >= 3 ? ['time_zone' => date_default_timezone_get()] : []), $format);
        fwrite($f, substr(self::json($header), 0, -1));

        $authors = "(SELECT NULLIF(u.jmeno, '') FROM {uzivatele} u WHERE u.idu = c.autor) AS autor_jmeno";
        self::fields($f, $format, 'stranky', self::pages($db)); // the trash is not exported
        self::fields($f, $format, 'kategorie', self::streamRows($db, 'SELECT idt, nazev, seo_link, popis, hodnost, jazyk, preklad_z FROM {kategorie} WHERE idt > ? ORDER BY idt LIMIT 500', 'idt'));
        self::fields($f, $format, 'stitky', self::streamRows($db, 'SELECT ids, nazev, seo_link, jazyk, popis, obrazek FROM {stitky} WHERE ids > ? ORDER BY ids LIMIT 500', 'ids'));
        self::fields($f, $format, 'novinky', self::articles($db, $authors));
        self::fields($f, $format, 'presmerovani', self::streamRows($db, 'SELECT idp, z_adresy, na_adresu, typ, auto_score FROM {presmerovani} WHERE idp > ? ORDER BY idp LIMIT 1000', 'idp'));
        // builder: shared classes, site parts (header, footer, wrappers) and collections; not enquiries – they are visitors' personal data
        self::fields($f, $format, 'tridy', $db->all('SELECT nazev, styl, css FROM {tridy} ORDER BY nazev'));
        // the drafts go along (stavba_koncept): a site moved in the middle of a redesign keeps its unfinished work
        self::fields($f, $format, 'casti', $db->all('SELECT typ, jazyk, varianta, nazev, stranky, pravidla, stavba, stavba_koncept FROM {casti} WHERE stavba IS NOT NULL OR stavba_koncept IS NOT NULL ORDER BY typ, jazyk, varianta'));
        // components ("komponenta" elements refer to them by number) and the library's own sections
        self::fields($f, $format, 'komponenty', $db->all('SELECT idm, nazev, vlastnosti, stavba, stavba_koncept, kit_key FROM {komponenty} ORDER BY idm'));
        self::fields($f, $format, 'sekce', $db->all('SELECT idx, nazev, prvek, kit_key FROM {sekce} ORDER BY idx'));
        self::fields($f, $format, 'menu', $db->all('SELECT umisteni, jazyk, polozky FROM {menu} ORDER BY umisteni, jazyk'));
        self::fields($f, $format, 'kolekce', $db->all('SELECT idk, nazev, seo_link, pole, detail, admin_menu, icon, hidden_redirect, preset, schema_org, stavba, stavba_koncept FROM {kolekce} ORDER BY idk'));
        self::fields($f, $format, 'kolekce_sablony', $db->all('SELECT idk, jazyk, stavba, stavba_koncept FROM {kolekce_sablony} WHERE stavba IS NOT NULL OR stavba_koncept IS NOT NULL ORDER BY idk, jazyk'));
        // popups with rules and the published build; not the counters (they are only this site's statistics)
        self::fields($f, $format, 'popupy', $db->all('SELECT idpp, nazev, adresa, typ, spoustec, hodnota, pravidla, cetnost, dni, aktivni, poradi, valid_until, review_by, stavba, stavba_koncept FROM {popupy} ORDER BY idpp'));
        self::fields($f, $format, 'kolekce_polozky', self::streamRows($db, 'SELECT idp, idk, nazev, seo_link, data, seo_titulek, popis, obrazek, noindex, canonical_url, poradi, zobrazit, zverejnit_od, valid_until, review_by, jazyk, datum FROM {kolekce_polozky} WHERE idp > ? AND smazano IS NULL ORDER BY idp LIMIT 500', 'idp'));
        // collection categories (3.7): the tree (parents first), their texts per language, the category templates and which items are in them
        self::fields($f, $format, 'collection_categories', $db->all('SELECT id, idk, parent_id, image, sort_order, visible FROM {collection_categories} ORDER BY parent_id IS NOT NULL, id'));
        self::fields($f, $format, 'collection_category_texts', $db->all('SELECT category_id, language, idk, name, slug, description, seo_title, seo_description FROM {collection_category_texts} ORDER BY category_id, language'));
        self::fields($f, $format, 'collection_category_templates', $db->all('SELECT idk, jazyk, stavba, stavba_koncept FROM {collection_category_templates} WHERE stavba IS NOT NULL OR stavba_koncept IS NOT NULL ORDER BY idk, jazyk'));
        self::fields($f, $format, 'collection_item_categories', $db->all('SELECT ic.idp, ic.category_id FROM {collection_item_categories} ic JOIN {kolekce_polozky} p ON p.idp = ic.idp WHERE p.smazano IS NULL ORDER BY ic.idp, ic.category_id'));
        // the previous files of documents (2.11) go along – they are content, kept for good; download counts are only this site's statistics
        self::fields($f, $format, 'document_versions', self::streamRows($db, 'SELECT id, idp, file, version, replaced_at, replaced_by FROM {document_versions} WHERE id > ? ORDER BY id LIMIT 1000', 'id'));
        self::fields($f, $format, 'media_slozky', $db->all('SELECT ids, nazev FROM {media_slozky} ORDER BY ids'));
        self::fields($f, $format, 'media', self::streamRows($db, 'SELECT ido, sekce, nazev, popis, autor, obr_poloha, obr_width, obr_height, obr_vel, nahl_poloha, nahl_width, nahl_height, barva, ohnisko, datum FROM {media} WHERE staged_at IS NULL AND ido > ? ORDER BY ido LIMIT 500', 'ido')); // a file waiting for approval (3.15) is not part of the site yet
        // the business (2.10): facts and exceptions to the opening hours – the week itself is in the settings (company_hours)
        self::fields($f, $format, 'facts', $db->all('SELECT fact_key, language, label, type, value, schema_prop, source FROM {facts} ORDER BY fact_key, language'));
        self::fields($f, $format, 'hours_exceptions', $db->all('SELECT date_from, date_to, closed, hours, note, notice_days FROM {hours_exceptions} WHERE date_to >= ? AND proposed = 0 ORDER BY date_from', [Clock::today()]));
        // online booking (3.0, Core\Booking): the set-up goes along – the bookings themselves are personal data and stay
        self::fields($f, $format, 'booking_services', $db->all('SELECT id, name, duration_min, buffer_min, price_text, description, active, requires_confirmation, sort_order FROM {booking_services} ORDER BY id'));
        self::fields($f, $format, 'booking_staff', $db->all('SELECT id, name, email, active, sort_order FROM {booking_staff} ORDER BY id'));
        self::fields($f, $format, 'booking_staff_services', $db->all('SELECT staff_id, service_id FROM {booking_staff_services} ORDER BY staff_id, service_id'));
        self::fields($f, $format, 'booking_hours', $db->all('SELECT staff_id, service_id, weekday, time_from, time_to FROM {booking_hours} ORDER BY staff_id, service_id, weekday, time_from'));
        self::fields($f, $format, 'booking_off', $db->all('SELECT staff_id, off_from, off_to, note FROM {booking_off} WHERE off_to >= ? ORDER BY off_from', [Clock::now()]));
        self::fields($f, $format, 'blueprints', $db->all('SELECT bkey, nazev, manifest FROM {blueprints} ORDER BY applied_at'));
        // the agent notebook (2.15, Core\Notebook): what the next person working on the site should know moves with it
        self::fields($f, $format, 'notebook', $db->all('SELECT id, topic, title, text, pinned, author, via, access, created_at, updated_at FROM {notebook} ORDER BY id'));
        // the audit trail of official notice boards (2.11, Core\Notices) moves with the notices it belongs to
        self::fields($f, $format, 'notice_log', self::streamRows($db, 'SELECT id, idp, action, `at`, `by`, fields FROM {notice_log} WHERE id > ? ORDER BY id LIMIT 1000', 'id'));
        // deliberately not here: whistleblowing cases and messages (2.14, Core\Whistleblowing) – reports to a company are not
        // content of its site and are read only by the chosen readers; they stay encrypted in the database they were sent to;
        // nor the requests to Claude (2.15, Core\Requests) – the team's work list, not content (their attachments are Media and go along);
        // nor the scheduled Claude runs (2.17, Core\AgentSchedules) – a routine in Claude is set up per site and the run history belongs to it
        // nor the customer records (3.28, Core\Contacts: ka_contacts, ka_companies, ka_contact_activities) – personal data, like the enquiries
        // nor the deals of the pipeline (3.31, Core\Deals: ka_deals, ka_deal_stage_history) – they point to the customers left out above
        fwrite($f, "}\n");
        fclose($f);
    }

    /**
     * News with all columns; the author as a name (accounts are not exported), plus tags.
     * Translations hold the column preklad_z = idc of the news item in the default language, i.e. a number valid inside the export too.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private static function articles(Db $db, string $authors): \Generator
    {
        foreach (self::streamRows($db, "SELECT c.*, {$authors} FROM {novinky} c WHERE c.idc > ? AND c.smazano IS NULL ORDER BY c.idc LIMIT 100", 'idc') as $c) {
            $newsItem = array_diff_key($c, array_flip(self::EXCLUDED_ARTICLE_COLUMNS));
            $newsItem['autor'] = (string) ($c['autor_jmeno'] ?? '');
            $newsItem['stitky'] = array_map(intval(...), array_column($db->all('SELECT ids FROM {novinky_stitky} WHERE idc = ?', [$c['idc']]), 'ids'));
            yield $newsItem;
        }
    }

    /**
     * The pages without EXCLUDED_PAGE_COLUMNS. A page protected with a password (4.1.5) is marked password_protected and
     * written as hidden, without its schedule – so no site that imports it, an older Kaleta included, ever shows it openly.
     */
    private static function pages(Db $db): \Generator
    {
        foreach (self::streamRows($db, 'SELECT * FROM {stranky} WHERE ids > ? AND smazano IS NULL ORDER BY ids LIMIT 200', 'ids') as $page) {
            $row = array_diff_key($page, array_flip(self::EXCLUDED_PAGE_COLUMNS));
            yield PageLock::isProtected($page) ? array_replace($row, ['zobrazit' => 0, 'zverejnit_od' => null, 'password_protected' => 1]) : $row;
        }
    }

    /**
     * Reads a table page by page by the primary key (the query has a single question mark: "key > ?").
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private static function streamRows(Db $db, string $sql, string $key): \Generator
    {
        $from = 0;
        do {
            $rows = $db->all($sql, [$from]);
            foreach ($rows as $row) {
                $from = (int) $row[$key];
                yield $row;
            }
        } while ($rows !== []);
    }

    /**
     * One table under its key of the format (ExportFormat::tableKey), its rows with that format's keys.
     *
     * @param resource $f
     * @param iterable<array<string, mixed>> $rows
     */
    private static function fields($f, int $format, string $table, iterable $rows): void
    {
        fwrite($f, ",\n" . self::json(ExportFormat::tableKey($table, $format)) . ':[');
        $first = true;
        foreach ($rows as $row) {
            fwrite($f, ($first ? "\n" : ",\n") . self::json(ExportFormat::rowOut($table, $row, $format)));
            $first = false;
        }
        fwrite($f, "\n]");
    }

    /** @return array<string, string> */
    private static function settings(Db $db): array
    {
        $all = $db->pairs('SELECT promenna, hodnota FROM {nastaveni}');
        $selection = [];
        foreach ($all as $key => $value) {
            // the site name and description may have a variant for another language (site_name_en)
            if (in_array($key, Settings::keysWith('export'), true) || Language::settingKey((string) $key, Settings::keysWith('per_language')) !== null) {
                $selection[(string) $key] = (string) $value;
            }
        }
        ksort($selection);

        return $selection;
    }

    private static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /* ---------- media and cleanup ---------- */

    /** @return array<string, int> path from the site root => size; without hidden files and without PHP (also for RemoteBackup::syncMedia) */
    public static function mediaFiles(): array
    {
        $files = [];
        if (!is_dir(KALETA_ROOT . '/media')) {
            return $files;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(KALETA_ROOT . '/media', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = 'media/' . ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen(KALETA_ROOT . '/media'))), '/');
            if ($file->isFile() && !$file->isLink() && !preg_match('#(^|/)\.|\.php\d?$#i', $path)) {
                $files[$path] = (int) $file->getSize();
            }
        }
        ksort($files);

        return $files;
    }

    /** Exports tend to be large: only the last three are kept. */
    private static function cleanUp(): void
    {
        foreach (array_slice(self::listAll(), self::KEEP) as $old) {
            @unlink(Backup::FOLDER . '/' . $old['soubor']);
        }
    }

    private static function readme(bool $withMedia, int $format = self::FORMAT_VERSION): string
    {
        // the key of a table in this format: "pages (stranky)" in format 3, "stranky" in format 2
        $t = fn (string $table): string => $format >= 3 && ExportFormat::tableKey($table, 3) !== $table ? ExportFormat::tableKey($table, 3) . ' (' . $table . ')' : $table;
        $line = fn (string $tables, string $text): string => match (true) {
            $text === '' => $tables . "\n",
            strlen($tables) < 17 => str_pad($tables, 17) . $text . "\n",
            default => $tables . "\n" . str_repeat(' ', 17) . $text . "\n", // a long key: its text on the next line
        };

        return "Site export from Kaleta " . KALETA_VERSION . " (" . date('Y-m-d H:i') . ")\n"
            . "==========================================\n\n"
            . "obsah.json  all content of the site, UTF-8\n"
            . ($withMedia ? "media/      uploaded images and files; the paths match the \"obrazek\" columns and the media rows\n" : "media/      NOT in the archive (too large or too little disk space) – download the media/ folder from the site over FTP\n")
            . "\nobsah.json (format version " . $format . ")\n------------------------------\n"
            . "The first line is the header, then one key per table holding its rows, one JSON object per line. The keys of a row\n"
            . "are the column names of Kaleta's database (Czech: seo_link = slug, jazyk = language, titulek = title, ...).\n"
            . "Dates are the site's local time" . ($format >= 3 ? " in the zone named by time_zone in the header" : '') . ". Builds, menus and other JSON\n"
            . "inside a column keep Kaleta's own keys. Tables are listed with their key" . ($format >= 3 ? " and, in brackets, the database table" : '') . ".\n\n"
            . ($format >= 3
                ? $line('format, format_version, kaleta, created, time_zone', '') . str_repeat(' ', 17) . "header (format \"kaleta-export\", format version, Kaleta version, created, time zone of the dates)\n"
                    . $line('settings', 'site name and description, identity (logo, colours, fonts, networks), time zone, languages, home page')
                : $line('format, verze_formatu, kaleta, vytvoreno', '') . str_repeat(' ', 17) . "header (format \"kaleta-export\", format version, Kaleta version, created)\n"
                    . $line('nastaveni', 'site name and description, identity (logo, colours, fonts, networks), time zone, languages, home page'))
            . $line($t('stranky'), "pages: ids, seo_link, titulek, popis, text (HTML), stavba and stavba_koncept (builder JSON), jazyk, preklad_z, nadrazena;\n"
                . str_repeat(' ', 17) . 'password_protected (1 = the page had a password: it is written as hidden, the password is not here)')
            . $line($t('kategorie'), 'news categories: idt, nazev, seo_link, popis, jazyk, preklad_z')
            . $line($t('stitky'), 'tags: ids, nazev, seo_link, jazyk, popis, obrazek')
            . $line($t('novinky'), "news: titulek, uvod and text (HTML), datum, visible (1 = published), tema (= category idt), jazyk,\n"
                . str_repeat(' ', 17) . 'preklad_z (= idc of the news item it translates), autor (a name), stitky (list of tag ids) and more')
            . $line($t('presmerovani'), 'redirects: z_adresy -> na_adresu, typ (301 or 302), auto_score (NULL = by hand; 0-100 = created by the site itself)')
            . $line($t('tridy'), 'shared classes of the builder: nazev, styl (JSON), css')
            . $line($t('casti'), 'site parts (header, footer, wrappers): typ, jazyk, varianta, stranky, pravidla, stavba, stavba_koncept')
            . $line($t('komponenty'), 'components: idm, nazev, vlastnosti, stavba, stavba_koncept (the "komponenta" element refers to idm), kit_key')
            . $line($t('sekce'), 'saved sections: idx, nazev, prvek, kit_key')
            . $line($t('menu'), 'menus: umisteni, jazyk, polozky (JSON; a page item refers to the page ids)')
            . $line($t('kolekce') . ', ' . $t('kolekce_sablony') . ', ' . $t('kolekce_polozky'), '')
            . str_repeat(' ', 17) . "collections, their templates and items\n"
            . "collection_categories, collection_category_texts, collection_category_templates, collection_item_categories\n"
            . str_repeat(' ', 17) . "collection categories: the tree (id, idk, parent_id, image, sort_order, visible), the texts per language\n"
            . str_repeat(' ', 17) . "(name, slug, description, SEO), the category page templates and the items in each category (idp, category_id)\n"
            . $line('document_versions', 'previous files of documents (a document library): idp (= collection item idp), file, version, replaced_at, replaced_by')
            . $line($t('popupy'), 'pop-ups with rules and builds')
            . $line($t('media_slozky'), 'media folders: ids, nazev')
            . $line($t('media'), 'media library: obr_poloha (path in media/), nazev (alternative text), popis, autor, sizes, sekce (= folder)')
            . $line('facts', 'business facts: fact_key ({{fact.<key>}} in texts), language, label, type, value, schema_prop, source')
            . $line('hours_exceptions', 'exceptions to the opening hours still to come: date_from, date_to, closed, hours, note, notice_days')
            . $line('booking_services', 'online booking: services – id, name, duration_min, buffer_min, price_text, description, active, requires_confirmation, sort_order')
            . $line('booking_staff', 'people who take bookings: id, name, email, active, sort_order; booking_staff_services links them (staff_id, service_id)')
            . $line('booking_hours', 'weekly hours of a person: staff_id, service_id (null = general hours, else only for that service), weekday (1–7), time_from, time_to; booking_off days off still to come (staff_id or null = everyone, off_from, off_to, note). The bookings themselves never travel – personal data.')
            . $line('blueprints', 'industry blueprints applied: bkey, nazev, manifest (JSON: presets, facts, questions, audit, claude)')
            . $line('notebook', 'agent notebook: notes for whoever works on the site next – topic, title, text, pinned, author, via and access')
            . $line('notice_log', 'audit trail of official notice boards: idp (= collection item idp), action, at, by, fields (JSON) – append-only')
            . "\nAddresses on the site: page /<seo_link>; other language versions have the prefix /<language>/.\n"
            . "\nNot in the export on purpose: user accounts and passwords, passwords of pages, keys and tokens, mail and backup settings, analytics\n"
            . "IDs and tracking codes of the site and of its pages, enquiries, subscribers and visit statistics.\n"
            . "Another Kaleta site imports this file in Import and export -> Import from Kaleta.\n"
            . "To restore this same site, use the database backup (Settings -> Backups and updates).\n";
    }
}
