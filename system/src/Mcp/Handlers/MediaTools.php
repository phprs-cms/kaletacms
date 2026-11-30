<?php

declare(strict_types=1);

namespace Kaleta\Mcp\Handlers;

use Kaleta\Core\Language;
use Kaleta\Mcp\Schema;

/**
 * MCP tools: media (one method per tool, see Mcp\Catalog). Part of Mcp\Tools.
 *
 * @phpstan-ignore trait.unused
 */
trait MediaTools
{
    /**
     * The MCP definitions of the tools in this trait (3.49 P0): stored name => [description, input schema]. Tools::definitions()
     * lists them in the order of Tools::ORDER; the English names and texts are in Translator, the annotations in Catalog.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function mediaToolsDefinitions(): array
    {
        return [
            'seznam_medii' => ['Naposledy nahrané obrázky a soubory s adresami a rozměry.', Schema::object(['limit' => Schema::number('1-50, výchozí 20'), 'hledat' => Schema::text('slova v názvu, popisku nebo cestě (nepovinné)')])],
            'nahraj_soubor' => ['Nahraje soubor do Médií: obrázek (JPG, PNG, WebP, GIF – zmenší se a dostane WebP/AVIF varianty), SVG (vyčistí se), písmo WOFF2 pro design system nebo přílohu (PDF…). '
                . 'Zadej url veřejného souboru (https – obrázek, písmo, PDF; u větších souborů vždy url), nebo data v base64 (nejvýš ' . (self::MAX_UPLOAD >> 20) . ' MB). Vrátí adresu pro prvek obrázek, obrazek_pozadi nebo vlastni_pisma.',
                Schema::object(['nazev' => Schema::text('název souboru s příponou, např. tym-praha.jpg'), 'data' => Schema::text('obsah souboru v base64'), 'url' => Schema::text('https adresa souboru ke stažení (místo data; jen plný přístup)'),
                    'popis' => Schema::text('popis obrázku pro nevidomé (alt); jinak z názvu')], ['nazev'])],
            'importuj_web' => ['Import webu z jiné platformy podle adresy (správce): stránky se najdou v sitemapě nebo po odkazech, stanou se z nich skryté stránky v builderu (články jako novinky), obrázky jdou do Médií a staré adresy se přesměrují. '
                . 'Jedno volání = jedna dávka (asi 15 s). Začni s adresa, pak volej znovu s import (id) – nejdřív se hledají stránky; ve fázi nahled ukaž uživateli, co se našlo, a teprve na jeho pokyn pošli potvrdit: true. Pokračuj, dokud faze není hotovo.',
                Schema::object(['adresa' => Schema::text('adresa webu, např. https://www.example.com (jen pro nový import)'), 'import' => Schema::text('id rozběhnutého importu (z předchozího volání)'),
                    'potvrdit' => ['type' => 'boolean', 'description' => 'true = importovat nalezené stránky (jen ve fázi nahled, na pokyn uživatele)'], 'jazyk' => Schema::text('jazyková verze webu (kód, např. de; jinak hlavní jazyk)'),
                    'obrazky' => ['type' => 'boolean', 'description' => 'stáhnout obrázky do Médií (výchozí true)'], 'presmerovani' => ['type' => 'boolean', 'description' => 'přesměrovat staré adresy (výchozí true)'],
                    'novinky' => ['type' => 'boolean', 'description' => 'články jako novinky (výchozí true)'],
                    'ponechat_vzory' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'staré adresy, jejichž ukázková stránka webu zůstane (ve fázi nahled; ["*"] = všechny)'],
                    'nahradit_vzory' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'staré adresy, jejichž ukázkovou stránku s why "legacy" (poznanou jen podle titulků instalace před 3.33) import přece nahradí (ve fázi nahled; každá adresa jmenovitě)']])],
            'update_media' => ['Changes a Media file: alt (screen-reader text, also its name), caption, author, image focal point. Owner or administrator only.',
                Schema::object(['id' => Schema::number('file ID from list_media'), 'alt' => Schema::text('alternative text'), 'caption' => Schema::text('caption below the image'), 'author' => Schema::text('photo author'),
                    'focal_point' => Schema::text('"x% y%" (0-100), "" = centre')], ['id'])],
            'delete_media' => ['Deletes a file from Media for good (only when the user explicitly asks; the owner or an administrator). A file still used on the site is not deleted – the error says where it is used.', Schema::object(['id' => Schema::number('file ID from list_media')], ['id'])],
            'list_media_without_alt' => ['Images in Media without a description for blind visitors (alt), read-only (2.14): id, path, size and where each is used. Write the descriptions with update_media (alt) – say what the image shows, in the site language, a few words – and show the user the batch before or after saving it, as they prefer.',
                Schema::object(['limit' => Schema::number('how many, 1–200, default 50')])],
        ];
    }

    /** list_media (seznam_medii) */
    private function toolListMedia(string $name, array $a): mixed
    {
        $db = $this->app->db();

        // 3.52 (A1, A9): the same columns and rules as the admin list of Media – the name, the caption and the path
        [$where, $params] = \Kaleta\Core\Db::likeWords(\Kaleta\Admin\Modules\Media::SEARCH_COLUMNS, is_scalar($a['hledat'] ?? null) ? (string) $a['hledat'] : '');

        return array_map(fn (array $o): array => $this->medium($o),
            $db->all('SELECT * FROM {media} o WHERE ' . $where . ' ORDER BY o.ido DESC LIMIT ?', [...$params, max(1, min(50, (int) ($a['limit'] ?? 20)))]));
    }

    /** import_website (importuj_web, 2.6): one batch of Core\WebImport per call */
    private function toolImportWebsite(string $name, array $a): mixed
    {
        if (!$this->app->auth()->isAdmin()) {
            throw new \DomainException('A site is imported by an administrator.');
        }
        $id = trim((string) ($a['import'] ?? ''));
        if ($id === '') {
            $url = trim((string) ($a['adresa'] ?? ''));
            $url = preg_match('#^https?://#i', $url) ? $url : 'https://' . $url;
            if (!\Kaleta\Core\WebImport::validUrl($url)) {
                throw new \InvalidArgumentException('Give the address of the site, e.g. https://www.example.com.');
            }
            $language = (string) ($a['jazyk'] ?? '');
            $state = \Kaleta\Core\WebImport::newState($url, [
                'jazyk' => in_array($language, \Kaleta\Core\Language::additional($this->app->settings()), true) ? $language : '',
                'obrazky' => ($a['obrazky'] ?? true) !== false, 'presmerovani' => ($a['presmerovani'] ?? true) !== false, 'novinky' => ($a['novinky'] ?? true) !== false,
            ]);
        } else {
            $state = \Kaleta\Core\WebImport::load($id) ?? throw new \InvalidArgumentException('The import does not exist; start a new one with the url.');
        }
        if (array_key_exists('ponechat_vzory', $a) && $state['faze'] === 'nahled') {
            // 3.33 (M2): the starter pages to keep – old addresses (["/contact"], ["*"] or true = all) of the preview's choices
            $state['volby']['ponechat_vzory'] = \Kaleta\Core\StarterPages::keepFromAddresses(
                \Kaleta\Core\WebImport::starterChoices($this->app->db(), $this->app->settings(), ['volby' => ['ponechat_vzory' => []] + $state['volby']] + $state), $a['ponechat_vzory']);
        }
        if (array_key_exists('nahradit_vzory', $a) && $state['faze'] === 'nahled') {
            // 3.33 review H1: a page recognised only by the titles of an older installation is replaced only when named here
            $state['volby']['nahradit_vzory'] = \Kaleta\Core\StarterPages::replaceFromAddresses(
                \Kaleta\Core\WebImport::starterChoices($this->app->db(), $this->app->settings(), $state), $a['nahradit_vzory']);
        }
        if (($a['potvrdit'] ?? false) === true && $state['faze'] === 'nahled') {
            $state['faze'] = 'import';
            $state['pozice'] = 0;
        }
        $created = \Kaleta\Core\WebImport::created($state);
        if (in_array($state['faze'], ['hledani', 'import'], true)) {
            (new \Kaleta\Core\WebImport($this->app->db(), $this->app->settings(), $this->app->auth()->id(), new \Kaleta\Core\ImageDownloader($state['web'], true)))
                ->step($state, fn (array $s) => \Kaleta\Core\WebImport::save($s)); // saved before and between the heavy parts (N37-23)
        }
        \Kaleta\Core\WebImport::save($state);
        $this->recordsCreated = \Kaleta\Core\WebImport::created($state) - $created; // against the hourly change limit (3.7, N37-26)
        $urls = array_keys($state['adresy']);

        $r = $state['vysledek'];

        return ['import_id' => $state['id'], 'site' => $state['web'], 'phase' => ['hledani' => 'finding', 'nahled' => 'preview', 'import' => 'importing', 'hotovo' => 'done'][$state['faze']] ?? $state['faze'],
            'found' => count($urls), 'processed' => (int) $state['pozice'],
            'result' => ['new_pages' => $r['stranky'], 'new_news' => $r['clanky'], 'images' => $r['obrazky'], 'redirects' => $r['presmerovani'], 'skipped' => $r['preskoceno'], 'failed' => $r['chyb']],
            'failures' => $state['chyby'],
            // 3.33: what the pages kept of the old site's widgets, files and SEO fields, and what needs a person
            'kept' => \Kaleta\Core\WebImport::keptSummary($state),
            'attention' => \Kaleta\Core\WebImport::attentionLines($state, false), // English templates, whoever started the import
            'notes' => \Kaleta\Core\WebImport::notes($state), // a robots.txt that was cut, sitemaps on other hosts that were not read (3.7)
            'old_site_reachable' => !isset($state['nedostupny']), // 3.33 (M6): found nothing because nothing answered – the notes say why
            'addresses' => $state['faze'] === 'nahled' ? array_map(fn (string $u): string => '/' . \Kaleta\Core\WebImport::path($u), array_slice($urls, 0, 50)) : [],
        ] + ($state['faze'] === 'nahled'
            // 3.33 (M2): the starter pages the import replaces (replace: true) or keeps (why: kept | edited) – keep_starter_pages declines one
            ? ['starter_pages' => \Kaleta\Core\WebImport::starterChoices($this->app->db(), $this->app->settings(), $state)]
            : ['starter_pages_result' => \Kaleta\Core\StarterPages::summary((array) ($state['vzory'] ?? [])),
                // 3.33 (M3): old paths kept parents and all; the ones that could not be kept as they were (shortened, flattened)
                'addresses_changed' => \Kaleta\Core\ImportPath::summary((array) ($state['zmenene_adresy'] ?? []))]) + [
            'next' => match ($state['faze']) {
                'hledani', 'import' => 'Call again with the same import id.',
                'nahled' => 'Show the user what was found and which starter pages of this site the import replaces (starter_pages); on their instruction call again with confirm: true (keep_starter_pages: ["/old-address"] keeps a starter page, ["*"] all of them; a starter page with why "legacy" is kept unless replace_starter_pages: ["/old-address"] names it). The pages arrive hidden, so the sample home page stays the home page until the imported one is published and set as home_page.',
                default => 'Done: the pages are hidden – check them with list_pages, put the ones to keep in the menu and publish them on the user\'s instruction.'
                    . ' Fix what attention lists (a placeholder marks a form whose fields could not be read). read_old_page returns an old page as section HTML with its colours and fonts, to rebuild its layout.'
                    // 3.33 review M2: the starter home page stays until the imported home page is published
                    . (\Kaleta\Core\StarterPages::homeWaiting((array) ($state['vzory'] ?? [])) !== null ? ' The old home page arrived hidden, so the sample home page stays the home page: after the user publishes the imported one, set it with update_settings home_page (starter_pages_result.home_waiting).' : ''),
            }];
    }

    /** upload_file (nahraj_soubor) */
    private function toolUploadFile(string $name, array $a): mixed
    {
        return $this->uploadFile($a);
    }

    /** update_media and delete_media */
    private function toolUpdateMedia(string $name, array $a): mixed
    {
        $auth = $this->app->auth();
        $db = $this->app->db();
        $id = (int) ($a['id'] ?? 0);
        $need = function (bool $allowed, string $message): void {
            if (!$allowed) {
                throw new \DomainException($message);
            }
        };

        $file = $db->one('SELECT * FROM {media} WHERE ido = ?', [$id]) ?? throw new \InvalidArgumentException('The file does not exist. Use list_media.');
        $need($auth->isAdmin() || (int) $file['vlastnik'] === $auth->id(), 'Only the owner of the file or an administrator can change it.');
        if ($name === 'update_media') {
            $changes = array_filter(['nazev' => isset($a['alt']) ? mb_substr(trim((string) $a['alt']), 0, 150) : null, 'popis' => isset($a['caption']) ? mb_substr(trim((string) $a['caption']), 0, 500) : null,
                'autor' => isset($a['author']) ? mb_substr(trim((string) $a['author']), 0, 120) : null], fn (?string $v): bool => $v !== null);
            if (array_key_exists('focal_point', $a)) {
                // 3.58 (A4): the same focal point as Media's detail – images only, "x% y%" in 0–100, the centre stored as ""
                $focal = is_string($a['focal_point']) ? trim((string) preg_replace('/\s+/', ' ', $a['focal_point'])) : null;
                if ($file['nahl_poloha'] === '' || str_ends_with((string) $file['obr_poloha'], '.svg')) {
                    throw new \InvalidArgumentException('Only an image (JPG, PNG, WebP) has a focal point.');
                }
                if ($focal === null || ($focal !== '' && \Kaleta\Builder\Style::focalValue($focal) === null)) {
                    throw new \InvalidArgumentException('focal_point is "x% y%" with both numbers from 0 to 100 (e.g. "30% 40%"), or "" for the centre.');
                }
                $changes['ohnisko'] = $focal === '50% 50%' ? '' : $focal;
            }
            if ($changes !== []) {
                $db->update('media', $changes, ['ido' => $id]);
                \Kaleta\Core\PageCache::clear();
            }

            return ['id' => $id, 'path' => $file['obr_poloha'], 'changed' => array_map(fn (string $k): string => $k === 'ohnisko' ? 'focal_point' : $k, array_keys($changes))];
        }
        $usedAt = array_keys(\Kaleta\Admin\Modules\Media::findUsagesElsewhere($db)[$id] ?? []);
        if ($usedAt !== [] || $db->value('SELECT 1 FROM {media_pouziti} WHERE ido = ? LIMIT 1', [$id]) !== null) {
            throw new \DomainException('The file is still used on the site' . ($usedAt !== [] ? ': ' . implode(', ', array_slice($usedAt, 0, 5)) : ' (in a news item)') . ' – remove it from there first.');
        }
        \Kaleta\Core\Images::delete($file['obr_poloha'], $file['nahl_poloha']);
        \Kaleta\Core\Files::delete($file['obr_poloha']);
        if (\Kaleta\Core\Files::stillOnDisk($file['obr_poloha'])) { // 3.50 (N154): the row stays while its file does
            throw new \DomainException('The file could not be removed from the disk, so it stays in Media – the administrator can check the permissions of the media folder or remove it over FTP.');
        }
        $db->delete('media', ['ido' => $id]);

        return ['deleted' => $id, 'path' => $file['obr_poloha']];
    }

    /** delete_media: the same as update_media */
    private function toolDeleteMedia(string $name, array $a): mixed
    {
        return $this->toolUpdateMedia($name, $a);
    }

    /** list_media_without_alt (2.14, Core\MediaHygiene): images whose description is empty, with where they are used */
    private function toolListMediaWithoutAlt(string $name, array $a): mixed
    {
        $limit = max(1, min(200, (int) ($a['limit'] ?? 50)));
        $report = Language::runWith('en', fn (): array => \Kaleta\Core\MediaHygiene::report($this->app->db()), 'admin-');
        $base = $this->app->request->origin();

        return [
            'total' => count($report['without_alt']),
            'images' => array_map(fn (array $o): array => ['id' => (int) $o['ido'], 'path' => $o['obr_poloha'], 'url' => $base . $this->app->url($o['obr_poloha']),
                'width' => (int) $o['obr_width'], 'height' => (int) $o['obr_height'], 'caption' => $o['popis'], 'used_in' => $o['kde'], 'used_in_news' => (int) $o['v_novinkach']],
                array_slice($report['without_alt'], 0, $limit)),
            'next' => count($report['without_alt']) === 0 ? 'Every image has a description.'
                : 'For each image call update_media with alt: what the image shows in a few words, in the site language (never "image" or the file name). Decorative images get a short neutral description too, since the site reads alt as the image name.',
        ];
    }
}
