<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Db;
use Kaleta\Core\Requests;

/**
 * The state of a request in words (4.4.0), in the request and in the list: who is on the move. The website cannot know whether
 * Claude works right now, so it only says what it saw – that Claude started, or wrote. The states themselves (Requests::STATES,
 * the filter of the list) and the status over MCP stay as they are.
 */
final class RequestState
{
    /**
     * @param list<array<string, mixed>> $requests from Requests::all() or get()
     * @return array<int, array{words: string, reason: string}> request id => its words, and why it was declined
     */
    public static function of(Db $db, array $requests): array
    {
        $out = $talk = [];
        foreach ($requests as $r) {
            $out[(int) $r['id']] = ['words' => $r['state'] === 'new' ? t('Waiting for Claude') : t(Requests::STATES[$r['state']] ?? (string) $r['state']), 'reason' => ''];
            if (in_array($r['state'], ['in_progress', 'declined'], true)) {
                $talk[(int) $r['id']] = ['state' => (string) $r['state'], 'last' => '', 'claude' => [], 'reopened' => '', 'reason' => '', 'by' => ''];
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
            } elseif ($one['last'] === 'claude') {
                $out[$id]['words'] = t('Claude wrote to you');
            } elseif ($one['claude'] !== []) {
                $out[$id]['words'] = t('Claude started on %s', format_date($one['claude'][0], true));
            } else {
                $silent[$id] = $one['reopened'];
            }
        }
        // no word from Claude: the undo journal knows whether Claude took the request up; otherwise a person did, and it waits
        foreach ($silent as $id => $since) {
            $started = $db->value("SELECT MAX(created_at) FROM {agent_journal} WHERE tbl = 'requests' AND row_key = ? AND created_at > ? AND untracked IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(after_row, '$.status')) = 'in_progress'
                AND JSON_UNQUOTE(JSON_EXTRACT(before_row, '$.status')) = 'new'", [(string) json_encode(['id' => $id]), $since ?: '2000-01-01']);
            $out[$id]['words'] = $started === null ? t('Waiting for Claude') : t('Claude started on %s', format_date((string) $started, true));
        }

        return $out;
    }
}
