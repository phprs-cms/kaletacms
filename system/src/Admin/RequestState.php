<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Clock;
use Kaleta\Core\Db;
use Kaleta\Core\PendingReview;
use Kaleta\Core\Requests;

/**
 * The state of a request in words (4.4.0), in the request and in the list: who is on the move. The website cannot know whether
 * Claude works right now, so it only says what it saw – that Claude started, or wrote. The states themselves (Requests::STATES,
 * the filter of the list) and the status over MCP stay as they are.
 */
final class RequestState
{
    /** The state without the moment Claude started (4.5.0, the left menu – the moment costs a search of the undo journal). */
    public static function short(string $state, bool $claudeWrote = false): string
    {
        return match (true) {
            $claudeWrote => t('Claude wrote to you'),
            in_array($state, ['new', 'in_progress'], true) => t('Waiting for Claude'),
            default => t(Requests::STATES[$state] ?? $state),
        };
    }

    /** A request of Requests::waiting() – one that is open or done waits for a person only because Claude wrote last. */
    public static function waiting(string $state): string
    {
        return self::short($state, in_array($state, ['new', 'in_progress', 'done'], true));
    }

    /** 4.6.1: what a person does with a request of Requests::waiting() – the second line on the dashboard. */
    public static function todo(string $state): string
    {
        return match ($state) {
            'review' => t('Check what Claude did'),
            'declined' => t('Read why, then send it again or close it'),
            'undone' => t('Send it again or close it'),
            default => t('Read the message and reply'),
        };
    }

    /**
     * @param list<array<string, mixed>> $requests from Requests::all() or get()
     * @return array<int, array{words: string, reason: string}> request id => its words, and why it was declined
     */
    public static function of(Db $db, array $requests): array
    {
        $out = $talk = [];
        $since = Clock::at('-' . PendingReview::REQUEST_DAYS . ' days');
        foreach ($requests as $r) {
            $out[(int) $r['id']] = ['words' => self::short((string) $r['state']), 'reason' => ''];
            // 4.5.0: a done one too while it may wait again (Requests::waiting) – Claude can write after it was confirmed
            if (in_array($r['state'], ['new', 'in_progress', 'declined'], true) || ($r['state'] === 'done' && (string) ($r['done_at'] ?? '') >= $since)) {
                $talk[(int) $r['id']] = ['state' => (string) $r['state'], 'done_at' => (string) ($r['done_at'] ?? ''), 'last' => '', 'claude' => [], 'reopened' => '', 'reason' => '', 'by' => ''];
            }
        }
        if ($talk === []) {
            return $out;
        }
        foreach ($db->all('SELECT request_id, sender, text, created_at FROM {request_messages} WHERE request_id IN (' . implode(', ', array_keys($talk)) . ') ORDER BY id') as $m) {
            $id = (int) $m['request_id'];
            if (in_array($m['sender'], [...Requests::MARKS, 'undo', 'again'], true)) { // what follows an end or a return is a new turn
                $talk[$id] = ['last' => '', 'claude' => [], 'reopened' => (string) $m['created_at'], 'by' => (string) $m['sender']] + $talk[$id];
                continue;
            }
            if ($m['sender'] === 'session') { // the note about an undone session is nobody's word
                continue;
            }
            $talk[$id]['last'] = (string) $m['sender'];
            if ($m['sender'] === 'claude') {
                $talk[$id]['claude'][] = (string) $m['created_at'];
                $talk[$id]['reason'] = (string) $m['text'] ?: $talk[$id]['reason'];
            }
        }
        $silent = [];
        foreach ($talk as $id => $one) {
            if ($one['state'] === 'declined') {
                $out[$id]['reason'] = $one['by'] === 'finished' ? $one['reason'] : ''; // a person who declined it gave none
            } elseif ($one['last'] === 'claude' && ($one['state'] !== 'done' || end($one['claude']) > $one['done_at'])) { // as Requests::waiting()
                $out[$id]['words'] = self::short($one['state'], true);
            } elseif (in_array($one['state'], ['new', 'done'], true)) {
                continue; // nobody took it up yet, or it is over
            } elseif ($one['claude'] !== []) {
                $out[$id]['words'] = t('Claude started on %s', format_date($one['claude'][0], true));
            } else {
                $silent[$id] = $one['reopened'];
            }
        }
        // no word from Claude: the undo journal knows whether Claude took the request up; otherwise a person did, and it waits
        $keys = array_map(fn (int $id): string => (string) json_encode(['id' => $id]), array_keys($silent));
        $started = []; // one query for all of them: the journal has no index by record
        foreach ($keys === [] ? [] : $db->all("SELECT row_key, created_at FROM {agent_journal} WHERE tbl = 'requests' AND row_key IN (" . implode(', ', array_fill(0, count($keys), '?')) . ") AND untracked IS NULL
            AND JSON_UNQUOTE(JSON_EXTRACT(after_row, '$.status')) = 'in_progress' AND JSON_UNQUOTE(JSON_EXTRACT(before_row, '$.status')) = 'new' ORDER BY id", $keys) as $row) {
            $id = (int) (((array) json_decode((string) $row['row_key'], true))['id'] ?? 0);
            if ((string) $row['created_at'] > $silent[$id]) {
                $started[$id] = (string) $row['created_at'];
            }
        }
        foreach ($started as $id => $when) {
            $out[$id]['words'] = t('Claude started on %s', format_date($when, true));
        }

        return $out;
    }
}
