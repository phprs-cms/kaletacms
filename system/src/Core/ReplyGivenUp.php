<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 4.0.4: a reply to an enquiry or a quote whose e-mail the mail queue gave up on (Mail::processQueue, after the last
 * attempt). Until then only System status knew – the enquiry stayed resolved although the customer never got an answer.
 *
 *  - Whoever sent it gets a notification (Inbox kind KIND); when they can no longer open the record, the responsible person;
 *    else nobody (the event mail.failed stays). Over MCP the sender is the user the connection belongs to.
 *  - The enquiry goes back from resolved to in progress, but only when that reply is the last thing that happened to it. A
 *    quote keeps its status. 4.3.3: either way the enquiry waits for our answer again (EnquiryWaiting::undelivered).
 *
 * The queue records one event mail.failed per message it gives up on – never for one that was withdrawn, whose link expired
 * or that a restore stopped. CURSOR is the last of those events handled here: it moves in the same transaction as the
 * notification, under a lock, so a message rings once – with two runs at the same time and after a run that died, too.
 * Without a new event a run costs one read of the index (type, id).
 */
final class ReplyGivenUp
{
    /** The kind of the notification (Core\Inbox). */
    public const string KIND = 'reply_failed';

    /** The setting with the id of the last event handled (internal). */
    public const string CURSOR = 'reply_failed_event';

    /** Older failures are history: an update to 4.0.4, or jobs that did not run for long, ring for nothing older. */
    private const string WINDOW = '-2 days';

    /** How many given-up messages one run handles; the next run goes on. */
    private const int BATCH = 50;

    /** What a person does to an enquiry that decides about its status (ka_protokol.akce of the section Enquiries). */
    private const string STATUS_ACTIONS = "'status', 'bulk', 'waiting', 'customer answered'";

    /** Handles the messages given up since the last run (Scheduler, with the mail queue). Returns how many people were told. */
    public static function settle(App $app): int
    {
        $db = $app->db();
        $cursor = $db->value('SELECT hodnota FROM {nastaveni} WHERE promenna = ?', [self::CURSOR]);
        if ($cursor === null) {
            $cursor = (int) $db->value("SELECT MAX(id) FROM {events} WHERE type = 'mail.failed' AND created_at < ?", [Clock::at(self::WINDOW)]);
            $db->run('INSERT IGNORE INTO {nastaveni} (promenna, hodnota) VALUES (?, ?)', [self::CURSOR, (string) $cursor]);
        }
        $told = 0;
        foreach ($db->all("SELECT id, created_at, data FROM {events} WHERE type = 'mail.failed' AND id > ? ORDER BY id LIMIT " . self::BATCH, [(int) $cursor]) as $event) {
            $told += $db->transaction(fn (): int => self::handle($app, $event));
        }

        return $told;
    }

    /**
     * One given-up message, inside a transaction: an error leaves the event for the next run, with nothing half done.
     *
     * @param array<string, mixed> $event
     */
    private static function handle(App $app, array $event): int
    {
        $db = $app->db();
        // the lock: a run at the same time waits here and then sees that the event is done
        if ((int) $db->value('SELECT hodnota FROM {nastaveni} WHERE promenna = ? FOR UPDATE', [self::CURSOR]) >= (int) $event['id']) {
            return 0;
        }
        $db->run('UPDATE {nastaveni} SET hodnota = ? WHERE promenna = ?', [(string) $event['id'], self::CURSOR]);
        // an event from before a restore came with the backup – what it speaks of may have been handled since
        $restored = (int) $db->value("SELECT MAX(id) FROM {events} WHERE type = 'backup.restored'");
        $data = json_decode((string) $event['data'], true);
        $mailId = is_array($data) ? (int) ($data['mail'] ?? 0) : 0;
        if ($mailId <= 0 || (int) $event['id'] < $restored || (string) $event['created_at'] < Clock::at(self::WINDOW)) {
            return 0;
        }
        // the row is gone when the person's data was erased
        $mail = $db->one('SELECT idp, vytvoreno, chyba FROM {posta} WHERE idp = ? AND odeslano IS NULL AND telo IS NULL AND dalsi_pokus IS NULL', [$mailId]);
        if ($mail === null || in_array((string) $mail['chyba'], [RestoreLedger::STOPPED, Mail::LEFT_OUT_OF_BACKUP, Mail::WITHDRAWN, Mail::LINK_EXPIRED], true)) {
            return 0;
        }

        return self::enquiry($app, $mailId, (string) $mail['vytvoreno']) ?? self::quote($app, $mailId, (string) $mail['vytvoreno']) ?? 0;
    }

    /** The message as a reply to an enquiry: told to one person (1), to nobody (0), or it is no such reply (null). */
    private static function enquiry(App $app, int $mailId, string $queuedAt): ?int
    {
        $db = $app->db();
        $s = $app->settings();
        if (!Extensions::isEnabled($s, 'poptavky')) {
            return null;
        }
        foreach (self::recordsQueued($db, 'enquiry.replied', 'enquiry', $queuedAt) as $idp) {
            $enquiry = $db->one('SELECT idp, stav, prirazeno, replies FROM {poptavky} WHERE idp = ? AND anonymizovano IS NULL AND ' . EnquiryVisibility::NOT_SPAM . ' AND '
                . EnquiryVisibility::visible($db, $s, false) . ' FOR UPDATE', [$idp]);
            $replies = EnquiryReply::decode($enquiry['replies'] ?? null);
            $position = array_search($mailId, array_column($replies, 'mail'), true);
            if ($enquiry === null || $position === false) {
                continue;
            }
            $reply = $replies[$position];
            if ((int) $enquiry['stav'] === 2 && $position === array_key_last($replies) && !self::touchedSince($db, $idp, $reply['at'])) {
                $db->run('UPDATE {poptavky} SET stav = 1, waiting_since = NULL WHERE idp = ?', [$idp]);
                ChangeLog::system($db, 'enquiries', 'reopened', '#' . $idp . ' (the reply could not be delivered)');
            }
            EnquiryWaiting::undelivered($db, $idp, $reply['at']);

            return self::tell($app, 'enquiry:' . $idp, [$reply['by_id'], (int) $enquiry['prirazeno']], fn (int $user): bool => Assignment::allowed($db, 'enquiry', $user));
        }

        return null;
    }

    /** The message as a sent quote: as enquiry(), without a change of status. A quote withdrawn, decided or anonymised since tells nobody. */
    private static function quote(App $app, int $mailId, string $queuedAt): ?int
    {
        $db = $app->db();
        foreach (self::recordsQueued($db, 'quote.sent', 'quote', $queuedAt) as $id) {
            $people = Quotes::peopleOfMail($db, $id, $mailId);
            if ($people !== null) {
                Quotes::undelivered($db, $id);
                return self::tell($app, 'quote:' . $id, $people, fn (int $user): bool => Quotes::mayOpen($db, $app->settings(), $user));
            }
        }

        return null;
    }

    /**
     * The records whose e-mail was put into the queue around that time. The event says so ("warning" = it waits in the
     * queue) and names the record, so the enquiries need not be searched for the number of a message. Two hours each way
     * also cover the change of the clocks.
     *
     * @return list<int>
     */
    private static function recordsQueued(Db $db, string $type, string $key, string $queuedAt): array
    {
        $at = new \DateTimeImmutable($queuedAt);
        $ids = [];
        foreach ($db->all("SELECT data FROM {events} WHERE type = ? AND severity = 'warning' AND created_at BETWEEN ? AND ?",
            [$type, $at->modify('-2 hours')->format('Y-m-d H:i:s'), $at->modify('+2 hours')->format('Y-m-d H:i:s')]) as $event) {
            $data = json_decode((string) $event['data'], true);
            $ids[] = is_array($data) ? (int) ($data[$key] ?? 0) : 0;
        }

        return array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));
    }

    /**
     * Did anybody write a note on the enquiry or decide about its status after the reply? Then its status is theirs. Up to
     * 4.0.3 the log of "resolve the selected ones" named no enquiry: such a row from before the update counts for every one.
     */
    private static function touchedSince(Db $db, int $idp, string $at): bool
    {
        return $db->value('SELECT 1 FROM {comments} WHERE target = ? AND created_at > ? LIMIT 1', ['enquiry:' . $idp, $at]) !== null
            || $db->value("SELECT 1 FROM {protokol} WHERE cas > ? AND ((modul = 'enquiries' AND akce IN (" . self::STATUS_ACTIONS . ") AND popis IN ('', ?))
                OR (modul = 'claude' AND akce = 'update_enquiry' AND popis = ?)) LIMIT 1", [$at, '#' . $idp, (string) $idp]) !== null;
    }

    /**
     * Notifies the first of the people who may open the record. The notification names the record by its number – never the
     * customer or the text – and its own e-mail belongs to no record, so a failure of that one rings for nobody.
     *
     * 4.0.8: InterviewMail::settle tells of an e-mail about an interview in the same way.
     *
     * @param list<int> $people
     * @param callable(int): bool $mayOpen
     */
    public static function tell(App $app, string $target, array $people, callable $mayOpen): int
    {
        foreach ($people as $user) {
            if ($user > 0 && $mayOpen($user)) {
                $note = Inbox::record($app->db(), $user, self::KIND, $target, null, '', $app);
                if ($note !== null && $note['email'] === 'instant') {
                    Inbox::mailNow($app, $note); // only puts it into the mail queue – in this transaction, like the notification
                }

                return $note !== null ? 1 : 0;
            }
        }

        return 0;
    }
}
