<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\JournalNames;
use Kaleta\Admin\Module;
use Kaleta\Admin\RequestChanges;
use Kaleta\Admin\RequestState;
use Kaleta\Admin\UndoSession;
use Kaleta\Builder\CollectionCategories;
use Kaleta\Core\AgentJournal;
use Kaleta\Core\ChangeLog as Log;
use Kaleta\Core\Look;
use Kaleta\Core\MediaStaging;
use Kaleta\Core\PublishOne;
use Kaleta\Core\Requests as Inbox;
use Kaleta\Core\Response;

/**
 * Requests to Claude (2.15, Core\Requests): staff with this section write what they need changed on the site; Claude reads
 * the requests over MCP, works as drafts and leaves notes; the requester reads the notes and replies here. Every user with
 * the section sees the whole inbox – it is the team's list of work, not private mail. 4.4.0: what Claude changed for a request
 * (Admin\RequestChanges) is seen, published and taken back in the request itself.
 */
final class Requests extends Module
{
    use UndoSession;

    public const string IDENT = 'requests';
    public const string HUB = 'claude';
    public const string NAME = 'Ask Claude';
    public const string GROUP = 'Claude';
    public const string ICON = 'komentare';
    public const string EXTENSION = 'claude'; // 3.61 (SCOPE-5): only while Claude can connect (Mcp\Server refuses every call when it is off)

    protected function actionList(): Response
    {
        $status = $this->request->get('status');
        $status = isset(Inbox::STATES[$status]) ? $status : '';

        $requests = Inbox::all($this->app, $status, 300, true);

        return $this->view('list', 'Ask Claude', ['requests' => $requests, 'words' => RequestState::of($this->db, $requests), 'status' => $status,
            'open' => (int) $this->db->value("SELECT COUNT(*) FROM {requests} WHERE status IN ('new', 'in_progress')"),
            // 3.18: whether the requests reach Claude now (Core\ClaudeConnection) and the scheduled run that picks them up
            'claude' => $this->claude(), 'routine' => \Kaleta\Core\AskClaude::routine($this->db)]);
    }

    /** 4.6.1: one request and a new one have their own way back – the tabs of the Claude section stand over the list only. */
    protected function hubTabs(): string
    {
        return in_array($this->request->get('action'), ['', 'list'], true) ? parent::hubTabs() : '';
    }

    /**
     * The form of a new request. 4.6.0: it can start filled in – with the record it is about (?about=page:12, "Ask Claude" at a
     * row) or, by POST, with a text (the search window). Neither saves anything, and the text is never in an address.
     */
    protected function actionNew(): Response
    {
        $about = Inbox::cleanAbout($this->request->get('about'));

        return $this->form(['text' => $this->request->post('text'), 'about' => $this->aboutTitle($about) !== null ? $about : '']);
    }

    /**
     * @param array<string, string> $typed title, text, about and about_url to show
     * @param array<string, string> $errors field => why the request was not saved
     */
    private function form(array $typed, array $errors = []): Response
    {
        foreach ($errors as $message) {
            $this->app->session->flash('chyba', $message);
        }
        $typed += ['title' => '', 'text' => '', 'about' => '', 'about_url' => ''];
        $typed['text'] = mb_substr($typed['text'], 0, Inbox::MAX_TEXT);
        $modules = $this->kernel->modules(); // 4.6.1: only the sections and records the person may open, as in aboutTitle()

        return $this->view('new', 'New request', [
            'typed' => $typed, 'errors' => $errors, 'aboutTitle' => $this->aboutTitle($typed['about']),
            'pages' => isset($modules['pages']) ? $this->db->pairs('SELECT ids, titulek FROM {stranky} WHERE smazano IS NULL ORDER BY ' . $this->db->sortText('titulek')) : [],
            'news' => isset($modules['news']) ? $this->db->pairs('SELECT idc, titulek FROM {novinky} WHERE smazano IS NULL' . $this->app->auth()->articleScope() . ' ORDER BY datum DESC LIMIT 100') : [],
            'items' => isset($modules['collections']) ? $this->db->pairs('SELECT p.idp, CONCAT(k.nazev, \' – \', p.nazev) FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE p.smazano IS NULL ORDER BY ' . $this->db->sortText('k.nazev') . ', ' . $this->db->sortText('p.nazev') . ' LIMIT 300') : [],
            'maxAttachments' => Inbox::MAX_ATTACHMENTS, 'limit' => \Kaleta\Core\Files::limitText(),
            'claude' => $this->claude(), // 3.18
        ]);
    }

    /** The name of the page, news item or collection item a request is about; null when it is in the trash, unknown, or not this person's. */
    private function aboutTitle(string $about): ?string
    {
        [$type, $id] = explode(':', $about, 2) + ['', ''];
        $modules = $this->kernel->modules();
        $title = match (true) {
            $type === 'page' && isset($modules['pages']) => $this->db->value('SELECT titulek FROM {stranky} WHERE smazano IS NULL AND ids = ?', [(int) $id]),
            $type === 'news' && isset($modules['news']) => $this->db->value('SELECT titulek FROM {novinky} WHERE smazano IS NULL AND idc = ?' . $this->app->auth()->articleScope(), [(int) $id]),
            $type === 'item' && isset($modules['collections']) => $this->db->value('SELECT CONCAT(k.nazev, \' – \', p.nazev) FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE p.smazano IS NULL AND p.idp = ?', [(int) $id]),
            default => null,
        };

        return is_string($title) ? $title : null;
    }

    /**
     * A refused request: the form again with everything typed, and what to correct. Rendered here, never redirected – the text
     * stays out of addresses and the session. Only the attachments have to be chosen again.
     */
    private function refused(string $field, string $message): Response
    {
        $r = $this->request;

        return $this->form(['title' => $r->post('title'), 'text' => $r->post('text'), 'about' => Inbox::cleanAbout($r->post('about')), 'about_url' => $r->post('about_url')], [$field => $message]);
    }

    /**
     * Saves a new request. 3.46 (owner decision 5): its attachments stay private and sealed (Core\Requests::storeFile),
     * never in the public Media – Claude puts one into Media only when it places it on the site.
     */
    protected function actionSave(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back();
        }
        // from "Ask Claude" on the dashboard (3.1) the person goes back there, where the request is listed under their requests
        $fromDashboard = $this->request->post('from') === 'dashboard';
        $text = mb_scrub($this->request->post('text'));
        $firstSentence = \Kaleta\Core\AskClaude::title($text); // '' also for non-breaking spaces alone
        if ($firstSentence === '') { // checked before the uploads, so a request sent back for its text leaves no stray files
            return $this->refused('text', 'Write what should change.');
        }
        $title = trim((string) preg_replace('/\s+/u', ' ', mb_scrub($this->request->post('title')))) ?: $firstSentence; // 4.6.0: no title = the first sentence
        $files = [];
        foreach (array_slice($this->request->fileList('prilohy'), 0, Inbox::MAX_ATTACHMENTS) as $file) {
            $stored = Inbox::storeFile($this->app->settings(), $file);
            if (is_string($stored)) {
                foreach ($files as $done) {
                    @unlink((string) Inbox::filePath((string) $done['path'])); // nothing stays on the disk of a request that was not saved
                }

                return $this->refused('prilohy', t('The attachment %s could not be saved: %s', $file['name'], t($stored)));
            }
            $files[] = $stored;
        }
        $about = $this->request->post('about_url') !== '' ? $this->request->post('about_url') : $this->request->post('about');
        try {
            $id = Inbox::create($this->app, $this->app->auth()->id(), $title, $text, $about, [], $files);
        } catch (\DomainException $e) {
            return $this->refused('text', $e->getMessage());
        }
        // nothing is "sent" while no Claude connection exists (3.5, 3.18): the message says when Claude will see the request
        $claude = $this->claude();
        $waits = \Kaleta\Core\ClaudeConnection::blocked($claude);
        if ($fromDashboard) {
            $next = $claude['pickup'] === 'automatic' ? (\Kaleta\Core\AskClaude::routine($this->db)['next_due'] ?? null) : null;

            return $this->toDashboard(match (true) {
                !\Kaleta\Core\ClaudeConnection::reachable($claude) => t('Saved as request #%d – it waits until someone connects Claude to the site.', $id),
                $claude['pickup'] === 'stalled' => t('Saved as request #%d – it waits: the scheduled run that picks up requests is not running.', $id),
                $claude['pickup'] === 'manual' => t('Saved as request #%d. Claude picks it up the next time someone asks it in the Claude app; its notes appear in the request.', $id),
                $next !== null => t('Sent to Claude as request #%d. The scheduled run picks it up (next: %s) and does it as drafts; its notes appear in the request.', $id, format_date($next, true)),
                default => t('Sent to Claude as request #%d. Claude does it as drafts the next time it works on the site; its notes appear in the request.', $id),
            }, $waits ? 'varovani' : 'ok', $this->leadsToClaude($claude) ? $id : 0);
        }

        return $this->back(match (true) {
            !\Kaleta\Core\ClaudeConnection::reachable($claude) => 'The request is saved – it waits until someone connects Claude to the site; you will read its notes here.',
            $claude['pickup'] === 'stalled' => 'The request is saved – it waits: the scheduled run that picks up requests is not running.',
            $claude['pickup'] === 'manual' => 'The request is saved. Claude picks it up the next time someone asks it in the Claude app; you will read its notes here.',
            default => 'The request is saved. Claude will see it the next time it works on the site; you will read its notes here.',
        }, 'detail', ['id' => $id], $waits ? 'varovani' : 'ok');
    }

    /**
     * Whether requests reach Claude now (3.18, Core\ClaudeConnection).
     *
     * @return array{state: string, last_call: ?string, recent: bool, pickup: ?string, stalled_since: ?string, expires: ?string, expiring: bool, waiting: int, oldest_waiting: ?string, ever: bool}
     */
    private function claude(): array
    {
        return \Kaleta\Core\ClaudeConnection::status($this->db, $this->app->settings(), true);
    }

    /**
     * 4.3.3: does a new request need a person to open Claude – connected, but no scheduled run picks requests up?
     *
     * @param array{state: string, pickup: ?string} $claude
     */
    private function leadsToClaude(array $claude): bool
    {
        return \Kaleta\Core\ClaudeConnection::reachable($claude) && $claude['pickup'] !== 'automatic';
    }

    private function toDashboard(string $message, string $type = 'ok', int $request = 0): Response
    {
        $this->app->session->flash($type, $message, $request);

        return Response::redirect($this->app->url('admin.php'));
    }

    protected function actionDetail(): Response
    {
        $request = Inbox::get($this->app, $this->request->getInt('id'));
        if ($request === null) {
            return $this->error('The request does not exist.', 404);
        }

        $claude = $this->claude();
        $changes = RequestChanges::of($this->app, $request);

        return $this->view('detail', (string) $request['title'], [
            'r' => $request, 'words' => RequestState::of($this->db, [$request])[(int) $request['id']], 'claude' => $claude, 'routine' => \Kaleta\Core\AskClaude::routine($this->db),
            'prompt' => $request['status'] === 'new' && $this->leadsToClaude($claude) ? \Kaleta\Core\AskClaude::requestPrompt($this->app, (int) $request['id']) : null, 'about' => Inbox::describeAbout($this->app, (string) $request['about']), 'attachments' => Inbox::attachments($this->app, $request['attachments']),
            'files' => Inbox::filesOut($request['files']),
            'messages' => Inbox::messages($this->db, (int) $request['id']), 'mine' => (int) $request['author_id'] === $this->app->auth()->id(), 'me' => $this->person(), 'reviewed' => Inbox::reviewed($this->db, (int) $request['id']),
            'changes' => $changes, 'preview' => $this->preview($changes['drafts']), 'undo' => $this->undoQuestion($changes['sessions'], (int) $request['id']), 'undoResult' => $this->undoResult(),
        ], t('Request #%d', (int) $request['id']));
    }

    /**
     * The drafts that can be shown beside the conversation, and the one chosen in the address (?change=page-12&view=now) – the
     * first one without it. The frame has a relative address, so it is of the same origin under any host name of the site.
     *
     * @param list<array<string, mixed>> $drafts
     * @return array{frames: array<string, array{title: string, draft: string, now: string, edit: string}>, chosen: string, view: 'draft'|'now', look: bool}|null null = nothing to show in a frame
     */
    private function preview(array $drafts): ?array
    {
        $frame = fn (?string $address): string => $address === null ? '' : $address . (str_contains($address, '?') ? '&' : '?') . 'framed=1'; // Front\Kernel::isFramed
        $frames = [];
        foreach ($drafts as $row) {
            if ($row['preview'] !== null) {
                $frames[$row['kind'] . '-' . $row['id']] = ['title' => $row['name'] ?: $row['title'], 'draft' => $frame($row['preview']), 'now' => $frame($row['live']), 'edit' => $row['edit']];
            }
        }
        if ($frames === []) {
            return null;
        }
        $chosen = $this->request->get('change');
        $chosen = isset($frames[$chosen]) ? $chosen : array_key_first($frames);

        return ['frames' => $frames, 'chosen' => $chosen, 'view' => $this->request->get('view') === 'now' && $frames[$chosen]['now'] !== '' ? 'now' : 'draft', 'look' => Look::hasDraft($this->app->settings())];
    }

    /**
     * What "Take back" asks an administrator: what would go back, what stays because somebody published or edited it since, and
     * the other requests the sessions worked on. A session of which no content would go back is left alone.
     *
     * @param list<int> $sessions
     * @return array{sessions: string, question: string, shown: string}|null sessions '' = everything stays; shown = a hash of what is asked; null = no changes to take back, or not an administrator
     */
    private function undoQuestion(array $sessions, int $request): ?array
    {
        if ($sessions === [] || !$this->app->auth()->isAdmin()) {
            return null;
        }
        $names = $stays = $others = $left = $rows = [];
        $list = fn (array $changed): array => array_map(fn (array $c): string => JournalNames::name($c['table'], $c['key'], $c['row']), array_values($changed));
        $open = array_column($this->db->all('SELECT id FROM {agent_sessions} WHERE undone_at IS NULL AND id IN (' . implode(', ', $sessions) . ')'), 'id');
        foreach (array_reverse(AgentJournal::undoPlan($this->db, array_map(intval(...), $open)), true) as $id => $plan) {
            $stays = [...$stays, ...$list($plan['stays'])];
            if (!$plan['content']) {
                continue;
            }
            $left[] = $id;
            $names = [...$names, ...$list($plan['back'])];
            $rows[] = [array_column($plan['back'], 'last'), array_column($plan['stays'], 'last')];
            $others = [...$others, ...array_column($this->db->all("SELECT DISTINCT q.id, q.title FROM {agent_journal} j JOIN {requests} q ON j.row_key = CONCAT('{\"id\":', q.id, '}') WHERE j.session_id = ? AND j.tbl = 'requests' AND q.id <> ?", [$id, $request]), 'title', 'id')];
        }
        $stays = array_values(array_diff(self::told($stays), [t(JournalNames::OTHER)]));
        if ($left === []) {
            return $stays === [] ? null : ['sessions' => '', 'question' => '', 'shown' => ''];
        }
        $names = self::told($names);
        $others = array_values(array_unique($others));
        $shown = fn (array $list): string => implode(', ', array_slice($list, 0, 12)) . (count($list) > 12 ? ' ' . t('and %d more', count($list) - 12) : '');

        $question = t('Take back everything Claude changed in this session? %s.', $shown($names))
            . ($stays !== [] ? ' ' . t('These stay, because somebody published or edited them since: %s.', $shown($stays)) : '')
            . ($others !== [] ? ' ' . t('It also worked on other requests: %s.', $shown($others)) : '');

        return ['sessions' => implode(',', $left), 'question' => $question, 'shown' => substr(hash('sha256', serialize([$left, $rows, $names, $stays, $others])), 0, 16)];
    }

    /**
     * A private attachment of a request (3.46), decrypted in memory – for everyone with the section, as an attachment with
     * no-store and nosniff; never from a public address.
     */
    protected function actionFile(): Response
    {
        $request = Inbox::get($this->app, $this->request->getInt('id'));
        $file = $request !== null ? ($request['files'][$this->request->getInt('index')] ?? null) : null;
        $content = $file !== null ? Inbox::fileContent($this->app->settings(), $file) : null;
        if ($content === null) {
            return $this->error('The attachment no longer exists.', 404);
        }

        return new Response($content, 200, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
            'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode((string) $file['name'])]);
    }

    /** The person's reply to Claude's notes. One to a finished request returns it to Claude (4.4.0): its open requests are what Claude reads, and publishing no longer ends it. */
    protected function actionReply(): Response
    {
        $id = $this->request->postInt('id');
        $request = $this->request->isPost() ? Inbox::get($this->app, $id) : null;
        if ($request === null) {
            return $this->back();
        }
        if (!Inbox::addMessage($this->app, $id, 'person', $this->person(), $this->request->post('text'))) {
            return $this->back('Write the reply first.', 'detail', ['id' => $id], 'chyba');
        }

        if (in_array($request['state'], ['review', 'done'], true)) {
            Inbox::setStatus($this->app, $request, 'in_progress', '', false, 'person', $this->person());
        }

        return $this->back($request['status'] === 'declined' ? 'The reply is added. Send the request to Claude again so that it reads it.' : 'The reply is added – Claude reads it with the request.', 'detail', ['id' => $id]);
    }

    /** A person changes the status: closes a request, declines it, or reopens a done one. */
    protected function actionStatus(): Response
    {
        $id = $this->request->postInt('id');
        $request = $this->request->isPost() ? Inbox::get($this->app, $id) : null;
        if ($request === null) {
            return $this->back();
        }
        // the requester closing their own request needs no e-mail about it
        if (!Inbox::setStatus($this->app, $request, $this->request->post('status'), '', (int) $request['author_id'] !== $this->app->auth()->id(), 'person', $this->person())) {
            return $this->back('This status change is not possible.', 'detail', ['id' => $id], 'chyba');
        }

        return $this->back('The status is saved.', 'detail', ['id' => $id]);
    }

    /**
     * 4.4.0: publishes the ticked drafts of the request one by one, each only as it was shown (Core\PublishOne). Only what the
     * list offers to this person is accepted; the rest is left out and named. When nothing that waits is left, the request is done.
     */
    protected function actionPublish(): Response
    {
        $id = $this->request->postInt('id');
        $request = $this->request->isPost() ? Inbox::get($this->app, $id) : null;
        if ($request === null) {
            return $this->back();
        }
        $ticked = [];
        foreach ($this->request->postList('items') as $value) {
            $ticked[] = preg_match('/^(' . implode('|', PublishOne::KINDS) . '):([1-9]\d{0,9}):([0-9a-f]{16}|[0-9a-f]{32})$/D', $value, $m) === 1 && ($m[1] === 'page') === (strlen($m[3]) === 32) ? [$m[1], (int) $m[2], $m[3]] : null; // a page with its state
        }
        if ($ticked === []) {
            return $this->nothingSelected('detail', ['id' => $id]);
        }
        $changes = RequestChanges::of($this->app, $request);
        $offered = $public = [];
        foreach ($changes['drafts'] as $row) {
            if ($row['may_publish']) {
                $offered[$row['kind'] . ':' . $row['id']] = $row['title'];
            } elseif ($row['may_open'] && $row['fingerprint'] === null) {
                $public[$row['kind'] . ':' . $row['id']] = $row['title']; // its layout is published already, the page is still hidden
            }
        }
        foreach ($changes['public'] as $row) {
            $public[$row['kind'] . ':' . $row['id']] = $row['title'];
        }
        $told = array_fill_keys(['live', 'hidden', 'scheduled', 'changed', 'nothing', 'refused'], []);
        $samples = $categories = $waiting = [];
        $foreign = 0;
        foreach (array_unique($ticked, SORT_REGULAR) as $item) {
            $key = $item === null ? '' : $item[0] . ':' . $item[1];
            if ($item === null || !isset($offered[$key])) {
                if (isset($public[$key])) {
                    $told['nothing'][] = $public[$key]; // a second click, or a colleague was faster
                } else {
                    $foreign++;
                }
                continue;
            }
            $result = PublishOne::publish($this->app, $item[0], $item[1], $item[2]);
            $told[$result['result']][] = $offered[$key] . match (true) {
                $result['at'] !== null => ' (' . format_date($result['at'], true) . ')', $result['reason'] !== '' => ' – ' . $result['reason'], default => '',
            };
            if ($result['samples']) {
                $samples[] = $offered[$key];
            }
            [$categories, $waiting] = [[...$categories, ...$result['categories']], [...$waiting, ...$result['waiting']]];
        }
        $published = $told['live'] !== [] || $told['hidden'] !== [] || $told['scheduled'] !== [];
        if (!$published) {
            Log::nothingChanged();
        }
        if ($published) {
            MediaStaging::promotePublished($this->db); // the files of what is public now, before the request can end
        }
        $done = $published && $this->finish($id);
        $lookWaits = $told['live'] !== [] && $this->app->auth()->hasAppearanceArea() && Look::hasDraft($this->app->settings());
        $names = fn (array $list): string => implode(', ', $list);

        return $this->back(implode(' ', array_filter([
            $told['live'] !== [] ? t('The changes are on the site: %s.', $names($told['live'])) : '',
            $told['hidden'] !== [] ? t('Published, but the page itself is still hidden: %s.', $names($told['hidden'])) : '',
            $told['scheduled'] !== [] ? t('Will appear on the site by itself: %s.', $names($told['scheduled'])) : '',
            CollectionCategories::shownMessage(['shown' => array_values(array_unique($categories)), 'waiting' => array_values(array_unique($waiting))]),
            $lookWaits ? t($this->app->auth()->isAdmin() ? 'The changed look is still a draft – publish it in Site appearance.' : 'The changed look is still a draft – an administrator publishes it.') : '',
            $samples !== [] ? t('Sample texts or [placeholders] are still in: %s.', $names($samples)) : '',
            $told['changed'] !== [] ? t('Left out, somebody has changed it since you opened the request: %s.', $names($told['changed'])) : '',
            $told['nothing'] !== [] ? t('Left out, there is nothing to publish: %s.', $names(array_unique($told['nothing']))) : '',
            $told['refused'] !== [] ? t('Left out: %s', $names($told['refused'])) : '',
            $foreign > 0 ? t('Left out, it is not a draft of this request that you can publish: %d.', $foreign) : '',
            $done ? t('Nothing from this request is left to publish, so it is done.') : '',
        ])), 'detail', ['id' => $id], $published ? 'ok' : 'chyba');
    }

    /** The request ends by itself when Claude finished it and no draft of it waits for a person – also none this person cannot see. */
    private function finish(int $id): bool
    {
        $request = Inbox::get($this->app, $id);
        if ($request === null || $request['state'] !== 'review' || array_filter(RequestChanges::of($this->app, $request)['drafts'], fn (array $row): bool => $row['waits']) !== []) {
            return false;
        }

        return Inbox::confirm($this->app, $request, $this->person());
    }

    /** 4.4.0: an administrator takes back the whole Claude sessions of the request – the undo of the change log (UndoSession), only the sessions the question named. */
    protected function actionUndo(): Response
    {
        $id = $this->request->postInt('id');
        $request = $this->request->isPost() ? Inbox::get($this->app, $id) : null;
        if ($request === null) {
            return $this->back();
        }
        if (!$this->app->auth()->isAdmin()) {
            return $this->back('Only an administrator can take back the changes of a Claude session.', 'detail', ['id' => $id], 'chyba');
        }
        $question = $this->undoQuestion(RequestChanges::of($this->app, $request)['sessions'], $id);
        $nothing = $question === null || $question['sessions'] === '';
        if ($nothing || $question['sessions'] !== $this->request->post('sessions') || !hash_equals($question['shown'], $this->request->post('shown'))) {
            return $this->back($nothing ? 'There is nothing to take back.' : 'Claude has changed something since you opened the request. Look at it again before taking it back.', 'detail', ['id' => $id], 'chyba');
        }
        $names = $left = [];
        $undone = false;
        foreach (array_reverse(array_map(intval(...), explode(',', $question['sessions']))) as $session) { // the newest first: it may have changed what an older one did
            try {
                $result = $this->undoSession($session);
            } catch (\InvalidArgumentException | \DomainException $e) {
                return $this->back($e->getMessage(), 'detail', ['id' => $id], 'chyba');
            }
            $undone = $undone || $result['undone'];
            $names = [...$names, ...$result['names']];
            $left = array_merge_recursive($left, $result['left']);
        }
        $this->app->session->set('undo_result', array_map(fn (array $list): array => array_values(array_unique($list)), $left));

        return $this->back($undone ? self::undoneMessage(self::told($names)) : '', 'detail', ['id' => $id]);
    }

    /** 4.3.3: a person confirms what Claude finished – only then the request is done, and the dashboard stops reminding of it – or closes one whose changes were taken back or that Claude declined (4.6.1). */
    protected function actionReviewed(): Response
    {
        $id = $this->request->postInt('id');
        $request = $this->request->isPost() ? Inbox::get($this->app, $id) : null;
        if ($request === null) {
            return $this->back();
        }

        return Inbox::confirm($this->app, $request, $this->person())
            ? $this->back($request['state'] !== 'review' ? 'The request is closed.' : 'The request is confirmed and done.', 'detail', ['id' => $id])
            : $this->back('This request does not wait for a review.', 'detail', ['id' => $id], 'info');
    }

    /**
     * 4.3.3: a person sends a request whose changes were taken back to Claude again. 4.6.1: with what is written in the reply
     * box, in one step, and a declined one too. Somebody was faster and it is open already: the reply is added to it.
     */
    protected function actionAgain(): Response
    {
        $id = $this->request->postInt('id');
        $request = $this->request->isPost() ? Inbox::get($this->app, $id) : null;
        if ($request === null) {
            return $this->back();
        }
        $replied = trim($this->request->post('text')) !== '';
        if ($replied && !in_array($request['state'], Inbox::ENDED, true)) {
            return $this->actionReply();
        }
        $replied = $replied && Inbox::addMessage($this->app, $id, 'person', $this->person(), $this->request->post('text'));

        return Inbox::sendAgain($this->app, $request, $this->person())
            ? $this->back($replied ? 'Sent to Claude again with your reply.' : 'Sent to Claude again.', 'detail', ['id' => $id])
            : $this->back('This status change is not possible.', 'detail', ['id' => $id], 'chyba');
    }

    /** The name of the signed-in person as the conversation shows it. */
    private function person(): string
    {
        $user = $this->app->auth()->user();

        return (string) (($user['jmeno'] ?? '') !== '' ? $user['jmeno'] : ($user['user'] ?? ''));
    }
}
