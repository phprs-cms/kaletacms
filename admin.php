<?php
/**
 * Kaleta - admin.
 * URLs look like admin.php?module=news&action=edit&id=5.
 */

declare(strict_types=1);

require __DIR__ . '/system/bootstrap.php';

$app = Kaleta\Core\App::boot();
$response = (new Kaleta\Admin\Kernel($app))->handle();
// 3.15 (N10): after a change that can put content on the site, files waiting for approval that published content now uses
// go public (Core\MediaStaging) – only for the sections that show content (N315-5: never after every POST)
// 4.0 (CORE-13): on a database below the baseline Admin\Kernel answered with one page and nothing runs after it either
$belowBaseline = Kaleta\Core\Migration::belowBaseline($app->db()) !== null;
if (!$belowBaseline && $app->request->isPost() && $app->auth()->user() !== null && !in_array($app->request->get('action'), Kaleta\Admin\Kernel::DRAFT_ACTIONS, true)
    && (in_array($app->request->get('module'), Kaleta\Admin\Kernel::PUBLISHING_MODULES, true) || $app->request->get('action') === 'account')) {
    Kaleta\Core\MediaStaging::promotePublished($app->db());
}
// forms may submit only to the site itself; the exception is consent to connecting an application (OAuth): after submitting,
// the browser goes to the application's return URL (claude.ai, localhost for Claude Code) and CSP form-action guards this redirect too
$headers = $response->headers;
$formTargets = "'self'" . (preg_match('#^https?://[a-z0-9.\[\]:-]+$#iD', $headers['X-Kaleta-Form-Action'] ?? '') ? ' ' . $headers['X-Kaleta-Form-Action'] : '');
unset($headers['X-Kaleta-Form-Action']);
// admin: nothing from it belongs in the browser or proxy cache, and it may run only its own scripts (no inline, no third-party)
(new Kaleta\Core\Response($response->body, $response->status, $headers + [
    'Cache-Control' => 'no-store, private',
    'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; media-src 'self' https:; "
        . "frame-src 'self' https:; connect-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; form-action {$formTargets}; frame-ancestors 'self'",
] + ($app->request->isHttps() ? ['Strict-Transport-Security' => 'max-age=15552000'] : []) + Kaleta\Core\TestSeams::headers($app->db())))->send();
if (!$belowBaseline) {
    Kaleta\Core\Webhook::afterResponse($app); // e.g. a just-published news item
    Kaleta\Core\Mail::afterResponse($app); // e.g. the password reset link – queued, so the answer's timing reveals no account (3.3.3)
    Kaleta\Core\Contacts::afterResponse($app); // 3.28: a booking entered by hand joins its customer
    Kaleta\Core\Notifications::afterAdminResponse($app); // 3.24: the light background jobs, as a visit runs them – reminders on a site without cron
}
