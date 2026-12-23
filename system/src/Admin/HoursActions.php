<?php

declare(strict_types=1);

namespace Kaleta\Admin;

use Kaleta\Core\Response;

/**
 * The exceptions to the opening hours and their door signs (2.10, Core\Hours) – on Business details, where the company
 * tab lives, and on Settings, whose old addresses (module=settings&action=hours_sign) keep working (3.61, ADMIN-3).
 */
trait HoursActions
{
    /** An exception to the opening hours (2.10, Core\Hours). */
    protected function actionHoursAdd(): Response
    {
        if (!$this->request->isPost()) {
            return $this->back('', '', ['tab' => 'company']);
        }
        $error = $this->addException();

        return $error !== null ? $this->back($error, '', ['tab' => 'company'], 'chyba') : $this->back('The exception is saved.', '', ['tab' => 'company']);
    }

    /** Stores the closed day typed into the form; returns what is wrong with it, null = added. */
    private function addException(): ?string
    {
        $typed = ['from' => $this->request->post('exception_from'), 'to' => $this->request->post('exception_to'),
            'closed' => $this->request->postBool('exception_closed'), 'hours' => $this->request->post('exception_hours'), 'note' => $this->request->post('exception_note'),
            'notice_days' => $this->request->postInt('exception_notice', 7)];
        // 4.3.1: a day that is over (the old year left in the date in January) would be saved and shown nowhere
        $last = $typed['to'] !== '' ? $typed['to'] : $typed['from'];
        $over = preg_match('/^\d{4}-\d{2}-\d{2}$/', $last) === 1 && $last < \Kaleta\Core\Clock::today();
        $error = $over ? 'This day is already over – check the year.' : \Kaleta\Core\Hours::save($this->app, $typed);
        if ($error !== null) { // the form shows it again once (settings/company.php)
            $this->app->session->set('hours_exception_draft', ['hours' => mb_substr($typed['hours'], 0, 100), 'note' => mb_substr($typed['note'], 0, 150)] + $typed);
        }

        return $error;
    }

    protected function actionHoursDelete(): Response
    {
        if ($this->request->isPost()) {
            \Kaleta\Core\Hours::delete($this->app, $this->request->postInt('exception'));
        }

        return $this->back('The exception is deleted.', '', ['tab' => 'company']);
    }

    /** Applies an exception Claude proposed (3.2): from now on the site uses it. */
    protected function actionHoursApply(): Response
    {
        $id = $this->request->postInt('exception');
        if ($this->request->isPost() && \Kaleta\Core\PublishOne::many($this->app, 'hours', [$id => null])[$id]['result'] === 'live') {
            return $this->back('The exception is applied.', '', ['tab' => 'company']);
        }

        return $this->back('The proposal no longer exists.', '', ['tab' => 'company'], 'chyba');
    }

    /** Discards an exception Claude proposed (3.2) – the site never used it. */
    protected function actionHoursDiscard(): Response
    {
        if ($this->request->isPost()) {
            \Kaleta\Core\Hours::discard($this->app, $this->request->postInt('exception'));
        }

        return $this->back('The proposal is discarded.', '', ['tab' => 'company']);
    }

    /** A door sign for an exception, printable in a new tab (2.10, Core\HoursSign) – GET that only renders, so the demo shows it too. */
    protected function actionHoursSign(): Response
    {
        $exception = \Kaleta\Core\Hours::find($this->db, $this->request->getInt('exception'));
        if ($exception === null) {
            return $this->error('The exception no longer exists.', 404);
        }
        $urls = [];
        foreach (\Kaleta\Core\HoursSign::FORMATS as $format) {
            $urls[$format] = $this->url('hours_sign', ['exception' => $exception['id']] + ($format === 'a4' ? [] : ['format' => $format]));
        }

        // its own inline styles and the Print button script, nothing else may run – like the report preview
        return new Response(\Kaleta\Core\HoursSign::render($this->app, $exception, $this->request->get('format'), $urls), 200, ['Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: https: http:; script-src 'self'; frame-ancestors 'self'; base-uri 'none'"]);
    }
}
