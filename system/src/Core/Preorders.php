<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Pre-orders for pickup (4.1.0): a restaurant, a bakery, a butcher. The visitor picks dishes of a collection (the menu,
 * a number field holds the price), a day and a pickup slot, leaves a name, phone and e-mail and pays at the counter –
 * by card, QR payment or cash. Nothing is paid online. The kitchen sees the day in Workspace → Pre-orders.
 *
 *  - The menu is a collection the site already has (setting preorder_collection, price field preorder_price_field):
 *    visible items with a price are offered, grouped by their first category. An order copies the names and prices.
 *  - Pickup slots follow the site's opening hours (Core\Hours, exceptions included), or an own week in preorder_hours
 *    written the same way; every preorder_slot_minutes from the opening, at most preorder_capacity orders each.
 *  - A day is orderable until preorder_cutoff_time on the day before (23:59 = until midnight); never today, at most
 *    preorder_horizon_days ahead. Only the slots of the hours are offered; an order outside them (the hours, the slot
 *    length or a closure changed later) keeps its place in the kitchen's list but opens no slot for others.
 *  - Placing an order (place()) locks the row of its slot in ka_preorder_slots with one statement and counts again, so
 *    two visitors never both get the last place; a double submit of the same order inside the lock gives back the first.
 *  - The pure functions (slots(), deadline(), orderable(), lines(), price(), ibanValid(), qrPayment()) are tested without
 *    a database (tools/tests/unit/6740-*), ordering against a database by smoke 6740.
 *  - Packaging (boxes, bags) is not priced on the web: the counter counts it at pickup and adds it to what is paid
 *    (hand()). The payment is recorded with the hand-out, so the day ends with a cash, card and QR total.
 *  - An order is personal data: it follows the enquiry retention (purge()), like bookings.
 */
final class Preorders
{
    /** status => label (admin, translated with t()); own texts, not the buttons' – Czech needs "Přijato", not "Nový" */
    public const array STATUSES = ['new' => 'Received', 'preparing' => 'Preparing', 'ready' => 'Ready for pickup', 'handed' => 'Handed out', 'no_show' => 'Not collected', 'cancelled' => 'Cancelled'];

    /** Statuses the kitchen may set by hand on a running order (hand() and cancel() have their own steps). */
    public const array KITCHEN_STATUSES = ['new', 'preparing', 'ready'];
    public const array OPEN_STATUSES = [...self::KITCHEN_STATUSES, 'no_show']; // not handed out yet: the packaging may change, the hand-out may come

    /** method => label */
    public const array PAYMENTS = ['card' => 'Card', 'qr' => 'QR payment', 'cash' => 'Cash'];

    /** The settings with their defaults (Settings::DEFAULTS has the same). */
    public const array SETTINGS = ['preorder_collection' => '', 'preorder_price_field' => 'cena', 'preorder_hours' => '', 'preorder_slot_minutes' => 30,
        'preorder_capacity' => 3, 'preorder_cutoff_time' => '23:59', 'preorder_horizon_days' => 14, 'preorder_payments' => 'card,qr,cash',
        'preorder_paused' => 0, 'preorder_currency' => 'Kč', 'preorder_account' => '', 'preorder_kitchen_email' => '', 'preorder_no_show_minutes' => 30];

    /** At most this many pieces of one dish and this many different dishes in one order. */
    public const int MAX_QUANTITY = 50;
    public const int MAX_LINES = 60;

    /** At most this many pieces in one order and this many orders of one e-mail waiting for pickup – more is for a phone call. */
    public const int MAX_PIECES = 200;
    public const int MAX_OPEN_PER_EMAIL = 3;

    /** 4.1.2: how long an order waits for another of the same address or e-mail before it is told to try again ('retry'). */
    public const int LOCK_SECONDS = 5;

    /** A second identical order of the same e-mail for the same slot within this many minutes is a double submit. */
    public const int DOUBLE_SUBMIT_MINUTES = 10;

    /** At most this many dishes of the menu are read (as many as one query of a Collection list). */
    public const int MENU_LIMIT = 500;

    public const string DAY_PATTERN = '/^\d{4}-\d{2}-\d{2}$/D';
    public const string TIME_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/D';

    /** The feature is on (Core\Extensions 'preorders'): off, the admin module, the element and the public addresses are gone. */
    public static function isOn(Settings $settings): bool
    {
        return Extensions::isEnabled($settings, 'preorders');
    }

    /* ---------- the menu ---------- */

    /**
     * The collection that is the menu (its row of ka_kolekce), null when none is set or it no longer exists.
     *
     * @return array<string, mixed>|null
     */
    public static function collection(App $app): ?array
    {
        $slug = $app->settings()->get('preorder_collection');

        return $slug === '' ? null : $app->db()->one('SELECT * FROM {kolekce} WHERE seo_link = ?', [$slug]);
    }

    /**
     * The visible items of a collection in one language, in the order of the administration (order, then name in the
     * alphabet of the site) – what a Collection list shows, read here because Core does not call the builder.
     *
     * @return list<array{idp: int, nazev: string, data: array<string, mixed>}>
     */
    private static function items(Db $db, int $idk, string $language): array
    {
        $rows = $db->all('SELECT idp, nazev, data FROM {kolekce_polozky} WHERE idk = ? AND zobrazit = 1 AND jazyk = ? ORDER BY poradi, ' . $db->sortText('nazev') . ' LIMIT ' . self::MENU_LIMIT,
            [$idk, $language]);

        return array_map(fn (array $r): array => ['idp' => (int) $r['idp'], 'nazev' => (string) $r['nazev'], 'data' => json_decode((string) $r['data'], true) ?: []], $rows);
    }

    /** A price written by the administrator ("1 200", "12,50") as a number; 0 when empty or not a number (as the Form element reads it). */
    public static function price(mixed $value): float
    {
        $v = str_replace([' ', "\u{a0}", ','], ['', '', '.'], is_scalar($value) ? (string) $value : '');

        return is_numeric($v) ? (float) $v : 0.0;
    }

    /**
     * The dishes on offer, grouped by their first category in the order of the administration: visible items of the
     * menu collection in the site language with a price above zero.
     *
     * @return list<array{group: string, items: list<array{id: int, name: string, description: string, price: float, allergens: string}>}>
     */
    public static function menu(App $app, string $language = ''): array
    {
        $collection = self::collection($app);
        if ($collection === null) {
            return [];
        }
        $priceField = $app->settings()->get('preorder_price_field');
        $items = self::items($app->db(), (int) $collection['idk'], $language);
        $groups = self::categoryNames($app->db(), (int) $collection['idk'], array_map(fn (array $i): int => (int) $i['idp'], $items), $language);
        $out = [];
        foreach ($items as $item) {
            $price = round(self::price($item['data'][$priceField] ?? ''), 2); // rounded once: the lines and the total agree
            if ($price <= 0) {
                continue;
            }
            [$order, $group] = $groups[(int) $item['idp']] ?? [PHP_INT_MAX, ''];
            $out[$order . "\0" . $group][] = ['id' => (int) $item['idp'], 'name' => (string) $item['nazev'], 'description' => self::text($item['data']['popis'] ?? ''),
                'price' => $price, 'allergens' => self::text($item['data']['alergeny'] ?? '')];
        }
        ksort($out, SORT_NATURAL);
        $result = [];
        foreach ($out as $key => $list) {
            $result[] = ['group' => (string) substr((string) $key, (int) strpos((string) $key, "\0") + 1), 'items' => $list];
        }

        return $result;
    }

    /**
     * The first category of each item: [sort order of the category, its name]. Only a heading of the order form, so a
     * category without a public page (hidden) counts too (4.1.1) – after the visible ones, which a dish keeps as its group.
     *
     * @param list<int> $ids
     * @return array<int, array{0: int, 1: string}>
     */
    private static function categoryNames(Db $db, int $idk, array $ids, string $language): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $db->all('SELECT ic.idp, c.sort_order, COALESCE(tl.name, td.name, \'\') AS name FROM {collection_item_categories} ic
            JOIN {collection_categories} c ON c.id = ic.category_id AND c.idk = ?
            LEFT JOIN {collection_category_texts} tl ON tl.category_id = c.id AND tl.language = ?
            LEFT JOIN {collection_category_texts} td ON td.category_id = c.id AND td.language = \'\'
            WHERE ic.idp IN (' . implode(',', array_map(intval(...), $ids)) . ') ORDER BY c.visible DESC, c.sort_order, c.id', [$idk, $language]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['idp']] ??= [(int) $r['sort_order'], (string) $r['name']];
        }

        return $out;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim(strip_tags((string) $value)) : '';
    }

    /* ---------- days and slots (pure) ---------- */

    /**
     * The slot starts of one day: every $minutes from each opening while the whole slot fits before the closing
     * (hours past midnight end with the day, Hours::closing).
     *
     * @param list<array{0: string, 1: string}> $ranges [opens, closes] "HH:MM"
     * @return list<string> "HH:MM"
     */
    public static function slots(array $ranges, int $minutes): array
    {
        $minutes = max(5, min(240, $minutes));
        $out = [];
        foreach ($ranges as [$from, $to]) {
            $start = self::minute($from);
            $end = self::minute($to === '00:00' ? '24:00' : Hours::closing($from, $to)); // 0:00-0:00 is a pickup point open all day, as in 4.1.0
            for ($m = $start; $m + $minutes <= $end; $m += $minutes) {
                $out[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    private static function minute(string $time): int
    {
        [$h, $m] = array_map(intval(...), explode(':', $time) + [1 => '0']);

        return $h * 60 + $m;
    }

    /** Is it a real calendar day written YYYY-MM-DD (not 2027-02-30 or 2026-12-32)? */
    public static function validDay(string $day): bool
    {
        if (!preg_match(self::DAY_PATTERN, $day)) {
            return false;
        }
        [$y, $m, $d] = array_map(intval(...), explode('-', $day));

        return checkdate($m, $d, $y);
    }

    /** The last moment to order for a day: the cut-off time on the day before (23:59 means until 23:59:59); long past for a day that does not exist. */
    public static function deadline(string $day, string $cutoff): \DateTimeImmutable
    {
        $cutoff = preg_match(self::TIME_PATTERN, $cutoff) ? $cutoff : '23:59';
        $before = (new \DateTimeImmutable(self::validDay($day) ? $day : '1970-01-02'))->modify('-1 day')->format('Y-m-d');

        return new \DateTimeImmutable($before . ' ' . $cutoff . ':59');
    }

    /** May a visitor still order for this day: a real day after today, before its deadline, within the horizon. */
    public static function orderable(string $day, \DateTimeImmutable $now, string $cutoff, int $horizonDays): bool
    {
        if (!self::validDay($day) || $day <= $now->format('Y-m-d')) {
            return false;
        }
        if ($day > $now->modify('+' . max(1, $horizonDays) . ' days')->format('Y-m-d')) {
            return false;
        }

        return $now <= self::deadline($day, $cutoff);
    }

    /* ---------- days and slots (with the site) ---------- */

    /**
     * The week of pickup: the own hours in preorder_hours, otherwise the site's opening hours.
     *
     * @return array<string, list<array{0: string, 1: string}>>
     */
    public static function week(Settings $s): array
    {
        $own = trim($s->get('preorder_hours'));
        if ($own === '') {
            return Hours::week($s);
        }
        $week = array_fill_keys(Hours::DAYS, []);
        foreach (Hours::parseOpeningHours($own, Language::defaults($s)) ?? [] as $row) {
            foreach ($row['dny'] as $day) {
                $week[$day][] = [$row['od'], $row['do']];
            }
        }

        return $week;
    }

    /**
     * The slots of one day with how many orders each already has (cancelled ones free their place). Only the slots of the
     * hours are offered; $outsideToo adds the times that hold orders outside them – the kitchen's list, never the form.
     *
     * @return array<string, int> "HH:MM" => orders
     */
    public static function dayLoad(App $app, string $day, bool $outsideToo = false): array
    {
        return self::loads($app, [$day], $outsideToo)[$day] ?? [];
    }

    /**
     * dayLoad() for several days with one query of the orders (the form shows up to 90 days).
     *
     * @param list<string> $days
     * @return array<string, array<string, int>> day => "HH:MM" => orders
     */
    public static function loads(App $app, array $days, bool $outsideToo = false): array
    {
        $days = array_values(array_unique(array_filter($days, self::validDay(...))));
        if ($days === []) {
            return [];
        }
        $s = $app->settings();
        $week = self::week($s);
        // a pickup day is in the future: the exceptions still to come are enough (the oldest of a long history would push
        // the newest closures out of the read); the kitchen's list of a past day reads the past ones too
        $exceptions = Hours::exceptions($app->db(), min($days) < Clock::today());
        $out = [];
        foreach ($days as $day) {
            $out[$day] = array_fill_keys(self::slots(Hours::day($week, $exceptions, new \DateTimeImmutable($day))['ranges'], $s->int('preorder_slot_minutes')), 0);
        }
        $rows = $app->db()->all("SELECT pickup_day, pickup_time, COUNT(*) AS n FROM {preorders} WHERE pickup_day IN (" . implode(',', array_fill(0, count($days), '?'))
            . ") AND status <> 'cancelled' GROUP BY pickup_day, pickup_time", $days);
        foreach ($rows as $r) {
            $day = substr((string) $r['pickup_day'], 0, 10);
            if (isset($out[$day][(string) $r['pickup_time']]) || $outsideToo) {
                $out[$day][(string) $r['pickup_time']] = (int) $r['n'];
            }
        }
        foreach ($out as &$load) {
            ksort($load);
        }

        return $out;
    }

    /**
     * The days a visitor may choose from now on: each with its slots and the free places, closed days included (shown
     * as closed). Empty when the menu is not set. A pause changes nothing here: place() refuses the orders.
     *
     * @return list<array{day: string, open: bool, slots: array<string, int>}> slot => free places
     */
    public static function days(App $app, ?\DateTimeImmutable $now = null): array
    {
        $s = $app->settings();
        if (self::collection($app) === null) {
            return [];
        }
        $now ??= new \DateTimeImmutable(Clock::now());
        $capacity = max(1, $s->int('preorder_capacity'));
        $days = [];
        for ($i = 1; $i <= max(1, $s->int('preorder_horizon_days')); $i++) {
            $day = $now->modify('+' . $i . ' days')->format('Y-m-d');
            if (self::orderable($day, $now, $s->get('preorder_cutoff_time'), $s->int('preorder_horizon_days'))) {
                $days[] = $day;
            }
        }
        $out = [];
        foreach (self::loads($app, $days) as $day => $load) {
            $free = array_map(fn (int $n): int => max(0, $capacity - $n), $load);
            $out[] = ['day' => $day, 'open' => $free !== [], 'slots' => $free];
        }

        return $out;
    }

    /** The payment methods the site accepts at pickup, in the order of PAYMENTS. @return list<string> */
    public static function payments(Settings $s): array
    {
        $on = explode(',', $s->get('preorder_payments'));
        $list = array_values(array_filter(array_keys(self::PAYMENTS), fn (string $p): bool => in_array($p, $on, true)));

        return $list === [] ? ['cash'] : $list;
    }

    /* ---------- placing an order ---------- */

    /**
     * Places an order. $input: day, time, items (item id => quantity), name, email, phone, note, payment, language, source.
     * Returns [order, null] or [null, error code]: day, time, items, name, email, phone, payment, paused, full, many (more
     * pieces or open orders of the e-mail than one person orders online), retry (the database was busy twice, or another order of the same e-mail took too long). A double
     * submit gives back the first order with 'duplicate' => true and sends no second confirmation.
     *
     * @param array<string, mixed> $input
     * @return array{0: ?array<string, mixed>, 1: ?string}
     */
    public static function place(App $app, array $input, ?\DateTimeImmutable $now = null): array
    {
        $s = $app->settings();
        $db = $app->db();
        if ($s->bool('preorder_paused')) {
            return [null, 'paused'];
        }
        $now ??= new \DateTimeImmutable(Clock::now());
        $day = (string) ($input['day'] ?? '');
        $time = (string) ($input['time'] ?? '');
        if (!self::orderable($day, $now, $s->get('preorder_cutoff_time'), $s->int('preorder_horizon_days'))) {
            return [null, 'day'];
        }
        if (!preg_match(self::TIME_PATTERN, $time) || !array_key_exists($time, self::dayLoad($app, $day))) {
            return [null, 'time'];
        }
        $lines = self::lines($app, is_array($input['items'] ?? null) ? $input['items'] : [], (string) ($input['language'] ?? ''));
        if ($lines === []) {
            return [null, 'items'];
        }
        if (array_sum(array_column($lines, 'quantity')) > self::MAX_PIECES) {
            return [null, 'many'];
        }
        $name = mb_substr(trim(strip_tags((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($input['name'] ?? '')))), 0, 150);
        if ($name === '') {
            return [null, 'name'];
        }
        $email = trim((string) ($input['email'] ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return [null, 'email'];
        }
        $phone = trim((string) ($input['phone'] ?? ''));
        if (!preg_match('/^[+()\d\s\/.-]{6,30}$/D', $phone)) {
            return [null, 'phone'];
        }
        $payment = (string) ($input['payment'] ?? '');
        if (!in_array($payment, self::payments($s), true)) {
            return [null, 'payment'];
        }
        $token = bin2hex(random_bytes(16));
        $capacity = max(1, $s->int('preorder_capacity'));
        $email = mb_substr($email, 0, 190);
        $note = mb_substr(trim(strip_tags((string) ($input['note'] ?? ''))), 0, 1000);
        $place = function (Db $db) use ($day, $time, $capacity, $lines, $name, $email, $phone, $note, $payment, $input, $token): array {
            // the exclusive lock of the slot in one statement: INSERT IGNORE followed by SELECT … FOR UPDATE took a shared
            // lock first, and two visitors holding it both waited for the exclusive one – a deadlock
            $db->run('INSERT INTO {preorder_slots} (pickup_day, pickup_time) VALUES (?, ?) ON DUPLICATE KEY UPDATE pickup_time = pickup_time', [$day, $time]);
            $same = self::sameOrder($db, $day, $time, $email, $name, $note, $lines);
            if ($same !== null) {
                return [$same, null, true]; // a double click or a resend: the first order, not a second one
            }
            $taken = (int) $db->value("SELECT COUNT(*) FROM {preorders} WHERE pickup_day = ? AND pickup_time = ? AND status <> 'cancelled'", [$day, $time]);
            if ($taken >= $capacity) {
                return [null, 'full', false];
            }
            if ((int) $db->value("SELECT COUNT(*) FROM {preorders} WHERE email = ? AND status IN ('new', 'preparing', 'ready') AND pickup_day >= ?", [$email, Clock::today()]) >= self::MAX_OPEN_PER_EMAIL) {
                return [null, 'many', false];
            }
            $at = Clock::now();
            $row = ['pickup_day' => $day, 'pickup_time' => $time, 'status' => 'new', 'name' => $name, 'email' => $email, 'phone' => mb_substr($phone, 0, 40),
                'note' => $note, 'payment' => $payment,
                'food_total' => self::foodTotal($lines), 'token_hash' => hash('sha256', $token), 'language' => Language::offeredOrDefault($input['language'] ?? ''),
                'source' => mb_substr((string) ($input['source'] ?? ''), 0, 255), 'created_at' => $at, 'updated_at' => $at];
            $id = $db->insert('preorders', $row);
            foreach ($lines as $l) {
                $db->insert('preorder_items', ['preorder_id' => $id, 'item_id' => $l['id'], 'name' => $l['name'], 'price' => number_format($l['price'], 2, '.', ''), 'quantity' => $l['quantity']]);
            }
            $db->insert('preorder_log', ['preorder_id' => $id, 'created_at' => $at, 'user_id' => null, 'action' => 'created', 'detail' => '']);

            return [$id, null, false];
        };
        // 4.1.2: one order of an e-mail at a time – the slot lock is per slot, so orders for different slots sent at once would
        // each count the open orders before the others are written. Always taken before the slot lock, never after it
        $result = $db->withLock($db->lockName('preorder-email', mb_strtolower($email)), self::LOCK_SECONDS, fn (): ?array => $db->transactionTwice($place)) ?? [null, 'retry', false];
        if ($result[0] === null) {
            return [null, (string) $result[1]];
        }
        $order = self::find($db, (int) $result[0]);
        if ($order === null) {
            return [null, 'full'];
        }
        if ($result[2]) {
            return [$order + ['duplicate' => true], null];
        }
        $order['token'] = $token;
        // never the customer; in the language of the site (the visitor's language is not the staff's) and with the real slot length
        Events::record($db, 'preorder.created', 'info', Language::runWith(Language::defaults($s), fn (): string => t('A pre-order came in for %s', self::when($order, $s->int('preorder_slot_minutes')))),
            ['preorder' => (int) $order['id']]);
        self::sendConfirmation($app, $order);

        return [$order, null];
    }

    /**
     * The food of an order: the rounded prices of its lines times their quantities (the lines store the same prices).
     *
     * @param list<array{price: float, quantity: int}> $lines
     */
    public static function foodTotal(array $lines): string
    {
        return number_format(array_sum(array_map(fn (array $l): float => round($l['price'], 2) * $l['quantity'], $lines)), 2, '.', '');
    }

    /**
     * The order this one repeats: the same e-mail, name, note, slot and dishes, placed in the last DOUBLE_SUBMIT_MINUTES
     * and not cancelled – read inside the lock of the slot, so the second of two quick submits finds the first. The name
     * and note keep apart two real orders sent from one address (someone ordering the same menu for two colleagues).
     *
     * @param list<array{id: int, quantity: int}> $lines
     */
    private static function sameOrder(Db $db, string $day, string $time, string $email, string $name, string $note, array $lines): ?int
    {
        $want = [];
        foreach ($lines as $l) {
            $want[$l['id']] = $l['quantity'];
        }
        ksort($want);
        $recent = $db->all("SELECT id FROM {preorders} WHERE pickup_day = ? AND pickup_time = ? AND email = ? AND name = ? AND note = ? AND status <> 'cancelled' AND created_at >= ? ORDER BY id DESC LIMIT 5",
            [$day, $time, $email, $name, $note, Clock::at('-' . self::DOUBLE_SUBMIT_MINUTES . ' minutes')]);
        foreach ($recent as $r) {
            $have = [];
            foreach ($db->all('SELECT item_id, quantity FROM {preorder_items} WHERE preorder_id = ?', [(int) $r['id']]) as $i) {
                $have[(int) $i['item_id']] = ($have[(int) $i['item_id']] ?? 0) + (int) $i['quantity'];
            }
            ksort($have);
            if ($have === $want) {
                return (int) $r['id'];
            }
        }

        return null;
    }

    /**
     * The ordered dishes checked against the menu: only dishes on offer, whole quantities 1–MAX_QUANTITY, the name and
     * price of the menu (never of the request).
     *
     * @param array<mixed> $wanted item id => quantity
     * @return list<array{id: int, name: string, price: float, quantity: int}>
     */
    public static function lines(App $app, array $wanted, string $language = ''): array
    {
        $offer = [];
        foreach (self::menu($app, Language::offeredOrDefault($language) === Language::defaults($app->settings()) ? '' : $language) as $group) {
            foreach ($group['items'] as $item) {
                $offer[$item['id']] = $item;
            }
        }
        $out = [];
        foreach ($wanted as $id => $quantity) {
            $id = (int) $id;
            $quantity = is_numeric($quantity) ? (int) $quantity : 0;
            if (!isset($offer[$id]) || $quantity < 1) {
                continue;
            }
            if (isset($out[$id])) { // "42" and "042" are one dish: one line, still at most MAX_QUANTITY
                $out[$id]['quantity'] = min(self::MAX_QUANTITY, $out[$id]['quantity'] + $quantity);
                continue;
            }
            if (count($out) >= self::MAX_LINES) {
                continue;
            }
            $out[$id] = ['id' => $id, 'name' => $offer[$id]['name'], 'price' => round($offer[$id]['price'], 2), 'quantity' => min(self::MAX_QUANTITY, $quantity)];
        }

        return array_values($out);
    }

    /* ---------- reading ---------- */

    /** One order with its dishes; null when it does not exist. @return array<string, mixed>|null */
    public static function find(Db $db, int $id): ?array
    {
        $order = $id > 0 ? $db->one('SELECT * FROM {preorders} WHERE id = ?', [$id]) : null;
        if ($order === null) {
            return null;
        }
        $order['items'] = $db->all('SELECT item_id, name, price, quantity FROM {preorder_items} WHERE preorder_id = ? ORDER BY id', [$id]);

        return $order;
    }

    /** The order of a customer's token (the cancel link). @return array<string, mixed>|null */
    public static function byToken(Db $db, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
            return null;
        }
        $id = $db->value('SELECT id FROM {preorders} WHERE token_hash = ?', [hash('sha256', $token)]);

        return $id === null ? null : self::find($db, (int) $id);
    }

    /**
     * The orders of one day by slot, with their dishes; cancelled ones only when asked for.
     *
     * @return list<array<string, mixed>>
     */
    public static function ofDay(Db $db, string $day, bool $cancelledToo = false): array
    {
        if (!preg_match(self::DAY_PATTERN, $day)) {
            return [];
        }
        $orders = $db->all('SELECT * FROM {preorders} WHERE pickup_day = ?' . ($cancelledToo ? '' : " AND status <> 'cancelled'") . ' ORDER BY pickup_time, id', [$day]);
        if ($orders === []) {
            return [];
        }
        $items = [];
        foreach ($db->all('SELECT preorder_id, item_id, name, price, quantity FROM {preorder_items} WHERE preorder_id IN (' . implode(',', array_map(fn (array $o): int => (int) $o['id'], $orders)) . ') ORDER BY id') as $i) {
            $items[(int) $i['preorder_id']][] = $i;
        }
        foreach ($orders as &$o) {
            $o['items'] = $items[(int) $o['id']] ?? [];
        }

        return $orders;
    }

    /**
     * What the kitchen makes on a day: every dish with its total quantity and how many of it are handed out already.
     *
     * @param list<array<string, mixed>> $orders ofDay()
     * @return list<array{name: string, quantity: int, handed: int}>
     */
    public static function prepList(array $orders): array
    {
        $out = [];
        foreach ($orders as $o) {
            if (in_array($o['status'], ['cancelled', 'no_show'], true)) {
                continue;
            }
            foreach ($o['items'] as $i) {
                $key = (string) $i['name'];
                $out[$key] ??= ['name' => $key, 'quantity' => 0, 'handed' => 0];
                $out[$key]['quantity'] += (int) $i['quantity'];
                if ($o['status'] === 'handed') {
                    $out[$key]['handed'] += (int) $i['quantity'];
                }
            }
        }
        usort($out, fn (array $a, array $b): int => [$b['quantity'], $a['name']] <=> [$a['quantity'], $b['name']]);

        return $out;
    }

    /**
     * The numbers of a day: orders, handed out, food by chosen payment, what was taken by each method (packaging included).
     * Packaging counts only for orders handed out: one saved ahead for the QR code is not money taken yet.
     *
     * @param list<array<string, mixed>> $orders ofDay()
     * @return array{orders: int, handed: int, food: float, chosen: array<string, float>, taken: array<string, float>, packaging: float}
     */
    public static function totals(array $orders): array
    {
        $t = ['orders' => 0, 'handed' => 0, 'food' => 0.0, 'chosen' => array_fill_keys(array_keys(self::PAYMENTS), 0.0), 'taken' => array_fill_keys(array_keys(self::PAYMENTS), 0.0), 'packaging' => 0.0];
        foreach ($orders as $o) {
            if ($o['status'] === 'cancelled') {
                continue;
            }
            $t['orders']++;
            $t['food'] += (float) $o['food_total'];
            $t['chosen'][(string) $o['payment']] = ($t['chosen'][(string) $o['payment']] ?? 0.0) + (float) $o['food_total'];
            if ($o['status'] === 'handed') {
                $t['handed']++;
                $t['taken'][(string) $o['paid_by']] = ($t['taken'][(string) $o['paid_by']] ?? 0.0) + (float) $o['paid_total'];
                $t['packaging'] += (float) $o['packaging'];
            }
        }

        return $t;
    }

    /** "Thu 17 Dec, 12:30–13:00" in the current language. */
    public static function when(array $order, int $minutes = 0): string
    {
        $start = (string) $order['pickup_day'] . ' ' . (string) $order['pickup_time'];
        $end = date('H:i', (int) strtotime($start . ' +' . ($minutes > 0 ? $minutes : 30) . ' minutes'));

        return format_date($start, true) . '–' . $end;
    }

    /** The order number people say at the counter: at least four digits. */
    public static function number(array $order): string
    {
        return str_pad((string) (int) $order['id'], 4, '0', STR_PAD_LEFT);
    }

    /** An amount with the currency of the pre-orders: whole amounts without decimals, a non-breaking space before the currency. */
    public static function money(float|string|null $amount, Settings $s): string
    {
        $amount = (float) $amount;
        $currency = $s->get('preorder_currency');
        $number = format_count($amount, abs($amount - round($amount)) < 0.005 ? 0 : 2);

        return trim($number . ($currency !== '' ? "\u{a0}" . $currency : ''));
    }

    /* ---------- the kitchen and the counter ---------- */

    /** A running order goes to new, preparing or ready. */
    public static function setStatus(App $app, array $order, string $status): bool
    {
        if (!in_array($status, self::KITCHEN_STATUSES, true) || !in_array($order['status'], self::KITCHEN_STATUSES, true) || $order['status'] === $status) {
            return false;
        }
        $done = $app->db()->run('UPDATE {preorders} SET status = ?, updated_at = ? WHERE id = ? AND status = ?', [$status, Clock::now(), (int) $order['id'], (string) $order['status']])->rowCount() > 0;
        if ($done) {
            self::log($app, (int) $order['id'], 'status', $status);
        }

        return $done;
    }

    /**
     * Hands an order out at the counter: the packaging counted now is added to the food, the payment is recorded. Refused when the
     * saved packaging is no longer $seen, the one the form was shown with ('' = none). Returns null, or the reason it was not handed out.
     */
    public static function hand(App $app, array $order, string $packaging, string $paidBy, string $seen): ?string
    {
        if (!in_array($order['status'], self::OPEN_STATUSES, true)) {
            return 'This order is not waiting to be handed out.';
        }
        if (!isset(self::PAYMENTS[$paidBy])) {
            return 'Choose how the customer paid.';
        }
        $amount = self::packagingAmount($packaging);
        if ($amount === null) {
            return 'Enter the packaging as an amount, for example 45.';
        }
        $paid = round((float) $order['food_total'] + $amount, 2);
        $at = Clock::now();
        $done = $app->db()->run("UPDATE {preorders} SET status = 'handed', packaging = ?, paid_total = ?, paid_by = ?, handed_at = ?, updated_at = ? WHERE id = ? AND status = ? AND packaging <=> ?",
            [number_format($amount, 2, '.', ''), number_format($paid, 2, '.', ''), $paidBy, $at, $at, (int) $order['id'], (string) $order['status'], $seen === '' ? null : $seen])->rowCount() > 0;
        if (!$done) {
            return 'The order changed in the meantime. Open it again.';
        }
        self::log($app, (int) $order['id'], 'handed', $paidBy . ' ' . number_format($paid, 2, '.', ''));

        return null;
    }

    /** The packaging as typed at the counter ("45", "12,50", empty = 0), or null when it is not an amount of 0–100 000. */
    private static function packagingAmount(string $packaging): ?float
    {
        $amount = self::price($packaging);
        if ($amount < 0 || $amount > 100000 || (trim($packaging) !== '' && !is_numeric(str_replace([' ', "\u{a0}", ','], ['', '', '.'], $packaging)))) {
            return null;
        }

        return round($amount, 2);
    }

    /** The packaging saved before the hand-out (into the QR code), empty = not counted yet; the status stays. Null or why not. */
    public static function savePackaging(App $app, array $order, string $packaging): ?string
    {
        if (!in_array($order['status'], self::OPEN_STATUSES, true)) {
            return 'The packaging can be changed only before the order is handed out.';
        }
        $amount = trim($packaging) === '' ? null : self::packagingAmount($packaging);
        if (trim($packaging) !== '' && $amount === null) {
            return 'Enter the packaging as an amount, for example 45.';
        }
        $value = $amount === null ? null : number_format($amount, 2, '.', '');
        if ($value === $order['packaging']) {
            return null; // the same amount again (a double click): no change, no history row
        }
        $marks = implode(', ', array_fill(0, count(self::OPEN_STATUSES), '?'));
        $done = $app->db()->run("UPDATE {preorders} SET packaging = ?, updated_at = ? WHERE id = ? AND status IN ($marks)", [$value, Clock::now(), (int) $order['id'], ...self::OPEN_STATUSES])->rowCount() > 0;
        // MySQL counts only changed rows: a colleague saving the same amount within the same second is no change, not a refusal
        if (!$done && !in_array($app->db()->value('SELECT status FROM {preorders} WHERE id = ?', [(int) $order['id']]), self::OPEN_STATUSES, true)) {
            return 'The order changed in the meantime. Open it again.';
        }
        self::log($app, (int) $order['id'], 'packaging', $value ?? '');

        return null;
    }

    /** What the customer pays: what was paid once handed out, before that the food and the saved packaging (none counted = 0). */
    public static function toPay(array $order): float
    {
        return $order['status'] === 'handed' && $order['paid_total'] !== null ? (float) $order['paid_total'] : round((float) $order['food_total'] + (float) ($order['packaging'] ?? 0), 2);
    }

    /** Marks a running order as not collected (the counter, or the job after the slot). */
    public static function noShow(App $app, array $order): bool
    {
        if (!in_array($order['status'], self::KITCHEN_STATUSES, true)) {
            return false;
        }
        $done = $app->db()->run("UPDATE {preorders} SET status = 'no_show', updated_at = ? WHERE id = ? AND status = ?", [Clock::now(), (int) $order['id'], (string) $order['status']])->rowCount() > 0;
        if ($done) {
            self::log($app, (int) $order['id'], 'status', 'no_show');
        }

        return $done;
    }

    /** May the customer still cancel: before the deadline of the pickup day. */
    public static function customerMayCancel(Settings $s, array $order, ?\DateTimeImmutable $now = null): bool
    {
        return $order['status'] === 'new' && ($now ?? new \DateTimeImmutable(Clock::now())) <= self::deadline((string) $order['pickup_day'], $s->get('preorder_cutoff_time'));
    }

    /** Cancels an order: by the customer (with the link, before the deadline) or the staff (any time, with a reason). */
    public static function cancel(App $app, array $order, string $by, string $reason = ''): bool
    {
        if (!in_array($order['status'], self::KITCHEN_STATUSES, true) || ($by === 'customer' && !self::customerMayCancel($app->settings(), $order))) {
            return false;
        }
        $at = Clock::now();
        $done = $app->db()->run("UPDATE {preorders} SET status = 'cancelled', cancelled_at = ?, cancelled_by = ?, cancel_reason = ?, updated_at = ? WHERE id = ? AND status = ?",
            [$at, $by === 'customer' ? 'customer' : 'admin', mb_substr(trim($reason), 0, 300), $at, (int) $order['id'], (string) $order['status']])->rowCount() > 0;
        if (!$done) {
            return false;
        }
        self::log($app, (int) $order['id'], 'cancelled', $by);
        Mail::withdrawAbout($app->db(), 'preorder:' . (int) $order['id']); // 4.1.8: a confirmation still waiting for the mail server never follows the cancellation
        if ($by !== 'customer') {
            self::sendCancelled($app, $order, $reason);
        }

        return true;
    }

    /**
     * The history of an order with the names of the people.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(Db $db, int $id): array
    {
        return $db->all('SELECT l.*, u.jmeno AS user_name FROM {preorder_log} l LEFT JOIN {uzivatele} u ON u.idu = l.user_id WHERE l.preorder_id = ? ORDER BY l.created_at DESC, l.id DESC', [$id]);
    }

    public static function log(App $app, int $id, string $action, string $detail = ''): void
    {
        $user = $app->auth()->user();
        $app->db()->insert('preorder_log', ['preorder_id' => $id, 'created_at' => Clock::now(), 'user_id' => $user !== null ? (int) $user['idu'] : null, 'action' => $action, 'detail' => mb_substr($detail, 0, 200)]);
    }

    /* ---------- the QR payment ---------- */

    /** An IBAN written with or without spaces, in capitals and checked by its mod-97 check digits (ISO 13616). */
    public static function ibanValid(string $iban): bool
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', $iban));
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/D', $iban)) {
            return false;
        }
        $digits = '';
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $c) {
            $digits .= ctype_digit($c) ? $c : (string) (ord($c) - 55);
        }
        $rest = 0;
        foreach (str_split($digits, 7) as $part) {
            $rest = ((int) ($rest . $part)) % 97;
        }

        return $rest === 1;
    }

    /** Is the currency of the pre-orders the Czech crown – the only one the Czech QR payment is read in? */
    public static function inCrowns(Settings $s): bool
    {
        return in_array(mb_strtolower(trim($s->get('preorder_currency'))), ['kč', 'czk'], true);
    }

    /**
     * The Czech QR payment (SPD 1.0) for an amount. '' unless the currency is Kč/CZK and the account a valid Czech IBAN:
     * a banking app reads the amount in crowns, so a euro amount would be paid as the same number of crowns.
     */
    public static function qrPayment(Settings $s, array $order, float $amount): string
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', $s->get('preorder_account')));
        if (!str_starts_with($iban, 'CZ') || !self::ibanValid($iban) || !self::inCrowns($s) || $amount <= 0) {
            return '';
        }

        return 'SPD*1.0*ACC:' . $iban . '*AM:' . number_format($amount, 2, '.', '') . '*CC:CZK*X-VS:' . (int) $order['id'] . '*MSG:' . self::number($order);
    }

    /* ---------- jobs ---------- */

    /**
     * The hourly job: orders whose slot ended preorder_no_show_minutes ago and that nobody handed out become "not
     * collected"; after midnight the kitchen gets the list of the day once.
     */
    public static function hourly(App $app): string
    {
        if (!self::isOn($app->settings())) {
            return '';
        }
        $s = $app->settings();
        $n = 0;
        foreach ($app->db()->all("SELECT * FROM {preorders} WHERE status IN ('new', 'preparing', 'ready') AND pickup_day <= ? LIMIT 500", [substr(PreorderUndo::noShowBefore($s), 0, 10)]) as $o) {
            if (PreorderUndo::pickupOver($s, $o) && self::noShow($app, $o)) {
                $n++;
            }
        }
        $sent = self::sendDayList($app);

        return trim(($n > 0 ? t('%d pre-orders not collected.', $n) : '') . ($sent ? ' ' . t('The list of the day was sent to the kitchen.') : ''));
    }

    /** The orders of today to the kitchen e-mail, once a day. */
    public static function sendDayList(App $app): bool
    {
        $s = $app->settings();
        $to = $s->get('preorder_kitchen_email');
        $today = Clock::today();
        if ($to === '' || $s->get('preorder_list_sent') === $today) {
            return false;
        }
        $s->set('preorder_list_sent', $today);
        $orders = self::ofDay($app->db(), $today);
        if ($orders === []) {
            return false;
        }

        return Language::runWith(Language::defaults($s), function () use ($app, $s, $to, $orders, $today): bool {
            $text = t('Pre-orders for %s: %d', format_date($today), count($orders)) . "\n\n" . t('What to make') . ":\n";
            foreach (self::prepList($orders) as $p) {
                $text .= sprintf("%3d× %s\n", $p['quantity'], $p['name']);
            }
            $text .= "\n" . t('By pickup time') . ":\n";
            foreach ($orders as $o) {
                $text .= "\n" . $o['pickup_time'] . '  #' . self::number($o) . '  ' . $o['name'] . ' (' . t(self::PAYMENTS[$o['payment']] ?? $o['payment']) . ', ' . self::money($o['food_total'], $s) . ")\n";
                foreach ($o['items'] as $i) {
                    $text .= '      ' . (int) $i['quantity'] . '× ' . $i['name'] . "\n";
                }
                if ($o['note'] !== '') {
                    // one line: a note with line breaks could otherwise pass for another order in the plain-text list
                    $text .= '      ! ' . trim((string) preg_replace('/\s+/u', ' ', (string) $o['note'])) . "\n";
                }
            }

            return Mail::send($s, $to, t('Pre-orders for %s', format_date($today)) . ' – ' . $s->get('site_name'), $text . self::signature($app));
        });
    }

    /** The retention of the enquiries: old orders are anonymised or deleted. The lock rows of past slots go too. */
    public static function purge(App $app): int
    {
        $s = $app->settings();
        $app->db()->run('DELETE FROM {preorder_slots} WHERE pickup_day < ?', [Clock::today()]); // nobody orders for a past day
        $months = Retention::effective($s, 'preorders');
        if ($months <= 0) {
            return 0;
        }
        $before = substr(Clock::monthsAgo($months), 0, 10);
        if (Retention::anonymises($s)) {
            // the reason for a cancellation is free text of the staff and may name the person
            return $app->db()->run("UPDATE {preorders} SET name = '', email = '', phone = '', note = '', cancel_reason = '', anonymised_at = ? WHERE anonymised_at IS NULL AND pickup_day < ?",
                [Clock::now(), $before])->rowCount();
        }

        return $app->db()->run('DELETE FROM {preorders} WHERE pickup_day < ?', [$before])->rowCount();
    }

    /* ---------- e-mails ---------- */

    private static function absolute(App $app, string $path): string
    {
        $s = $app->settings();

        return rtrim($s->get('site_url') !== '' ? $s->get('site_url') : $app->request->origin(), '/') . $app->url($path);
    }

    private static function address(Settings $s): string
    {
        return implode(', ', array_filter([$s->get('company_name'), ...SenderIdentity::address($s)]));
    }

    private static function signature(App $app): string
    {
        $s = $app->settings();

        return "\n\n—\n" . $s->get('site_name') . "\n" . rtrim($s->get('site_url') !== '' ? $s->get('site_url') : $app->request->origin(), '/');
    }

    /** @return list<string> */
    private static function details(App $app, array $order): array
    {
        $s = $app->settings();
        $lines = [t('Order number') . ': ' . self::number($order), t('Pickup') . ': ' . self::when($order, $s->int('preorder_slot_minutes'))];
        if (self::address($s) !== '') {
            $lines[] = t('Where') . ': ' . self::address($s);
        }
        $lines[] = '';
        foreach ($order['items'] as $i) {
            $lines[] = (int) $i['quantity'] . '× ' . $i['name'] . ' – ' . self::money((float) $i['price'] * (int) $i['quantity'], $s);
        }
        $lines[] = t('Food') . ': ' . self::money($order['food_total'], $s) . ' + ' . t('packaging, counted at pickup');
        $lines[] = t('Payment at pickup') . ': ' . t(self::PAYMENTS[$order['payment']] ?? '');

        return $lines;
    }

    private static function inLanguage(App $app, array $order, callable $fn): mixed
    {
        $language = (string) ($order['language'] ?? '');

        return Language::runWith($language !== '' ? $language : Language::defaults($app->settings()), $fn);
    }

    /** The confirmation to the customer: the number, the pickup, the dishes and the cancel link with its deadline. */
    public static function sendConfirmation(App $app, array $order): bool
    {
        if (($order['email'] ?? '') === '' || ($order['token'] ?? '') === '') {
            return false;
        }

        return self::inLanguage($app, $order, function () use ($app, $order): bool {
            $s = $app->settings();
            $text = t('Thank you, we have your pre-order.') . "\n\n" . implode("\n", self::details($app, $order))
                . "\n\n" . t('If you cannot come, cancel the order by %s with this link: %s', format_date(self::deadline((string) $order['pickup_day'], $s->get('preorder_cutoff_time')), true), self::absolute($app, '_preorder/cancel/' . $order['token']))
                . self::signature($app);

            return Mail::send($s, (string) $order['email'], t('Your pre-order no. %s – %s', self::number($order), $s->get('site_name')), $text,
                expires: (int) strtotime($order['pickup_day'] . ' ' . $order['pickup_time']), ref: 'preorder:' . (int) $order['id']);
        });
    }

    private static function sendCancelled(App $app, array $order, string $reason): bool
    {
        if ((string) $order['email'] === '') {
            return false;
        }

        return self::inLanguage($app, $order, function () use ($app, $order, $reason): bool {
            $s = $app->settings();
            $text = t('We are sorry, we had to cancel your pre-order no. %s for %s.', self::number($order), self::when($order, $s->int('preorder_slot_minutes')))
                . (trim($reason) !== '' ? "\n\n" . trim($reason) : '') . self::signature($app);

            return Mail::send($s, (string) $order['email'], t('Your pre-order no. %s is cancelled – %s', self::number($order), $s->get('site_name')), $text);
        });
    }
}
