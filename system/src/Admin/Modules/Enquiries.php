<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\Module;
use Kaleta\Core\EnquiryFiles;
use Kaleta\Core\EnquiryVisibility;
use Kaleta\Core\Response;

/**
 * Enquiries and messages from the site's forms (the Form element in the builder, Front\Forms). Status: 0 new, 1 read, 2 handled.
 * They contain personal data – they delete themselves after the set number of months and can be exported to CSV.
 */
final class Enquiries extends Module
{
    use \Kaleta\Admin\CommentActions; // 3.26: edit and delete a note, @mentions
    use \Kaleta\Admin\TaskActions; // 3.27: the enquiry's tasks and the follow-up buttons

    public const string IDENT = 'enquiries';
    public const string EXTENSION = 'poptavky';
    public const string NAME = 'Enquiries';
    public const string GROUP = 'Workspace';
    public const string ICON = 'poptavky';

    public const array STATUSES = [0 => 'new', 1 => 'read', 2 => 'resolved']; // 3.55: English dictionary keys (the Czech ones before)
    private const int PER_PAGE = 50;

    /** The tabs of the list: status in the address => name (an English dictionary key). */
    public const array TABS = ['' => 'Všechny', 'otevrene' => 'To do', 'unanswered' => 'Waiting for your answer', 'waiting' => 'Waiting for the customer', 'moje' => 'Mine', 'vyrizene' => 'Resolved'];

    /** 4.6.0: how many enquiries stand beside the open one, that one included. */
    public const int BESIDE = 25;

    /** The text columns a search of enquiries looks in, besides the form data (3.52, A2) – the admin list and MCP list_enquiries. */
    public const array SEARCH_COLUMNS = ['email', 'formular', 'poznamka', 'tema', 'stranka'];

    /** 3.15: new enquiries (not opened yet), as on the Dashboard – spam does not count, as the list does not show it. */
    public static function badge(\Kaleta\Core\App $app): int
    {
        return self::countNew($app->db(), $app->settings()); // 3.42 (Q16): the request's settings, not a second read of them
    }

    /** New enquiries as the list shows them (spam left out): the menu badge and the Dashboard. */
    public static function countNew(\Kaleta\Core\Db $db, ?\Kaleta\Core\Settings $settings = null): int
    {
        return (int) $db->value('SELECT COUNT(*) FROM {poptavky} WHERE stav = 0 AND ' . EnquiryVisibility::NOT_SPAM . EnquiryVisibility::stillMoving($db, $settings));
    }

    /**
     * The new enquiries of countNew() with the date of the one that has waited longest (4.2, the Dashboard).
     *
     * @return array{count: int, oldest: ?string}
     */
    public static function waiting(\Kaleta\Core\Db $db, ?\Kaleta\Core\Settings $settings = null, string $which = 'stav = 0'): array
    {
        $row = $db->one('SELECT COUNT(*) AS n, MIN(' . \Kaleta\Core\EnquiryWaiting::OUR_TURN_SINCE . ') AS oldest FROM {poptavky} WHERE ' . $which . ' AND ' . EnquiryVisibility::NOT_SPAM . EnquiryVisibility::stillMoving($db, $settings));

        return ['count' => (int) ($row['n'] ?? 0), 'oldest' => $row['oldest'] ?? null];
    }

    /**
     * 4.3.3: enquiries somebody opened that wait for our answer (MyWork::UNANSWERED), for no longer than 30 days – the list
     * status=unanswered and its row on the Dashboard. Not the new ones (they have their own row), nor those waiting for the
     * customer or without the person's data.
     */
    public static function unansweredCondition(): string
    {
        return 'stav = 1 AND ' . \Kaleta\Core\MyWork::UNANSWERED . " AND waiting_since IS NULL AND anonymizovano IS NULL AND " . \Kaleta\Core\EnquiryWaiting::OUR_TURN_SINCE . " >= '" . \Kaleta\Core\Clock::at('-' . \Kaleta\Core\MyWork::UNASSIGNED_DAYS . ' days') . "'";
    }

    /** visible() for the signed-in person (never a moved twin). */
    private function visibleHere(): string
    {
        return EnquiryVisibility::visible($this->db, $this->app->settings(), isset($this->kernel->modules()[\Kaleta\Core\Applications::SECTION]));
    }

    /** One enquiry the signed-in person may see and act on (visibleHere()), with the columns asked for; null otherwise. */
    private function findVisible(int $idp, string $columns): ?array
    {
        return $this->db->one('SELECT ' . $columns . ' FROM {poptavky} WHERE idp = ? AND ' . $this->visibleHere(), [$idp]);
    }

    /** 3.24: open enquiries (new or read) handled by the user, spam left out – and never a moved twin, which no list shows (4.5.0). */
    public static function countAssigned(\Kaleta\Core\Db $db, int $userId, ?\Kaleta\Core\Settings $settings = null): int
    {
        return $userId > 0 ? (int) $db->value('SELECT COUNT(*) FROM {poptavky} WHERE prirazeno = ? AND stav < 2 AND ' . EnquiryVisibility::NOT_SPAM . EnquiryVisibility::stillMoving($db, $settings), [$userId]) : 0;
    }

    /**
     * 4.5.0: the open enquiries this person handles, split as the Dashboard counts them – among the new ones, among those
     * waiting for our answer, and the rest, which only the Mine tab shows.
     *
     * @return array{new: int, unanswered: int, other: int}
     */
    public static function assignedParts(\Kaleta\Core\Db $db, \Kaleta\Core\Settings $settings, int $userId): array
    {
        $total = self::countAssigned($db, $userId, $settings);
        [$new, $unanswered] = $total === 0 ? [0, 0]
            : array_map(fn (string $which): int => self::waiting($db, $settings, 'prirazeno = ' . $userId . ' AND ' . $which)['count'], ['stav = 0', self::unansweredCondition()]);

        return ['new' => $new, 'unanswered' => $unanswered, 'other' => max(0, $total - $new - $unanswered)];
    }

    /**
     * 4.1.7: the number for a tel: link when the whole value of a form field reads as a phone number, '' otherwise. An enquiry
     * stores only labels and values, so dates, bank accounts and short numbers (a company number, a postcode) are told apart here.
     */
    public static function phoneLink(string $value): string
    {
        $value = trim($value);
        $number = preg_replace('/[^+\d]/', '', $value) ?? '';
        $digits = strlen(ltrim($number, '+'));
        if (preg_match('/^\+?[\d\s().\/-]{6,25}$/D', $value) !== 1 || $digits > 15 || $digits < (str_starts_with($value, '+') ? 6 : 9)
            || preg_match('~(?<!\d)\d{1,2}[./-]\s?\d{1,2}[./-]\s?\d{4}(?!\d)|(?<!\d)\d{4}-\d{1,2}-\d{1,2}(?!\d)|/\d{4}$~', $value) === 1) {
            return '';
        }

        return $number;
    }

    protected function actionList(): Response
    {
        // T1 (Q5): the retention of enquiries and applications runs in the daily clean-up job (Notifications::purgePersonalData), never on this GET
        [$filter, $kind, $search] = self::listFilter($this->request->get('status'), $this->request->get('category'), $this->request->get('search'));
        [$condition, $params, $order] = $this->listCondition($filter, $kind, $search);
        $whereParts = 'WHERE ' . $condition . ' AND ' . $this->visibleHere();
        $total = (int) $this->db->value('SELECT COUNT(*) FROM {poptavky} ' . $whereParts, $params);
        $pageNumber = $this->pageNumber($total, self::PER_PAGE); // 3.52: past the end = the last page
        $rows = $this->db->all('SELECT idp, datum, formular, stranka, tema, zdroj, email, stav, kategorie, priorita, data, prirazeno, anonymizovano, waiting_since FROM {poptavky} ' . $whereParts . ' ORDER BY ' . $order . ' LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($pageNumber - 1) * self::PER_PAGE), $params);
        $this->rememberFilter(['status' => $filter, 'category' => $kind, 'search' => $search, 'page' => $pageNumber > 1 ? $pageNumber : 0]);
        // 3.31: the deal each enquiry became – a small badge for whoever may open the Pipeline
        $deals = isset($this->kernel->modules()[Pipeline::IDENT]) ? \Kaleta\Core\Deals::forEnquiries($this->db, array_map('intval', array_column($rows, 'idp'))) : [];

        return $this->view('list', 'Enquiries', [
            'enquiries' => $rows,
            'deals' => $deals, 'stages' => $deals !== [] ? \Kaleta\Core\Deals::stages($this->app->settings()) : [],
            'total' => $total,
            'waiting' => (int) $this->db->value('SELECT COUNT(*) FROM {poptavky} WHERE ' . \Kaleta\Core\EnquiryWaiting::OPEN . ' AND ' . EnquiryVisibility::NOT_SPAM . ' AND ' . $this->visibleHere()), // 3.55: the tab's count
            'unanswered' => self::waiting($this->db, $this->app->settings(), self::unansweredCondition())['count'], // 4.3.3
            'filter' => $filter, 'kind' => $kind, 'spam' => (int) $this->db->value("SELECT COUNT(*) FROM {poptavky} WHERE kategorie = 'spam' AND " . $this->visibleHere()), 'search' => $search, 'pageNumber' => $pageNumber, 'perPage' => self::PER_PAGE,
            'users' => $this->db->pairs("SELECT idu, IF(jmeno = '', user, jmeno) FROM {uzivatele} WHERE blokovat = 0 ORDER BY " . $this->db->sortText("IF(jmeno = '', user, jmeno)")),
            'months' => $this->app->settings()->int('enquiries_months'),
            'expiry' => $this->app->settings()->get('enquiries_expiry') === 'anonymise' ? 'anonymise' : 'delete',
            'applicationMonths' => $this->app->settings()->int('job_applications_months'),
            'contactMonths' => \Kaleta\Core\Contacts::months($this->app->settings()), // 3.28
            'suggestion' => \Kaleta\Core\Jobs::suggestedRetention($this->app->settings()->get('company_country'), $this->app->settings()->get('site_language')),
        ]);
    }

    /** @return array{0: string, 1: string, 2: string} the tab, the kind and the search of the list; what the list does not know is empty */
    private static function listFilter(string $status, string $kind, string $search): array
    {
        return [isset(self::TABS[$status]) ? $status : '', $kind === '-' || isset(\Kaleta\Core\Triage::CATEGORIES[$kind]) ? $kind : '', mb_substr(trim($search), 0, 100)];
    }

    /**
     * Which enquiries the list shows and in which order – for the list and for the column beside an open enquiry (4.6.0).
     *
     * @param string $kind a key of Triage::CATEGORIES, '-' = not sorted yet, '' = all but spam
     * @return array{0: string, 1: list<string>, 2: string} the condition (never empty), its parameters and ORDER BY
     */
    private function listCondition(string $status, string $kind, string $search): array
    {
        // 3.55: To do is our move – an enquiry waiting for the customer has its own tab (Core\EnquiryWaiting), oldest wait first
        $conditions = match ($status) {
            'otevrene' => ['stav < 2 AND waiting_since IS NULL'],
            'waiting' => [\Kaleta\Core\EnquiryWaiting::OPEN],
            'unanswered' => [self::unansweredCondition()],
            'vyrizene' => ['stav = 2'],
            'moje' => ['prirazeno = ' . (int) $this->app->auth()->id()],
            default => [],
        };
        $params = [];
        // the kind from triage (2.12): spam stays out of the list unless asked for
        if ($kind === '-') {
            $conditions[] = "kategorie = ''";
        } elseif ($kind !== '') {
            $conditions[] = 'kategorie = ?';
            $params[] = $kind;
        } else {
            $conditions[] = EnquiryVisibility::NOT_SPAM;
        }
        if ($search !== '') {
            // 3.52 (A2): every word in the sender, the form, its topic and page, the note or the form data (JSON, as stored
            // since 2.x with the letters themselves and before with \uXXXX – Db::likeJson), without regard to diacritics
            [$sql, $words] = \Kaleta\Core\Db::likeWords(self::SEARCH_COLUMNS, $search, ['data']);
            $conditions[] = $sql;
            array_push($params, ...$words);
        }

        return [implode(' AND ', $conditions), $params,
            // 4.3.1: Mine shows first what the dashboard tile counts (countAssigned) – the open ones
            match ($status) { 'waiting' => 'waiting_since, idp', 'unanswered' => \Kaleta\Core\EnquiryWaiting::OUR_TURN_SINCE . ', idp', 'moje' => 'stav = 2, idp DESC', default => 'idp DESC' }];
    }

    /**
     * 4.6.0: the list beside an open enquiry – BESIDE rows around it, of the list the person came from (rememberedFilter()).
     * An enquiry that left the list since (it was read, answered or resolved) stands first and keeps its neighbours. One query.
     *
     * @return array{name: string, total: int, rows: list<array<string, mixed>>}
     */
    private function beside(int $idp): array
    {
        $filter = $this->rememberedFilter();
        [$status, $kind, $search] = self::listFilter((string) ($filter['status'] ?? ''), (string) ($filter['category'] ?? ''), (string) ($filter['search'] ?? ''));
        [$condition, $params, $order] = $this->listCondition($status, $kind, $search);
        $rows = $this->db->all('WITH around AS (SELECT idp, (' . $condition . ') AS listed, ROW_NUMBER() OVER (ORDER BY ' . $order . ') AS place FROM {poptavky} WHERE ((' . $condition . ') OR idp = ?) AND ' . $this->visibleHere() . '),
            spot AS (SELECT MAX(IF(idp = ?, place, 0)) AS place, COUNT(*) AS n, SUM(listed) AS total FROM around),
            near AS (SELECT a.idp, a.listed, a.place, s.total FROM spot s JOIN around a ON a.place + ' . intdiv(self::BESIDE, 2) . ' >= s.place OR a.place + ' . self::BESIDE . ' > s.n ORDER BY a.place LIMIT ' . self::BESIDE . ')
            SELECT p.idp, p.datum, p.formular, p.tema, p.zdroj, p.email, p.stav, p.data, p.anonymizovano, n.listed, n.total FROM near n JOIN {poptavky} p ON p.idp = n.idp ORDER BY n.place',
            [...$params, ...$params, $idp, $idp]);
        usort($rows, fn (array $a, array $b): int => (int) $a['listed'] <=> (int) $b['listed']); // only the open one can be out of the list
        $name = array_filter([$status !== '' ? t(self::TABS[$status]) : '', $kind === '-' ? t('Not sorted') : ($kind !== '' ? t(\Kaleta\Core\Triage::CATEGORIES[$kind]) : ''), $search !== '' ? '“' . $search . '”' : '']);

        return ['name' => $name !== [] ? implode(' · ', $name) : t('All enquiries'), 'total' => (int) ($rows[0]['total'] ?? 0), 'rows' => $rows];
    }

    protected function actionDetail(): Response
    {
        $p = $this->findVisible($this->request->getInt('id'), '*');
        if ($p === null) {
            return $this->error('The enquiry does not exist.', 404);
        }
        if ((int) $p['stav'] === 0) {
            $this->db->update('poptavky', ['stav' => 1], ['idp' => $p['idp']]);
            $p['stav'] = 1;
        }

        // 3.32 (U27): the page is titled by who and what (Core\RecordTitle), the number stays in the breadcrumb of the form
        return $this->view('detail', \Kaleta\Core\RecordTitle::enquiry($p), ['p' => $p, 'data' => json_decode((string) $p['data'], true) ?: [],
            'beside' => $this->beside((int) $p['idp']),
            'testimonials' => \Kaleta\Core\Testimonials::ofEnquiry($this->db, (int) $p['idp']),
            // 3.20 (C2): the form and the page the enquiry came from, as links into the builder and the page settings
            'origin' => \Kaleta\Admin\EnquiryOrigin::resolve($this->app, $p),
            // 3.22 (C10): the replies sent from here, and whether the site can send one (SMTP)
            'replies' => \Kaleta\Core\EnquiryReply::history($this->db, $p),
            // 3.25: the internal notes (Core\Comments); the detail shows them in the conversation – 3.26: with the deleted ones as
            // placeholders, the mentions as names, Edit and Delete, and "@" for the people who may open Enquiries
            'thread' => $thread = $this->commentThread(\Kaleta\Core\Comments::enquiry((int) $p['idp']), ['idp' => (int) $p['idp']]),
            'notes' => $thread['comments'],
            'replyBlocked' => \Kaleta\Core\EnquiryReply::unavailable($this->app->settings()),
            'replyTo' => (string) ($this->app->auth()->user()['email'] ?? ''),
            'hasSignature' => \Kaleta\Core\EnquiryReply::signature($this->app, $this->app->auth()->user() ?? []) !== null,
            'replyDraft' => $replyDraft = $this->takeReplyDraft((int) $p['idp']) ?? $this->savedReplyDraft($p),
            // 3.49 A: the saved replies (its language first), and the files to attach – ticked again after a refused reply
            'savedReplies' => \Kaleta\Core\SavedReplies::forEnquiry($this->db, $this->app->settings(), $p),
            'canEditSavedReplies' => $this->app->auth()->canPublish(),
            // 3.49 (A meets B): with the files linked to the enquiry's customer offered unticked
            'attachments' => \Kaleta\Admin\AttachmentBox::data($this->app, $replyDraft['files'] ?? [], ['module' => self::IDENT, 'action' => 'detail', 'id' => (int) $p['idp']],
                isset($p['contact_id']) ? [['contact', (int) $p['contact_id']]] : []),
            'users' => $this->listAssignees((int) $p['prirazeno']),
            // 3.27: the tasks about the enquiry, the follow-up buttons first at the top right after a reply
            'tasks' => $this->taskPanel(\Kaleta\Core\Comments::enquiry((int) $p['idp']), ['idp' => (int) $p['idp']], ['follow_up' => true, 'replied' => $this->takeFollowUp((int) $p['idp'])]),
            // 3.28: the customer of the enquiry (Customers), or "Link to a contact" for one from before 3.28
            'contactBox' => Contacts::box($this->app, $this->kernel->modules(), 'enquiry', (int) $p['idp'], isset($p['contact_id']) ? (int) $p['contact_id'] : null,
                ($p['anonymizovano'] ?? null) === null && \Kaleta\Core\PersonalData::normalise((string) $p['email']) !== null),
            // 3.31: the deal the enquiry became, or "Create deal" (for whoever may open the Pipeline)
            'dealBox' => Pipeline::enquiryBox($this->app, $this->kernel->modules(), (int) $p['idp']),
            // 3.38 B: its quotes and "New quote" from the basket (for whoever may open Quotes)
            'quoteBox' => Quotes::box($this->app, $this->kernel->modules(), 'enquiry', (int) $p['idp']),
            // 4.0.6: "Book an appointment" starts a booking with the enquiry's customer (for whoever may open Bookings)
            'bookUrl' => ($p['anonymizovano'] ?? null) === null && $p['kategorie'] !== 'spam' ? Bookings::newUrl($this->app, $this->kernel->modules(), 'enquiry', (int) $p['idp']) : null,
            // 3.34: "Move to Applications" for a person who may open both sections (a job application sent through a general form)
            'toApplication' => isset($this->kernel->modules()[\Kaleta\Core\Applications::SECTION])]);
    }

    /** 3.27: was a reply to this enquiry just sent (actionReply)? Once – the detail offers the follow-up at its top. */
    private function takeFollowUp(int $id): bool
    {
        $replied = (int) $this->app->session->get('task_follow_up') === $id;
        if ($replied) {
            $this->app->session->remove('task_follow_up');
        }

        return $replied;
    }

    /**
     * What a refused reply carried (the form shows it again once), for this enquiry only – 3.49 A: with the internal files
     * that were ticked. @return array{subject: string, text: string, files: list<int>}|null
     */
    private function takeReplyDraft(int $id): ?array
    {
        $draft = $this->app->session->get('enquiry_reply_draft');
        if (!is_array($draft)) {
            return null;
        }
        $this->app->session->remove('enquiry_reply_draft');

        return (int) ($draft['id'] ?? 0) === $id ? ['subject' => (string) ($draft['subject'] ?? ''), 'text' => (string) ($draft['text'] ?? ''),
            'files' => array_values(array_map('intval', is_array($draft['files'] ?? null) ? $draft['files'] : []))] : null;
    }

    /**
     * 3.49 A: the reply form prefilled from a saved reply – the no-script "Insert" (?saved_reply=<id>) – and the internal
     * files added with the no-script "Add" (?attach=1,2&attach_add=3). @param array<string, mixed> $p the enquiry
     * @return array{subject: string, text: string, files: list<int>}|null
     */
    private function savedReplyDraft(array $p): ?array
    {
        $files = array_slice(array_values(array_unique(array_filter(array_map('intval', [...explode(',', $this->request->get('attach')), $this->request->get('attach_add')]),
            fn (int $id): bool => $id > 0))), 0, \Kaleta\Core\ReplyAttachments::MAX_FILES);
        $saved = $this->request->getInt('saved_reply') > 0 ? \Kaleta\Core\SavedReplies::compose($this->app, $p, $this->request->getInt('saved_reply')) : null;
        if ($saved === null && $files === []) {
            return null;
        }

        return ['subject' => $saved['subject'] ?? \Kaleta\Core\EnquiryReply::subject($p),
            'text' => $saved['text'] ?? (\Kaleta\Core\EnquiryReply::decode($p['replies'] ?? null) === [] ? (string) ($p['navrh_odpovedi'] ?? '') : ''), 'files' => $files];
    }

    /**
     * Sends a reply to the enquiry's e-mail address (3.22, C10, Core\EnquiryReply) as the signed-in user: the site's sender,
     * Reply-To = the user's e-mail, their signature appended; logged on the enquiry. 3.55: "After sending" (after =
     * resolved | waiting | open) – resolved (the default), waiting for the customer's answer, or still open; keep_open=1
     * without after still means open (forms and scripts from before 3.55).
     */
    protected function actionReply(): Response
    {
        $id = $this->request->postInt('id');
        if (!$this->request->isPost()) {
            return $this->back('', 'detail', ['id' => $id]);
        }
        // 3.49 A: the files a person chose – internal files they may open and uploads (never over MCP, D6)
        $internal = array_slice(array_map('intval', $this->request->postList('internal_files')), 0, 20);
        $uploads = $this->request->fileList('files');
        try {
            $files = $internal !== [] || $uploads !== [] ? \Kaleta\Core\ReplyAttachments::collect($this->app, $internal, $uploads) : [];
            $after = $this->request->post('after');
            $after = in_array($after, ['resolved', 'waiting', 'open'], true) ? $after : ($this->request->postBool('keep_open') ? 'open' : 'resolved');
            $result = \Kaleta\Core\EnquiryReply::send($this->app, $id, $this->request->post('subject'), $this->request->post('text'), $after === 'resolved', 'admin', $files, $after === 'waiting');
        } catch (\DomainException $e) {
            // what was written is not lost: the form shows it again, with the internal files ticked; uploads are chosen again
            $this->app->session->set('enquiry_reply_draft', ['id' => $id, 'subject' => mb_substr($this->request->post('subject'), 0, \Kaleta\Core\EnquiryReply::MAX_SUBJECT), 'text' => mb_substr($this->request->post('text'), 0, \Kaleta\Core\EnquiryReply::MAX_TEXT),
                'files' => $internal]);

            return $this->back(t($e->getMessage()) . ($uploads !== [] ? ' ' . t('Choose the uploaded files again.') : ''), 'detail', ['id' => $id], 'chyba');
        }
        // 3.32 (R4): a follow-up chosen in the reply form is added at once (the signed-in person's own task, as the buttons do);
        // otherwise the detail offers "Follow up if they do not answer" first (3.27)
        $followUp = $this->replyFollowUp($id, $this->request->post('follow_up'));
        if ($followUp === null) {
            $this->app->session->set('task_follow_up', $id);
        }
        $added = $followUp !== null ? ' ' . t('A follow-up for %s is in My work.', format_date($followUp, true)) : '';
        if ($result['status'] === 'sent') {
            return $this->back(t($result['resolved'] ? 'The reply was sent to %s and the enquiry is resolved.' : ($result['waiting'] ? 'The reply was sent to %s and the enquiry waits for the customer.' : 'The reply was sent to %s.'), $result['to']) . $added, 'detail', ['id' => $id]);
        }
        // 3.55: a reply still in the mail queue never marks the enquiry as waiting for the customer
        $notWaiting = $after === 'waiting' ? ' ' . t('Not marked as waiting yet: the e-mail waits in the mail queue.') : '';

        return $this->back(t('The reply could not be sent right now (%s). It waits in the mail queue and the site tries again in a few minutes – the history below shows when it goes out.', $result['error']) . $notWaiting . $added, 'detail', ['id' => $id], 'chyba');
    }

    /**
     * The follow-up chosen in the reply form (3.32, R4; a key of Admin\TaskPanel::FOLLOW_UP, '' = none): the signed-in
     * person's own task "Follow up: <form>" about the enquiry – the same task as the follow-up buttons (never the customer's
     * name or text in the title: its reminder is e-mailed). Returns its due moment, or null when none was chosen or it failed.
     */
    private function replyFollowUp(int $idp, string $choice): ?string
    {
        $days = \Kaleta\Admin\TaskPanel::FOLLOW_UP[$choice] ?? null;
        $form = $days !== null ? $this->db->value('SELECT formular FROM {poptavky} WHERE idp = ?', [$idp]) : null;
        if ($days === null || $form === null) {
            return null;
        }
        $me = $this->app->auth()->id();
        try {
            $task = \Kaleta\Core\Tasks::create($this->app, ['title' => \Kaleta\Admin\TaskPanel::followUpTitle((string) $form), 'target' => \Kaleta\Core\Comments::enquiry($idp),
                'assignee_id' => $me, 'due_at' => '+' . $days . ' days'], $me);
        } catch (\DomainException) {
            return null; // the reply went out; the buttons on the detail still offer the follow-up
        }
        \Kaleta\Core\ChangeLog::write($this->app, self::IDENT, 'task follow-up added', '#' . $idp . ' (task #' . $task . ')');

        return \Kaleta\Core\Tasks::find($this->db, $task)['due_at'] ?? null;
    }

    /**
     * Who can handle an enquiry: active administrators and users with the permission for Enquiries (not e.g. a news author,
     * who does not see them). An already assigned user stays in the list even if they lost the permission in the meantime –
     * saving the note does not silently remove them.
     *
     * @return array<int, string>
     */
    private function listAssignees(int $assignee = 0): array
    {
        return \Kaleta\Core\Assignment::candidates($this->db, 'enquiry', $assignee); // 3.24: one rule for enquiries, pages and items
    }

    /**
     * 3.49 A: one saved reply filled for an enquiry – the reply form's script asks for it when a saved reply is chosen.
     * GET, read-only, no-store; only for an enquiry the person may see.
     */
    protected function actionSavedReplyJson(): Response
    {
        $p = $this->findVisible($this->request->getInt('enquiry'), 'idp, email, formular, stranka, tema, data, anonymizovano, contact_id');
        $reply = $p !== null ? \Kaleta\Core\SavedReplies::compose($this->app, $p, $this->request->getInt('id')) : null;

        return $reply === null ? Response::json(['error' => t('The saved reply does not exist.')], 404, Response::NO_STORE) : Response::json($reply, 200, Response::NO_STORE);
    }

    /**
     * 3.49 A: the saved replies of the firm – a tab per language version of the site, each reply one <details> with its
     * name, subject and text (administrators and editors; Auth::canPublish).
     */
    protected function actionSavedReplies(): Response
    {
        if (!$this->app->auth()->canPublish()) {
            return $this->error('Only administrators and editors change saved replies.', 403);
        }
        $languages = $this->savedReplyLanguages();
        $language = $this->request->get('language');
        $language = isset($languages[$language]) ? $language : '';

        return $this->view('saved_replies', 'Saved replies', ['languages' => $languages, 'language' => $language, 'replies' => \Kaleta\Core\SavedReplies::all($this->db)[$language] ?? [],
            'draft' => $this->takeSavedRepliesDraft($language)]);
    }

    /** 3.49 A: saves the saved replies of one language (they replace the ones it had; Core\SavedReplies::save). */
    protected function actionSavedRepliesSave(): Response
    {
        if (!$this->app->auth()->canPublish()) {
            return $this->error('Only administrators and editors change saved replies.', 403);
        }
        $language = $this->request->post('language');
        if (!$this->request->isPost()) {
            return $this->back('', 'saved_replies');
        }
        $rows = [];
        foreach (array_slice($this->request->postRows('replies'), 0, \Kaleta\Core\SavedReplies::MAX_PER_LANGUAGE + 5) as $r) {
            $rows[] = ['id' => (int) ($r['id'] ?? 0), 'name' => $r['name'] ?? '', 'subject' => $r['subject'] ?? '', 'text' => $r['text'] ?? '', 'remove' => ($r['remove'] ?? '') !== ''];
        }
        $saved = \Kaleta\Core\SavedReplies::save($this->app, $language, $rows);
        $params = $language !== '' ? ['language' => $language] : [];
        if (is_string($saved)) {
            $this->app->session->set('saved_replies_draft', ['language' => $language, 'rows' => $rows]);

            return $this->back($saved, 'saved_replies', $params, 'chyba');
        }
        \Kaleta\Core\ChangeLog::write($this->app, self::IDENT, 'saved replies', ($language !== '' ? $language : \Kaleta\Core\Language::defaults($this->app->settings())) . ': ' . count($saved));

        return $this->back(t('Saved replies: %d.', count($saved)), 'saved_replies', $params);
    }

    /** The language versions of the site as code => name: '' (the default language) first. @return array<string, string> */
    private function savedReplyLanguages(): array
    {
        $s = $this->app->settings();
        $out = ['' => \Kaleta\Core\Language::AVAILABLE[\Kaleta\Core\Language::defaults($s)][0] ?? \Kaleta\Core\Language::defaults($s)];
        foreach (\Kaleta\Core\Language::additional($s) as $code) {
            $out[$code] = \Kaleta\Core\Language::AVAILABLE[$code][0] ?? $code;
        }
        // review C5: a language switched off since keeps its tab while it has saved replies – to change or remove them
        foreach (array_keys(\Kaleta\Core\SavedReplies::all($this->db)) as $code) {
            if (!in_array($code, \Kaleta\Core\SavedReplies::activeLanguages($s), true)) {
                $out[$code] = t('%s (switched off)', \Kaleta\Core\Language::AVAILABLE[$code][0] ?? $code);
            }
        }

        return $out;
    }

    /** The rows a refused save carried, shown again once. @return list<array<string, mixed>>|null */
    private function takeSavedRepliesDraft(string $language): ?array
    {
        $draft = $this->app->session->get('saved_replies_draft');
        if (!is_array($draft)) {
            return null;
        }
        $this->app->session->remove('saved_replies_draft');

        return ($draft['language'] ?? null) === $language && is_array($draft['rows'] ?? null) ? array_values($draft['rows']) : null;
    }

    /** Asks the customer of an enquiry for a testimonial (2.12, Core\Testimonials): the link by e-mail, or only to copy. */
    protected function actionTestimonial(): Response
    {
        $id = $this->request->postInt('id');
        if (!$this->request->isPost()) {
            return $this->back();
        }
        try {
            $result = \Kaleta\Core\Testimonials::request($this->app, $id, $this->request->postBool('poslat'));
        } catch (\DomainException $e) {
            return $this->back($e->getMessage(), 'detail', ['id' => $id], 'chyba');
        }

        if (isset($result['reason'])) { // 3.51: asked to e-mail it, but the customer rule or the register says no – the link to pass on
            return $this->back(t(\Kaleta\Core\Testimonials::REASONS[$result['reason']]) . ' ' . t('The link to send yourself: %s', $result['link']), 'detail', ['id' => $id], 'chyba');
        }

        // 3.51 review: queued = the mail server did not answer, the mail queue tries it later (RETRY_DELAYS, about half a day) –
        // it is not to be sent by hand as well; when the queue gives up, the enquiry may be asked again (Testimonials::settle)
        return $this->back(t(isset($result['queued']) ? 'The mail server did not answer – the mail queue keeps trying for about half a day; if the e-mail never gets through, the customer can be asked again. The link: %s'
            : ($result['sent'] ? 'The request was sent. The link: %s' : 'The link to send yourself: %s'), $result['link']), 'detail', ['id' => $id]);
    }

    /**
     * A person's triage (2.12): the kind, the priority and the drafted reply – Claude and the assistant never overwrite it.
     * 3.37 (U26): the detail's one Handling form posts here with who handles the enquiry and its summary too; then the triage
     * is saved only when one of its fields changed, so choosing a person keeps "Sorted by Claude" true.
     */
    protected function actionTriage(): Response
    {
        $id = $this->request->postInt('id');
        $found = $this->request->isPost() ? $this->findVisible($id, 'prirazeno, kategorie, priorita, navrh_odpovedi') : null;
        if ($found !== null) {
            $user = $this->app->auth()->user();
            $clean = \Kaleta\Core\Triage::clean($this->request->post('kategorie'), $this->request->postInt('priorita'), $this->request->post('navrh_odpovedi'));
            $handling = $this->request->hasPost('poznamka');
            if (!$handling || self::triageChanged($found, $clean)) {
                \Kaleta\Core\Triage::save($this->db, $id, $clean, (string) ($user['jmeno'] ?? '') !== '' ? (string) ($user['jmeno'] ?? '') : (string) ($user['user'] ?? 'admin'));
            }
            if ($handling) {
                $this->saveHandling($id, $found);
            }
        }

        return $this->back('Saved.', 'detail', ['id' => $id]);
    }

    /**
     * 3.37: does a triage posted with the Handling form change what is stored? A field left empty (null) changes nothing, as
     * in Core\Triage::save. @param array<string, mixed> $stored @param array{kategorie: ?string, priorita: ?int, navrh_odpovedi: ?string} $clean
     */
    public static function triageChanged(array $stored, array $clean): bool
    {
        return ($clean['kategorie'] !== null && $clean['kategorie'] !== (string) ($stored['kategorie'] ?? ''))
            || ($clean['priorita'] !== null && $clean['priorita'] !== (int) ($stored['priorita'] ?? 0))
            || ($clean['navrh_odpovedi'] !== null && $clean['navrh_odpovedi'] !== (string) ($stored['navrh_odpovedi'] ?? ''));
    }

    /**
     * Who handles the enquiry and its summary (the one editable note it had before 3.25): from the Handling form (3.37,
     * actionTriage) or a form posting poznamka to actionNote. @param array<string, mixed> $found the row with prirazeno
     */
    private function saveHandling(int $idp, array $found): void
    {
        $who = $this->request->postInt('prirazeno');
        $before = $found['prirazeno'];
        $after = $who > 0 && isset($this->listAssignees((int) $before)[$who]) ? $who : null;
        $changed = $after !== ($before === null ? null : (int) $before);
        // 3.51 (N148): who changed the person is stamped only when it changes – a note saved again keeps the old assigner
        $this->db->update('poptavky', ['poznamka' => mb_substr(trim($this->request->post('poznamka')), 0, 5000), 'prirazeno' => $after]
            + ($changed ? ['assigned_by' => $this->app->auth()->id() > 0 ? $this->app->auth()->id() : null] : []), ['idp' => $idp]);
        if ($after !== null && $after !== ($before === null ? null : (int) $before)) {
            // 3.24: one e-mail to the new person handling it – never to oneself, never with the enquiry's content
            \Kaleta\Core\Assignment::notify($this->app, 'enquiry', $idp, $after, $this->app->auth()->id());
        }
    }

    /**
     * Two forms post here: the note composer of the conversation (add_note – appended as a new note, 3.25) and the form
     * with who handles the enquiry and its summary (poznamka – the one editable note it had before 3.25; since 3.37 the
     * detail sends it with the triage to actionTriage, this stays for any other form).
     */
    protected function actionNote(): Response
    {
        $idp = $this->request->postInt('idp');
        if ($this->request->isPost() && $this->request->hasPost('add_note')) {
            if ($this->findVisible($idp, 'idp') === null) {
                return $this->error('The enquiry does not exist.', 404);
            }
            try {
                // 3.26: the mentions checked and the people mentioned notified (Core\Comments::post)
                $note = \Kaleta\Core\Comments::post($this->app, \Kaleta\Core\Comments::enquiry($idp), $this->request->post('add_note'), $this->app->auth()->user() ?? []);
            } catch (\DomainException $e) {
                $this->app->session->set('comment_draft', ['target' => \Kaleta\Core\Comments::enquiry($idp), 'comment' => 0, 'text' => mb_substr($this->request->post('add_note'), 0, \Kaleta\Core\Comments::MAX_TEXT)]);

                return $this->back($e->getMessage(), 'detail', ['id' => $idp], 'chyba');
            }
            \Kaleta\Core\ChangeLog::write($this->app, self::IDENT, 'note added', '#' . $idp . ' (comment #' . $note['id'] . ')');
            $this->app->session->flash('ok', 'The note was added.');

            return Response::redirect($this->url('detail', ['id' => $idp]) . '#thread'); // 3.37 (U26): back to the conversation, not the top
        }
        if ($this->request->isPost() && $this->request->hasPost('poznamka')) {
            $found = $this->findVisible($idp, 'prirazeno');
            if ($found === null) {
                return $this->error('The enquiry does not exist.', 404);
            }
            $this->saveHandling($idp, $found);
        }

        return $this->back('The note has been saved.', 'detail', ['id' => $idp]);
    }

    /** 3.26: the enquiry whose notes a form edits or deletes (the composer posts to actionNote). */
    protected function commentTarget(): ?array
    {
        $enquiry = $this->db->one('SELECT idp, formular FROM {poptavky} WHERE idp = ? AND ' . $this->visibleHere(), [$this->request->postInt('idp')]); // N6

        return $enquiry === null ? null : ['target' => \Kaleta\Core\Comments::enquiry((int) $enquiry['idp']), 'back' => ['detail', ['id' => (int) $enquiry['idp']]], 'title' => (string) $enquiry['formular']];
    }

    /** 3.27: the enquiry a task form is about. */
    protected function taskTarget(): ?array
    {
        $record = $this->commentTarget();

        return $record === null ? null : $record + ['review' => null];
    }

    /** Form attachment for download (only for a signed-in user with access to enquiries). */
    protected function actionAttachment(): Response
    {
        // 3.46.2: the link of a notification e-mail – signed and valid for 30 days; the sign-in, the section and the record's
        // visibility still apply
        if (($refusal = $this->fileLinkRefusal($this->request->getInt('id'), $this->request->getInt('field'), $this->url('detail', ['id' => $this->request->getInt('id')]))) !== null) {
            return $refusal;
        }
        if (($confirmation = $this->downloadConfirmation()) !== null) { // 3.50 L11
            return $confirmation;
        }
        $p = $this->findVisible($this->request->getInt('id'), 'data');
        $item = ($p !== null ? (json_decode((string) $p['data'], true) ?: []) : [])[$this->request->getInt('field')] ?? null;
        $path = is_array($item) && preg_match('#^\d{4}/\d{2}/[a-f0-9]{24}\.[a-z0-9]{2,5}$#D', (string) ($item[2] ?? '')) ? KALETA_ROOT . '/storage/prilohy/' . $item[2] : null;
        // 3.34 second review N9: a CV sealed for Applications and then restored as an enquiry (a backup older than the move) opens
        // from its encrypted copy – the key of its header
        $content = $path !== null && is_file($path) ? (string) file_get_contents($path)
            : ($path !== null ? \Kaleta\Core\ApplicationFiles::openSealed($this->app->settings(), \Kaleta\Core\ApplicationFiles::FOLDER . '/' . \Kaleta\Core\ApplicationFiles::sealedTarget((string) $item[2]), null) : null);
        if ($path === null || $content === null) {
            return $this->error('The attachment no longer exists.', 404);
        }
        $displayName = preg_replace('/ \([^)]*\)$/', '', (string) $item[1]) ?: basename($path);
        // 3.46.2: every download is in the change log – who (the log's user), which enquiry, which field
        \Kaleta\Core\ChangeLog::write($this->app, 'enquiries', 'attachment', t('Attachment downloaded (field %d), enquiry #%s', $this->request->getInt('field') + 1, (string) $this->request->getInt('id'))
            . ($this->request->get('sig') !== '' ? ' ' . t('(the link from the notification e-mail)') : ''));

        return new Response($content, 200, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
            'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($this->request->get('sig') !== '' // 3.46.2: a neutral name for a download from an e-mail link
                ? \Kaleta\Core\FileLink::neutralName('enquiry', $this->request->getInt('id'), $this->request->getInt('field'), $path) : $displayName)]);
    }

    /** In bulk: mark as handled, or delete (including attachments). */
    protected function actionBulk(): Response
    {
        $ids = array_map('intval', $this->request->postList('oznacene'));
        if ($this->request->isPost() && $ids === []) {
            return $this->nothingSelected();
        }
        // N6: only the enquiries this person may see
        $ids = $ids === [] ? [] : array_map('intval', array_column($this->db->all('SELECT idp FROM {poptavky} WHERE idp IN (' . implode(',', $ids) . ') AND ' . $this->visibleHere()), 'idp'));
        if (!$this->request->isPost() || $ids === []) {
            \Kaleta\Core\ChangeLog::nothingChanged(); // 4.1.7 review: refused, also with a filter kept in the address
            return $this->back('', '', $this->rememberedFilter());
        }
        $v = implode(',', $ids);
        if ($this->request->post('provest') === 'smazat') {
            EnquiryFiles::deleteEnquiries($this->db, $ids);
            $this->logEach('delete', $ids);

            return $this->back(t('Enquiries deleted: %d.', count($ids)), '', $this->rememberedFilter());
        }
        $this->db->run('UPDATE {poptavky} SET stav = 2, waiting_since = NULL WHERE idp IN (' . $v . ')'); // 3.55: a resolved enquiry does not wait
        $this->logEach('bulk', $ids);

        return $this->back(t('Enquiries resolved: %d.', count($ids)), '', $this->rememberedFilter());
    }

    /**
     * 4.0.4: an action on the selected enquiries has a row in the change log for each of them, as in Pages and News –
     * Core\ReplyGivenUp reads there whether somebody decided about this very enquiry.
     *
     * @param list<int> $ids
     */
    private function logEach(string $action, array $ids): void
    {
        foreach ($ids as $idp) {
            \Kaleta\Core\ChangeLog::write($this->app, self::IDENT, $action, '#' . $idp);
        }
    }

    /**
     * The status of one enquiry the caller may see – from its detail, and (4.0.6) from the closed deal that came from it.
     *
     * @param array<string, mixed> $row idp and stav as they are now
     */
    public static function setStatus(\Kaleta\Core\Db $db, array $row, int $state): void
    {
        // 3.55: resolving ends the waiting for the customer; reopening does not bring it back (review: not even a date a
        // writer left on the resolved row), and a move back to new ends it too – a new enquiry never waits
        $ends = $state !== 1 || (int) $row['stav'] === 2;
        $db->update('poptavky', ['stav' => $state] + ($ends ? ['waiting_since' => null] : []), ['idp' => (int) $row['idp']]);
    }

    protected function actionStatus(): Response
    {
        $row = $this->request->isPost() ? $this->findVisible($this->request->postInt('idp'), 'idp, stav') : null;
        if ($row !== null) {
            $state = $this->request->postInt('stav');
            self::setStatus($this->db, $row, isset(self::STATUSES[$state]) ? $state : 1);
        }

        $message = $this->request->postInt('stav') === 2 ? 'The enquiry is resolved.' : 'The enquiry is open again.';

        return $row !== null && $this->request->post('from') === 'detail' // 4.6.0: from the open enquiry the person stays on it, as after a reply
            ? $this->back($message, 'detail', ['id' => (int) $row['idp']]) : $this->back($message, '', $this->rememberedFilter());
    }

    /**
     * 3.55: "Wait for the customer" (waiting=1 – replied from the worker's own mail program) and "Customer answered"
     * (waiting=0) on the detail (Core\EnquiryWaiting). The enquiry stays open either way.
     */
    protected function actionWaiting(): Response
    {
        $idp = $this->request->postInt('idp');
        if (!$this->request->isPost() || $this->findVisible($idp, 'idp') === null) {
            return $this->back('The enquiry does not exist.', '', [], 'chyba');
        }
        if ($this->request->postBool('waiting')) {
            try {
                \Kaleta\Core\EnquiryWaiting::set($this->app, $idp, (int) $this->app->auth()->id());
            } catch (\DomainException $e) {
                return $this->back($e->getMessage(), 'detail', ['id' => $idp], 'chyba');
            }
            \Kaleta\Core\ChangeLog::write($this->app, self::IDENT, 'waiting', '#' . $idp);

            return $this->back('The enquiry waits for the customer.', 'detail', ['id' => $idp]);
        }
        \Kaleta\Core\EnquiryWaiting::customerAnswered($this->db, $idp);
        \Kaleta\Core\ChangeLog::write($this->app, self::IDENT, 'customer answered', '#' . $idp);

        return $this->back('No longer waiting – the enquiry is back in To do.', 'detail', ['id' => $idp]);
    }

    /**
     * 3.34: "Move to Applications" on the detail – one enquiry that is really a job application goes to Applications
     * (Core\ApplicationMove, the steps of the move by form), for a person who may open both sections.
     */
    protected function actionToApplication(): Response
    {
        $idp = $this->request->postInt('idp');
        if (!$this->request->isPost() || !isset($this->kernel->modules()[\Kaleta\Core\Applications::SECTION])) {
            return $this->back('You cannot open Applications.', 'detail', ['id' => $idp], 'chyba');
        }
        try {
            $result = \Kaleta\Core\ApplicationMove::enquiryToApplication($this->app, $idp);
        } catch (\DomainException $e) {
            return $this->back($e->getMessage(), 'detail', ['id' => $idp], 'chyba'); // 3.34 second review N4: another move runs
        }
        if ($result === null) {
            return $this->back('The enquiry does not exist.', '', [], 'chyba');
        }
        $this->app->session->flash('ok', t('The enquiry was moved to Applications.')
            . ($result['deals'] !== [] ? ' ' . t('Deals that lost their link to the enquiry: %s.', '#' . implode(', #', $result['deals'])) : ''));

        return Response::redirect($this->app->url(\Kaleta\Core\Applications::adminPath($result['id'])));
    }

    protected function actionDelete(): Response
    {
        if ($this->request->isPost() && $this->findVisible($this->request->postInt('idp'), 'idp') !== null) {
            EnquiryFiles::deleteEnquiries($this->db, [$this->request->postInt('idp')]);
        }

        return $this->back('The enquiry was deleted.', '', $this->rememberedFilter());
    }

    /**
     * A personal data request (2.14, Core\PersonalData): everything the site keeps about one e-mail address, as a file for
     * the person or erased. Administrators only – it reaches subscribers and queues beyond the enquiries.
     */
    protected function actionPersonal(): Response
    {
        if (!$this->app->auth()->isAdmin()) {
            return $this->error('Only an administrator can handle personal data requests.', 403);
        }
        $email = \Kaleta\Core\PersonalData::normalise($this->request->isPost() ? $this->request->post('email') : '');
        $do = $this->request->isPost() ? $this->request->post('provest') : '';
        if ($email !== null && $do === 'export') {
            return new Response(\Kaleta\Core\PersonalData::export($this->app, $email), 200, ['Content-Type' => 'application/json; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="personal-data-' . date('Y-m-d') . '.json"']);
        }
        if ($email !== null && $do === 'erase') {
            if (!$this->request->postBool('potvrzeno')) {
                return $this->back('Tick that you want to erase the data.', 'personal', [], 'chyba');
            }
            $copies = \Kaleta\Front\Forms::notificationCopies($this->app, \Kaleta\Core\PersonalData::find($this->db, $email, $this->app)); // 3.46.2: before they go
            $result = \Kaleta\Core\PersonalData::erase($this->app, $email);
            $message = t('Erased: %d enquiries, %d subscriptions, %d e-mails in the queue, %d testimonial requests.', $result['erased']['enquiries'], $result['erased']['subscriber'], $result['erased']['mail'], $result['erased']['testimonials'])
                . (($result['erased']['applications'] ?? 0) > 0 ? ' ' . t('Job applications erased: %d.', $result['erased']['applications']) : '') // 3.34
                . (($result['erased']['applications_held'] ?? 0) > 0 ? ' ' . t('%d job application(s) were not erased: their CV list cannot be opened (encryption key) and their files cannot be located. Put the vault_key line back into config.php, then erase again.', $result['erased']['applications_held']) : '');
            if ($result['kept_testimonials'] !== []) {
                $message .= ' ' . t('A testimonial the person sent stays in References (items %s) – remove it there if they ask.', implode(', ', $result['kept_testimonials']));
            }
            if (in_array('internal files', array_column($result['kept'], 'what'), true)) {
                $message .= ' ' . t('Internal files linked to the person’s customer records stay (the links went) – check them by hand.'); // 3.49 B
            }
            if (\Kaleta\Core\PersonalData::registerKinds($this->db, $email) !== []) {
                $message .= ' ' . t('The address stays on the register of addresses we do not write to – as a one-way fingerprint only.'); // 3.51
            }
            $message .= ' ' . $result['backup_horizon']['text']; // 3.46 (N157)
            $message .= $copies !== [] ? ' ' . implode(' ', $copies) : '';

            return $this->back($message, 'personal');
        }
        if ($this->request->isPost() && $email === null) {
            return $this->back('Enter a valid e-mail address.', 'personal', [], 'chyba');
        }

        return $this->view('personal', t('Personal data request'), ['email' => $email ?? '', 'found' => $email !== null ? \Kaleta\Core\PersonalData::find($this->db, $email, $this->app) : null]);
    }

    /**
     * The settings of Enquiries (administrator only): the writing assistant. The retention periods are set in Settings →
     * Privacy and cookies (3.48 B).
     */
    protected function actionSettings(): Response
    {
        if ($this->request->isPost() && $this->app->auth()->isAdmin()) {
            $this->app->settings()->set('triage_assistant', $this->request->postBool('triage_assistant') ? '1' : '0');
        }

        return $this->back('Enquiry settings saved.');
    }

    /** All enquiries to CSV (UTF-8 with BOM, semicolon – opens directly in Excel). */
    protected function actionCsv(): Response
    {
        $rows = [];
        foreach ($this->db->all('SELECT * FROM {poptavky} WHERE ' . $this->visibleHere() . ' ORDER BY idp') as $p) {
            $content = implode("\n", array_map(fn (array $d): string => $d[0] . ': ' . $d[1], json_decode((string) $p['data'], true) ?: []));
            $rows[] = [(string) $p['idp'], (string) $p['datum'], (string) $p['formular'], t(self::STATUSES[(int) $p['stav']] ?? ''), (string) $p['email'], (string) $p['stranka'], \Kaleta\Front\Forms::campaignText((string) ($p['kampan'] ?? '')), $content];
        }
        $csv = \Kaleta\Core\Csv::build([t('Number'), t('Date'), t('Form'), t('Status'), t('Email'), t('Page'), t('Campaign'), t('Content')], $rows);
        \Kaleta\Core\ChangeLog::write($this->app, 'enquiries', 'export CSV', '');

        return Response::csv($csv, 'poptavky-' . date('Y-m-d') . '.csv');
    }

    /**
     * Enquiries older than the set number of months: deleted including attachments, or – with enquiries_expiry = anonymise
     * (2.14) – kept as rows without the person for statistics (Core\Privacy). Also called by the background cleanup (Core\Notifications).
     */
    public static function deleteExpired(\Kaleta\Core\Db $db, \Kaleta\Core\Settings $siteSettings): void
    {
        \Kaleta\Core\Comments::sweep($db); // 3.25: notes of an enquiry some other path deleted
        $months = \Kaleta\Core\Retention::effective($siteSettings, 'enquiries'); // 3.48 B
        if ($months <= 0) {
            return;
        }
        // 3.31 (D-W6): an enquiry of a deal, or of a customer with a deal, stays while the deal is open and for the retention
        // after it closed (Contacts::heldByDeals → Core\Deals::heldEnquiries)
        $before = \Kaleta\Core\Clock::monthsAgo($months);
        $anonymise = $siteSettings->get('enquiries_expiry') === 'anonymise';
        // N6: never a moved twin
        $visible = ' AND ' . EnquiryVisibility::visible($db, $siteSettings, false);
        $expired = array_map('intval', array_column($db->all('SELECT idp FROM {poptavky} WHERE datum < ?' . ($anonymise ? ' AND anonymizovano IS NULL' : '') . $visible, [$before]), 'idp'));
        $held = \Kaleta\Core\Contacts::heldByDeals($db, $expired, $months);
        $keep = ($held !== [] ? ' AND idp NOT IN (' . implode(',', $held) . ')' : '') . $visible;
        $expired = array_values(array_diff($expired, $held));
        \Kaleta\Core\Contacts::enquiriesExpiring($db, $siteSettings, $expired); // 3.28: the customer keeps "first contact on … through …"
        if ($anonymise) {
            \Kaleta\Core\Privacy::anonymise($db, $expired);

            return;
        }
        EnquiryFiles::delete($db->all('SELECT idp, data FROM {poptavky} WHERE datum < ?' . $keep, [$before]), $db);
        \Kaleta\Core\Deals::forgetEnquiries($db, $expired); // 3.31: a deal from it stays, without the link and (3.32) the person's words – before the rows go
        $db->run('DELETE FROM {poptavky} WHERE datum < ?' . $keep, [$before]);
        \Kaleta\Core\Comments::forgetEnquiries($db, $expired); // 3.25: the notes go with their enquiry
    }

    /** Blanks everything about the person in one enquiry and keeps the row (2.14, Core\Privacy). */
    protected function actionAnonymise(): Response
    {
        $idp = $this->request->postInt('idp');
        if ($this->request->isPost() && \Kaleta\Core\Privacy::anonymise($this->db, [$idp]) > 0) {
            \Kaleta\Core\ChangeLog::write($this->app, 'enquiries', 'anonymise', '#' . $idp);
        }

        return $this->back('The enquiry was anonymised – the row stays for statistics without the person.', 'detail', ['id' => $idp]);
    }
}
