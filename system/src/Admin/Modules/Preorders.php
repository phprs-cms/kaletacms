<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\Module;
use Kaleta\Admin\TimeField;
use Kaleta\Core\ChangeLog;
use Kaleta\Core\PreorderUndo;
use Kaleta\Core\Preorders as Core;
use Kaleta\Core\Response;

/**
 * Pre-orders for pickup (4.1.0, Core\Preorders) – the screen of the kitchen and the counter:
 *  - the day (?day=YYYY-MM-DD, today by default): the orders by pickup slot, what to make in total, the money of the day;
 *  - one order: start preparing / ready, the packaging counted ahead (it goes into the QR code), hand out with the packaging
 *    and how the customer paid, not collected, cancel, taking back a hand-out or "not collected" marked by mistake (4.1.2);
 *  - a print view of the day for the kitchen wall;
 *  - the settings (administrators).
 */
final class Preorders extends Module
{
    public const string IDENT = 'preorders';
    public const string NAME = 'Pre-orders';
    public const string GROUP = 'Workspace';
    public const string ICON = 'predobjednavky';
    public const string EXTENSION = 'preorders';

    /** Orders of today not handed out yet. */
    public static function badge(\Kaleta\Core\App $app): int
    {
        return (int) $app->db()->value("SELECT COUNT(*) FROM {preorders} WHERE pickup_day = ? AND status IN ('new', 'preparing', 'ready')", [\Kaleta\Core\Clock::today()]);
    }

    private function day(): string
    {
        $day = $this->request->get('day');

        return Core::validDay($day) ? $day : \Kaleta\Core\Clock::today();
    }

    protected function actionList(): Response
    {
        $day = $this->day();
        $orders = Core::ofDay($this->db, $day, true);
        $s = $this->app->settings();
        $load = Core::dayLoad($this->app, $day, true); // with the times outside today's hours that still hold orders
        $bySlot = array_fill_keys(array_keys($load), []);
        foreach ($orders as $o) {
            $bySlot[(string) $o['pickup_time']][] = $o;
        }
        ksort($bySlot);
        // the next days with orders, to jump to
        $ahead = $this->db->all("SELECT pickup_day, COUNT(*) AS n FROM {preorders} WHERE pickup_day > ? AND status <> 'cancelled' GROUP BY pickup_day ORDER BY pickup_day LIMIT 14", [$day]);

        return $this->view('list', 'Pre-orders', ['day' => $day, 'bySlot' => $bySlot, 'orders' => $orders, 'prep' => Core::prepList($orders), 'totals' => Core::totals($orders),
            'capacity' => max(1, $s->int('preorder_capacity')), 'ahead' => $ahead, 'ready' => Core::collection($this->app) !== null, 'paused' => $s->bool('preorder_paused'),
            'isAdmin' => $this->app->auth()->isAdmin(), 'settings' => $this->settingsForm()]);
    }

    /** The day for the kitchen wall: what to make and the orders by time, no buttons. */
    protected function actionPrint(): Response
    {
        $day = $this->day();
        $orders = Core::ofDay($this->db, $day);

        return $this->view('print', t('Pre-orders for %s', format_date($day)), ['day' => $day, 'orders' => $orders, 'prep' => Core::prepList($orders)]);
    }

    protected function actionDetail(): Response
    {
        $o = Core::find($this->db, $this->request->getInt('id'));
        if ($o === null) {
            return $this->error('The pre-order does not exist.', 404);
        }
        $s = $this->app->settings();
        // the QR code asks for the food and the saved packaging (not counted yet = none, the caption says so)
        $open = in_array($o['status'], Core::OPEN_STATUSES, true);
        $qr = $open ? Core::qrPayment($s, $o, Core::toPay($o)) : '';

        return $this->view('detail', t('Pre-order') . ' #' . Core::number($o), ['o' => $o, 'history' => Core::history($this->db, (int) $o['id']),
            'qr' => $qr !== '' ? \Kaleta\Core\Qr::svg($qr, t('QR payment of the order')) : '', 'minutes' => $s->int('preorder_slot_minutes'),
            'focusHand' => $this->request->get('hand') === '1']); // from "Hand out" in the day: straight to the packaging
    }

    /** New → preparing → ready (and back, a mis-click). */
    protected function actionStatus(): Response
    {
        $o = $this->request->isPost() ? Core::find($this->db, $this->request->postInt('id')) : null;
        if ($o === null) {
            return $this->back();
        }
        $done = Core::setStatus($this->app, $o, $this->request->post('status'));
        if ($done) {
            ChangeLog::write($this->app, 'preorders', 'status', '#' . Core::number($o) . ' ' . $this->request->post('status'));
        }

        $error = $done ? '' : 'The order changed in the meantime. Open it again.';
        if ($this->request->post('zpet') === 'detail') {
            return $this->back($error, 'detail', ['id' => (int) $o['id']], 'chyba');
        }
        if (!$done) {
            return $this->back($error, '', ['day' => (string) $o['pickup_day']], 'chyba'); // the message is at the top of the page
        }

        // 4.1.7: back to the order itself – highlighted with its new status; the next tap is where the last one was
        return Response::redirect($this->url('', ['day' => (string) $o['pickup_day']]) . '#order-' . (int) $o['id']);
    }

    /** Hand out: the packaging counted at the counter, how the customer paid; obaly_puvodni = the saved packaging the form showed. */
    protected function actionHand(): Response
    {
        $o = $this->request->isPost() ? Core::find($this->db, $this->request->postInt('id')) : null;
        if ($o === null) {
            return $this->back();
        }
        $error = Core::hand($this->app, $o, $this->request->post('obaly'), $this->request->post('platba'), $this->request->post('obaly_puvodni'));
        if ($error !== null) {
            return $this->back($error, 'detail', ['id' => (int) $o['id']], 'chyba');
        }
        ChangeLog::write($this->app, 'preorders', 'hand', '#' . Core::number($o));
        $o = Core::find($this->db, (int) $o['id']) ?? $o;

        return $this->back(t('Handed out – paid %s.', Core::money($o['paid_total'], $this->app->settings())), '', ['day' => (string) $o['pickup_day']]);
    }

    /** The packaging counted before the hand-out: the QR code and the amount to pay include it, the status stays. */
    protected function actionPackaging(): Response
    {
        $o = $this->request->isPost() ? Core::find($this->db, $this->request->postInt('id')) : null;
        if ($o === null) {
            return $this->back();
        }
        $error = Core::savePackaging($this->app, $o, $this->request->post('obaly'));
        if ($error !== null) {
            return $this->back($error, 'detail', ['id' => (int) $o['id']], 'chyba');
        }
        $before = $o['packaging'];
        $o = Core::find($this->db, (int) $o['id']) ?? $o;
        if ($o['packaging'] !== $before) { // the same amount saved again is no step of the order
            ChangeLog::write($this->app, 'preorders', 'packaging', '#' . Core::number($o));
        }
        $message = $o['packaging'] === null ? t('The packaging is not counted yet.') : t('Packaging saved – to pay %s.', Core::money(Core::toPay($o), $this->app->settings()));

        return $this->back($message, 'detail', ['id' => (int) $o['id']]);
    }

    protected function actionNoshow(): Response
    {
        $o = $this->request->isPost() ? Core::find($this->db, $this->request->postInt('id')) : null;
        if ($o === null) {
            return $this->back();
        }
        $done = Core::noShow($this->app, $o);
        if ($done) {
            ChangeLog::write($this->app, 'preorders', 'no_show', '#' . Core::number($o));
        }

        return $this->back($done ? 'Marked as not collected.' : 'Only an order waiting for pickup can be marked.', 'detail', ['id' => (int) $o['id']], $done ? 'ok' : 'chyba');
    }

    /** A hand-out or "not collected" marked by mistake: ready for pickup again; zmeneno = updated_at of the order the page showed. */
    protected function actionUndo(): Response
    {
        $o = $this->request->isPost() ? Core::find($this->db, $this->request->postInt('id')) : null;
        if ($o === null) {
            return $this->back();
        }
        $error = PreorderUndo::undo($this->app, $o, $this->request->post('zmeneno'));
        if ($error !== null) {
            return $this->back($error, 'detail', ['id' => (int) $o['id']], 'chyba');
        }
        ChangeLog::write($this->app, 'preorders', $o['status'] === 'handed' ? 'undo_hand' : 'undo_no_show', '#' . Core::number($o));

        return $this->back($o['status'] === 'handed' ? 'The hand-out is undone, the order is ready for pickup again.' : 'The order is ready for pickup again.', 'detail', ['id' => (int) $o['id']]);
    }

    /** Cancel by the staff: the place is free again, the customer gets an e-mail with the reason. */
    protected function actionCancel(): Response
    {
        $o = $this->request->isPost() ? Core::find($this->db, $this->request->postInt('id')) : null;
        if ($o === null) {
            return $this->back();
        }
        $done = Core::cancel($this->app, $o, 'admin', $this->request->post('duvod'));
        if ($done) {
            ChangeLog::write($this->app, 'preorders', 'cancel', '#' . Core::number($o));
        }

        return $this->back($done ? 'The order is cancelled and the customer was told by e-mail.' : 'Only an order waiting for pickup can be cancelled.', 'detail', ['id' => (int) $o['id']], $done ? 'ok' : 'chyba');
    }

    private function adminOnly(): ?Response
    {
        return $this->app->auth()->isAdmin() ? null : $this->error('Only an administrator changes the pre-order settings.', 403);
    }

    /** @return array<string, mixed> */
    private function settingsForm(): array
    {
        $s = $this->app->settings();
        $collections = $this->db->all('SELECT seo_link AS slug, nazev FROM {kolekce} ORDER BY nazev');

        // a refused save comes back as it was written
        $draft = $this->app->session->get('preorder_settings');
        $this->app->session->remove('preorder_settings');

        return ['collections' => $collections] + (is_array($draft) ? $draft : []) + array_combine(array_keys(Core::SETTINGS), array_map(fn (string $k): string => $s->get($k), array_keys(Core::SETTINGS)));
    }

    /** Nothing of the form was saved: the message, and the form as it was written. */
    private function refusedSettings(string $message): Response
    {
        $typed = array_map(fn (string $key): string => mb_substr($this->request->post($key), 0, 500), array_combine(array_keys(Core::SETTINGS), array_keys(Core::SETTINGS)));
        $this->app->session->set('preorder_settings', ['preorder_payments' => implode(',', $this->request->postList('preorder_payments'))] + $typed);

        return $this->back($message, '', [], 'chyba');
    }

    protected function actionSettings(): Response
    {
        if (($refused = $this->adminOnly()) !== null) {
            return $refused;
        }
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $s = $this->app->settings();
        $r = $this->request;
        // checked before anything is saved, so a refused form changes nothing
        $iban = strtoupper((string) preg_replace('/\s+/', '', $r->post('preorder_account')));
        if ($iban !== '' && !Core::ibanValid($iban)) {
            return $this->refusedSettings('Enter the account as an IBAN, for example CZ65 0800 0000 1920 0014 5399.');
        }
        $hours = trim($r->post('preorder_hours'));
        if ($hours !== '' && \Kaleta\Core\Hours::parseOpeningHours($hours, \Kaleta\Core\Language::defaults($s)) === null) {
            return $this->refusedSettings('The pickup hours could not be read. Write them like the opening hours, for example Tue–Fri 11:00–18:00.');
        }
        try {
            $cutoff = TimeField::read($r->post('preorder_cutoff_time')) ?: '23:59';
        } catch (\DomainException $e) {
            return $this->refusedSettings($e->getMessage());
        }
        $slug = $r->post('preorder_collection');
        $s->set('preorder_collection', $slug === '' || $this->db->value('SELECT 1 FROM {kolekce} WHERE seo_link = ?', [$slug]) !== null ? $slug : $s->get('preorder_collection'));
        $s->set('preorder_price_field', preg_match('/^[a-z0-9_]{1,40}$/D', $r->post('preorder_price_field')) ? $r->post('preorder_price_field') : 'cena');
        $s->set('preorder_hours', mb_substr($hours, 0, 500));
        foreach (['preorder_slot_minutes' => [5, 240], 'preorder_capacity' => [1, 500], 'preorder_horizon_days' => [1, 90], 'preorder_no_show_minutes' => [0, 1440]] as $key => [$min, $max]) {
            $s->set($key, (string) max($min, min($max, $r->postInt($key, (int) $s->get($key)))));
        }
        $s->set('preorder_cutoff_time', $cutoff);
        $payments = array_values(array_intersect(array_keys(Core::PAYMENTS), $r->postList('preorder_payments')));
        $s->set('preorder_payments', implode(',', $payments === [] ? ['cash'] : $payments));
        $s->set('preorder_paused', $r->postBool('preorder_paused') ? '1' : '0');
        $s->set('preorder_currency', mb_substr(trim($r->post('preorder_currency')), 0, 8) ?: 'Kč');
        $s->set('preorder_account', $iban);
        $mail = trim($r->post('preorder_kitchen_email'));
        $s->set('preorder_kitchen_email', $mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) !== false ? $mail : '');
        ChangeLog::write($this->app, 'preorders', 'settings', ''); // the page cache is cleared by Admin\Kernel (a POST of this section)

        return $this->back('Pre-order settings saved.');
    }
}
