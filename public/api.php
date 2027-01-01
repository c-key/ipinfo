<?php

declare(strict_types=1);

use IpInfo\Application\DescribeClient;
use IpInfo\Application\InspectAddress;
use IpInfo\Infrastructure\DnsHostnameLookup;
use IpInfo\Infrastructure\FileAddressList;
use IpInfo\Infrastructure\FileRequestLimit;
use IpInfo\Infrastructure\MmdbLocationLookup;
use IpInfo\Infrastructure\MmdbProxyList;
use IpInfo\Presentation\Api;
use IpInfo\Presentation\Request;
use IpInfo\Presentation\Response;

ini_set('display_errors', '0');
require dirname(__DIR__) . '/vendor/autoload.php';

$request = new Request($_SERVER);
try {
    $data = dirname(__DIR__) . '/data';
    $now = time();
    $response = new Api(
        new DescribeClient(new DnsHostnameLookup()),
        new InspectAddress(new MmdbLocationLookup("$data/lists/city.mmdb", "$data/lists/asn.mmdb"), [
            // Tor changes every hour, the networks of the others rarely.
            'tor' => new FileAddressList("$data/lists/tor.bin", oldest: $now - 86_400),
            'vpn' => new FileAddressList("$data/lists/vpn.bin", oldest: $now - 14 * 86_400),
            'datacenter' => new FileAddressList("$data/lists/datacenter.bin", oldest: $now - 14 * 86_400),
            'private_relay' => new FileAddressList("$data/lists/private_relay.bin", oldest: $now - 14 * 86_400),
            // Optional, see docs/hosting.md. Open proxies come and go within days.
        ] + (is_file("$data/ip2proxy-token") ? [
            'public_proxy' => new MmdbProxyList("$data/lists/public_proxy.mmdb", oldest: $now - 3 * 86_400),
        ] : [])),
        new FileRequestLimit("$data/limits", limit: 60),
    )->handle($request, $now);
} catch (Throwable $error) {
    error_log('IP-Info: ' . $error->getMessage());
    $response = Response::json(500, ['error' => 'Internal error.']);
}

http_response_code($response->status);
header_remove('X-Powered-By');
foreach ($response->headers as $name => $value) {
    header("$name: $value");
}
if ($request->method() !== 'HEAD') {
    /** @psalm-suppress TaintedHtml, TaintedTextWithQuotes The body is JSON and is sent as such with nosniff. */
    echo $response->body;
}
