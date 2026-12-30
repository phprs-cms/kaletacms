<?php

declare(strict_types=1);

namespace Kaleta\Admin;

/**
 * The change log in words (4.7.0): what the codes of its rows (the columns modul and akce) are called on the screen. The rows
 * themselves never change – a name is given when a row is shown, so rows of older versions, with Czech codes and with actions
 * that are gone, read the same way. A new action needs a line here (a unit test collects the actions of the code and the
 * writing tools of Claude); a code nobody named is shown tidied, never empty.
 */
final class LogNames
{
    /** Places that are no module of the menu, and the module codes of versions before 1.4. */
    private const array AREAS = [
        'asistent' => 'Writing assistant (your own key)', 'mcp' => 'Claude (MCP)', 'claude' => 'Claude (MCP)', 'prihlaseni' => 'Přihlášení', 'ucet' => 'My account',
        'stranky' => 'Pages', 'novinky' => 'News', 'kolekce' => 'Collections', 'kategorie' => 'Categories', 'stitky' => 'Tags and topics', 'intergal' => 'Media', 'poptavky' => 'Enquiries',
        'odberatele' => 'Subscribers', 'vzhled' => 'Site appearance', 'casti' => 'Site parts', 'komponenty' => 'Components', 'popupy' => 'Pop-ups', 'presmerovani' => 'Redirects', 'protokol' => 'Change log',
        'stat' => 'Statistics', 'role' => 'Roles', 'config' => 'Settings', 'rozsireni' => 'Features', 'prenos' => 'Import and export',
    ];

    /** Actions with the same name wherever they happen: code => an admin text. */
    private const array ACTIONS = [
        // records
        'create' => 'created', 'save' => 'uložení', 'update' => 'change', 'delete' => 'smazání', 'duplicate' => 'kopie', 'enabled' => 'turned on', 'disabled' => 'turned off', 'toggle' => 'turned on or off',
        'status' => 'status change', 'bulk' => 'bulk action', 'import' => 'import', 'import_run' => 'import', 'import_progress' => 'import', 'import_map' => 'columns of an import chosen',
        'import_upload' => 'file for an import uploaded', 'import_delete' => 'file for an import deleted', 'export' => 'export', 'export CSV' => 'exported to CSV', 'upload' => 'nahrání', 'download' => 'file downloaded',
        'attachment' => 'attachment downloaded', 'settings' => 'settings changed', 'settings_save' => 'settings changed', 'expired' => 'hidden – no longer valid', 'retention' => 'retention period changed',
        'anonymise' => 'personal data removed', 'test_mail' => 'test e-mail sent', 'domain_check' => 'e-mail domain checked', 'preview' => 'file previewed', 'link' => 'linked', 'unlink' => 'link removed',
        // trash, versions, bulk actions
        'moved to trash' => 'moved to the trash', 'restored from trash' => 'restored from trash', 'restore' => 'restored from trash', 'deleted permanently' => 'deleted permanently', 'delete_permanently' => 'deleted permanently',
        'restore_version' => 'version restored', 'bulk published' => 'published', 'bulk shown' => 'shown on the site', 'shown' => 'shown on the site', 'bulk hidden' => 'hidden from the site', 'bulk moved to trash' => 'moved to the trash',
        'bulk back to draft' => 'back to a draft', 'bulk category' => 'category changed', 'bulk layout marked done' => 'layout marked done', 'layout marked done' => 'layout marked done',
        'edited directly on the site' => 'edited directly on the site', 'save_text' => 'edited directly on the site', 'texts' => 'texts for search engines saved', 'responsible person' => 'responsible person changed',
        'owner' => 'responsible person changed', 'assign' => 'responsible person changed',
        // the builder
        'draft edited' => 'draft edited', 'build_save' => 'draft edited', 'build published' => 'layout published', 'build_publish' => 'layout published', 'build_discard' => 'draft discarded', 'build_restore' => 'version restored',
        'preview shared' => 'draft preview shared', 'build_share' => 'draft preview shared', 'comment resolved' => 'comment resolved', 'build_comment_resolve' => 'comment resolved', 'build_text' => 'back to text',
        'section saved to library' => 'section saved to the library', 'build_save_section' => 'section saved to the library', 'build_delete_section' => 'saved section deleted', 'build_class' => 'shared classes changed',
        'build_section' => 'section added', 'build_package' => 'page exported', 'build_paste' => 'content pasted', 'build_ai_section' => 'section suggested by the assistant', 'build_ai_text' => 'text rewritten by the assistant',
        // comments and tasks at a record
        'comment' => 'comment added', 'comment added' => 'comment added', 'comment edited' => 'comment changed', 'comment deleted' => 'comment deleted', 'task' => 'task changed',
        'task added' => 'task added', 'task done' => 'task done', 'task reopened' => 'task open again', 'task snoozed' => 'task put off', 'task edited' => 'task changed', 'task taken' => 'task taken over',
        'task reassigned' => 'task given to someone else', 'task deleted' => 'task deleted', 'task follow-up added' => 'follow-up task added',
        // content
        'accessibility_statement' => 'accessibility statement saved', 'draft' => 'draft saved', 'translate' => 'translated by the assistant', 'assistant' => 'suggestion of the assistant', 'social draft' => 'social post changed',
        'social_save' => 'social post changed', 'social_posted' => 'social post marked as published', 'social_suggest' => 'social posts suggested', 'links' => 'links checked',
        'preset' => 'collection created from a template', 'publish_page' => 'page of the collection published', 'save_item' => 'collection item saved', 'duplicate_item' => 'collection item copied',
        'delete_item' => 'collection item moved to the trash', 'restore_item' => 'collection item restored from the trash', 'delete_item_permanently' => 'collection item deleted permanently',
        'restore_item_version' => 'version of an item restored', 'bulk_items' => 'bulk action', 'save_order' => 'order changed', 'number_items' => 'items numbered', 'save_category' => 'category saved', 'category saved' => 'category saved',
        'delete_category' => 'category deleted', 'category deleted' => 'category deleted', 'category_shown' => 'category shown', 'notice log CSV' => 'notice log exported to CSV', 'positions' => 'positions on the map saved',
        'positions_save' => 'positions on the map saved', 'positions_run' => 'positions on the map looked up', 'positions found' => 'positions on the map found', 'field added' => 'field added', 'event_next' => 'next date of an event set',
        'folder' => 'složka', 'folder_save' => 'folder saved', 'folder_delete' => 'folder deleted', 'replace' => 'file replaced', 'save_caption' => 'caption changed', 'save_alts' => 'image descriptions saved',
        'alt texts in bulk' => 'image descriptions saved', 'shrink' => 'images made smaller', 'made smaller' => 'image made smaller', 'deleted' => 'files deleted', 'approved' => 'file approved', 'discarded' => 'file refused',
        'from_element' => 'component created', 'reset' => 'counters set to zero', 'automatic' => 'automatic menu', 'template' => 'back to default design', 'apply_template' => 'template applied', 'save_variant' => 'variant saved',
        'publish look' => 'look published', 'publish_look' => 'look published', 'publish menu' => 'menu published', 'publish menus' => 'menus published', 'publish_menus' => 'menus published',
        'discard look draft' => 'look draft discarded', 'discard_look' => 'look draft discarded', 'restore_look' => 'earlier look loaded into the draft', 'tokens_import' => 'design tokens imported',
        // newsletters and subscribers
        'test' => 'test sent', 'send' => 'sent', 'pause' => 'sending paused', 'resume' => 'sending continued', 'cancel' => 'cancellation', 'unschedule' => 'scheduled sending cancelled', 'lift bounce' => 'address allowed again',
        'lift' => 'address allowed again', 'sync' => 'subscribers sent to the mailing service', 'retry' => 'sent again',
        // enquiries, customers, pipeline, quotes
        'reply' => 'reply sent', 'saved replies' => 'saved replies changed', 'saved_replies_save' => 'saved replies changed', 'testimonial' => 'review requested', 'testimonial_request' => 'review requested',
        'triage' => 'enquiry sorted', 'note' => 'note added', 'note added' => 'note added', 'waiting' => 'waiting for the customer', 'customer answered' => 'the customer answered', 'reopened' => 'opened again',
        'to_application' => 'moved to applications', 'personal' => 'personal data of a person', 'personal_data_export' => 'personal data exported', 'personal_data_erase' => 'personal data erased',
        'purge_applications' => 'old applications deleted', 'contact saved' => 'contact saved', 'contact created' => 'contact created', 'activity' => 'activity logged', 'activity logged' => 'activity logged',
        'activity deleted' => 'activity deleted', 'merge' => 'contacts merged', 'company saved' => 'company saved', 'company_save' => 'company saved', 'company created' => 'company created', 'company deleted' => 'company deleted',
        'company_delete' => 'company deleted', 'move' => 'moved elsewhere', 'from_enquiry' => 'deal created from an enquiry', 'stages' => 'stages changed', 'stages_save' => 'stages changed', 'finalise' => 'quote finished',
        'revise' => 'quote opened for changes', 'line_set' => 'line set changed', 'line_set_rename' => 'line set changed', 'line_set_delete' => 'line set deleted', 'price' => 'internal prices changed', 'prices_save' => 'internal prices changed',
        'item_prices_save' => 'internal prices changed', 'price import' => 'prices imported', 'prices_import' => 'file with prices uploaded', 'prices_import_run' => 'prices imported', 'price export' => 'prices exported',
        'price list' => 'price list changed', 'list_save' => 'price list changed', 'list_archive' => 'price list archived or restored', 'list_default' => 'default price list changed', 'collections_save' => 'collections of the price list changed',
        'customer_list' => 'price list of a customer changed', 'link_withdraw' => 'link for the customer withdrawn', 'texts_save' => 'default texts changed', 'follow_up' => 'follow-up task added', 'totals' => 'totals calculated', 'resolve_enquiry' => 'enquiry resolved',
        // applications and interviews
        'handling' => 'handling of the application changed', 'consent' => 'consent changed', 'consent_withdrawn' => 'consent withdrawn', 'consent_renewed' => 'consent renewed', 'deleted_by_applicant' => 'deleted by the applicant',
        'purge' => 'old applications deleted', 'move_run' => 'applications moved', 'interview' => 'interview', 'interview_save' => 'interview saved', 'interview_change' => 'interview changed', 'interview_cancel' => 'interview cancelled',
        'interview_send' => 'interview invitation sent', 'interview_told' => 'interview marked as announced',
        // bookings and pre-orders
        'confirm' => 'booking confirmed', 'decline' => 'booking declined', 'propose' => 'other times proposed', 'done' => 'marked as done', 'no_show' => 'the customer did not come', 'noshow' => 'the customer did not come', 'service_create' => 'service created',
        'service_update' => 'service changed', 'service_save' => 'service saved', 'service_delete' => 'service deleted', 'staff_create' => 'person for bookings added', 'staff_update' => 'person for bookings changed', 'staff_save' => 'person for bookings saved',
        'staff_delete' => 'person for bookings deleted', 'staff_link' => 'people linked with accounts', 'off_create' => 'day off added', 'off_save' => 'day off added', 'off_delete' => 'day off deleted', 'booking page created' => 'booking page created',
        'book_page' => 'booking page created', 'hand' => 'order handed over', 'packaging' => 'packaging changed', 'undo_hand' => 'handing over taken back', 'undo_no_show' => 'not coming taken back',
        // work of the team
        'task_added' => 'task added', 'task_done' => 'task done', 'task_reopened' => 'task open again', 'task_snoozed' => 'task put off', 'task_edited' => 'task changed', 'task_edit' => 'task changed', 'task_reassigned' => 'task given to someone else',
        'reassign' => 'task given to someone else', 'complete' => 'task done', 'snooze' => 'task put off', 'take' => 'enquiry taken over', 'enquiry_taken' => 'enquiry taken over', 'sent' => 'file sent to a customer',
        // Claude
        'new' => 'request added', 'publish' => 'changes of a request published', 'undo' => 'changes taken back', 'undo_session' => 'Claude session undone', 'reviewed' => 'request marked as checked', 'again' => 'request sent again',
        'instructions changed' => 'instructions for Claude changed', 'blueprint instructions changed' => 'instructions of a blueprint changed', 'instructions_seen' => 'instructions for Claude read', 'pin' => 'note pinned or unpinned',
        'app_connect' => 'app connected', 'odpojena aplikace' => 'app disconnected', 'claude_token' => 'Claude token created', 'claude_tool_set' => 'Claude tool set changed', 'auto_revoke' => 'connection revoked automatically',
        'revoke_connection' => 'connection revoked', 'stop_newsletter' => 'sending of a newsletter stopped', 'list_enquiries' => 'enquiries read', 'list_bookings' => 'bookings read',
        // business details and blueprints
        'hours_add' => 'opening hours changed for some days', 'hours_exception' => 'opening hours changed for some days', 'hours_exception_proposed' => 'opening hours for some days proposed', 'hours_apply' => 'proposed opening hours used',
        'hours_exception_applied' => 'proposed opening hours used', 'hours_discard' => 'proposed opening hours refused', 'hours_exception_discarded' => 'proposed opening hours refused', 'hours_delete' => 'changed opening hours deleted',
        'hours_exception_delete' => 'changed opening hours deleted', 'apply' => 'blueprint applied', 'remove' => 'removed', 'answers' => 'answers of a blueprint saved',
        // redirects and links
        'auto' => 'redirect created automatically', 'import_save' => 'redirects imported', 'ignore' => 'missing address ignored', 'ignore_all' => 'missing addresses ignored', 'clear' => 'missing addresses cleared',
        // people and sign-in
        'department_save' => 'department saved', 'department_delete' => 'department deleted', 'absence_add' => 'absence added', 'absence_delete' => 'absence deleted', 'password_link' => 'link to set a password sent',
        'reactivate' => 'account reactivated', 'unblock_revoke' => 'account unblocked, connections revoked', 'block' => 'account blocked', 'auto_block' => 'blocked automatically', 'handover' => 'work handed over',
        'login' => 'přihlášení', 'neuspech' => 'failed attempt', 'obnova-hesla' => 'password reset', 'email_change' => 'e-mail changed', 'password_change' => 'password changed', 'two_factor_on' => 'two-factor sign-in turned on',
        'two_factor_off' => 'two-factor sign-in turned off', 'passkey_add' => 'passkey added', 'passkey_remove' => 'passkey removed', 'passkey_only_on' => 'passkey only turned on', 'passkey_only_off' => 'passkey only turned off',
        'backup_codes_new' => 'new backup codes created', 'passkey_confirm' => 'confirmed with a passkey',
        // settings, backups, updates
        'site_host_change' => 'site moved to another host name', 'time_zone' => 'time zone changed', 'time_zone_converted' => 'saved dates converted to the time zone', 'backup' => 'záloha', 'media_backup' => 'backup of files',
        'download_backup' => 'backup downloaded', 'backup downloaded' => 'backup downloaded', 'delete_backup' => 'backup deleted', 'backup deleted' => 'backup deleted', 'restore_backup' => 'backup restored', 'backup restored' => 'backup restored',
        'remote_list' => 'copies outside the server listed', 'remote_fetch' => 'copy outside the server downloaded', 'off-site copy downloaded' => 'copy outside the server downloaded',
        'files brought back from off-site copy' => 'files brought back from the copy outside the server', 'backup_key' => 'recovery key shown', 'recovery key created' => 'recovery key created', 'recovery key shown' => 'recovery key shown',
        'recovery key downloaded' => 'recovery key downloaded', 'backup_key_download' => 'recovery key downloaded', 'recovery key confirmed' => 'recovery key confirmed', 'backup_key_confirm' => 'recovery key confirmed',
        'new recovery key' => 'new recovery key created', 'backup_key_new' => 'new recovery key created', 'recovery key put back' => 'recovery key put back', 'backup_key_use' => 'recovery key put back',
        'encryption key moved' => 'encryption key moved', 'vault_move' => 'encryption key moved', 'new signing key' => 'new signing key created', 'new_signing_key' => 'new signing key created', 'firewall_unblock' => 'address unblocked',
        'check' => 'checked for updates', 'forget update information' => 'update information cleared', 'forget_updates' => 'update information cleared', 'update_major' => 'system update',
        'report_send' => 'monthly report sent', 'report_rebuild' => 'report made again', 'report_build' => 'report made', 'test_webhook' => 'test webhook sent', 'retry_webhook' => 'webhook sent again',
        'new webhook secret' => 'new webhook secret created', 'new_webhook_secret' => 'new webhook secret created', 'cookie_scan' => 'cookies checked', 'config.php permissions' => 'permissions of config.php corrected',
        'config_permissions' => 'permissions of config.php corrected', 'user_ini' => 'upload limit raised', '.user.ini' => 'upload limit raised', '.htaccess' => 'upload limit raised', 'delete_log' => 'error log deleted',
        'property' => 'Google property chosen', 'properties' => 'Google properties loaded', 'gbp_locations' => 'places of the business profile loaded', 'gbp_sync' => 'business profile updated', 'connect' => 'service connected', 'sheet' => 'sheet for enquiries set', 'disconnect' => 'service disconnected',
        // import and export of the site
        'starter_remove' => 'sample pages moved to the trash', 'sample pages to the trash' => 'sample pages moved to the trash', 'language version added for the import' => 'language version added for the import',
        'import of a Kaleta export' => 'site imported from an export', 'kaleta' => 'import of an export prepared', 'kaleta_select' => 'export for an import chosen', 'kaleta_run' => 'site imported from an export', 'kaleta_delete' => 'file for an import deleted',
        'web_start' => 'import of a website started', 'web_progress' => 'import of a website', 'web_run' => 'website imported', 'web_delete' => 'import of a website deleted', 'report_start' => 'check of the old site started',
        'report' => 'check of the old site', 'report_delete' => 'check of the old site deleted', 'select' => 'file for an import chosen', 'delete_file' => 'file for an import deleted', 'run' => 'import', 'progress' => 'import',
        'images' => 'images of an import downloaded', 'source_upload' => 'file for an import uploaded', 'source_select' => 'file for an import chosen', 'source_fetch' => 'file for an import downloaded', 'source_delete' => 'file for an import deleted',
        'source_run' => 'import', 'source_progress' => 'import', 'source_images' => 'images of an import downloaded', 'delete_export' => 'export deleted',
        // whistleblowing
        'setup' => 'settings changed', 'footer_link' => 'link in the footer changed',
        // the console of several sites
        'fleet_pair' => 'connected to a console', 'fleet_unpair' => 'disconnected from the console', 'fleet_send' => 'state sent to the console', 'fleet_updates' => 'updates from the console turned on or off',
        'fleet_kit' => 'shared content from the console turned on or off', 'fleet_kit_received' => 'shared content received from the console', 'fleet_request_titles' => 'names of requests for the console turned on or off',
        'fleet_titles' => 'names of requests for the console turned on or off', 'accept' => 'finding accepted', 'unaccept' => 'finding no longer accepted', 'customer' => 'customer of a site changed',
        'customer_bulk' => 'customer of several sites changed', 'customer_rename' => 'customer renamed', 'pairing_key' => 'pairing key created', 'ring' => 'group for updates changed', 'allow' => 'update allowed', 'allow_update' => 'update allowed',
        'kit_publish' => 'shared content published', 'alerts' => 'alerts changed', 'alerts_save' => 'alerts changed', 'inventory_csv' => 'inventory exported to CSV', 'calendar_save' => 'reminders changed',
        'calendar_reminders' => 'reminders changed', 'calendar_feed' => 'calendar link changed', 'rollout' => 'plan of updates changed', 'rollout_save' => 'plan of updates changed', 'window' => 'time for updates changed',
        // the writing assistant
        'titulky' => 'headlines suggested', 'perex' => 'introductions suggested', 'seo' => 'descriptions for search engines suggested', 'korektura' => 'text proofread', 'prispevky' => 'social posts suggested',
        'alt' => 'image description suggested',
        // versions before 1.4 wrote Czech codes
        'uloz' => 'uložení', 'smaz' => 'smazání', 'smaz_natrvalo' => 'deleted permanently', 'obnov' => 'restored from trash', 'duplikuj' => 'kopie', 'vydat' => 'vydání', 'hromadne' => 'bulk action', 'nahraj' => 'nahrání', 'zalohuj' => 'záloha',
        'aktualizuj' => 'system update', 'slozka' => 'složka', 'slozka_smaz' => 'folder deleted', 'automaticky' => 'automatic menu', 'uloz_variantu' => 'variant saved', 'sablona' => 'back to default design', 'stav' => 'status change',
        'do koše' => 'moved to the trash', 'obnovení z koše' => 'restored from trash', 'smazání natrvalo' => 'deleted permanently', 'úprava přímo na webu' => 'edited directly on the site', 'uloz_text' => 'edited directly on the site',
        'uloz_popis' => 'caption changed', 'uloz_polozku' => 'collection item saved', 'duplikuj_polozku' => 'collection item copied', 'smaz_polozku' => 'collection item moved to the trash', 'nahradit' => 'file replaced',
        'koncept' => 'draft saved', 'preloz' => 'translated by the assistant', 'poznamka' => 'note added', 'nastaveni' => 'settings changed', 'prepni' => 'turned on or off', 'vynuluj' => 'counters set to zero', 'vycisti' => 'missing addresses cleared',
        'z_prvku' => 'component created', 'zaloz' => 'created', 'novy' => 'created', 'synchronizuj' => 'subscribers sent to the mailing service', 'znovu' => 'sent again', 'odkaz_hesla' => 'link to set a password sent', 'tokeny_import' => 'design tokens imported',
        'test_posty' => 'test e-mail sent', 'smaz_log' => 'error log deleted', 'smaz_zalohu' => 'backup deleted', 'obnov_zalohu' => 'backup restored', 'stahni_zalohu' => 'backup downloaded', 'zaloha_medii' => 'backup of files', 'zkontroluj' => 'checked for updates',
        'smaz_soubor' => 'file for an import deleted', 'smaz_export' => 'export deleted', 'spust' => 'import', 'prubeh' => 'import', 'obrazky' => 'images of an import downloaded', 'vyber' => 'file for an import chosen', 'stahni' => 'file downloaded',
        'stavba_text' => 'back to text', 'stavba_publikuj' => 'layout published', 'publikování stavby' => 'layout published', 'stavba_sdilet' => 'draft preview shared', 'sdílení náhledu' => 'draft preview shared', 'stavba_obnov' => 'version restored',
        'stavba_zahod' => 'draft discarded', 'uložení sekce do knihovny' => 'section saved to the library', 'stavba_uloz_sekci' => 'section saved to the library', 'stavba_smaz_sekci' => 'saved section deleted', 'stavba_trida' => 'shared classes changed',
        'změna e-mailu' => 'e-mail changed', 'změna hesla' => 'password changed', 'zapnuto dvoufázové přihlášení' => 'two-factor sign-in turned on', 'vypnuto dvoufázové přihlášení' => 'two-factor sign-in turned off',
        'přidán přihlašovací klíč' => 'passkey added', 'odebrán přihlašovací klíč' => 'passkey removed', 'připojení aplikace' => 'app connected', 'vytvořen token pro Claude' => 'Claude token created',
        // the tools of Claude (Mcp\Catalog); the log keeps the Czech name of a tool that has one
        'vytvor_stranku' => 'page created', 'create_page' => 'page created', 'uprav_stranku' => 'page changed', 'update_page' => 'page changed', 'smaz_stranku' => 'page moved to trash', 'trash_page' => 'page moved to trash',
        'uloz_menu' => 'menu changed', 'save_menu' => 'menu changed', 'restore_from_trash' => 'restored from trash', 'stavba_uprav' => 'layout changed', 'edit_build' => 'layout changed', 'stavba_z_html' => 'layout created from HTML',
        'build_from_html' => 'layout created from HTML', 'stavba_uloz' => 'layout changed', 'save_build' => 'layout changed', 'vloz_sekci' => 'section added', 'insert_section' => 'section added', 'publikuj_stavbu' => 'layout published',
        'publish_build' => 'layout published', 'obnov_verzi' => 'version restored', 'restore_build_version' => 'version restored', 'zahod_koncept' => 'draft discarded', 'discard_draft' => 'draft discarded',
        'save_section' => 'section saved to the library', 'delete_section' => 'saved section deleted', 'save_component' => 'component saved', 'delete_component' => 'component deleted', 'save_part_variant' => 'variant saved',
        'apply_part_template' => 'template applied', 'resolve_draft_comment' => 'comment resolved', 'uloz_tridy' => 'shared classes changed', 'save_classes' => 'shared classes changed', 'uprav_design_system' => 'design system changed',
        'update_design_system' => 'design system changed', 'restore_look_version' => 'earlier look loaded into the draft', 'vytvor_kolekci' => 'collection created', 'create_collection' => 'collection created',
        'uprav_kolekci' => 'collection changed', 'update_collection' => 'collection changed', 'delete_collection' => 'collection deleted', 'uloz_polozku_kolekce' => 'collection item saved', 'save_collection_item' => 'collection item saved',
        'save_collection_items' => 'collection items saved', 'geocode_collection_items' => 'positions on the map looked up', 'delete_collection_item' => 'collection item moved to the trash', 'save_collection_category' => 'category saved',
        'delete_collection_category' => 'category deleted', 'vytvor_novinku' => 'news item created', 'create_news' => 'news item created', 'uprav_novinku' => 'news item changed', 'update_news' => 'news item changed',
        'trash_news' => 'news item moved to the trash', 'vytvor_kategorii' => 'category created', 'create_category' => 'category created', 'update_category' => 'category changed', 'nahraj_soubor' => 'file uploaded', 'upload_file' => 'file uploaded',
        'importuj_web' => 'website imported', 'import_website' => 'website imported', 'import_wordpress' => 'website imported', 'update_media' => 'file changed', 'delete_media' => 'files deleted', 'update_enquiry' => 'enquiry changed',
        'delete_enquiry' => 'enquiry deleted', 'erase_personal_data' => 'personal data erased', 'import_enquiries' => 'enquiries imported', 'uloz_popup' => 'pop-up saved', 'save_popup' => 'pop-up saved', 'delete_popup' => 'pop-up deleted',
        'uprav_nastaveni' => 'settings changed', 'update_settings' => 'settings changed', 'uloz_presmerovani' => 'redirects changed', 'save_redirect' => 'redirects changed', 'save_redirects' => 'redirects changed',
        'ignore_not_found' => 'missing address ignored', 'undo_agent_session' => 'Claude session undone', 'layout_queue' => 'queue of pages to rebuild changed', 'save_fact' => 'fact saved', 'delete_fact' => 'fact deleted',
        'request_testimonial' => 'review requested', 'reply_to_enquiry' => 'reply sent', 'write_notebook' => 'note in the notebook saved', 'delete_notebook_entry' => 'note in the notebook deleted', 'update_social_draft' => 'social post changed',
        'apply_blueprint' => 'blueprint applied', 'remove_blueprint' => 'blueprint removed', 'save_hours_exception' => 'opening hours changed for some days', 'delete_hours_exception' => 'changed opening hours deleted',
        'save_booking_service' => 'service saved', 'save_booking_staff' => 'person for bookings saved', 'cancel_booking' => 'booking cancelled', 'confirm_booking' => 'booking confirmed', 'decline_booking' => 'booking declined',
        'propose_booking_times' => 'other times proposed', 'update_request' => 'request answered', 'report_agent_run' => 'scheduled run finished', 'draft_newsletter' => 'newsletter saved', 'send_test_newsletter' => 'test newsletter sent',
        'send_newsletter' => 'newsletter sent', 'delete_newsletter' => 'newsletter deleted', 'add_comment' => 'comment added', 'save_task' => 'task saved', 'complete_task' => 'task done', 'save_contact' => 'contact saved',
        'log_activity' => 'activity logged', 'merge_contacts' => 'contacts merged', 'save_deal' => 'deal saved', 'move_deal' => 'deal moved', 'update_application' => 'application changed', 'reply_to_application' => 'reply sent',
        'save_interview' => 'interview saved', 'save_price' => 'internal prices changed', 'send_quote' => 'quote sent', 'save_quote' => 'quote saved', 'mark_quote' => 'status of a quote changed', 'save_internal_file' => 'internal file saved',
        // templates of versions before 1.1
        'vytvor_sablonu' => 'template of the site created', 'uloz_soubor_sablony' => 'template of the site changed', 'aktivuj_sablonu' => 'template of the site turned on',
    ];

    /** The same code means something else in one place: "area/action" => an admin text. */
    private const array IN_AREA = [
        'pages/create' => 'page created', 'pages/import' => 'page imported', 'pages/duplicate' => 'page copied', 'pages/delete' => 'moved to the trash' /* permanently = delete_permanently */, 'media/save' => 'file changed', 'internal_files/upload' => 'file uploaded', 'internal_files/save' => 'file changed',
        'internal_files/link' => 'file linked to a record', 'internal_files/unlink' => 'file unlinked from a record', 'collections/delete' => 'collection deleted', 'collections/save' => 'collection saved',
        'contacts/link' => 'linked with a customer', 'contacts/create' => 'contact created', 'contacts/save' => 'contact saved', 'pipeline/create' => 'deal created',
        'pipeline/save' => 'deal saved', 'pipeline/move' => 'deal moved', 'pipeline/delete' => 'deal deleted', 'quotes/create' => 'quote created', 'quotes/save' => 'quote saved', 'quotes/send' => 'quote sent', 'quotes/duplicate' => 'quote copied',
        'quotes/delete' => 'quote deleted', 'quotes/status' => 'status of a quote changed', 'quotes/link' => 'link for the customer changed', 'applications/move' => 'applications moved', 'applications/delete' => 'application deleted',
        'bookings/create' => 'booking created', 'bookings/cancel' => 'booking cancelled', 'preorders/cancel' => 'order cancelled', 'preorders/undo' => 'last step taken back',
        'newsletters/send' => 'newsletter sent', 'newsletters/cancel' => 'sending cancelled', 'newsletters/save' => 'newsletter saved', 'newsletters/delete' => 'newsletter deleted', 'subscribers/delete' => 'subscriber deleted',
        'blueprints/remove' => 'blueprint removed', 'facts/create' => 'fact created', 'facts/update' => 'fact changed', 'facts/save' => 'fact saved', 'facts/delete' => 'fact deleted', 'notebook/create' => 'note created', 'notebook/update' => 'note changed',
        'notebook/save' => 'note saved', 'notebook/delete' => 'note deleted', 'users/save' => 'user saved', 'users/delete' => 'user deleted', 'roles/save' => 'role saved', 'roles/delete' => 'role deleted', 'settings/save' => 'settings changed',
        'business/save' => 'business details changed', 'settings/update' => 'system update', 'claude_settings/save' => 'settings changed', 'status/save' => 'settings changed', 'extensions/save' => 'features changed',
        'connectors/save' => 'settings changed', 'appearance/save' => 'look draft saved', 'menu/save' => 'menu changed', 'redirects/save' => 'redirect saved', 'redirects/delete' => 'redirect deleted', 'redirects/import' => 'redirects imported',
        'redirects/list' => 'redirects changed', 'schedules/save' => 'scheduled run saved', 'schedules/delete' => 'scheduled run deleted', 'requests/save' => 'request saved', 'requests/status' => 'request answered', 'fleet/check' => 'site checked',
        'fleet/remove' => 'site removed from the console', 'fleet/task' => 'task changed', 'asistent/stitky' => 'tags suggested', 'config/uloz' => 'settings changed', 'whistleblowing/settings' => 'settings changed',
    ];

    /** The name of a place, in the language of the admin. */
    public static function area(string $area): string
    {
        return ($name = self::areaText($area)) !== null ? t($name) : self::tidied($area);
    }

    /** The name of what was done, in the language of the admin. */
    public static function action(string $area, string $action): string
    {
        $text = self::actionText($area, $action);
        if ($text !== null) {
            return t($text);
        }
        // a language in the code: "bulk language en", "preklad-de"
        if (preg_match('/^(bulk language |preklad-)([a-z-]{2,12})$/D', $action, $m)) {
            return $m[1] === 'preklad-' ? t('translated by the assistant: %s', $m[2]) : t('language changed: %s', $m[2]);
        }

        return self::tidied($action);
    }

    /** The admin text of an action, or null when nobody named it (the unit test asks for every action of the code). */
    public static function actionText(string $area, string $action): ?string
    {
        // versions before 1.4 added a detail after a comma ("password changed, tokens revoked (2)", in Czech)
        return self::IN_AREA[$area . '/' . $action] ?? self::ACTIONS[$action] ?? self::ACTIONS[explode(',', $action, 2)[0]] ?? null;
    }

    /** What a row is about, without the code of a settings tab: Settings name the tab, a screen with one tab has nothing to add. */
    public static function detail(string $area, string $detail): string
    {
        return match (true) {
            $area === 'settings' => isset(Modules\Settings::TABS[$detail]) ? t(Modules\Settings::TABS[$detail]) : $detail,
            $detail === (['business' => 'company', 'status' => 'health', 'claude_settings' => 'claude', 'extensions' => 'extensions'][$area] ?? null) => '',
            default => $detail,
        };
    }

    public static function areaText(string $area): ?string
    {
        foreach (Kernel::MODULES as $class) {
            if ($class::IDENT === $area) {
                return $class::NAME;
            }
        }

        return self::AREAS[$area] ?? null;
    }

    /**
     * The places of the log for the filter: one line for a name, however many codes it had over the versions.
     *
     * @param list<string> $codes
     * @return array<string, list<string>> name => its codes
     */
    public static function areas(array $codes): array
    {
        $out = [];
        foreach ($codes as $code) {
            $out[self::area($code)][] = $code;
        }

        return $out;
    }

    /**
     * Tools of a Claude session in words, each once. The list comes from GROUP_CONCAT, which the database cuts at 1024 bytes –
     * the last name of a full list may be a torn one and is left out.
     */
    public static function tools(string $tools): string
    {
        $names = array_values(array_filter(array_map(trim(...), explode(',', $tools)), fn (string $n): bool => $n !== ''));
        if (strlen($tools) >= 1000) {
            array_pop($names);
        }

        return implode(', ', array_unique(array_map(fn (string $tool): string => self::action('claude', $tool), $names))) . (strlen($tools) >= 1000 ? ' …' : '');
    }

    /** @return list<string> every text of the lists above – the dictionaries must have them */
    public static function texts(): array
    {
        return array_values(array_unique([...array_values(self::AREAS), ...array_values(self::ACTIONS), ...array_values(self::IN_AREA)]));
    }

    private static function tidied(string $code): string
    {
        $words = trim((string) preg_replace('/[_\s-]+/u', ' ', $code));

        return $words !== '' ? $words : t('another change');
    }
}
