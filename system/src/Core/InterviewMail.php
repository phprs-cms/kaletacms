<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * What an applicant is told about an interview (4.0.8, Core\Interviews): an invitation, a change or a cancellation by e-mail
 * with a calendar file, or "the applicant already knows". Nothing goes out by itself – a person sends each e-mail, or Claude
 * after the user confirmed its exact text; ApplicationReplies::reply is the only sender.
 *
 * The state is on the interview: known_sequence is the version the applicant certainly knows, told_state how the last telling
 * ended (queued | sent | failed | known), told_count the counter that claims a sending, so the same e-mail never goes twice.
 * settle() finishes what waited in the mail queue. "An interview" below is an array of Interviews::find().
 */
final class InterviewMail
{
    /** What there is to tell. */
    public const array KINDS = ['invitation', 'change', 'cancellation'];

    /**
     * The e-mails, [subject, text]: English source texts of the visitor dictionaries. A line with {{place}} or {{video_link}}
     * is left out whole when there is none. A person may rewrite the text before it goes; there is no template in Settings.
     */
    public const array TEXTS = [
        'invitation' => ['Interview on {{date}} – {{position}}', "Hello {{name}},\n\nthank you for your application for {{position}}. We would like to invite you to an interview.\n\nDate: {{date}}\nTime: {{time}}\nPlace: {{place}}\nVideo call: {{video_link}}\n\nThe attached file adds the interview to your calendar. If the time does not suit you, please reply to this e-mail.\n\nKind regards\n{{company}}"],
        'change' => ['Interview changed – {{position}}', "Hello {{name}},\n\nyour interview for {{position}} has changed. The new details:\n\nDate: {{date}}\nTime: {{time}}\nPlace: {{place}}\nVideo call: {{video_link}}\n\nThe attached file updates the interview in your calendar. If it does not suit you, please reply to this e-mail.\n\nKind regards\n{{company}}"],
        'cancellation' => ['Interview cancelled – {{position}}', "Hello {{name}},\n\nunfortunately we have to cancel your interview for {{position}} on {{date}} at {{time}}. We will get back to you.\n\nThe attached file removes it from your calendar.\n\nKind regards\n{{company}}"],
    ];

    /** The title of the calendar entry: with a position, and of an application without one. */
    public const array SUMMARIES = ['Interview – {{position}}, {{company}}', 'Interview – {{company}}'];

    /** What a person reads when the e-mail they saw is no longer the one to send (a second click, a faster colleague, a moved interview). */
    public const string STALE = 'This e-mail has already been sent, or the interview changed meanwhile. Check it before sending again.';

    /**
     * Which e-mail the applicant should get now; null = they know the current state, or never heard of an interview that was
     * cancelled. An invitation that failed may have arrived after all, so its cancellation is offered. Says nothing about
     * whether it can go out (a past interview, a waiting e-mail – send() refuses those). Pure.
     *
     * @param array<string, mixed> $interview status, sequence, known_sequence, told_state
     * @return 'invitation'|'change'|'cancellation'|null
     */
    public static function kind(array $interview): ?string
    {
        $known = $interview['known_sequence'] ?? null;
        $outdated = $known !== null && (int) $known < (int) $interview['sequence'];
        if ($interview['status'] === 'cancelled') {
            return $outdated || ($interview['told_state'] ?? null) === 'failed' ? 'cancellation' : null;
        }

        return $known === null ? 'invitation' : ($outdated ? 'change' : null);
    }

    /**
     * The status an application moves to when the applicant is told: an invitation makes a new or reviewed one invited, by
     * e-mail or "already knows" alike; anything else leaves it (null). Pure.
     */
    public static function statusAfter(string $kind, string $status): ?string
    {
        return $kind === 'invitation' && in_array($status, ['new', 'reviewed'], true) ? 'invited' : null;
    }

    /* ---------- the calendar file ---------- */

    /**
     * The calendar file (RFC 5545, 5546). UID, SEQUENCE, times and ORGANIZER come from the interview; PUBLISH (the downloaded
     * file) has no ORGANIZER and no ATTENDEE. It says nothing of the colleagues or of the administration. Pure.
     *
     * @param array<string, mixed> $interview
     * @param 'REQUEST'|'CANCEL'|'PUBLISH' $method
     * @param string $summary the title in the applicant's language
     * @param string $attendee the address the e-mail goes to ('' with PUBLISH)
     * @param string $now DTSTAMP, 'Y-m-d H:i:s' of the site's clock
     */
    public static function ics(array $interview, string $method, string $summary, string $attendee, string $now): string
    {
        [$place, $link] = [trim((string) $interview['place']), trim((string) $interview['video_url'])];
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Kaleta//Interviews//EN', 'CALSCALE:GREGORIAN', 'METHOD:' . $method,
            'BEGIN:VEVENT', 'UID:kaleta-interview-' . $interview['uid'], 'SEQUENCE:' . (int) $interview['sequence'], 'DTSTAMP:' . Calendar::utc($now),
            'DTSTART:' . Calendar::utc((string) $interview['starts_at']), 'DTEND:' . Calendar::utc((string) $interview['ends_at']), 'SUMMARY:' . self::text($summary)];
        if ($place . $link !== '') {
            $lines[] = 'LOCATION:' . self::text($place !== '' ? $place : $link);
        }
        if ($link !== '') {
            $lines[] = 'DESCRIPTION:' . self::text($link);
        }
        if ($method !== 'PUBLISH') {
            $lines[] = 'ORGANIZER:' . self::mailto((string) $interview['organizer']);
            $lines[] = 'ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION' . ($method === 'REQUEST' ? ';RSVP=TRUE' : '') . ':' . self::mailto($attendee);
        }
        $lines[] = 'STATUS:' . ($method === 'CANCEL' || $interview['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED');
        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');

        return implode("\r\n", array_map(Calendar::fold(...), $lines)) . "\r\n";
    }

    /** A TEXT value: no control character (RFC 5545 allows none), a line break as \n – nothing typed starts a property. */
    private static function text(string $value): string
    {
        return Calendar::escape((string) preg_replace('/[\p{Zl}\p{Zp}]|(?!\n)\p{Cc}/u', ' ', str_replace("\r\n", "\n", $value)));
    }

    /** An address as a mailto: URI (RFC 6068): what has a meaning in a URI is written as %xx. */
    private static function mailto(string $address): string
    {
        return 'mailto:' . preg_replace_callback("/[^A-Za-z0-9@._~+!$'*-]/", fn (array $m): string => rawurlencode($m[0]), $address);
    }

    /** The calendar file to download and attach by hand (PUBLISH), in the applicant's language. */
    public static function download(App $app, array $interview): string
    {
        return self::ics($interview, 'PUBLISH', self::summary($app->settings(), $interview), '', Clock::now());
    }

    /** @param array<string, mixed> $interview */
    private static function summary(Settings $s, array $interview): string
    {
        $position = trim((string) $interview['job_title']);
        $text = Language::runWith(ApplicationReplies::languageOf($s, $interview), fn (): string => t(self::SUMMARIES[$position !== '' ? 0 : 1]));

        return ReplyMail::fill($text, ['company' => self::company($s), 'position' => $position]);
    }

    private static function company(Settings $s): string
    {
        return $s->get('company_name') !== '' ? $s->get('company_name') : $s->get('site_name');
    }

    /* ---------- the e-mail ---------- */

    /**
     * The prepared e-mail in the applicant's language – for the screen, the MCP confirmation and the MCP tool alike. Throws
     * \DomainException when there is nothing to tell. $automatic (MCP): the name only when it is a plain one
     * (ApplicationReplies::safeName).
     *
     * @param array<string, mixed> $interview
     * @return array{kind: 'invitation'|'change'|'cancellation', to: string, subject: string, text: string, status_after: ?string} to = '' without a usable address; status_after = statusAfter()
     */
    public static function compose(App $app, array $interview, bool $automatic = false): array
    {
        $kind = self::kind($interview) ?? throw new \DomainException('There is nothing to tell the applicant – they know about it already, or never heard of the interview.');
        $s = $app->settings();
        [$place, $link] = [trim((string) $interview['place']), trim((string) $interview['video_url'])];
        [$subject, $text, $vars] = Language::runWith(ApplicationReplies::languageOf($s, $interview), fn (): array => [t(self::TEXTS[$kind][0]), t(self::TEXTS[$kind][1]), [
            'date' => format_date_long((string) $interview['starts_at']),
            // with a video call the applicant may be in another time zone
            'time' => substr((string) $interview['starts_at'], 11, 5) . '–' . substr((string) $interview['ends_at'], 11, 5) . ($link !== '' ? ' (' . date_default_timezone_get() . ')' : ''),
            'position' => trim((string) $interview['job_title']) !== '' ? trim((string) $interview['job_title']) : t('a position with us'),
        ]]);
        foreach (['place' => $place, 'video_link' => $link] as $key => $value) {
            if ($value === '') {
                $text = (string) preg_replace('/^.*\{\{' . $key . '\}\}.*\n/m', '', $text);
            }
        }
        // the name last: what an applicant wrote there is never read as a placeholder
        $vars += ['company' => self::company($s), 'place' => $place, 'video_link' => $link, 'name' => $automatic ? ApplicationReplies::safeName((string) $interview['name']) : (string) $interview['name']];
        $to = Mail::addresses((string) $interview['email']);

        return ['kind' => $kind, 'to' => count($to) === 1 ? $to[0] : '', 'subject' => ReplyMail::fill($subject, $vars), 'text' => ReplyMail::fill($text, $vars),
            'status_after' => self::statusAfter($kind, (string) $interview['application_status'])];
    }

    /**
     * Sends the e-mail as the signed-in user. $sequence and $toldCount are those the person saw: when either has changed, or
     * an e-mail still waits, nothing is sent. Throws \DomainException with an English message for the person when it refuses.
     *
     * @param 'admin'|'mcp' $via
     * @param string|null $setStatus a status chosen by the caller; null = statusAfter() decides
     * @return array{status: 'sent'|'queued', error: string, to: string, status_set: ?string}
     */
    public static function send(App $app, int $id, string $subject, string $text, int $sequence, int $toldCount, string $via = 'admin', ?string $setStatus = null): array
    {
        $s = $app->settings();
        $interview = self::current($app, $id, $sequence, $toldCount);
        $mail = self::compose($app, $interview, $via === 'mcp');
        if ($setStatus !== null && !in_array($setStatus, Applications::STATUSES, true)) {
            throw new \DomainException('Unknown status.');
        }
        if ($mail['to'] === '') {
            throw new \DomainException('This application has no e-mail address – call the applicant.');
        }
        $blocked = EnquiryReply::unavailable($s);
        if ($blocked !== null) {
            throw new \DomainException($blocked);
        }
        if (mb_strlen(trim($text)) < 2) {
            throw new \DomainException('Write the text of the e-mail first.');
        }
        // a calendar answer (Accept, Decline) goes to the site's address fixed by the first e-mail – never a person's own, who
        // may later lose Applications; every later file names the same address (the e-mail's Reply-To stays the sender)
        $interview['organizer'] = $interview['organizer'] !== '' ? $interview['organizer'] : self::organizer($app);
        $count = self::claim($app, $interview, 'queued');

        Mail::$lastId = null;
        try {
            $sent = ApplicationReplies::reply($app, $interview['application_id'], trim($subject) !== '' ? $subject : $mail['subject'], $text, $setStatus ?? $mail['status_after'], '', $via, [
                'attachments' => [['name' => 'interview.ics', 'type' => 'text/calendar', 'method' => $mail['kind'] === 'cancellation' ? 'CANCEL' : 'REQUEST',
                    'data' => self::ics($interview, $mail['kind'] === 'cancellation' ? 'CANCEL' : 'REQUEST', self::summary($s, $interview), $mail['to'], Clock::now())]],
                'expires' => Clock::fromDb($interview['starts_at'])?->getTimestamp() ?? 0,
                'log_subject' => t('Interview e-mail for application #%d: %s', $interview['application_id'], $s->get('site_name'))]);
        } catch (\Throwable $e) {
            // refused before anything went: as it was before the claim. Failed after the mail server had it: the log knows how it ended
            $logged = Mail::lastId(); // reply() sets it when the message reached the log
            $app->db()->update('interviews', $logged !== null ? ['told_mail_id' => $logged]
                : array_intersect_key($interview, ['told_state' => 1, 'told_sequence' => 1, 'told_mail_id' => 1, 'told_at' => 1, 'told_by' => 1]), ['id' => $id, 'told_count' => $count]);
            throw $e;
        }
        if ($sent['status'] === 'sent') {
            $app->db()->run("UPDATE {interviews} SET told_state = 'sent', known_sequence = told_sequence, told_mail_id = ? WHERE id = ? AND told_count = ?", [$sent['mail'] ?: null, $id, $count]);
        } elseif ($app->db()->run('UPDATE {interviews} SET told_mail_id = ?, told_state = ? WHERE id = ? AND told_count = ? AND told_state = \'queued\'',
            [$sent['mail'] ?: null, $sent['mail'] > 0 ? 'queued' : 'failed', $id, $count])->rowCount() === 0) {
            Mail::withdraw($app->db(), [$sent['mail']]); // moved, cancelled or deleted while the mail server was being asked
        }
        unset($sent['mail']);

        return $sent;
    }

    /**
     * "The applicant already knows": the same claim as send(), nothing is sent. Throws \DomainException as send().
     *
     * @return string|null the status the application moved to
     */
    public static function markKnown(App $app, int $id, int $sequence, int $toldCount): ?string
    {
        $interview = self::current($app, $id, $sequence, $toldCount);
        $kind = self::kind($interview) ?? throw new \DomainException(self::STALE);
        self::claim($app, $interview, 'known');
        $application = $interview['application_id'];
        ChangeLog::write($app, Applications::SECTION, 'interview', '#' . $application . ' interview marked as known');
        Applications::touch($app->db(), $application);
        $status = self::statusAfter($kind, (string) $interview['application_status']);

        return $status !== null && Applications::setStatus($app, $application, $status, '', $app->auth()->id()) ? $status : null;
    }

    /**
     * The interview as the person saw it, or \DomainException: gone, changed or told since, an e-mail waiting, already started.
     *
     * @return array<string, mixed>
     */
    private static function current(App $app, int $id, int $sequence, int $toldCount): array
    {
        self::settle($app);
        $interview = Interviews::find($app->db(), $id) ?? throw new \DomainException('The interview does not exist.');
        if ($interview['sequence'] !== $sequence || $interview['told_count'] !== $toldCount || $interview['told_state'] === 'queued') {
            throw new \DomainException(self::STALE);
        }
        if ((string) $interview['starts_at'] <= Clock::now()) {
            throw new \DomainException('This interview has already started or is over.');
        }

        return $interview;
    }

    /**
     * Claims the telling: of two requests with the same numbers only one changes the row, the other gets \DomainException.
     *
     * @param array<string, mixed> $interview
     * @param 'queued'|'known' $state
     * @return int the new told_count
     */
    private static function claim(App $app, array $interview, string $state): int
    {
        $done = $app->db()->run('UPDATE {interviews} SET told_count = told_count + 1, told_sequence = sequence, told_state = ?, told_mail_id = NULL, told_at = ?, told_by = ?, organizer = ?'
            . ($state === 'known' ? ', known_sequence = sequence' : '') . " WHERE id = ? AND sequence = ? AND told_count = ? AND (told_state IS NULL OR told_state <> 'queued')",
            [$state, Clock::now(), $app->auth()->id() ?: null, $interview['organizer'], $interview['id'], $interview['sequence'], $interview['told_count']])->rowCount();
        if ($done === 0) {
            throw new \DomainException(self::STALE);
        }

        return $interview['told_count'] + 1;
    }

    /**
     * Where a calendar answer goes (ORGANIZER): where the site wants its replies, else the site's e-mail, else its sender
     * address – a site address, never the sender's own (the applicant's answer names them and the time, and the person may
     * lose Applications later; review of 4.0.8). Sending needs mail_from or site_email, so it is never empty then.
     */
    public static function organizer(App $app): string
    {
        $s = $app->settings();
        foreach ([$s->get('mail_reply_to'), $s->get('site_email'), $s->get('mail_from')] as $address) {
            $valid = Mail::addresses($address);
            if ($valid !== []) {
                return $valid[0];
            }
        }

        return '';
    }

    /* ---------- what waited in the queue ---------- */

    /**
     * Finishes the e-mails that waited in the queue and tells the sender when one could not be delivered (the responsible
     * person when the sender can no longer open Applications). Returns how many it settled. With an interview within a day
     * an e-mail does not wait longer than an hour: the pauses of the queue would say it too late to call.
     *
     * Review of 4.0.8: an e-mail the queue was already delivering when it was taken back (a move, a cancellation, the hour
     * above) went after all – the log has it sent. The applicant then knows the version it told, so the change or the
     * cancellation is offered instead of "nothing to tell".
     */
    public static function settle(App $app): int
    {
        $db = $app->db();
        try {
            $late = $db->run("UPDATE {interviews} i JOIN {posta} p ON p.idp = i.told_mail_id SET i.told_state = 'sent', i.known_sequence = i.told_sequence
                WHERE (i.told_state IS NULL OR i.told_state = 'failed') AND p.odeslano IS NOT NULL AND i.told_sequence IS NOT NULL AND (i.known_sequence IS NULL OR i.known_sequence < i.told_sequence)")->rowCount();
            $rows = $db->all("SELECT i.id, i.application_id, i.starts_at, i.told_count, i.told_mail_id, i.told_at, i.told_by, a.assignee_id, p.idp, p.odeslano, p.dalsi_pokus, p.chyba
                FROM {interviews} i JOIN {applications} a ON a.id = i.application_id LEFT JOIN {posta} p ON p.idp = i.told_mail_id WHERE i.told_state = 'queued' ORDER BY i.id");
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return 0; // before migration 0148
        }

        return $late + array_sum(array_map(fn (array $row): int => $db->transaction(fn (): int => self::settleOne($app, $row)), $rows));
    }

    /** @param array<string, mixed> $row */
    private static function settleOne(App $app, array $row): int
    {
        $db = $app->db();
        $tell = true;
        if ($row['told_mail_id'] === null) {
            if ((string) $row['told_at'] > Clock::at('-10 minutes')) {
                return 0; // being sent right now; later than that the request died
            }
        } elseif ($row['idp'] === null) {
            $tell = false; // the log was cleaned or erased: how it ended is not known
        } elseif ($row['odeslano'] !== null) {
            return $db->run("UPDATE {interviews} SET told_state = 'sent', known_sequence = told_sequence WHERE id = ? AND told_state = 'queued' AND told_count = ?", [$row['id'], $row['told_count']])->rowCount();
        } elseif ($row['dalsi_pokus'] === null) {
            $tell = !in_array((string) $row['chyba'], [RestoreLedger::STOPPED, Mail::LEFT_OUT_OF_BACKUP], true); // restored from a backup: it may have gone after that
        } elseif ((string) $row['told_at'] > Clock::at('-1 hour') || (string) $row['starts_at'] > Clock::at('+24 hours') || Mail::withdraw($db, [(int) $row['told_mail_id']]) === 0) {
            return 0;
        }
        // only the run that changed the row tells
        $done = $db->run("UPDATE {interviews} SET told_state = 'failed' WHERE id = ? AND told_state = 'queued' AND told_count = ?", [$row['id'], $row['told_count']])->rowCount();
        if ($done > 0 && $tell && Extensions::isEnabled($app->settings(), 'applications')) {
            ReplyGivenUp::tell($app, Applications::target((int) $row['application_id']), [(int) $row['told_by'], (int) $row['assignee_id']], fn (int $user): bool => Assignment::allowed($db, 'application', $user));
        }

        return $done;
    }

    /**
     * Before an interview is moved, cancelled or deleted: settles, then takes a waiting e-mail out of the queue (told_state
     * NULL; known_sequence stays).
     *
     * @param list<int> $interviewIds
     */
    public static function withdraw(App $app, array $interviewIds): void
    {
        if ($interviewIds === []) {
            return;
        }
        self::settle($app);
        $db = $app->db();
        $waiting = "told_state = 'queued' AND id IN (" . implode(',', array_map(intval(...), $interviewIds)) . ')';
        foreach ($db->all('SELECT id, told_count, told_mail_id FROM {interviews} WHERE ' . $waiting) as $row) {
            Mail::withdraw($db, [(int) $row['told_mail_id']]); // one that is being sent right now has no number yet: send() takes it back itself
            $db->run("UPDATE {interviews} SET told_state = NULL WHERE id = ? AND told_state = 'queued' AND told_count = ?", [$row['id'], $row['told_count']]);
        }
    }
}
