<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Applications;
use Kaleta\Core\Assignment;
use Kaleta\Core\Clock;
use Kaleta\Core\EnquiryReply;
use Kaleta\Core\Handover;
use Kaleta\Core\InterviewMail;
use Kaleta\Core\Interviews;
use Kaleta\Core\Response;

/**
 * The screens of interviews (4.0.8, Core\Interviews and Core\InterviewMail) in the module Applications – people with the
 * section only (the kernel checks it and the form token). Nothing here sends anything by itself:
 *
 *  - interviews: the calendar of a week or a month, filtered by the position and a colleague taking part.
 *  - interview: the form to plan an interview (application=N) or change one (id=N); interview_save stores it.
 *  - interview_cancel: cancels a planned interview.
 *  - interview_mail: the e-mail to the applicant – an invitation, a change or a cancellation, prefilled and editable;
 *    interview_send sends it (with the calendar file), interview_told records "the applicant already knows".
 *  - interview_ics: the calendar file to attach by hand.
 *
 * Every action reads the interview together with its application; a planned or changed interview leads to the e-mail, so
 * the person decides there whether to write.
 */
trait InterviewActions
{
    /** The calendar: a week (the default) or a month, with the filters of the position and the colleague. */
    protected function actionInterviews(): Response
    {
        InterviewMail::settle($this->app);
        $today = Clock::today();
        $view = $this->request->get('view') === 'month' ? 'month' : 'week';
        $date = $this->request->get('date');
        $job = trim($this->request->get('job')) === '' ? '' : Applications::filter(['job' => $this->request->get('job')])['job'];
        $me = $this->app->auth()->id();
        $personValue = $this->request->get('person');
        $person = $personValue === 'me' ? $me : (ctype_digit($personValue) ? (int) $personValue : 0);
        $now = Clock::fromDb(Clock::now())?->getTimestamp() ?? time();
        if ($view === 'month') {
            $grid = \Kaleta\Fleet\Calendar::month([], preg_match('/^\d{4}-\d{2}/', $date) === 1 ? substr($date, 0, 7) : '', $now);
            $from = $grid['weeks'][0][0]['date'];
            $to = end($grid['weeks'])[6]['date'];
        } else {
            $grid = Interviews::week([], $date, $today);
            [$from, $to] = [$grid['from'], $grid['to']];
        }
        $until = (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
        $events = Interviews::between($this->db, $from . ' 00:00:00', $until . ' 00:00:00', $job, $person);
        $grid = $view === 'month' ? \Kaleta\Fleet\Calendar::month($events, $grid['month'], $now) : Interviews::week($events, $from, $today);
        $people = [];
        foreach ($events as $e) {
            $people = [...$people, ...$e['people']];
        }

        return $this->view('interviews', 'Interviews', ['scale' => $view, 'grid' => $grid, 'count' => count($events), 'today' => $today, 'job' => $job,
            'person' => $personValue === 'me' ? 'me' : ($person > 0 ? (string) $person : ''), 'jobs' => Applications::byJob($this->db),
            'colleagues' => Handover::eligible($this->db, $this->app->settings(), []), 'names' => Assignment::labels($this->db, $people), 'admin' => $this->app->auth()->isAdmin()]);
    }

    /** The form: plan an interview for an application (application=N), or change one (id=N). */
    protected function actionInterview(): Response
    {
        $id = $this->request->getInt('id');
        $interview = $id > 0 ? Interviews::find($this->db, $id) : null;
        if ($id > 0 && $interview === null) {
            return $this->error(Interviews::GONE, 404);
        }
        $applicationId = $interview !== null ? $interview['application_id'] : $this->request->getInt('application');
        $application = Applications::get($this->app, $applicationId);
        if ($application === null) {
            return $this->error('The application does not exist.', 404);
        }
        $back = ['id' => $applicationId];
        if (in_array((string) $application['status'], Applications::DECIDED, true)) {
            return $this->back(Interviews::DECIDED, 'detail', $back, 'chyba');
        }
        if ($interview !== null && ($interview['status'] !== 'planned' || (string) $interview['starts_at'] <= Clock::now())) {
            return $this->back($interview['status'] !== 'planned' ? Interviews::STALE : Interviews::PAST, 'detail', $back, 'chyba');
        }
        $s = $this->app->settings();
        $me = $this->app->auth()->id();
        $start = $interview !== null ? (string) $interview['starts_at'] : '';
        $values = ['date' => substr($start, 0, 10), 'time' => substr($start, 11, 5),
            'minutes' => $interview !== null ? self::interviewMinutes($interview) : Interviews::DEFAULT_LENGTH,
            'where' => $interview !== null ? Interviews::type($interview) : 'in_person',
            // an online interview changed to one in person starts with the address from Business details too
            'place' => trim((string) ($interview['place'] ?? '')) ?: implode(', ', array_filter([trim($s->get('company_street')), trim($s->get('company_postcode') . ' ' . $s->get('company_city'))])),
            'video_url' => (string) ($interview['video_url'] ?? ''), 'people' => $interview !== null ? $interview['people'] : ($me > 0 ? [$me] : [])];
        // a refused save comes back as it was written
        $draft = $this->app->session->get('interview_draft');
        $this->app->session->set('interview_draft', null);
        if (is_array($draft) && (int) ($draft['application'] ?? 0) === $applicationId && (int) ($draft['id'] ?? 0) === $id) {
            $values = array_intersect_key($draft, $values) + $values;
        }
        $colleagues = Handover::eligible($this->db, $s, []);
        foreach ($interview['people'] ?? [] as $user) {
            $colleagues[$user] ??= Assignment::label($this->db, $user); // blocked meanwhile: kept, the warning asks for someone else
        }

        return $this->view('interview', $interview !== null ? 'Change the interview' : 'Plan an interview', ['a' => $application, 'interview' => $interview, 'values' => $values,
            'days' => Interviews::dateLimits((string) ($interview['starts_at'] ?? ''), Clock::now()),
            'types' => array_diff_key(Interviews::TYPES, $values['where'] === 'both' || ($interview !== null && Interviews::type($interview) === 'both') ? [] : ['both' => 1]),
            'colleagues' => $colleagues, 'withSection' => Assignment::candidates($this->db, 'application'), 'me' => $me, 'lengths' => self::lengths((int) $values['minutes'])]);
    }

    /** Stores the form; a new interview or a changed time, length, place or link continues to the e-mail. */
    protected function actionInterviewSave(): Response
    {
        $id = $this->request->postInt('id');
        $applicationId = $this->request->postInt('application');
        if (!$this->request->isPost()) {
            return $this->back('', 'detail', ['id' => $applicationId]);
        }
        $people = array_values(array_filter(array_map('intval', $this->request->postList('people')), fn (int $user): bool => $user > 0));
        $where = $this->request->post('where'); // 4.7.0: only the field of the chosen type is saved; a request without it saves both, as before
        $data = ['starts_at' => '', 'minutes' => $this->request->postInt('minutes'),
            'place' => $this->request->post('place'), 'video_url' => trim($this->request->post('video_url'))];
        try {
            $data['starts_at'] = trim($this->request->post('date')) . ' ' . TimeField::read($this->request->post('time'));
            if (isset(Interviews::TYPES[$where])) {
                if ($where !== 'online' && trim($data['place']) === '') {
                    throw new \DomainException('Fill in the address where you will meet.');
                }
                if ($where !== 'in_person' && $data['video_url'] === '') {
                    throw new \DomainException('Fill in the link of the call.');
                }
                $data = array_replace($data, ['in_person' => ['video_url' => ''], 'online' => ['place' => ''], 'both' => []][$where]);
            }
            $saved = Interviews::save($this->app, $id > 0 ? $id : null, $applicationId, $data, $people, $id > 0 ? $this->request->postInt('sequence') : null, $this->app->auth()->id());
        } catch (\DomainException $e) {
            $this->app->session->set('interview_draft', ['id' => $id, 'application' => $applicationId, 'date' => mb_substr($this->request->post('date'), 0, 10),
                'time' => mb_substr($this->request->post('time'), 0, 20), 'minutes' => $data['minutes'], 'place' => mb_substr($this->request->post('place'), 0, 200),
                'video_url' => mb_substr(trim($this->request->post('video_url')), 0, 500), 'people' => $people] + (isset(Interviews::TYPES[$where]) ? ['where' => $where] : []));

            return $this->back($e->getMessage(), 'interview', $id > 0 ? ['id' => $id] : ['application' => $applicationId], 'chyba');
        }
        $interview = Interviews::find($this->db, $saved['id']);
        if ($saved['tell'] && $interview !== null && InterviewMail::kind($interview) !== null && $interview['told_state'] !== 'queued') {
            return $this->back('Interview saved.', 'interview_mail', ['id' => $saved['id']]);
        }

        return $this->interviewBack('Interview saved.', (int) ($interview['application_id'] ?? $applicationId));
    }

    /** Cancels a planned interview; when the applicant knew of it, the e-mail about the cancellation is offered. */
    protected function actionInterviewCancel(): Response
    {
        $id = $this->request->postInt('id');
        $interview = Interviews::find($this->db, $id);
        if (!$this->request->isPost() || $interview === null) {
            return $interview === null ? $this->error(Interviews::GONE, 404) : $this->interviewBack('', $interview['application_id']);
        }
        try {
            $tell = Interviews::cancel($this->app, $id, $this->request->postInt('sequence'), $this->app->auth()->id());
        } catch (\DomainException $e) {
            return $this->interviewBack($e->getMessage(), $interview['application_id'], 'chyba');
        }

        return $tell ? $this->back('The interview was cancelled.', 'interview_mail', ['id' => $id]) : $this->interviewBack('The interview was cancelled.', $interview['application_id']);
    }

    /** The e-mail to the applicant: prefilled in their language, editable; or what to do when it cannot go. */
    protected function actionInterviewMail(): Response
    {
        InterviewMail::settle($this->app);
        $interview = Interviews::find($this->db, $this->request->getInt('id'));
        if ($interview === null) {
            return $this->error(Interviews::GONE, 404);
        }
        if ((string) $interview['starts_at'] <= Clock::now()) {
            return $this->interviewBack(Interviews::PAST, $interview['application_id'], 'chyba');
        }
        if ($interview['told_state'] === 'queued') {
            return $this->interviewBack(InterviewMail::STALE, $interview['application_id'], 'chyba');
        }
        try {
            $mail = InterviewMail::compose($this->app, $interview);
        } catch (\DomainException $e) {
            return $this->interviewBack($e->getMessage(), $interview['application_id'], 'chyba');
        }
        $draft = $this->app->session->get('interview_mail_draft');
        $this->app->session->set('interview_mail_draft', null);
        // the text as written only for the e-mail it was written for: moved or cancelled since, or another kind due, a fresh one is composed
        if (is_array($draft) && (int) ($draft['id'] ?? 0) === $interview['id'] && (int) ($draft['sequence'] ?? -1) === $interview['sequence']
            && ($draft['kind'] ?? null) === $mail['kind']) {
            $mail = ['subject' => (string) $draft['subject'], 'text' => (string) $draft['text']] + $mail;
        }
        $user = $this->app->auth()->user() ?? [];
        $title = ['invitation' => 'Invite to the interview', 'change' => 'Tell the applicant about the change', 'cancellation' => 'Tell the applicant it is cancelled'][$mail['kind']];

        return $this->view('interview_mail', $title, ['interview' => $interview, 'mail' => $mail,
            'warnings' => $interview['status'] === 'planned' && !in_array((string) $interview['application_status'], Applications::DECIDED, true)
                ? Interviews::conflicts($this->app, $interview['people'], (string) $interview['starts_at'], (string) $interview['ends_at'], $interview['id']) : [],
            'blocked' => EnquiryReply::unavailable($this->app->settings()), 'replyTo' => (string) ($user['email'] ?? ''),
            'hasSignature' => $user !== [] && EnquiryReply::signature($this->app, $user) !== null]);
    }

    /** Sends the e-mail as shown, once; a refused one comes back as written. */
    protected function actionInterviewSend(): Response
    {
        $id = $this->request->postInt('id');
        $interview = Interviews::find($this->db, $id);
        if ($interview === null) {
            return $this->error(Interviews::GONE, 404);
        }
        if (!$this->request->isPost()) {
            return $this->interviewBack('', $interview['application_id']);
        }
        try {
            $result = InterviewMail::send($this->app, $id, $this->request->post('subject'), $this->request->post('text'), $this->request->postInt('sequence'), $this->request->postInt('told_count'));
        } catch (\DomainException $e) {
            // kept with the time and the kind it was written for; written for a time that has moved since, it is not kept
            $sequence = $this->request->postInt('sequence');
            $kind = InterviewMail::kind($interview);
            $this->app->session->set('interview_mail_draft', $kind === null || $interview['sequence'] !== $sequence ? null
                : ['id' => $id, 'sequence' => $sequence, 'kind' => $kind,
                    'subject' => mb_substr($this->request->post('subject'), 0, EnquiryReply::MAX_SUBJECT), 'text' => mb_substr($this->request->post('text'), 0, EnquiryReply::MAX_TEXT)]);
            $current = Interviews::find($this->db, $id);
            $offered = $current !== null && InterviewMail::kind($current) !== null && $current['told_state'] !== 'queued' && (string) $current['starts_at'] > Clock::now();

            return $offered ? $this->back($e->getMessage(), 'interview_mail', ['id' => $id], 'chyba') : $this->interviewBack($e->getMessage(), $interview['application_id'], 'chyba');
        }
        if ($result['status'] === 'sent') {
            return $this->interviewBack(t('The e-mail was sent to %s.', $result['to']), $interview['application_id']);
        }

        return $this->interviewBack(t('The e-mail could not be sent right now (%s). It waits in the mail queue. If the interview is soon, call the applicant.', $result['error']), $interview['application_id'], 'chyba');
    }

    /** "The applicant already knows": recorded, nothing is sent. */
    protected function actionInterviewTold(): Response
    {
        $id = $this->request->postInt('id');
        $interview = Interviews::find($this->db, $id);
        if ($interview === null) {
            return $this->error(Interviews::GONE, 404);
        }
        if (!$this->request->isPost()) {
            return $this->interviewBack('', $interview['application_id']);
        }
        try {
            $status = InterviewMail::markKnown($this->app, $id, $this->request->postInt('sequence'), $this->request->postInt('told_count'));
        } catch (\DomainException $e) {
            return $this->interviewBack($e->getMessage(), $interview['application_id'], 'chyba');
        }

        return $this->interviewBack(t('Saved: the applicant knows. Nothing was sent.') . ($status !== null ? ' ' . t('Status: %s.', t(Applications::STATUS_LABELS[$status] ?? $status)) : ''), $interview['application_id']);
    }

    /** The calendar file to attach by hand to an e-mail from one's own mail program. */
    protected function actionInterviewIcs(): Response
    {
        $interview = Interviews::find($this->db, $this->request->getInt('id'));
        if ($interview === null) {
            return $this->error(Interviews::GONE, 404);
        }

        return new Response(InterviewMail::download($this->app, $interview), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private', 'Content-Disposition' => 'attachment; filename="interview.ics"']);
    }

    /* ---------- for the screens ---------- */

    /** Back to the interviews of an application. */
    private function interviewBack(string $message, int $applicationId, string $type = 'ok'): Response
    {
        if ($message !== '') {
            $this->app->session->flash($type, $message);
        }

        return Response::redirect($this->url('detail', ['id' => $applicationId]) . '#interviews');
    }

    /**
     * The interviews of an application for its panel: the coming ones first (planned, or cancelled with the applicant still
     * to be told), then the earlier ones, the latest first. Each with what the screen says about it.
     *
     * @return array{coming: list<array<string, mixed>>, earlier: list<array<string, mixed>>, names: array<int, string>, next: ?string, advance: ?int}|null null = the feature is off; advance = the interview offering Move to Interview
     */
    private function interviewPanel(array $application): ?array
    {
        if (!Applications::isOn($this->app->settings())) {
            return null;
        }
        InterviewMail::settle($this->app);
        $now = Clock::now();
        $decided = in_array((string) $application['status'], Applications::DECIDED, true);
        $coming = $earlier = $people = [];
        $next = null;
        $all = Interviews::of($this->db, (int) $application['id']);
        $advance = Interviews::advanceOffered((string) $application['status'], $all, $now); // 4.0.9: Move to Interview
        foreach ($all as $i) {
            $people = [...$people, ...$i['people']];
            $future = (string) $i['starts_at'] > $now;
            $planned = $i['status'] === 'planned';
            $kind = InterviewMail::kind($i);
            $i['state'] = $planned ? ($future ? 'planned' : 'past') : 'cancelled';
            $i['applicant'] = $future ? Interviews::applicantLabel($i) : '';
            $i['write'] = $future && $kind !== null && $i['told_state'] !== 'queued';
            $i['cancel'] = $future && $planned;
            $i['change'] = $i['cancel'] && !$decided; // a decided application is opened again before a change (Interviews::DECIDED)
            $i['advance'] = $i['id'] === $advance;
            $i['warnings'] = $future && $planned && !$decided ? Interviews::conflicts($this->app, $i['people'], (string) $i['starts_at'], (string) $i['ends_at'], $i['id']) : [];
            if ($future && ($planned || $i['write'])) {
                $coming[] = $i;
                $next ??= $planned ? (string) $i['starts_at'] : null;
            } else {
                $earlier[] = $i;
            }
        }

        return ['coming' => $coming, 'earlier' => array_reverse($earlier), 'names' => Assignment::labels($this->db, $people), 'next' => $next, 'advance' => $advance];
    }

    /** The lengths the form offers: the usual ones and a stored other one. @return list<int> */
    private static function lengths(int $minutes): array
    {
        $lengths = Interviews::LENGTHS;
        if ($minutes > 0 && !in_array($minutes, $lengths, true)) {
            $lengths[] = $minutes;
            sort($lengths);
        }

        return $lengths;
    }

    /** @param array<string, mixed> $interview */
    private static function interviewMinutes(array $interview): int
    {
        return (int) round(((new \DateTimeImmutable((string) $interview['ends_at']))->getTimestamp() - (new \DateTimeImmutable((string) $interview['starts_at']))->getTimestamp()) / 60);
    }
}
