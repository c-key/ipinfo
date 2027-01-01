<?php

declare(strict_types=1);

use IpInfo\Application\DescribeClient;
use IpInfo\Application\InspectAddress;
use IpInfo\Infrastructure\DnsHostnameLookup;
use IpInfo\Infrastructure\DownloadedFiles;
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
    // Older files give no answer. Tor changes every hour, proxies and attackers within days, the other networks rarely.
    // DB-IP dates its files to the first day of the month.
    $days = ['tor' => 1, 'vpn' => 14, 'datacenter' => 14, 'private_relay' => 14, 'blocklist' => 3, 'city' => 40, 'asn' => 40];
    if (is_file("$data/ip2proxy-token")) {
        // Optional, see docs/hosting.md.
        $days['public_proxy'] = 3;
    }
    $files = [];
    foreach ($days as $name => $age) {
        $type = in_array($name, ['city', 'asn', 'public_proxy'], true) ? 'mmdb' : 'bin';
        $files[$name] = ['file' => "$data/lists/$name.$type", 'days' => $age];
    }
    $lists = [];
    foreach (array_diff_key($files, ['city' => null, 'asn' => null]) as $name => ['file' => $file, 'days' => $age]) {
        $oldest = $now - $age * 86_400;
        $lists[$name] = $name === 'public_proxy'
            ? new MmdbProxyList($file, $oldest)
            : new FileAddressList($file, $oldest, onlyIpv4: $name === 'blocklist');
    }
    $response = new Api(
        new DescribeClient(new DnsHostnameLookup()),
        new InspectAddress(new MmdbLocationLookup($files['city']['file'], $files['asn']['file']), $lists),
        new FileRequestLimit("$data/limits", limit: 60),
        new DownloadedFiles($files),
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
