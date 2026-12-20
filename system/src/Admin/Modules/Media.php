<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\Module;
use Kaleta\Core\Images;
use Kaleta\Core\Response;

/**
 * Media: uploading, also by drag and drop and directly from the editor, folders,
 * labels, deleting and an overview of where an image is used (news, builds, collections, logo…).
 * An image is inserted into the text from the editor.
 */
final class Media extends Module
{
    public const string IDENT = 'media';
    public const string NAME = 'Media';
    public const string GROUP = 'Content';
    public const string ICON = 'media';

    /** The columns a search of Media looks in, table alias o – the admin list and MCP list_media alike (3.52, A9). */
    public const array SEARCH_COLUMNS = ['o.nazev', 'o.popis', 'o.obr_poloha'];

    /** Everyone who writes news must be able to upload; but only the administrator changes and deletes other people's images. */
    public const bool FOR_ALL_USERS = true;

    private const int PER_PAGE = 40;

    protected function actionList(): Response
    {
        [$where, $params, $filter] = $this->filter();
        $total = (int) $this->db->value("SELECT COUNT(*) FROM {media} o WHERE {$where}", $params);
        $pageNumber = $this->pageNumber($total, self::PER_PAGE); // 3.52: past the end = the last page

        return $this->view('list', 'Media', [
            'images' => $this->load($where, $params, $pageNumber, self::PER_PAGE),
            'pageNumber' => $pageNumber,
            'pageCount' => max(1, (int) ceil($total / self::PER_PAGE)),
            'total' => $total,
            'limit' => \Kaleta\Core\Files::limitText(),
            'filter' => $filter,
            'folders' => $this->folders(),
            'newsItem' => $filter['article'] > 0 ? $this->db->value('SELECT titulek FROM {novinky} WHERE idc = ?', [$filter['article']]) : null,
            'stagedCount' => \Kaleta\Core\MediaStaging::count($this->db),
        ]);
    }

    /**
     * Waiting for approval (3.15, Core\MediaStaging) → Publish file: a file a Claude connection limited to drafts stored moves
     * to media/ and is public from now on. Only whoever may publish.
     */
    protected function actionApprove(): Response
    {
        $file = $this->stagedFile();
        if ($file === null || !$this->app->auth()->canPublish()) {
            return $this->back('', '', ['staged' => 1]);
        }
        if (!\Kaleta\Core\MediaStaging::promote($this->db, $file)) {
            return $this->back(t('The file could not be moved to the media folder – check the write permissions of media/.'), '', ['staged' => 1], 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'media', 'approved', $file['obr_poloha']);

        return $this->back(t('The file is public: %s', $file['obr_poloha']), '', ['staged' => 1]);
    }

    /** Waiting for approval → Delete: the staged file and its row go (drafts that use it show it no more). */
    protected function actionDiscard(): Response
    {
        $file = $this->stagedFile();
        if ($file === null || !($this->app->auth()->canPublish() || $this->canEdit((int) $file['ido']))) {
            return $this->back('', '', ['staged' => 1]);
        }
        \Kaleta\Core\MediaStaging::discard($this->db, $file);
        \Kaleta\Core\ChangeLog::write($this->app, 'media', 'discarded', $file['obr_poloha']);

        return $this->back(t('Images deleted: %d.', 1), '', ['staged' => 1]);
    }

    /** @return array<string, mixed>|null the staged media row from the form */
    private function stagedFile(): ?array
    {
        return $this->request->isPost() ? $this->db->one('SELECT * FROM {media} WHERE ido = ? AND staged_at IS NOT NULL', [$this->request->postInt('ido')]) : null;
    }

    /** JSON list for the image picker dialog in the editor; the same filters as in the list. */
    protected function actionListing(): Response
    {
        [$where, $params] = $this->filter();

        return Response::json([
            'obrazky' => array_map($this->toJson(...), $this->load($where, $params, max(1, $this->request->getInt('page', 1)), 60)),
            'slozky' => array_map(fn (array $s): array => ['id' => (int) $s['ids'], 'nazev' => $s['nazev']], $this->folders()),
        ]);
    }

    /** Creating or renaming a folder. */
    protected function actionFolder(): Response
    {
        $name = mb_substr($this->request->post('nazev'), 0, 100);
        if (!$this->request->isPost() || $name === '') {
            return $this->back();
        }
        $ids = $this->request->postInt('ids');
        if ($ids > 0) {
            $this->db->update('media_slozky', ['nazev' => $name], ['ids' => $ids]);
        } else {
            $ids = $this->db->insert('media_slozky', ['nazev' => $name]);
        }

        return $this->back('Folder saved.', '', ['section' => $ids]);
    }

    /** Deleting a folder; the images stay and move to the unsorted ones. */
    protected function actionFolderDelete(): Response
    {
        if ($this->request->isPost() && $this->app->auth()->isAdmin()) {
            $this->db->delete('media_slozky', ['ids' => $this->request->postInt('ids')]);
        }

        return $this->back('Folder deleted, its images are now uncategorized.');
    }

    /**
     * Recounts which images a news item uses: the main image, images inserted by the editor
     * (data-id, file URL). Called when a news item is saved.
     */
    public static function recordUsage(\Kaleta\Core\Db $db, int $idc, string ...$html): void
    {
        [$ids, $paths] = \Kaleta\Core\MediaHygiene::mediaIn(implode(' ', $html));
        foreach ($paths as $path) {
            $ido = $db->value('SELECT ido FROM {media} WHERE obr_poloha = ? OR nahl_poloha = ?', [$path, $path]);
            if ($ido !== null) {
                $ids[] = (int) $ido;
            }
        }
        $db->delete('media_pouziti', ['idc' => $idc]);
        foreach (array_unique($ids) as $ido) {
            $db->run('INSERT IGNORE INTO {media_pouziti} (ido, idc) SELECT ido, ? FROM {media} WHERE ido = ?', [$idc, $ido]);
        }
    }

    /**
     * Media used by the content itself: news (4.1.6 – their usage table is empty after a site move), builds of
     * pages, site parts, collection item templates and components (drafts too), text pages, collection items, classes (background
     * image), settings (logo, icon, sharing image) and the rest of usageSources().
     * Computed when shown – so the overview is always up to date without tracking on every save.
     *
     * @return array<int, list<string>> ido => descriptions of the places
     */
    public static function findUsagesElsewhere(\Kaleta\Core\Db $db): array
    {
        return array_map(static fn (array $places): array => array_column($places, 'text'), self::findUsagesWithLinks($db));
    }

    /**
     * The same places, each with the admin screen where the file is used (3.20, C22: "Used in" in the Media list is a list
     * of links, not a tooltip). An empty url = a place without a screen of its own (a class, a saved section), or one in a
     * module this person may not open (3.20, N320-6 – the same rule as BuilderActions::dataLinks and Module::hint).
     *
     * @param list<string>|null $modules identifiers of the modules the person may open (Admin\Kernel::modules); null = no limit
     * @return array<int, list<array{text: string, url: string}>> ido => places
     */
    public static function findUsagesWithLinks(\Kaleta\Core\Db $db, ?array $modules = null): array
    {
        $usages = [];
        foreach (self::usageSources() as [$kind, $sql, $query]) {
            foreach (self::sourceRows($db, $sql) as $r) {
                // paths also in JSON (media\/2026\/…), with and without the site URL; a variant (-1200, .webp) counts as the original
                foreach (\Kaleta\Core\MediaHygiene::paths((string) $r['obsah']) as $path) {
                    // a setting links to the Settings tab that has it (N323-3: the agency logo left General in 3.23)
                    $link = $query === 'module=settings' ? Settings::fieldUrl((string) $r['kde']) : sprintf($query, (int) $r['id']);
                    $usages[$path][$kind . ' ' . $r['kde']] = $query === '' ? '' : self::allowedLink('admin.php?' . $link, $modules);
                }
            }
        }
        if ($usages === []) {
            return [];
        }
        $used = [];
        foreach ($db->all('SELECT ido, obr_poloha, nahl_poloha FROM {media}') as $o) {
            foreach ([$o['obr_poloha'], $o['nahl_poloha']] as $path) {
                if ($path !== '' && isset($usages[$path])) {
                    $used[(int) $o['ido']] = ($used[(int) $o['ido']] ?? []) + $usages[$path];
                }
            }
        }

        return array_map(static fn (array $places): array => array_map(static fn (string $text, string $url): array => ['text' => $text, 'url' => $url], array_keys($places), $places), $used);
    }

    /**
     * Where findUsagesWithLinks() looks: kind, SQL (kde = name, id = key for the screen, obsah = where paths are looked for), admin
     * query with %d for the id. What is missing here Clean-up offers for deletion, so every table of MediaStaging::PUBLISHED
     * is here too (4.1.6, unit test 6952).
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function usageSources(): array
    {
        return [
            // 4.1.6: work in progress first, so that a published news item of the same name keeps its own link: the autosaved state
            // of a news form (a new item has no title here, so the person is named) and the files of requests still open
            [t('news item'), 'SELECT d.idc AS id, COALESCE(n.titulek, CONCAT(\'(\', u.user, \')\'), \'\') AS kde, d.data AS obsah FROM {novinky_koncepty} d LEFT JOIN {novinky} n ON n.idc = d.idc LEFT JOIN {uzivatele} u ON u.idu = d.kdo', 'module=news'],
            [t('Request'), "SELECT r.id, r.title AS kde, CONCAT_WS(' ', m.obr_poloha, m.nahl_poloha) AS obsah FROM {requests} r JOIN {media} m ON FIND_IN_SET(m.ido, REPLACE(REPLACE(REPLACE(r.attachments, '[', ''), ']', ''), ' ', '')) WHERE r.status IN ('new', 'in_progress')", 'module=requests&action=detail&id=%d'],
            // in steps by number (sourceRows) – a site may have thousands of long texts
            [t('news item'), 'SELECT idc AS id, titulek AS kde, CONCAT_WS(\' \', obrazek, uvod, text, faq) AS obsah FROM {novinky} WHERE idc > ? ORDER BY idc LIMIT 200', 'module=news&action=edit&id=%d'],
            [t('page'), 'SELECT ids AS id, titulek AS kde, CONCAT_WS(\' \', text, stavba, stavba_koncept, obrazek, kod_hlavicky) AS obsah FROM {stranky}', 'module=pages&action=edit&id=%d'],
            [t('tag'), 'SELECT ids AS id, nazev AS kde, CONCAT_WS(\' \', popis, obrazek) AS obsah FROM {stitky}', 'module=tags&action=edit&id=%d'],
            [t('category'), 'SELECT idt AS id, nazev AS kde, popis AS obsah FROM {kategorie}', 'module=categories&action=edit&id=%d'],
            [t('my section'), 'SELECT idx AS id, nazev AS kde, prvek AS obsah FROM {sekce}', ''],
            [t('user'), 'SELECT idu AS id, user AS kde, CONCAT_WS(\' \', foto, bio) AS obsah FROM {uzivatele}', 'module=users&action=edit&id=%d'],
            [t('site part'), 'SELECT 0 AS id, CONCAT(typ, IF(nazev = \'\', \'\', CONCAT(\' – \', nazev))) AS kde, CONCAT_WS(\' \', stavba, stavba_koncept) AS obsah FROM {casti}', 'module=parts'],
            [t('collection'), 'SELECT idk AS id, nazev AS kde, CONCAT_WS(\' \', stavba, stavba_koncept) AS obsah FROM {kolekce}', 'module=collections&action=edit&id=%d'],
            [t('collection item'), "SELECT idk AS id, nazev AS kde, CONCAT_WS(' ', data, obrazek, popis) AS obsah FROM {kolekce_polozky}", 'module=collections&action=items&id=%d'],
            [t('component'), 'SELECT idm AS id, nazev AS kde, CONCAT_WS(\' \', stavba, stavba_koncept) AS obsah FROM {komponenty}', 'module=components&action=edit&id=%d'],
            [t('class'), 'SELECT 0 AS id, nazev AS kde, CONCAT_WS(\' \', styl, css) AS obsah FROM {tridy}', ''],
            [t('settings'), 'SELECT 0 AS id, promenna AS kde, hodnota AS obsah FROM {nastaveni} WHERE hodnota LIKE \'%media%\'', 'module=settings'],
            // 2.14: pop-up builds and newsletters (the rendered e-mail is kept from the start of sending) point at media too
            [t('pop-up'), 'SELECT idpp AS id, nazev AS kde, CONCAT_WS(\' \', stavba, stavba_koncept) AS obsah FROM {popupy}', 'module=popups&action=edit&id=%d'],
            [t('newsletter'), 'SELECT id, subject AS kde, CONCAT_WS(\' \', intro, button_url, html) AS obsah FROM {newsletters}', 'module=newsletters&action=edit&id=%d'],
            // 4.1.6: the rest of what the site shows
            [t('news item'), 'SELECT n.idc AS id, n.titulek AS kde, d.image AS obsah FROM {social_drafts} d JOIN {novinky} n ON n.idc = d.idc', 'module=news&action=edit&id=%d'],
            [t('collection item'), 'SELECT p.idk AS id, p.nazev AS kde, v.file AS obsah FROM {document_versions} v JOIN {kolekce_polozky} p ON p.idp = v.idp', 'module=collections&action=items&id=%d'],
            [t('category'), 'SELECT c.idk AS id, COALESCE((SELECT MIN(x.name) FROM {collection_category_texts} x WHERE x.category_id = c.id), c.id) AS kde, c.image AS obsah FROM {collection_categories} c', 'module=collections&action=items&id=%d'],
            [t('category'), 'SELECT idk AS id, name AS kde, description AS obsah FROM {collection_category_texts}', 'module=collections&action=items&id=%d'],
            [t('collection'), 'SELECT k.idk AS id, k.nazev AS kde, CONCAT_WS(\' \', s.stavba, s.stavba_koncept) AS obsah FROM {kolekce_sablony} s JOIN {kolekce} k ON k.idk = s.idk', 'module=collections&action=edit&id=%d'],
            [t('collection'), 'SELECT k.idk AS id, k.nazev AS kde, CONCAT_WS(\' \', s.stavba, s.stavba_koncept) AS obsah FROM {collection_category_templates} s JOIN {kolekce} k ON k.idk = s.idk', 'module=collections&action=edit&id=%d'],
            [t('menu'), 'SELECT 0 AS id, umisteni AS kde, polozky AS obsah FROM {menu}', 'module=menu'],
            [t('Fact'), 'SELECT 0 AS id, fact_key AS kde, value AS obsah FROM {facts}', 'module=facts'],
            [t('Service'), 'SELECT 0 AS id, name AS kde, description AS obsah FROM {booking_services}', 'module=bookings'],
        ];
    }

    /** @return iterable<array<string, mixed>> the rows of one source; a source with a "?" is read in steps by its id */
    private static function sourceRows(\Kaleta\Core\Db $db, string $sql): iterable
    {
        if (!str_contains($sql, '> ?')) {
            yield from $db->all($sql);

            return;
        }
        $last = 0;
        do {
            $rows = $db->all($sql, [$last]);
            foreach ($rows as $r) {
                $last = (int) $r['id'];
                yield $r;
            }
        } while (count($rows) === 200); // the LIMIT of the source
    }

    /**
     * How many places use a file: the places of findUsagesWithLinks() and the news of the usage table (ka_media_pouziti, which
     * also knows images by number), every news item once (4.1.6).
     *
     * @param list<string> $places texts of the places
     */
    public static function usedCount(array $places, int $newsInTable): int
    {
        $news = count(array_filter($places, static fn (string $text): bool => str_starts_with($text, t('news item') . ' ')));

        return count($places) - $news + max($news, $newsInTable);
    }

    /**
     * The admin link of a place, or '' when its module= is not among the modules the person may open (3.20, N320-6);
     * null = every link stays.
     *
     * @param list<string>|null $modules
     */
    private static function allowedLink(string $url, ?array $modules): string
    {
        return $modules === null || (preg_match('/[?&]module=([a-z_]+)/', $url, $m) && in_array($m[1], $modules, true)) ? $url : '';
    }

    /** Upload of one or more files; with the parameter format=json it answers the editor with JSON. */
    protected function actionUpload(): Response
    {
        $json = $this->request->get('format') === 'json';
        $section = $this->db->value('SELECT ids FROM {media_slozky} WHERE ids = ?', [$this->request->postInt('sekce')]);
        $section = $section === null ? null : (int) $section;
        $uploaded = [];
        $errors = [];
        $imageCount = 0;
        foreach (array_slice($this->request->fileList('soubory'), 0, 30) as $file) {
            try {
                $data = self::store($this->app, $file, $section);
                $imageCount += $data['nahl_poloha'] !== '' ? 1 : 0;
                $uploaded[] = $this->toJson($data + ['popis' => '']);
            } catch (\RuntimeException $e) {
                $errors[] = ($file['name'] !== '' ? $file['name'] : t('file')) . ': ' . t($e->getMessage());
            }
        }
        if ($uploaded === [] && $errors === []) {
            $errors[] = t('No file was selected.');
        }
        if ($json) {
            return Response::json(['obrazky' => $uploaded, 'chyby' => $errors], $uploaded === [] ? 400 : 200);
        }
        foreach ($errors as $error) {
            $this->app->session->flash('chyba', $error);
        }

        $message = $uploaded === [] ? '' : t('Files uploaded: %d.', count($uploaded)) . ($imageCount > 0 ? ' ' . t('Add a description for blind visitors (alt text) to the images: what the image shows.') : '');
        if ($uploaded !== [] && ($resized = self::resizedNotes($this->request->post('zmenseno'))) !== []) {
            $this->app->session->flash('info', implode(' ', $resized));
        }

        return $this->back($message, '', $section !== null ? ['section' => $section] : []);
    }

    /**
     * 3.22 (C14): "photo.jpg resized from 4032 × 3024 px (6.2 MB) to 2000 × 1500 px (0.8 MB)" for the photos the browser scaled
     * down before the upload (image/editor.js sends name|width|height|bytes|width|height|bytes per line). Only numbers and a
     * file name are read; at most 50 lines.
     *
     * @return list<string>
     */
    public static function resizedNotes(string $field): array
    {
        $notes = [];
        foreach (array_slice(explode("\n", mb_substr($field, 0, 20000)), 0, 50) as $line) {
            if (preg_match('/^([^|]{1,200})\|(\d{1,5})\|(\d{1,5})\|(\d{1,10})\|(\d{1,5})\|(\d{1,5})\|(\d{1,10})$/u', trim($line), $m)) {
                $size = static fn (string $w, string $h, string $b): string => $w . ' × ' . $h . ' px (' . \Kaleta\Core\Files::size((int) $b) . ')';
                $notes[] = t('%s resized from %s to %s', $m[1], $size($m[2], $m[3], $m[4]), $size($m[5], $m[6], $m[7])) . '.';
            }
        }

        return $notes;
    }

    /**
     * One uploaded file into Media – the same path for every upload in the administration (the Media screen, the editor,
     * the attachments of a request to Claude, 2.15): an image resized with variants, an SVG cleaned, an attachment (PDF,
     * documents…) as it is. Returns the media row with its new id.
     *
     * @param array<string, mixed> $file one upload of Request::fileList
     * @return array<string, mixed>
     * @throws \RuntimeException with the reason (an admin text to translate with t())
     */
    public static function store(\Kaleta\Core\App $app, array $file, ?int $section = null): array
    {
        $attachment = \Kaleta\Core\Files::isAttachment((string) ($file['name'] ?? ''));
        $data = match (true) {
            strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) === 'svg' => self::saveSvg($file),
            $attachment => \Kaleta\Core\Files::save($file),
            default => Images::save($file),
        };
        if (!$attachment) {
            // the image name is also the description for the blind (alt): a file name ("IMG 2041", "foto dilna") does not describe the image
            // and the checks would take it as filled in – it stays empty and the list and the pre-publish check ask for it
            $data['nazev'] = '';
        }
        $data['ido'] = $app->db()->insert('media', $data + ['vlastnik' => $app->auth()->id(), 'sekce' => $section, 'datum' => date('Y-m-d H:i:s')]);

        return $data;
    }

    /**
     * SVG (logo, icon): sanitized to allowed tags and attributes; without a thumbnail and variants, the browser scales it itself.
     *
     * @param array<string, mixed> $file
     * @return array<string, mixed>
     */
    private static function saveSvg(array $file): array
    {
        $tmp = (string) ($file['tmp_name'] ?? '');
        if (!is_uploaded_file($tmp)) {
            throw new \RuntimeException('The SVG file could not be read (max. 2 MB, valid SVG).');
        }
        try {
            return self::saveSvgContent((string) file_get_contents($tmp), (string) ($file['name'] ?? 'obrazek'));
        } catch (\Kaleta\Core\HtmlTooLarge $e) {
            throw new \RuntimeException(t('The SVG file was refused: %s', $e->localized()), 0, $e); // already in the admin's language
        }
    }

    /**
     * SVG from text (upload and MCP): cleaned of scripts and outbound links (Core\Svg) and saved under a new name.
     *
     * @return array<string, mixed> row for the media table
     * @throws \Kaleta\Core\HtmlTooLarge when the SVG is over a limit of Core\HtmlLimits (the file is refused)
     */
    public static function saveSvgContent(string $content, string $displayName, bool $staged = false): array
    {
        $svg = strlen($content) < 2_000_000 ? \Kaleta\Core\Svg::sanitize($content) : null;
        if ($svg === null) {
            throw new \RuntimeException('The SVG file could not be read (max. 2 MB, valid SVG).');
        }
        // $staged (3.15): into the staging area outside the web root (Core\MediaStaging); the path is the public one
        $folder = 'media/' . date('Y/m');
        if (!is_dir(\Kaleta\Core\MediaStaging::absolute($folder, $staged))) {
            mkdir(\Kaleta\Core\MediaStaging::absolute($folder, $staged), 0775, true);
        }
        $name = pathinfo($displayName, PATHINFO_FILENAME);
        $path = $folder . '/' . slugify($name, 60) . '-' . bin2hex(random_bytes(3)) . '.svg';
        file_put_contents(\Kaleta\Core\MediaStaging::absolute($path, $staged), $svg);
        [$w, $h] = \Kaleta\Core\Svg::dimensions($svg);

        return ['obr_poloha' => $path, 'obr_width' => min(65535, $w), 'obr_height' => min(65535, $h), 'obr_vel' => strlen($svg),
            'nahl_poloha' => $path, 'nahl_width' => min(65535, $w), 'nahl_height' => min(65535, $h), 'nazev' => mb_substr(str_replace(['_', '-'], ' ', $name), 0, 150)];
    }

    /** The address of a media file for the Media screens, with the time of its last change – a replaced image is not taken from the cache (4.1.6). */
    public static function freshUrl(\Kaleta\Core\App $app, string $path): string
    {
        $changed = \Kaleta\Core\Files::isFile(KALETA_ROOT . '/' . $path) ? (int) filemtime(KALETA_ROOT . '/' . $path) : 0;

        return $app->url($path) . ($changed > 0 ? '?v=' . $changed : '');
    }

    /** A new file in place of the old one with the same URL: links on the site stay and show the new version. */
    protected function actionReplace(): Response
    {
        $ido = $this->request->postInt('ido');
        // a file waiting for approval is not replaced: it would land in media/ before anyone approved it (3.15)
        $image = $this->request->isPost() && $this->canEdit($ido) ? $this->db->one('SELECT * FROM {media} WHERE ido = ? AND staged_at IS NULL', [$ido]) : null;
        $file = $_FILES['soubor'] ?? null;
        if ($image === null || !is_array($file)) {
            return $this->back();
        }
        try {
            $new = Images::replace($image['obr_poloha'], $file);
        } catch (\RuntimeException $e) {
            return $this->back(t($e->getMessage()), 'list', ['edit' => $ido], 'chyba');
        }
        $this->db->update('media', $new + ['barva' => ''], ['ido' => $ido]);
        \Kaleta\Core\ReplacedImages::record($this->app->settings(), (string) $image['obr_poloha']);
        \Kaleta\Core\PageCache::clear();

        // 4.1.6: the address stays, so a browser that has the old image does not ask for the new one (a month in .htaccess). 4.1.7: the pages print a new one
        return $this->back(t('The file has been replaced – the new version is shown everywhere it is used.') . ' '
            . t('Only a link straight to the file, or an e-mail already sent, may show the old one for up to a month in a browser that has loaded it before.'), 'list', ['edit' => $ido]);
    }

    protected function actionSave(): Response
    {
        if ($this->request->isPost() && $this->canEdit($this->request->postInt('ido'))) {
            $x = max(0, min(100, $this->request->postInt('ohnisko_x', 50)));
            $y = max(0, min(100, $this->request->postInt('ohnisko_y', 50)));
            $this->db->update('media', [
                'nazev' => mb_substr($this->request->post('nazev'), 0, 150),
                'popis' => mb_substr($this->request->post('popis'), 0, 500),
                'autor' => mb_substr(trim($this->request->post('autor')), 0, 120),
                'ohnisko' => $x === 50 && $y === 50 ? '' : $x . '% ' . $y . '%',
            ], ['ido' => $this->request->postInt('ido')]);
            \Kaleta\Core\PageCache::clear();
        }

        return $this->back('Image description saved.');
    }

    /** Description for the blind (alt = field "nazev", as in the detail and in the editor) directly from the grid – without reloading (image/admin.js). */
    protected function actionSaveCaption(): Response
    {
        $ido = $this->request->postInt('ido');
        if (!$this->request->isPost() || !$this->canEdit($ido)) {
            return Response::json(['ok' => false, 'chyba' => t('You cannot edit this image.')], 403);
        }
        $this->db->update('media', ['nazev' => mb_substr(trim($this->request->post('popis')), 0, 150)], ['ido' => $ido]);
        \Kaleta\Core\PageCache::clear();

        return Response::json(['ok' => true]);
    }

    /**
     * Clean-up (2.14, Core\MediaHygiene): unused files, oversized images, duplicates and images without a description – the
     * site proposes, the user deletes, shrinks or describes. Media has no trash, so deleting asks for a confirmation.
     */
    protected function actionCleanup(): Response
    {
        $report = \Kaleta\Core\MediaHygiene::report($this->db);
        $canEdit = fn (array $o): bool => $this->app->auth()->isAdmin() || (int) $o['vlastnik'] === $this->app->auth()->id();
        if (!$this->app->auth()->isAdmin()) {
            // 3.15 (N49): a user who is not an administrator sees their own files – where other people's files are used (the
            // titles of their drafts, too) stays with them; a group of duplicates is shown when it holds a file of theirs
            $report['unused'] = array_values(array_filter($report['unused'], $canEdit));
            $report['oversized'] = array_values(array_filter($report['oversized'], $canEdit));
            $report['duplicates'] = array_values(array_map(fn (array $group): array => array_map(fn (array $o): array => $canEdit($o) ? $o : ['kde' => []] + $o, $group),
                array_filter($report['duplicates'], fn (array $group): bool => array_filter($group, $canEdit) !== [])));
        }

        return $this->view('cleanup', 'Media clean-up', $report + [
            'olderVersions' => \Kaleta\Core\MediaHygiene::inOlderVersions($this->db, [...$report['unused'], ...array_filter(array_merge(...$report['duplicates']), fn (array $o): bool => $o['pouzito'] === 0)]),
            'withoutAlt' => array_slice(array_values(array_filter($report['without_alt'], $canEdit)), 0, self::ALT_BATCH),
            'withoutAltTotal' => count($report['without_alt']),
            'canShrink' => extension_loaded('gd'),
            'canEdit' => $canEdit,
        ]);
    }

    /** How many images without alt the clean-up form shows at once. */
    public const int ALT_BATCH = 100;

    /** Descriptions for blind visitors (alt) of several images saved together (Media → Clean-up). */
    protected function actionSaveAlts(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', 'cleanup');
        }
        $saved = 0;
        foreach (is_array($_POST['alt'] ?? null) ? $_POST['alt'] : [] as $ido => $alt) {
            $alt = mb_substr(trim((string) $alt), 0, 150);
            if ($alt === '' || !$this->canEdit((int) $ido)) {
                continue;
            }
            $saved += $this->db->update('media', ['nazev' => $alt], ['ido' => (int) $ido, 'nazev' => '']);
        }
        if ($saved > 0) {
            \Kaleta\Core\PageCache::clear();
            \Kaleta\Core\ChangeLog::write($this->app, 'media', 'alt texts in bulk', (string) $saved);
        }

        return $this->back(t('Image descriptions saved: %d.', $saved), 'cleanup');
    }

    /** An oversized image re-encoded to the usual size in place (Core\Images::shrinkFile) – its address and every use stay. */
    protected function actionShrink(): Response
    {
        $ido = $this->request->postInt('ido');
        $image = $this->request->isPost() && $this->canEdit($ido) ? $this->db->one('SELECT * FROM {media} WHERE ido = ?', [$ido]) : null;
        if ($image === null) {
            return $this->back('', 'cleanup');
        }
        try {
            $new = Images::shrinkFile($image['obr_poloha']);
        } catch (\RuntimeException $e) {
            return $this->back(t($e->getMessage()), 'cleanup', [], 'chyba');
        }
        $this->db->update('media', $new + ['barva' => ''], ['ido' => $ido]);
        \Kaleta\Core\PageCache::clear();
        \Kaleta\Core\ChangeLog::write($this->app, 'media', 'made smaller', $image['obr_poloha']);

        return $this->back(t('The image is now %s px wide and takes %s.', (string) $new['obr_width'], \Kaleta\Core\Files::size($new['obr_vel'])), 'cleanup');
    }

    /** Bulk action on the selected images: delete, or move to a folder. From the clean-up (zpet=cleanup) it returns there. */
    protected function actionBulk(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $backTo = $this->request->post('zpet') === 'cleanup' ? 'cleanup' : '';
        if ($this->request->postList('oznacene') === []) {
            return $this->nothingSelected($backTo);
        }
        $move = $this->request->post('provest') === 'presun';
        $target = $this->request->postInt('do_sekce') ?: null;
        $count = 0;
        $skipped = 0;
        $kept = 0;
        $elsewhere = $move ? [] : self::findUsagesElsewhere($this->db);
        foreach ($this->request->postList('oznacene') as $id) {
            $image = $this->db->one('SELECT * FROM {media} WHERE ido = ?', [(int) $id]);
            if ($image === null || !$this->canEdit((int) $image['ido'])) {
                continue;
            }
            if ($move) {
                $count += $this->db->update('media', ['sekce' => $target], ['ido' => $image['ido']]) >= 0 ? 1 : 0;
            } elseif (isset($elsewhere[(int) $image['ido']]) || $this->db->value('SELECT 1 FROM {media_pouziti} WHERE ido = ? LIMIT 1', [$image['ido']]) !== null) {
                $skipped++; // a used file would disappear from the site – it is deleted once it is not used anywhere
            } else {
                Images::delete($image['obr_poloha'], $image['nahl_poloha']);
                \Kaleta\Core\Files::delete($image['obr_poloha']);
                if (\Kaleta\Core\Files::stillOnDisk($image['obr_poloha'])) {
                    $kept++; // 3.50 (N154): the row stays while its file does – never a file nobody can find any more
                    continue;
                }
                $count += $this->db->delete('media', ['ido' => $image['ido']]);
            }
        }

        if ($skipped > 0) {
            $this->app->session->flash('chyba', t('%d files in use were not deleted – remove them from the site first (the list shows where they are used).', $skipped));
        }
        if ($kept > 0) {
            $this->app->session->flash('chyba', t('%d files could not be removed from the disk, so they stay in Media – check the permissions of the media folder or remove them over FTP.', $kept));
        }
        if (!$move && $count > 0) {
            \Kaleta\Core\ChangeLog::write($this->app, 'media', 'deleted', (string) $count);
        }

        return $this->back($move ? t('Images moved: %d.', $count) : t('Images deleted: %d.', $count), $backTo, $move && $target ? ['section' => $target] : []);
    }

    private function canEdit(int $ido): bool
    {
        $owner = $this->db->value('SELECT vlastnik FROM {media} WHERE ido = ?', [$ido]);

        return $this->app->auth()->isAdmin() || (int) $owner === $this->app->auth()->id();
    }

    /**
     * List filter from the URL: section (folder number, 0 = unsorted), article (idc), unused=1, staged=1 (waiting for approval,
     * 3.15), search (name, label or file name).
     *
     * @return array{0: string, 1: list<int|string>, 2: array{section: ?int, article: int, unused: bool, staged: bool, search: string, sort: string}}
     */
    private function filter(): array
    {
        $where = ['1 = 1'];
        $params = [];
        $section = $this->request->get('section') === '' ? null : $this->request->getInt('section');
        if ($section !== null) {
            $where[] = $section > 0 ? 'o.sekce = ?' : 'o.sekce IS NULL';
            if ($section > 0) {
                $params[] = $section;
            }
        }
        $newsItem = $this->request->getInt('article');
        if ($newsItem > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM {media_pouziti} p WHERE p.ido = o.ido AND p.idc = ?)';
            $params[] = $newsItem;
        }
        $search = mb_substr(trim($this->request->get('search')), 0, 100);
        if ($search !== '') {
            [$sql, $words] = \Kaleta\Core\Db::likeWords(self::SEARCH_COLUMNS, $search);
            $where[] = $sql;
            array_push($params, ...$words);
        }
        $unused = $this->request->get('unused') === '1';
        if ($unused) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM {media_pouziti} p WHERE p.ido = o.ido)';
            $elsewhere = array_keys(self::findUsagesElsewhere($this->db));
            if ($elsewhere !== []) {
                $where[] = 'o.ido NOT IN (' . implode(',', array_map(intval(...), $elsewhere)) . ')';
            }
        }

        $staged = $this->request->get('staged') === '1';
        if ($staged) {
            $where[] = 'o.staged_at IS NOT NULL';
        }

        $sort = isset(self::SORT_ORDERS[$this->request->get('sort')]) ? $this->request->get('sort') : 'nove';

        return [implode(' AND ', $where), $params, ['section' => $section, 'article' => $newsItem, 'unused' => $unused, 'staged' => $staged, 'search' => $search, 'sort' => $sort]];
    }

    /** @return list<array<string, mixed>> folders with the number of images */
    private function folders(): array
    {
        return $this->db->all('SELECT s.*, (SELECT COUNT(*) FROM {media} o WHERE o.sekce = s.ids) AS pocet FROM {media_slozky} s ORDER BY ' . $this->db->sortText('s.nazev'));
    }

    /** @return list<array<string, mixed>> */
    /** List sort orders: key from the URL => [label, ORDER BY]. */
    public const array SORT_ORDERS = [
        'nove' => ['nejnovější', 'o.ido DESC'], 'stare' => ['nejstarší', 'o.ido ASC'], 'nazev' => ['by name', 'o.nazev ASC, o.ido DESC'], // sorted in the site's alphabet by load()
        'velikost' => ['largest files', 'o.obr_vel DESC'], 'nepouzite' => ['least used', 'pouzito ASC, o.ido DESC'],
    ];

    private function load(string $where, array $params, int $pageNumber, int $count): array
    {
        $order = self::SORT_ORDERS[$this->request->get('sort')][1] ?? self::SORT_ORDERS['nove'][1];
        $order = str_replace('o.nazev ASC', $this->db->sortText('o.nazev') . ' ASC', $order);
        $modules = array_keys($this->kernel->modules()); // 3.20 (N320-6): "Used in" links only where this person may go
        $elsewhere = self::findUsagesWithLinks($this->db, $modules);
        $rows = $this->db->all(
            "SELECT o.*, (SELECT COUNT(*) FROM {media_pouziti} p WHERE p.ido = o.ido) AS pouzito
             FROM {media} o WHERE {$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            [...$params, $count, ($pageNumber - 1) * $count],
        );
        // 3.20 (C22): the news items that use the files on this page, as links too (the usage table knows them by number)
        $news = [];
        if ($rows !== []) {
            $ids = array_map(static fn (array $o): int => (int) $o['ido'], $rows);
            foreach ($this->db->all('SELECT p.ido, n.idc, n.titulek FROM {media_pouziti} p JOIN {novinky} n ON n.idc = p.idc WHERE p.ido IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY n.idc DESC', $ids) as $n) {
                $news[(int) $n['ido']][] = ['text' => t('news item') . ' ' . $n['titulek'], 'url' => self::allowedLink('admin.php?module=news&action=edit&id=' . (int) $n['idc'], $modules)];
            }
        }

        return array_map(function (array $o) use ($elsewhere, $news): array {
            // where: news by the usage table + the places found in the content, a news item found both ways once
            $places = $elsewhere[(int) $o['ido']] ?? [];
            $o['kde'] = array_column($places, 'text');
            $named = array_column($news[(int) $o['ido']] ?? [], 'text');
            $o['kde_odkazy'] = [...$news[(int) $o['ido']] ?? [], ...array_values(array_filter($places, static fn (array $place): bool => !in_array($place['text'], $named, true)))];
            $o['pouzito'] = self::usedCount($o['kde'], (int) $o['pouzito']);

            return $o;
        }, $rows);
    }

    /** @param array<string, mixed> $o */
    private function toJson(array $o): array
    {
        return [
            'id' => (int) $o['ido'], 'nazev' => $o['nazev'], 'popis' => $o['popis'] ?? '',
            'url' => $this->app->url($o['obr_poloha']), 'nahled' => $o['nahl_poloha'] === '' ? '' : $this->app->url($o['nahl_poloha']),
            'sirka' => (int) $o['obr_width'], 'vyska' => (int) $o['obr_height'],
            // attachment for download (PDF, document, audio…): without a thumbnail, inserted into the text as a link
            'soubor' => $o['nahl_poloha'] === '', 'pripona' => strtoupper(pathinfo($o['obr_poloha'], PATHINFO_EXTENSION)), 'velikost' => \Kaleta\Core\Files::size((int) ($o['obr_vel'] ?? 0)),
        ];
    }
}
