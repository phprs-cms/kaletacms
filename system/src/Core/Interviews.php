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

    /* ---------- planning (lane A) ---------- */

    /**
     * Plans an interview ($id null) or changes one; nothing is sent. Checks everything itself and throws \DomainException
     * with an English message for the person (the caller translates it with t()).
     *
     * @param int $applicationId the application of a new one; with $id it must be the interview's own
     * @param array{starts_at?: string, minutes?: int, place?: string, video_url?: string} $data starts_at = 'Y-m-d H:i' of the site's clock; with $id a missing key keeps the stored value
     * @param list<int>|null $people accounts taking part; null = as they are (only with $id)
     * @param int|null $sequence the sequence the person saw; null only for a new one
     * @param int $by the account that saves it (never notified about its own change)
     * @return array{id: int, tell: bool} tell = the applicant should hear of it: new, or the time, length, place or link changed
     */
    public static function save(App $app, ?int $id, int $applicationId, array $data, ?array $people, ?int $sequence, int $by): array
    {
        throw new \LogicException('Interviews::save() is not written yet.');
    }

    /**
     * Cancels a planned interview that has not started; nothing is sent. Throws \DomainException as save(), also when
     * $sequence is no longer the stored one.
     *
     * @return bool the applicant should be told (InterviewMail::kind() of the cancelled interview is not null)
     */
    public static function cancel(App $app, int $id, int $sequence, int $by): bool
    {
        throw new \LogicException('Interviews::cancel() is not written yet.');
    }

    /**
     * Who of the people is taken or away between two moments ('Y-m-d H:i:s'), or can no longer take part: finished sentences
     * through t(), never a customer, a reason of an absence or the applicant of the other interview. A warning, never a block.
     *
     * @param list<int> $people
     * @param int $exceptId the interview being looked at (0 = a new one)
     * @return list<string>
     */
    public static function conflicts(App $app, array $people, string $start, string $end, int $exceptId = 0): array
    {
        throw new \LogicException('Interviews::conflicts() is not written yet.');
    }

    /* ---------- reminders, deletion, places (lane A) ---------- */

    /** The reminder of the day before to everyone taking part, once per person and start (the job 'tasks'). Returns how many went. */
    public static function remind(App $app): int
    {
        throw new \LogicException('Interviews::remind() is not written yet.');
    }

    /**
     * Before applications are deleted: withdraws the waiting e-mails of their interviews and removes the notifications about
     * them. The rows go with the applications.
     *
     * @param list<int> $applicationIds
     */
    public static function forget(App $app, array $applicationIds): void
    {
        throw new \LogicException('Interviews::forget() is not written yet.');
    }

    /**
     * Which of the applications have a planned interview ahead, decided ones too.
     *
     * @param list<int> $applicationIds
     * @return array<int, string> application id => the start of the next one
     */
    public static function upcomingFor(Db $db, array $applicationIds): array
    {
        throw new \LogicException('Interviews::upcomingFor() is not written yet.');
    }

    /**
     * What a message adds after applications were rejected or hired: an interview is still planned (through t()); '' = none.
     *
     * @param list<int> $applicationIds
     */
    public static function stillPlannedText(Db $db, array $applicationIds): string
    {
        throw new \LogicException('Interviews::stillPlannedText() is not written yet.');
    }

    /**
     * The places of notifications about interviews (Inbox::places): the date and the position, never the applicant.
     *
     * @param list<int> $ids
     * @return array<string, array{kind: string, id: int, title: string, path: string}> 'interview:<id>' => place
     */
    public static function places(Db $db, array $ids): array
    {
        throw new \LogicException('Interviews::places() is not written yet.');
    }

    /* ---------- pure (lane A) ---------- */

    /**
     * What the applicant knows of the interview as it is now (the key applicant_told of the MCP tools). Pure.
     *
     * @param array<string, mixed> $interview
     * @return 'no'|'queued'|'sent'|'failed'|'known'|'outdated'
     */
    public static function applicantState(array $interview): string
    {
        throw new \LogicException('Interviews::applicantState() is not written yet.');
    }

    /**
     * The same as a sentence for the screens, through t(). Pure.
     *
     * @param array<string, mixed> $interview
     */
    public static function applicantLabel(array $interview): string
    {
        throw new \LogicException('Interviews::applicantLabel() is not written yet.');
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
        throw new \LogicException('Interviews::week() is not written yet.');
    }

    /** From when an interview is reminded of: 07:00 of the day before ('Y-m-d H:i:s'). Pure. */
    public static function reminderFrom(string $start): string
    {
        throw new \LogicException('Interviews::reminderFrom() is not written yet.');
    }
}
