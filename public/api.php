<?php

declare(strict_types=1);

use IpInfo\Application\DescribeClient;
use IpInfo\Infrastructure\DnsHostnameLookup;
use IpInfo\Infrastructure\FileRequestLimit;
use IpInfo\Presentation\Api;
use IpInfo\Presentation\Request;
use IpInfo\Presentation\Response;

ini_set('display_errors', '0');
require dirname(__DIR__) . '/src/autoload.php';

$request = new Request($_SERVER);
try {
    $limit = new FileRequestLimit(dirname(__DIR__) . '/data/limits', limit: 60);
    $response = new Api(new DescribeClient(new DnsHostnameLookup()), $limit)->handle($request, time());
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
