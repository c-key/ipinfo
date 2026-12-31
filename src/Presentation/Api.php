<?php

declare(strict_types=1);

namespace IpInfo\Presentation;

use IpInfo\Application\DescribeClient;
use IpInfo\Application\RequestLimit;

final readonly class Api
{
    public function __construct(private DescribeClient $client, private RequestLimit $limit)
    {
    }

    public function handle(Request $request, int $now): Response
    {
        $wait = $this->limit->secondsToWait($request->address(), $now);
        if ($wait > 0) {
            return Response::json(429, ['error' => "Too many requests, wait $wait seconds."], ['Retry-After' => (string) $wait]);
        }
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return Response::json(405, ['error' => 'Use GET.'], ['Allow' => 'GET, HEAD']);
        }
        $client = $this->client->describe($request->address(), $request->claimedAddresses());
        return Response::json(200, [
            // The casts keep empty results a JSON object instead of a list.
            'client' => ['ip' => $client['ip'], 'port' => $request->port(), 'ips' => (object) $client['ips']],
            'request' => ['id' => $request->id(), 'time' => gmdate('c', $now)],
            'http' => (object) HeaderTree::build($request->headers()),
        ]);
    }
}
