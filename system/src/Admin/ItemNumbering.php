<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Builder\Collections;
use Kaleta\Core\Db;
use Kaleta\Core\Language;
use Kaleta\Core\Response;

/**
 * "Number the items in this order" (4.3.2): a list longer than one page, usually imported, whose items share a number cannot
 * be dragged – one button gives them 10, 20, 30… in the order the site already shows. A part of Admin\Modules\Collections.
 */
trait ItemNumbering
{
    /** The highest order number is 9999, so 10, 20, 30… reaches this many items of a language. */
    private const int NUMBERED_ITEMS = 999;

    /**
     * The languages of a collection whose items outside the trash share an order number: language column => number of its items.
     *
     * @param string|null $language only this language column; null = every one
     * @return array<string, int>
     */
    private function repeatedNumbers(int $idk, ?string $language): array
    {
        return array_map(intval(...), $this->db->pairs('SELECT jazyk, COUNT(*) FROM {kolekce_polozky} WHERE idk = ? AND smazano IS NULL' . ($language !== null ? ' AND jazyk = ?' : '')
            . ' GROUP BY jazyk HAVING COUNT(*) > COUNT(DISTINCT poradi)', $language !== null ? [$idk, $language] : [$idk]));
    }

    /**
     * Numbers the items of each language with repeated numbers, or of the language the list is filtered by. As in Save order
     * neither zmeneno nor a version is written; hidden items count too, so only a role that publishes may do it (3.35, N107).
     */
    protected function actionNumberItems(): Response
    {
        $k = $this->request->isPost() ? Collections::byId($this->db, $this->request->postInt('idk')) : null;
        if ($k === null) {
            return $this->back();
        }
        $list = $this->orderList($k);
        if (!$this->app->auth()->canPublish()) {
            return $this->back(self::LIVE_ITEM_REFUSAL, 'items', $list, 'chyba');
        }
        $idk = (int) $k['idk'];
        $languages = $this->repeatedNumbers($idk, $this->readLanguageFilter()[2]);
        if ($languages !== [] && max($languages) > self::NUMBERED_ITEMS) {
            return $this->back(t('More than %d items of one language cannot be numbered this way – no number was changed.', self::NUMBERED_ITEMS), 'items', $list, 'chyba');
        }
        $changed = $this->db->transactionTwice(function (Db $db) use ($idk, $languages): int {
            $changed = 0;
            foreach (array_keys($languages) as $language) {
                // the order of Builder\Collections::items: equal numbers go by name in the alphabet of that language version
                $byName = $db->sortText('nazev', (string) $language !== '' ? (string) $language : Language::defaults($this->app->settings()));
                foreach ($db->all('SELECT idp, poradi FROM {kolekce_polozky} WHERE idk = ? AND jazyk = ? AND smazano IS NULL ORDER BY poradi, ' . $byName . ', idp FOR UPDATE', [$idk, (string) $language]) as $i => $p) {
                    $number = min(9999, ($i + 1) * 10);
                    if ((int) $p['poradi'] !== $number) {
                        $db->update('kolekce_polozky', ['poradi' => $number], ['idp' => (int) $p['idp']]);
                        $changed++;
                    }
                }
            }

            return $changed;
        });
        if (!$changed) {
            return $this->back('No order number was changed.', 'items', $list, 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, 'collections', 'number_items', mb_substr($k['seo_link'], 0, 80) . ': ' . $changed);
        \Kaleta\Core\PageCache::clear();

        return $this->back('The order of the items was saved.', 'items', $list);
    }

    /** The address of the list the order was sent from: its filter and page. @param array<string, mixed> $k @return array<string, mixed> */
    private function orderList(array $k): array
    {
        $list = ['id' => $k['idk']];
        foreach (['status', 'language', 'category', ...array_map(fn (array $f): string => 'field_' . $f['klic'], $k['pole']), 'search', 'page'] as $name) {
            if ($this->request->get($name) !== '') {
                $list[$name] = $this->request->get($name);
            }
        }

        return $list;
    }
}
