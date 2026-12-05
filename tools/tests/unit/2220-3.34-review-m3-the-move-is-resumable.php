<?php

declare(strict_types=1);

/* ---------- 3.34 review M3: the move of job enquiries (0120 and its resumable runs are gone with 4.0) ---------- */
check('[source-pin] 3.34 review M3: the customer clean-up comes from the data (source_contact_id)', [
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Core/ApplicationMove.php'), 'public static function forgetLoneContacts(Db $db): int'),
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/sql/schema.sql'), 'source_contact_id INT UNSIGNED NULL')],
    [true, true]);
check('4.0 SCHEMA-3: the resumable runs of 3.x data migrations and the move of 0120 left no state behind (no setting, no continuation, no moving notice)', [
    array_key_exists('data_migrations_unfinished', Kaleta\Core\Settings::DEFAULTS), array_key_exists('applications_move_until', Kaleta\Core\Settings::DEFAULTS),
    method_exists(Kaleta\Core\Migration::class, 'onlyUnfinished'), property_exists(Kaleta\Core\Migration::class, 'seconds'), property_exists(Kaleta\Core\Migration::class, 'visitor'),
    method_exists(Kaleta\Core\ApplicationMove::class, 'movingCondition'), method_exists(Kaleta\Core\ApplicationMove::class, 'movingLeft')],
    [false, false, false, false, false, false, false]);
check('[source-pin] 3.34 second review N6: the enquiries moved to Applications stay out of Enquiries (list, detail, counts, the dashboard, MCP)', [
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Modules/Enquiries.php'), "\$whereParts = 'WHERE ' . implode(' AND ', \$conditions) . ' AND ' . \$this->visibleHere();"),
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Modules/Enquiries.php'), "\$p = \$this->findVisible(\$this->request->getInt('id'), '*');"),
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Modules/Enquiries.php'), "EnquiryVisibility::NOT_SPAM . EnquiryVisibility::stillMoving(\$db, \$settings)"),
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Admin/Kernel.php'), '\Kaleta\Core\EnquiryVisibility::visible($db, $this->app->settings(), isset($modules[\Kaleta\Core\Applications::SECTION]))'),
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Mcp/Handlers/EnquiryAndPopupTools.php'), '$whereParts[] = \Kaleta\Core\EnquiryVisibility::visible($db, $siteSettings, $auth->hasModule(\Kaleta\Core\Applications::SECTION));')],
    [true, true, true, true, true]);
