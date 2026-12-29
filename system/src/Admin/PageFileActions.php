<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Builder\Build;
use Kaleta\Core\Clock;
use Kaleta\Core\Response;
use Kaleta\Core\Routes;

/** Export and import of one page as a JSON file, actions of Modules\Pages (4.7.0: moved here from the module, unchanged). */
trait PageFileActions
{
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
}
