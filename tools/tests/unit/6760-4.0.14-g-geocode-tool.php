<?php

declare(strict_types=1);

use Kaleta\Mcp\Catalog;
use Kaleta\Mcp\Confirmation;
use Kaleta\Mcp\Tools;
use Kaleta\Mcp\Translator;
use Kaleta\Mcp\Untrusted;

/* ---------- 4.0.14 (Lane G): the MCP tool geocode_collection_items and the Positions screen ---------- */

$g6760Tool = 'geocode_collection_items';
$g6760Definition = array_values(array_filter(Tools::definitions(), fn (array $d): bool => $d['name'] === $g6760Tool))[0] ?? [];
check('4.0.14 geocode_collection_items: a write tool of no extension, open-world, on demand (0 bytes in every focused set), English only, last in the published order', [
    Catalog::TOOLS[$g6760Tool] ?? null, Catalog::TITLES[$g6760Tool] ?? null, in_array($g6760Tool, Catalog::OPEN_WORLD, true), in_array($g6760Tool, Catalog::ON_DEMAND, true),
    Catalog::setsOf($g6760Tool), Tools::ORDER[array_key_last(Tools::ORDER)], Translator::czech($g6760Tool), in_array($g6760Tool, Catalog::SITE_NEUTRAL, true),
    in_array($g6760Tool, Catalog::IDEMPOTENT, true), Tools::annotations($g6760Tool)['openWorldHint']],
    [['write', ''], 'Find positions of collection items', true, true, [], $g6760Tool, $g6760Tool, false, false, true]);

check('4.0.14 geocode_collection_items: only a full connection runs it; its description names Nominatim and stays short; collection is required', [
    Catalog::allows('full', $g6760Tool), Catalog::allows('drafts', $g6760Tool), Catalog::allows('read', $g6760Tool),
    str_contains((string) ($g6760Definition['description'] ?? ''), 'OpenStreetMap Nominatim'), strlen((string) ($g6760Definition['description'] ?? '')) <= 1200,
    $g6760Definition['inputSchema']['required'] ?? null, array_keys($g6760Definition['inputSchema']['properties'] ?? [])],
    [true, false, false, true, true, ['collection'], ['collection', 'dry_run']]);

check('4.0.14 geocode_collection_items marks the names and addresses of items as untrusted text', Untrusted::TOOLS[$g6760Tool] ?? null, ['name', 'address']);

// the confirmation's open-world sentence ("e-mails people outside the team") holds only for tools that e-mail: a tool that
// only downloads or sends addresses to a service must not join Confirmation::TOOLS and inherit that wording
check('4.0.14 guard: every open-world tool that asks for a confirmation code e-mails people outside the team', array_values(array_diff(
    array_intersect(array_keys(Confirmation::TOOLS), Catalog::OPEN_WORLD),
    ['send_newsletter', 'request_testimonial', 'confirm_booking', 'decline_booking', 'cancel_booking', 'propose_booking_times', 'reply_to_enquiry', 'reply_to_application', 'send_quote'])), []);

check('4.0.14 the Positions screen is a part of the Collections module (Admin\PositionActions) – view, run, save', [
    method_exists(Kaleta\Admin\Modules\Collections::class, 'actionPositions'), method_exists(Kaleta\Admin\Modules\Collections::class, 'actionPositionsRun'),
    method_exists(Kaleta\Admin\Modules\Collections::class, 'actionPositionsSave'), is_file(KALETA_SYSTEM . '/views/admin/collections/positions.php')],
    [true, true, true, true]);

// the test seam is Connectors::url (KALETA_CONNECTORS_FAKE): no geocoder switch of its own anywhere in system/
$g6760Switches = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM . '/src', FilesystemIterator::SKIP_DOTS)) as $g6760File) {
    if ($g6760File instanceof SplFileInfo && $g6760File->getExtension() === 'php' && str_contains((string) file_get_contents($g6760File->getPathname()), 'KALETA_GEOCODER')) {
        $g6760Switches[] = $g6760File->getFilename();
    }
}
check('4.0.14 no KALETA_GEOCODER test switch – the fake Nominatim is reached through Connectors::url', $g6760Switches, []);

// the tool and the screen live in their own traits: the two large files they belong to did not grow
check('4.0.14 Admin\Modules\Collections and Mcp\Handlers\CollectionTools did not grow (the screen and the tool are traits of their own)', [
    count(file(KALETA_SYSTEM . '/src/Admin/Modules/Collections.php') ?: []) <= 1075, count(file(KALETA_SYSTEM . '/src/Mcp/Handlers/CollectionTools.php') ?: []) <= 809],
    [true, true]); // 4.1.7: + 4 lines – "Nothing is selected" in the bulk action; 4.3.1: + 2 – orderFiltered, + 2 – the kept language
