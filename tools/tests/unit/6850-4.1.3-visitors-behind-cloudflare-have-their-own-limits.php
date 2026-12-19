<?php

declare(strict_types=1);

// 4.1.3: behind Cloudflare the public limits count the visitor, not the proxy; a site without Cloudflare counts as before
use Kaleta\Core\Firewall;
use Kaleta\Core\Request;

$i6850Settings = fn (string $proxy): Kaleta\Core\Settings => unit_settings(['firewall_proxy' => $proxy]);
$i6850Key = fn (string $proxy, string $remote, string $cf = ''): string => Firewall::limitKey(new Request([], [], ['REMOTE_ADDR' => $remote] + ($cf !== '' ? ['HTTP_CF_CONNECTING_IP' => $cf] : [])), $i6850Settings($proxy));
check('4.1.3: limitKey – two visitors behind Cloudflare count apart, an IPv6 one by its network', [
    $i6850Key('cloudflare', '162.158.1.1', '198.51.100.1'), $i6850Key('cloudflare', '162.158.1.1', '198.51.100.2'), $i6850Key('cloudflare', '162.158.1.1', '2001:db8:1:2:3:4:5:6'),
], ['198.51.100.1', '198.51.100.2', '2001:db8:1:2::/64']);
check('4.1.3: limitKey – without Cloudflare the address of the connection as before, also IPv6; a forged header changes nothing', [
    $i6850Key('', '203.0.113.9'), $i6850Key('', '2001:db8:1:2:3:4:5:6'), $i6850Key('', '203.0.113.9', '198.51.100.1'), $i6850Key('cloudflare', '203.0.113.9', '198.51.100.1'),
    $i6850Key('cloudflare', '2001:db8:1:2:3:4:5:6'),
], ['203.0.113.9', '2001:db8:1:2:3:4:5:6', '203.0.113.9', '203.0.113.9', '2001:db8:1:2:3:4:5:6']);
check('4.1.3: a request through Cloudflare is known by its address and header together', [
    Firewall::throughCloudflare(['REMOTE_ADDR' => '162.158.1.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.1']),
    Firewall::throughCloudflare(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_CF_CONNECTING_IP' => '198.51.100.1']),
    Firewall::throughCloudflare(['REMOTE_ADDR' => '104.28.1.1']), Firewall::throughCloudflare([]),
], [true, false, false, false]);

// the guard: the address of the connection is read only where it is meant – everything else asks Core\Firewall for the visitor
$i6850Plain = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(KALETA_SYSTEM . '/src', FilesystemIterator::SKIP_DOTS)) as $i6850File) {
    if ($i6850File->getExtension() === 'php' && preg_match('/->ip\(\)|[\'"]REMOTE_ADDR[\'"]/', (string) file_get_contents($i6850File->getPathname())) === 1) {
        $i6850Plain[] = substr($i6850File->getPathname(), strlen(KALETA_SYSTEM . '/src/'));
    }
}
sort($i6850Plain);
check('4.1.3: the plain address of the connection is read only in Core\Firewall and Core\Request', $i6850Plain, ['Core/Firewall.php', 'Core/Request.php']);
