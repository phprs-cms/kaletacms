<?php
/**
 * Kaleta - public part of the site.
 */

declare(strict_types=1);

require __DIR__ . '/system/bootstrap.php';

$app = Kaleta\Core\App::boot();
Kaleta\Front\Csp::apply((new Kaleta\Front\Kernel($app))->handle())->send(); // 3.41: the policy of a draft preview

// after the page is sent: notifications about just-published (including scheduled) articles and a check for security updates (at most once per 12 hours)
// 4.0 (CORE-13): nothing after the maintenance page of a database below the baseline
if (Kaleta\Core\Migration::belowBaseline($app->db()) === null) {
    Kaleta\Core\Webhook::afterResponse($app); // a new enquiry goes to the webhook only now – the visitor does not wait
    Kaleta\Core\Contacts::afterResponse($app); // 3.28: a new enquiry, booking or subscription joins its customer – the visitor does not wait
    Kaleta\Core\QuoteIntake::afterResponse($app); // 3.42: a draft quote for a new enquiry about products (after its customer is linked; off by default)
    Kaleta\Core\Mail::afterResponse($app); // 3.26: an e-mail queued by an MCP call (an assignment, a mention, 3.42 review L3: the prepared quote's bell) goes right after its answer
    Kaleta\Core\Notifications::runInBackground($app);
    Kaleta\Core\Updater::runInBackground($app);
}
