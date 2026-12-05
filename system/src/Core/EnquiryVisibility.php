<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 3.49: which enquiry rows a read may return – the condition every query on ka_poptavky that returns rows carries (3.34
 * second review N6; unit 2256 lists them). It lived in Admin\Modules\Enquiries (the forwards went in 3.60);
 * Core calls it here, so Core never names the admin module for it (docs/design/code-layers.md).
 */
final class EnquiryVisibility
{
    /**
     * Spam is left out of the list unless asked for (2.12) – the menu badge, the Dashboard count, my work and the team
     * summary do the same (N315-10). Admin\Modules\Enquiries::NOT_SPAM before 3.50.1 (the aliases went in 3.60).
     */
    public const string NOT_SPAM = "kategorie <> 'spam'";

    /**
     * " AND <condition>" for the counts everyone sees (3.34 review M3). 4.0 (SCHEMA-3): the job enquiries migration 0120 had
     * still to move are gone with it, so this is visible() with its one remaining part; the name stays for its callers.
     */
    public static function stillMoving(\Kaleta\Core\Db $db, ?\Kaleta\Core\Settings $settings = null): string
    {
        return ' AND ' . self::visible($db, $settings, false);
    }

    /**
     * The one condition every read of enquiry rows uses (3.34 second review N6; a unit test lists every query on ka_poptavky
     * that returns rows and fails on one without it or an explicit exemption) – never empty: an enquiry with an application
     * twin (an application whose source_enquiry_id and received_at are its idp and date – a database restored from a backup
     * taken around the move, N9) has moved: shown to nobody, and acted on by nobody. $withApplications told apart the job
     * enquiries migration 0120 had still to move (gone in 4.0, SCHEMA-3); it stays for the callers and changes nothing.
     * $table: the name or alias the query gives ka_poptavky.
     */
    public static function visible(\Kaleta\Core\Db $db, ?\Kaleta\Core\Settings $settings, bool $withApplications, string $table = '{poptavky}'): string
    {
        $settings ??= new \Kaleta\Core\Settings($db);
        if ($settings->int('db_version') < 119) {
            return '1 = 1';
        }

        return 'NOT EXISTS (SELECT 1 FROM {applications} twin WHERE twin.source_enquiry_id = ' . $table . '.idp AND twin.received_at = ' . $table . '.datum)';
    }
}
