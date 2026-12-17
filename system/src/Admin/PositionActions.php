<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Builder\Collections;
use Kaleta\Builder\Geocoding;
use Kaleta\Core\Response;

/**
 * Positions of collection items from their addresses (4.0.14, Builder\Geocoding) – the Positions screen of a collection with
 * an address and a location field: the notice of what leaves the server, the run (each submission is one batch, the page
 * submits itself with data-auto-odeslat as the CSV import does) and the review table, where a person corrects a position
 * and marks it checked. A part of Admin\Modules\Collections.
 */
trait PositionActions
{
    /** The screen: counts, the notice, the run button and the review table. */
    protected function actionPositions(): Response
    {
        $k = Collections::byId($this->db, $this->request->getInt('id'));

        return $k === null ? $this->error('The collection does not exist.', 404) : $this->positionsView($k, null);
    }

    /** One batch of the search (POST); the page submits itself again while something is left. */
    protected function actionPositionsRun(): Response
    {
        $k = $this->request->isPost() ? Collections::byId($this->db, $this->request->postInt('idk')) : null;
        if ($k === null) {
            return $this->back('The collection does not exist.', type: 'chyba');
        }
        $refusal = Geocoding::refusal($this->app, $k);
        if ($refusal !== null) {
            return $this->back(t($refusal), 'positions', ['id' => (int) $k['idk']], 'chyba');
        }
        @set_time_limit(60);
        $result = Geocoding::step($this->app, $k, 8.0, 7);

        return $this->positionsView(Collections::byId($this->db, (int) $k['idk']) ?? $k, $result);
    }

    /**
     * Positions a person typed in the review table: each changed one is saved and marked checked by hand. Review (4.0.14): a row
     * counts as changed against the value the form showed (the hidden JSON field puvodni, shownPositions), not against what is
     * stored now – a row whose stored position changed meanwhile (a run, a colleague, an import) is left as it is and counted,
     * never cleared by a stale form. Review round 3: the shown values travel as ONE field, so the table of 500 rows stays at
     * 503 input variables, under PHP's default max_input_vars of 1000 (two inputs a row dropped the last row's).
     */
    protected function actionPositionsSave(): Response
    {
        $k = $this->request->isPost() ? Collections::byId($this->db, $this->request->postInt('idk')) : null;
        $fields = $k === null ? null : Geocoding::fields($k);
        if ($k === null || $fields === null) {
            return $this->back('The collection does not exist.', type: 'chyba');
        }
        if (!$this->app->auth()->canPublish()) {
            return $this->back(t(Geocoding::ROLE_REFUSAL), 'positions', ['id' => (int) $k['idk']], 'chyba');
        }
        $stored = array_column(Geocoding::rows($this->db, $k), 'location', 'id');
        $typed = $this->request->postMap('poloha');
        $shown = self::shownPositions($this->request->post('puvodni'));
        $withAccuracy = Geocoding::hasAccuracyField($k);
        $saved = 0;
        $invalid = 0;
        $meanwhile = 0;
        foreach ($typed as $idp => $value) {
            $idp = (int) $idp;
            $before = trim($shown[$idp] ?? '');
            if (!array_key_exists($idp, $stored) || !array_key_exists($idp, $shown) || trim($value) === $before) {
                continue; // not in this collection any more, not from the table, or not changed by the person
            }
            if ($stored[$idp] !== $before) {
                $meanwhile++;
                continue;
            }
            $location = Collections::cleanLocation($value);
            if ($location === null) {
                $invalid++;
                continue;
            }
            if ($location !== $stored[$idp] && Geocoding::write($this->app, $k, $fields['location'], $idp, $location, $withAccuracy ? 'checked' : null, true)) {
                $saved++;
            }
        }
        if ($saved > 0) {
            \Kaleta\Core\PageCache::clear();
            \Kaleta\Core\ChangeLog::write($this->app, 'collections', 'positions', mb_substr($k['seo_link'] . ': ' . $saved, 0, 80));
        }
        $message = $invalid > 0 ? t('Positions saved: %d. Not a position (left as it was): %d – write "latitude, longitude", e.g. 50.0875, 14.4214.', $saved, $invalid) : t('Positions saved: %d.', $saved);
        if ($meanwhile > 0) {
            $message .= ' ' . t('Changed in the meantime and left as they are now: %d – check them in the table.', $meanwhile);
        }

        return $this->back($message, 'positions', ['id' => (int) $k['idk']], $invalid > 0 || $meanwhile > 0 ? 'chyba' : 'ok');
    }

    /**
     * The values the review table showed, from its hidden JSON field ({"<item id>": "<location>"}): ids are whole numbers,
     * values strings; anything else (junk, nesting, a broken field) is dropped – a row without a shown value is not saved.
     *
     * @return array<int, string>
     */
    public static function shownPositions(string $json): array
    {
        $decoded = json_decode($json, true, 3);
        $shown = [];
        foreach (is_array($decoded) ? $decoded : [] as $id => $value) {
            if (is_string($value) && preg_match('/^[1-9]\d{0,9}$/D', (string) $id) === 1) {
                $shown[(int) $id] = $value;
            }
        }

        return $shown;
    }

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed>|null $result the batch that just ran (Geocoding::step), null = the screen opened
     */
    private function positionsView(array $k, ?array $result): Response
    {
        $fields = Geocoding::fields($k);
        $rows = Geocoding::rows($this->db, $k);
        $order = ['' => 1, 'town' => 2, 'street' => 3, 'address' => 4, 'checked' => 5];
        // missing positions first, then the least precise ones – the rows a person should look at
        usort($rows, fn (array $a, array $b): int => [$a['location'] === '' ? 0 : ($order[$a['accuracy']] ?? 1), $a['id']] <=> [$b['location'] === '' ? 0 : ($order[$b['accuracy']] ?? 1), $b['id']]);
        $plan = $fields === null ? ['missing' => 0, 'left' => 0, 'send' => 0, 'requests' => 0, 'not_found' => [], 'not_found_count' => 0] : Geocoding::plan($this->app, $k, $rows);

        return $this->view('positions', t('Positions of items: %s', $k['nazev']), [
            'k' => $k, 'fields' => $fields, 'rows' => array_slice($rows, 0, 500), 'total' => count($rows), 'plan' => $plan, 'result' => $result,
            'refusal' => $fields === null ? null : Geocoding::refusal($this->app, $k),
            'running' => $result !== null && $result['stopped'] === null && $plan['left'] > 0,
            'canSave' => $this->app->auth()->canPublish(), // review (4.0.14): without it the table is read-only, nothing typed is lost
            // review round 3 (F4): a cleared position stays empty only under the accuracy field ('checked'); without it the next
            // run looks the item up again – 'later' (the first run adds the field) or 'never' (30 fields, or the key taken)
            'clearing' => Geocoding::hasAccuracyField($k) ? 'stays' : (Geocoding::accuracyFieldType($k) !== '' || count((array) ($k['pole'] ?? [])) >= Geocoding::MAX_FIELDS ? 'never' : 'later'),
        ]);
    }
}
