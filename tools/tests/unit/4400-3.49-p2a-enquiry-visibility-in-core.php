<?php

declare(strict_types=1);

use Kaleta\Admin\Modules\Enquiries;
use Kaleta\Core\EnquiryVisibility;

/* ---------- 3.49 pre-step P2a: the visibility condition of enquiry reads lives in Core\EnquiryVisibility ---------- */
// Enquiries::visible() and stillMoving() moved down to Core (decision D3), so Core\Quotes and the other Core readers no longer
// name the admin module for it; 3.60 (ADMIN-1) dropped the admin forwards – the admin, MCP and the tests call Core.
check('3.60 ADMIN-1: Admin\\Modules\\Enquiries keeps no forward of visible(), stillMoving() or NOT_SPAM – Core\\EnquiryVisibility has them', [
    method_exists(Enquiries::class, 'visible'), method_exists(Enquiries::class, 'stillMoving'), defined(Enquiries::class . '::NOT_SPAM'),
    method_exists(EnquiryVisibility::class, 'visible'), method_exists(EnquiryVisibility::class, 'stillMoving')], [false, false, false, true, true]);

// the condition: a twin by alias after migration 0119, nothing before it
$p2aSettings = new Kaleta\Core\Settings(new Kaleta\Core\Db('mysql:host=127.0.0.1;dbname=none', '', ''));
$p2aValues = new ReflectionProperty(Kaleta\Core\Settings::class, 'values');
$p2aValues->setValue($p2aSettings, ['db_version' => '120', 'applications_move_until' => '']);
$p2aAfter = [EnquiryVisibility::visible($p2aSettings->db(), $p2aSettings, true, 'p')];
$p2aValues->setValue($p2aSettings, ['db_version' => '118', 'applications_move_until' => '']);
check('3.49 P2a: the condition of Core\\EnquiryVisibility (a twin by alias; before migration 0119 nothing to hide)', [
    ...$p2aAfter, EnquiryVisibility::visible($p2aSettings->db(), $p2aSettings, false), EnquiryVisibility::stillMoving($p2aSettings->db(), $p2aSettings)], [
    'NOT EXISTS (SELECT 1 FROM {applications} twin WHERE twin.source_enquiry_id = p.idp AND twin.received_at = p.datum)', '1 = 1', ' AND 1 = 1']);

// no Core file reaches the admin module for the condition any more (the layer test freezes what is left: deleteExpired, deleteAttachments, NOT_SPAM)
$p2aUp = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM . '/src/Core', FilesystemIterator::SKIP_DOTS)) as $p2aFile) {
    if (str_ends_with((string) $p2aFile, '.php') && preg_match('/Modules\\\\Enquiries::(?:visible|stillMoving)\(|\bEnquiries::(?:visible|stillMoving)\(/', (string) file_get_contents((string) $p2aFile)) === 1) {
        $p2aUp[] = basename((string) $p2aFile);
    }
}
check('3.49 P2a: no Core file calls Admin\\Modules\\Enquiries::visible() or stillMoving()', $p2aUp, []);
