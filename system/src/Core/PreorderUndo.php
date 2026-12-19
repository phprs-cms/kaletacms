<?php

declare(strict_types=1);

namespace Kaleta\Core;

/** A pre-order handed out or marked "not collected" by mistake goes back to ready for pickup (4.1.2; the rest of the counter's work is Core\Preorders). */
final class PreorderUndo
{
    /** An order with this pickup day and time or an earlier one is not collected by now (slot + preorder_no_show_minutes): "Y-m-d H:i". */
    public static function noShowBefore(Settings $s): string
    {
        return substr(Clock::at('-' . (max(1, $s->int('preorder_slot_minutes')) + max(0, $s->int('preorder_no_show_minutes'))) . ' minutes'), 0, 16);
    }

    /** Is the time to collect the order over – the hourly job marks it not collected? */
    public static function pickupOver(Settings $s, array $order): bool
    {
        return $order['pickup_day'] . ' ' . $order['pickup_time'] <= self::noShowBefore($s);
    }

    /**
     * Why a hand-out or a "not collected" marked by mistake cannot be taken back (4.1.2), null = undo() may do it. An order whose
     * personal data the retention removed is closed for good: nobody can tell any more whose it was.
     */
    public static function refusal(Settings $s, array $order): ?string
    {
        return match (true) {
            !in_array($order['status'], ['handed', 'no_show'], true) => 'Only an order handed out or not collected can be taken back.',
            $order['anonymised_at'] !== null => 'The personal data of this order are already removed, so it cannot be taken back.',
            // the hourly job would mark it again; the hand-out may still come from "not collected" (Preorders::hand())
            $order['status'] === 'no_show' && self::pickupOver($s, $order) => 'The pickup time is over. If the customer came after all, record the hand-out.',
            default => null,
        };
    }

    /**
     * Takes back a hand-out or a "not collected" marked by mistake (4.1.2): the order is ready for pickup again. A hand-out loses its
     * packaging and payment, so the totals of the day drop by them; its amount stays in the history. $seen = updated_at of the
     * order as the page showed it: a stale page (a colleague was faster) changes nothing. Returns null, or why it was not taken back.
     */
    public static function undo(App $app, array $order, string $seen): ?string
    {
        $refusal = self::refusal($app->settings(), $order);
        if ($refusal !== null) {
            return $refusal;
        }
        $handed = $order['status'] === 'handed';
        $done = $seen === (string) $order['updated_at'] && $app->db()->run("UPDATE {preorders} SET status = 'ready'" . ($handed ? ', packaging = NULL, paid_total = NULL, paid_by = NULL, handed_at = NULL' : '')
            . ', updated_at = ? WHERE id = ? AND status = ? AND updated_at = ? AND anonymised_at IS NULL', [Clock::now(), (int) $order['id'], (string) $order['status'], $seen])->rowCount() > 0;
        if (!$done) {
            return 'The order changed in the meantime. Open it again.';
        }
        Preorders::log($app, (int) $order['id'], $handed ? 'hand_undone' : 'status', $handed ? $order['paid_by'] . ' ' . $order['paid_total'] : 'ready');

        return null;
    }
}
