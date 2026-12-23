<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 3.55: an enquiry that waits for the customer – we replied (or answered from our own mail program) and the next move is
 * theirs. The one owner of ka_poptavky.waiting_since: nothing else writes or interprets the column.
 *
 * waiting_since is when the waiting started, on the site's clock; NULL = not waiting. It means something only on an open
 * enquiry: every reader asks for OPEN, so a resolved row never shows the mark even if a writer forgot to clear it. The
 * waiting ends by hand ("Customer answered"), by resolving, by a new enquiry from the same address (Front\Forms), by
 * spam, anonymisation and the customer's decision on a quote made from the enquiry. Kaleta never reads the worker's
 * mailbox, so an answer there does not end it.
 *
 * A waiting enquiry is still open (stav < 2) and still someone's: no count of open enquiries changes because of it.
 */
final class EnquiryWaiting
{
    /** The only SQL meaning of "waits for the customer" – every list, count and filter uses it. */
    public const string OPEN = 'stav < 2 AND waiting_since IS NOT NULL';

    /**
     * 4.3.3: the answer is ours again although something was sent – the customer answered ("Customer answered"), or our last
     * e-mail never reached them (Core\ReplyGivenUp). The moment stands before the replies in ka_poptavky.replies:
     * ["2026-12-21 10:00:00", {reply}, …]. EnquiryReply::decode() reads only the replies, so the next reply, which stores
     * the decoded list, takes the moment away. A mark at the start is found without reading the texts of the replies.
     */
    public const string RETURNED = "replies LIKE '[\"%'";

    /** Since when the enquiry has been waiting for us: that moment, otherwise when it came (SQL, a text or a DATETIME). */
    public const string OUR_TURN_SINCE = 'IF(' . self::RETURNED . ', SUBSTRING(replies, 3, 19), datum)';

    /**
     * Marks the enquiry as waiting for the customer. A repeated call keeps the first date (update_enquiry stays
     * idempotent) unless $restart – a new reply sent with "Waiting" counts the days from that message again.
     * Like a reply, it moves a new enquiry to read and gives one nobody handles to the person who marks it.
     *
     * @return bool true when the row changed
     * @throws \DomainException for a missing, resolved or anonymised enquiry
     */
    public static function set(App $app, int $idp, int $byUserId, bool $restart = false): bool
    {
        $db = $app->db();
        $row = $db->one('SELECT stav, prirazeno, anonymizovano, waiting_since FROM {poptavky} WHERE idp = ?', [$idp]);
        if ($row === null) {
            throw new \DomainException('The enquiry does not exist.');
        }
        if ((int) $row['stav'] === 2 || $row['anonymizovano'] !== null) {
            throw new \DomainException('A resolved enquiry does not wait for the customer – reopen it first.');
        }
        $changes = [];
        if ($row['waiting_since'] === null || $restart) {
            $changes['waiting_since'] = Clock::now();
        }
        if ((int) $row['stav'] === 0) {
            $changes['stav'] = 1; // as a reply does: a marked enquiry is no longer "new" in the menu badge
        }
        if ($row['prirazeno'] === null && $byUserId > 0) {
            $changes['prirazeno'] = $byUserId; // the rule of a reply: who marks it handles it, unless someone already does
            $changes['assigned_by'] = $byUserId;
        }
        if ($changes === []) {
            return false;
        }
        // review: one conditional statement – a row resolved or anonymised since the read above is never marked (a later
        // Reopen would bring back a waiting nobody set on the reopened enquiry)
        $set = implode(', ', array_map(fn (string $column): string => $column . ' = ?', array_keys($changes)));
        if ($db->run('UPDATE {poptavky} SET ' . $set . ' WHERE idp = ? AND stav < 2 AND anonymizovano IS NULL', [...array_values($changes), $idp])->rowCount() > 0) {
            return true;
        }
        $now = $db->one('SELECT stav, anonymizovano FROM {poptavky} WHERE idp = ?', [$idp]) ?? throw new \DomainException('The enquiry does not exist.');
        if ((int) $now['stav'] === 2 || $now['anonymizovano'] !== null) {
            throw new \DomainException('A resolved enquiry does not wait for the customer – reopen it first.');
        }

        return false; // the same values within one second: nothing to change
    }

    /** Ends the waiting of one enquiry (the enquiry stays open). True when it was waiting. */
    public static function clear(Db $db, int $idp): bool
    {
        return $db->run('UPDATE {poptavky} SET waiting_since = NULL WHERE idp = ? AND waiting_since IS NOT NULL', [$idp])->rowCount() > 0;
    }

    /** 4.3.3: ends the waiting because the customer answered: from now on the enquiry waits for us. True when it was waiting. */
    public static function customerAnswered(Db $db, int $idp): bool
    {
        return $db->transaction(function (Db $db) use ($idp): bool {
            $row = $db->one('SELECT replies FROM {poptavky} WHERE idp = ? AND waiting_since IS NOT NULL AND anonymizovano IS NULL FOR UPDATE', [$idp]);
            if ($row === null) {
                return self::clear($db, $idp);
            }

            return $db->run('UPDATE {poptavky} SET waiting_since = NULL, replies = ? WHERE idp = ?', [self::withReturned($row['replies'], Clock::now()), $idp])->rowCount() > 0;
        });
    }

    /**
     * 4.3.3: the reply or the quote sent at $sentAt never reached the customer (Core\ReplyGivenUp) – the enquiry waits for us
     * again, unless something was sent after it. Call it inside a transaction.
     */
    public static function undelivered(Db $db, int $idp, string $sentAt): void
    {
        $row = $db->one('SELECT replies FROM {poptavky} WHERE idp = ? AND anonymizovano IS NULL FOR UPDATE', [$idp]);
        if ($row === null || Quotes::sentForEnquiryAfter($db, $idp, $sentAt)
            || array_filter(EnquiryReply::decode($row['replies']), fn (array $reply): bool => $reply['at'] > $sentAt) !== []) {
            return;
        }
        $db->run('UPDATE {poptavky} SET replies = ? WHERE idp = ?', [self::withReturned($row['replies'], Clock::now()), $idp]);
    }

    /** The stored replies with the moment of RETURNED before them; null takes it away (an enquiry that moves to Applications). */
    public static function withReturned(?string $replies, ?string $at): ?string
    {
        $list = json_decode((string) $replies, true);
        $list = [...($at !== null ? [$at] : []), ...array_values(array_filter(is_array($list) ? $list : [], is_array(...)))];

        return $list !== [] ? (string) json_encode($list, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
    }

    /**
     * A new enquiry from the same address ends the waiting of the others (Front\Forms): the customer answered through the
     * site. One statement, compared without letter case as PersonalData compares addresses. Returns how many stopped waiting.
     */
    public static function clearForAddress(Db $db, string $email, int $exceptIdp): int
    {
        $address = PersonalData::normalise($email);
        if ($address === null) {
            return 0;
        }

        return $db->run("UPDATE {poptavky} SET waiting_since = NULL WHERE waiting_since IS NOT NULL AND idp <> ? AND email <> '' AND LOWER(email) = ?",
            [$exceptIdp, mb_strtolower($address)])->rowCount();
    }

    /** Whole calendar days since the waiting started (0 = today), on the site's clock; null when not waiting or unreadable. */
    public static function days(?string $since): ?int
    {
        $start = Clock::fromDb($since);
        if ($start === null) {
            return null;
        }
        $today = new \DateTimeImmutable(Clock::today(), Clock::zone());
        $days = (int) $start->setTime(0, 0)->diff($today)->format('%r%a');

        return max(0, $days);
    }

    /** The badge: "waiting for the customer since today / since yesterday / for N days" (translated); '' when not waiting. */
    public static function label(?string $since): string
    {
        $days = self::days($since);

        return match (true) {
            $days === null => '',
            $days === 0 => t('waiting for the customer since today'),
            $days === 1 => t('waiting for the customer since yesterday'),
            default => t('waiting for the customer for %d days', $days),
        };
    }

    /** Whether a row read with stav and waiting_since waits by the rule of OPEN. */
    public static function waits(array $row): bool
    {
        return (int) ($row['stav'] ?? 2) < 2 && ($row['waiting_since'] ?? null) !== null;
    }
}
