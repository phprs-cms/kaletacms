<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Sending e-mails: either with the server's mail() function or through the site's own SMTP server ("Nastavení → Pošta",
 * Settings → Mail).
 *
 * SMTP is more reliable - messages go out from a verified mailbox (SPF, DKIM) and do not end up in spam. The client is
 * deliberately small and has no libraries: STARTTLS or SSL, AUTH LOGIN/PLAIN login, one connection is reused while
 * processing the mail queue.
 */
final class Mail
{
    /** Text of the last error (for the test e-mail and System status). */
    public static string $error = '';

    /**
     * 3.51: how the last delivery ended (lastResult()) – the newsletter queue keeps it per recipient for the brake and the
     * bounce register. stage: local (decided before any server: the demo, no sender, an invalid recipient, mail() mode),
     * connect, auth, rset (a reused connection), mail, rcpt, data, body; code and enhanced are the server's reply ("550",
     * "5.1.1"), 0 and '' when there was none.
     *
     * @var array{ok: bool, stage: string, code: int, enhanced: string}
     */
    private static array $result = ['ok' => false, 'stage' => '', 'code' => 0, 'enhanced' => ''];

    /** The SMTP step running now (lastResult's stage when it fails). */
    private static string $stage = 'local';

    /** 4.1.2: "addresses – the reply" of the recipients the server refused for good while the others got the message; '' = none. */
    private static string $refused = '';

    /** The ka_posta row of the last send() (3.22): a reply to an enquiry follows its delivery there; null = not logged. */
    public static ?int $lastId = null;

    /** The id of the last message logged in this request (null = none since it was reset). */
    public static function lastId(): ?int
    {
        return self::$lastId;
    }

    /** @var resource|null open SMTP connection */
    private static $connection = null;

    /**
     * 4.1.8: the error of an attempt in this request that waited for the mail server in vain (SLOW_SECONDS or longer); '' = none.
     * From then on messages are only queued and the queue is left to the next run of the background jobs – each of them would
     * wait out the same time limit again, and the visitor with it. A server that refuses at once costs no time and changes nothing.
     */
    private static string $silent = '';

    private const int SLOW_SECONDS = 5;

    /** 3.40: the most bytes all attachments of one message may have together (a quote's PDF is a few kilobytes). */
    public const int MAX_ATTACHMENTS = 5_000_000;

    /** How long until a failed send is retried (minutes); after the last attempt the message stays in the queue as failed. */
    private const array RETRY_DELAYS = [5, 30, 120, 720];

    /**
     * Sends the message right away. When that fails (SMTP outage), it stores it in the queue and retries later - so
     * a registration confirmation or a new password is not lost. Every message has a log entry ("Nastavení → Pošta").
     *
     * @param string $recipient one address, or several separated by commas (they all see each other in To)
     * @param array<string, string> $headers extra headers (e.g. List-Unsubscribe); 'Bcc' = hidden recipients separated by commas,
     *        they get the message without anyone seeing them (the header never goes out with it)
     * @param bool $queueOnFailure false = a one-off message that is not retried on error (test e-mail)
     * @param string $logSubject 3.32: what the mail log (ka_posta.predmet) and the mail.failed event keep instead of a
     *        subject that names a person (a form notification's "<form>: <site> – Olivia Hart" is logged as "<form>: <site>");
     *        a queued message keeps its full subject in its body until it is sent. '' = the subject itself.
     * @param list<array{name: string, type: string, data: string}> $attachments 3.40: files sent with the message (multipart/mixed);
     *        the names are made safe, together at most MAX_ATTACHMENTS bytes; a queued message keeps them until it is sent –
     *        3.49 A: except an attachment marked 'queue' => false (a file a person chose for a reply): it goes only with the
     *        message sent right now and is never written into ka_posta. 4.0.8: a text/calendar file with 'method' => REQUEST | CANCEL
     *        is an invitation (RFC 6047) – deliver() puts it into the message itself and adds it as a file
     * @param int $expires 3.41 (N114): when a link in the message stops working (a password or invitation link, Unix time; 0 = none):
     *        a queued copy is dropped after it instead of being sent, and a backup never carries its body
     * @param string $ref 4.1.8: what the message is about ('booking:12'; letters, digits, dash and colon) – kept with a queued copy, so that a
     *        later change takes it back (withdrawAbout) before a newer message goes out
     * @throws \InvalidArgumentException when the attachments are too large or not files
     */
    public static function send(Settings $siteSettings, string $recipient, string $subject, string $text, string $html = '', array $headers = [], bool $queueOnFailure = true, string $logSubject = '', array $attachments = [], int $expires = 0, bool $tryNow = true, string $ref = ''): bool
    {
        // 3.50 L2: $tryNow false (another copy of the same notification already failed in this request) queues the message
        // without trying – it goes after the response (afterResponse) or with the background jobs, never on the visitor's time
        // 4.1.8: nor after another message of this request waited for a server that does not answer ($silent)
        $tryNow = ($tryNow && self::$silent === '') || !$queueOnFailure;
        if ($html === '' && Language::isRtl(Language::code())) {
            $html = self::rightToLeft($text, Language::code()); // a plain message in Arabic reads from the right in every mail client
        }
        $attachments = self::attachments($attachments);
        $ok = $tryNow && self::deliver($siteSettings, $recipient, $subject, $text, $html, $headers, $attachments);
        $error = match (true) {
            $ok => '',
            $tryNow => self::$error,
            default => self::$silent,
        };
        self::$lastId = null;
        try {
            self::$lastId = $siteSettings->db()->insert('posta', [
                'komu' => mb_substr($recipient, 0, 190), 'predmet' => mb_substr($logSubject !== '' ? $logSubject : $subject, 0, 255), 'vytvoreno' => date('Y-m-d H:i:s'), 'pokusu' => $tryNow ? 1 : 0,
                'odeslano' => $ok ? date('Y-m-d H:i:s') : null, 'chyba' => mb_substr($ok ? self::$refused : $error, 0, 255),
                'telo' => $ok || !$queueOnFailure ? null : json_encode(['text' => $text, 'html' => $html, 'hlavicky' => $headers] + ($logSubject !== '' ? ['predmet' => $subject] : [])
                    + (mb_strlen($recipient) > 190 ? ['komu' => $recipient] : []) // 4.1.2: the column keeps the start of a long list for the log, the queue sends to all of it
                    + (($queued = array_values(array_filter($attachments, fn (array $a): bool => ($a['queue'] ?? true) !== false))) !== []
                        ? ['prilohy' => array_map(fn (array $a): array => ['name' => $a['name'], 'type' => $a['type'], 'data' => base64_encode($a['data'])] + (isset($a['method']) ? ['method' => $a['method']] : []), $queued)] : [])
                    + ($expires > 0 ? ['expires' => $expires] : []) + ($ref !== '' ? ['ref' => $ref] : []), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'dalsi_pokus' => $ok || !$queueOnFailure ? null : date('Y-m-d H:i:s', time() + ($tryNow ? self::RETRY_DELAYS[0] * 60 : 0)),
            ]);
            if (!$tryNow) {
                self::$pending[] = self::$lastId;
            }
        } catch (\Throwable $e) {
            // the mail log must not break sending (e.g. before the migration runs, the table does not exist yet). 3.50.1
            // (CODE-l2): a copy that was only to be queued ($tryNow false) was not sent at all – without the queue row it would
            // be lost, so it is tried once now; a failure of that too goes to the PHP error log. Only the insert can throw
            // here, so the row was never written (3.50.1 review: a written row is sent from the queue, a second copy would
            // arrive twice – the clean-up below has its own try for that reason)
            if (!$tryNow) {
                $ok = self::deliver($siteSettings, $recipient, $subject, $text, $html, $headers, $attachments);
                $error = $ok ? '' : self::$error;
                if (!$ok) {
                    error_log('Kaleta: an e-mail copy could not be queued (' . $e->getMessage() . ') nor sent (' . $error . ')');
                }
            }
        }
        try { // the clean-up of the log has its own guard (3.50.1 review): its failure never reaches the fallback above
            if (random_int(1, 50) === 1) {
                $siteSettings->db()->run('DELETE FROM {posta} WHERE vytvoreno < ?', [Clock::at('-30 days')]);
            }
        } catch (\Throwable) {
            // a lock wait or a lost connection – the next send tries again
        }
        self::$error = $error;

        return $ok;
    }

    /**
     * The attachments of a message made safe (3.40): a file name of letters, digits, dot, dash and underscore only (the
     * extension kept, never a path or a quote that could break the header), a plain media type (else
     * application/octet-stream), and at most MAX_ATTACHMENTS bytes together.
     *
     * @param array<mixed> $attachments
     * @return list<array{name: string, type: string, data: string, queue?: false, method?: 'REQUEST'|'CANCEL'}> queue (3.49 A): kept when false – never queued; method (4.0.8): only of a text/calendar file
     * @throws \InvalidArgumentException
     */
    public static function attachments(array $attachments): array
    {
        $safe = [];
        $bytes = 0;
        foreach ($attachments as $a) {
            if (!is_array($a) || !is_string($a['data'] ?? null) || $a['data'] === '') {
                throw new \InvalidArgumentException('An attachment needs its data.');
            }
            $bytes += strlen($a['data']);
            if ($bytes > self::MAX_ATTACHMENTS) {
                throw new \InvalidArgumentException('The attachments of an e-mail are too large.');
            }
            $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', basename(str_replace('\\', '/', (string) ($a['name'] ?? '')))), '.-');
            $type = strtolower((string) ($a['type'] ?? ''));
            $method = $type === 'text/calendar' && in_array($a['method'] ?? null, ['REQUEST', 'CANCEL'], true) ? ['method' => $a['method']] : [];
            $safe[] = ['name' => mb_substr($name !== '' ? $name : 'attachment', -100), 'type' => preg_match('#^[a-z]+/[a-z0-9.+-]+$#D', $type) === 1 ? $type : 'application/octet-stream', 'data' => $a['data']]
                + (($a['queue'] ?? true) === false ? ['queue' => false] : []) + $method;
        }

        return $safe;
    }

    /**
     * Has the SMTP server set now accepted a message (3.23, C17 – the hand-over checklist of Site audit)? A test e-mail or
     * any other message counts; a different server is not tested until it accepts one too.
     */
    public static function smtpTested(Settings $siteSettings): bool
    {
        $host = $siteSettings->get('smtp_host');
        [, $tested] = explode('|', $siteSettings->get('smtp_last_ok'), 2) + [1 => ''];

        return $host !== '' && strcasecmp($tested, $host) === 0;
    }

    /** The SMTP server accepted a message: remembered as "date|server", written at most once a day per server. */
    private static function rememberSmtp(Settings $siteSettings): void
    {
        $value = date('Y-m-d') . '|' . $siteSettings->get('smtp_host');
        try {
            if (substr($siteSettings->get('smtp_last_ok'), 0, 10) . substr($siteSettings->get('smtp_last_ok'), 19) !== $value) {
                $siteSettings->set('smtp_last_ok', date('Y-m-d H:i:s') . '|' . $siteSettings->get('smtp_host'));
            }
        } catch (\Throwable) {
            // remembering must never break sending (a site before its migration, a read-only database)
        }
    }

    /**
     * The HTML part of a plain message in a right-to-left language: the same text with dir="rtl", the lines kept and the
     * addresses as links. Mail clients guess the direction of plain text line by line – a line that starts with a Latin name
     * or a number would otherwise turn to the left.
     */
    public static function rightToLeft(string $text, string $language): string
    {
        // bidi embedding/override/isolate controls typed by a visitor would reorder what the reader sees (a reversed link): dropped here (3.11, N311-4)
        $text = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text) ?? $text;
        $body = preg_replace_callback('~https?://(?:(?!&quot;|&#039;)[^\s<>"])+~', fn (array $m): string => '<a href="' . $m[0] . '" dir="ltr">' . $m[0] . '</a>', e($text)) ?? e($text);

        return '<!DOCTYPE html><html lang="' . e(Language::tag($language)) . '" dir="rtl"><head><meta charset="utf-8"></head>'
            . '<body><div dir="rtl" style="font:15px/1.6 Tahoma, Arial, sans-serif; text-align: right; white-space: pre-wrap;">' . $body . '</div></body></html>';
    }

    /** @var list<int> the messages (ka_posta.idp) queued in this request by later() or send(): afterResponse() sends them */
    private static array $pending = [];

    /**
     * Puts the message into the queue (ka_posta) and sends it right after the response (afterResponse in admin.php; the
     * background jobs retry it like any queued message). The answer to the request then takes as long whether a message
     * was sent or not – the password reset does not reveal by its timing which accounts exist (3.3.3, N59).
     */
    public static function later(Settings $siteSettings, string $recipient, string $subject, string $text, int $expires = 0): void
    {
        try {
            self::$pending[] = $siteSettings->db()->insert('posta', [
                'komu' => mb_substr($recipient, 0, 190), 'predmet' => mb_substr($subject, 0, 255), 'vytvoreno' => date('Y-m-d H:i:s'), 'pokusu' => 0,
                'odeslano' => null, 'chyba' => '', 'dalsi_pokus' => date('Y-m-d H:i:s'),
                'telo' => json_encode(['text' => $text, 'html' => '', 'hlavicky' => []] + ($expires > 0 ? ['expires' => $expires] : []), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            ]);
        } catch (\Throwable) {
            self::send($siteSettings, $recipient, $subject, $text, expires: $expires); // without the queue table (before a migration) right away
        }
    }

    /**
     * Messages since $since the queue gave up on after the last attempt (4.0.1, the Mail delivery row of System status): how
     * many and the error of the newest. Not a one-off test e-mail (its failure is shown on the spot), nor a message dropped
     * for an expired link, withdrawn or left out of a backup – those never got to the last attempt.
     *
     * @return array{count: int, error: string}
     */
    public static function givenUp(Db $db, string $since): array
    {
        $where = 'FROM {posta} WHERE odeslano IS NULL AND dalsi_pokus IS NULL AND pokusu > ? AND vytvoreno > ?';
        $params = [count(self::RETRY_DELAYS), $since];
        $count = (int) $db->value('SELECT COUNT(*) ' . $where, $params);

        return ['count' => $count, 'error' => $count > 0 ? (string) $db->value('SELECT chyba ' . $where . ' ORDER BY idp DESC LIMIT 1', $params) : ''];
    }

    /**
     * 4.1.8: messages since $since that failed at least twice and wait for another attempt (the Mail delivery row of System
     * status) – the last attempt is over fourteen hours after the first, too late to learn that the mail server refuses everything. One
     * failed attempt is a short outage the queue deals with by itself.
     *
     * @return array{count: int, error: string}
     */
    public static function waiting(Db $db, string $since): array
    {
        $where = 'FROM {posta} WHERE odeslano IS NULL AND telo IS NOT NULL AND pokusu >= 2 AND vytvoreno > ?';
        $count = (int) $db->value('SELECT COUNT(*) ' . $where, [$since]);

        return ['count' => $count, 'error' => $count > 0 ? (string) $db->value('SELECT chyba ' . $where . ' ORDER BY idp DESC LIMIT 1', [$since]) : ''];
    }

    /** 4.1.2: how many messages since $since went out but not to every recipient – the server refused an address for good (its answer is in the mail log). */
    public static function partlyRefused(Db $db, string $since): int
    {
        return (int) $db->value("SELECT COUNT(*) FROM {posta} WHERE odeslano IS NOT NULL AND chyba <> '' AND vytvoreno > ?", [$since]);
    }

    /** 3.41 (N114): the error a queued message gets when the link in it expired before it could be sent. */
    public const string LINK_EXPIRED = 'The link in the message expired before the message could be sent.';

    /** 3.44 (N145): what the mail log says of a queued message whose quote was withdrawn, deleted or anonymised before it went out. */
    public const string WITHDRAWN = 'The message was withdrawn before it could be sent.';

    /**
     * 3.51 review (fourth round): what a backup writes as the error of a message whose body it left out (forBackup()) – after
     * a restore that row says nothing of how the message ended (the live queue may have delivered it after the backup), so
     * Testimonials::settle() does not take it for a message the queue gave up on.
     */
    public const string LEFT_OUT_OF_BACKUP = 'Left out of the backup with its link – how it ended is not known here.';

    /**
     * 3.44 (N145): drops the body of queued messages that have not gone out yet (a quote withdrawn, deleted or anonymised in
     * the meantime): nothing more is sent and no later backup carries the link. Returns how many.
     *
     * @param list<int> $mailIds rows of ka_posta
     */
    public static function withdraw(Db $db, array $mailIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $mailIds), fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return 0;
        }

        return $db->run('UPDATE {posta} SET telo = NULL, dalsi_pokus = NULL, chyba = ? WHERE odeslano IS NULL AND telo IS NOT NULL AND idp IN (' . implode(',', $ids) . ')', [self::WITHDRAWN])->rowCount();
    }

    /**
     * 4.1.8: withdraw() of every waiting message about one thing (send()'s $ref) – an appointment cancelled while its confirmation
     * waits for the mail server must not be confirmed after the cancellation. Returns how many.
     */
    public static function withdrawAbout(Db $db, string $ref): int
    {
        // the quotes are part of the JSON: a quote typed into a text is stored as \", so no text of a customer can match
        $rows = $db->all('SELECT idp FROM {posta} WHERE odeslano IS NULL AND telo IS NOT NULL AND dalsi_pokus IS NOT NULL AND telo LIKE ?', ['%"ref":"' . $ref . '"%']);

        return self::withdraw($db, array_map(fn (array $row): int => (int) $row['idp'], $rows));
    }

    /**
     * 3.41 (N114, pure): a row of ka_posta as a backup writes it – an unsent body that holds a live password or invitation
     * link (its "expires") is left out: the backup must not carry a working link, and after a restore the person asks again.
     * Its error says so (LEFT_OUT_OF_BACKUP, 3.51 review): the row restored later did not fail, its end is unknown.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function forBackup(array $row): array
    {
        $body = is_string($row['telo'] ?? null) ? json_decode($row['telo'], true) : null;
        if (is_array($body) && isset($body['expires'])) {
            $row['telo'] = null;
            $row['dalsi_pokus'] = null;
            if (array_key_exists('chyba', $row)) { // the backup keeps the columns as they are (Backup writes the values in order)
                $row['chyba'] = self::LEFT_OUT_OF_BACKUP; // 3.51 review (fourth round): a restored row is not a give-up (Testimonials::settle)
            }
        }

        return $row;
    }

    /**
     * After the page was sent (admin.php, index.php): delivers what this request queued; what fails waits for a retry. Only
     * its own messages (4.1.1): older ones due for another attempt belong to the background jobs – while ten of them waited
     * (the mail server was down), a new password link or notification was not even tried.
     */
    public static function afterResponse(App $app): void
    {
        if (self::$pending === [] || RestoreLedger::$busy) { // 3.46 review M2: nothing goes out while another request restores the database
            return;
        }
        $ids = self::$pending;
        self::$pending = [];
        AfterResponse::run(['mail' => fn () => self::processQueue($app->settings(), only: $ids)]); // what fails, the background jobs try again
    }

    /**
     * Another attempt at messages waiting in the queue, the oldest first; called from background tasks. Returns the number sent.
     *
     * @param list<int> $only just these messages (afterResponse); [] = every message that is due
     */
    public static function processQueue(Settings $siteSettings, int $maxCount = 10, array $only = []): int
    {
        $db = $siteSettings->db();
        $sent = 0;
        $which = $only === [] ? '' : ' AND idp IN (' . implode(',', array_map('intval', $only)) . ')';
        foreach ($db->all('SELECT * FROM {posta} WHERE odeslano IS NULL AND telo IS NOT NULL AND dalsi_pokus <= ?' . $which . ' ORDER BY idp LIMIT ' . max(1, $maxCount), [Clock::now()]) as $z) {
            if (self::$silent !== '') {
                break; // 4.1.8: the server does not answer – the others keep their attempts for the next run
            }
            $body = json_decode((string) $z['telo'], true) ?: [];
            if ((int) ($body['expires'] ?? 0) > 0 && (int) $body['expires'] <= time()) {
                // 3.41 (N114): the password or invitation link in it no longer works – the body goes, nothing is sent
                $db->run('UPDATE {posta} SET telo = NULL, dalsi_pokus = NULL, chyba = ? WHERE idp = ? AND odeslano IS NULL', [self::LINK_EXPIRED, $z['idp']]);
                continue;
            }
            $attempt = (int) $z['pokusu'] + 1;
            // claim the message first: a concurrent request (the background jobs, Mail::afterResponse) then does not send it a second time
            if ($db->run('UPDATE {posta} SET pokusu = ?, dalsi_pokus = ? WHERE idp = ? AND pokusu = ? AND odeslano IS NULL',
                [$attempt, date('Y-m-d H:i:s', time() + (self::RETRY_DELAYS[$attempt - 1] ?? 0) * 60), $z['idp'], $z['pokusu']])->rowCount() === 0) {
                continue;
            }
            // 3.44 review L5: right before sending, the message must still be there and its link alive – a quote withdrawn
            // (Mail::withdraw) or a link that expired while the queue worked through the batch is not sent
            if ($db->value('SELECT 1 FROM {posta} WHERE idp = ? AND odeslano IS NULL AND telo IS NOT NULL', [$z['idp']]) === null) {
                continue;
            }
            if ((int) ($body['expires'] ?? 0) > 0 && (int) $body['expires'] <= time()) {
                $db->run('UPDATE {posta} SET telo = NULL, dalsi_pokus = NULL, chyba = ? WHERE idp = ? AND odeslano IS NULL', [self::LINK_EXPIRED, $z['idp']]);
                continue;
            }
            // 3.32: a subject naming a person waits in the body (predmet holds the logged one) and goes with it once sent
            $files = [];
            foreach (is_array($body['prilohy'] ?? null) ? $body['prilohy'] : [] as $a) { // 3.40: the attachments wait in the body with the text
                $data = is_array($a) ? base64_decode((string) ($a['data'] ?? ''), true) : false;
                if (is_string($data) && $data !== '') {
                    $files[] = ['name' => (string) ($a['name'] ?? ''), 'type' => (string) ($a['type'] ?? ''), 'data' => $data, 'method' => $a['method'] ?? null];
                }
            }
            if (self::deliver($siteSettings, is_string($body['komu'] ?? null) ? $body['komu'] : $z['komu'], is_string($body['predmet'] ?? null) ? $body['predmet'] : $z['predmet'], (string) ($body['text'] ?? ''), (string) ($body['html'] ?? ''), (array) ($body['hlavicky'] ?? []), self::attachments($files))) {
                $db->update('posta', ['odeslano' => date('Y-m-d H:i:s'), 'telo' => null, 'dalsi_pokus' => null, 'chyba' => mb_substr(self::$refused, 0, 255)], ['idp' => $z['idp']]);
                $sent++;
            } else {
                $end = !isset(self::RETRY_DELAYS[$attempt - 1]);
                if (!$end) {
                    $db->update('posta', ['chyba' => mb_substr(self::$error, 0, 255)], ['idp' => $z['idp']]);
                    continue;
                }
                // 4.0.4: given up on together with its event, from which ReplyGivenUp learns of it – a process that dies in
                // between leaves the message in the queue for one more attempt
                $db->transaction(function (Db $db) use ($z): void {
                    $db->update('posta', ['chyba' => mb_substr(self::$error, 0, 255), 'telo' => null, 'dalsi_pokus' => null], ['idp' => $z['idp']]);
                    // the subject and the error, not the recipient (2.8, Core\Events) – the logged subject, never a person's name (3.32)
                    Events::record($db, 'mail.failed', 'error', mb_substr(t('E-mail “%s” could not be sent: %s', (string) ($z['predmet'] ?? ''), self::$error), 0, 255), ['mail' => (int) $z['idp']]);
                });
            }
        }

        return $sent;
    }

    /**
     * Sends one message right away, without the mail log and the retry queue – newsletters keep their own queue and
     * their recipients must not end up in the log (Core\Mailing).
     *
     * @param array<string, string> $headers
     */
    public static function deliverNow(Settings $siteSettings, string $recipient, string $subject, string $text, string $html, array $headers = []): bool
    {
        return self::deliver($siteSettings, $recipient, $subject, $text, $html, $headers);
    }

    /**
     * How the last delivery of this process ended (3.51): ok, the stage it reached or failed at, the server's reply code and
     * enhanced status code ("5.1.1"). Reset at the start of every delivery, so it never describes an older message.
     *
     * @return array{ok: bool, stage: string, code: int, enhanced: string}
     */
    public static function lastResult(): array
    {
        return self::$result;
    }

    /**
     * @param array<string, string> $headers
     * @param list<array{name: string, type: string, data: string, method?: string}> $attachments already made safe (attachments())
     */
    private static function deliver(Settings $siteSettings, string $recipient, string $subject, string $text, string $html = '', array $headers = [], array $attachments = []): bool
    {
        self::$error = self::$refused = '';
        self::$result = ['ok' => false, 'stage' => 'local', 'code' => 0, 'enhanced' => ''];
        self::$stage = 'local';
        if (Demo::active()) {
            self::$error = 'Sending e-mail is switched off in the public demo.';

            return false; // nobody uses the demo to send e-mail to strangers
        }
        $from = $siteSettings->get('mail_from') !== '' ? $siteSettings->get('mail_from') : $siteSettings->get('site_email');
        $to = self::addresses($recipient);
        $bcc = isset($headers['Bcc']) ? self::addresses($headers['Bcc']) : [];
        if ($from === '' || $to === [] || (isset($headers['Bcc']) && $bcc === [])) {
            self::$error = $from === '' ? 'Neither the site e-mail (Settings → General) nor a sender address is filled in.' : 'The recipient address is not valid.';

            return false;
        }
        unset($headers['Bcc']);
        $displayName = '=?UTF-8?B?' . base64_encode($siteSettings->get('site_name')) . '?=';
        $h = ['From' => "{$displayName} <{$from}>", 'MIME-Version' => '1.0'] + $headers;
        // the site's reply address unless the message names its own (the visitor of an enquiry notification, the user who
        // replies to an enquiry – 3.22: until then the site's address replaced theirs)
        if ($siteSettings->get('mail_reply_to') !== '' && !isset($h['Reply-To'])) {
            $h['Reply-To'] = $siteSettings->get('mail_reply_to');
        }
        // 4.0.8: an invitation is the last alternative of the text, where calendar programs look for it; the same file attached
        // below is application/ics, so that nobody's program works through the invitation twice
        $calendar = array_values(array_filter($attachments, fn (array $a): bool => isset($a['method'])))[0] ?? null;
        if ($html === '' && $calendar === null) {
            $h['Content-Type'] = 'text/plain; charset=utf-8';
            $h['Content-Transfer-Encoding'] = 'base64';
            $body = chunk_split(base64_encode($text));
        } else {
            $boundary = 'kaleta-' . bin2hex(random_bytes(8));
            $h['Content-Type'] = 'multipart/alternative; boundary="' . $boundary . '"';
            $body = "--{$boundary}\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
                . ($html !== '' ? "--{$boundary}\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) : '')
                . ($calendar !== null ? "--{$boundary}\r\nContent-Type: text/calendar; charset=utf-8; method={$calendar['method']}\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($calendar['data'])) : '')
                . "--{$boundary}--\r\n";
        }
        if ($attachments !== []) {
            // 3.40: multipart/mixed – the message as its first part (with its own content headers), then each file
            $mixed = 'kaleta-' . bin2hex(random_bytes(8));
            $first = 'Content-Type: ' . $h['Content-Type'] . "\r\n" . (isset($h['Content-Transfer-Encoding']) ? 'Content-Transfer-Encoding: ' . $h['Content-Transfer-Encoding'] . "\r\n" : '');
            unset($h['Content-Transfer-Encoding']);
            $h['Content-Type'] = 'multipart/mixed; boundary="' . $mixed . '"';
            $body = "--{$mixed}\r\n{$first}\r\n{$body}";
            foreach ($attachments as $a) {
                $type = isset($a['method']) ? 'application/ics' : $a['type'];
                $body .= "--{$mixed}\r\nContent-Type: {$type}; name=\"{$a['name']}\"\r\nContent-Disposition: attachment; filename=\"{$a['name']}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($a['data']));
            }
            $body .= "--{$mixed}--\r\n";
        }
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $rows = [];
        foreach ($h as $name => $value) {
            $rows[] = $name . ': ' . str_replace(["\r", "\n"], '', $value); // headers must not be splittable by an injected line break
        }

        if ($siteSettings->get('mail_mode') === 'smtp' && $siteSettings->get('smtp_host') !== '') {
            $started = hrtime(true);
            try {
                // hidden recipients are only in the envelope (RCPT TO), never in the message
                self::smtp($siteSettings, $from, [...$to, ...$bcc], array_merge(['Date: ' . date('r'), 'To: ' . implode(', ', $to), 'Subject: ' . $encodedSubject,
                    'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (substr((string) strrchr($from, '@'), 1) ?: 'localhost') . '>'], $rows), $body);
                self::rememberSmtp($siteSettings);
                self::$result['ok'] = true;
                self::$result['stage'] = 'body';

                return true;
            } catch (\RuntimeException $e) {
                self::$error = $e->getMessage();
                self::$result['stage'] = self::$stage;
                self::close();
                if (hrtime(true) - $started >= self::SLOW_SECONDS * 1_000_000_000) {
                    self::$silent = self::$error;
                }

                return false;
            }
        }
        if (!function_exists('mail')) {
            self::$error = 'The mail() function is disabled on the server – set up sending via SMTP.';

            return false;
        }
        if ($bcc !== []) {
            $rows[] = 'Bcc: ' . implode(', ', $bcc); // the server's sendmail delivers to it and removes the header
        }
        $ok = @mail(implode(', ', $to), $encodedSubject, $body, implode("\r\n", $rows));
        self::$result['ok'] = $ok; // stage local: mail() tells nothing about the server
        if (!$ok) {
            self::$error = 'The server refused to send the message (the mail() function failed).';
        }

        return $ok;
    }

    /**
     * The addresses of a recipient list separated by commas; empty when any of them is not valid (nothing goes out to half
     * a list, and a line break or a quote can never smuggle in another header).
     *
     * @return list<string>
     */
    public static function addresses(string $list): array
    {
        $valid = [];
        foreach (explode(',', $list) as $address) {
            $address = trim($address);
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\x00-\x20\x7F"<>,]/', $address)) {
                return [];
            }
            $valid[strtolower($address)] ??= $address;
        }

        return array_values($valid);
    }

    /**
     * 4.1.2: an address refused for good (5xx) does not stop the message to the others – it is left out and noted ($refused);
     * a retry would only send them the same message again. A temporary refusal (4xx) or a lost connection ends the attempt
     * before anybody got anything, so the whole message is tried again, and all addresses refused is a failure.
     *
     * @param list<string> $recipients
     * @param list<string> $headers
     */
    private static function smtp(Settings $siteSettings, string $from, array $recipients, array $headers, string $body): void
    {
        if (!is_resource(self::$connection)) {
            self::connect($siteSettings);
        } else {
            self::$stage = 'rset';
            self::statement('RSET', [250]);
        }
        self::$stage = 'mail';
        self::statement('MAIL FROM:<' . $from . '>', [250]);
        self::$stage = 'rcpt';
        $refused = [];
        $reply = null;
        foreach ($recipients as $recipient) {
            try {
                self::statement('RCPT TO:<' . $recipient . '>', [250, 251]);
            } catch (\RuntimeException $e) {
                if (self::$result['code'] < 500) {
                    throw $e;
                }
                $refused[] = $recipient;
                $reply ??= $e;
            }
        }
        if ($reply !== null && count($refused) === count($recipients)) {
            throw $reply;
        }
        self::$stage = 'data';
        self::statement('DATA', [354]);
        self::$stage = 'body';
        // a line starting with a dot gets the dot doubled, a lone dot ends the message
        $message = preg_replace('/^\./m', '..', implode("\r\n", $headers) . "\r\n\r\n" . $body) ?? '';
        self::statement(rtrim($message, "\r\n") . "\r\n.", [250]);
        self::$refused = $reply === null ? '' : implode(', ', $refused) . ' – ' . $reply->getMessage();
    }

    private static function connect(Settings $siteSettings): void
    {
        self::$stage = 'connect';
        $host = $siteSettings->get('smtp_host');
        $encryption = $siteSettings->get('smtp_encryption');
        $port = $siteSettings->int('smtp_port') ?: ($encryption === 'ssl' ? 465 : 587);
        if (!preg_match('/^[a-z0-9.-]+$/iD', $host)) {
            throw new \RuntimeException('The SMTP server address is not valid.');
        }
        $connection = @stream_socket_client(($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $number, $error, 10);
        if ($connection === false) {
            throw new \RuntimeException(t('Could not connect to the SMTP server %s. Check the address, port and encryption; some hosts block outgoing SMTP.', "{$host}:{$port}" . ($error !== '' ? " ({$error})" : '')));
        }
        stream_set_timeout($connection, 15);
        self::$connection = $connection;
        self::response([220]);
        $me = 'EHLO ' . (preg_replace('/[^a-z0-9.-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? '')) ?: 'localhost');
        $options = self::statement($me, [250]);
        if ($encryption === 'tls') {
            self::statement('STARTTLS', [220]);
            if (@stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) !== true) {
                throw new \RuntimeException('The encrypted connection (STARTTLS) could not be established – the server probably has an invalid certificate.');
            }
            $options = self::statement($me, [250]);
        }
        if ($siteSettings->get('smtp_user') !== '') {
            self::$stage = 'auth';
            try {
                if (preg_match('/AUTH[ =][^\r\n]*PLAIN/i', $options)) {
                    self::statement('AUTH PLAIN ' . base64_encode("\0" . $siteSettings->get('smtp_user') . "\0" . $siteSettings->get('smtp_password')), [235], true);
                } else {
                    self::statement('AUTH LOGIN', [334]);
                    self::statement(base64_encode($siteSettings->get('smtp_user')), [334], true);
                    self::statement(base64_encode($siteSettings->get('smtp_password')), [235], true);
                }
            } catch (\RuntimeException $e) {
                throw new \RuntimeException(t('The SMTP server refused the sign-in – check the user name and password (Gmail and Seznam need an app password).') . ' ' . $e->getMessage());
            }
        }
        register_shutdown_function(self::close(...));
    }

    /** @param list<int> $expected */
    private static function statement(string $statement, array $expected, bool $secret = false): string
    {
        [self::$result['code'], self::$result['enhanced']] = [0, '']; // a dropped connection leaves no reply of an earlier step
        if (@fwrite(self::$connection, $statement . "\r\n") === false) {
            throw new \RuntimeException('The connection to the SMTP server was interrupted.');
        }

        return self::response($expected, $secret ? t('(credentials)') : strtok($statement, "\r\n "));
    }

    /** @param list<int> $expected */
    private static function response(array $expected, string $commandName = ''): string
    {
        $commandName = $commandName !== '' ? $commandName : t('the connection');
        $response = '';
        do {
            $row = fgets(self::$connection, 1024);
            if ($row === false) {
                throw new \RuntimeException('The SMTP server did not respond in time.');
            }
            $response .= $row;
        } while (isset($row[3]) && $row[3] === '-');
        self::$result['code'] = (int) substr($response, 0, 3);
        self::$result['enhanced'] = preg_match('/^\d{3}[ -](\d\.\d{1,3}\.\d{1,3})/', $response, $m) === 1 ? $m[1] : '';
        if (!in_array((int) substr($response, 0, 3), $expected, true)) {
            throw new \RuntimeException(t('SMTP server reply to %s: %s', $commandName, mb_substr(trim($response), 0, 200)));
        }

        return $response;
    }

    public static function close(): void
    {
        if (is_resource(self::$connection)) {
            @fwrite(self::$connection, "QUIT\r\n");
            @fclose(self::$connection);
        }
        self::$connection = null;
    }
}
