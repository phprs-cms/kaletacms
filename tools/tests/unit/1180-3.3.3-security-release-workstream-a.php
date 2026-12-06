<?php

declare(strict_types=1);

/* ---------- 3.3.3: security release, workstream A ---------- */
// N52: one normalized host for the lookup, the pin and the request
check('3.3.3 N52: Outbound::host – IDN to punycode, lowercase; a percent sign, other characters and numeric IPv4 spellings are refused', array_map(Kaleta\Core\Outbound::host(...),
    ['%61.attacker.tld', '%70inme.localhost', 'čeština.example', 'WWW.Example.COM', 'ｅxample.com', 'a_b.example', 'a..b', '0x7f.1', '2130706433', '127.1', '[::1]', '[0:0::1]', '93.184.216.34', 'example.com.', 'ex ample.com', '[not-ip]', '']),
    [null, null, 'xn--etina-gya30d.example', 'www.example.com', 'example.com', null, null, null, null, null, '::1', '::1', '93.184.216.34', 'example.com.', null, null, null]);
check('3.3.3 N52: Outbound::url writes the normalized host into the URL – the name checked, pinned and requested is one string', [
    Kaleta\Core\Outbound::url('https://Čeština.Example:8443/a/%C4%8D?x=%41#f'), Kaleta\Core\Outbound::url('http://[::1]/x'), Kaleta\Core\Outbound::url('https://%61.example/'),
    Kaleta\Core\Outbound::url('https://u:p@example.com/'), Kaleta\Core\Outbound::url('ftp://example.com/'), Kaleta\Core\Outbound::url('https://example.com\\@169.254.169.254/')],
    [['url' => 'https://xn--etina-gya30d.example:8443/a/%C4%8D?x=%41#f', 'host' => 'xn--etina-gya30d.example', 'port' => 8443, 'scheme' => 'https'],
     ['url' => 'http://[::1]/x', 'host' => '::1', 'port' => 80, 'scheme' => 'http'], null, null, null, null]);
$n52Wp = new Kaleta\Core\ImageDownloader('https://stary-web.example');
$n52Any = new Kaleta\Core\ImageDownloader('https://čeština.example', true);
check('3.3.3 N52: every checker refuses a %xx host and accepts an IDN host in its normalized form (images, fetch, fleet, links)', [
    $n52Wp->isAllowedUrl('https://%73tary-web.example/a.png'), $n52Any->isAllowedUrl('https://%61.attacker.tld/x.jpg'), $n52Any->isAllowedUrl('https://čeština.example/a.png'), $n52Any->domain(),
    (new Kaleta\Core\ImageDownloader('https://xn--etina-gya30d.example'))->isAllowedUrl('https://www.čeština.example/a.png'), $n52Wp->verifiedIp('%61.example'),
    Kaleta\Import\Fetch::allowedUrl('https://%6fld.example/api', 'https://old.example'), Kaleta\Import\Fetch::allowedUrl('https://čeština.example/api', 'https://čeština.example'), Kaleta\Import\Fetch::allowedSite('https://%6fld.example'),
    Kaleta\Fleet\Http::allowedUrl('https://%61.example/'), Kaleta\Fleet\Http::allowedUrl('https://čeština.example/'), Kaleta\Fleet\Http::pin('https://%61.example/'), Kaleta\Fleet\Http::statuses(['https://%61.example/']),
    Kaleta\Core\Links::isPublic('https://%61.example/'), Kaleta\Core\Links::target('https://čeština.invalid/')],
    [false, false, true, 'xn--etina-gya30d.example', true, null, false, true, false, false, true, null, [0], false, false]);
check('3.3.3 N9: the link check pins every resolved address – IPv6, CGNAT 100.64/10 and NAT64 are internal, a name that does not resolve is not requested', [
    Kaleta\Core\Links::isPublic('http://100.64.0.1/'), Kaleta\Core\Links::isPublic('http://[::1]/'), Kaleta\Core\Links::isPublic('http://[fd00::1]/'), Kaleta\Core\Links::isPublic('http://[64:ff9b::a9fe:a9fe]/'),
    Kaleta\Core\Links::target('https://[2606:4700:4700::1111]/x'), Kaleta\Core\Links::target('https://nothing-here.invalid/'), Kaleta\Core\Links::target('https://example.com:8443/')],
    [false, false, false, false, ['url' => 'https://[2606:4700:4700::1111]/x', 'host' => '2606:4700:4700::1111', 'port' => 443, 'scheme' => 'https', 'ip' => '2606:4700:4700::1111'], false, null]);
check('3.3.3 N22: NAT64 (64:ff9b::/96, 64:ff9b:1::/48) and SIIT (::ffff:0:a.b.c.d) are not public; ordinary IPv6 still is', array_map(Kaleta\Core\ImageDownloader::isPublicIp(...),
    ['64:ff9b::a9fe:a9fe', '64:ff9b:1::a00:1', '64:ff9b:1:ffff::1', '::ffff:0:a9fe:a9fe', '::ffff:0:7f00:1', '::ffff:0:5db8:d822', '64:ff9b:2::1', '2606:4700::1111']),
    [false, false, false, false, false, false, true, true]);
check('[source-pin] 3.3.3 N52: curl compares the address it connected to with the pinned one (any notation of the same address)', [
    defined('CURLOPT_PREREQFUNCTION') ? str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Core/Outbound.php'), 'CURLOPT_PREREQFUNCTION') : true,
    Kaleta\Core\Outbound::sameAddress('127.0.0.1', '::ffff:127.0.0.1'), Kaleta\Core\Outbound::sameAddress('::1', '0:0::1'), Kaleta\Core\Outbound::sameAddress('[::1]', '::1'),
    Kaleta\Core\Outbound::sameAddress('127.0.0.1', '127.0.0.2'), Kaleta\Core\Outbound::sameAddress('', '127.0.0.1')],
    [true, true, true, true, false, false]);
$n52Sources = array_map(fn (string $f): string => (string) file_get_contents(KALETA_SYSTEM . '/src/' . $f), ['Core/ImageDownloader.php', 'Import/Fetch.php', 'Fleet/Http.php', 'Core/Links.php']);
check('[source-pin] 3.3.3 N52: no curl caller builds its own CURLOPT_RESOLVE entry – all pin through Outbound::pin', [array_sum(array_map(fn (string $s): int => substr_count($s, 'CURLOPT_RESOLVE'), $n52Sources)),
    array_map(fn (string $s): bool => str_contains($s, 'Outbound::pin('), $n52Sources)], [0, [true, true, true, true]]);

// N55: a Kaleta archive brings settings through the same validation as the admin form and MCP
check('[source-pin] 3.3.3 N55: imported company_map and social_* must be web addresses; texts and numbers are checked by their field type', [
    Kaleta\Core\SettingsRules::checkable('company_map'), Kaleta\Core\SettingsRules::checkable('social_facebook'), Kaleta\Core\SettingsRules::checkable('design_system'),
    Kaleta\Core\SettingsRules::verifyValue('company_map', 'javascript:alert(1)'), Kaleta\Core\SettingsRules::verifyValue('social_x', ' JavaScript:alert(2)'),
    Kaleta\Core\SettingsRules::verifyValue('social_linkedin', 'https://www.linkedin.com/company/x'), Kaleta\Core\SettingsRules::verifyValue('company_map', ''),
    str_contains((string) file_get_contents(KALETA_SYSTEM . '/src/Core/SiteImport.php'), 'SettingsRules::checkable($key) ? SettingsRules::verifyValue($key, $value, ')],
    [true, true, false, null, null, 'https://www.linkedin.com/company/x', '', true]);

// N63 (the check of imported content, ImportRecheck): gone in 4.0 – every 4.0 database finished it under 3.x (Migration::baselineProblem)
