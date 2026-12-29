<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Interviews of job applications (4.0.8, tables ka_interviews and ka_interview_people, migration 0148; part of the feature
 * "applications"). Several rounds are several rows; they go with their application (a foreign key).
 *
 *  - The time is the clock on the wall of the site, as with bookings – never converted.
 *  - Planning, changing and cancelling send nothing to the applicant and never change the application's status: what the
 *    applicant was told, and the e-mails with the calendar file, are Core\InterviewMail.
 *  - sequence grows with each change of time, length, place or link and with the cancellation; a form sends the one it
 *    showed, so nobody overwrites a change they have not seen.
 *  - Any active account may take part. Without the section Applications a person gets the time, place and position only:
 *    forUser() then does not read the applicant at all. Every other read is for people with the section.
 *
 * An interview (find(), of(), between()) is an array of: id, application_id, date (the day, Y-m-d), starts_at, ends_at,
 * place, video_url, status (planned | cancelled), uid, organizer, sequence, known_sequence, told_count, told_sequence,
 * told_state (queued | sent | failed | known | null), told_mail_id, told_at, told_by, created_by, created_at, updated_at,
 * cancelled_at, people (ids of the accounts, in the order they were added; names: Assignment::labels) – and of its
 * application: application_status, assignee_id, job_item_id, job_title, language, name, email.
 */
final class Interviews
{
    /** Minutes the form offers. */
    public const array LENGTHS = [30, 45, 60, 90, 120];

    /** 4.7.0: how the interview is held – it follows from what is stored (type()): a place, a link of the call, or both. */
    public const array TYPES = ['in_person' => 'In person', 'online' => 'Online meeting', 'both' => 'In person, with a link for joining online'];
    public const int DEFAULT_LENGTH = 60;

    /** Interviews one person's My work shows at most. */
    public const int MY_MAX = 100;

    /** The columns that are numbers or NULL. */
    private const array NUMBERS = ['id', 'application_id', 'sequence', 'known_sequence', 'told_count', 'told_sequence', 'told_mail_id', 'told_by', 'created_by', 'assignee_id', 'job_item_id'];

    /* ---------- reading ---------- */

    /**
     * Every interview of an application, the earliest first – past and cancelled ones too.
     *
     * @return list<array<string, mixed>>
     */
    public static function of(Db $db, int $applicationId): array
    {
        return self::read($db, 'i.application_id = ?', [$applicationId]);
    }

    /**
     * One interview with its application, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function find(Db $db, int $id): ?array
    {
        return self::read($db, 'i.id = ?', [$id])[0] ?? null;
    }

    /** A key of TYPES for a stored interview (Interviews::save never stores one without a place and a link). @param array<string, mixed> $interview */
    public static function type(array $interview): string
    {
        return (string) ($interview['video_url'] ?? '') === '' ? 'in_person' : ((string) ($interview['place'] ?? '') === '' ? 'online' : 'both');
    }

    /**
     * The interviews that start from $from (included) to $to (not included), both 'Y-m-d H:i:s' or a day, the earliest
     * first; those of decided applications too (application_status says so).
     *
     * @param string $job '' = every position, 'none' = without a position, otherwise the number of the job's item
     * @param int $person 0 = everyone, otherwise only those the account takes part in
     * @return list<array<string, mixed>>
     */
    public static function between(Db $db, string $from, string $to, string $job = '', int $person = 0, bool $cancelled = false): array
    {
        $where = 'i.starts_at >= ? AND i.starts_at < ?';
        $params = [$from, $to];
        if (!$cancelled) {
            $where .= " AND i.status = 'planned'";
        }
        if ($job === 'none') {
            $where .= ' AND a.job_item_id IS NULL';
        } elseif ($job !== '') {
            $where .= ' AND a.job_item_id = ?';
            $params[] = (int) $job;
        }
        if ($person > 0) {
            $where .= ' AND EXISTS (SELECT 1 FROM {interview_people} p WHERE p.interview_id = i.id AND p.user_id = ?)';
            $params[] = $person;
        }

        return self::read($db, $where, $params);
    }

    /**
     * The planned interviews a person takes part in that have not ended, of undecided applications, the soonest first (My
     * work). Without the section ($mayOpen false) a row holds only id, application_id, date, starts_at, ends_at, place,
     * video_url and job_title; with it also name, email and what applicantState() reads.
     *
     * @return list<array<string, mixed>>
     */
    public static function forUser(Db $db, int $userId, bool $mayOpen): array
    {
        $columns = 'i.id, i.application_id, i.starts_at, i.ends_at, i.place, i.video_url, a.job_title'
            . ($mayOpen ? ', a.name, a.email, i.status, i.sequence, i.known_sequence, i.told_sequence, i.told_state, i.told_at' : '');
        try {
            $rows = $db->all('SELECT ' . $columns . ' FROM {interviews} i JOIN {applications} a ON a.id = i.application_id JOIN {interview_people} p ON p.interview_id = i.id'
                . " WHERE p.user_id = ? AND i.status = 'planned' AND i.ends_at > ? AND a.status NOT IN ('hired', 'rejected') ORDER BY i.starts_at, i.id LIMIT " . self::MY_MAX, [$userId, Clock::now()]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return []; // before migration 0148
        }

        return array_map(self::row(...), $rows);
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    private static function read(Db $db, string $where, array $params): array
    {
        try {
            $rows = $db->all('SELECT i.*, a.status AS application_status, a.assignee_id, a.job_item_id, a.job_title, a.language, a.name, a.email'
                . ' FROM {interviews} i JOIN {applications} a ON a.id = i.application_id WHERE ' . $where . ' ORDER BY i.starts_at, i.id', $params);
            $people = [];
            if ($rows !== []) {
                foreach ($db->all('SELECT interview_id, user_id FROM {interview_people} WHERE interview_id IN (' . implode(',', array_map(intval(...), array_column($rows, 'id'))) . ') ORDER BY id') as $p) {
                    $people[(int) $p['interview_id']][] = (int) $p['user_id'];
                }
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return []; // before migration 0148
        }

        return array_map(fn (array $r): array => self::row($r) + ['people' => $people[(int) $r['id']] ?? []], $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function row(array $row): array
    {
        foreach (self::NUMBERS as $column) {
            if (isset($row[$column])) {
                $row[$column] = (int) $row[$column];
            }
        }

        return $row + ['date' => substr((string) $row['starts_at'], 0, 10)];
    }

    /* ---------- planning ---------- */

    /** The refusals of save() and cancel(), in English (the caller translates them with t()). */
    public const string STALE = 'Someone changed this interview meanwhile – check it and save again.';

    public const string DECIDED = 'This application is decided – open it again first.';

    public const string GONE = 'The interview does not exist.';

    public const string PAST = 'This interview has already started or is over.';

    /** The kinds of notifications about an interview (Core\Inbox::KINDS): the reminder, and to colleagues when added, moved, cancelled. */
    public const array NOTICES = ['interview_due', 'interview_added', 'interview_moved', 'interview_cancelled', 'interview_removed'];

    /**
     * Plans an interview ($id null) or changes one; nothing is sent. Checks everything itself and throws \DomainException
     * with an English message for the person (the caller translates it with t()).
     *
     * Colleagues are saved as a difference, so whoever stays keeps their reminder. The ones added and – when the time or the
     * length changed – the ones staying get a notification (never $by). Whoever saves it inside the reminder window and takes
     * part is marked reminded: no reminder of what they have just entered.
     *
     * @param int $applicationId the application of a new one; with $id it must be the interview's own (0 = any)
     * @param array{starts_at?: string, minutes?: int, place?: string, video_url?: string} $data starts_at = 'Y-m-d H:i' of the site's clock; with $id a missing key keeps the stored value
     * @param list<int>|null $people accounts taking part; null = as they are (only with $id)
     * @param int|null $sequence the sequence the person saw; null only for a new one
     * @param int $by the account that saves it (never notified about its own change)
     * @return array{id: int, tell: bool} tell = the applicant should hear of it: new, or the time, length, place or link changed
     */
    public static function save(App $app, ?int $id, int $applicationId, array $data, ?array $people, ?int $sequence, int $by): array
    {
        $db = $app->db();
        $old = null;
        if ($id !== null) {
            $old = self::find($db, $id);
            if ($old === null || ($applicationId > 0 && $old['application_id'] !== $applicationId)) {
                throw new \DomainException(self::GONE);
            }
            if ($old['status'] !== 'planned' || $sequence !== $old['sequence']) {
                throw new \DomainException(self::STALE);
            }
            if ((string) $old['starts_at'] <= Clock::now()) {
                throw new \DomainException(self::PAST);
            }
            $applicationId = $old['application_id'];
            $status = (string) $old['application_status'];
        } else {
            $status = $db->value('SELECT status FROM {applications} WHERE id = ?', [$applicationId]);
            if (!is_string($status)) {
                throw new \DomainException('The application does not exist.');
            }
        }
        if (in_array($status, Applications::DECIDED, true)) {
            throw new \DomainException(self::DECIDED);
        }
        $storedMinutes = $old !== null ? self::minutes((string) $old['starts_at'], (string) $old['ends_at']) : self::DEFAULT_LENGTH;
        $start = array_key_exists('starts_at', $data) ? self::start((string) $data['starts_at']) : (string) ($old['starts_at'] ?? self::start(''));
        $minutes = array_key_exists('minutes', $data) ? (int) $data['minutes'] : $storedMinutes;
        if ($minutes !== $storedMinutes && !in_array($minutes, self::LENGTHS, true)) {
            throw new \DomainException('Choose a length from the list.');
        }
        $place = array_key_exists('place', $data) ? self::line((string) $data['place'], 200) : (string) ($old['place'] ?? '');
        $video = array_key_exists('video_url', $data) ? self::line((string) $data['video_url'], 500) : (string) ($old['video_url'] ?? '');
        if ($video !== '' && (!str_starts_with(strtolower($video), 'https://') || filter_var($video, FILTER_VALIDATE_URL) === false)) {
            throw new \DomainException('The video link must start with https://.');
        }
        if ($place === '' && $video === '') {
            throw new \DomainException('Fill in a place or a video link.');
        }
        $moved = $old === null || $start !== $old['starts_at'] || $minutes !== $storedMinutes;
        if ($moved && ($start <= Clock::now() || $start > Clock::at('+1 year'))) {
            throw new \DomainException('The interview must start in the future, within a year.');
        }
        $end = (new \DateTimeImmutable($start))->modify('+' . $minutes . ' minutes')->format('Y-m-d H:i:s');
        if ($moved && (self::twice($start) || self::twice($end))) {
            // the night the clocks go back: the wall time is read as either hour, so the calendar file could not say which
            throw new \DomainException('This time occurs twice that night (the clocks go back) – choose another time.');
        }
        $stored = $old['people'] ?? [];
        $chosen = $people === null ? $stored : self::chosen($app, $people, $stored);
        if ($chosen === []) {
            throw new \DomainException('Choose at least one colleague.');
        }
        $changed = $old === null || $moved || $place !== $old['place'] || $video !== $old['video_url'];
        $added = array_values(array_diff($chosen, $stored));
        $removed = array_values(array_diff($stored, $chosen));
        if ($old !== null && !$changed && $added === [] && $removed === []) {
            return ['id' => $old['id'], 'tell' => false];
        }
        $now = Clock::now();
        $twin = null;
        $id = $db->transaction(function () use ($db, $old, $applicationId, $start, $end, $place, $video, $changed, $added, $removed, $now, $by, &$twin): int {
            if ($old === null) {
                // a double click or a repeated MCP call plans it once: the same application, start, place and link is the same interview
                $db->value('SELECT id FROM {applications} WHERE id = ? FOR UPDATE', [$applicationId]);
                $twin = $db->value("SELECT id FROM {interviews} WHERE application_id = ? AND starts_at = ? AND place = ? AND video_url = ? AND status = 'planned' ORDER BY id LIMIT 1",
                    [$applicationId, $start, $place, $video]);
                if ($twin !== null) {
                    return (int) $twin;
                }
                $id = $db->insert('interviews', ['application_id' => $applicationId, 'starts_at' => $start, 'ends_at' => $end, 'place' => $place, 'video_url' => $video,
                    'uid' => bin2hex(random_bytes(16)), 'created_by' => $by > 0 ? $by : null, 'created_at' => $now, 'updated_at' => $now]);
            } else {
                $id = $old['id'];
                // locked and compared, not judged by the rows an UPDATE changed: a change of colleagues alone may change no column
                $current = $db->one('SELECT sequence, status FROM {interviews} WHERE id = ? FOR UPDATE', [$id]);
                if ($current === null || $current['status'] !== 'planned' || (int) $current['sequence'] !== $old['sequence']) {
                    throw new \DomainException(self::STALE);
                }
                $set = $changed ? ', starts_at = ?, ends_at = ?, place = ?, video_url = ?, sequence = sequence + 1' : '';
                $db->run('UPDATE {interviews} SET updated_at = ?' . $set . ' WHERE id = ?', [$now, ...($changed ? [$start, $end, $place, $video] : []), $id]);
            }
            foreach ($added as $user) {
                $db->insert('interview_people', ['interview_id' => $id, 'user_id' => $user]);
            }
            if ($removed !== []) {
                $db->run('DELETE FROM {interview_people} WHERE interview_id = ? AND user_id IN (' . implode(',', $removed) . ')', [$id]);
            }
            if (in_array($by, [...$added, ...($old['people'] ?? [])], true) && $now >= self::reminderFrom($start)) {
                $db->run('UPDATE {interview_people} SET reminded_for = ? WHERE interview_id = ? AND user_id = ?', [$start, $id, $by]);
            }

            return $id;
        });
        if ($twin !== null) {
            $existing = self::find($db, $id);

            return ['id' => $id, 'tell' => $existing !== null && InterviewMail::kind($existing) !== null];
        }
        if ($old !== null && $changed) {
            self::withdrawOutdated($app, $id);
        }
        Applications::touch($db, $applicationId);
        $timeMoved = $old !== null && $moved;
        if ($old === null || $changed) {
            Applications::log($app, $old === null ? 'interview' : 'interview_change', sprintf('#%d interview %s %s', $applicationId, $old === null ? 'planned' : ($timeMoved ? 'moved' : 'changed'), substr($start, 0, 16)));
        }
        foreach ($added as $user) {
            Inbox::notify($app, $user, 'interview_added', 'interview:' . $id, $by);
        }
        if ($timeMoved) {
            foreach (array_diff($chosen, $added) as $user) {
                Inbox::notify($app, $user, 'interview_moved', 'interview:' . $id, $by);
            }
        }

        return ['id' => $id, 'tell' => $changed];
    }

    /**
     * Cancels a planned interview that has not started; nothing is sent. Throws \DomainException as save(), also when
     * $sequence is no longer the stored one. The colleagues taking part are told (never $by).
     *
     * @return bool the applicant should be told (InterviewMail::kind() of the cancelled interview is not null)
     */
    public static function cancel(App $app, int $id, int $sequence, int $by): bool
    {
        $db = $app->db();
        $old = self::find($db, $id) ?? throw new \DomainException(self::GONE);
        if ($old['status'] !== 'planned' || $old['sequence'] !== $sequence) {
            throw new \DomainException(self::STALE);
        }
        if ((string) $old['starts_at'] <= Clock::now()) {
            throw new \DomainException(self::PAST);
        }
        $now = Clock::now();
        if ($db->run("UPDATE {interviews} SET status = 'cancelled', sequence = sequence + 1, cancelled_at = ?, updated_at = ? WHERE id = ? AND sequence = ? AND status = 'planned'",
            [$now, $now, $id, $sequence])->rowCount() !== 1) {
            throw new \DomainException(self::STALE);
        }
        self::withdrawOutdated($app, $id);
        Applications::touch($db, $old['application_id']);
        Applications::log($app, 'interview_cancel', sprintf('#%d interview cancelled %s', $old['application_id'], substr((string) $old['starts_at'], 0, 16)));
        foreach ($old['people'] as $user) {
            Inbox::notify($app, $user, 'interview_cancelled', 'interview:' . $id, $by);
        }
        $cancelled = self::find($db, $id);

        return $cancelled !== null && InterviewMail::kind($cancelled) !== null;
    }

    /**
     * Who of the people is taken or away between two moments ('Y-m-d H:i:s'), or can no longer take part: finished sentences
     * through t(), never a customer, a reason of an absence or the applicant of the other interview. A warning, never a block.
     * Interviews of decided applications do not count; bookings only while Bookings is on.
     *
     * @param list<int> $people
     * @param int $exceptId the interview being looked at (0 = a new one)
     * @return list<string>
     */
    public static function conflicts(App $app, array $people, string $start, string $end, int $exceptId = 0): array
    {
        $db = $app->db();
        $people = array_values(array_unique(array_filter(array_map(intval(...), $people), fn (int $id): bool => $id > 0)));
        if ($people === []) {
            return [];
        }
        $active = array_map(intval(...), array_column($db->all('SELECT idu FROM {uzivatele} WHERE blokovat = 0 AND idu IN (' . implode(',', $people) . ')'), 'idu'));
        $span = fn (string $from, string $to): string => substr($from, 11, 5) . '–' . substr($to, 11, 5);
        $out = [];
        foreach (array_diff($people, $active) as $user) {
            $out[] = t('%s can no longer take part – the account is blocked or was removed. Choose someone else.', Assignment::label($db, $user));
        }
        if ($active === []) {
            return $out;
        }
        $taken = [];
        try {
            $rows = $db->all('SELECT p.user_id, i.starts_at, i.ends_at FROM {interview_people} p JOIN {interviews} i ON i.id = p.interview_id JOIN {applications} a ON a.id = i.application_id'
                . " WHERE p.user_id IN (" . implode(',', $active) . ") AND i.status = 'planned' AND i.id <> ? AND a.status NOT IN ('hired', 'rejected') AND i.starts_at < ? AND i.ends_at > ?"
                . ' ORDER BY i.starts_at, i.id', [$exceptId, $end, $start]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            $rows = []; // before migration 0148
        }
        foreach ($rows as $r) {
            $taken[(int) $r['user_id']] ??= $span((string) $r['starts_at'], (string) $r['ends_at']);
        }
        foreach ($taken as $user => $when) {
            $out[] = t('%s already has another interview then (%s).', Assignment::label($db, $user), $when);
        }
        if (Booking::isOn($app->settings())) {
            foreach (Booking::busyUsers($db, $active, $start, $end) as $user => $when) {
                $out[] = t('%s has a booking then (%s).', Assignment::label($db, $user), $when);
            }
        }
        foreach (array_keys(Absences::between($db, $active, substr($start, 0, 10), substr($end, 0, 10))) as $user) {
            $out[] = t('%s is away that day.', Assignment::label($db, $user));
        }

        return $out;
    }

    /**
     * After the time, place or link changed, or the interview was cancelled: an e-mail still waiting in the queue tells an
     * older version, so it is taken back – read again after the change, so one claimed while the change was being saved
     * goes too (an e-mail claimed later tells the new version and stays).
     */
    private static function withdrawOutdated(App $app, int $id): void
    {
        if ($app->db()->value("SELECT 1 FROM {interviews} WHERE id = ? AND told_state = 'queued' AND told_sequence < sequence", [$id]) !== null) {
            InterviewMail::withdraw($app, [$id]);
        }
    }

    /**
     * After the site's time zone changed from $from to $to (4.0.9, Admin\Modules\Settings::actionTimeZone, either choice):
     * the interviews keep their clock time (TimeZoneConversion::CIVIL), but the calendar file an applicant got named the old
     * zone's moment. Every planned interview ahead that the applicant was told of, or that waits in the mail queue, and whose
     * moment moved gets a new version – Write to the applicant then offers the change with the corrected file. A waiting
     * e-mail with the old moment is taken out of the queue. Nothing is sent. Returns how many interviews were touched.
     * 4.0.10: the count leaves out interviews of rejected applications (a hired person may still have a meeting ahead, so
     * those count) – but they get the new version and lose a waiting e-mail too, since a rejected application can be opened
     * again. It runs with Applications off too – the new version is what later offers the corrected file when the feature is
     * on again; the settings screen then only leaves out the message.
     */
    public static function afterZoneChange(App $app, string $from, string $to): int
    {
        $db = $app->db();
        $now = Clock::now();
        $ids = [];
        $count = 0;
        foreach ($db->all("SELECT i.id, i.starts_at, i.ends_at, a.status AS application_status FROM {interviews} i LEFT JOIN {applications} a ON a.id = i.application_id"
            . " WHERE i.status = 'planned' AND i.starts_at > ? AND (i.known_sequence IS NOT NULL OR i.told_state = 'queued')", [$now]) as $r) {
            if (self::zoneMoves((string) $r['starts_at'], $from, $to) || self::zoneMoves((string) $r['ends_at'], $from, $to)) {
                $ids[] = (int) $r['id'];
                $count += $r['application_status'] === 'rejected' ? 0 : 1;
            }
        }
        if ($ids === []) {
            return 0;
        }
        // only the version: a moment written now could be converted once more by the batches of a large site
        $db->run("UPDATE {interviews} SET sequence = sequence + 1 WHERE status = 'planned' AND id IN (" . implode(',', $ids) . ')');
        InterviewMail::withdraw($app, $ids);

        return $count;
    }

    /** Whether a moment of the site's clock ('Y-m-d H:i:s') is another instant in zone $to than in zone $from. Pure. */
    public static function zoneMoves(string $wall, string $from, string $to): bool
    {
        return (new \DateTimeImmutable($wall, new \DateTimeZone($from)))->getTimestamp() !== (new \DateTimeImmutable($wall, new \DateTimeZone($to)))->getTimestamp();
    }

    /**
     * The interview of an application that offers "Move to Interview" (4.0.9): the application is still invited, no planned
     * interview is ahead or under way, and one planned interview has ended – the latest of them; null otherwise. A person
     * clicks it; nothing moves by itself. Pure.
     *
     * @param list<array<string, mixed>> $interviews Interviews::of
     * @param string $now 'Y-m-d H:i:s' of the site's clock
     */
    public static function advanceOffered(string $applicationStatus, array $interviews, string $now): ?int
    {
        if ($applicationStatus !== 'invited') {
            return null;
        }
        $offered = null;
        foreach ($interviews as $i) {
            if ($i['status'] !== 'planned') {
                continue;
            }
            if ((string) $i['ends_at'] > $now) {
                return null; // another round ahead, or this one still going on
            }
            $offered = (int) $i['id']; // of() is the earliest first
        }

        return $offered;
    }

    /**
     * The days the date picker of the form offers (4.0.9): today up to a year ahead, as save() allows for a new or moved
     * interview; a stored day outside stays selectable, so an unchanged interview can still be saved. Pure.
     *
     * @param string $stored the stored start ('' for a new interview)
     * @param string $now 'Y-m-d H:i:s' of the site's clock
     * @return array{0: string, 1: string} min, max as 'Y-m-d'
     */
    public static function dateLimits(string $stored, string $now): array
    {
        $min = substr($now, 0, 10);
        $max = (new \DateTimeImmutable($now))->modify('+1 year')->format('Y-m-d');
        $day = substr($stored, 0, 10);
        if ($day !== '') {
            [$min, $max] = [min($min, $day), max($max, $day)];
        }

        return [$min, $max];
    }

    /** Whether a moment of the site's clock ('Y-m-d H:i:s') occurs twice – the night the clocks go back. */
    private static function twice(string $wall): bool
    {
        $at = new \DateTimeImmutable($wall);
        foreach ([-3600, -1800, 1800, 3600] as $shift) {
            if ($at->setTimestamp($at->getTimestamp() + $shift)->format('Y-m-d H:i:s') === $wall) {
                return true;
            }
        }

        return false;
    }

    /** 'Y-m-d H:i' of the site's clock as 'Y-m-d H:i:s'; refuses a malformed value and a time the clocks skip. */
    private static function start(string $value): string
    {
        $value = trim($value);
        $at = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/D', $value) === 1 ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value) : false;
        $errors = \DateTimeImmutable::getLastErrors();
        if ($at === false || ($errors !== false && $errors['warning_count'] > 0)) {
            throw new \DomainException('Choose a date and a time.');
        }
        if ($at->format('Y-m-d H:i') !== $value) {
            throw new \DomainException('This time does not exist on that day (the clocks change).');
        }

        return $at->format('Y-m-d H:i:s');
    }

    /** Real minutes between two moments of the site's clock (across a change of the clocks too). */
    private static function minutes(string $start, string $end): int
    {
        return (int) round(((new \DateTimeImmutable($end))->getTimestamp() - (new \DateTimeImmutable($start))->getTimestamp()) / 60);
    }

    /** One line of text: no control characters, at most $max characters. */
    private static function line(string $value, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F\x{2028}\x{2029}]+/u', ' ', $value)), 0, $max);
    }

    /**
     * The accounts that may take part: any active one; someone stored already stays even when blocked meanwhile (the
     * warning asks to choose someone else). In the order given.
     *
     * @param list<int> $people
     * @param list<int> $stored
     * @return list<int>
     */
    private static function chosen(App $app, array $people, array $stored): array
    {
        $eligible = Handover::eligible($app->db(), $app->settings(), []);

        return array_values(array_unique(array_filter(array_map(intval(...), $people), fn (int $id): bool => isset($eligible[$id]) || in_array($id, $stored, true))));
    }

    /* ---------- reminders, deletion, places ---------- */

    /**
     * The reminder of the day before to everyone taking part, once per person and start (the job 'tasks'): planned, the
     * application undecided, the feature on, an active account, the start ahead, and now at or after reminderFrom(). The
     * claim comes first – a run that dies in between loses a reminder, never doubles it. A moved interview reminds again.
     * Returns how many went.
     */
    public static function remind(App $app): int
    {
        if (!Applications::isOn($app->settings())) {
            return 0;
        }
        $db = $app->db();
        $now = Clock::now();
        // reminderFrom(start) <= now  <=>  start before the day after tomorrow (from 07:00) or before tomorrow (until then)
        $until = (new \DateTimeImmutable(substr($now, 0, 10)))->modify(substr($now, 11) >= '07:00:00' ? '+2 days' : '+1 day')->format('Y-m-d H:i:s');
        try {
            $due = $db->all('SELECT p.id, p.user_id, i.id AS interview_id, i.starts_at, i.status, i.sequence, i.known_sequence, i.told_sequence, i.told_state, u.jazyk, u.register'
                . ' FROM {interview_people} p JOIN {interviews} i ON i.id = p.interview_id JOIN {applications} a ON a.id = i.application_id JOIN {uzivatele} u ON u.idu = p.user_id AND u.blokovat = 0'
                . " WHERE i.status = 'planned' AND a.status NOT IN ('hired', 'rejected') AND i.starts_at > ? AND i.starts_at < ? AND (p.reminded_for IS NULL OR p.reminded_for <> i.starts_at)"
                . ' ORDER BY i.starts_at, p.id LIMIT 200', [$now, $until]);
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0; // before migration 0148
        }
        $sent = 0;
        foreach ($due as $r) {
            if ($now < self::reminderFrom((string) $r['starts_at'])
                || $db->run('UPDATE {interview_people} SET reminded_for = ? WHERE id = ? AND (reminded_for IS NULL OR reminded_for <> ?)', [$r['starts_at'], (int) $r['id'], $r['starts_at']])->rowCount() !== 1) {
                continue; // another run took it
            }
            Inbox::notify($app, (int) $r['user_id'], 'interview_due', 'interview:' . (int) $r['interview_id'], null, self::reminderNote($app, $r));
            $sent++;
        }

        return $sent;
    }

    /**
     * The excerpt of a reminder: for someone who may open Applications, that the applicant was not told (in their
     * administration language); '' otherwise – never the applicant.
     *
     * @param array<string, mixed> $row
     */
    private static function reminderNote(App $app, array $row): string
    {
        if (!Assignment::allowed($app->db(), 'application', (int) $row['user_id'])) {
            return '';
        }
        $text = match (self::applicantState($row)) {
            'no' => 'The applicant has not been told yet',
            'outdated' => 'The applicant does not know about the change yet',
            default => '',
        };

        return $text === '' ? '' : (string) Language::runWith((string) ($row['jazyk'] ?? '') ?: Language::defaults($app->settings()), fn (): string => t($text), 'admin-',
            Language::normalizeRegister((string) ($row['register'] ?? '')));
    }

    /**
     * Before applications are deleted: withdraws the waiting e-mails of their interviews and removes the notifications about
     * them. The rows go with the applications. The colleagues taking part in a planned interview that has not ended are told
     * it is cancelled because the application was removed ('interview_removed' – never $by, never the applicant: the start
     * and the position only, kept in the notice itself, so it outlives the interview). The applicant is not told.
     *
     * @param list<int> $applicationIds
     * @param int $by who deletes them (0 = Kaleta: the retention, the applicant's own request, a restore)
     */
    public static function forget(App $app, array $applicationIds, int $by = 0): void
    {
        $applicationIds = array_values(array_unique(array_filter(array_map(intval(...), $applicationIds), fn (int $id): bool => $id > 0)));
        if ($applicationIds === []) {
            return;
        }
        $db = $app->db();
        try {
            $rows = $db->all('SELECT i.id, i.told_state, i.status, i.starts_at, i.ends_at, a.job_title FROM {interviews} i JOIN {applications} a ON a.id = i.application_id WHERE i.application_id IN ('
                . implode(',', $applicationIds) . ')');
            $ahead = array_filter($rows, fn (array $r): bool => $r['status'] === 'planned' && (string) $r['ends_at'] > Clock::now());
            $people = $ahead === [] ? [] : $db->all('SELECT interview_id, user_id FROM {interview_people} WHERE interview_id IN (' . implode(',', array_map(intval(...), array_column($ahead, 'id'))) . ') ORDER BY id');
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return; // before migration 0148
        }
        $about = array_column($ahead, null, 'id');
        foreach ($people as $p) {
            $r = $about[(int) $p['interview_id']];
            Inbox::notify($app, (int) $p['user_id'], 'interview_removed', '', $by > 0 ? $by : null, substr((string) $r['starts_at'], 0, 16) . ' ' . trim((string) $r['job_title']));
        }
        $waiting = array_map(intval(...), array_column(array_filter($rows, fn (array $r): bool => $r['told_state'] === 'queued'), 'id'));
        if ($waiting !== []) {
            InterviewMail::withdraw($app, $waiting);
        }
        Inbox::forgetTargets($db, array_map(fn (array $r): string => 'interview:' . (int) $r['id'], $rows));
    }

    /**
     * Which of the applications have a planned interview ahead, decided ones too.
     *
     * @param list<int> $applicationIds
     * @return array<int, string> application id => the start of the next one
     */
    public static function upcomingFor(Db $db, array $applicationIds): array
    {
        $applicationIds = array_values(array_unique(array_filter(array_map(intval(...), $applicationIds), fn (int $id): bool => $id > 0)));
        $out = [];
        try {
            foreach (array_chunk($applicationIds, 500) as $chunk) {
                foreach ($db->all("SELECT application_id, MIN(starts_at) AS next FROM {interviews} WHERE application_id IN (" . implode(',', $chunk) . ") AND status = 'planned' AND starts_at > ? GROUP BY application_id", [Clock::now()]) as $r) {
                    $out[(int) $r['application_id']] = (string) $r['next'];
                }
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return []; // before migration 0148
        }

        return $out;
    }

    /**
     * What a message adds after applications were rejected or hired: an interview is still planned (through t()); '' = none.
     *
     * @param list<int> $applicationIds
     */
    public static function stillPlannedText(Db $db, array $applicationIds): string
    {
        $upcoming = self::upcomingFor($db, $applicationIds);
        if ($upcoming === []) {
            return '';
        }

        return count(array_unique(array_map(intval(...), $applicationIds))) === 1
            ? t('An interview is still planned for %s – cancel it on the application.', format_date(reset($upcoming), true))
            : t('%d of them still have a planned interview – open them to cancel it.', count($upcoming));
    }

    /**
     * The places of notifications about interviews (Inbox::places): the start and the position, never the applicant – a
     * colleague without Applications gets them too, so they open My work. A cancelled interview keeps its place.
     *
     * @param list<int> $ids
     * @return array<string, array{kind: string, id: int, title: string, starts_at: string, path: string}> 'interview:<id>' => place
     */
    public static function places(Db $db, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map(intval(...), $ids), fn (int $id): bool => $id > 0)));
        $out = [];
        try {
            foreach ($ids === [] ? [] : $db->all('SELECT i.id, i.starts_at, a.job_title FROM {interviews} i JOIN {applications} a ON a.id = i.application_id WHERE i.id IN (' . implode(',', $ids) . ')') as $r) {
                $out['interview:' . (int) $r['id']] = ['kind' => 'interview', 'id' => (int) $r['id'], 'title' => (string) $r['job_title'], 'starts_at' => (string) $r['starts_at'],
                    'path' => 'admin.php?module=my_work#interview-' . (int) $r['id']];
            }
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            // before migration 0148
        }

        return $out;
    }

    /* ---------- pure ---------- */

    /**
     * What the applicant knows of the interview as it is now (the key applicant_told of the MCP tools): no (never told, or
     * a cancelled one they never knew of), queued (an e-mail waits), sent or known (they know the current state – by e-mail,
     * or a person marked it), failed (the last e-mail about the current state probably did not go out), outdated (they know
     * an older state). Pure.
     *
     * @param array<string, mixed> $interview
     * @return 'no'|'queued'|'sent'|'failed'|'known'|'outdated'
     */
    public static function applicantState(array $interview): string
    {
        $told = $interview['told_state'] ?? null;
        if ($told === 'queued') {
            return 'queued';
        }
        $sequence = (int) $interview['sequence'];
        $known = isset($interview['known_sequence']) ? (int) $interview['known_sequence'] : null;
        $failedNow = $told === 'failed' && (int) ($interview['told_sequence'] ?? -1) === $sequence;
        if ($known === $sequence) {
            return $told === 'known' ? 'known' : 'sent';
        }
        if ($failedNow) {
            return 'failed';
        }
        if ($known === null) {
            return $told === 'failed' && ($interview['status'] ?? '') === 'planned' ? 'failed' : 'no';
        }

        return 'outdated';
    }

    /**
     * The same as a sentence for the screens, through t(); '' for a cancelled interview the applicant never knew of. Pure
     * apart from the dictionaries.
     *
     * @param array<string, mixed> $interview
     */
    public static function applicantLabel(array $interview): string
    {
        $cancelled = ($interview['status'] ?? '') === 'cancelled';

        return match (self::applicantState($interview)) {
            'no' => $cancelled ? '' : t('The applicant has not been invited yet'),
            'queued' => t('E-mail waiting in the mail queue'),
            'sent' => t('Applicant told by e-mail on %s', format_date((string) ($interview['told_at'] ?? ''), true)),
            'known' => t('The applicant knows (marked on %s)', format_date((string) ($interview['told_at'] ?? ''), true)),
            'failed' => t('The e-mail probably did not go out – send it again or call'),
            'outdated' => $cancelled ? t('The applicant does not know it was cancelled yet') : t('The applicant does not know about the change yet'),
        };
    }

    /**
     * The week of a day, from Monday, in the shape of Fleet\Calendar::month with one week. $day 'Y-m-d' (anything else: the
     * week of $today). Pure.
     *
     * @param list<array<string, mixed>> $events between()
     * @return array{from: string, to: string, previous: string, next: string, weeks: list<list<array{date: string, day: int, in_month: bool, today: bool, events: list<array<string, mixed>>}>>} from and to = Monday and Sunday, previous and next = a day to open
     */
    public static function week(array $events, string $day, string $today): array
    {
        $at = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) === 1 ? \DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;
        if ($at === false || $at->format('Y-m-d') !== $day || (int) $at->format('Y') < 2000 || (int) $at->format('Y') > 2100) {
            $at = \DateTimeImmutable::createFromFormat('!Y-m-d', $today) ?: new \DateTimeImmutable('today');
        }
        $monday = $at->modify('-' . ((int) $at->format('N') - 1) . ' days');
        $byDay = [];
        foreach ($events as $e) {
            $byDay[(string) $e['date']][] = $e;
        }
        $week = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $monday->modify('+' . $i . ' days');
            $date = $d->format('Y-m-d');
            $week[] = ['date' => $date, 'day' => (int) $d->format('j'), 'in_month' => true, 'today' => $date === $today, 'events' => $byDay[$date] ?? []];
        }

        return ['from' => $week[0]['date'], 'to' => $week[6]['date'], 'previous' => $monday->modify('-7 days')->format('Y-m-d'), 'next' => $monday->modify('+7 days')->format('Y-m-d'), 'weeks' => [$week]];
    }

    /** From when an interview is reminded of: 07:00 of the day before ('Y-m-d H:i:s'). Pure. */
    public static function reminderFrom(string $start): string
    {
        return (new \DateTimeImmutable(substr($start, 0, 10)))->modify('-1 day')->format('Y-m-d') . ' 07:00:00';
    }
}
