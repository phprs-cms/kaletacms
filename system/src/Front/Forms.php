<?php

declare(strict_types=1);

namespace Kaleta\Front;

use Kaleta\Core\Antispam;
use Kaleta\Core\App;
use Kaleta\Core\Firewall;
use Kaleta\Core\Mail;
use Kaleta\Core\Response;
use Kaleta\Builder\SiteParts;
use Kaleta\Builder\Components;
use Kaleta\Builder\Elements\Form;
use Kaleta\Builder\Build;

/**
 * Submission of a builder form (POST /form, or /formular from pages cached before 3.7). Fields and recipient are taken from the PUBLISHED build by source and
 * element id – the visitor cannot add a field or change the recipient. Result: an enquiry in ka_poptavky, an e-mail
 * notification and a return to the page with a result code (?form=<id>&result=ok|pole|limit|rychle|overeni|soubory|ulozeni).
 */
final class Forms
{
    /** How many messages one IP address can send in 10 minutes. */
    private const int LIMIT = 5;

    /** 4.1.2: for how many minutes the same submission counts as one sent twice. */
    private const int REPEAT_MINUTES = 10;

    /** 4.1.2: from how many written characters (a name and a sentence) a submission without a contact is told from another person's. */
    private const int REPEAT_TEXT = 20;

    /**
     * Where a lead came from (2.3): the first page of the visit, its campaign and the site that sent the visitor. The cookie
     * bar fills these fields only when the visitor allowed marketing (views/front/cookies.php); otherwise they stay empty.
     */
    public const string ATTRIBUTION_FIELDS = '<input type="hidden" name="ka_vstup" value=""><input type="hidden" name="ka_kampan" value=""><input type="hidden" name="ka_odkud" value="">';

    /**
     * The attribution a form sent, checked: [first page (a path on the site), campaign (utm_* query), referring site (host)].
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function attribution(\Kaleta\Core\Request $r): array
    {
        $landing = $r->post('ka_vstup');
        $landing = preg_match('#^/[^\s\\\\<>"]{0,254}$#D', $landing) && !str_starts_with($landing, '//') ? $landing : '';
        $campaign = self::campaign('https://site.invalid/?' . $r->post('ka_kampan'), 'https://site.invalid');
        $referrer = strtolower($r->post('ka_odkud'));

        return [$landing, $campaign, preg_match('/^[a-z0-9.-]{3,100}$/D', $referrer) ? $referrer : ''];
    }

    public function __construct(private readonly App $app)
    {
    }

    public function process(): Response
    {
        $r = $this->app->request;
        if (!$r->isPost()) {
            return new Response('', 405, ['Allow' => 'POST']);
        }
        if ($_POST === [] && $_FILES === [] && \Kaleta\Core\Files::overPostLimit((int) ($r->serverValues()['CONTENT_LENGTH'] ?? 0), \Kaleta\Core\Files::postLimit())) {
            return $this->tooLarge();
        }
        $source = $r->post('zdroj');
        $back = $r->post('zpet');
        $back = preg_match('#^/[^\s\\\\]*$#D', $back) && !str_starts_with($back, '//') ? $back : $this->app->url('');
        $element = $this->element($source, $r->post('prvek'));
        if ($element === null) {
            return Response::redirect($back, 303);
        }
        // 3.47: empty=1 – a required field was left out (a file field then says so, not that the file was refused)
        $redirectUri = fn (string $result, int $field = -1, bool $empty = false): Response => Response::redirect($back . '?form=' . rawurlencode($element['id']) . '&result=' . $result . ($field >= 0 ? '&field=' . $field : '') . ($empty ? '&empty=1' : '') . '#' . Form::anchor($element), 303);

        $submission = $this->submission($element, $source, $back);
        if ($submission === '') { // nothing tells the same person from another one
            return $this->accept(new Antispam($this->app->db(), $this->app->settings()), $element, $source, $back, '', $redirectUri);
        }
        // 4.1.2: a double click or a POST the browser repeats is one message – the second request waits for the first and gets its
        // thank-you. The lock spans the whole work, so neither the captcha (a token works once) nor a full event refuses it
        $db = $this->app->db();
        $antispam = new Antispam($db, $this->app->settings());
        $lock = $db->lockName('form', $submission);
        $locked = (int) $db->value('SELECT GET_LOCK(?, 10)', [$lock]) === 1; // not free in 10 s: rather a message twice than one lost
        try {
            return $antispam->count($submission, 'form_sent', 0, self::REPEAT_MINUTES) > 0 ? $this->thankYou($element, $redirectUri)
                : $this->accept($antispam, $element, $source, $back, $submission, $redirectUri);
        } finally {
            if ($locked) {
                $db->value('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
    }

    /**
     * 4.1.2: what makes two requests the same submission – the form as the page gave it, the visitor's address, every field
     * as sent and the content of the files. Anything different is another message. Stored only as a hash (Antispam::write).
     * '' = it cannot be told: two people in one office get the same page from the cache, so the same choice or a short "Great"
     * is no repeat. Only a contact, a file or a sentence (REPEAT_TEXT characters) is – rather a message twice than one lost.
     *
     * @param array<string, mixed> $element
     */
    private function submission(array $element, string $source, string $back): string
    {
        $r = $this->app->request;
        $personal = false;
        $written = '';
        foreach ($element['obsah']['pole'] as $i => $field) {
            $sent = trim($r->post('p' . $i));
            $personal = $personal || match ($field['typ']) {
                'email', 'tel' => $sent !== '',
                'soubor' => is_uploaded_file((string) (is_string($_FILES['p' . $i]['tmp_name'] ?? null) ? $_FILES['p' . $i]['tmp_name'] : '')),
                default => false,
            };
            $written .= in_array($field['typ'], ['text', 'textarea'], true) ? $sent : '';
        }
        if (!$personal && mb_strlen($written) < self::REPEAT_TEXT) {
            return '';
        }
        $visitor = Firewall::visitorIp($r->serverValues(), $this->app->settings()->get('firewall_proxy')); // behind Cloudflare not the proxy
        $fields = array_filter($_POST, fn (int|string $name): bool => preg_match('/^(p\d+|as_cas|as_podpis|ka_news|ka_pool)$/D', (string) $name) === 1, ARRAY_FILTER_USE_KEY);
        $files = array_map(fn (mixed $f): array => is_array($f) && is_string($f['tmp_name'] ?? null)
            ? [$f['name'] ?? '', $f['error'] ?? 0, is_uploaded_file($f['tmp_name']) ? (string) @hash_file('sha256', $f['tmp_name']) : ''] : [], $_FILES);

        return hash('sha256', serialize([$source, (string) $element['id'], $back, $visitor, $fields, $files]));
    }

    /** Remembers the stored submission, so that its repeat is recognised. */
    private function arrived(Antispam $antispam, string $submission): void
    {
        if ($submission !== '') {
            $antispam->write($submission, 'form_sent', 0);
        }
    }

    /**
     * A submission that has not arrived yet: the checks, the fields, then an application or an enquiry.
     *
     * @param array<string, mixed> $element
     * @param \Closure(string, int=, bool=): Response $redirectUri
     */
    private function accept(Antispam $antispam, array $element, string $source, string $back, string $submission, \Closure $redirectUri): Response
    {
        $r = $this->app->request;
        $refused = $this->refusal($antispam, $element, $source, $back, $redirectUri);
        if ($refused !== null) {
            return $refused;
        }

        // 3.34: a job application (Core\Applications) – on a job's item page or with the Purpose "job application" while the
        // feature is on: CVs only of the narrow types with a content check, and it goes to Applications instead of Enquiries
        $application = \Kaleta\Core\Applications::isOn($this->app->settings())
            && \Kaleta\Core\Applications::isApplicationForm($element['obsah'], $source, \Kaleta\Core\Jobs::sources($this->app->db()));
        $collected = $this->collectFields($element, $application, $redirectUri);
        if ($collected instanceof Response) {
            return $collected;
        }
        [$data, $types, $email, $attachments] = $collected;
        $antispam->write(Firewall::limitKey($r, $this->app->settings()), 'formular', 0);
        // a gated download (2.11, Core\Documents): the enquiry records which file the visitor got
        $gatedFile = $email !== '' ? \Kaleta\Core\Documents::gatedFile($element['obsah']) : '';
        if ($gatedFile !== '') {
            $data[] = [t('File sent by e-mail'), \Kaleta\Core\Documents::fileName($gatedFile)];
            $types[] = 'info';
        }
        if ($application && count($attachments) > \Kaleta\Core\ApplicationFiles::MAX_FILES) {
            return $redirectUri('soubory'); // review low (c): more CVs than an application keeps – refused with a message, nothing stored
        }
        if ($application) {
            // 3.34: Applications – sealed CVs, no customer record, no deal, no triage, no webhook, no "enquiry received"; a CV that
            // cannot be stored fails the submission with a message (review low c)
            try {
                \Kaleta\Core\Applications::receive($this->app, $element, $source, $back, $data, $email, $attachments, $r->post('ka_pool') === '1');
            } catch (\RuntimeException) {
                return $redirectUri('ulozeni');
            }
            $this->arrived($antispam, $submission);
            \Kaleta\Core\EnquiryDelivery::enquiryReceived($this->app, 0, $source, (string) $element['obsah']['nazev'], '', $email, $back, \Kaleta\Core\EnquiryDelivery::fields($data, $types), true);

            return $this->finish($element, $email, $redirectUri);
        }

        return $this->storeEnquiry($element, $source, $back, $data, $types, $email, $attachments, $gatedFile, function () use ($antispam, $submission): void { $this->arrived($antispam, $submission); }, $redirectUri);
    }

    /**
     * The checks before any field is read: the spam protection, the limit per IP address, an event registration that has
     * closed meanwhile and the captcha. Null = the submission goes on.
     *
     * @param array<string, mixed> $element
     * @param \Closure(string, int=, bool=): Response $redirectUri
     */
    private function refusal(Antispam $antispam, array $element, string $source, string $back, \Closure $redirectUri): ?Response
    {
        $r = $this->app->request;
        $reason = $antispam->reason($r, 'formular|' . $source . '|' . $element['id']);
        if ($reason === 'robot') {
            return $redirectUri('ok'); // the robot does not learn that it failed
        }
        if ($reason !== null) {
            // a too-fast submission (autofill) has its own message: waiting a moment is enough, no need to reload the page
            return $redirectUri($reason === 'rychle' ? 'rychle' : 'overeni');
        }
        if ($antispam->count(Firewall::limitKey($r, $this->app->settings()), 'formular', 0, 10) >= self::LIMIT) {
            return $redirectUri('limit');
        }
        // an event's registration (2.11): the server checks again that it is still open – the page may be older than the last place
        if (preg_match('/^kolekce:(\d+)$/D', $source, $m) && ($state = \Kaleta\Core\Calendar::stateForSubmission($this->app->db(), (int) $m[1], $back)) !== null && $state !== 'open') {
            return $redirectUri($state === 'full' ? 'plno' : 'uzavreno');
        }
        if (empty($element['obsah']['bez_captcha']) && !\Kaleta\Core\Captcha::accepted($this->app->settings(), \Kaleta\Core\Captcha::verify($this->app->settings(), $r))) {
            return $redirectUri('captcha');
        }

        return null;
    }

    /**
     * The fields of the published form, read from the request and checked one by one – the first field that fails ends the
     * submission with its result code.
     *
     * @param array<string, mixed> $element
     * @param \Closure(string, int=, bool=): Response $redirectUri
     * @return Response|array{0: list<array<int, string>>, 1: list<string>, 2: string, 3: array<int, array{0: string, 1: string, 2: string, 3: int}>} [data, types, e-mail, attachments]
     */
    private function collectFields(array $element, bool $application, \Closure $redirectUri): Response|array
    {
        $r = $this->app->request;
        $data = [];
        $email = '';
        $attachments = [];
        // multi-step forms and calculators (2.12): a field whose condition is not met is neither checked nor sent, and the
        // estimate is computed here from the answers – never taken from the browser
        $fields = $element['obsah']['pole'];
        $answers = [];
        foreach ($fields as $i => $f) {
            $answers[$i] = $f['typ'] === 'zaskrtnuti' ? array_values(array_intersect(Form::options($f), $r->postList('p' . $i))) : trim($r->post('p' . $i));
        }
        $visible = Form::visible($fields, $answers);
        $types = []; // the type of every $data entry, for the mapping to a CRM or a sheet (2.13, Core\EnquiryDelivery)
        foreach ($element['obsah']['pole'] as $i => $field) {
            if ($field['typ'] === 'krok' || !($visible[$i] ?? true)) {
                continue;
            }
            $types[] = $field['typ'];
            if ($field['typ'] === 'odhad') {
                $data[] = [$field['popisek'], Form::money(Form::estimate($fields, $answers, $visible, Form::price($field['zaklad'] ?? '')), mb_substr(trim((string) ($field['mena'] ?? '')), 0, 10))];
                continue;
            }
            if ($field['typ'] === 'soubor') {
                $upload = $this->fileField($element, $field, $i, $application, $redirectUri);
                if ($upload instanceof Response) {
                    return $upload;
                }
                $data[] = $upload[0];
                if ($upload[1] !== null) {
                    $attachments[count($data) - 1] = $upload[1];
                }
                continue;
            }
            if ($field['typ'] === 'kosik') {
                // the enquiry basket (2.11): every line is rebuilt from the products in the database, nothing the visitor typed
                $lines = \Kaleta\Builder\Products::basketLines($this->app->db(), mb_substr($r->post('p' . $i), 0, 20000));
                if ($lines === null || ($field['povinne'] && $lines === [])) {
                    return $redirectUri('pole', $i);
                }
                $data[] = [$field['popisek'], implode("\n", $lines)];
                continue;
            }
            if ($field['typ'] === 'skryte') {
                // the form's own value, never the visitor's (2.3) – except when that value is a placeholder ({{nazev}} in a job's
                // item template, 2.11): the item page filled it and sent it back as a hidden input, so it is taken from the request,
                // but only as short plain text (tags and control characters removed) and only in that case
                $own = mb_substr(trim((string) ($field['hodnota'] ?? '')), 0, 300);
                $data[] = [$field['popisek'], preg_match(\Kaleta\Builder\Collections::PLACEHOLDER_PATTERN, $own) === 1
                    ? mb_substr(trim(strip_tags((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $r->post('p' . $i)))), 0, 300) : $own];
                continue;
            }
            if ($field['typ'] === 'zaskrtnuti') {
                $ticked = array_values(array_intersect(Form::options($field), $r->postList('p' . $i)));
                if ($field['povinne'] && $ticked === []) {
                    return $redirectUri('pole', $i);
                }
                $data[] = [$field['popisek'], implode(', ', $ticked)];
                continue;
            }
            $value = self::fieldValue($field, $r->post('p' . $i));
            if ($value === null || ($field['povinne'] && $value === '')) {
                return $redirectUri('pole', $i);
            }
            if ($field['typ'] === 'email' && $email === '') {
                $email = $value;
            }
            $data[] = [$field['popisek'], $value];
        }

        return [$data, $types, $email, $attachments];
    }

    /**
     * A file field: the upload checked against the form's limit and, by content, against the types an application or an
     * enquiry accepts. [its data entry, the attachment or null], or the result that ends the submission.
     *
     * @param array<string, mixed> $element
     * @param array<string, mixed> $field
     * @param \Closure(string, int=, bool=): Response $redirectUri
     * @return Response|array{0: array{0: string, 1: string}, 1: array{0: string, 1: string, 2: string, 3: int}|null}
     */
    private function fileField(array $element, array $field, int $i, bool $application, \Closure $redirectUri): Response|array
    {
        $file = $_FILES['p' . $i] ?? null;
        $uploaded = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file((string) $file['tmp_name']);
        $extension = $uploaded ? strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)) : '';
        // over the form's limit (3.7), or over what the server accepts at all – then PHP drops the file and the field
        // would pass as empty: the visitor learns it did not arrive
        $tooLarge = is_array($file) && in_array($file['error'] ?? UPLOAD_ERR_OK, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        if ($tooLarge || ($uploaded && (!in_array($extension, Form::ATTACHMENT_EXTENSIONS, true) || (int) $file['size'] > Form::attachmentLimit($element['obsah'])))) {
            return $redirectUri('pole', $i);
        }
        if ($uploaded && $application) {
            // 3.46.2: a check that breaks (a server without an extension it needs) never ends in an error page – the
            // visitor is told the submission was not stored, so they can send it again or get in touch another way;
            // the application is not stored without its CV (the one outcome to avoid), System status shows the event
            try {
                $accepted = \Kaleta\Core\ApplicationFiles::checkUpload((string) $file['tmp_name'], (string) $file['name']) !== null;
            } catch (\Throwable $e) {
                self::fileCheckFailed($this->app, $e, (string) $element['id']);

                return $redirectUri('ulozeni');
            }
            if (!$accepted) {
                return $redirectUri('pole', $i); // 3.34: "This file type is not accepted" – nothing is stored
            }
        }
        if ($uploaded && !$application) {
            // 3.50 L10: an enquiry's file gets the content check of uploads too – never HTML, PHP, a script, SVG or a
            // program, whatever the extension says; a check that breaks ends as for an application (not stored, said)
            try {
                $accepted = \Kaleta\Core\Files::enquiryUploadAccepted((string) $file['tmp_name'], $extension);
            } catch (\Throwable $e) {
                self::fileCheckFailed($this->app, $e, (string) $element['id']);

                return $redirectUri('ulozeni');
            }
            if (!$accepted) {
                return $redirectUri('pole', $i);
            }
        }
        if (!$uploaded && $field['povinne']) {
            return $redirectUri('pole', $i, true);
        }

        return [[$field['popisek'], $uploaded ? mb_substr(basename((string) $file['name']), 0, 120) . ' (' . \Kaleta\Core\Files::size((int) $file['size']) . ')' : ''],
            $uploaded ? [(string) $file['tmp_name'], $extension, mb_substr(basename((string) $file['name']), 0, 120), (int) $file['size']] : null];
    }

    /**
     * The value of a plain field as the visitor sent it, checked by the field's type – null when it does not fit.
     *
     * @param array<string, mixed> $field
     */
    private static function fieldValue(array $field, string $sent): ?string
    {
        $value = trim(str_replace("\r\n", "\n", $sent));

        return match ($field['typ']) {
            'textarea' => mb_substr($value, 0, 5000),
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? mb_substr($value, 0, 190) : ($value === '' ? '' : null),
            'tel' => $value === '' || preg_match('/^[+()\d\s\/.-]{6,30}$/', $value) ? $value : null,
            'vyber', 'volba' => $value === '' || in_array($value, Form::options($field), true) ? $value : null,
            'datum' => $value === '' || (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) ? $value : null,
            'cislo' => $value === '' || preg_match('/^-?\d{1,12}([.,]\d{1,6})?$/', $value) ? $value : null,
            'souhlas' => $value === '1' ? t('yes') : '',
            default => mb_substr(str_replace("\n", ' ', $value), 0, 300),
        };
    }

    /**
     * An enquiry: its attachments, the row in ka_poptavky and everything that follows a stored enquiry – triage, the
     * department, the customer record, a draft quote, the notification, the webhook, a sheet or CRM, the gated file and the
     * news consent – then the thank-you.
     *
     * @param array<string, mixed> $element
     * @param list<array<int, string>> $data
     * @param list<string> $types
     * @param array<int, array{0: string, 1: string, 2: string, 3: int}> $attachments
     * @param \Closure(): void $stored called as soon as the row is there (4.1.2: from then on a repeated request is not another enquiry)
     * @param \Closure(string, int=, bool=): Response $redirectUri
     */
    private function storeEnquiry(array $element, string $source, string $back, array $data, array $types, string $email, array $attachments, string $gatedFile, \Closure $stored, \Closure $redirectUri): Response
    {
        $r = $this->app->request;
        // attachments outside public folders (storage/ is not reachable from the web); only a signed-in user can download
        // them in Enquiries
        $notStored = 0;
        foreach ($attachments as $index => [$tmp, $extension]) {
            $path = date('Y/m') . '/' . bin2hex(random_bytes(12)) . '.' . $extension;
            if (self::storeFile($tmp, KALETA_ROOT . '/storage/prilohy/' . $path)) {
                $data[$index][2] = $path;
            } else {
                // 4.0.1: the enquiry is kept and says so – in its detail, the notification and everything that gets its fields
                $data[$index][1] = t('%s – the file could not be stored', $data[$index][1]);
                $notStored++;
            }
        }
        if ($notStored > 0) {
            self::fileStoreFailed($this->app, (string) $element['id'], $notStored);
        }

        // 3.54: the news consent – only the tick comes from the request; the wording is the published form's, and only where
        // the form shows the box (Form::newsConsentText: filled in, Newsletter on, not a job application). The enquiry keeps it
        // as a consent row (type souhlas, which the sheet and CRM mapping skip).
        $newsConsent = $email !== '' && $r->post('ka_news') === '1' ? Form::newsConsentText($this->app, $element['obsah'], $source) : '';
        if ($newsConsent !== '') {
            $data[] = [$newsConsent, t('yes')];
            $types[] = 'souhlas';
        }
        $db = $this->app->db();
        [$landing, $visitCampaign, $referrer] = self::attribution($r);
        // the campaign of the page with the form, otherwise the campaign the visit started with (with consent, 2.3)
        $campaign = self::campaign($r->referer(), $r->origin()) ?: $visitCampaign;
        // what the form was about (2.12): the item, page or pop-up it was on – looked up here, never taken from the request
        $about = EnquiryTopic::find($db, $source, $back);
        $idp = $db->insert('poptavky', [
            'datum' => date('Y-m-d H:i:s'), 'formular' => mb_substr((string) $element['obsah']['nazev'], 0, 120), 'zdroj' => $source, 'prvek' => $element['id'],
            'stranka' => mb_substr($back, 0, 255), 'tema' => $about, 'vstup' => $landing, 'odkud' => $referrer, 'kampan' => $campaign, 'email' => $email, 'data' => (string) json_encode($data, JSON_UNESCAPED_UNICODE), 'stav' => 0,
        ]);
        $stored();
        \Kaleta\Core\Events::record($db, 'enquiry.received', 'info', self::forCompany($this->app, fn (): string => t('Form “%s” sent from %s', mb_substr((string) $element['obsah']['nazev'], 0, 80), mb_substr($back, 0, 120)), 'admin-'),
            ['enquiry' => $idp, 'form' => (string) $element['id'], 'source' => $source]); // the form and the page, never the sender
        \Kaleta\Core\Triage::afterSubmit($this->app, $idp); // what is certain is sorted at once (a job application, 2.12)
        \Kaleta\Core\Departments::assignEnquiry($this->app, $idp); // 3.42: a department that names the form – its head, or the stand-in while away
        \Kaleta\Core\Contacts::later('enquiry', $idp); // 3.28: linked to its customer after the response (index.php)
        \Kaleta\Core\QuoteIntake::prepareLater($this->app, $idp); // 3.42: a draft quote for an enquiry about products, after the response too (when switched on)
        $this->notify($idp, $element, $data, $email, $campaign, $about);
        \Kaleta\Core\Webhook::enquiryReceived($this->app, $idp, (string) $element['obsah']['nazev'], $data, $email, $back, $campaign, $landing, $referrer, (string) $element['id'], $about);
        // a sheet and the CRM (2.13): through the connector queue, never while the visitor waits
        \Kaleta\Core\EnquiryDelivery::enquiryReceived($this->app, $idp, $source, (string) $element['obsah']['nazev'], $about, $email, $back, \Kaleta\Core\EnquiryDelivery::fields($data, $types));
        if ($email !== '') {
            // 3.55: the customer answered through the site – their other enquiries no longer wait for them. After every hook
            // of the stored enquiry and never failing the form: the column may be missing while a migration waits.
            try {
                \Kaleta\Core\EnquiryWaiting::clearForAddress($db, $email, $idp);
            } catch (\Throwable $e) {
                if (!$e instanceof \PDOException || !\Kaleta\Core\Db::tableMissing($e)) {
                    error_log('Kaleta: the waiting for the customer of earlier enquiries was not ended: ' . $e->getMessage());
                }
            }
        }
        if ($gatedFile !== '') {
            \Kaleta\Core\Documents::sendGated($this->app, $email, $gatedFile); // a signed link that works for a week
        }
        if ($newsConsent !== '') {
            // double opt-in: the confirmation e-mail, never a subscription; the form rules of Subscription::request (nothing to an
            // address on the send register, one e-mail a week to an unconfirmed one); the language is the form's (/en/form)
            (new Subscription($this->app))->request($email, \Kaleta\Core\Language::siteColumn(), $back,
                ['text' => $newsConsent, 'source' => $source, 'element' => (string) $element['id']], true);
        }

        return $this->finish($element, $email, $redirectUri);
    }

    /**
     * Moves an uploaded file to its place in storage/; false when the folder cannot be made or written to. Silenced on
     * purpose: the error handler turns a warning into an exception, and the whole enquiry would be lost with its file.
     */
    public static function storeFile(string $tmp, string $target): bool
    {
        return (is_dir(dirname($target)) || @mkdir(dirname($target), 0775, true) || is_dir(dirname($target))) && @move_uploaded_file($tmp, $target);
    }

    /**
     * Files of a stored enquiry could not be written to storage/prilohy (4.0.1, typically wrong ownership after a move to
     * another server): one line in the error log and an error event – the form and how many, never the sender or a file's name.
     */
    public static function fileStoreFailed(\Kaleta\Core\App $app, string $formId, int $files): void
    {
        \Kaleta\Core\ErrorLog::write($files . ' file(s) sent with form ' . mb_substr($formId, 0, 40) . ' could not be stored – check that storage/prilohy is writable');
        \Kaleta\Core\Events::record($app->db(), 'form.file_store_failed', 'error', // never throws
            self::forCompany($app, fn (): string => t('A file sent with a form could not be stored; the enquiry was saved without it. Check that the folder storage/prilohy is writable.')),
            ['form' => $formId, 'files' => $files]);
    }

    /**
     * A file check of a submission threw (3.46.2): one line in the error log and an error event (the form and the error's
     * class and place, never the sender or the file's name) – the caller answers with the result "ulozeni".
     */
    public static function fileCheckFailed(\Kaleta\Core\App $app, \Throwable $e, string $formId): void
    {
        \Kaleta\Core\ErrorLog::write('The file check of form ' . mb_substr($formId, 0, 40) . ' failed – ' . \Kaleta\Core\ErrorLog::exception($e));
        try {
            \Kaleta\Core\Events::record($app->db(), 'form.file_check_failed', 'error',
                self::forCompany($app, fn (): string => t('A file sent with a form could not be checked, so the submission was not stored (%s).', $e::class)),
                ['form' => $formId, 'error' => $e::class]);
        } catch (\Throwable) {
            // the visitor still gets the message; the error log has the line
        }
    }

    /**
     * After a stored enquiry or application: the confirmation to the sender when the form sends one, then the thank-you
     * page or the thank-you in place of the form.
     *
     * @param array<string, mixed> $element
     * @param callable(string): Response $redirectUri
     */
    private function finish(array $element, string $email, callable $redirectUri): Response
    {
        $r = $this->app->request;
        if (!empty($element['obsah']['potvrzeni']) && $email !== '') {
            // confirmation to the sender: the form's own text, or the thank-you text with the next steps (2.12) – never the
            // message content, so the form cannot be abused to send out other people's texts
            $siteSettings = $this->app->settings();
            Mail::send($siteSettings, $email, t('Confirmation: %s', $siteSettings->get('site_name')), self::confirmationText($this->app, $element['obsah'])
                . "\n\n—\n" . $siteSettings->get('site_name') . "\n" . rtrim($siteSettings->get('site_url') ?: $r->origin(), '/'), '');
        }

        return $this->thankYou($element, $redirectUri);
    }

    /**
     * The form's thank-you page, or the thank-you in place of the form.
     *
     * @param array<string, mixed> $element
     * @param callable(string): Response $redirectUri
     */
    private function thankYou(array $element, callable $redirectUri): Response
    {
        $r = $this->app->request;
        $thankYouUrl = (string) ($element['obsah']['dekovna'] ?? '');
        // the browser reads „/\cizi.cz“ as //cizi.cz – a backslash in the thank-you page URL is rejected
        if ($thankYouUrl !== '' && !str_contains($thankYouUrl, '\\') && (str_starts_with($thankYouUrl, '/') && !str_starts_with($thankYouUrl, '//') || preg_match('#^https://#', $thankYouUrl))) {
            // a URL on the site is the full path (including the language, /en/…), only the installation folder is added –
            // unless it is there already: the link picker (3.25, N-U9) offers the site's own addresses with it (N325-2)
            // ?sent=<name> on the thank-you page reports the conversion to analytics (image/web.js), just like the
            // in-place thank-you
            $base = $r->basePath();
            $thankYouUrl = str_starts_with($thankYouUrl, '/') && ($base === '' || !str_starts_with($thankYouUrl, $base . '/')) ? $base . $thankYouUrl : $thankYouUrl;
            $thankYouUrl .= (str_contains($thankYouUrl, '?') ? '&' : '?') . 'sent=' . rawurlencode((string) $element['obsah']['nazev']);

            return Response::redirect($thankYouUrl, 303);
        }

        return $redirectUri('ok');
    }

    /**
     * The body of the confirmation e-mail to the sender (3.22, C15): the text the form's author wrote (plain text with its
     * line breaks, written in the builder – nothing of what the visitor sent goes into it), or by default the thank-you
     * message with what happens next, by when and who replies. The site's name and address follow it in the e-mail.
     *
     * @param array<string, mixed> $content the Form element's content
     */
    public static function confirmationText(\Kaleta\Core\App $app, array $content): string
    {
        $own = trim(str_replace("\r\n", "\n", is_string($content['potvrzeni_text'] ?? null) ? $content['potvrzeni_text'] : ''));
        if ($own !== '') {
            return mb_substr($own, 0, Form::CONFIRMATION_MAX);
        }
        $nextSteps = NextSteps::text($app, $content);

        return (string) ($content['dekujeme'] ?? '') . ($nextSteps !== '' ? "\n\n" . $nextSteps : '');
    }

    /**
     * A body over post_max_size (3.47): PHP emptied $_POST and $_FILES, so the form is found by the query its address carries
     * (Form::action – form, source, back) in the published build, and the visitor goes back to it with the result "size"
     * (the message names the limits of the form and the server). Nothing is stored, mailed or counted. An unknown form goes
     * back to the page without a result, a page that is not a path of this site to the home page.
     */
    private function tooLarge(): Response
    {
        $r = $this->app->request;
        $back = $r->get('back');
        $back = preg_match('#^/[^\s\\\\]*$#D', $back) && !str_starts_with($back, '//') ? $back : $this->app->url('');
        $element = $this->element($r->get('source'), $r->get('form'));

        return Response::redirect($element === null ? $back : $back . '?form=' . rawurlencode((string) $element['id']) . '&result=size#' . Form::anchor($element), 303);
    }

    /** Form from the published build of a page or site part. @return array<string, mixed>|null */
    private function element(string $source, string $id): ?array
    {
        return self::findElement($this->app->db(), $source, $id, Form::TYPE, \Kaleta\Core\Language::siteColumn());
    }

    /**
     * An element of a given type from the PUBLISHED build the source names (a page, a site part, a collection template, a
     * pop-up), by its id – also inside a component. The forms and the booking (3.0, Front\Booking) take their settings
     * from here, never from the browser. $language is the site version the form was posted from (/en/form): an item or
     * category template has one build per language, and the form is looked up in the one the page was drawn from.
     *
     * @return array<string, mixed>|null
     */
    public static function findElement(\Kaleta\Core\Db $db, string $source, string $id, string $type, string $language = ''): ?array
    {
        $build = match (true) {
            (bool) preg_match('/^stranka:(\d+)$/D', $source, $m) => Build::fromJson($db->value('SELECT stavba FROM {stranky} WHERE ids = ? AND zobrazit = 1', [(int) $m[1]])),
            ($part = SiteParts::parseSource($source)) !== null => SiteParts::build($db, $part[0], $part[1], false, $part[2]),
            (bool) preg_match('/^kolekce:(\d+)$/D', $source, $m) => self::templateBuild($db, false, (int) $m[1], $language),
            // a form in the category template of a collection (3.7)
            (bool) preg_match('/^kategorie:(\d+)$/D', $source, $m) => self::templateBuild($db, true, (int) $m[1], $language),
            (bool) preg_match('/^popup:(\d+)$/D', $source, $m) =>Build::fromJson($db->value('SELECT stavba FROM {popupy} WHERE idpp = ? AND aktivni = 1', [(int) $m[1]])),
            default => null,
        };
        // the element can also be inside a component (its published build); depth as when rendering
        $find = function (array $children, array $nesting = []) use (&$find, $id, $db, $type): ?array {
            foreach ($children as $p) {
                if (($p['id'] ?? '') === $id) {
                    return ($p['typ'] ?? '') === $type ? $p : null;
                }
                if (($found = $find($p['deti'] ?? [], $nesting)) !== null) {
                    return $found;
                }
                $idm = ($p['typ'] ?? '') === \Kaleta\Builder\Elements\Component::TYPE ? (int) ($p['obsah']['komponenta'] ?? 0) : 0;
                if ($idm > 0 && !in_array($idm, $nesting, true) && count($nesting) < Components::MAX_NESTING) {
                    $component = Components::byId($db, $idm);
                    $inner = $component === null ? null : Build::fromJson($component['stavba'] ?? $component['stavba_koncept']);
                    if ($inner !== null && ($found = $find($inner['deti'] ?? [], [...$nesting, $idm])) !== null) {
                        return $found;
                    }
                }
            }

            return null;
        };

        return $build === null || $id === '' ? null : $find($build['deti'] ?? []);
    }

    /**
     * The published item template (kolekce:<idk>) or category template (kategorie:<idk>) a page of the language was drawn
     * with – the language's own, otherwise the default language's, as Front\Kernel draws them (3.7, N37-7). Item pages
     * need the collection's detail pages on.
     *
     * @return array<string, mixed>|null
     */
    private static function templateBuild(\Kaleta\Core\Db $db, bool $category, int $idk, string $language): ?array
    {
        if (!$category && (int) $db->value('SELECT detail FROM {kolekce} WHERE idk = ?', [$idk]) !== 1) {
            return null;
        }
        $own = $language === '' ? null : $db->value('SELECT stavba FROM ' . ($category ? '{collection_category_templates}' : '{kolekce_sablony}') . ' WHERE idk = ? AND jazyk = ?', [$idk, $language]);

        return Build::fromJson($own ?? ($category ? $db->value("SELECT stavba FROM {collection_category_templates} WHERE idk = ? AND jazyk = ''", [$idk]) : $db->value('SELECT stavba FROM {kolekce} WHERE idk = ?', [$idk])));
    }

    /** @param list<array{0:string, 1:string}> $data */
    public const array UTM = \Kaleta\Core\Campaign::UTM;

    /**
     * Campaign from the URL of the page with the form (Referer header of the submission): only utm_* parameters, only
     * from the own site. No cookies and no storage in the browser – the campaign is recorded when the form is directly on
     * the page the ad leads to.
     */
    public static function campaign(string $referer, string $origin): string
    {
        $host = strtolower((string) parse_url($referer, PHP_URL_HOST));
        if ($host === '' || $host !== strtolower((string) parse_url($origin, PHP_URL_HOST))) {
            return '';
        }
        parse_str((string) parse_url($referer, PHP_URL_QUERY), $query);
        $utm = [];
        foreach (self::UTM as $key) {
            $value = is_string($query[$key] ?? null) ? trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $query[$key])) : '';
            if ($value !== '') {
                $utm[$key] = mb_substr($value, 0, 80);
            }
        }
        $campaign = http_build_query($utm);

        return strlen($campaign) <= 255 ? $campaign : '';
    }

    /**
     * May an enquiry's page be shown as a link (3.19.1, N79)? Only an address on the site (/…, never //…) or an http(s)
     * address, without spaces or control characters – an imported enquiry (MCP import_enquiries) carries what the old site
     * or the connection sent, and a "javascript:" page must not become a link in the admin.
     */
    public static function isSafePage(string $page): bool
    {
        return preg_match('#^(/(?![/\\\\])|https?://[^/\\\\\x00-\x20\x7F]+(?:[/?\#]|$))[^\x00-\x20\x7F\\\\]*$#iD', $page) === 1;
    }

    /** Human-readable campaign: „google / cpc / jarni-akce“ (source / medium / campaign, optionally keyword and content). */
    public static function campaignText(string $campaign): string
    {
        return \Kaleta\Core\Campaign::text($campaign); // 3.50.1: lives in Core (Report reads it there)
    }

    /**
     * 4.1.8: a text for the company (a notification, an event) in the default language of the site – the request that writes it
     * belongs to a visitor of any language version. 'admin-' = a text only the dictionaries of the administration have.
     *
     * @template T
     * @param \Closure(): T $text
     * @return T
     */
    private static function forCompany(\Kaleta\Core\App $app, \Closure $text, string $dictionarySet = ''): mixed
    {
        return \Kaleta\Core\Language::runWith(\Kaleta\Core\Language::defaults($app->settings()), $text, $dictionarySet);
    }

    private function notify(int $idp, array $element, array $data, string $email, string $campaign, string $about = ''): void
    {
        $siteSettings = $this->app->settings();
        [$to, $bcc] = self::recipients((string) $element['obsah']['prijemce'], (string) ($element['obsah']['skryta_kopie'] ?? ''), $siteSettings->get('site_email'));
        if ($to === []) {
            return; // the enquiry is saved in the administration even without an e-mail
        }
        $url = rtrim($siteSettings->get('site_url') !== '' ? $siteSettings->get('site_url') : $this->app->request->origin(), '/');
        // what it was about comes first (2.12): the reader knows the service or product before the message
        // 3.46.2: every uploaded file as a download link (Core\FileLink – signed, 30 days, it needs signing in with Enquiries),
        // never attached; the hidden copies (Bcc) go as separate messages without the links
        $files = [];
        foreach ($data as $index => $d) {
            if (isset($d[2]) && $d[2] !== '') {
                $files[] = ['label' => (string) $d[0], 'name' => (string) preg_replace('/ \([^)]*\)$/', '', (string) $d[1]), 'url' => \Kaleta\Core\FileLink::url($this->app, 'enquiries', $idp, (int) $index)];
            }
        }
        $body = fn (string $links): string => ($about !== '' ? t('Topic') . ":\n" . $about . "\n\n" : '')
            . implode("\n\n", array_map(fn (array $d): string => $d[0] . ":\n" . $d[1], $data))
            . ($links !== '' ? "\n\n" . $links : '')
            . ($campaign !== '' ? "\n\n" . t('Campaign') . ":\n" . self::campaignText($campaign) : '')
            . "\n\n—\n" . t('Enquiry in the administration: %s', $url . $this->app->url('admin.php?module=enquiries&action=detail&id=' . $idp));
        $headers = $email !== '' ? ['Reply-To' => $email] : [];
        // 4.1.8: the labels in the company's language; the fields and what was typed stay as the visitor saw them
        [$subject, $base, $text, $copy] = self::forCompany($this->app, fn (): array => [...self::notificationSubject((string) $element['obsah']['nazev'], $siteSettings->get('site_name'), $email, $data),
            $body(\Kaleta\Core\FileLink::text($files)), $body('')]);
        // 3.50 L8: a queued copy carries the fields and the links – it expires with the links and never goes into a backup;
        // L2: after the first failed delivery the other copies are queued without a try
        $expires = time() + \Kaleta\Core\FileLink::DAYS * 86400;
        $ok = Mail::send($siteSettings, implode(', ', $to), $subject, $text, '', $headers, true, $base, [], $expires); // the log keeps the base only
        foreach ($bcc as $address) {
            $ok = Mail::send($siteSettings, $address, $subject, $copy, '', $headers, true, $base, [], $expires, $ok); // each hidden recipient alone – nobody sees the others
        }
    }

    /**
     * The subject of a form notification and the one the mail log keeps (3.32, R2): "<form>: <site>" (mail filters rely
     * on it) and – in the e-mail only – who wrote it: the name, else the company; never the visitor's e-mail address, and
     * no suffix when neither is known. The log (ka_posta.predmet, the mail.failed event) keeps "<form>: <site>".
     *
     * @param list<array{0: string, 1: string, 2?: string}> $data the form fields as stored
     * @return array{0: string, 1: string} [subject, logged subject]
     */
    public static function notificationSubject(string $form, string $site, string $email, array $data): array
    {
        $people = \Kaleta\Core\RecordTitle::enquiryPeople(['email' => $email, 'data' => $data]);
        $who = $people['name'] !== '' ? $people['name'] : $people['company'];
        $who = str_contains($who, '@') ? '' : $who; // an address typed into the name field is still an address
        $who = mb_strlen($who) > 80 ? rtrim(mb_substr($who, 0, 79)) . '…' : $who;
        $base = t('%s: %s', $form, $site);

        return [$base . ($who !== '' ? ' – ' . $who : ''), $base];
    }

    /**
     * Where notification e-mails with the person's details went (3.46.2, for find_personal_data and erase_personal_data):
     * one line per form of the found enquiries – their notification always carries every field – and of the found
     * applications, whose notification carried the details only while "full details" was on (review L7: the state at the
     * time is not stored, so they "may have been sent"); with the recipients the published form names now (3.50 L7: said so). Copies in those
     * mailboxes are outside Kaleta; the erasure cannot reach them. Empty when nothing was found.
     *
     * @param array<string, mixed> $found Core\PersonalData::find()
     * @return list<string>
     */
    public static function notificationCopies(App $app, array $found): array
    {
        $db = $app->db();
        $forms = []; // "kind|source|element" => [kind, source, element, the form's name]
        $enquiries = array_map('intval', array_column((array) ($found['enquiries'] ?? []), 'idp'));
        foreach (array_chunk($enquiries, 500) as $chunk) {
            foreach ($db->all('SELECT zdroj, prvek, formular FROM {poptavky} WHERE idp IN (' . implode(',', $chunk) . ')') as $r) {
                $forms['e|' . $r['zdroj'] . '|' . $r['prvek']] = ['e', (string) $r['zdroj'], (string) $r['prvek'], (string) $r['formular']];
            }
        }
        $applications = array_map('intval', array_column((array) ($found['applications'] ?? []), 'id'));
        foreach (array_chunk($applications, 500) as $chunk) {
            foreach ($db->all('SELECT source, element, form FROM {applications} WHERE id IN (' . implode(',', $chunk) . ')') as $r) {
                $forms['a|' . $r['source'] . '|' . $r['element']] = ['a', (string) $r['source'], (string) $r['element'], (string) $r['form']];
            }
        }
        $out = [];
        foreach ($forms as [$kind, $source, $element, $name]) {
            $form = self::findElement($db, $source, $element, 'formular');
            [$to, $bcc] = $form === null ? [[], []] : self::recipients((string) ($form['obsah']['prijemce'] ?? ''), (string) ($form['obsah']['skryta_kopie'] ?? ''), $app->settings()->get('site_email'));
            // 3.50 L7: the recipients the form has now (who got the e-mails then is not stored); no claim when it has none
            $who = implode(', ', [...$to, ...$bcc]);
            $out[] = match (true) {
                $who === '' => t('The form “%s” has no recipients now – where its notification e-mails went before is not recorded; copies in mailboxes are outside Kaleta.', $name),
                $kind === 'e' => t('Notification e-mails with the details from the form “%s” were sent to its recipients (now: %s) – copies in their mailboxes are outside Kaleta.', $name, $who),
                default => t('Notification e-mails about applications from the form “%s” went to its recipients (now: %s) and may have carried the details (when the full details were switched on) – copies in their mailboxes are outside Kaleta.', $name, $who),
            };
        }

        return $out;
    }

    /**
     * Who gets the notification (3.15.2): the visible recipients (they see each other, reply to all reaches them) and the
     * hidden ones (Bcc), each list separated by commas, semicolons or spaces, at most 5 addresses. Invalid addresses are
     * skipped; no valid visible one = the site e-mail; without the site e-mail the hidden ones become the visible ones.
     *
     * @return array{0: list<string>, 1: list<string>} [To, Bcc]
     */
    public static function recipients(string $visible, string $hidden, string $siteEmail): array
    {
        $list = function (string $field): array {
            $valid = [];
            foreach (array_diff(self::splitRecipients($field), self::invalidRecipients($field)) as $address) {
                $valid[strtolower($address)] ??= $address;
            }

            return $valid;
        };
        $to = $list($visible);
        if ($to === [] && Mail::addresses($siteEmail) !== []) {
            $to[strtolower($siteEmail)] = $siteEmail;
        }
        $bcc = array_diff_key($list($hidden), $to); // a visible recipient does not get a second copy
        if ($to === []) {
            [$to, $bcc] = [$bcc, []];
        }

        return [array_slice(array_values($to), 0, 5), array_slice(array_values($bcc), 0, 5)];
    }

    /** @return list<string> the parts of a recipient field, separated by commas, semicolons or spaces */
    private static function splitRecipients(string $field): array
    {
        return preg_split('/[\s,;]+/', $field, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * The parts of a recipient field that are no e-mail address, so recipients() skips them (4.0.1, Builder\Check).
     *
     * @return list<string>
     */
    public static function invalidRecipients(string $field): array
    {
        return array_values(array_unique(array_filter(self::splitRecipients($field), static fn (string $part): bool => Mail::addresses($part) === [])));
    }
}
