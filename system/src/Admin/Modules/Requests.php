<?php

declare(strict_types=1);

namespace Kaleta\Admin\Modules;

use Kaleta\Admin\Module;
use Kaleta\Core\Requests as Inbox;
use Kaleta\Core\Response;

/**
 * Requests to Claude (2.15, Core\Requests): staff with this section write what they need changed on the site; Claude reads
 * the requests over MCP, works as drafts and leaves notes; the requester reads the notes and replies here. Every user with
 * the section sees the whole inbox – it is the team's list of work, not private mail.
 */
final class Requests extends Module
{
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

        return $this->view('list', 'Ask Claude', ['requests' => Inbox::all($this->app, $status, 300, true), 'status' => $status,
            'open' => (int) $this->db->value("SELECT COUNT(*) FROM {requests} WHERE status IN ('new', 'in_progress')"),
            // 3.18: whether the requests reach Claude now (Core\ClaudeConnection) and the scheduled run that picks them up
            'claude' => $this->claude(), 'routine' => \Kaleta\Core\AskClaude::routine($this->db)]);
    }

    protected function actionNew(): Response
    {
        return $this->view('new', 'New request', [
            'pages' => $this->db->pairs('SELECT ids, titulek FROM {stranky} WHERE smazano IS NULL ORDER BY ' . $this->db->sortText('titulek')),
            'news' => \Kaleta\Core\Extensions::isEnabled($this->app->settings(), 'novinky') ? $this->db->pairs('SELECT idc, titulek FROM {novinky} WHERE smazano IS NULL ORDER BY datum DESC LIMIT 100') : [],
            'items' => $this->db->pairs('SELECT p.idp, CONCAT(k.nazev, \' – \', p.nazev) FROM {kolekce_polozky} p JOIN {kolekce} k ON k.idk = p.idk WHERE p.smazano IS NULL ORDER BY ' . $this->db->sortText('k.nazev') . ', ' . $this->db->sortText('p.nazev') . ' LIMIT 300'),
            'maxAttachments' => Inbox::MAX_ATTACHMENTS, 'limit' => \Kaleta\Core\Files::limitText(),
            'claude' => $this->claude(), // 3.18
        ]);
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
        // "Ask Claude" on the dashboard (3.1) sends only the text: the title is its first sentence, and the person goes
        // back to the dashboard, where the request is listed under their requests
        $fromDashboard = $this->request->post('from') === 'dashboard';
        $title = $this->request->post('quick') === '1' && trim($this->request->post('title')) === ''
            ? \Kaleta\Core\AskClaude::title($this->request->post('text')) : $this->request->post('title');
        if (trim($title) === '' || trim($this->request->post('text')) === '') {
            // checked before the uploads, so a request sent back for its text leaves no stray files in Media
            $message = trim($this->request->post('text')) === '' ? 'Write what should change.' : 'Give the request a title.';

            return $fromDashboard ? $this->toDashboard($message, 'chyba') : $this->back($message, 'new', [], 'chyba');
        }
        $files = [];
        foreach (array_slice($this->request->fileList('prilohy'), 0, Inbox::MAX_ATTACHMENTS) as $file) {
            $stored = Inbox::storeFile($this->app->settings(), $file);
            if (is_string($stored)) {
                foreach ($files as $done) {
                    @unlink((string) Inbox::filePath((string) $done['path'])); // nothing stays on the disk of a request that was not saved
                }
                $message = t('The attachment %s could not be saved: %s', $file['name'], t($stored));

                return $fromDashboard ? $this->toDashboard($message, 'chyba') : $this->back($message, 'new', [], 'chyba');
            }
            $files[] = $stored;
        }
        $about = $this->request->post('about_url') !== '' ? $this->request->post('about_url') : $this->request->post('about');
        try {
            $id = Inbox::create($this->app, $this->app->auth()->id(), $title, $this->request->post('text'), $about, [], $files);
        } catch (\DomainException $e) {
            return $fromDashboard ? $this->toDashboard($e->getMessage(), 'chyba') : $this->back($e->getMessage(), 'new', [], 'chyba');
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

        return $this->view('detail', t('Request #%d', (int) $request['id']), [
            'r' => $request, 'claude' => $claude, 'routine' => \Kaleta\Core\AskClaude::routine($this->db),
            'prompt' => $request['status'] === 'new' && $this->leadsToClaude($claude) ? \Kaleta\Core\AskClaude::requestPrompt($this->app, (int) $request['id']) : null, 'about' => Inbox::describeAbout($this->app, (string) $request['about']), 'attachments' => Inbox::attachments($this->app, $request['attachments']),
            'files' => Inbox::filesOut($request['files']),
            'messages' => Inbox::messages($this->db, (int) $request['id']), 'mine' => (int) $request['author_id'] === $this->app->auth()->id(), 'reviewed' => Inbox::reviewed($this->db, (int) $request['id']),
        ]);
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

    /** The person's reply to Claude's notes. */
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

        return $this->back('The reply is added – Claude reads it with the request.', 'detail', ['id' => $id]);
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

    /** 4.3.3: a person confirms what Claude finished – only then the request is done, and the dashboard stops reminding of it – or closes one whose changes were taken back. */
    protected function actionReviewed(): Response
    {
        $id = $this->request->postInt('id');
        $request = $this->request->isPost() ? Inbox::get($this->app, $id) : null;
        if ($request === null) {
            return $this->back();
        }

        return Inbox::confirm($this->app, $request, $this->person())
            ? $this->back($request['state'] === 'undone' ? 'The request is closed.' : 'The request is confirmed and done.', 'detail', ['id' => $id])
            : $this->back('This request does not wait for a review.', 'detail', ['id' => $id], 'info');
    }

    /** 4.3.3: a person sends a request whose changes were taken back to Claude again. */
    protected function actionAgain(): Response
    {
        $id = $this->request->postInt('id');
        $request = $this->request->isPost() ? Inbox::get($this->app, $id) : null;
        if ($request === null) {
            return $this->back();
        }

        return Inbox::sendAgain($this->app, $request, $this->person())
            ? $this->back('The request is new again.', 'detail', ['id' => $id])
            : $this->back('This status change is not possible.', 'detail', ['id' => $id], 'chyba');
    }

    /** The name of the signed-in person as the conversation shows it. */
    private function person(): string
    {
        $user = $this->app->auth()->user();

        return (string) (($user['jmeno'] ?? '') !== '' ? $user['jmeno'] : ($user['user'] ?? ''));
    }
}
