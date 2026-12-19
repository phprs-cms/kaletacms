<?php

declare(strict_types=1);

namespace Kaleta\Front;

use Kaleta\Builder\Elements\Preorder as Element;
use Kaleta\Core\Antispam;
use Kaleta\Core\App;
use Kaleta\Core\Captcha;
use Kaleta\Core\Firewall;
use Kaleta\Core\Preorders;
use Kaleta\Core\Response;

/**
 * The public side of pre-orders for pickup (4.1.0, Core\Preorders):
 *  - POST /_preorder                  the order itself – protected like the forms (Core\Antispam, the CAPTCHA when the
 *                                     site has one, a limit per address), the element taken from the PUBLISHED build,
 *                                     back to the page with a result code (4.1.1: back to the draft preview it came from);
 *  - /_preorder/cancel/<token>        the customer's cancel page (GET shows it, POST cancels – a link a mail client
 *                                     prefetches must not cancel anything), until the cut-off on the day before pickup.
 */
final class Preorder
{
    /** Orders one address may send in an hour and in a day (a fake order costs food: nothing is paid ahead). */
    private const int LIMIT = 5;
    private const int DAY_LIMIT = 20;

    /** The query parameters of a draft preview (Core\Preview, Kernel::siteParts) the form returns to. */
    private const array PREVIEW_PARAMETERS = ['preview_key', 'part', 'variant', 'popup'];

    public function __construct(private readonly App $app)
    {
    }

    /**
     * 4.1.1: the query of the draft preview a form was shown in, put together again from its known parameters; '' = not a
     * preview. It opens nothing by itself: the page checks the key or the signed-in user again (Kernel::canSeeDraft).
     */
    public static function previewQuery(string $query): string
    {
        parse_str($query, $given);
        if (($given['build'] ?? '') !== 'koncept') {
            return '';
        }
        $out = ['build' => 'koncept'];
        foreach (self::PREVIEW_PARAMETERS as $name) {
            $value = $given[$name] ?? '';
            if (is_string($value) && $value !== '' && strlen($value) <= 100) {
                $out[$name] = $value;
            }
        }

        return http_build_query($out);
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
        $path = preg_match('#^/[^\s\\\\?]*$#D', $back) && !str_starts_with($back, '//') ? $back : $this->app->url('');
        $preview = self::previewQuery($r->post('nahled'));
        $back = $path . '?' . ($preview !== '' ? $preview . '&' : '');
        $element = Forms::findElement($this->app->db(), $source, $r->post('prvek'), Element::TYPE, \Kaleta\Core\Language::siteColumn());
        if ($element === null) {
            // 4.1.1: sent from the preview of a page or a form that is not published – no order, and the preview says why
            $anchor = preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $r->post('kotva')) ? '#' . $r->post('kotva') : '';

            return Response::redirect($preview !== '' ? $back . 'preorder=' . rawurlencode($r->post('prvek')) . '&result=preview' . $anchor : $path, 303);
        }
        $redirect = fn (string $result, string $number = ''): Response => Response::redirect($back . 'preorder=' . rawurlencode($element['id']) . '&result=' . $result
            . ($number !== '' ? '&number=' . $number : '') . '#' . Element::anchor($element), 303);
        $antispam = new Antispam($this->app->db(), $this->app->settings());
        $reason = $antispam->reason($r, 'predobjednavka|' . $source . '|' . $element['id']);
        if ($reason === 'robot') {
            return $redirect('ok'); // the robot does not learn that it failed
        }
        if ($reason !== null) {
            return $redirect($reason === 'rychle' ? 'rychle' : 'overeni');
        }
        // 4.1.2: the visitor's address also behind Cloudflare – its customers shared one counter
        $visitor = Firewall::visitorKey($r, $this->app->settings());
        if (self::overLimit($antispam, $visitor)) {
            return $redirect('limit');
        }
        if (!Captcha::accepted($this->app->settings(), Captcha::verify($this->app->settings(), $r))) {
            return $redirect('captcha');
        }
        if ($r->post('souhlas') !== '1') {
            return $redirect('souhlas');
        }
        // 4.1.2: counted before the order is placed, under a lock of the address – orders sent at the same moment do not all
        // read the count before the others are written. The lock is released before place() takes its own; an order that was
        // refused or only repeated is taken off the count again
        $db = $this->app->db();
        $counted = $db->withLock($db->lockName('preorder-ip', Antispam::hash($visitor)), Preorders::LOCK_SECONDS,
            fn (): int => self::overLimit($antispam, $visitor) ? 0 : $antispam->write($visitor, 'predobjednavka', 0));
        if ($counted === null || $counted === 0) {
            return $redirect($counted === null ? 'retry' : 'limit');
        }
        $slot = $r->post('slot');
        [$day, $time] = preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/D', $slot, $m) ? [$m[1], $m[2]] : ['', ''];
        $items = $r->postMap('items');
        $order = null;
        try {
            [$order, $error] = Preorders::place($this->app, ['day' => $day, 'time' => $time, 'items' => $items, 'name' => $r->post('jmeno'), 'email' => $r->post('email'),
                'phone' => $r->post('telefon'), 'note' => $r->post('poznamka'), 'payment' => $r->post('platba'), 'source' => $path, 'language' => \Kaleta\Core\Language::siteColumn()]);
        } finally {
            if ($order === null || !empty($order['duplicate'])) {
                $db->delete('kontrola_ip', ['idk' => $counted]);
            }
        }
        if ($order === null) {
            return $redirect((string) $error);
        }
        // no PageCache::clear(): a page with the element is never cached (it sets withoutCache), so no cached page holds the free places

        return $redirect('ok', Preorders::number($order));
    }

    /** @phpstan-impure the count changes with the orders of others */
    private static function overLimit(Antispam $antispam, string $visitor): bool
    {
        return $antispam->count($visitor, 'predobjednavka', 0, 60) >= self::LIMIT || $antispam->count($visitor, 'predobjednavka', 0, 1440) >= self::DAY_LIMIT;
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
