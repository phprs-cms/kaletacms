<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Core\ChangeLog;
use Kaleta\Admin\Module;
use Kaleta\Core\App;
use Kaleta\Core\Assignment;
use Kaleta\Core\Auth;
use Kaleta\Core\Response;
use Kaleta\Core\ApplicationRetention;
use Kaleta\Core\ApplicationReplies;
use Kaleta\Core\ApplicationFiles;

/**
 * Job applications (3.34, Core\Applications): the list and the detail of the applications that the job pages and the
 * forms with the Purpose "job application" send – apart from Enquiries, for the people an administrator chooses. The
 * section is never a default of a level (GRANTED_EXPLICITLY): after the update only administrators open it, and the list
 * tells them so until somebody else has it (the ready-made role HR in Roles). Nothing here ever changes the public site
 * (Kernel::SITE_NEUTRAL_MODULES).
 *
 *  - list: tabs by status with their counts (open = not decided, the default; waiting = new without a reply for more
 *    than a week; every status; all), the position, the responsible person ("Mine", nobody, a person), "kept for future
 *    openings" and a word (name, e-mail, text); the number, received, name, position, status, responsible person and the
 *    day it will be deleted; paging; with selected: a status, a responsible person, delete (administrators).
 *  - bulk: the selected applications at once.
 *  - detail: the fields, the CVs (Download), the status (rejected asks for a reason), the responsible person, the consent
 *    for future openings (withdraw), the day it will be deleted, the replies sent, the status history, the team's notes
 *    and tasks (target application:N), Delete.
 *  - attachment: the decrypted CV as a download (application/octet-stream, nosniff) – one change-log line each.
 *  - status, assign, consent, delete: the changes (Core\Applications writes the change log of status and assign).
 *  - handling (3.47 U64): the status, its reason and the responsible person in one Save of the detail's side panel.
 *  - settings, settings_save (3.34 B, administrators): the retention, the pool period, the notification and Claude
 *    switches, the reply templates per language, who may open the section.
 *  - search_json (3.34 B): the command palette finds applications by number, name or position.
 *  - move, move_run (3.34 B, administrators): enquiries of a chosen form to applications and back, in batches.
 *  - reply (3.34 B): an e-mail to the applicant from a template (received, invitation, rejection – Settings tab) or not,
 *    with the sender's signature, moving the status with it.
 *
 * The polished screens of part B build on these actions: reply with templates, bulk actions, the settings tab and the
 * move from enquiries by form.
 *
 * 3.40 (applications II, design B15 "Release B2"):
 *  - bulk "reject_reply": Reject and send the rejection template to each selected applicant (ApplicationReplies::rejectWithTemplate).
 *  - board: one position's applications in a column per status, each card moves with its own form (status, the reason of
 *    a rejection) – keyboard and phone friendly without a script; status returns there (return=board).
 *  - pool: the talent pool – applications kept for future openings, the soonest to lapse first, with the renewal e-mail.
 *  - stats: twelve months of counts from ka_application_counts (Core\ApplicationCounts) – never a person.
 *  - settings: also the optional webhook of new applications (webhook_applications, https only).
 *
 * 4.0.8: interviews (Admin\InterviewActions) – the panel on the detail, planning, the e-mail with the calendar file and
 * the calendar of the tab Interviews; the status Invited to interview. Whatever sets rejected or hired says when an
 * interview is still planned (Core\Interviews::stillPlannedText) – it is never cancelled by itself.
 */
final class Applications extends Module
{
    use \Kaleta\Admin\CommentActions;
    use \Kaleta\Admin\TaskActions;
    use \Kaleta\Admin\InterviewActions;

    public const string IDENT = \Kaleta\Core\Applications::SECTION;
    public const string NAME = 'Applications';
    public const string GROUP = 'Workspace';
    public const string ICON = 'uzivatele';
    public const string EXTENSION = \Kaleta\Core\Applications::EXTENSION;
    public const bool GRANTED_EXPLICITLY = true;

    /** Rows per page of the list. */
    public const int PAGE = 50;

    /** 4.0.9: Move to Interview clicked on an old page (Interviews::advanceOffered no longer offers that interview). */
    public const string ADVANCE_STALE = 'The application or its interviews changed meanwhile – the status stays as it was. Check them again.';

    /** The tabs of the list: the status filter => label ('' = all). */
    public const array TABS = ['open' => 'Open', 'waiting' => 'Waiting', 'new' => 'New', 'reviewed' => 'Reviewed', 'invited' => 'Invited', 'interview' => 'Interview', 'offer' => 'Offer', 'hired' => 'Hired', 'rejected' => 'Rejected', '' => 'All'];

    /** New applications (the number next to the menu item). */
    public static function badge(App $app): int
    {
        return \Kaleta\Core\Applications::newCount($app->db());
    }

    /**
     * The form fields of the listed applications as one line of text each (id => text) – while searching, the list shows the
     * place in them that matched (3.52, A8, mark_snippet); without a search nothing is read.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function formTexts(string $search, array $ids): array
    {
        if (trim($search) === '' || $ids === []) {
            return [];
        }
        $texts = [];
        foreach ($this->db->pairs('SELECT id, data FROM {applications} WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')') as $id => $data) {
            $fields = json_decode((string) $data, true);
            $values = is_array($fields) ? array_map(fn ($f): string => is_array($f) && is_scalar($f[1] ?? null) ? trim((string) $f[1]) : '', $fields) : [];
            $texts[(int) $id] = implode(' · ', array_filter($values, fn (string $v): bool => $v !== ''));
        }

        return $texts;
    }

    protected function actionList(): Response
    {
        $me = $this->app->auth()->id();
        $query = ['status' => $this->request->has('status') ? $this->request->get('status') : 'open', 'job' => $this->request->get('job'),
            'assignee' => $this->request->get('assignee') === 'me' ? (string) $me : $this->request->get('assignee'), 'pool' => $this->request->get('pool'), 'search' => $this->request->get('search')];
        $page = max(1, $this->request->getInt('page', 1));
        $result = \Kaleta\Core\Applications::list($this->app, $query, $page, self::PAGE);
        if ($result['rows'] === [] && $page > 1 && $result['total'] > 0) { // 3.52: past the end = the last page
            $page = (int) ceil($result['total'] / self::PAGE);
            $result = \Kaleta\Core\Applications::list($this->app, $query, $page, self::PAGE);
        }
        $assignees = array_values(array_filter(array_column($result['rows'], 'assignee_id')));

        return $this->view('list', 'Applications', ['result' => $result, 'page' => $page, 'pages' => max(1, (int) ceil($result['total'] / self::PAGE)),
            'snippets' => $this->formTexts($result['filter']['search'], array_column($result['rows'], 'id')),
            'counts' => \Kaleta\Core\Applications::counts($this->db), 'jobs' => \Kaleta\Core\Applications::byJob($this->db), 'people' => Assignment::candidates($this->db, 'application'),
            'names' => Assignment::labels($this->db, $assignees), 'me' => $me,
            // B-2: until somebody besides the administrators has the section, the administrators are told to choose
            'nobody' => $this->app->auth()->isAdmin() && $this->db->value('SELECT 1 FROM {uzivatele_prava} p JOIN {uzivatele} u ON u.idu = p.fk_id_user WHERE p.ident_modulu = ? AND u.admin <> ? AND u.blokovat = 0 LIMIT 1',
                [\Kaleta\Core\Applications::SECTION, Auth::ADMIN]) === null,
            'admin' => $this->app->auth()->isAdmin(), 'awaiting' => ApplicationRetention::awaitingConfirmation($this->app)]);
    }

    /**
     * The selected applications at once (3.34 B): a status (rejected with its reason), a responsible person, or – for
     * administrators only – deletion for good (HR rejects; the retention deletes).
     */
    protected function actionBulk(): Response
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $this->request->postList('ids')), fn (int $id): bool => $id > 0)));
        if (!$this->request->isPost() || $ids === []) {
            return $this->back('Select at least one application.', '', [], 'chyba');
        }
        $me = $this->app->auth()->id();
        $do = $this->request->post('do');
        if ($do === 'delete') {
            if (!$this->app->auth()->isAdmin()) {
                return $this->error('Only an administrator can delete applications – reject them instead; the retention deletes them.', 403);
            }

            $deleted = \Kaleta\Core\Applications::delete($this->app, $ids, true, $held);

            return $this->back(t('Applications deleted, with their CVs, notes and tasks: %d.', $deleted) . self::heldText($held), '', [], $held !== [] ? 'chyba' : 'ok');
        }
        if ($do === 'reject_reply') {
            // 3.40: each applicant gets the rejection template in their language, with the sender's signature
            try {
                $r = ApplicationReplies::rejectWithTemplate($this->app, $ids, $this->request->post('reply_reason'));
            } catch (\DomainException $e) {
                return $this->back($e->getMessage(), '', [], 'chyba');
            }

            return $this->back(t('Rejected with the rejection template: %d sent, %d waiting in the mail queue.', $r['sent'], $r['queued'])
                . ($r['no_email'] > 0 ? ' ' . t('%d had no e-mail address – rejected without a reply.', $r['no_email']) : '')
                . ($r['skipped'] > 0 ? ' ' . t('%d were already rejected or hired – left unchanged, nothing was sent to them.', $r['skipped']) : '')
                . self::withInterview($this->db, $ids), '', [], $r['queued'] > 0 ? 'chyba' : 'ok');
        }
        $changed = 0;
        foreach ($ids as $id) {
            try {
                $changed += (int) match ($do) {
                    'status' => \Kaleta\Core\Applications::setStatus($this->app, $id, $this->request->post('status'), $this->request->post('reject_reason'), $me),
                    'assign' => \Kaleta\Core\Applications::assign($this->app, $id, $this->request->postInt('assignee_id'), $me),
                    default => false,
                };
            } catch (\DomainException) {
                continue; // an application deleted meanwhile, or an unknown status – the others still change
            }
        }

        return $this->back(t('Applications changed: %d.', $changed) . ($do === 'status' && in_array($this->request->post('status'), \Kaleta\Core\Applications::DECIDED, true) ? self::withInterview($this->db, $ids) : ''));
    }

    protected function actionDetail(): Response
    {
        $a = \Kaleta\Core\Applications::get($this->app, $this->request->getInt('id'));
        if ($a === null) {
            return $this->error('The application does not exist.', 404);
        }
        $target = \Kaleta\Core\Applications::target($a['id']);
        $people = Assignment::candidates($this->db, 'application', (int) $a['assignee_id']);
        // 3.34 B: the reply – a refused one comes back as written, a chosen template fills the form (?template=…, no script)
        $draft = $this->app->session->get('application_reply_draft');
        $this->app->session->set('application_reply_draft', null);
        $template = $this->request->get('template');
        $reply = is_array($draft) && (int) ($draft['id'] ?? 0) === $a['id'] ? ['subject' => (string) $draft['subject'], 'text' => (string) $draft['text'], 'template' => (string) ($draft['template'] ?? '')]
            : (isset(ApplicationReplies::TEMPLATES[$template]) ? ApplicationReplies::compose($this->app->settings(), $a, $template) + ['template' => $template] : ['subject' => '', 'text' => '', 'template' => '']);
        $user = $this->app->auth()->user() ?? [];

        return $this->view('detail', self::personTitle($a), ['a' => $a, 'people' => $people,
            'names' => Assignment::labels($this->db, array_values(array_filter([$a['assignee_id'], ...array_column($a['history'], 'by')]))),
            'deletesOn' => ApplicationRetention::deletionDate($a, $this->app->settings()->int('applications_months')),
            'thread' => $this->commentThread($target, ['id' => $a['id']]), 'tasks' => $this->taskPanel($target, ['id' => $a['id']]),
            'others' => \Kaleta\Core\Applications::others($this->db, $a['id'], is_string($a['email_norm'] ?? null) ? $a['email_norm'] : null, $this->app->settings()->int('applications_months')), // 3.34 B: other applications from this address
            'othersCount' => \Kaleta\Core\Applications::othersCount($this->db, $a['id'], is_string($a['email_norm'] ?? null) ? $a['email_norm'] : null),
            'me' => $this->app->auth()->id(), 'admin' => $this->app->auth()->isAdmin(),
            'reply' => $reply, 'replies' => \Kaleta\Core\EnquiryReply::history($this->db, ['replies' => (string) json_encode($a['replies'])]), 'replyBlocked' => \Kaleta\Core\EnquiryReply::unavailable($this->app->settings()), 'replyTo' => (string) ($user['email'] ?? ''),
            'hasSignature' => $user !== [] && \Kaleta\Core\EnquiryReply::signature($this->app, $user) !== null,
            'interviews' => $this->interviewPanel($a)]);
    }

    /**
     * What a message adds after applications were set to rejected or hired (4.0.8): an interview is still planned – one
     * application names the date, more say how many; '' = none. The interview is never cancelled by itself.
     *
     * @param list<int> $ids
     */
    private static function withInterview(\Kaleta\Core\Db $db, array $ids): string
    {
        $text = \Kaleta\Core\Interviews::stillPlannedText($db, $ids);

        return $text !== '' ? ' ' . $text : '';
    }

    /**
     * The person an application is about, as the page title and the heading of the detail (3.47 U64): the name, else the
     * e-mail, else "Application #N". Pure.
     *
     * @param array<string, mixed> $a Core\Applications::get
     */
    public static function personTitle(array $a): string
    {
        $name = trim((string) ($a['name'] ?? ''));
        $email = trim((string) ($a['email'] ?? ''));

        return $name !== '' ? $name : ($email !== '' ? $email : t('Application #%s', (string) (int) ($a['id'] ?? 0)));
    }

    /**
     * Handling (3.47 U64): the one Save of the side panel – the status with the reason of a rejection and the responsible
     * person in one request. Each part changes only when it differs (Core\Applications::setStatus, Core\Applications::assign write their own change
     * log); "status" and "assign" stay for the board and older forms. 3.47 review F3: the form carries what it showed
     * (was_status, was_reject_reason, was_assignee_id) and only the part the person changed on the page is written – a
     * colleague's move on the board or new responsible person meanwhile is never reverted by the untouched field.
     */
    protected function actionHandling(): Response
    {
        $id = $this->request->postInt('id');
        if (!$this->request->isPost()) {
            return $this->back('', 'detail', ['id' => $id]);
        }
        $me = $this->app->auth()->id();
        $statusValue = $this->request->post('status');
        $reasonValue = $this->request->post('reject_reason');
        $shown = $this->request->hasPost('was_status');
        $statusTouched = !$shown || self::statusTouched($statusValue, $reasonValue, $this->request->post('was_status'), $this->request->post('was_reject_reason'));
        $personTouched = !$shown || $this->request->postInt('assignee_id') !== $this->request->postInt('was_assignee_id');
        try {
            $status = $statusTouched && \Kaleta\Core\Applications::setStatus($this->app, $id, $statusValue, $reasonValue, $me);
            $person = $personTouched && \Kaleta\Core\Applications::assign($this->app, $id, $this->request->postInt('assignee_id'), $me);
        } catch (\DomainException $e) {
            return $this->back($e->getMessage(), 'detail', ['id' => $id], 'chyba');
        }

        $planned = $status && in_array($statusValue, \Kaleta\Core\Applications::DECIDED, true) ? self::withInterview($this->db, [$id]) : '';

        return $this->back($status || $person ? t('Saved.') . $planned : '', 'detail', ['id' => $id], $planned !== '' ? 'info' : 'ok');
    }

    /**
     * Whether the Handling form's status part differs from what the page showed (3.47 review F3): another status, or another
     * reason of a rejection. Pure.
     */
    public static function statusTouched(string $status, string $reason, string $wasStatus, string $wasReason): bool
    {
        return $status !== $wasStatus || ($status === 'rejected' && $reason !== $wasReason);
    }

    /**
     * A reply to the applicant (3.34 B, Core\ApplicationReplies::reply): the text as written – from a template or not –, the
     * signature, and the status it moves the application to. What a refused reply carried is shown again.
     */
    protected function actionReply(): Response
    {
        $id = $this->request->postInt('id');
        if (!$this->request->isPost()) {
            return $this->back('', 'detail', ['id' => $id]);
        }
        $setStatus = $this->request->post('status'); // '' = keep it (a new one becomes reviewed)
        try {
            $result = ApplicationReplies::reply($this->app, $id, $this->request->post('subject'), $this->request->post('text'), $setStatus !== '' ? $setStatus : null, $this->request->post('reject_reason'));
        } catch (\DomainException $e) {
            $this->app->session->set('application_reply_draft', ['id' => $id, 'subject' => mb_substr($this->request->post('subject'), 0, \Kaleta\Core\EnquiryReply::MAX_SUBJECT),
                'text' => mb_substr($this->request->post('text'), 0, \Kaleta\Core\EnquiryReply::MAX_TEXT), 'template' => mb_substr($this->request->post('template'), 0, 20)]);

            return $this->back($e->getMessage(), 'detail', ['id' => $id], 'chyba');
        }
        $planned = in_array($setStatus, \Kaleta\Core\Applications::DECIDED, true) ? self::withInterview($this->db, [$id]) : '';
        if ($result['status'] === 'sent') {
            return $this->back(t('The reply was sent to %s.', $result['to']) . $planned, 'detail', ['id' => $id], $planned !== '' ? 'info' : 'ok');
        }

        return $this->back(t('The reply could not be sent right now (%s). It waits in the mail queue and the site tries again in a few minutes – the history below shows when it goes out.', $result['error']) . $planned, 'detail', ['id' => $id], 'chyba');
    }

    /** The CV, decrypted in memory and sent as a download – never inline, never cached; one change-log line. */
    protected function actionAttachment(): Response
    {
        $id = $this->request->getInt('id');
        $index = $this->request->getInt('index');
        // 3.46.2: the link of a notification e-mail – signed and valid for 30 days; the sign-in and the section still apply
        if (($refusal = $this->fileLinkRefusal($id, $index, $this->url('detail', ['id' => $id]))) !== null) {
            return $refusal;
        }
        if (($confirmation = $this->downloadConfirmation()) !== null) { // 3.50 L11
            return $confirmation;
        }
        $info = ApplicationFiles::attachmentInfo($this->app, $id, $index);
        if ($info !== null && !\Kaleta\Core\SealedFiles::roomFor($info['size'])) { // a message, never a fatal error (as Internal files)
            return $this->error('The file is too large to open with the memory this server allows a request (memory_limit). Ask your hosting to raise it.', 503);
        }
        $file = ApplicationFiles::attachment($this->app, $id, $index);
        if ($file === null) {
            return $this->error('The attachment no longer exists.', 404);
        }
        ChangeLog::write($this->app, \Kaleta\Core\Applications::SECTION, 'attachment', t('CV downloaded (file %d), application #%s', $index + 1, (string) $id)
            . ($this->request->get('sig') !== '' ? ' ' . t('(the link from the notification e-mail)') : ''));

        return new Response($file['content'], 200, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
            'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($this->request->get('sig') !== '' // 3.46.2: a neutral name for a download from an e-mail link
                ? \Kaleta\Core\FileLink::neutralName('application', $id, $index, $file['name']) : ($file['name'] !== '' ? $file['name'] : 'attachment'))]);
    }

    /**
     * A new status. 3.40: a card of the board returns to the board of its position. 3.47 (U65): format=json answers the drag
     * and the keyboard of the board – {ok, status, zprava}, or {ok: false, chyba} with 400 (as Pipeline::actionMove).
     */
    protected function actionStatus(): Response
    {
        $id = $this->request->postInt('id');
        $json = $this->request->post('format') === 'json';
        if (!$this->request->isPost()) {
            return $this->back();
        }
        $board = $this->request->post('return') === 'board' ? ['job' => self::boardJob($this->request->post('job'))] : null;
        $status = $this->request->post('status');
        // 4.0.9 Move to Interview on a past interview: the button names the interview it was offered on; when the page is old
        // (a colleague decided the application, or planned another round) the click changes nothing
        $advance = $this->request->postInt('advance');
        if ($advance > 0 && \Kaleta\Core\Interviews::advanceOffered((string) $this->db->value('SELECT status FROM {applications} WHERE id = ?', [$id]),
            \Kaleta\Core\Interviews::of($this->db, $id), \Kaleta\Core\Clock::now()) !== $advance) {
            return $this->back(self::ADVANCE_STALE, 'detail', ['id' => $id], 'chyba');
        }
        try {
            $changed = \Kaleta\Core\Applications::setStatus($this->app, $id, $status, $this->request->post('reject_reason'), $this->app->auth()->id());
        } catch (\DomainException $e) {
            if ($json) {
                return Response::json(['ok' => false, 'chyba' => $e->getMessage()], 400);
            }

            return $board !== null ? $this->boardBack($e->getMessage(), $board['job'], $id, 'chyba') : $this->back($e->getMessage(), 'detail', ['id' => $id], 'chyba');
        }
        $planned = $changed && in_array($status, \Kaleta\Core\Applications::DECIDED, true) ? self::withInterview($this->db, [$id]) : '';
        if ($json) {
            return Response::json(['ok' => true, 'status' => $status, 'zprava' => t('Application #%d: %s.', $id, t(\Kaleta\Core\Applications::STATUS_LABELS[$status] ?? '')) . $planned]);
        }
        if ($board !== null) {
            return $this->boardBack($changed ? t('Application #%d: %s.', $id, t(\Kaleta\Core\Applications::STATUS_LABELS[$this->request->post('status')] ?? '')) . $planned : '', $board['job'], $id, $planned !== '' ? 'info' : 'ok');
        }

        return $this->back($changed ? t('The status was changed.') . $planned : '', 'detail', ['id' => $id], $planned !== '' ? 'info' : 'ok');
    }

    protected function actionAssign(): Response
    {
        $id = $this->request->postInt('id');
        if (!$this->request->isPost()) {
            return $this->back();
        }
        try {
            $changed = \Kaleta\Core\Applications::assign($this->app, $id, $this->request->postInt('assignee_id'), $this->app->auth()->id());
        } catch (\DomainException $e) {
            return $this->back($e->getMessage(), '', [], 'chyba');
        }

        return $this->back($changed ? 'The responsible person was saved.' : '', 'detail', ['id' => $id]);
    }

    /** The applicant withdrew the consent for future openings: the normal retention applies. */
    protected function actionConsent(): Response
    {
        $id = $this->request->postInt('id');

        return $this->request->isPost() && \Kaleta\Core\Applications::withdrawConsent($this->app, $id)
            ? $this->back('The consent was withdrawn – the application follows the normal retention.', 'detail', ['id' => $id]) : $this->back('', 'detail', ['id' => $id]);
    }

    /** Deleting for good is an administrator's (3.34 B): HR rejects an application, the retention deletes it. */
    protected function actionDelete(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        if (!$this->app->auth()->isAdmin()) {
            return $this->error('Only an administrator can delete applications – reject them instead; the retention deletes them.', 403);
        }

        if (\Kaleta\Core\Applications::delete($this->app, [$this->request->postInt('id')], true, $held) > 0) {
            return $this->back('The application was deleted, with its CVs, notes and tasks.');
        }

        return $held !== [] ? $this->back(ltrim(self::heldText($held)), 'detail', ['id' => $this->request->postInt('id')], 'chyba') : $this->back();
    }

    /**
     * What a delete kept (3.34 second review N7): applications whose CV list cannot be opened and whose files cannot be located.
     *
     * @param list<int> $held
     */
    private static function heldText(array $held): string
    {
        return $held === [] ? '' : ' ' . t('%d application(s) were not deleted: their CV list cannot be opened (encryption key) and their files cannot be located. Put the vault_key line back into config.php, then delete again.', count($held));
    }

    /**
     * The command palette (Ctrl K, 3.34 B): applications by number, name or position – only for people with the section
     * (the palette asks only when the module is theirs); never by e-mail or the fields.
     */
    protected function actionSearchJson(): Response
    {
        $q = $this->searchWord();
        if ($q === '') {
            return Response::json(['applications' => []]);
        }
        $number = preg_match('/^#?(\d{1,9})$/D', $q, $m) === 1 ? (int) $m[1] : 0;
        [$sql, $words] = \Kaleta\Core\Db::likeWords(['name', 'job_title'], $q); // 3.52 (A1): any word order, diacritics do not matter
        $rows = $this->db->all('SELECT id, name, job_title, status FROM {applications} WHERE (id = ? OR ' . $sql . ') ORDER BY id = ? DESC, id DESC LIMIT 6', [$number, ...$words, $number]);

        return Response::json(['applications' => array_map(fn (array $r): array => ['name' => (string) $r['name'] !== '' ? (string) $r['name'] : t('Application #%s', (string) $r['id']),
            'note' => implode(' · ', array_filter(['#' . (int) $r['id'], (string) $r['job_title'], t(\Kaleta\Core\Applications::STATUS_LABELS[(string) $r['status']] ?? (string) $r['status'])])),
            'url' => $this->url('detail', ['id' => (int) $r['id']])], $rows)]);
    }

    /** The position of the board: as the list's filter, or 'all' (3.47 U65 – the board only; filter() is also MCP's). */
    private static function boardJob(string $job): string
    {
        return trim($job) === 'all' ? 'all' : \Kaleta\Core\Applications::filter(['job' => $job])['job'];
    }

    /** Back to the board of a position, at the card that moved (3.40). */
    private function boardBack(string $message, string $job, int $id, string $type = 'ok'): Response
    {
        if ($message !== '') {
            $this->app->session->flash($type, $message);
        }

        return Response::redirect($this->url('board', $job !== '' ? ['job' => $job] : []) . '#application-' . $id);
    }

    /**
     * The board of one position (3.40): a column per status; without a chosen position the one with the most open
     * applications. Every card moves with its own form (no script needed); on a phone the columns stack.
     */
    protected function actionBoard(): Response
    {
        $jobs = \Kaleta\Core\Applications::byJob($this->db);
        $job = self::boardJob($this->request->get('job'));
        if ($job === '' && $jobs !== []) {
            $job = $jobs[0]['job_item_id'] !== null ? (string) $jobs[0]['job_item_id'] : 'none';
        }
        $board = $job !== '' ? \Kaleta\Core\Applications::board($this->db, $job, \Kaleta\Core\Clock::today()) : ['columns' => array_fill_keys(\Kaleta\Core\Applications::STATUSES, []), 'more' => array_fill_keys(\Kaleta\Core\Applications::STATUSES, 0)];
        $assignees = $cardIds = [];
        foreach ($board['columns'] as $cards) {
            $assignees = [...$assignees, ...array_filter(array_column($cards, 'assignee_id'))];
            $cardIds = [...$cardIds, ...array_column($cards, 'id')];
        }
        $title = $job === 'all' ? t('All positions') : '';
        foreach ($jobs as $j) {
            if (($j['job_item_id'] !== null ? (string) $j['job_item_id'] : 'none') === $job) {
                $title = $j['job_item_id'] !== null ? ($j['job_title'] !== '' ? $j['job_title'] : '#' . $j['job_item_id']) : t('No position');
            }
        }

        return $this->view('board', 'Applications', ['jobs' => $jobs, 'job' => $job, 'title' => $title, 'board' => $board, 'names' => Assignment::labels($this->db, array_values(array_unique($assignees))),
            'upcoming' => \Kaleta\Core\Interviews::upcomingFor($this->db, $cardIds), // 4.0.8: the next interview on the card
            'admin' => $this->app->auth()->isAdmin()]);
    }

    /** The talent pool (3.40, B8): the applications kept for future openings, the soonest to lapse first. */
    protected function actionPool(): Response
    {
        $page = max(1, $this->request->getInt('page', 1));
        $result = \Kaleta\Core\TalentPool::list($this->db, \Kaleta\Core\Clock::today(), $page, self::PAGE);

        return $this->view('pool', 'Applications', ['result' => $result, 'page' => $page, 'pages' => max(1, (int) ceil($result['total'] / self::PAGE)),
            'months' => max(1, $this->app->settings()->int('applications_pool_months')), 'admin' => $this->app->auth()->isAdmin()]);
    }

    /** The statistics (3.40, B10): twelve months of counts per month and per position – never a person. */
    protected function actionStats(): Response
    {
        $today = \Kaleta\Core\Clock::today();

        return $this->view('stats', 'Applications', ['months' => \Kaleta\Core\ApplicationCounts::lastMonths($this->db, $today), 'positions' => \Kaleta\Core\ApplicationCounts::byPosition($this->db, $today),
            'admin' => $this->app->auth()->isAdmin()]);
    }

    /* ---------- settings (3.34 B, administrators) ---------- */

    /**
     * The settings tab: the retention, the pool period, the notification switch, the Claude switch, the reply templates per
     * language and who may open the section. Administrators only (Admin\Kernel: the section is site-neutral).
     */
    protected function actionSettings(): Response
    {
        if (!$this->app->auth()->isAdmin()) {
            return $this->error('Only an administrator can change the settings of applications.', 403);
        }
        $s = $this->app->settings();
        $templates = [];
        foreach (self::siteLanguages($s) as $code => $_) {
            foreach (ApplicationReplies::TEMPLATES as $key => $_t) {
                $templates[$code][$key] = ApplicationReplies::template($s, $key, $code);
            }
        }
        $suggestion = \Kaleta\Core\Jobs::suggestedRetention($s->get('company_country'), $s->get('site_language'));
        $admins = array_flip(array_map('intval', array_column($this->db->all('SELECT idu FROM {uzivatele} WHERE admin = ? AND blokovat = 0', [Auth::ADMIN]), 'idu')));
        $candidates = Assignment::candidates($this->db, 'application');

        return $this->view('settings', 'Applications', [
            'values' => ['months' => $s->int('applications_months'), 'pool' => max(1, $s->int('applications_pool_months')), 'full' => $s->bool('applications_notify_full'), 'claude' => $s->bool('applications_claude'),
                'webhook' => $s->get(\Kaleta\Core\TalentPool::WEBHOOK_SETTING)],
            'languages' => self::siteLanguages($s), 'templates' => $templates,
            'people' => array_map(fn (int $id, string $name): array => ['id' => $id, 'name' => $name, 'admin' => isset($admins[$id])], array_keys($candidates), $candidates),
            'practice' => $suggestion !== null ? t('Usual practice in %s: %d months – check with your lawyer.', $suggestion[0], $suggestion[1]) : null,
            'awaiting' => ApplicationRetention::awaitingConfirmation($this->app), 'confirmed' => ApplicationRetention::unconfirmed($this->app)['count'] === 0, 'unsealed' => ApplicationFiles::unsealedCount($this->app)]);
    }

    protected function actionSettingsSave(): Response
    {
        if (!$this->app->auth()->isAdmin()) {
            return $this->error('Only an administrator can change the settings of applications.', 403);
        }
        if (!$this->request->isPost()) {
            return $this->back('', 'settings');
        }
        $s = $this->app->settings();
        $webhook = trim($this->request->post('webhook_applications'));
        if ($webhook !== '' && (stripos($webhook, 'https://') !== 0 || filter_var($webhook, FILTER_VALIDATE_URL) === false || mb_strlen($webhook) > 500)) {
            return $this->back('The webhook address must start with https:// – nothing was saved.', 'settings', [], 'chyba');
        }
        $s->set(\Kaleta\Core\TalentPool::WEBHOOK_SETTING, $webhook); // 3.40: the number and the position only
        $full = $this->request->postBool('applications_notify_full');
        if ($full !== $s->bool('applications_notify_full')) { // 3.46.2: the change log says when the details started or stopped leaving the site
            ChangeLog::write($this->app, \Kaleta\Core\Applications::SECTION, 'settings', $full ? t('The notification e-mail carries the applicant’s full details') : t('The notification e-mail carries the position and the links only'));
        }
        $s->set('applications_notify_full', $full ? '1' : '0');
        $s->set('applications_claude', $this->request->postBool('applications_claude') ? '1' : '0');
        $posted = [];
        foreach (self::siteLanguages($s) as $code => $_) {
            foreach (ApplicationReplies::TEMPLATES as $key => $_t) {
                $posted[$code][$key] = ['subject' => $this->request->post('tpl_' . $code . '_' . $key . '_subject'), 'text' => $this->request->post('tpl_' . $code . '_' . $key . '_text')];
            }
        }
        $s->set('application_templates', self::templatesToStore($s, $posted));
        ApplicationRetention::confirmRetention($this->app); // 3.34 review H1: an administrator saw the retention – N8: the applications there now follow it
        ChangeLog::write($this->app, \Kaleta\Core\Applications::SECTION, 'settings', '');

        return $this->back('The settings of applications were saved.', 'settings');
    }

    /**
     * The templates as stored: per language of the site and template, only a text that differs from the built-in one (an
     * empty text = the built-in one again).
     *
     * @param array<string, array<string, array{subject: string, text: string}>> $posted code => key => the fields tpl_<code>_<key>_subject|text
     */
    private static function templatesToStore(\Kaleta\Core\Settings $s, array $posted): string
    {
        $out = [];
        foreach (self::siteLanguages($s) as $code => $_) {
            foreach (ApplicationReplies::TEMPLATES as $key => [$subject, $text]) {
                $row = $posted[$code][$key] ?? null;
                if ($row === null || trim($row['text']) === '') {
                    continue;
                }
                $mine = ['subject' => trim($row['subject']), 'text' => trim(str_replace("\r\n", "\n", $row['text']))];
                $builtIn = \Kaleta\Core\Language::runWith($code, fn (): array => ['subject' => t($subject), 'text' => t($text)]);
                if ($mine !== $builtIn) {
                    $out[$code][$key] = $mine;
                }
            }
        }

        return $out === [] ? '' : (string) json_encode(ApplicationReplies::storedTemplates((string) json_encode($out)), JSON_UNESCAPED_UNICODE);
    }

    /**
     * The languages of the site: code => name, the default language first.
     *
     * @return array<string, string>
     */
    private static function siteLanguages(\Kaleta\Core\Settings $s): array
    {
        $out = [];
        foreach ([\Kaleta\Core\Language::defaults($s), ...\Kaleta\Core\Language::additional($s)] as $code) {
            $out[$code] = \Kaleta\Core\Language::AVAILABLE[$code][0] ?? $code;
        }

        return $out;
    }

    /* ---------- move by form (3.34 B, administrators) ---------- */

    /**
     * The forms of the enquiries (those that look like applications first) with Move to Applications, and the forms of the
     * applications with Move back to Enquiries – for a career form that is not on a job's item page (Core\ApplicationMove).
     */
    protected function actionMove(): Response
    {
        if (!$this->app->auth()->isAdmin()) {
            return $this->error('Only an administrator can move enquiries to applications.', 403);
        }

        // 3.34 second review N3: the way back is confirmed on a review of the chosen form – how many move, how many stay and why
        $back = $this->request->has('back') ? \Kaleta\Core\ApplicationMove::parseKey($this->request->get('back')) : null;
        $review = $back === null ? null : ['key' => \Kaleta\Core\ApplicationMove::key($back['form'], $back['source'])] + $back
            + ['preview' => \Kaleta\Core\ApplicationMove::backPreview($this->app, $back['form'], $back['source'], false),
                'all' => \Kaleta\Core\ApplicationMove::backPreview($this->app, $back['form'], $back['source'], true)];

        return $this->view('move', 'Applications', ['enquiryForms' => \Kaleta\Core\ApplicationMove::enquiryForms($this->db),
            'applicationForms' => \Kaleta\Core\ApplicationMove::applicationForms($this->db), 'batch' => \Kaleta\Core\ApplicationMove::BATCH,
            'review' => $review !== null && $review['preview']['total'] > 0 ? $review : null]);
    }

    /** One batch of the chosen form, either way; safe to run again – it says how many are left. */
    protected function actionMoveRun(): Response
    {
        if (!$this->app->auth()->isAdmin()) {
            return $this->error('Only an administrator can move enquiries to applications.', 403);
        }
        $form = \Kaleta\Core\ApplicationMove::parseKey($this->request->post('form'));
        if (!$this->request->isPost() || $form === null) {
            return $this->back('Choose a form.', 'move', [], 'chyba');
        }
        try {
            return $this->moveBatch($form);
        } catch (\DomainException $e) {
            return $this->back($e->getMessage(), 'move', [], 'chyba'); // N4: another move or the encryption of CVs is running
        }
    }

    /**
     * One batch of a move (actionMoveRun).
     *
     * @param array{form: string, source: string} $form
     */
    private function moveBatch(array $form): Response
    {
        if ($this->request->post('direction') === 'back') {
            if (!$this->request->postBool('confirmed')) {
                // N3: never without the review of what moves and what stays
                return $this->back('', 'move', ['back' => \Kaleta\Core\ApplicationMove::key($form['form'], $form['source'])]);
            }
            $result = \Kaleta\Core\ApplicationMove::toEnquiries($this->app, $form['form'], $form['source'], $this->request->postBool('include_kept'));

            return $this->back(t('Moved back to Enquiries: %d. Left of this form: %d.', $result['moved'], $result['left'])
                . ($result['skipped'] > 0 ? ' ' . t('%d application(s) stay here: their CVs could not be opened or written back (encryption key, disk) – nothing of them was moved or deleted.', $result['skipped']) : '')
                . ($result['expired'] > 0 ? ' ' . t('%d stay here because the retention of enquiries would delete them at once.', $result['expired']) : '')
                . ($result['kept'] > 0 ? ' ' . t('%d stay here because they are hired or kept for future openings.', $result['kept']) : '')
                . ($result['interviews'] > 0 ? ' ' . t('%d stay here because an interview with them is planned – cancel it on the application first.', $result['interviews']) : ''),
                'move', [], $result['skipped'] > 0 ? 'chyba' : 'ok');
        }
        $result = \Kaleta\Core\ApplicationMove::toApplications($this->app, $form['form'], $form['source']);

        return $this->back(t('Moved to Applications: %d. Left of this form: %d.', $result['moved'], $result['left'])
            . ($result['deals'] !== [] ? ' ' . t('Deals that lost their link to the enquiry: %s.', '#' . implode(', #', $result['deals'])) : '')
            . ($result['contacts_deleted'] > 0 ? ' ' . t('Customer records made only by these enquiries were deleted: %d.', $result['contacts_deleted']) : ''), 'move');
    }

    /* ---------- comments and tasks (Admin\CommentActions, Admin\TaskActions) ---------- */

    /** The application a note or task form is about ("id"); its change-log rows say "application" – never the applicant. A note or task counts as activity. */
    protected function commentTarget(): ?array
    {
        $id = $this->request->postInt('id');
        if ($this->db->value('SELECT 1 FROM {applications} WHERE id = ?', [$id]) === null) {
            return null;
        }
        \Kaleta\Core\Applications::touch($this->db, $id);

        return ['target' => \Kaleta\Core\Applications::target($id), 'back' => ['detail', ['id' => $id]], 'title' => 'application'];
    }

    protected function taskTarget(): ?array
    {
        $record = $this->commentTarget();

        return $record === null ? null : $record + ['review' => null];
    }
}
