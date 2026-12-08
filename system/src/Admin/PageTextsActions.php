<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Builder\Build;
use Kaleta\Builder\DraftHistory;
use Kaleta\Builder\Edits;
use Kaleta\Builder\PageTexts;
use Kaleta\Core\ChangeLog;
use Kaleta\Core\Language;
use Kaleta\Core\Response;

/** The action "Texts of this page" of Modules\Pages (4.0.7), next to the builder's actions (BuilderActions), which it uses. */
trait PageTextsActions
{
    /**
     * Texts of this page (4.0.7, Builder\PageTexts): the texts of the builder's draft as a plain form – on a phone, where the
     * builder has no room; without JavaScript too. Saving and publishing is what the builder does: the same rights, version
     * check, sanitizer, draft history and publish guards. Only an edited field is written.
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
        $edited = $errors = $seen = [];
        $conflict = false;
        if ($this->request->isPost()) {
            $seen = json_decode($this->request->post('puvodni'), true);
            $edited = PageTexts::edited($_POST['texty'] ?? null, $seen);
            $conflict = !hash_equals(self::computeBuildVersion($json), $this->request->post('verze'));
            $errors = $conflict ? [] : $this->saveTexts($target, $build, $sections, $edited);
            if (!$conflict && $errors === []) {
                return $this->textsSaved($target, $edited !== []);
            }
        }
        $now = []; // after a conflict: what the other person wrote into a text edited here too
        $known = [];
        foreach ($sections as &$section) {
            foreach ($section['fields'] as &$field) {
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
            'changed' => $edited !== [], 'waiting' => $target['koncept'] !== null && $target['koncept'] !== $target['stavba'], 'author' => $e['koncept'],
            'canPublish' => $this->app->auth()->canPublish(), 'preview' => $e['adresa'] . ($target['radek']['zobrazit'] && ($target['koncept'] === null || $target['koncept'] === $target['stavba']) ? '' : '?build=koncept'),
            'dir' => Language::dirAttribute($target['jazyk']),
        ], (string) $target['titulek']);
    }

    /**
     * Writes the edited texts to the draft; a text the sanitizer would cut is an error and nothing is saved.
     *
     * @param list<array<string, mixed>> $sections
     * @param array<string, array{0: string, 1: string}> $edited
     * @return array<string, string> key of the field => what is wrong
     */
    private function saveTexts(array $target, array $build, array $sections, array $edited): array
    {
        $types = [];
        foreach ($sections as $section) {
            $types += array_column(array_filter($section['fields'], fn (array $f): bool => $f['kind'] !== 'locked'), 'type', 'key');
        }
        $edited = array_intersect_key($edited, $types);
        if ($edited === []) {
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
        if ($errors === [] && ($json = Build::toJson($new)) !== ($target['koncept'] ?? $target['stavba'])) {
            $this->saveDraft($target, $json);
            DraftHistory::record($this->app, $target['revize'], $json);
        }

        return $errors;
    }

    /** The answer to a saved form: the draft is stored, "Save and publish" publishes it. */
    private function textsSaved(array $target, bool $edited): Response
    {
        $id = $target['parametry'];
        if (!$edited) {
            ChangeLog::nothingChanged(); // publishing the waiting draft writes its own row
        }
        if ($this->request->post('publikovat') !== '1') {
            return $this->back($edited ? 'The texts are saved as a draft. The site shows them after publishing.' : 'No text was changed.', 'texts', $id);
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

        return $this->back($this->loadBuildTarget()['radek']['zobrazit'] ?? false ? 'Published – changes are live' : 'Published (the page is still hidden – make it public in the page settings)', 'texts', $id);
    }
}
