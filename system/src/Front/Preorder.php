<?php

declare(strict_types=1);

namespace Kaleta\Front;

use Kaleta\Builder\Elements\Preorder as Element;
use Kaleta\Core\Antispam;
use Kaleta\Core\App;
use Kaleta\Core\Captcha;
use Kaleta\Core\Preorders;
use Kaleta\Core\Response;

/**
 * The public side of pre-orders for pickup (4.0.14, Core\Preorders):
 *  - POST /_preorder                  the order itself – protected like the forms (Core\Antispam, the CAPTCHA when the
 *                                     site has one, a limit per address), the element taken from the PUBLISHED build,
 *                                     back to the page with a result code;
 *  - /_preorder/cancel/<token>        the customer's cancel page (GET shows it, POST cancels – a link a mail client
 *                                     prefetches must not cancel anything), until the cut-off on the day before pickup.
 */
final class Preorder
{
    /** Orders one address may send in an hour and in a day (a fake order costs food: nothing is paid ahead). */
    private const int LIMIT = 5;
    private const int DAY_LIMIT = 20;

    public function __construct(private readonly App $app)
    {
    }

    /** POST /_preorder */
    public function process(): Response
    {
        $r = $this->app->request;
        if (!$r->isPost()) {
            return new Response('', 405, ['Allow' => 'POST']);
        }
        $source = $r->post('zdroj');
        $back = $r->post('zpet');
        $back = preg_match('#^/[^\s\\\\?]*$#D', $back) && !str_starts_with($back, '//') ? $back : $this->app->url('');
        $element = Forms::findElement($this->app->db(), $source, $r->post('prvek'), Element::TYPE, \Kaleta\Core\Language::siteColumn());
        if ($element === null) {
            return Response::redirect($back, 303);
        }
        $redirect = fn (string $result, string $number = ''): Response => Response::redirect($back . '?preorder=' . rawurlencode($element['id']) . '&result=' . $result
            . ($number !== '' ? '&number=' . $number : '') . '#' . Element::anchor($element), 303);
        $antispam = new Antispam($this->app->db(), $this->app->settings());
        $reason = $antispam->reason($r, 'predobjednavka|' . $source . '|' . $element['id']);
        if ($reason === 'robot') {
            return $redirect('ok'); // the robot does not learn that it failed
        }
        if ($reason !== null) {
            return $redirect($reason === 'rychle' ? 'rychle' : 'overeni');
        }
        if ($antispam->count($r->ip(), 'predobjednavka', 0, 60) >= self::LIMIT || $antispam->count($r->ip(), 'predobjednavka', 0, 1440) >= self::DAY_LIMIT) {
            return $redirect('limit');
        }
        if (!Captcha::accepted($this->app->settings(), Captcha::verify($this->app->settings(), $r))) {
            return $redirect('captcha');
        }
        if ($r->post('souhlas') !== '1') {
            return $redirect('souhlas');
        }
        $slot = $r->post('slot');
        [$day, $time] = preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/D', $slot, $m) ? [$m[1], $m[2]] : ['', ''];
        $items = $r->postMap('items');
        [$order, $error] = Preorders::place($this->app, ['day' => $day, 'time' => $time, 'items' => $items, 'name' => $r->post('jmeno'), 'email' => $r->post('email'),
            'phone' => $r->post('telefon'), 'note' => $r->post('poznamka'), 'payment' => $r->post('platba'), 'source' => $back, 'language' => \Kaleta\Core\Language::siteColumn()]);
        if ($order === null) {
            return $redirect((string) $error);
        }
        if (empty($order['duplicate'])) {
            $antispam->write($r->ip(), 'predobjednavka', 0);
        }
        // no PageCache::clear(): a page with the element is never cached (it sets withoutCache), so no cached page holds the free places

        return $redirect('ok', Preorders::number($order));
    }

    /**
     * The cancel page of an order: GET shows it and a button, POST cancels it – while the cut-off allows.
     *
     * @return array{0: string, 1: string, 2: int} heading, content HTML, HTTP status
     */
    public function cancelPage(string $token): array
    {
        $order = Preorders::byToken($this->app->db(), $token);
        if ($order === null) {
            return [t('Order not found'), '<p>' . e(t('This link does not belong to any order. It may have been removed already.')) . '</p>', 404];
        }
        $s = $this->app->settings();
        $details = '<p>' . e(t('Order no. %s', Preorders::number($order))) . '<br>' . e(Preorders::when($order, $s->int('preorder_slot_minutes'))) . '</p>';
        if ($order['status'] === 'cancelled') {
            return [t('Order cancelled'), $details . '<p>' . e(t('This order is cancelled.')) . '</p>', 200];
        }
        if (!Preorders::customerMayCancel($s, $order)) {
            return [t('Your order'), $details . '<p>' . e(t('The order can no longer be cancelled online. Please call us.')) . '</p>', 200];
        }
        if ($this->app->request->isPost() && $this->app->request->post('zrusit') === '1') {
            if (!Preorders::cancel($this->app, $order, 'customer')) {
                // the kitchen started on it between reading the page and the cancel (or it was cancelled meanwhile)
                $now = Preorders::byToken($this->app->db(), $token);

                return ($now['status'] ?? '') === 'cancelled'
                    ? [t('Order cancelled'), $details . '<p>' . e(t('This order is cancelled.')) . '</p>', 200]
                    : [t('Your order'), $details . '<p>' . e(t('The order can no longer be cancelled online. Please call us.')) . '</p>', 200];
            }

            return [t('Order cancelled'), $details . '<p>' . e(t('Your order is cancelled. You are welcome to order again.')) . '</p>', 200];
        }
        $deadline = Preorders::deadline((string) $order['pickup_day'], $s->get('preorder_cutoff_time'));

        return [t('Cancel the order?'), $details . '<form method="post" action="' . e($this->app->url('_preorder/cancel/' . $token)) . '"><input type="hidden" name="zrusit" value="1">'
            . '<p><button class="ka-tlacitko ka-tlacitko--primarni" type="submit">' . e(t('Yes, cancel the order')) . '</button></p>'
            . '<p>' . e(t('You can cancel online until %s.', format_date($deadline, true))) . '</p></form>', 200];
    }
}
