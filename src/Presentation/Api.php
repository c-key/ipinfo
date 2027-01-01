<?php

declare(strict_types=1);

namespace IpInfo\Presentation;

use IpInfo\Application\DescribeClient;
use IpInfo\Application\InspectAddress;
use IpInfo\Application\RequestLimit;
use IpInfo\Domain\IpAddress;

final readonly class Api
{
    public function __construct(
        private DescribeClient $client,
        private InspectAddress $inspect,
        private RequestLimit $limit,
    ) {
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
        $match = [];
        if (preg_match('~^/api/ip(?:\.(.*))?$~D', $request->path(), $match) === 1) {
            return self::address(IpAddress::parse($request->address())?->text, $match[1] ?? 'txt')
                ->allowOrigin($request->pageOrigin());
        }
        return $this->everything($request, $now);
    }

    private static function address(?string $ip, string $format): Response
    {
        return match ($format) {
            'txt' => Response::of(200, 'text/plain; charset=utf-8', "$ip\n"),
            'json' => Response::json(200, ['ip' => $ip]),
            // JSON strings are valid YAML. The quotes keep an IPv6 address from being read as a mapping.
            'yaml' => Response::of(200, 'application/yaml', 'ip: ' . json_encode($ip, JSON_THROW_ON_ERROR) . "\n"),
            default => Response::json(404, ['error' => 'Use /api/ip, /api/ip.txt, /api/ip.json or /api/ip.yaml.']),
        };
    }

    private function everything(Request $request, int $now): Response
    {
        $agent = $request->userAgent();
        $client = $this->client->describe($request->address(), $request->claimedAddresses());
        $network = $this->inspect->inspect($request->address(), $now);
        $check = $request->wants('hostname') ? [
            'hostname_check' => $this->client->checkHostname(
                (string) $client['ip'],
                $client['ips'][$client['ip'] ?? '']['hostname'] ?? null,
            ),
        ] : [];
        $proxy = $request->proxyHeaders();
        return Response::json(200, [
            // The casts keep empty results a JSON object instead of a list.
            'client' => [
                'ip' => $client['ip'],
                'port' => $request->port(),
                'ips' => (object) $client['ips'],
                'browser' => $agent->browser(),
                'os' => $agent->system(),
                'device' => $agent->device(),
                'location' => $network['location'],
                'provider' => $network['provider'],
                'anonymizer' => $network['lists'] + ['proxy' => [
                    'detected' => $proxy !== [],
                    'headers' => $proxy,
                    'addresses' => array_values(array_diff(array_keys($client['ips']), [$client['ip']])),
                ]],
            ] + $check,
            'connection' => $request->connection(),
            'request' => ['id' => $request->id(), 'time' => gmdate('c', $now)],
            'http' => (object) HeaderTree::build($request->headers()),
        ]);
    }
}
