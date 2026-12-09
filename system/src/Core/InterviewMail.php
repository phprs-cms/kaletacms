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

    /* ---------- the e-mail and the calendar file (lane B) ---------- */

    /**
     * The calendar file. UID, SEQUENCE, times and ORGANIZER come from the interview; PUBLISH (the downloaded file) has no
     * ORGANIZER and no ATTENDEE. Pure.
     *
     * @param array<string, mixed> $interview
     * @param 'REQUEST'|'CANCEL'|'PUBLISH' $method
     * @param string $summary the title in the applicant's language
     * @param string $attendee the address the e-mail goes to ('' with PUBLISH)
     * @param string $now DTSTAMP, 'Y-m-d H:i:s' of the site's clock
     */
    public static function ics(array $interview, string $method, string $summary, string $attendee, string $now): string
    {
        throw new \LogicException('InterviewMail::ics() is not written yet.');
    }

    /** The calendar file to download and attach by hand (PUBLISH), in the applicant's language. */
    public static function download(App $app, array $interview): string
    {
        throw new \LogicException('InterviewMail::download() is not written yet.');
    }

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
        throw new \LogicException('InterviewMail::compose() is not written yet.');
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
        throw new \LogicException('InterviewMail::send() is not written yet.');
    }

    /**
     * "The applicant already knows": the same claim as send(), nothing is sent. Throws \DomainException as send().
     *
     * @return string|null the status the application moved to
     */
    public static function markKnown(App $app, int $id, int $sequence, int $toldCount): ?string
    {
        throw new \LogicException('InterviewMail::markKnown() is not written yet.');
    }

    /** Finishes the e-mails that waited in the queue and tells the sender when one could not be delivered. Returns how many it settled. */
    public static function settle(App $app): int
    {
        throw new \LogicException('InterviewMail::settle() is not written yet.');
    }

    /**
     * Before an interview is moved, cancelled or deleted: settles, then takes a waiting e-mail out of the queue (told_state
     * NULL; known_sequence stays).
     *
     * @param list<int> $interviewIds
     */
    public static function withdraw(App $app, array $interviewIds): void
    {
        throw new \LogicException('InterviewMail::withdraw() is not written yet.');
    }
}
