<?php

declare(strict_types=1);

namespace Kaleta\Core;

use Kaleta\Builder\Collections;
use Kaleta\Builder\Presets;

/**
 * Testimonial requests with consent (2.12): after a won enquiry the site sends the customer a personal link; what they
 * write – their words, their name and role, a photo if they want – arrives as a hidden draft item of the References
 * collection, together with the consent they ticked and when. Nothing is published without the administrator.
 *
 *  - The link is /_testimonial/<token>: 32 random hex characters, valid for 30 days and once; only a hash is stored.
 *  - Consent is explicit and separate for the words with the name and for the photo; the texts the customer saw are kept
 *    with the request, so the site can show what was agreed.
 *  - The References collection (preset references) is created when the site has none.
 *  - 3.51 (decision 5): the e-mail goes only to a customer – the enquiry's customer record has a won deal or a quote the
 *    customer accepted themself – once per enquiry, with the sender's identity (Core\SenderIdentity) and a refuse link
 *    (/_testimonial/<token>?refuse=<code>, Front\TestimonialRefusal), never to an address on the send register. Otherwise
 *    the link is only returned to pass on, with the reason (maySend()). The refuse code is random and only the e-mail
 *    carries it (the row keeps its hash, refuse_hash): the form link staff and Claude get back cannot refuse for the
 *    customer, and a new signing key (Core\SigningKey) leaves the refuse line of a sent e-mail working.
 */
final class Testimonials
{
    public const string PRESET = 'references';

    /** Kinds of enquiry (Core\Triage::CATEGORIES) whose sender is no customer to ask: the detail offers no request (3.23.1). */
    public const array NOT_FOR_KINDS = ['spam', 'job', 'supplier'];

    public const int DAYS = 30;

    public const int MAX_PHOTO = 8 * 1024 * 1024;

    /** 3.51: why a request may not be e-mailed (maySend()) – the codes MCP returns as reason, each with its sentence for the screen. */
    public const array REASONS = [
        'sender_missing' => 'The request was not e-mailed: fill in the company name and postal address first. You can pass the link on yourself.',
        'not_a_customer' => 'The request was not e-mailed: only a customer with a won deal or a quote they accepted gets it by e-mail. You can pass the link on yourself.',
        'already_sent' => 'The request was not e-mailed: this enquiry already got one by e-mail. You can pass the link on yourself.',
        'refused' => 'The request was not e-mailed: this address asked us not to write to it. You can pass the link on yourself.',
        'bounced' => 'The request was not e-mailed: e-mails to this address could not be delivered. You can pass the link on yourself.',
    ];

    /**
     * Creates a request for an enquiry with an e-mail address; sends the e-mail when asked and allowed (3.51, maySend()).
     * Returns the link (absolute), whether the e-mail went out (sent – also when the mail server did not answer and the
     * message waits in the mail queue, then queued: true), and why not when it was asked for and refused. The link is the
     * form only – the refuse line of the e-mail and its code are never returned (refuse_hash keeps only a hash).
     *
     * @return array{link: string, sent: bool, queued?: true, reason?: string}
     * @throws \DomainException when the enquiry has no e-mail address
     */
    public static function request(App $app, int $idp, bool $send): array
    {
        $db = $app->db();
        $s = $app->settings();
        $enquiry = $db->one('SELECT idp, email, stranka, contact_id FROM {poptavky} WHERE idp = ? AND ' . EnquiryVisibility::visible($db, $s, $app->auth()->hasModule(Applications::SECTION)), [$idp]); // 3.34 second review N6
        if ($enquiry === null || filter_var((string) $enquiry['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new \DomainException('The enquiry has no e-mail address to send the request to.');
        }
        if ($send) {
            self::settle($db); // a request whose queued e-mail the queue gave up on no longer counts as e-mailed
        }
        $token = bin2hex(random_bytes(16));
        // 3.51 review (fourth round): a random code of its own, not a signature with the site's key – a new signing key
        // must not kill the refuse line of an e-mail already delivered; only its hash is stored (refuse_hash)
        $refuseCode = bin2hex(random_bytes(16));
        $expires = time() + self::DAYS * 86400;
        // 4.1.2 (N176): the request claims its enquiry before it e-mails – maySend() and the row with sent_at happen under one
        // lock, so a double click, or the administration and Claude at the same moment, e-mail the customer once
        $lock = $db->lockName('testimonial', (string) $idp);
        $locked = $send && (int) $db->value('SELECT GET_LOCK(?, 5)', [$lock]) === 1;
        try {
            // no lock in 5 s: another request of this enquiry is claiming it now
            $reason = !$send ? null : ($locked ? self::maySend($db, $s, $enquiry) : 'already_sent');
            $id = $db->insert('testimonial_requests', ['idp' => $idp, 'token_hash' => hash('sha256', $token), 'email' => (string) $enquiry['email'],
                'created_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d H:i:s', $expires)]
                + ($send && $reason === null ? ['sent_at' => Clock::now(), 'refuse_hash' => hash('sha256', $refuseCode)] : []));
        } finally {
            if ($locked) {
                $db->value('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
        $link = Mailing::absolute($app, '_testimonial/' . $token);
        $sent = $queued = false;
        if ($send && $reason === null) {
            try {
                $site = $s->get('site_name');
                // in the language of the version the customer wrote from, not of the admin who clicked
                $language = SavedReplies::languageOf($s, $enquiry);
                $identity = (string) SenderIdentity::line($s, $language); // maySend() made sure it exists
                $refuse = strtr($s->wording('mail_refuse_text', $language), ['{{link}}' => $link . '?refuse=' . $refuseCode]);
                [$subject, $text] = Language::runWith($language !== '' ? $language : Language::defaults($s), fn (): array => [t('Would you share your experience with %s?', $site),
                    t("Hello,\n\nthank you for working with us. Would you write a few words about your experience? It takes a minute, and we publish it only with your consent:\n\n%s\n\nThe link works for %d days.\n\n%s", $link, self::DAYS, $site)]);
                // expires (3.51 review): a backup never carries the queued body with its live links, and a copy the queue still holds
                // when the link stops working is dropped instead of sent
                $delivered = Mail::send($s, (string) $enquiry['email'], $subject, $text . "\n\n-- \n" . $identity . "\n" . $refuse . "\n", expires: $expires);
                // 3.51 review: a failed first attempt still leaves the message in the mail queue (ka_posta), which delivers it later
                // with its refuse line – that e-mail exists, so the request counts as e-mailed (once per enquiry) and its refuse link
                // works. The queue row is remembered (mail_id): when the queue gives up on it, settle() takes it back.
                $queued = !$delivered && Mail::$lastId !== null;
                $sent = $delivered || $queued;
                if ($queued) {
                    $db->update('testimonial_requests', ['mail_id' => Mail::$lastId], ['id' => $id]);
                }
            } finally {
                if (!$sent) { // not even the queue row could be written: no e-mail exists, so the claim goes and the enquiry may be asked again
                    $db->update('testimonial_requests', ['sent_at' => null, 'refuse_hash' => null], ['id' => $id]);
                }
            }
        }
        \Kaleta\Core\ChangeLog::write($app, 'enquiries', 'testimonial_request', '#' . $idp . ($sent ? ($queued ? ' (e-mail queued)' : ' (e-mail)') : ($reason !== null ? ' (' . $reason . ')' : '')));

        return ['link' => $link, 'sent' => $sent] + ($queued ? ['queued' => true] : []) + ($reason !== null ? ['reason' => $reason] : []);
    }

    /**
     * 3.51 (decision 5): why a request for this enquiry may not be e-mailed, or null when it may – sender_missing (the
     * company name or address is missing, Core\SenderIdentity), refused / bounced (the address is on the send register),
     * already_sent (a request of this enquiry went out by e-mail), not_a_customer (its customer record has neither a won
     * deal nor a quote the customer accepted; a feature that is off has no customers).
     *
     * @param array<string, mixed> $enquiry a row of ka_poptavky (idp, email, contact_id)
     */
    public static function maySend(Db $db, Settings $s, array $enquiry): ?string
    {
        if (SenderIdentity::line($s, '') === null) {
            return 'sender_missing';
        }
        $blocked = SendRegister::blocked($db, (string) ($enquiry['email'] ?? ''));
        if ($blocked !== null) {
            return $blocked;
        }
        if ($db->value('SELECT 1 FROM {testimonial_requests} WHERE idp = ? AND sent_at IS NOT NULL LIMIT 1', [(int) ($enquiry['idp'] ?? 0)]) !== null) {
            return 'already_sent';
        }
        $contact = (int) ($enquiry['contact_id'] ?? 0);
        $customer = (Extensions::isEnabled($s, 'pipeline') && Deals::hasWon($db, $contact, $s))
            || (Extensions::isEnabled($s, Prices::EXTENSION) && Quotes::acceptedByCustomer($db, $contact));

        return $customer ? null : 'not_a_customer';
    }

    /**
     * 3.51 review: the requests whose e-mail waited in the mail queue (mail_id) learn how it ended – delivered: the row is
     * forgotten (the request stays e-mailed); given up (no delivery and no further attempt: the retries ran out, the link
     * expired, it was withdrawn): the request was never e-mailed after all – sent_at and refuse_hash go, so the enquiry may
     * be asked again and nothing can refuse through it. A queue row gone already (its log is kept 30 days) leaves the request
     * as it is. Runs with the mail queue (Scheduler) and before request() asks maySend().
     *
     * 3.51 review (fourth round): a row restored from a backup tells nothing of how its e-mail ended – the backup left the
     * body out (Mail::LEFT_OUT_OF_BACKUP) or the restore stopped it (RestoreLedger::STOPPED), and the live queue may well have
     * delivered it after the backup. Such a row is treated like one that is gone: only mail_id is forgotten, the request
     * stays e-mailed and its refuse link keeps working.
     */
    public static function settle(Db $db): void
    {
        try {
            $db->run('UPDATE {testimonial_requests} SET mail_id = NULL WHERE mail_id IN (SELECT idp FROM {posta} WHERE odeslano IS NOT NULL)');
            $db->run('UPDATE {testimonial_requests} SET sent_at = NULL, refuse_hash = NULL, mail_id = NULL
                WHERE mail_id IN (SELECT idp FROM {posta} WHERE odeslano IS NULL AND dalsi_pokus IS NULL AND chyba NOT IN (?, ?))', [Mail::LEFT_OUT_OF_BACKUP, RestoreLedger::STOPPED]);
            $db->run('UPDATE {testimonial_requests} SET mail_id = NULL WHERE mail_id IN (SELECT idp FROM {posta} WHERE odeslano IS NULL AND dalsi_pokus IS NULL)');
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e); // the mail log (or mail_id before the migration) missing – nothing to settle now
        }
    }

    /** The open request of a token from a link: not used, not expired; null otherwise. @return array<string, mixed>|null */
    public static function find(Db $db, string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $token) !== 1) {
            return null;
        }

        return $db->one('SELECT * FROM {testimonial_requests} WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?', [hash('sha256', $token), date('Y-m-d H:i:s')]);
    }

    /**
     * 3.51: the request of a refuse link (…/_testimonial/<token>?refuse=<code>) – used and expired requests too: a person may
     * refuse for as long as the request is kept, not only while the form works. Only a request whose e-mail carried the
     * refuse line (refuse_hash, set by request() when it e-mailed or queued the message) and only with that line's code:
     * the refuse link exists only in that e-mail – the form link staff or Claude got back, a link only handed out, or one of
     * a request from before 3.51 (its e-mail had no refuse line) must not let anyone put a customer on the register and end
     * the subscription (3.51 review). The code is random and stored as a hash, so a new signing key changes nothing (fourth
     * round). Null for an unknown token or a wrong code.
     *
     * @return array<string, mixed>|null
     */
    public static function forRefusal(Db $db, string $token, string $code): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $token) !== 1 || preg_match('/^[a-f0-9]{32}$/D', $code) !== 1) {
            return null;
        }
        $request = $db->one('SELECT * FROM {testimonial_requests} WHERE token_hash = ? AND refuse_hash IS NOT NULL', [hash('sha256', $token)]);

        return $request !== null && hash_equals((string) $request['refuse_hash'], hash('sha256', $code)) ? $request : null;
    }

    /** The two consents, as the customer sees them. @return array{words: string, photo: string} */
    public static function consents(string $site): array
    {
        return [
            'words' => t('I agree that %s may publish my words with my name and role on its website.', $site),
            'photo' => t('I agree that %s may publish the photo I uploaded next to them.', $site),
        ];
    }

    /**
     * What the customer sent, checked: the words (required, plain text), the name (required), the role and the consents.
     *
     * @return array{text: string, name: string, role: string, words: bool, photo: bool}|string the clean answer or an error for the customer
     */
    public static function clean(array $input): array|string
    {
        $line = fn (string $key, int $max): string => mb_substr(trim(strip_tags(str_replace(["\r", "\n"], ' ', is_scalar($input[$key] ?? null) ? (string) $input[$key] : ''))), 0, $max);
        $text = mb_substr(trim(strip_tags(str_replace("\r\n", "\n", is_scalar($input['text'] ?? null) ? (string) $input['text'] : ''))), 0, 3000);
        $answer = ['text' => $text, 'name' => $line('name', 120), 'role' => $line('role', 160), 'words' => ($input['consent_words'] ?? '') === '1', 'photo' => ($input['consent_photo'] ?? '') === '1'];

        return match (true) {
            mb_strlen($text) < 10 => t('Please write a few words.'),
            $answer['name'] === '' => t('Please fill in your name.'),
            !$answer['words'] => t('We can publish your words only with your consent.'),
            default => $answer,
        };
    }

    /**
     * The References collection the answers land in (the first collection made from the references preset), or null when the
     * site has none yet – save() then creates it with the first answer.
     *
     * @return array<string, mixed>|null
     */
    public static function collection(Db $db): ?array
    {
        return $db->one('SELECT * FROM {kolekce} WHERE preset = ? ORDER BY idk LIMIT 1', [self::PRESET]);
    }

    /**
     * Saves the answer: the photo (only with its consent) into Media, a hidden draft item in References, the consents with
     * the request, and marks the link used. Returns the item id.
     *
     * @param array{text: string, name: string, role: string, words: bool, photo: bool} $answer
     * @param array<string, mixed>|null $photo an item of $_FILES
     */
    public static function save(App $app, array $request, array $answer, ?array $photo): int
    {
        $db = $app->db();
        $collection = self::collection($db);
        $idk = $collection !== null ? (int) $collection['idk'] : (int) Presets::create($app, self::PRESET);
        $collection = (array) Collections::byId($db, $idk);
        $image = '';
        if ($answer['photo'] && $photo !== null && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && (int) ($photo['size'] ?? 0) <= self::MAX_PHOTO) {
            try {
                $saved = Images::save($photo);
                $saved['nazev'] = $answer['name'];
                $db->insert('media', $saved + ['vlastnik' => null, 'datum' => date('Y-m-d H:i:s')]);
                $image = $saved['obr_poloha'];
            } catch (\RuntimeException) {
                $image = ''; // a photo that cannot be read is left out; the words still arrive
            }
        }
        $keys = array_column((array) $collection['pole'], 'typ', 'klic');
        $data = array_filter([
            'quote' => isset($keys['quote']) ? $answer['text'] : null,
            'client' => isset($keys['client']) ? trim($answer['name'] . ($answer['role'] !== '' ? ', ' . $answer['role'] : '')) : null,
            'image' => isset($keys['image']) && $image !== '' ? $image : null,
        ], fn (?string $v): bool => $v !== null);
        $consents = self::consents((string) $app->settings()->get('site_name'));
        $itemId = $db->insert('kolekce_polozky', ['idk' => $idk, 'nazev' => mb_substr($answer['name'], 0, 200), 'seo_link' => self::slug($db, $idk, $answer['name']),
            'data' => (string) json_encode($data, JSON_UNESCAPED_UNICODE), 'zobrazit' => 0, 'jazyk' => '', 'datum' => date('Y-m-d H:i:s'), 'poradi' => 0]);
        $db->update('testimonial_requests', ['used_at' => date('Y-m-d H:i:s'), 'item_id' => $itemId,
            'consent' => $consents['words'] . ($answer['photo'] && $image !== '' ? "\n" . $consents['photo'] : '')], ['id' => (int) $request['id']]);
        Events::record($db, 'testimonial.received', 'info', t('A testimonial arrived – a hidden draft in %s.', (string) $collection['nazev']), ['item' => $itemId]);

        return $itemId;
    }

    private static function slug(Db $db, int $idk, string $name): string
    {
        return Slug::makeUnique(slugify($name !== '' ? $name : 'reference', 150) ?: 'reference', fn (string $s): bool => $db->value('SELECT 1 FROM {kolekce_polozky} WHERE idk = ? AND seo_link = ?', [$idk, $s]) !== null
            || \Kaleta\Builder\CollectionCategories::slugIsCategory($db, $idk, $s), 160); // never a category's address (3.7, N37-8)
    }

    /**
     * 3.35 (N105): which of these collection items a customer's answer made (save) – their name and words are the
     * customer's text, which MCP results mark as untrusted (Mcp\Untrusted). An item edited later keeps the mark.
     *
     * @param list<int> $itemIds
     * @return list<int>
     */
    public static function itemsFromAnswers(Db $db, array $itemIds): array
    {
        $itemIds = array_values(array_filter($itemIds, fn (int $id): bool => $id > 0));
        if ($itemIds === []) {
            return [];
        }
        try {
            return array_map('intval', array_column($db->all('SELECT DISTINCT item_id FROM {testimonial_requests} WHERE item_id IN (' . implode(',', $itemIds) . ')'), 'item_id'));
        } catch (\PDOException $e) {
            Db::rethrowUnlessMissing($e);
            return []; // before the testimonial requests existed
        }
    }

    /** The requests of an enquiry for its detail: when, to whom, whether it came back and the draft it made. @return list<array<string, mixed>> */
    public static function ofEnquiry(Db $db, int $idp): array
    {
        return $db->all('SELECT id, email, created_at, expires_at, used_at, item_id, sent_at FROM {testimonial_requests} WHERE idp = ? ORDER BY id DESC', [$idp]);
    }
}
