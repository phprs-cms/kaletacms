<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Builder\Build;
use Kaleta\Builder\DraftHistory;
use Kaleta\Builder\Edits;
use Kaleta\Builder\PageTexts;
use Kaleta\Builder\SampleContent;
use Kaleta\Core\ChangeLog;
use Kaleta\Core\Files;
use Kaleta\Core\Images;
use Kaleta\Core\Language;
use Kaleta\Core\Response;

/** The action "Texts of this page" of Modules\Pages (4.0.7), next to the builder's actions (BuilderActions), which it uses. */
trait PageTextsActions
{
    /**
     * Texts of this page (4.0.7, Builder\PageTexts): the texts of the builder's draft as a plain form – on a phone, where the
     * builder has no room; without JavaScript too. Saving and publishing is what the builder does: the same rights, version
     * check, sanitizer, draft history and publish guards. Only an edited field is written. 4.7.0: the page's own pictures too –
     * a new photo goes through Media like any upload and changes only the address of the picture in the draft.
     */
    protected function actionTexts(): Response
    {
        $target = $this->loadBuildTarget();
        if ($target === null) {
            return $this->error('Page does not exist.', 404);
        }
        $json = $target['koncept'] ?? $target['stavba'];
        $build = Build::fromJson($json);
        if ($build === null) {
            return Response::redirect($this->url('edit', $target['parametry'])); // a text page has its text in the form
        }
        $sections = PageTexts::sections($build);
        $left = PageTexts::limit();
        $all = count(array_merge(...array_column($sections, 'fields'))) <= $left;
        foreach ($sections as $i => $section) {
            $sections[$i]['fields'] = array_slice($section['fields'], 0, $left);
            $left -= count($sections[$i]['fields']);
        }
        $sections = array_values(array_filter($sections, fn (array $section): bool => $section['fields'] !== []));
        $edited = $errors = $seen = $photos = [];
        $conflict = false;
        if ($this->request->isPost()) {
            $seen = json_decode($this->request->post('puvodni'), true);
            $edited = PageTexts::edited($_POST['texty'] ?? null, $seen);
            $photos = $this->sentPhotos($sections);
            $conflict = !hash_equals(self::computeBuildVersion($json), $this->request->post('verze'));
            $errors = $conflict ? [] : $this->saveTexts($target, $build, $sections, $edited, $photos);
            if (!$conflict && $errors === []) {
                return $this->textsSaved($target, $edited !== [], $photos !== []);
            }
        }
        $now = []; // after a conflict: what the other person wrote into a text edited here too
        $known = [];
        // 4.7.0: the sample texts of the draft with links to their fields – whenever the form of a visible page is opened, of a hidden one after publishing
        $published = $this->app->session->get('texts_published') === (int) $target['radek']['ids']; // from this form, a moment ago
        if ($published) {
            $this->app->session->set('texts_published', null);
        }
        $samples = $published || ($target['radek']['zobrazit'] && !$this->request->isPost()) ? self::samplesOf($target, $sections) : [];
        foreach ($sections as &$section) {
            foreach ($section['fields'] as &$field) {
                if ($field['kind'] === 'photo') {
                    $sent = $photos[explode('.', $field['key'])[0]] ?? null;
                    // a refused form: a picture picked in Media stays picked, a file has to be chosen again (browsers do not keep it)
                    $field += ['preview' => $this->photoPreview($field['value']), 'chosen' => is_string($sent) ? $sent : '', 'chosenPreview' => is_string($sent) ? $this->photoPreview($sent) : '', 'again' => is_array($sent)];
                    continue;
                }
                $field['mark'] = PageTexts::mark($field['kind'], $field['value']);
                if ($field['kind'] === 'locked') {
                    continue;
                }
                $known[$field['key']] = true;
                if (!isset($edited[$field['key']])) {
                    continue;
                }
                [$kind, $typed] = $edited[$field['key']];
                if ($conflict && $seen[$field['key']] !== $field['mark']) {
                    $now[$field['key']] = $field['kind'] === 'rich' ? trim(html_entity_decode(strip_tags($field['value']), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : $field['value'];
                }
                // the other person added or removed formatting: what was typed goes to the editor, as formatted text
                if ($kind !== $field['kind']) {
                    $typed = $kind === 'plain' ? PageTexts::toStored($field['type'], $kind, $typed, '') : $typed;
                    $field['mark'] = PageTexts::mark('rich', $field['value']);
                    $field['kind'] = 'rich';
                }
                $field['value'] = $typed;
            }
        }
        unset($section, $field);
        $lost = array_filter($edited, fn (string $key): bool => !isset($known[$key]), ARRAY_FILTER_USE_KEY); // the other person removed the element
        $e = $this->describeTarget($target);

        return $this->view('texts', 'Texts of this page', [
            'id' => (int) $target['radek']['ids'], 'title' => $target['titulek'], 'sections' => $sections, 'all' => $all, 'version' => self::computeBuildVersion($json), 'errors' => $errors, 'conflict' => $conflict,
            'now' => $now, 'lost' => array_map(fn (array $f): string => $f[0] === 'rich' ? trim(html_entity_decode(strip_tags($f[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : $f[1], array_values($lost)),
            'lostPhoto' => $conflict && $this->photoWithoutPlace($sections), 'samples' => $samples, 'published' => $published, 'visible' => (bool) $target['radek']['zobrazit'],
            'changed' => $edited !== [] || $photos !== [], 'waiting' => $target['koncept'] !== null && $target['koncept'] !== $target['stavba'], 'author' => $e['koncept'],
            'canPublish' => $this->app->auth()->canPublish(), 'preview' => $e['adresa'] . ($target['radek']['zobrazit'] && ($target['koncept'] === null || $target['koncept'] === $target['stavba']) ? '' : '?build=koncept'),
            'dir' => Language::dirAttribute($target['jazyk']),
        ], (string) $target['titulek']);
    }

    /**
     * Writes the edited texts to the draft; a text the sanitizer would cut is an error and nothing is saved.
     *
     * @param list<array<string, mixed>> $sections
     * @param array<string, array{0: string, 1: string}> $edited
     * @param array<string, string|array<string, mixed>> $photos sentPhotos()
     * @return array<string, string> key of the field => what is wrong
     */
    private function saveTexts(array $target, array $build, array $sections, array $edited, array $photos): array
    {
        $types = [];
        foreach ($sections as $section) {
            $types += array_column(array_filter($section['fields'], fn (array $f): bool => !in_array($f['kind'], ['locked', 'photo'], true)), 'type', 'key');
        }
        $edited = array_intersect_key($edited, $types);
        if ($edited === [] && $photos === []) {
            return [];
        }
        $values = [];
        foreach ($edited as $key => [$kind, $typed]) {
            $values[$key] = PageTexts::toStored($types[$key], $kind, $typed, PageTexts::stored($build, $key));
        }
        $new = $build;
        foreach (array_chunk(PageTexts::operations($build, $values), Edits::MAX_OPERATIONS) as $operations) {
            $new = Edits::apply($new, $operations);
        }
        [$new] = Build::sanitize($new, $this->app->auth()->isAdmin(), $build);
        $errors = [];
        foreach ($edited as $key => [$kind, $typed]) {
            if (!PageTexts::survived($kind, $types[$key], $typed, PageTexts::stored($new, $key))) {
                $errors[$key] = t('This text is too long or holds something that cannot be here, such as the character <. Shorten it or write it differently.');
            }
        }
        if ($errors === [] && $photos !== []) {
            [$new, $errors] = $this->replacePhotos($new, $photos);
        }
        if ($errors === [] && ($json = Build::toJson($new)) !== ($target['koncept'] ?? $target['stavba'])) {
            $this->saveDraft($target, $json);
            DraftHistory::record($this->app, $target['revize'], $json);
        }

        return $errors;
    }

    /**
     * The new photos of the form (4.7.0), only for the pictures it offers: id of the element => the uploaded file, or the
     * address of a picture picked in Media (a file goes first; the address the picture already has is no change).
     *
     * @param list<array<string, mixed>> $sections
     * @return array<string, string|array<string, mixed>>
     */
    private function sentPhotos(array $sections): array
    {
        $files = $_FILES['foto'] ?? [];
        $picked = is_array($_POST['z_medii'] ?? null) ? $_POST['z_medii'] : [];
        $photos = [];
        foreach (array_merge(...array_column($sections, 'fields')) as $field) {
            if ($field['kind'] !== 'photo') {
                continue;
            }
            $id = explode('.', $field['key'])[0];
            if (is_array($files['error'] ?? null) && is_int($files['error'][$id] ?? null) && $files['error'][$id] !== UPLOAD_ERR_NO_FILE) {
                $photos[$id] = array_map(fn (array $column): mixed => $column[$id] ?? null, $files);
            } elseif (is_string($picked[$id] ?? null) && $picked[$id] !== '' && $picked[$id] !== $field['value']) {
                $photos[$id] = $picked[$id];
            }
        }

        return $photos;
    }

    /**
     * Whether a photo was chosen for a picture that is no longer in the form – the other person removed it meanwhile.
     *
     * @param list<array<string, mixed>> $sections
     */
    private function photoWithoutPlace(array $sections): bool
    {
        $files = $_FILES['foto']['error'] ?? null;
        $picked = $_POST['z_medii'] ?? null;
        $sent = array_filter(is_array($files) ? $files : [], fn (mixed $error): bool => $error !== UPLOAD_ERR_NO_FILE)
            + array_filter(is_array($picked) ? $picked : [], fn (mixed $address): bool => $address !== '');
        $offered = array_filter(array_merge(...array_column($sections, 'fields')), fn (array $field): bool => $field['kind'] === 'photo');

        return array_diff_key($sent, array_flip(array_map(fn (array $field): string => explode('.', $field['key'])[0], $offered))) !== [];
    }

    /**
     * Puts the new photos into the build: only the address changes – the size, the link and the classes of the picture stay.
     * When one photo is refused, the files stored for the others are deleted again and nothing changes.
     *
     * @param array<string, string|array<string, mixed>> $photos sentPhotos()
     * @return array{0: array<string, mixed>, 1: array<string, string>} [the build, key of the field => what is wrong]
     */
    private function replacePhotos(array $build, array $photos): array
    {
        $values = $errors = $stored = [];
        foreach ($photos as $id => $photo) {
            $path = '';
            if (is_string($photo)) {
                $base = $this->request->basePath() . '/';
                $path = (string) $this->db->value("SELECT obr_poloha FROM {media} WHERE obr_poloha = ? AND nahl_poloha <> '' AND staged_at IS NULL", [str_starts_with($photo, $base) ? substr($photo, strlen($base)) : $photo]);
                if ($path === '') {
                    $errors[$id . '.src'] = t('This picture is not in Media – choose another one.');
                }
            } else {
                $name = (string) ($photo['name'] ?? '');
                try {
                    if (preg_match('/\.hei[cf]$/i', $name)) {
                        throw new \RuntimeException('A photo in the HEIC format cannot be shown on the web. Save it as JPG first, or take a new one here.');
                    }
                    if (Files::isAttachment($name)) {
                        throw new \RuntimeException('Only JPG, PNG, WebP and GIF images are allowed.');
                    }
                    $stored[] = $file = Modules\Media::store($this->app, $photo);
                    $path = $file['obr_poloha'];
                } catch (\RuntimeException $e) {
                    $errors[$id . '.src'] = t($e->getMessage());
                }
            }
            $values[$id . '.src'] = $this->app->url($path);
        }
        if ($errors === []) {
            $new = $build;
            foreach (array_chunk(PageTexts::operations($build, $values), Edits::MAX_OPERATIONS) as $operations) {
                $new = Edits::apply($new, $operations);
            }

            return [Build::sanitize($new, $this->app->auth()->isAdmin(), $build)[0], []];
        }
        foreach ($stored as $file) {
            Images::delete($file['obr_poloha'], $file['nahl_poloha']);
            $this->db->delete('media', ['ido' => $file['ido']]);
        }

        return [$build, $errors];
    }

    /** The address of the small picture for the form: the thumbnail from the upload when there is one. */
    private function photoPreview(string $src): string
    {
        if ($src === '' || preg_match('#^(https?:)?//#', $src)) {
            return $src;
        }
        $base = $this->request->basePath() . '/';
        $path = ltrim(str_starts_with($src, $base) ? substr($src, strlen($base)) : $src, '/');
        $thumbnail = (string) preg_replace('/\.(jpg|png|webp)$/D', '-nahled.$1', $path);

        return Modules\Media::freshUrl($this->app, Files::isFile(KALETA_ROOT . '/' . $thumbnail) ? $thumbnail : $path);
    }

    /**
     * Every sample text of what the form shows: what SampleContent knows, then the placeholders in the other fields.
     *
     * @param list<array<string, mixed>> $sections PageTexts::sections
     * @return list<array{text: string, field: ?string}> field = its key in the form
     */
    private static function samplesOf(array $target, array $sections): array
    {
        $build = Build::fromJson($target['koncept'] ?? $target['stavba']) ?? [];
        $every = PageTexts::sections($build);
        $offered = array_column(array_merge(...array_column($sections, 'fields')), 'key', 'key'); // a page may have more texts than one form takes
        $out = $taken = $named = [];
        foreach (array_merge(...SampleContent::all($build)) as $found) {
            $same = $found['id'] . ' ' . $found['text'];
            $field = PageTexts::fieldOf($every, (string) $found['id'], $found['text'], $taken[$same] ?? []);
            if ($field === null || !in_array($field, $taken[$same] ?? [], true)) { // the same words twice in one field are one line
                $taken[$same][] = (string) $field;
                $named[(string) $field] = true;
                $out[] = ['text' => $found['text'], 'field' => $offered[(string) $field] ?? null];
            }
        }
        foreach (PageTexts::placeholders($every) as $found) {
            if (!isset($named[$found['key']])) {
                $out[] = ['text' => $found['text'], 'field' => $offered[$found['key']] ?? null];
            }
        }

        return $out;
    }

    /** The answer to a saved form: the draft is stored, "Save and publish" publishes it. */
    private function textsSaved(array $target, bool $texts, bool $photos): Response
    {
        $id = $target['parametry'];
        ChangeLog::nothingChanged(); // no second row: the draft has its own line (Core\DraftAttribution), publishing too
        if ($this->request->post('publikovat') !== '1') {
            return $this->back(match (true) {
                $photos => 'The changes are saved as a draft. The site shows them after publishing.',
                $texts => 'The texts are saved as a draft. The site shows them after publishing.',
                default => 'No text was changed.',
            }, 'texts', $id);
        }
        if (!$this->app->auth()->canPublish()) {
            return $this->back('Only an editor or administrator can publish. Your changes stay saved as a draft.', 'texts', $id, 'chyba');
        }
        $target = $this->loadBuildTarget() ?? $target; // with the draft saved a moment ago
        if ($target['koncept'] === null) {
            return $this->back('There is nothing to publish.', 'texts', $id);
        }
        if (($refusal = $this->publishBuild($target)) !== null) {
            return $this->back($refusal, 'texts', $id, 'chyba');
        }

        // 4.7.0: sample texts that went out with the page are named in the form – after publishing, it blocks nothing
        $target = $this->loadBuildTarget() ?? $target;
        $visible = (bool) $target['radek']['zobrazit'];
        if (self::samplesOf($target, []) !== []) {
            $this->app->session->set('texts_published', (int) $target['radek']['ids']);
            if ($visible) {
                return $this->back('', 'texts', $id); // the note says that it is published
            }
        }

        return $this->back($visible ? 'Published – changes are live' : 'Published (the page is still hidden – make it public in the page settings)', 'texts', $id);
    }
}
