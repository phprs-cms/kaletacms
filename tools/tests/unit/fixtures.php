<?php
/**
 * Shared fixtures of the unit tests (3.59): what more than one NNNN-*.php file needs, as named functions. bootstrap.php
 * loads this file, so every unit file can run alone (php tools/unit-tests.php <filter>) and never reads a variable an
 * earlier file prepared. A file that needs one of these calls it (often bound to the variable name it used before, e.g.
 * $reportSettings = unit_settings(...);). See tools/tests/README.md.
 */

declare(strict_types=1);

/**
 * The parity map (moved from 0110, which runs the guard; 4490 and 5140 read single entries): every admin action is a read
 * ('read'), an MCP tool, or 'admin: <reason>'. A new admin action needs its row here.
 *
 * @return array<string, array<string, string>>
 */
function unit_admin_parity(): array
{
    $readOnly = 'read';
    $builderParity = [
        'build_ai_section' => 'admin: AI helper of the builder – Claude writes the content itself', 'build_ai_text' => 'admin: AI helper of the builder – Claude writes the content itself',
        'build_class' => 'save_classes', 'build_delete_section' => 'delete_section', 'build_discard' => 'discard_draft', 'build_publish' => 'publish_build',
        'build_restore' => 'restore_build_version', 'build_save' => 'save_build', 'build_save_section' => 'save_section', 'build_section' => 'insert_section',
        'build_share' => 'preview_link', 'build_versions' => $readOnly, 'builder' => $readOnly, 'build_comment_resolve' => 'resolve_draft_comment',
        'build_package' => $readOnly, 'build_choices' => $readOnly, 'build_compare' => $readOnly, 'build_paste' => 'admin: paste from the system clipboard of another Kaleta site – Claude inserts elements with save_build or edit_build and brings classes with save_classes',
    ];
    $formActions = ['list', 'save', 'test_mail', 'domain_check']; // the shared settings form (Admin\SettingsForm)
    $settingsParity = ['list' => $readOnly, 'save' => 'update_settings', 'download_backup' => $readOnly, 'backup' => 'admin: backups', 'restore_backup' => 'admin: backups',
        'delete_backup' => 'admin: backups', 'media_backup' => 'admin: backups', 'delete_log' => 'admin: error log', 'check' => 'admin: updates', 'update' => 'admin: updates', 'forget_updates' => 'admin: updates', 'update_major' => 'admin: updates (a major version only on an explicit action, 3.15)',
        'vault_move' => 'admin: the encryption key goes into config.php – never through a connection (3.15, N42)',
        'backup_key' => 'admin: the recovery key of the encrypted off-site backups is shown only to an administrator, never through a connection (3.28, D-W12)',
        'backup_key_download' => 'admin: the recovery key of the encrypted off-site backups is shown only to an administrator, never through a connection (3.28, D-W12)',
        'backup_key_confirm' => 'admin: only the administrator who saved the recovery key can confirm it (3.28, D-W12)',
        'backup_key_new' => 'admin: a new recovery key is the administrator\'s security decision (3.28, D-W12)',
        'backup_key_use' => 'admin: a kept recovery key is put back by the administrator, never through a connection (3.28, D-W12)',
        'remote_list' => $readOnly, // 3.57: the off-site database copies, listed
        'remote_fetch' => 'admin: restore overwrites the site – an off-site copy is downloaded for it only by the administrator, never through a connection (3.57)',
        'remote_files' => 'admin: restore overwrites the site – bringing back files from the off-site copy is the administrator\'s step after a restore (3.57)',
        'remote_files_next' => 'admin: restore overwrites the site – the next batch of bringing back files from the off-site copy (3.57)',
        'new_signing_key' => 'admin: a new signing key withdraws every signed link of the site – a security decision of the administrator (3.19.1, N84)',
        'config_permissions' => 'admin: the file permissions of config.php are the server\'s, never set through a connection (3.19.1, N83)', 'user_ini' => 'admin: a .user.ini with larger upload limits is a file of the server, never written through a connection (3.22, C14)', 'instructions_seen' => 'admin: an administrator has looked at the changed instructions for Claude (3.15, N44)',
        'delete_backup' => 'admin: backups', 'media_backup' => 'admin: backups', 'delete_log' => 'admin: error log', 'check' => 'admin: updates', 'update' => 'admin: updates', 'forget_updates' => 'admin: updates',
        'test_mail' => 'admin: mail server settings', 'domain_check' => 'admin: the domain and mail watch runs on its own once a day', 'test_webhook' => 'admin: webhooks (addresses and the signing secret stay out of MCP)',
        'retry_webhook' => 'admin: webhooks (addresses and the signing secret stay out of MCP)', 'new_webhook_secret' => 'admin: webhooks (addresses and the signing secret stay out of MCP)',
        'firewall_unblock' => 'admin: the firewall is a security setting (2.8) – not over MCP',
        'hours_add' => 'save_hours_exception', 'hours_delete' => 'delete_hours_exception', 'hours_sign' => $readOnly,
        'hours_apply' => 'save_hours_exception', 'hours_discard' => 'delete_hours_exception', // a proposal from a drafts-only connection (3.2)
        'fleet_pair' => 'admin: which console a site reports to is a security decision (2.9)', 'fleet_send' => 'admin: the site reports every hour on its own',
        'fleet_updates' => 'admin: who decides about updates is a security decision (2.9)', 'fleet_unpair' => 'admin: which console a site reports to is a security decision (2.9)',
        'fleet_kit' => 'admin: receiving the console\'s design kit is an opt-in of the site (2.16); site_info reports the version that arrived',
        'fleet_titles' => 'admin: what the site tells its console is the administrator\'s decision (3.16)',
        'report_preview' => $readOnly, 'report_send' => 'admin: the monthly report goes to e-mail addresses that stay out of MCP (2.9) – Claude reads the same numbers with get_stats and get_health',
        'report_view' => 'get_monthly_report', 'report_download' => 'get_monthly_report', // 3.16: the archive – Claude reads the same data and print_url
        'report_rebuild' => 'admin: rebuilding an archived month replaces the stored report with what the data still hold (3.16) – the administrator decides after the warning',
        'cookie_scan' => 'admin: the cookie scan runs daily on its own (2.14); Claude reads the table in processing_record', 'processing_record' => 'processing_record',
        'accessibility_statement' => 'admin: the draft page is the administrator’s step (2.14); Claude reads the text with accessibility_statement',
        'time_zone' => 'admin: the time zone and converting the saved dates are the administrator’s decision (3.12) – update_settings does not change the zone',
        'retention' => 'admin: a shorter period is confirmed on a screen by the administrator; cookies_log_months alone is also set by update_settings, only to a longer period'];
    // 3.28: the MCP tools of Customers come with agent A's branch; until both are merged the admin actions name them as admin-only
    // (after the merge this falls back to the plain tool names – the lead may inline them)
    $contactTool = fn (string $tool): string => in_array($tool, Kaleta\Mcp\Translator::names(), true) ? $tool : 'admin: ' . $tool . ' (the MCP tool of 3.28)';
    // 3.31: the MCP tools of the Pipeline come with agent A's branch – the same fallback until both are merged
    $dealTool = fn (string $tool): string => in_array($tool, Kaleta\Mcp\Translator::names(), true) ? $tool : 'admin: ' . $tool . ' (the MCP tool of 3.31)';
    $parity = [
        'pages' => $builderParity + ['list' => $readOnly, 'new' => $readOnly, 'edit' => $readOnly, 'export' => $readOnly, 'save' => 'update_page', 'save_text' => 'update_page',
            'delete' => 'trash_page', 'restore' => 'restore_from_trash', 'delete_permanently' => 'admin: the trash empties itself after 30 days',
            'duplicate' => 'admin: a copy of a page – Claude creates the page and saves the build', 'import' => 'admin: upload of a page export file',
            'build_text' => 'admin: back from the builder to a text page', 'restore_version' => 'admin: text revisions of a text page',
            'translations' => 'translation_status', 'bulk' => 'update_page',
            'owner' => 'assign', // 3.24: the responsible person of a published page for someone who may not save its settings
            'comment' => 'admin: the team’s thread on a page (3.26) – a person writes it; Claude gets the comments over MCP with the work tools',
            'texts' => 'edit_build', // 4.0.7: the texts of a built page as a form for a phone
            'task' => 'save_task'], // 3.27: the tasks of a page in its settings – Claude saves and completes them with save_task / complete_task
        'news' => ['list' => $readOnly, 'new' => $readOnly, 'edit' => $readOnly, 'compare' => $readOnly, 'versions' => $readOnly, 'search_json' => $readOnly,
            'save' => 'update_news', 'save_text' => 'update_news', 'delete' => 'trash_news', 'restore' => 'restore_from_trash', 'delete_permanently' => 'admin: the trash empties itself after 30 days',
            'draft' => 'admin: autosave of the editor', 'duplicate' => 'admin: a copy of a news item – Claude creates a new one', 'links' => 'admin: link check runs on its own',
            'assistant' => 'admin: AI helper – Claude writes the text itself', 'translate' => 'admin: AI translation – Claude translates and uses create_news', 'bulk' => 'update_news',
            'social_save' => 'update_social_draft', 'social_posted' => 'admin: the person who posted it marks it', 'social_suggest' => 'admin: AI helper – Claude polishes the drafts itself with update_social_draft'],
        'broken_links' => ['list' => 'list_broken_links', 'links' => 'admin: link check runs on its own'], // 3.20 (C20): the News screen under Site care; links = "Check again" posting back to it (N320-5)
        'collections' => $builderParity + ['list' => $readOnly, 'new' => $readOnly, 'preset' => 'create_collection', 'edit' => $readOnly, 'items' => $readOnly, 'item' => $readOnly,
            'publish_page' => 'update_page', // 3.20 (C5): publishing the listing page from the items screen
            'save' => 'update_collection', 'delete' => 'delete_collection', 'save_item' => 'save_collection_item', 'delete_item' => 'delete_collection_item',
            'restore_item' => 'restore_from_trash', 'delete_item_permanently' => 'admin: the trash empties itself after 30 days', 'duplicate_item' => 'admin: a copy of an item – Claude saves a new one',
            'restore_item_version' => 'restore_item_version', 'signature' => 'get_email_signature', 'notice_log' => 'list_notice_log', 'bulk_items' => 'save_collection_item',
            'save_order' => 'save_collection_item', // 4.0.1: the order typed in the list – Claude sends the order of each item
            'number_items' => 'save_collection_item', // 4.3.2: 10, 20, 30… for a long list – Claude sends the same numbers with the items
            // 3.7: the CSV/JSON import of items – the same rows Claude sends with save_collection_items (dry_run = the preview)
            'import' => $readOnly, 'import_preview' => $readOnly, 'import_upload' => 'save_collection_items', 'import_map' => 'save_collection_items',
            'import_progress' => 'save_collection_items', 'import_delete' => 'admin: removing the record of an import',
            // 3.7: collection categories
            'categories' => 'list_collection_categories', 'category' => $readOnly, 'save_category' => 'save_collection_category', 'delete_category' => 'delete_collection_category',
            'comment' => 'admin: the team’s thread on an item (3.26) – a person writes it; Claude gets the comments over MCP with the work tools',
            'task' => 'save_task', // 3.27: the tasks of an item in its form
            // 4.0.14: positions of items from their addresses (Builder\Geocoding)
            'positions' => $readOnly, 'positions_run' => 'geocode_collection_items', 'positions_save' => 'save_collection_item'],
        // 2.15: requests to Claude – staff write them in the admin (not over MCP: a request is what a person asks Claude), Claude reads and answers them
        'requests' => ['list' => 'list_requests', 'new' => $readOnly, 'save' => 'admin: a request is written by a person for Claude – Claude reads it with list_requests', 'detail' => 'list_requests',
            'reply' => 'admin: the requester answers Claude in the request; Claude answers with update_request', 'status' => 'update_request', 'reviewed' => 'admin: only a person confirms what Claude finished', 'again' => 'admin: a request whose changes were taken back goes to Claude again only by a person',
            'publish' => 'admin: 4.4.0 – a person publishes the ticked drafts of a request; Claude publishes with publish_build, update_news and save_collection_item when asked', 'undo' => 'undo_agent_session',
            'file' => 'admin: a colleague downloads a private attachment; Claude sees it in list_requests (files) and places it with update_request place_files'],
        'enquiries' => ['list' => $readOnly, 'detail' => $readOnly, 'csv' => $readOnly, 'attachment' => $readOnly, 'note' => 'update_enquiry', 'status' => 'update_enquiry', 'waiting' => 'update_enquiry', 'triage' => 'update_enquiry', 'testimonial' => 'request_testimonial', 'reply' => 'reply_to_enquiry', 'personal' => 'erase_personal_data',
            'bulk' => 'update_enquiry', 'delete' => 'delete_enquiry', 'settings' => 'admin: how long enquiries are kept',
            'to_application' => 'admin: moving an enquiry with its attachments into Applications (3.34) is a person’s decision about personal data – CVs never pass through Claude', 'anonymise' => 'admin: blanking a person from an enquiry is the owner’s decision about personal data (2.14)',
            'comment' => 'admin: editing or deleting one’s own note (3.26) – notes are added with update_enquiry add_note',
            'task' => 'save_task', // 3.27: the tasks and follow-ups of an enquiry
            // 3.49 A: saved replies – Claude reads them with get_email_signature; the files of a reply (reply above) are chosen in the admin only (D6)
            'saved_replies' => $readOnly, 'saved_reply_json' => $readOnly,
            'saved_replies_save' => 'admin: the firm’s own reply texts are written by a person; Claude reads them with get_email_signature'],
        // 3.0: online booking – bookings are personal data (the Bookings section), the set-up is the administrator's
        'bookings' => ['list' => $readOnly, 'detail' => $readOnly, 'new' => $readOnly, 'status' => 'cancel_booking', 'confirm' => 'confirm_booking', 'decline' => 'decline_booking', 'propose' => 'propose_booking_times', 'anonymise' => 'admin: blanking a person from a booking is the owner’s decision about personal data',
            'create' => 'admin: a booking taken by phone is entered by the person who took the call – customers’ personal data never come from Claude', 'services' => $readOnly, 'service_save' => 'save_booking_service',
            'service_delete' => 'admin: removing a service is the administrator’s decision; save_booking_service switches it off', 'staff' => $readOnly, 'staff_edit' => $readOnly, 'staff_save' => 'save_booking_staff', 'book_page' => 'create_page',
            'staff_delete' => 'admin: removing a person is the administrator’s decision; save_booking_staff switches them off', 'off_save' => 'save_booking_staff', 'off_delete' => 'save_booking_staff', 'settings' => 'update_settings',
            'staff_link' => 'admin: linking booking people to accounts by e-mail – user accounts are the administrator’s matter, the account of a person is not part of the published save_booking_staff schema'], // 3.49 B: "Link by e-mail" (review C8)
        // 4.1.0: Pre-orders – the day and an order are reads; the counter's steps and the set-up stay with the people of the restaurant
        'preorders' => ['list' => $readOnly, 'print' => $readOnly, 'detail' => $readOnly,
            'status' => 'admin: the kitchen moves an order through preparing and ready on its own screen – the state of the day is the staff’s',
            'packaging' => 'admin: the counter saves the packaging before the hand-out so the QR code asks for the whole amount – entered by the person who counts it',
            'hand' => 'admin: handing an order out records the packaging and the money taken at the counter – entered by the person who took it',
            'noshow' => 'admin: the counter marks an order not collected; the hourly job "preorders" does it by itself after the slot',
            'undo' => 'admin: taking back a hand-out or a “not collected” marked by mistake changes the money of the day – the counter does it (4.1.2)',
            'cancel' => 'admin: cancelling a pre-order e-mails the customer – a person of the restaurant decides it',
            'settings' => 'admin: the menu collection, pickup hours, payments and the account for QR payments are set in Workspace → Pre-orders, checked there'],
        // 3.28: Customers – Claude reads and changes the same records with list_contacts, get_contact, save_contact (a company too),
        // log_activity and merge_contacts; deleting a record, the CSV import and linking an old record by hand stay with a person
        'contacts' => ['list' => $contactTool('list_contacts'), 'companies' => $contactTool('list_contacts'), 'detail' => $contactTool('get_contact'), 'company' => $readOnly,
            'new' => $readOnly, 'company_new' => $readOnly, 'search_json' => $readOnly, 'company_search_json' => $readOnly, 'export' => $readOnly, 'import' => $readOnly, // 3.49 C: choosing by search
            'save' => $contactTool('save_contact'), 'company_save' => $contactTool('save_contact'), 'activity' => $contactTool('log_activity'), 'merge' => $contactTool('merge_contacts'),
            'delete' => 'admin: deleting a customer for good is an administrator\'s decision – erase_personal_data removes a person on request',
            'company_delete' => 'admin: deleting a company is an administrator\'s decision; its contacts stay',
            'link' => 'admin: an old enquiry or booking linked by hand – the job "contacts" links them by itself',
            'import_upload' => 'admin: a CSV of customers comes through the admin, never over MCP (personal data in bulk)', 'import_run' => 'admin: a CSV of customers comes through the admin, never over MCP (personal data in bulk)',
            'comment' => 'admin: the team’s thread on a customer or a company – a person writes it; Claude gets the comments over MCP with the work tools',
            'task' => 'save_task'],
        // 3.31: the Pipeline – Claude reads and moves the same deals with list_deals, save_deal, move_deal and pipeline_summary; deleting a
        // deal and changing the stages stay with an administrator
        'pipeline' => ['list' => $dealTool('list_deals'), 'detail' => $dealTool('list_deals'), 'new' => $readOnly, 'search_json' => $readOnly, 'stages' => $readOnly,
            'save' => $dealTool('save_deal'), 'move' => $dealTool('move_deal'), 'from_enquiry' => $dealTool('save_deal'), 'resolve_enquiry' => 'update_enquiry',
            'delete' => 'admin: deleting a deal for good is an administrator\'s decision', 'stages_save' => 'admin: the stages of the pipeline are the administrator\'s set-up',
            'comment' => 'admin: the team’s thread on a deal – a person writes it; Claude gets the comments over MCP with the work tools',
            'task' => 'save_task'],
        // 3.34: job applications (Core\Applications) – Claude reads and changes them with list_applications, get_application,
        // update_application and reply_to_application (3.34 B); the file, deletion, the consent, the settings and the move stay admin
        'applications' => ['list' => 'list_applications', 'detail' => 'get_application', 'attachment' => 'admin: a CV is downloaded by a person with the section, never passed to Claude',
            'status' => 'update_application', 'assign' => 'update_application', 'handling' => 'update_application', 'bulk' => 'update_application', 'reply' => 'reply_to_application',
            'consent' => 'admin: the applicant withdrew the consent for future openings – a person records it', 'delete' => 'admin: deleting an application for good is an administrator\'s decision',
            'comment' => 'admin: the team’s notes on an application – a person writes them; Claude adds one with update_application add_note', 'task' => 'save_task',
            'settings' => $readOnly, 'settings_save' => 'admin: the retention, the templates and the switches of applications are the administrator\'s set-up',
            'search_json' => $readOnly, 'move' => $readOnly, 'move_run' => 'admin: moving enquiries of a form to applications or back is the administrator\'s decision about personal data',
            'board' => 'list_applications', 'pool' => 'list_applications', 'stats' => $readOnly, // 3.40
            // 4.0.8: interviews – planned, changed and cancelled with save_interview, read with list_interviews and get_application, told with reply_to_application
            'interviews' => 'list_interviews', 'interview' => 'get_application', 'interview_save' => 'save_interview', 'interview_cancel' => 'save_interview',
            'interview_mail' => $readOnly, 'interview_send' => 'reply_to_application',
            'interview_told' => 'admin: "The applicant already knows" – a person states what they did themselves (a call, a word in person)',
            'interview_ics' => 'admin: the calendar file is downloaded for the person\'s own mail program'],
        // 3.38: quotes and internal prices (Core\Prices, Core\Quotes) – Claude reads and saves prices with list_prices and save_price;
        // the CSV import, the price lists and the settings stay with people (the quote tools come with the quote screens)
        'quotes' => ['list' => 'list_quotes', 'create' => 'save_quote', 'edit' => 'get_quote', 'save' => 'save_quote', 'detail' => 'get_quote', 'status' => 'mark_quote',
            'revise' => 'admin: a revision is a person\'s decision to replace a quote the customer already has (design A8)', 'duplicate' => 'save_quote' /* 3.55 B: get_quote + save_quote under the stricter Claude rules */, 'delete' => 'admin: deleting a quote stays in the administration (design A8)',
            'totals' => $readOnly, 'product_search_json' => $readOnly, 'prices' => 'list_prices', 'prices_save' => 'save_price', 'item_prices_save' => 'save_price', 'prices_export' => 'list_prices',
            'prices_import' => 'admin: a CSV file of prices is uploaded and checked by a person before it is written',
            'prices_import_run' => 'admin: writing a checked CSV import is the decision of the person who checked it',
            'list_save' => 'admin: creating and renaming price lists is the administrator\'s set-up', 'list_archive' => 'admin: archiving a price list is the administrator\'s set-up',
            'list_default' => 'admin: the default price list is the administrator\'s set-up', 'settings' => $readOnly, 'setup' => $readOnly, // 3.45 (U62): Price list set-up
            'settings_save' => 'admin: numbering, VAT, limits and retention of quotes are the administrator\'s set-up',
            'collections_save' => 'admin: which collections feed the internal price list is the administrator\'s set-up (3.42)',
            // 3.40: the tasks of a quote and "Remind me" are tasks (save_task, target quote:<id>); saved line sets are inserted by save_quote (line_set)
            'task' => 'save_task', 'follow_up' => 'save_task',
            'customer_list' => 'admin: which price list a customer gets is a commercial decision a person makes in the customer\'s record',
            'line_set_rename' => 'admin: the saved line sets are the administrator\'s set-up (Quotes → Settings)', 'line_set_delete' => 'admin: deleting a saved line set is the administrator\'s set-up',
            'send' => 'send_quote', // 3.49 A: the files sent with a quote are chosen in the admin only (D6) – send_quote has no parameter for them
            'preview' => $readOnly, 'link' => 'admin: a new customer\'s link for a sent quote is handed over by a person',
            'link_withdraw' => 'admin: withdrawing a customer\'s link is the person\'s decision', 'texts_save' => 'admin: the default texts of quotes are the administrator\'s set-up',
            'pdf' => $readOnly], // 3.40 A: the quote as a PDF file
        // 3.42: internal files (Core\InternalFiles) – Claude lists, reads text documents and saves documents and metadata with the
        // internal-file tools; uploads of binary files, deleting and the folders' audiences stay with people
        'internal_files' => ['list' => 'list_internal_files', 'file' => 'get_internal_file', 'save' => 'save_internal_file', 'search_json' => $readOnly, // 3.49 C
            'link' => 'save_internal_file', 'unlink' => 'save_internal_file', // 3.49 B: link / unlink of a write connection
            'upload' => 'admin: a binary file is uploaded by a person; Claude writes text documents with save_internal_file',
            'replace' => 'admin: a new binary version is uploaded by a person; a text document gets new content with save_internal_file',
            'download' => 'admin: the bytes of an internal file are downloaded by a signed-in person, never passed to Claude',
            'preview' => 'admin: the bytes of an internal file are shown to a signed-in person, never passed to Claude',
            'delete' => 'admin: deleting an internal file with its versions stays with people (administrators or who uploaded it)',
            'folder' => $readOnly, 'folder_save' => 'admin: a folder decides who sees its documents – the administrator\'s set-up',
            'folder_delete' => 'admin: deleting a folder is the administrator\'s set-up'],
        'subscribers' => ['list' => $readOnly, 'csv' => $readOnly, 'delete' => 'admin: subscribers’ addresses stay out of MCP', 'sync' => 'admin: mailing service keys', 'retry' => 'admin: mailing service keys',
            'lift' => 'admin: a person decides that an address works again'], // 3.51
        'newsletters' => ['list' => $readOnly, 'new' => $readOnly, 'edit' => $readOnly, 'preview' => $readOnly, 'save' => 'draft_newsletter', 'test' => 'send_test_newsletter',
            'send' => 'send_newsletter', 'unschedule' => 'send_newsletter', 'delete' => 'delete_newsletter', 'duplicate' => 'draft_newsletter',
            'pause' => 'send_newsletter', 'resume' => 'admin: a person decides whether a stopped send goes on or ends', 'cancel' => 'admin: a person decides whether a stopped send goes on or ends'],
        'categories' => ['list' => $readOnly, 'new' => $readOnly, 'edit' => $readOnly, 'save' => 'update_category', 'delete' => 'delete_category'],
        'tags' => ['list' => $readOnly, 'save' => 'admin: tags are set with news items (update_news)', 'delete' => 'admin: tags are set with news items (update_news)'],
        'media' => ['list' => $readOnly, 'listing' => $readOnly, 'upload' => 'upload_file', 'save' => 'update_media', 'save_caption' => 'update_media', 'bulk' => 'delete_media',
            'replace' => 'admin: a new file behind the same address', 'folder' => 'admin: media folders', 'folder_delete' => 'admin: media folders',
            'cleanup' => 'list_media_without_alt', 'save_alts' => 'update_media', 'shrink' => 'admin: re-encoding a stored image in place (2.14) – Claude uploads a smaller file instead',
            'approve' => 'admin: a person approves a file a drafts-only connection staged (3.15, N10) – publishing the content that uses it does it too', 'discard' => 'delete_media'],
        'appearance' => ['list' => $readOnly, 'preview' => $readOnly, 'tokens' => $readOnly, 'save' => 'update_design_system', 'tokens_import' => 'admin: upload of a design tokens file',
            'publish_look' => 'publish_look', 'discard_look' => 'discard_look', 'restore_look' => 'restore_look_version', 'preview_site' => 'preview_link'],
        'parts' => $builderParity + ['list' => $readOnly, 'variant' => $readOnly, 'save_variant' => 'save_part_variant', 'template' => 'save_part_variant',
            'templates' => $readOnly, 'apply_template' => 'apply_part_template'],
        'menu' => ['list' => $readOnly, 'save' => 'save_menu', 'automatic' => 'save_menu'],
        'components' => $builderParity + ['list' => $readOnly, 'new' => $readOnly, 'edit' => $readOnly, 'save' => 'save_component', 'delete' => 'delete_component', 'from_element' => 'save_component'],
        'popups' => $builderParity + ['list' => $readOnly, 'new' => $readOnly, 'edit' => $readOnly, 'create' => 'save_popup', 'save' => 'save_popup', 'toggle' => 'save_popup',
            'delete' => 'delete_popup', 'reset' => 'admin: resetting the counters'],
        'users' => ['list' => $readOnly, 'new' => $readOnly, 'edit' => $readOnly, 'save' => 'admin: accounts and permissions', 'delete' => 'admin: accounts and permissions', 'password_link' => 'admin: accounts and permissions',
            'reactivate' => 'admin: accounts and permissions', 'revoke_connection' => 'admin: accounts and permissions',
            'handover' => 'admin: handing all of a leaver\'s work over goes with blocking or deleting the account (3.24) – Claude moves one record with assign',
            // 3.42: the team hierarchy – Claude reads it with list_colleagues; departments and absences are the administrator's set-up
            'departments' => 'list_colleagues', 'department_save' => 'admin: departments and who heads them are the administrator\'s set-up (3.42)',
            'department_delete' => 'admin: departments and who heads them are the administrator\'s set-up (3.42)',
            'absence_add' => 'admin: an absence and its deputy are recorded by the person or an administrator (3.42); list_colleagues shows it',
            'absence_delete' => 'admin: an absence and its deputy are recorded by the person or an administrator (3.42)'],
        'my_work' => ['list' => 'my_work', 'team' => 'list_tasks', 'complete' => 'complete_task', 'snooze' => 'save_task', 'task' => 'save_task', 'reassign' => 'save_task', 'task_edit' => 'save_task', 'take' => 'assign', 'summary' => 'team_summary'], // 3.41: the team summary; 3.32 (U35): edit a task, take an enquiry; 3.24; 3.27 tasks (task = New task; reassign = a task nobody has, list_tasks assignee:none)
        'roles' => ['list' => $readOnly, 'new' => $readOnly, 'edit' => $readOnly, 'save' => 'admin: accounts and permissions', 'delete' => 'admin: accounts and permissions'],
        'stats' => ['list' => 'get_stats'], 'changelog' => ['list' => 'list_changes', 'sessions' => 'list_agent_sessions', 'undo' => 'undo_agent_session'], 'audit' => ['list' => 'site_audit'],
        'addons' => ['list' => $readOnly, 'toggle' => 'admin: running code from another developer is the administrator’s decision (3.0)', 'page' => 'admin: pages add-ons add to the administration'],
        'redirects' => ['list' => $readOnly, 'save' => 'save_redirect', 'delete' => 'save_redirect', 'import' => $readOnly, 'import_save' => 'save_redirects', 'clear' => 'admin: clearing the list of 404 addresses', 'ignore' => 'ignore_not_found', 'ignore_all' => 'ignore_not_found',
            'settings' => 'update_settings'],
        'transfer' => ['list' => $readOnly, 'preview' => $readOnly, 'download' => $readOnly, 'export' => $readOnly, 'upload' => 'admin: WordPress import', 'select' => 'admin: WordPress import',
            'run' => 'admin: WordPress import', 'progress' => 'admin: WordPress import', 'images' => 'admin: WordPress import', 'publish_menus' => 'publish_look', 'delete_file' => 'admin: WordPress import', 'delete_export' => 'admin: site export',
            'kaleta' => 'admin: moving a whole site into a new installation', 'kaleta_select' => 'admin: moving a whole site into a new installation',
            'kaleta_run' => 'admin: moving a whole site into a new installation', 'kaleta_delete' => 'admin: moving a whole site into a new installation',
            'web_start' => 'import_website', 'web_progress' => 'import_website', 'web_run' => 'import_website', 'web_delete' => 'admin: removing the record of an import',
            'report_start' => 'migration_report', 'report' => 'migration_report', 'report_delete' => 'admin: removing a saved report',
            'starter_remove' => 'trash_page', // 3.33 (M2): the untouched sample pages to the trash – Claude trashes each one
            'source_upload' => 'admin: structured import (3.0) – the export file comes through the admin, not over MCP', 'source_select' => 'admin: structured import (3.0)',
            'source_preview' => $readOnly, 'source_run' => 'admin: structured import (3.0)', 'source_progress' => 'admin: structured import (3.0)',
            'source_images' => 'admin: structured import (3.0)', 'source_delete' => 'admin: structured import (3.0)',
            'source_fetch' => 'admin: structured import (3.0) – the API token is typed in the admin, kept in the session only, never over MCP'],
        // 3.48: the profiles of Features (?profile=…) are only a preselection of the same form – update_settings extensions covers them
        // 3.61 (ADMIN-3): the screens built on the settings form (Admin\SettingsForm) answer only the actions of their own screen
        'settings' => $settingsParity,
        'extensions' => array_intersect_key($settingsParity, array_flip($formActions)),
        'business' => array_intersect_key($settingsParity, array_flip([...$formActions, 'hours_add', 'hours_delete', 'hours_sign', 'hours_apply', 'hours_discard'])),
        'status' => array_intersect_key($settingsParity, array_flip([...$formActions, 'config_permissions', 'user_ini', 'delete_log'])),
        'claude_settings' => array_intersect_key($settingsParity, array_flip([...$formActions, 'instructions_seen'])),
        'facts' => ['list' => 'list_facts', 'edit' => $readOnly, 'save' => 'save_fact', 'delete' => 'delete_fact', 'claims' => 'find_claims'],
        'notebook' => ['list' => 'read_notebook', 'edit' => $readOnly, 'save' => 'write_notebook', 'pin' => 'write_notebook', 'delete' => 'delete_notebook_entry'],
        // 2.17: scheduled runs – what a routine in Claude does on the site and when is the administrator's decision; Claude only gets the due runs and reports them
        'schedules' => ['list' => $readOnly, 'edit' => $readOnly, 'history' => $readOnly, 'save' => 'admin: a schedule is the administrator\'s instruction to a routine (2.17) – Claude gets the due runs with get_due_agent_runs and reports them with report_agent_run',
            'delete' => 'admin: a schedule is the administrator\'s instruction to a routine (2.17)', 'toggle' => 'admin: a schedule is the administrator\'s instruction to a routine (2.17)'],
        'connectors' => ['list' => 'list_connectors', 'save' => 'admin: credentials of outside services never go through Claude', 'connect' => 'admin: an OAuth sign-in needs the administrator in the browser',
            'callback' => 'admin: an OAuth sign-in needs the administrator in the browser', 'disconnect' => 'admin: credentials of outside services never go through Claude',
            'properties' => 'admin: picking the Search Console property belongs to the connection, next to its credentials', 'property' => 'admin: picking the Search Console property belongs to the connection, next to its credentials',
            'gbp_locations' => 'admin: which Business Profile location the site syncs is the administrator’s choice (2.13)', 'gbp_sync' => 'admin: the daily job does it by itself; the button is for the administrator checking the connection',
            'sheet' => 'admin: the sheet of enquiries is created with the administrator\'s Google sign-in (2.13); Claude sees the status in list_connectors'],
        'blueprints' => ['list' => 'get_blueprint', 'apply' => 'apply_blueprint', 'remove' => 'remove_blueprint', 'answers' => 'save_fact', 'export' => 'export_blueprint'],
        // 2.14: whistleblowing reports are for the chosen readers only – deliberately no MCP tool reads, lists or answers them
        'whistleblowing' => ['list' => 'admin: whistleblowing cases never go through Claude', 'settings' => 'admin: who reads whistleblowing reports is a security decision',
            'detail' => 'admin: whistleblowing cases never go through Claude', 'reply' => 'admin: whistleblowing cases never go through Claude',
            'status' => 'admin: whistleblowing cases never go through Claude', 'attachment' => 'admin: whistleblowing cases never go through Claude',
            'footer_link' => 'save_menu'], // 3.20 (C22): one click adds the form to the footer menu – Claude does the same with save_menu
        'fleet' => ['list' => 'fleet_today', 'inbox' => 'fleet_inbox', 'health' => 'fleet_health', 'workload' => 'fleet_health', 'fix' => 'fleet_health', 'sites' => 'list_sites', 'customers' => 'list_sites', 'detail' => 'get_site',
            'customer' => 'admin: the customers and notes are the owner\'s own bookkeeping on the console (3.17)', 'customer_bulk' => 'admin: the customers and notes are the owner\'s own bookkeeping on the console (3.17)',
            'customer_rename' => 'admin: the customers and notes are the owner\'s own bookkeeping on the console (3.17)', 'pairing_key' => 'admin: pairing a site is a security decision (2.9)', 'ring' => 'admin: the update ring decides when sites install versions',
            'allow' => 'admin: allowing a version on the sites', 'check' => 'admin: the console checks the sites every 5 minutes on its own', 'remove' => 'admin: removing a site from the console',
            'kit' => $readOnly, 'kit_publish' => 'admin: publishing a design kit to a whole fleet is a person\'s decision (2.16); list_sites shows the versions',
            // 3.17: alert rules and the digest decide what leaves the console by e-mail – a person's settings; the reports are read by fleet_report
            'alerts' => $readOnly, 'alerts_save' => 'admin: who gets e-mails from the console and how often is the owner\'s setting (3.17)', 'digest_preview' => $readOnly,
            'reports' => 'fleet_report', 'report_view' => 'fleet_report', 'report_download' => 'fleet_report',
            'report_build' => 'admin: making or rebuilding the fleet reports replaces stored ones – the administrator\'s choice (3.17)',
            // 3.30: a customer's screen reads what list_sites and fleet_plan read; the console tasks are save_task / complete_task
            'customer_detail' => 'fleet_plan', 'task' => 'save_task',
            // 3.39: accepting a state is the operator's decision about a customer's site; fleet_today and fleet_health show it (accepted)
            'accept' => 'admin: accepting a state is the operator\'s decision on the console (3.39); fleet_today shows it', 'unaccept' => 'admin: withdrawing an acceptance is the operator\'s decision (3.39)',
            // 3.30: the inventory, the expiry calendar and the rollout are read by fleet_inventory and fleet_calendar; what they change is the owner's
            'inventory' => 'fleet_inventory', 'inventory_csv' => 'fleet_inventory', 'calendar' => 'fleet_calendar', 'rollout' => 'fleet_inventory',
            'calendar_save' => 'admin: who is reminded of the dates and when is the owner\'s setting (3.30)', 'calendar_feed' => 'admin: a secret calendar link is a person\'s own (3.30)',
            'rollout_save' => 'admin: the delay of each ring decides when sites install versions (3.30)', 'window' => 'admin: the maintenance windows decide when sites install versions (3.30)'],
    ];
    // 3.53 (B4): actions Admin\Kernel answers itself, outside a module – the command palette's search only reads (MCP search reads the same)
    $parity['kernel'] = ['palette_search' => $readOnly];

    return $parity;
}

/** Settings without a database: the given values over a site name and English (the monthly report's fixture of 0110, used widely). */
function unit_settings(array $values): Kaleta\Core\Settings
{
    $s = (new ReflectionClass(Kaleta\Core\Settings::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Core\Settings::class, 'values'))->setValue($s, $values + ['site_name' => 'Testovací firma', 'site_language' => 'en']);

    return $s;
}

/** The data of one monthly report (September 2026) with e-mail addresses that must never get into it. */
function unit_report_data(): array
{
    return ['month' => '2026-09',
        'stats' => ['visits' => 120, 'views' => 300, 'previous_visits' => 100, 'previous_views' => 0, 'pages' => [['path' => '/sluzby', 'n' => 80]], 'sources' => [['site' => 'google.com', 'n' => 40]], 'campaigns' => []],
        'enquiries' => ['total' => 3, 'forms' => [['form' => 'Kontakt jan.novak@visitor.example', 'n' => 3]], 'pages' => [['path' => '/kontakt', 'n' => 3]], 'unanswered' => 2], 'signups' => 1,
        'updates' => [['type' => 'update.applied', 'date' => '2026-09-10 10:00:00', 'message' => 'Version 2.8.0 was installed (from 2.7.0).']],
        'backups' => ['created' => 20, 'failed' => 0, 'last' => '2026-09-30 03:00:00'], 'changes' => ['people' => 12, 'claude' => 7],
        'problems' => [['group' => 'Operation', 'name' => 'Cron', 'state' => 'varovani', 'info' => 'not set up – ask admin@visitor.example']], 'decisions' => ['enquiries' => 2, 'errors' => 0]];
}

/** 3.16: the archived monthly report – unit_report_data() with the work, Claude, security and what waits. */
function unit_report_316(): array
{
    return unit_report_data() + ['schema' => 1, 'generated_at' => '2026-10-01 03:00:00', 'version' => '3.16.0', 'update_channel' => 'stable',
        'requests' => ['created' => 3, 'done' => [['title' => 'Change the hours – ask jana@client.example', 'status' => 'done', 'created' => '2026-09-02 10:00:00', 'done' => '2026-09-03 11:00:00']], 'done_count' => 1,
            'open' => [['title' => 'New price list @janinka', 'status' => 'in_progress', 'created' => '2026-09-20 09:00:00', 'done' => '']], 'open_count' => 2],
        'work' => ['areas' => ['pages' => ['people' => 4, 'claude' => 6], 'look' => ['people' => 1, 'claude' => 0]], 'pages_published' => [['title' => 'Services', 'date' => '2026-09-05 10:00:00', 'by' => 'claude']], 'pages_published_count' => 1,
            'news_published' => [['title' => 'We moved', 'date' => '2026-09-10 08:00:00']], 'news_published_count' => 1, 'look_published' => 1],
        'claude' => ['sessions' => 5, 'calls' => 31, 'undone' => 1, 'runs' => 4, 'run_statuses' => ['ok' => 3, 'missed' => 1],
            'run_list' => [['name' => 'Weekly review', 'task' => 'review', 'date' => '2026-09-28 07:10:00', 'status' => 'ok', 'summary' => 'Fixed 3 descriptions; wrote to owner@client.example']]],
        'security' => ['firewall' => ['probe' => 40, 'rate' => 2], 'sign_ins' => 12, 'failed_sign_ins' => 3, 'events' => ['security.account_suspended' => 1]],
        'audit' => ['kinds' => ['description' => 4, 'link' => 1], 'total' => 5, 'previous' => null, 'fixed' => null, 'new' => null],
        'bookings' => null, 'newsletter' => ['signups' => 1, 'campaigns' => [['subject' => 'September news', 'date' => '2026-09-15 09:00:00', 'sent' => 120]]],
        'open' => ['requests' => 2, 'page_drafts' => 1, 'look_draft' => 1]];
}

/** 3.26.1: unit_report_316() with what it took to run the site and a month of daily visits. */
function unit_report_care_3261(): array
{
    $care = unit_report_316() + ['care' => ['job_runs' => ['domain_watch' => 90, 'security' => 90], 'checks' => ['domain_watch' => 30, 'security' => 31], 'people_changes' => 12, 'offsite_copies' => 20,
        'links_healed' => 1, 'redirects_auto' => 2, 'comments' => 4, 'spam' => 6, 'enquiries_handled' => 2, 'replies' => 3, 'attention' => ['content.review' => 2, 'backup.failed' => 1, 'whatever.else' => 9]]];
    $care['stats']['days'] = array_merge(array_fill(0, 29, 4), [8]);
    $care['stats']['pages'][] = ['path' => '/kontakt', 'n' => 40];

    return $care;
}

/** An admin dictionary of the scripts (image/jazyky/admin-<code>.js) read as JSON. */
function unit_script_dictionary(string $file): array
{
    return json_decode((string) preg_replace('/,\s*\}$/', '}', rtrim(preg_replace('/^[^{]*/', '', (string) file_get_contents($file), 1), " \n;)")), true) ?? [];
}

/** An admin dictionary of the scripts (image/jazyky/admin-<code>.js) read line by line: text => translation. */
function unit_js_dictionary(string $file): array
{
    preg_match_all('/^\t("(?:[^"\\\\]|\\\\.)*"):\s*("(?:[^"\\\\]|\\\\.)*"),?$/m', (string) file_get_contents($file), $m, PREG_SET_ORDER);

    return array_combine(array_map(fn (array $x): string => json_decode($x[1]), $m), array_map(fn (array $x): string => json_decode($x[2]), $m));
}

/** Whether the call throws a RuntimeException (a refused file, a refused value). */
function unit_rejects(callable $f): bool
{
    try {
        $f();

        return false;
    } catch (RuntimeException) {
        return true;
    }
}

/** The items of tools/fixtures/wordpress-sample.xml as WpFile reads them (0360). */
function unit_wp_sample_items(): array
{
    return iterator_to_array((new Kaleta\Core\WpFile(KALETA_ROOT . '/tools/fixtures/wordpress-sample.xml'))->items());
}

/** The import state of tools/fixtures/wordpress-sample.xml after the preview (0360). */
function unit_wp_sample_state(): array
{
    $state = Kaleta\Core\WpImport::newState('wordpress-sample.xml');
    Kaleta\Core\WpImport::analyze($state, 30, KALETA_ROOT . '/tools/fixtures/wordpress-sample.xml');

    return $state;
}

/** The import state of tools/fixtures/wordpress-migration.xml after the preview (0370). */
function unit_wp_migration_state(): array
{
    $state = Kaleta\Core\WpImport::newState('wordpress-migration.xml');
    Kaleta\Core\WpImport::analyze($state, 30, KALETA_ROOT . '/tools/fixtures/wordpress-migration.xml');

    return $state;
}

/** The moment of the fleet console's tests (0600 and the files after it). */
const UNIT_FLEET_NOW = 1_800_000_000;

/** A console row of a site that is up and reported 10 minutes ago, with a backup an hour old (0600). */
function unit_fleet_row(array $more, array $beat = []): array
{
    return $more + ['up' => 1, 'last_seen' => date('Y-m-d H:i:s', UNIT_FLEET_NOW - 600), 'status' => 'ok', 'heartbeat' => (string) json_encode($beat + ['last_backup' => UNIT_FLEET_NOW - 3600, 'cron_last_run' => UNIT_FLEET_NOW - 300])];
}

/** The date $days days from UNIT_FLEET_NOW (0600). */
function unit_fleet_day(int $days): string
{
    return date('Y-m-d', UNIT_FLEET_NOW + $days * 86400 + 3600);
}

/** 3.17: one day of a site's history on the console (0610). */
function unit_fleet_history_day(int $ok, int $failed, int $ms = 0, int $answered = 0, ?int $attention = null, string $reasons = '', string $version = '3.17.0'): array
{
    return ['checks_ok' => $ok, 'checks_failed' => $failed,
        'response_ms_total' => $ms, 'response_count' => $answered, 'attention' => $attention, 'reasons' => $reasons, 'version' => $version];
}

/** Settings with only the secret key, over a database that never connects (0930). */
function unit_settings_with_key(string $key): Kaleta\Core\Settings
{
    $s = (new ReflectionClass(Kaleta\Core\Settings::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Core\Settings::class, 'values'))->setValue($s, ['secret_key' => $key]);
    (new ReflectionProperty(Kaleta\Core\Settings::class, 'db'))->setValue($s, new Kaleta\Core\Db('mysql:host=127.0.0.1;dbname=none', '', '')); // never connects: the key is set

    return $s;
}

/** Settings without a database: the given values over Settings::DEFAULTS (1580). */
function unit_settings_over_defaults(array $values): Kaleta\Core\Settings
{
    $s = (new ReflectionClass(Kaleta\Core\Settings::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Core\Settings::class, 'values'))->setValue($s, $values + Kaleta\Core\Settings::DEFAULTS);

    return $s;
}

/** The records of an importer as "Class:type/status" or "Class:key" (1060). */
function unit_import_kinds(iterable $records): array
{
    return array_map(fn (object $r): string => substr(strrchr(get_class($r), '\\'), 1) . ':' . ($r instanceof Kaleta\Import\Post ? $r->type . '/' . $r->status : $r->key), iterator_to_array($records));
}

/** A fact as Facts caches it (1140). */
function unit_fact(string $key, string $type, string $value): array
{
    return ['key' => $key, 'label' => $key, 'type' => $type, 'value' => $value, 'display' => $value, 'schema' => '', 'source' => '', 'updated' => null, 'builtIn' => false, 'translated' => false];
}

/** 3.3.2 N26: the facts of the site language cached without a database – a text fact "javascript:…", a web address, a phone, tricks. */
function unit_seed_n26_facts(): void
{
    (new ReflectionProperty(Kaleta\Core\Facts::class, 'cache'))->setValue(null, [Kaleta\Core\Language::siteColumn() => ['promo' => unit_fact('promo', 'text', 'javascript:alert(document.domain)'), 'shop' => unit_fact('shop', 'url', 'https://shop.example/a?b=1&c=2'),
        'phone' => unit_fact('phone', 'phone', '+420 123 456 789'), 'tricky' => unit_fact('tricky', 'text', ' JaVa'), 'entity' => unit_fact('entity', 'text', 'jav&#x61;script:alert(1)'),
        'data' => unit_fact('data', 'text', 'data:text/html,<script>alert(1)</script>'), 'name' => unit_fact('name', 'text', 'A "quoted" <name>')]]);
}

/** Every parameter name of every MCP tool (1330), as keys. */
function unit_mcp_parameters(): array
{
    $parameters = [];
    foreach (Kaleta\Mcp\Translator::listAll(Kaleta\Mcp\Tools::definitions()) as $tool) {
        $parameters += array_fill_keys(array_keys((array) $tool['inputSchema']['properties']), true);
    }

    return $parameters;
}

/** Whether a word is a setting update_settings accepts (1330). */
function unit_claude_may_set(string $word): bool
{
    return array_key_exists($word, Kaleta\Core\Settings::DEFAULTS)
        && (Kaleta\Core\Settings::claudeMaySet($word) || in_array($word, ['extensions', 'additional_languages'], true));
}

/** The columns of every table of system/sql/schema.sql, by table name without ka_ (1370). */
function unit_schema_columns(): array
{
    preg_match_all('/CREATE TABLE ka_(\w+) \((.*?)\n\) ENGINE/s', (string) file_get_contents(KALETA_SYSTEM . '/sql/schema.sql'), $tables, PREG_SET_ORDER);
    $columns = [];
    foreach ($tables as [, $table, $body]) {
        preg_match_all('/^\s+([a-z_0-9]+)\s+[A-Z]/m', $body, $c);
        $columns[$table] = array_values(array_diff($c[1], ['PRIMARY', 'UNIQUE', 'KEY', 'INDEX', 'FULLTEXT', 'CONSTRAINT']));
    }

    return $columns;
}

/** 3.38 C: quotes of every kind for the retention rule (2900). */
function unit_quotes_for_retention(): array
{
    return ['draft-old' => ['status' => 'draft', 'updated_at' => '2026-05-11 09:00:00', 'anonymised_at' => null],
        'draft-new' => ['status' => 'draft', 'updated_at' => '2026-05-13 09:00:00', 'anonymised_at' => null],
        'sent-old' => ['status' => 'accepted', 'updated_at' => '2023-11-11 23:00:00', 'anonymised_at' => null],
        'sent-new' => ['status' => 'declined', 'updated_at' => '2023-11-13 00:00:00', 'anonymised_at' => null],
        'done' => ['status' => 'expired', 'updated_at' => '2020-01-01 00:00:00', 'anonymised_at' => '2024-01-01 00:00:00']];
}

/** 3.40 A: an App of a Czech site "Firma 340" without a database (3200). */
function unit_quote340_app(): Kaleta\Core\App
{
    $u340Settings = (new ReflectionClass(Kaleta\Core\Settings::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Core\Settings::class, 'values'))->setValue($u340Settings, ['site_name' => 'Firma 340', 'site_language' => 'cs', 'logo' => '', 'german_register' => '', 'design_system' => '']);
    $u340App = new Kaleta\Core\App([]);
    (new ReflectionProperty(Kaleta\Core\App::class, 'settings'))->setValue($u340App, $u340Settings);

    return $u340App;
}

/** 3.40 A: 40 lines of a quote (3200). */
function unit_quote340_lines(): array
{
    $u340Lines = [];
    for ($u340I = 1; $u340I <= 40; $u340I++) {
        $u340Lines[] = ['code' => 'LS-' . $u340I, 'name' => 'Laserová řezačka ' . $u340I, 'description' => $u340I % 2 === 1 ? 'Montáž a zaškolení obsluhy.' : '', 'quantity' => '2.000', 'unit' => 'ks',
            'unit_price' => '12500.50', 'discount_percent' => $u340I === 2 ? '10.00' : '0.00', 'vat_rate' => '21.00', 'line_net' => '25001.00'];
    }

    return $u340Lines;
}

/** 3.40 A: the snapshot of a sent quote with the 40 lines (3200). */
function unit_quote340_snapshot(): array
{
    return ['v' => 1, 'number' => '2026-0340', 'title' => 'Lasery pro dílnu', 'currency' => 'CZK', 'language' => '', 'vat_mode' => 'standard', 'vat_payer' => true,
        'valid_until' => '2026-12-12', 'discount_percent' => '0.00', 'sent_at' => '2026-11-12 10:00:00',
        'supplier' => ['name' => 'Řezání 340 s.r.o.', 'reg_no' => '12345678', 'vat_id' => 'CZ12345678', 'register' => '', 'street' => 'Údolní 12', 'city' => 'Brno', 'postcode' => '602 00', 'country' => '', 'phone' => '', 'email' => 'info@example.cz'],
        'customer' => ['name' => 'Jiří Dvořák', 'company' => 'Dvořák a syn s.r.o.', 'address' => "Křižíkova 5\n186 00 Praha 8", 'reg_no' => '', 'vat_id' => '', 'email' => 'jiri@example.cz'],
        'intro' => 'Posíláme nabídku podle poptávky.', 'terms' => 'Dodání do 4 týdnů.', 'footer' => 'Řezání 340 s.r.o., zapsaná u KS v Brně', 'lines' => unit_quote340_lines(),
        'totals' => ['net' => '1000040.00', 'vat' => '210008.40', 'gross' => '1210048.40', 'rates' => [['rate' => '21.00', 'net' => '1000040.00', 'vat' => '210008.40']], 'unpriced' => 0]];
}

/**
 * 3.50 B1a: a front kernel on the given settings and request, without a database and without the constructor (which reads
 * the database): enough for the routes that answer from the settings and the request alone (4530, 4531).
 */
function unit_front_kernel(array $settings, array $query = [], array $server = []): Kaleta\Front\Kernel
{
    $app = new Kaleta\Core\App([], new Kaleta\Core\Request($query, [], $server + ['REQUEST_METHOD' => 'GET']));
    $siteSettings = (new ReflectionClass(Kaleta\Core\Settings::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Core\Settings::class, 'values'))->setValue($siteSettings, $settings + ['site_name' => 'Unit site']);
    (new ReflectionProperty(Kaleta\Core\App::class, 'settings'))->setValue($app, $siteSettings);
    $kernel = (new ReflectionClass(Kaleta\Front\Kernel::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Front\Kernel::class, 'app'))->setValue($kernel, $app);

    return $kernel;
}

/** 2.4: the articles of the guide on kaletacms.com (0530, 4652); a new admin module or settings tab needs its article here and in Admin\Guide. */
function unit_guide_articles(): array
{
    return ['install', 'first-steps', 'extensions', 'builder-basics', 'styling-responsive', 'elements', 'page-settings', 'site-appearance', 'classes', 'components',
        'site-parts', 'popups', 'menus', 'collections', 'collection-lists', 'site-search', 'news', 'forms', 'customers', 'pipeline', 'newsletter', 'company-details', 'seo', 'languages',
        'claude-connect', 'claude-capabilities', 'ai-assistant', 'users-roles', 'wordpress-import', 'backups-updates', 'media', 'statistics', 'privacy-cookies', 'email', 'site-health', 'fleet-console', 'industry-blueprints', 'connections', 'addons', 'bookings', 'claude-operator'];
}

/** 3.54 A1: an App over an SQLite copy of the tables (settings and the signed-in person set as the classes cache them) (5000, 5010). */
function unit_newsletter_app(array $settings, ?array $user = ['idu' => 1, 'admin' => 2]): Kaleta\Core\App
{
    $db = new Kaleta\Core\Db('sqlite::memory:', '', '');
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    (new ReflectionProperty($db, 'pdo'))->setValue($db, $pdo);
    $pdo->exec('CREATE TABLE ka_odberatele (ido INTEGER PRIMARY KEY, email TEXT NOT NULL, stav INTEGER NOT NULL, language TEXT NOT NULL DEFAULT \'\', contact_id INTEGER NULL)');
    $pdo->exec('CREATE TABLE ka_restore_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, hash TEXT NOT NULL, created_at TEXT NOT NULL, UNIQUE (kind, hash))');
    $pdo->exec("INSERT INTO ka_restore_ledger (kind, hash, created_at) VALUES ('key', '" . str_repeat('ab', 32) . "', '2026-11-25 10:00:00')"); // the fingerprint key
    $pdo->exec("CREATE TABLE ka_newsletters (id INTEGER PRIMARY KEY, subject TEXT, preheader TEXT DEFAULT '', intro TEXT DEFAULT '', news_mode TEXT DEFAULT 'none', news_count INTEGER DEFAULT 3,
        news_ids TEXT DEFAULT '', button_label TEXT DEFAULT '', button_url TEXT DEFAULT '', language TEXT DEFAULT '', status TEXT DEFAULT 'draft', scheduled_at TEXT NULL,
        audience TEXT NOT NULL DEFAULT 'all', audience_filter TEXT NOT NULL DEFAULT '', author INTEGER NULL, created TEXT NULL, changed TEXT NULL)");
    $pdo->exec('CREATE TABLE ka_deals (id INTEGER PRIMARY KEY, contact_id INTEGER, stage TEXT, closed_at TEXT NULL)');
    $pdo->exec('CREATE TABLE ka_quotes (id INTEGER PRIMARY KEY, contact_id INTEGER, status TEXT, history TEXT)');
    $s = new Kaleta\Core\Settings($db);
    (new ReflectionProperty(Kaleta\Core\Settings::class, 'values'))->setValue($s, $settings + ['site_language' => 'cs', 'additional_languages' => 'en,de', 'extensions' => 'newsletter,jazyky', 'pipeline_stages' => '']);
    (new ReflectionProperty(Kaleta\Core\Settings::class, 'lazyRead'))->setValue($s, array_fill_keys((new ReflectionMethod(Kaleta\Core\Settings::class, 'keysWith'))->invoke(null, 'lazy'), true));
    $auth = (new ReflectionClass(Kaleta\Core\Auth::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Core\Auth::class, 'user'))->setValue($auth, $user);
    $app = (new ReflectionClass(Kaleta\Core\App::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($app, $db);
    (new ReflectionProperty(Kaleta\Core\App::class, 'settings'))->setValue($app, $s);
    (new ReflectionProperty(Kaleta\Core\App::class, 'auth'))->setValue($app, $auth);
    Kaleta\Core\Audience::forgetCustomers();

    return $app;
}

/**
 * 3.56 A2: an SQLite connection put into Db holds one collection "lide": Anna and Bob in group a, Cyril in b, Dana in none
 * (5210, 5212, 5250, 5434). Null without pdo_sqlite. render(node, where = item|page|category, idp, editor) builds the node through
 * Build::html and gives [the texts in brackets, whether the empty text shows, whether the page left the cache].
 *
 * @return array{pdo: PDO, db: Kaleta\Core\Db, list: Closure, render: Closure}|null
 */
function unit_people_collection(): ?array
{
    if (!extension_loaded('pdo_sqlite')) {
        return null;
    }
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    $unquote = fn (mixed $v): mixed => $v; // SQLite's JSON_EXTRACT already gives the bare value
    if (class_exists(Pdo\Sqlite::class)) { // PHP 8.4+
        $pdo = Pdo\Sqlite::connect('sqlite::memory:', null, null, $options);
        $pdo->createFunction('JSON_UNQUOTE', $unquote, 1);
    } else { // PHP 8.3
        $pdo = new PDO('sqlite::memory:', null, null, $options);
        $pdo->sqliteCreateFunction('JSON_UNQUOTE', $unquote, 1);
    }
    $pdo->exec('CREATE TABLE ka_nastaveni (promenna TEXT, hodnota TEXT)');
    $pdo->exec("CREATE TABLE ka_kolekce (idk INTEGER PRIMARY KEY, nazev TEXT, seo_link TEXT, pole TEXT, detail INTEGER, preset TEXT DEFAULT '')");
    $pdo->exec('CREATE TABLE ka_kolekce_polozky (idp INTEGER PRIMARY KEY, idk INTEGER, nazev TEXT, seo_link TEXT, data TEXT, datum TEXT, poradi INTEGER, zobrazit INTEGER, jazyk TEXT, smazano TEXT, obrazek TEXT)');
    $pdo->exec('CREATE TABLE ka_komponenty (idm INTEGER PRIMARY KEY, nazev TEXT, stavba TEXT, stavba_koncept TEXT, vlastnosti TEXT)');
    $insert = $pdo->prepare('INSERT INTO ka_kolekce VALUES (?, ?, ?, ?, 1, \'\')');
    $insert->execute([1, 'Lidé', 'lide', json_encode([['klic' => 'skupina', 'popisek' => 'Skupina', 'typ' => 'text'], ['klic' => 'telefon', 'popisek' => 'Telefon', 'typ' => 'text']])]);
    $insert = $pdo->prepare("INSERT INTO ka_kolekce_polozky VALUES (?, 1, ?, ?, ?, '2026-01-15 10:00:00', ?, 1, '', NULL, '')");
    foreach ([[1, 'Anna', 'anna', ['skupina' => 'a']], [2, 'Bob', 'bob', ['skupina' => 'a']], [3, 'Cyril', 'cyril', ['skupina' => 'b']], [4, 'Dana', 'dana', []]] as [$id, $name, $seo, $data]) {
        $insert->execute([$id, $name, $seo, json_encode($data, JSON_FORCE_OBJECT), $id]);
    }
    $db = new Kaleta\Core\Db('sqlite::memory:', '', '');
    (new ReflectionProperty(Kaleta\Core\Db::class, 'pdo'))->setValue($db, $pdo);
    $columns = new ReflectionProperty(Kaleta\Core\SearchIndex::class, 'columns');
    $columns->setValue(null, ['ka_kolekce_polozky' => 'idp, idk, nazev, seo_link, data, datum, poradi, zobrazit, jazyk, obrazek'] + $columns->getValue());
    $collection = Kaleta\Builder\Collections::bySlug($db, 'lide');
    $valuesOf = function (int $idp) use ($db, $collection): array {
        $item = (array) $db->one('SELECT * FROM ka_kolekce_polozky WHERE idp = ?', [$idp]);
        $item['data'] = json_decode((string) $item['data'], true) ?: [];

        return [Kaleta\Builder\Collections::values($collection, $item, fn (string $path): string => '/' . $path, $db), $item];
    };
    $list = fn (array $content, array $children = []): array => ['typ' => 'kolekce', 'obsah' => $content + ['kolekce' => 'lide', 'prazdne' => 'Nikdo'],
        'deti' => $children !== [] ? $children : [['typ' => 'nadpis', 'obsah' => ['text' => '[{{nazev}}]']]]];
    // where: item = an item page (itemPage set), page = no item, category = a category page (the item is the category's values, no itemPage)
    $render = function (array $node, string $where = 'item', int $idp = 4, bool $editor = false) use ($db, $valuesOf, $collection): array {
        $app = new Kaleta\Core\App([], new Kaleta\Core\Request([], [], []));
        (new ReflectionProperty(Kaleta\Core\App::class, 'db'))->setValue($app, $db);
        $k = new Kaleta\Builder\Context($app);
        [$values, $item] = $valuesOf($idp);
        $k->item = match ($where) { 'item' => $values, 'category' => ['nazev' => ['Kategorie', 'text'], 'popis' => ['', 'text']], default => null };
        $k->itemPage = $where === 'item' ? ['kolekce' => $collection, 'polozka' => $item] : null;
        $k->editor = $editor;
        $html = Kaleta\Builder\Build::html(Kaleta\Builder\Build::sanitize(['deti' => [$node]])[0], $k);
        preg_match_all('/\[([^\]{]+)\]/', $html, $m);

        return [$m[1], str_contains($html, 'Nikdo'), $k->withoutCache];
    };

    return ['pdo' => $pdo, 'db' => $db, 'list' => $list, 'render' => $render];
}

/** 3.7 N37-3: 200 KB of each pathological shape of HTML (an 8.3 site took 11.6 s for 39 KB of <div>) (1280, 1290). */
function unit_pathological_html(): array
{
    return [
        'unclosed div' => str_repeat('<div>', 40000), 'p in button scope' => '<p><button>' . str_repeat('<div>', 40000), 'p soup' => str_repeat('<p>x<p>y</p><p>', 13000),
        'nested formatting' => str_repeat('<b><i><u><s><em><strong>x', 8000), 'reopened formatting' => str_repeat('<p><b>x', 28000),
        'formatting with ids' => implode('', array_map(fn (int $i): string => '<p><b id=' . $i . '>x', range(1, 16000))),
        'misnested a' => str_repeat('<a href=1><b>x<div>', 10000), 'many attributes' => '<p ' . implode(' ', array_map(fn (int $i): string => 'a' . $i . '=1', range(1, 30000))) . '>',
        'unclosed li' => str_repeat('<ul><li>', 25000), 'svg' => '<svg>' . str_repeat('<g>', 30000) . str_repeat('</x>', 20000), 'table' => str_repeat('<table><tr><td>', 13000),
    ];
}
