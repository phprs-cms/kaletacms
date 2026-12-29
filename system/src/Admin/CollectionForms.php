<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Builder\CollectionCategories;
use Kaleta\Builder\Collections;
use Kaleta\Builder\CollectionSchema;
use Kaleta\Core\Notices;
use Kaleta\Core\Response;
use Kaleta\Core\Validity;

/**
 * The form of a collection item and of a collection, also as the answer to a save that was refused (4.3.2): as in Pages and
 * News the POST itself returns the form with what was typed and the messages. Nothing of it is stored or kept in the session,
 * so it cannot turn up in another item, tab or account. A part of Admin\Modules\Collections.
 */
trait CollectionForms
{
    /**
     * @param array<string, mixed> $k the collection
     * @param array<string, mixed> $p the values the form shows, 'data' decoded
     * @param list<int> $assigned the ticked categories
     * @param array<string, string> $errors field => message of a refused save; '' = the whole form
     * @param array<string, mixed>|null $stored the stored item when $p holds typed values: the rights, the tasks and the link to the site come from it
     */
    private function itemForm(array $k, array $p, array $assigned, array $errors = [], ?array $stored = null): Response
    {
        $stored ??= $p;
        $id = (int) $p['idp'];

        return $this->view('item', $stored['nazev'] !== '' ? $stored['nazev'] : t('New item'), ['k' => $k, 'p' => $p, 'stored' => $stored, 'errors' => $errors,
            // 3.7: the categories to tick, with the names of the item's language
            'categories' => CollectionCategories::choices($this->db, (int) $k['idk'], (string) $p['jazyk']), 'assigned' => $assigned,
            'versions' => $id > 0 ? \Kaleta\Builder\Publisher::listAll($this->db, ['cast' => 'polozka:' . $id]) : [],
            // 3.24: the responsible person; only the stored one is added to the people of the section, never a posted number
            'owners' => \Kaleta\Core\Assignment::candidates($this->db, 'item', (int) ($stored['owner_id'] ?? 0)),
            'thread' => $id > 0 ? $this->commentThread(\Kaleta\Core\Comments::item($id), ['idk' => (int) $k['idk'], 'idp' => $id]) : null, // 3.26
            // 3.27: the item's tasks, with one click for its review date
            'tasks' => $id > 0 ? $this->taskPanel(\Kaleta\Core\Comments::item($id), ['idk' => (int) $k['idk'], 'idp' => $id],
                ['review' => ($stored['review_by'] ?? null) ? (string) $stored['review_by'] : null, 'title' => (string) $stored['nazev']]) : null,
            // the audit trail of a notice (2.11, Core\Notices), newest first
            'noticeLog' => $id > 0 && Notices::isNotices($k) ? array_reverse(Notices::entries($this->db, (int) $k['idk'], $id)) : [],
            // 3.38: the box "Internal prices" – only with the feature and the section Quotes, by its own query (null = no box)
            'internalPrices' => Modules\Quotes::itemBox($this->app, $id)]);
    }

    /**
     * A refused save of an item. The typed values are only shown again (escaped), rich text as the allow-list left it.
     *
     * @param array<string, mixed>|null $previous the stored item of this collection outside the trash; null = a new item
     * @param array<string, string> $data what sanitizeData made of the fields
     * @param array<string, string> $dropped the fields it emptied
     * @param array<string, string> $errors
     */
    private function refusedItem(array $k, ?array $previous, string $language, array $data, array $dropped, array $errors): Response
    {
        $r = $this->request;
        $typed = $r->postMap('data');
        $times = $r->postMap('data_time');
        foreach ($k['pole'] as $f) {
            if ($f['typ'] !== 'html' || isset($dropped[$f['klic']])) {
                $data[$f['klic']] = $f['typ'] === 'termin' ? TimeField::typed($typed[$f['klic']] ?? '', $times[$f['klic']] ?? null) : $typed[$f['klic']] ?? '';
            }
        }
        $text = fn (string $key, int $max): string => mb_substr($r->post($key), 0, $max);
        $p = ['idp' => (int) ($previous['idp'] ?? 0), 'nazev' => $text('nazev', 200), 'seo_link' => $text('seo_link', 150), 'data' => $data, 'poradi' => $r->postInt('poradi'),
            'order_offered' => $text('order_offered', 60), 'zobrazit' => (int) $r->postBool('zobrazit'), 'zverejnit_od' => TimeField::typed(...TimeField::posted($r, 'zverejnit_od')) ?: null, 'jazyk' => $language,
            'valid_until' => Validity::date($r->post('valid_until')), 'review_by' => Validity::date($r->post('review_by')), 'seo_titulek' => $text('seo_titulek', 200), 'popis' => $text('popis', 300),
            'obrazek' => $text('obrazek', 255), 'noindex' => (int) $r->postBool('noindex'), 'canonical_url' => $text('canonical_url', 500), 'owner_id' => $r->postInt('owner_id')];
        $this->flashErrors($errors);

        return $this->itemForm($k, $p, $r->post('kategorie_formular') === '1' ? array_map(intval(...), $r->postList('kategorie')) : ($previous !== null ? CollectionCategories::ofItem($this->db, $p['idp']) : []),
            $errors, $previous ?? ['nazev' => '', 'owner_id' => null] + $p);
    }

    /** @param array<string, mixed> $k @param array<string, string> $errors field => message of a refused save */
    private function collectionForm(array $k, array $errors = []): Response
    {
        return $this->view('form', $k['idk'] > 0 ? $k['heading'] ?? $k['nazev'] : 'New collection', ['k' => $k, 'errors' => $errors, 'otherCollections' => $this->otherCollections((int) $k['idk'])]);
    }

    /** A refused save of a collection: its fields as typed, in their order, with the new ones. @param array<string, mixed>|null $previous @param array<string, string> $errors */
    private function refusedCollection(?array $previous, array $errors): Response
    {
        $r = $this->request;
        $fields = [];
        foreach ($r->postRows('pole') as $row) {
            $row += ['popisek' => '', 'klic' => '', 'typ' => '', 'kolekce' => '', 'moznosti' => ''];
            $key = preg_match(Collections::KEY_PATTERN, $row['klic']) === 1 ? $row['klic'] : '';
            $type = isset(Collections::FIELD_TYPES[$row['typ']]) ? $row['typ'] : 'text';
            if ($key !== '' || $type !== 'text' || trim($row['popisek'] . $row['kolekce'] . $row['moznosti']) !== '') { // the empty rows below the fields are added by the form
                $fields[] = ['klic' => $key, 'popisek' => mb_substr($row['popisek'], 0, 80), 'typ' => $type, 'kolekce' => $row['kolekce'], 'moznosti' => [$row['moznosti']]];
            }
        }
        $k = ['nazev' => mb_substr($r->post('nazev'), 0, 100), 'seo_link' => mb_substr($r->post('seo_link'), 0, 110), 'hidden_redirect' => mb_substr($r->post('hidden_redirect'), 0, 255),
            'detail' => (int) $r->postBool('detail'), 'admin_menu' => (int) $r->postBool('admin_menu'), 'icon' => Collections::icon($r->post('icon')), 'pole' => $fields, 'heading' => $previous['nazev'] ?? ''];
        if (is_array($_POST['schema'] ?? null)) {
            $k['schema_org'] = (string) json_encode(CollectionSchema::sanitize($_POST['schema'], $fields));
            $k['typed_currency'] = mb_substr($r->postMap('schema')['mena'] ?? '', 0, 3);
        }
        $this->flashErrors($errors);

        return $this->collectionForm($k + ($previous ?? ['idk' => 0]), $errors);
    }

    /**
     * @param array<string, mixed> $k the collection
     * @param array<string, mixed> $category as CollectionCategories::byId gives it, id 0 = a new one
     * @param array<string, string> $texts the texts of $language the form shows
     */
    private function categoryForm(array $k, array $category, string $language, array $texts, bool $refused = false): Response
    {
        $parents = array_values(array_filter(CollectionCategories::tree($this->db, (int) $k['idk'], ''), fn (array $c): bool => $c['parent_id'] === null && $c['id'] !== $category['id']));
        $heading = (string) ($category['texts'][$language]['name'] ?? $category['texts']['']['name'] ?? t('New category'));

        return $this->view('category', $heading . ($language !== '' ? ' (' . strtoupper($language) . ')' : ''), ['k' => $k, 'category' => $category, 'language' => $language, 'texts' => $texts, 'parents' => $parents, 'refused' => $refused,
            'hasChildren' => $category['id'] > 0 && $this->db->value('SELECT 1 FROM {collection_categories} WHERE parent_id = ? LIMIT 1', [$category['id']]) !== null]);
    }

    /** A refused save of a category: the form with what was typed; the number of a category of another collection opens nothing of it. */
    private function refusedCategory(array $k, int $id, string $language, string $message): Response
    {
        $r = $this->request;
        $stored = $id > 0 ? CollectionCategories::byId($this->db, $id) : null;
        $stored = $stored !== null && $stored['idk'] === (int) $k['idk'] ? $stored : ['id' => 0, 'idk' => (int) $k['idk'], 'texts' => []];
        $description = mb_substr($r->post('description'), 0, 100000);
        try {
            $description = \Kaleta\Core\HtmlLimits::guard(fn (): string => \Kaleta\Core\WpContent::safeHtml($description));
        } catch (\Kaleta\Core\HtmlTooLarge) { // too large to clean: back as it was typed, escaped in the form
        }
        $this->app->session->flash('chyba', $message);

        return $this->categoryForm($k, ['parent_id' => $r->postInt('parent_id') ?: null, 'image' => mb_substr($r->post('image'), 0, 255), 'sort_order' => $r->postInt('sort_order'), 'visible' => $r->postBool('visible')] + $stored, $language,
            ['name' => mb_substr($r->post('name'), 0, 200), 'slug' => mb_substr($r->post('slug'), 0, 160), 'description' => $description,
                'seo_title' => mb_substr($r->post('seo_title'), 0, 200), 'seo_description' => mb_substr($r->post('seo_description'), 0, 300)], true);
    }

    /**
     * The fields a saved item lost to an invalid value, each with the start of what was typed, so it can be corrected.
     *
     * @param array<string, string> $dropped field key => label (Collections::sanitizeData)
     * @return list<string>
     */
    private function droppedValues(array $dropped): array
    {
        $typed = $this->request->postMap('data');

        return array_map(function (string $key, string $label) use ($typed): string {
            $value = trim((string) preg_replace('/\s+/u', ' ', $typed[$key] ?? ''));

            return $value === '' || mb_strlen($value) > 500 ? $label : $label . ' (' . mb_strimwidth($value, 0, 80, '…') . ')';
        }, array_keys($dropped), $dropped);
    }

    /**
     * The posted fields of an item with the date and the time of a "date and time" field joined (4.7.0, Admin\TimeField) – the
     * value the single field used to send. Without a time it is the whole day; a time that is not understood refuses the save.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<array-key, mixed> $data
     * @param array<string, string> $errors
     * @return array<array-key, mixed>
     */
    private function joinedMoments(array $fields, array $data, array &$errors): array
    {
        $times = $this->request->postMap('data_time');
        foreach ($fields as $f) {
            if ($f['typ'] === 'termin' && is_string($data[$f['klic']] ?? null)) {
                try {
                    $data[$f['klic']] = TimeField::moment($data[$f['klic']], $times[$f['klic']] ?? null, false);
                } catch (\DomainException $e) {
                    $errors['data.' . $f['klic']] = $f['popisek'] . ': ' . $e->getMessage();
                    $data[$f['klic']] = '';
                }
            }
        }

        return $data;
    }

    /** The messages also above the form: the field may be far down it. @param array<string, string> $errors */
    private function flashErrors(array $errors): void
    {
        foreach ($errors as $field => $message) {
            if ($field !== '') { // '' = said already (requirePublish)
                $this->app->session->flash('chyba', $message);
            }
        }
    }
}
