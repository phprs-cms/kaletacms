<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Notifications of the administration (3.26, table ka_notifications, migration 0112): the bell in the header bar with the
 * unread count, the Notifications screen (action=inbox, Admin\InboxPage) and the e-mail each person chose in My account
 * (ka_uzivatele.notify_email): instant (one e-mail right away, the default – as before 3.26), daily (one summary in the
 * morning) or off (the bell only).
 *
 * A notification says who did what where: a mention, an assignment, a comment on something of mine, a review date, a task
 * that is due (3.27, Core\Tasks – target 'task:<id>' for a task about nothing, which opens My work). It
 * keeps the actor's name (it still reads after the account is removed) and at most EXCERPT characters of plain text –
 * never the content of an enquiry (an assignment carries no excerpt at all). Kept KEEP_DAYS days.
 *
 *  - notify(): the one entry point for everyone (comments and mentions, MCP) – records and, for "instant", e-mails.
 *  - record(): the row only, for the callers that send their own e-mail (Assignment::notify, Validity::remindOwners) and
 *    mark it with markEmailed() – so nothing is e-mailed twice.
 *  - unreadCount(): one COUNT over the key (user_id, read_at, id) – the bell on every admin page.
 *  - run(): the hourly background job – once a day after DIGEST_HOUR (site time) the summary for "daily" people, and the
 *    clean-up (older than KEEP_DAYS, removed accounts, enquiries that are gone).
 */
final class Inbox
{
    /** What a notification can be about. */
    public const array KINDS = ['mention', 'assigned', 'comment', 'review_due', 'task_due',
        'fleet_expiry', // 3.30: a certificate or domain of a site in the fleet console ends soon (Fleet\Calendar, target 'fleet_site:<id>')
        'deletion_due', // 3.34: an undecided job application the person is responsible for will be deleted within a week (Core\ApplicationRetention::purge)
        'quote_expiring', 'quote_expired', // 3.38: a sent quote the person is responsible for expires soon / has expired (Core\QuoteDelivery::run, target 'quote:<id>')
        'quote_accepted', 'quote_declined', // 3.40: the customer accepted / declined it on its page (Core\Quotes::customerDecision)
        'escalated', // 3.42: a task of someone who reports to the person is overdue (Core\Tasks::escalate)
        'quote_prepared', // 3.42: a draft quote was prepared from a new enquiry about products (Core\QuoteIntake::prepareDraft) – never an amount
        'deputy_named', 'absence_added', // 3.47 (N166): named as deputy / an administrator recorded my absence (Core\Absences::announce) – the days only, no target
        'reply_failed', // 4.0.4: a reply to an enquiry or a quote the person sent could not be delivered (Core\ReplyGivenUp, target 'enquiry:<id>' | 'quote:<id>')
        'interview_due', 'interview_added', 'interview_moved', 'interview_cancelled', // 4.0.8: an interview one takes part in is coming up / one was added to it, it moved, it was cancelled (Core\Interviews, target 'interview:<id>' – never the applicant)
        'interview_removed', // 4.0.8: an interview one takes part in is cancelled because its application was deleted (Interviews::forget) – no target, the excerpt keeps the start and the position (accountPlace)
        'form_unreachable']; // 3.50.1: a published job application form can no longer be reached (Builder\ApplicationFormWatch – target "form:page:<id>" | "form:popup:<id>", opens Applications)

    /**
     * 3.42: the kinds a stand-in also gets while the person is away today (Core\Absences::standIn – the deputy, else whom the
     * person reports to; only someone who may open the place). A mention is addressed to the person by name and stays theirs;
     * the console's date reminders go to every administrator anyway.
     */
    public const array STAND_IN_KINDS = ['assigned', 'comment', 'review_due', 'task_due', 'deletion_due', 'quote_expiring', 'quote_expired', 'quote_accepted', 'quote_declined', 'escalated', 'quote_prepared', 'reply_failed'];

    /** The e-mail choices of ka_uzivatele.notify_email; the first is the default. */
    public const array EMAIL = ['instant', 'daily', 'off'];

    /** How long a notification is kept, in days. */
    public const int KEEP_DAYS = 90;

    /** The longest excerpt, in characters (plain text, like the draft comments). */
    public const int EXCERPT = 200;

    /** The daily summary goes out at the first background run after this hour of the site's clock. */
    public const int DIGEST_HOUR = 8;

    /** Notifications per screen. */
    public const int PAGE = 50;

    /** Prefixes of a target string ("enquiry:12", "page:5", "item:9", 3.28 "contact:3", "company:2", 3.30 "fleet_site:4", "fleet_customer:2", 3.31 "deal:7", 3.34 "application:5") => the kind of Core\Assignment that opens it. */
    public const array TARGETS = ['enquiry' => 'enquiry', 'page' => 'page', 'item' => 'item', 'contact' => 'contact', 'company' => 'company',
        'fleet_site' => 'fleet_site', 'fleet_customer' => 'fleet_customer', 'deal' => 'deal', 'application' => 'application',
        'quote' => 'quote']; // 3.40: a quote (follow-up tasks; Assignment::KINDS – the section Quotes)

    /**
     * Notifies a user: records the notification and, when they chose "instant", sends one e-mail now (queued, sent after
     * the response). Nothing for the actor themself, an unknown kind, or an account that is blocked or gone. Never throws –
     * a notification never undoes the work that caused it.
     *
     * @param string $kind mention | assigned | comment | review_due | task_due
     * @param string $target "enquiry:12", "page:5", "item:9", "task:3"
     * @param int|null $actorId who did it (null = Kaleta itself)
     * @param string $excerpt plain text, at most EXCERPT characters are kept (none for an assignment)
     */
    public static function notify(App $app, int $userId, string $kind, string $target, ?int $actorId, string $excerpt = ''): void
    {
        try {
            $note = self::record($app->db(), $userId, $kind, $target, $actorId, $excerpt, $app);
            if ($note !== null && $note['email'] === 'instant') {
                self::mailNow($app, $note);
            }
        } catch (\Throwable) {
            // the bell and the e-mail are a courtesy; the comment or the assignment stands
        }
    }

    /**
     * Records a notification without e-mailing it. Null when nothing was recorded: the actor themself, an unknown kind, a
     * blocked or removed account, or the table missing (before migration 0112).
     *
     * 3.42: when the person is away today and the kind is one of STAND_IN_KINDS, a copy is recorded for their stand-in
     * (Core\Absences::standIn – never the actor), marked standing_in_for = the away person's name, and – with $app given and
     * the stand-in's choice "instant" – e-mailed at once; the returned note stays the away person's own. $standingInFor
     * records a row that already is a stand-in's (Core\Departments::assignEnquiry): no further copy.
     *
     * @return array{id: int, user: array<string, mixed>, kind: string, target: string, actor_name: string, excerpt: string, email: string, standing_in_for: string}|null
     */
    public static function record(Db $db, int $userId, string $kind, string $target, ?int $actorId, string $excerpt = '', ?App $app = null, string $standingInFor = ''): ?array
    {
        $note = self::insert($db, $userId, $kind, $target, $actorId, $excerpt, $standingInFor);
        if ($note !== null && $standingInFor === '' && in_array($kind, self::STAND_IN_KINDS, true)) {
            // the stand-in must be able to open the place (3.42 review M2: a task's record, or the task itself), and gets no
            // second row of an event they were told of already in this request (review L7)
            $standIn = Absences::standIn($db, $userId, fn (int $uid): bool => $uid !== $actorId && self::standInMayOpen($db, $note['target'], $uid)
                && !isset(self::$recorded[$uid . '|' . $kind . '|' . $note['target']]));
            $copy = $standIn !== null ? self::insert($db, $standIn['id'], $kind, $target, $actorId, $excerpt, $standIn['for_name']) : null;
            if ($copy !== null && $app !== null && $copy['email'] === 'instant') {
                self::mailNow($app, $copy);
            }
        }

        return $note;
    }

    /** @var array<string, true> "user|kind|target" of every row recorded in this request (review L7) */
    private static array $recorded = [];

    /**
     * 3.42 review M2: may a stand-in open what a notification points to? A record: its section (Assignment::allowed). A
     * task: its record's section, or – a task about nothing – the task itself (Tasks::mayChange: its assignee, its creator,
     * an administrator); a task that is gone, or a place Kaleta does not know, gives no copy.
     */
    private static function standInMayOpen(Db $db, string $target, int $userId): bool
    {
        $parsed = self::parse($target);
        if ($parsed === null) {
            return false;
        }
        if ($parsed[0] !== 'task') {
            return isset(self::TARGETS[$parsed[0]]) && Assignment::allowed($db, self::TARGETS[$parsed[0]], $userId);
        }
        $task = Tasks::find($db, $parsed[1]);
        if ($task === null) {
            return false;
        }
        $about = $task['target'] !== null ? self::parse($task['target']) : null;
        if ($about !== null && isset(self::TARGETS[$about[0]])) {
            return Assignment::allowed($db, self::TARGETS[$about[0]], $userId);
        }

        return $task['target'] === null && Tasks::mayChange($db, $task, $userId);
    }

    /** @return array{id: int, user: array<string, mixed>, kind: string, target: string, actor_name: string, excerpt: string, email: string, standing_in_for: string}|null */
    private static function insert(Db $db, int $userId, string $kind, string $target, ?int $actorId, string $excerpt, string $standingInFor): ?array
    {
        $actorId = $actorId !== null && $actorId > 0 ? $actorId : null;
        // a reminder of my own task is still mine to get (3.27): only task_due reaches the actor themself
        if ($userId <= 0 || ($actorId === $userId && $kind !== 'task_due') || !in_array($kind, self::KINDS, true)) {
            return null;
        }
        try {
            $user = $db->one('SELECT idu, email, jazyk, register, notify_email FROM {uzivatele} WHERE idu = ? AND blokovat = 0', [$userId]);
            if ($user === null) {
                return null;
            }
            $actor = $actorId !== null ? (string) $db->value("SELECT IF(jmeno = '', user, jmeno) FROM {uzivatele} WHERE idu = ?", [$actorId]) : '';
            $excerpt = $kind === 'assigned' ? '' : self::excerpt($excerpt);
            $target = mb_substr($target, 0, 40);
            $standingInFor = mb_substr($standingInFor, 0, 100);
            $id = $db->insert('notifications', ['user_id' => $userId, 'kind' => $kind, 'target' => $target, 'actor_id' => $actorId,
                'actor_name' => mb_substr($actor, 0, 100), 'excerpt' => $excerpt, 'created_at' => Clock::now()] + ($standingInFor !== '' ? ['standing_in_for' => $standingInFor] : []));
            if (count(self::$recorded) >= 5000) {
                self::$recorded = []; // a long background run: the memory stays small
            }
            self::$recorded[$userId . '|' . $kind . '|' . $target] = true;
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return null;
        }

        return ['id' => $id, 'user' => $user, 'kind' => $kind, 'target' => $target, 'actor_name' => mb_substr($actor, 0, 100), 'excerpt' => $excerpt,
            'email' => self::emailMode((string) ($user['notify_email'] ?? '')), 'standing_in_for' => $standingInFor];
    }

    /** The e-mail choice of a user as stored: an unknown or empty value is the default (instant). Pure. */
    public static function emailMode(string $value): string
    {
        return in_array($value, self::EMAIL, true) ? $value : self::EMAIL[0];
    }

    /**
     * An excerpt as stored: the caller's plain text on one line (a "<" is text, escaped wherever it is shown), without
     * control characters, at most EXCERPT characters (an ellipsis when cut). Pure.
     */
    public static function excerpt(string $text): string
    {
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', (string) preg_replace('/\s+/u', ' ', $text)));

        return mb_strlen($text) > self::EXCERPT ? rtrim(mb_substr($text, 0, self::EXCERPT - 1)) . '…' : $text;
    }

    /**
     * Marks notifications as e-mailed (the caller sent the e-mail itself).
     *
     * @param list<int> $ids
     */
    public static function markEmailed(Db $db, array $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids), fn (int $id): bool => $id > 0));
        if ($ids === []) {
            return;
        }
        try {
            $db->run('UPDATE {notifications} SET emailed_at = ? WHERE id IN (' . implode(',', $ids) . ')', [Clock::now()]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            // before the migration
        }
    }

    /** How many unread notifications the user has – one COUNT over the key (user_id, read_at, id); 0 before the migration. */
    public static function unreadCount(Db $db, int $userId): int
    {
        try {
            return (int) $db->value('SELECT COUNT(*) FROM {notifications} WHERE user_id = ? AND read_at IS NULL', [$userId]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0;
        }
    }

    /**
     * The user's notifications, newest first, a page of PAGE at a time, each with the place it is about (place()).
     *
     * @return array{rows: list<array{id: int, kind: string, target: string, actor_id: int|null, actor_name: string, excerpt: string, standing_in_for: string, created_at: string, read_at: string|null, place: array<string, mixed>|null}>, more: bool}
     */
    public static function list(Db $db, int $userId, int $page = 1): array
    {
        $page = max(1, $page);
        try {
            $rows = $db->all('SELECT id, kind, target, actor_id, actor_name, excerpt, standing_in_for, created_at, read_at FROM {notifications} WHERE user_id = ? ORDER BY id DESC LIMIT '
                . (self::PAGE + 1) . ' OFFSET ' . (($page - 1) * self::PAGE), [$userId]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return ['rows' => [], 'more' => false];
        }
        $more = count($rows) > self::PAGE;
        $rows = array_slice($rows, 0, self::PAGE);
        $places = self::places($db, array_map(fn (array $r): string => (string) $r['target'], $rows));

        return ['rows' => array_map(fn (array $r): array => ['id' => (int) $r['id'], 'kind' => (string) $r['kind'], 'target' => (string) $r['target'],
            'actor_id' => $r['actor_id'] !== null ? (int) $r['actor_id'] : null, 'actor_name' => (string) $r['actor_name'], 'excerpt' => (string) $r['excerpt'],
            'standing_in_for' => (string) $r['standing_in_for'], 'created_at' => (string) $r['created_at'], 'read_at' => $r['read_at'] !== null ? (string) $r['read_at'] : null,
            'place' => $places[(string) $r['target']] ?? self::accountPlace((string) $r['kind'], (string) $r['excerpt'])], $rows), 'more' => $more];
    }

    /**
     * One notification of the user (for opening it) with its place; null when it is not theirs or does not exist.
     *
     * @return array{id: int, target: string, read_at: string|null, place: array<string, mixed>|null}|null
     */
    public static function one(Db $db, int $userId, int $id): ?array
    {
        try {
            $row = $db->one('SELECT id, kind, target, excerpt, read_at FROM {notifications} WHERE id = ? AND user_id = ?', [$id, $userId]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return null;
        }

        return $row === null ? null : ['id' => (int) $row['id'], 'target' => (string) $row['target'], 'read_at' => $row['read_at'] !== null ? (string) $row['read_at'] : null,
            'place' => self::places($db, [(string) $row['target']])[(string) $row['target']] ?? self::accountPlace((string) $row['kind'], (string) $row['excerpt'])];
    }

    /** Marks one notification of the user as read. Returns whether it changed. */
    public static function markRead(Db $db, int $userId, int $id): bool
    {
        try {
            return $db->run('UPDATE {notifications} SET read_at = ? WHERE id = ? AND user_id = ? AND read_at IS NULL', [Clock::now(), $id, $userId])->rowCount() > 0;
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return false;
        }
    }

    /** Marks every notification of the user as read. Returns how many changed. */
    public static function markAllRead(Db $db, int $userId): int
    {
        try {
            return $db->run('UPDATE {notifications} SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [Clock::now(), $userId])->rowCount();
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0;
        }
    }

    /**
     * Notifications about the given targets – deleted ($blank false) or with the excerpt blanked ($blank true, an
     * anonymised enquiry: its comments lose their text, so do the notifications quoting them). Called by
     * Comments::forgetEnquiries and anonymiseEnquiries.
     *
     * @param list<string> $targets
     */
    public static function forgetTargets(Db $db, array $targets, bool $blank = false): int
    {
        $targets = array_values(array_unique(array_filter($targets, fn (string $t): bool => $t !== '')));
        $changed = 0;
        try {
            foreach (array_chunk($targets, 500) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $changed += $blank ? $db->run("UPDATE {notifications} SET excerpt = '' WHERE target IN (" . $in . ')', $chunk)->rowCount()
                    : $db->run('DELETE FROM {notifications} WHERE target IN (' . $in . ')', $chunk)->rowCount();
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            // before the migration
        }

        return $changed;
    }

    /**
     * A comment was edited or deleted (Core\Comments): the notifications of its thread that quote its old text quote the new
     * one ('' for a deleted comment). The quote is compared as stored (excerpt()). Returns how many changed.
     */
    public static function requote(Db $db, string $target, string $old, string $new): int
    {
        $old = self::excerpt($old);
        if ($old === '') {
            return 0;
        }
        try {
            return $db->run("UPDATE {notifications} SET excerpt = ? WHERE target = ? AND excerpt = ? AND kind IN ('mention', 'comment')", [self::excerpt($new), mb_substr($target, 0, 40), $old])->rowCount();
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0;
        }
    }

    /**
     * Is the section of a record's kind switched off on the site (3.48: a customer or a company with Customers off, a deal
     * with the Pipeline off)? Its place is then named as text with "(section switched off)" – never a link to a 403.
     */
    public static function switchedOff(Settings $settings, string $kind): bool
    {
        $feature = ['contact' => 'customers', 'company' => 'customers', 'deal' => 'pipeline', 'applications' => Applications::EXTENSION, 'interview' => Applications::EXTENSION][$kind] ?? '';

        return $feature !== '' && !Extensions::isEnabled($settings, $feature);
    }

    /**
     * Where notifications point: per target the kind (enquiry | page | item), the id, a title (the form name of an enquiry
     * – never its fields –, the title of a page, the name and the collection of an item) and the admin path. 3.32: an
     * enquiry, a deal and a customer also carry 'name' (who and what, the deal's title, the customer's name) for
     * RecordTitle::place – screens of people with the section only; where() and the e-mails never use it. A target that
     * no longer exists (deleted, in the trash) or is unknown is left out. Batched: one query per kind.
     *
     * @param list<string> $targets
     * @return array<string, array{kind: string, id: int, title: string, name?: string, collection?: string, path: string}>
     */
    public static function places(Db $db, array $targets): array
    {
        $ids = [];
        foreach (array_unique($targets) as $target) {
            $parsed = self::parse($target);
            if ($parsed !== null) {
                $ids[$parsed[0]][] = $parsed[1];
            }
        }
        $out = [];
        if (isset($ids['enquiry'])) {
            // 3.32: 'name' = who and what (RecordTitle::enquiry) – shown only on screens of people with Enquiries, never e-mailed
            // 3.34 second review N6: a moved twin has no place
            foreach ($db->all('SELECT idp, formular, tema, zdroj, email, data, anonymizovano FROM {poptavky} WHERE idp IN (' . implode(',', array_unique($ids['enquiry'])) . ') AND '
                . EnquiryVisibility::visible($db, null, false)) as $r) {
                $out['enquiry:' . (int) $r['idp']] = ['kind' => 'enquiry', 'id' => (int) $r['idp'], 'title' => (string) $r['formular'], 'name' => RecordTitle::enquiry($r),
                    'path' => 'admin.php?module=enquiries&action=detail&id=' . (int) $r['idp']];
            }
        }
        if (isset($ids['page'])) {
            foreach ($db->all('SELECT ids, titulek FROM {stranky} WHERE smazano IS NULL AND ids IN (' . implode(',', array_unique($ids['page'])) . ')') as $r) {
                $out['page:' . (int) $r['ids']] = ['kind' => 'page', 'id' => (int) $r['ids'], 'title' => (string) $r['titulek'], 'path' => 'admin.php?module=pages&action=edit&id=' . (int) $r['ids']];
            }
        }
        if (isset($ids['item'])) {
            foreach ($db->all('SELECT p.idp, p.idk, p.nazev, k.nazev AS kolekce FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE p.smazano IS NULL AND p.idp IN ('
                . implode(',', array_unique($ids['item'])) . ')') as $r) {
                $out['item:' . (int) $r['idp']] = ['kind' => 'item', 'id' => (int) $r['idp'], 'title' => (string) $r['nazev'], 'collection' => (string) $r['kolekce'],
                    'path' => 'admin.php?module=collections&action=item&id=' . (int) $r['idk'] . '&item=' . (int) $r['idp']];
            }
        }
        if (isset($ids['contact']) || isset($ids['company'])) {
            $out += Contacts::places($db, $ids['contact'] ?? [], $ids['company'] ?? []); // 3.28: a customer, a company
        }
        if (isset($ids['deal'])) {
            $out += Deals::places($db, $ids['deal']); // 3.31: a deal, named by its number
        }
        if (isset($ids['application'])) {
            $out += Applications::places($db, $ids['application']); // 3.34: a job application, by its number and position only
        }
        if (isset($ids['interview'])) {
            $out += Interviews::places($db, $ids['interview']); // 4.0.8: the start and the position – it opens My work, also for someone without Applications
        }
        if (isset($ids['quote'])) {
            $out += QuoteDelivery::places($db, $ids['quote']); // 3.38: a quote, by its number only – never an amount or the customer
        }
        if (isset($ids['fleet_site']) || isset($ids['fleet_customer'])) {
            $out += \Kaleta\Fleet\ConsoleTasks::places($db, $ids['fleet_site'] ?? [], $ids['fleet_customer'] ?? []); // 3.30: a site, a customer of a fleet console
        }
        if (isset($ids['task'])) {
            // 3.27: a task about nothing (Core\Tasks) – it is done in My work; a deleted task is gone
            try {
                foreach ($db->all('SELECT id, title FROM {tasks} WHERE id IN (' . implode(',', array_unique($ids['task'])) . ')') as $r) {
                    $out['task:' . (int) $r['id']] = ['kind' => 'task', 'id' => (int) $r['id'], 'title' => (string) $r['title'], 'path' => 'admin.php?module=my_work#task-' . (int) $r['id']];
                }
            } catch (\PDOException $e) {
                Db::rethrowUnlessMissing($e);
                // before migration 0113
            }
        }

        return $out;
    }

    /**
     * 3.47 (N166): the place of a notification without a target that points to My account – being named as deputy leads to the
     * Colleagues tab, an absence recorded for me to my absences; null for any other
     * kind. 4.0.8: an interview cancelled with its deleted application ('interview_removed') reads its start and position
     * from the excerpt ("Y-m-d H:i <position>", Interviews::forget) – the interview is gone, the notice and its e-mail stay;
     * it opens My work. Pure.
     *
     * @return array{kind: string, id: int, title: string, path: string, starts_at?: string}|null
     */
    public static function accountPlace(string $kind, string $excerpt = ''): ?array
    {
        if ($kind === 'interview_removed') {
            return preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2})(?: (.*))?$/Du', $excerpt, $m) === 1
                ? ['kind' => 'interview', 'id' => 0, 'title' => trim($m[2] ?? ''), 'starts_at' => $m[1] . ':00', 'path' => 'admin.php?module=my_work'] : null;
        }

        return match ($kind) {
            'deputy_named' => ['kind' => 'account', 'id' => 0, 'title' => '', 'path' => 'admin.php?action=account&tab=colleagues'],
            'absence_added' => ['kind' => 'account', 'id' => 0, 'title' => '', 'path' => 'admin.php?action=account&tab=absence'],
            'form_unreachable' => ['kind' => 'applications', 'id' => 0, 'title' => '', 'path' => 'admin.php?module=applications'], // 3.50.1: everyone notified may open Applications
            default => null,
        };
    }

    /**
     * A target string as [kind, id] – "enquiry:12", "page:5", "item:9", "task:3" (3.27), "contact:4", "company:2" (3.28),
     * "fleet_site:4", "fleet_customer:2" (3.30: console tasks, calendar reminders), "deal:7" (3.31), "application:5" (3.34), "interview:3" (4.0.8);
     * null for anything else. Pure.
     *
     * @return array{0: string, 1: int}|null
     */
    public static function parse(string $target): ?array
    {
        return preg_match('/^(enquiry|page|item|task|contact|company|fleet_site|fleet_customer|deal|application|quote|interview):([1-9]\d{0,9})$/D', $target, $m) === 1 ? [$m[1], (int) $m[2]] : null;
    }

    /**
     * What happened, for the list and the e-mails, in the current language: "Jana mentioned you". Pure.
     */
    public static function what(string $kind, string $actor): string
    {
        $actor = $actor !== '' ? $actor : 'Kaleta';

        return match ($kind) {
            'mention' => t('%s mentioned you', $actor),
            'comment' => t('%s commented', $actor),
            'assigned' => t('%s made you responsible', $actor), // 3.32: one term for the responsible person (Core\Glossary)
            'review_due' => t('The review date has come'),
            'task_due' => t('A task is due'),
            'fleet_expiry' => t('A date of a site comes up'),
            'deletion_due' => t('An application will be deleted soon'), // 3.34
            'quote_expiring' => t('A quote expires in a few days'), // 3.38
            'quote_expired' => t('A quote has expired'),
            'quote_accepted' => t('The customer accepted a quote'), // 3.40
            'quote_declined' => t('The customer declined a quote'),
            'escalated' => t('A task of %s is overdue', $actor), // 3.42
            'quote_prepared' => t('A draft quote was prepared from an enquiry'), // 3.42
            'deputy_named' => t('%s named you as deputy', $actor), // 3.47 (N166)
            'absence_added' => t('%s recorded an absence for you', $actor),
            'form_unreachable' => t('A job application form can no longer be reached on the site'), // 3.50.1: the excerpt names the page or the pop-up
            'reply_failed' => t('An e-mail could not be delivered'), // 4.0.4; 4.0.8: also a reply to an applicant – no longer "customer"
            'interview_due' => t('An interview is coming up'), // 4.0.8
            'interview_added' => t('%s added you to an interview', $actor),
            'interview_moved' => t('%s moved an interview you take part in', $actor),
            'interview_cancelled' => t('%s cancelled an interview you take part in', $actor),
            'interview_removed' => t('An interview you take part in is cancelled – the application was removed'),
            default => $kind,
        };
    }

    /**
     * Whether the excerpt of a kind is shown as a quote: never for an assignment (it has none) and never for
     * 'interview_removed' (4.0.8: the excerpt is the data of its place). Pure.
     */
    public static function quotes(string $kind): bool
    {
        return !in_array($kind, ['assigned', 'interview_removed'], true);
    }

    /** 4.0.8: the start of an interview as a notification names it – the day in words and the time; '' for nothing. */
    private static function when(string $start): string
    {
        return $start === '' ? '' : format_date_long(substr($start, 0, 10)) . ', ' . substr($start, 11, 5);
    }

    /** 3.42: the line of a stand-in's copy, in the current language: "You are standing in for Jana, who is away." Pure. */
    public static function standingIn(string $name): string
    {
        return t('You are standing in for %s, who is away.', $name !== '' ? $name : t(Assignment::FORMER_USER));
    }

    /**
     * Where it happened, in the current language: "Enquiry #12 · Contact", "Page “Services”", "“Oak table” in Products";
     * "(no longer available)" when the place is gone. Pure.
     *
     * @param array<string, mixed>|null $place a value of places()
     */
    public static function where(?array $place): string
    {
        return match ($place['kind'] ?? null) {
            'enquiry' => t('Enquiry #%s · %s', (string) $place['id'], (string) $place['title']),
            'page' => t('Page “%s”', (string) $place['title']),
            'item' => t('“%s” in %s', (string) $place['title'], (string) ($place['collection'] ?? '')),
            'task' => t('Task “%s”', (string) $place['title']),
            'contact' => t('Customer #%s', (string) $place['id']), // 3.28: a number only – an e-mail of the bell never carries a customer's name
            'company' => t('Company “%s”', (string) $place['title']),
            'fleet_site' => t('Site “%s” in the fleet console', (string) $place['title']), // 3.30: console tasks, calendar reminders
            'fleet_customer' => t('Console customer “%s”', (string) $place['title']),
            'deal' => t('Deal #%s', (string) $place['id']), // 3.31: a number only – a deal's title may name a customer
            // 3.34: the number and the position only – never the applicant
            'application' => t('Application #%s · %s', (string) $place['id'], (string) $place['title'] !== '' ? (string) $place['title'] : t('no position')),
            'quote' => t('Quote %s', (string) $place['title']), // 3.38: the number only
            'account' => t('My account'), // 3.47 (N166): a note about an absence
            'applications' => t('Applications'), // 3.50.1: an application form that can no longer be reached
            // 4.0.8: the start and the position – never the applicant (colleagues without Applications get it too)
            'interview' => t('Interview on %s · %s', self::when((string) $place['starts_at']), (string) $place['title'] !== '' ? (string) $place['title'] : t('no position')),
            default => t('(no longer available)'),
        };
    }

    /**
     * The instant e-mail – subject and text in the recipient's administration language (the site's when they chose none):
     * who did what where, the excerpt in quotes when there is one (never for an assignment), the link, and where to change
     * the choice. Pure apart from the dictionaries.
     *
     * @param array<string, mixed> $recipient a row of ka_uzivatele with jazyk and register
     * @param array{kind: string, actor_name: string, excerpt: string, standing_in_for?: string} $note
     * @param array<string, mixed>|null $place
     * @return array{0: string, 1: string}
     */
    public static function mail(Settings $s, array $recipient, array $note, ?array $place, string $url, string $accountUrl): array
    {
        return Language::runWith((string) ($recipient['jazyk'] ?? '') ?: Language::defaults($s), function () use ($note, $place, $url, $accountUrl): array {
            $actor = $note['actor_name'] !== '' ? $note['actor_name'] : 'Kaleta';
            $where = self::where($place);
            $subject = match ($note['kind']) {
                'mention' => t('%s mentioned you: %s', $actor, $where),
                'comment' => t('%s commented on %s', $actor, $where),
                'assigned' => t('%s made you responsible for %s', $actor, $where),
                'task_due' => t('Task due: %s', $note['excerpt'] !== '' ? $note['excerpt'] : $where),
                'escalated' => t('Overdue task of %s: %s', $actor, $note['excerpt'] !== '' ? $note['excerpt'] : $where), // 3.42
                'deletion_due' => t('Will be deleted on %s: %s', $note['excerpt'], $where), // 3.34: the excerpt is the day
                'review_due' => t('Review by today: “%s”', (string) ($place['title'] ?? $where)),
                // 3.42 review M4: the quote kinds name the quote's number only; any other kind says what happened
                'quote_prepared' => t('Draft quote prepared: %s', $where),
                'quote_expiring' => t('Quote expires soon: %s', $where),
                'quote_expired' => t('Quote expired: %s', $where),
                'quote_accepted' => t('Quote accepted: %s', $where),
                'quote_declined' => t('Quote declined: %s', $where),
                'reply_failed' => t('E-mail not delivered: %s', $where), // 4.0.4: the number only; 4.0.8: neutral, also an applicant
                'interview_due' => t('Interview on %s: %s', self::when((string) ($place['starts_at'] ?? '')), (string) ($place['title'] ?? '') !== '' ? (string) $place['title'] : t('no position')), // 4.0.8
                'interview_removed' => t('Cancelled: %s', $where), // 4.0.8: the start and the position only
                default => self::what($note['kind'], $note['actor_name']),
            };
            $text = (($note['standing_in_for'] ?? '') !== '' ? self::standingIn((string) $note['standing_in_for']) . "\n\n" : '')
                . self::what($note['kind'], $note['actor_name']) . ': ' . $where . "\n";
            if ($note['excerpt'] !== '' && self::quotes($note['kind']) && mb_strlen($note['excerpt']) <= self::EXCERPT) {
                $text .= "\n“" . $note['excerpt'] . "”\n";
            }
            $text .= "\n" . t('Open it in the administration:') . "\n" . $url . "\n\n-- \n"
                . t('This e-mail came right away because of your choice in My account. You can have one summary a day instead, or none:') . "\n" . $accountUrl . "\n";

            return [$subject, $text];
        }, 'admin-', Language::normalizeRegister((string) ($recipient['register'] ?? '')));
    }

    /**
     * The daily summary – subject and text in the recipient's administration language: each notification on its own lines
     * (what, where, the excerpt, the link), then the Notifications screen and where to change the choice. Pure apart from
     * the dictionaries.
     *
     * @param array<string, mixed> $recipient
     * @param list<array{kind: string, actor_name: string, excerpt: string, url: string, place: array<string, mixed>|null, standing_in_for?: string}> $notes
     * @return array{0: string, 1: string}
     */
    public static function digest(Settings $s, array $recipient, array $notes, string $inboxUrl, string $accountUrl): array
    {
        return Language::runWith((string) ($recipient['jazyk'] ?? '') ?: Language::defaults($s), function () use ($s, $notes, $inboxUrl, $accountUrl): array {
            $lines = [];
            foreach ($notes as $n) {
                $lines[] = '- ' . self::what($n['kind'], $n['actor_name']) . ' – ' . self::where($n['place'])
                    . (($n['standing_in_for'] ?? '') !== '' ? ' (' . t('standing in for %s', (string) $n['standing_in_for']) . ')' : '')
                    . ($n['excerpt'] !== '' && self::quotes($n['kind']) ? "\n  “" . $n['excerpt'] . '”' : '') . ($n['url'] !== '' ? "\n  " . $n['url'] : '');
            }
            $site = $s->get('site_name');

            return [count($notes) === 1 ? t('1 new notification – %s', $site) : t('%d new notifications – %s', count($notes), $site),
                t('What happened since the last summary:') . "\n\n" . implode("\n\n", $lines) . "\n\n" . t('All notifications:') . "\n" . $inboxUrl . "\n\n-- \n"
                . t('You chose one summary a day in My account. You can have each notification right away instead, or none:') . "\n" . $accountUrl . "\n"];
        }, 'admin-', Language::normalizeRegister((string) ($recipient['register'] ?? '')));
    }

    /**
     * The hourly background job (Core\Scheduler, 'inbox'): once a day, at the first run after DIGEST_HOUR on the site's
     * clock, the clean-up and the summary for everyone who chose "daily" – one e-mail with their unread notifications not
     * e-mailed yet, which are then marked e-mailed. The day is written first, so a failure never sends a summary twice.
     * $now only for tests (tools/test.sh runs it at a fixed hour).
     */
    public static function run(App $app, ?\DateTimeImmutable $now = null): string
    {
        $s = $app->settings();
        $now ??= new \DateTimeImmutable();
        if (!self::due($s->get('inbox_digest_day'), $now)) {
            return 'not due';
        }
        $s->set('inbox_digest_day', $now->format('Y-m-d'));
        $db = $app->db();
        $purged = self::purge($db);
        if (Demo::active()) {
            return 'purged ' . $purged;
        }
        $base = rtrim($s->get('site_url') ?: $app->request->origin(), '/');
        $sent = 0;
        try {
            $users = $db->all("SELECT idu, email, jazyk, register FROM {uzivatele} WHERE notify_email = 'daily' AND blokovat = 0");
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 'purged ' . $purged;
        }
        foreach ($users as $user) {
            if (count(Mail::addresses((string) $user['email'])) !== 1) {
                continue; // the bell only; they stay "not e-mailed" until the person adds an address
            }
            $rows = $db->all('SELECT id, kind, target, actor_name, excerpt, standing_in_for FROM {notifications} WHERE user_id = ? AND read_at IS NULL AND emailed_at IS NULL ORDER BY id LIMIT 100', [(int) $user['idu']]);
            if ($rows === []) {
                continue;
            }
            $places = self::places($db, array_map(fn (array $r): string => (string) $r['target'], $rows));
            $place = fn (array $r): ?array => $places[(string) $r['target']] ?? self::accountPlace((string) $r['kind'], (string) $r['excerpt']); // 3.47 (N166)
            $notes = array_map(fn (array $r): array => ['kind' => (string) $r['kind'], 'actor_name' => (string) $r['actor_name'], 'excerpt' => (string) $r['excerpt'],
                'standing_in_for' => (string) $r['standing_in_for'], 'place' => $place($r), 'url' => $place($r) !== null ? $base . $app->url('admin.php?action=inbox&open=' . (int) $r['id']) : ''], $rows);
            [$subject, $text] = self::digest($s, $user, $notes, $base . $app->url('admin.php?action=inbox'), $base . $app->url('admin.php?action=account#notifications'));
            Mail::send($s, (string) $user['email'], $subject, $text); // a background job: a failure is queued for a retry
            self::markEmailed($db, array_map(fn (array $r): int => (int) $r['id'], $rows));
            $sent++;
        }

        return 'purged ' . $purged . ', summaries ' . $sent;
    }

    /** Is the daily run due: DIGEST_HOUR or later on the site's clock, and not yet today. Pure. */
    public static function due(string $lastDay, \DateTimeImmutable $now): bool
    {
        return (int) $now->format('G') >= self::DIGEST_HOUR && $lastDay !== $now->format('Y-m-d');
    }

    /**
     * The clean-up: notifications older than KEEP_DAYS, of accounts that were removed, and about enquiries that are gone
     * (deleted by a path that did not call forgetTargets). Returns how many rows went.
     */
    public static function purge(Db $db): int
    {
        try {
            $deleted = $db->run('DELETE FROM {notifications} WHERE created_at < ?', [Clock::at('-' . self::KEEP_DAYS . ' days')])->rowCount();
            $deleted += $db->run('DELETE FROM {notifications} WHERE NOT EXISTS (SELECT 1 FROM {uzivatele} u WHERE u.idu = user_id)')->rowCount();
            $targets = array_map(fn (array $r): string => (string) $r['target'], $db->all("SELECT DISTINCT target FROM {notifications} WHERE target LIKE 'enquiry:%'"));
            $ids = array_values(array_filter(array_map(fn (string $t): int => self::parse($t)[1] ?? 0, $targets)));
            $existing = [];
            foreach (array_chunk($ids, 500) as $chunk) {
                foreach ($db->all('SELECT idp FROM {poptavky} WHERE idp IN (' . implode(',', $chunk) . ')') as $r) {
                    $existing['enquiry:' . (int) $r['idp']] = true;
                }
            }

            $deleted += self::forgetTargets($db, array_values(array_filter($targets, fn (string $t): bool => !isset($existing[$t]))));
            // 4.0.8: about interviews that are gone (an application deleted by a path that did not call Interviews::forget)
            $interviews = array_map(fn (array $r): string => (string) $r['target'], $db->all("SELECT DISTINCT target FROM {notifications} WHERE target LIKE 'interview:%'"));

            return $deleted + ($interviews === [] ? 0 : self::forgetTargets($db, array_values(array_diff($interviews, array_keys(Interviews::places($db, array_map(fn (string $t): int => self::parse($t)[1] ?? 0, $interviews)))))));
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0;
        }
    }

    /**
     * The instant e-mail of one recorded notification: only to a single valid address, and only when its place exists
     * (a notification about something deleted meanwhile stays in the bell). Queued and sent after the response. For a caller of record() whose transaction the row belongs to
     * (Core\ReplyGivenUp); everyone else calls notify().
     *
     * @param array{id: int, user: array<string, mixed>, kind: string, target: string, actor_name: string, excerpt: string, email: string, standing_in_for: string} $note
     */
    public static function mailNow(App $app, array $note): void
    {
        $email = (string) ($note['user']['email'] ?? '');
        if (count(Mail::addresses($email)) !== 1 || Demo::active()) {
            return;
        }
        $db = $app->db();
        $place = self::places($db, [$note['target']])[$note['target']] ?? self::accountPlace($note['kind'], $note['excerpt']); // 3.47 (N166)
        if ($place === null) {
            return;
        }
        $s = $app->settings();
        $base = rtrim($s->get('site_url') ?: $app->request->origin(), '/');
        [$subject, $text] = self::mail($s, $note['user'], $note, $place, $base . $app->url('admin.php?action=inbox&open=' . $note['id']),
            $base . $app->url('admin.php?action=account#notifications'));
        Mail::later($s, $email, $subject, $text);
        self::markEmailed($db, [$note['id']]);
    }
}
