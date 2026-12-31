<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Application\DescribeClient;
use IpInfo\Application\RequestLimit;
use IpInfo\Presentation\Api;
use IpInfo\Presentation\Request;
use IpInfo\Presentation\Response;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private const array SERVER = [
        'REQUEST_METHOD' => 'GET',
        'REMOTE_ADDR' => '8.8.8.8',
        'REMOTE_PORT' => '51234',
        'UNIQUE_ID' => 'abc',
        'HTTP_HOST' => 'ip.example.org',
    ];

    private FixedHostnameLookup $hostnames;

    protected function setUp(): void
    {
        $this->hostnames = new FixedHostnameLookup();
    }

    public function testDescribesTheRequest(): void
    {
        $response = $this->get(['HTTP_USER_AGENT' => 'curl', 'HTTP_DNT' => '1']);
        self::assertSame(200, $response->status);
        self::assertSame(
            '{"client":{"ip":"8.8.8.8","port":"51234","ips":{"8.8.8.8":{"ip":"8.8.8.8","hostname":"host.example","count":1,"valid":true}}},'
            . '"request":{"id":"abc","time":"2027-01-15T08:00:10+00:00"},"http":{"USER":{"AGENT":"curl"},"DNT":"1"}}',
            $response->body,
        );
    }

    public function testListsClaimedAddressesWithoutLookingThemUp(): void
    {
        $ips = $this->ips([
            'HTTP_CLIENT_IP' => '10.0.0.1',
            'HTTP_X_REAL_IP' => '1.1.1.1',
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 8.8.8.8, unknown',
            'HTTP_X_FORWARDED' => '1.0.0.1',
            'HTTP_X_CLUSTER_CLIENT_IP' => '1.0.0.2',
            'HTTP_FORWARDED_FOR' => '1.0.0.3',
            'HTTP_FORWARDED' => 'for=1.0.0.4;proto=https, proto=https; For="[2606:4700::1111]:443"',
        ]);
        self::assertSame(
            ['8.8.8.8', '10.0.0.1', '1.1.1.1', '1.0.0.1', '1.0.0.2', '1.0.0.3', '1.0.0.4', '2606:4700::1111'],
            array_keys($ips),
        );
        self::assertSame(['ip' => '8.8.8.8', 'hostname' => 'host.example', 'count' => 2, 'valid' => true], $ips['8.8.8.8']);
        self::assertSame(['ip' => '1.1.1.1', 'hostname' => null, 'count' => 2, 'valid' => true], $ips['1.1.1.1']);
        self::assertSame(['ip' => '10.0.0.1', 'hostname' => null, 'count' => 1, 'valid' => false], $ips['10.0.0.1']);
        self::assertSame(['8.8.8.8'], $this->hostnames->asked);
    }

    public function testDoesNotLookUpPrivateAddresses(): void
    {
        self::assertNull($this->ips(['REMOTE_ADDR' => '10.0.0.1'])['10.0.0.1']['hostname']);
        self::assertSame([], $this->hostnames->asked);
    }

    public function testWorksWithoutOptionalServerValues(): void
    {
        $body = $this->api()->handle(new Request(['REQUEST_METHOD' => 'GET']), 0)->body;
        self::assertMatchesRegularExpression(
            '/^{"client":{"ip":null,"port":"","ips":{}},"request":{"id":"[0-9a-f]{24}","time":"1970-01-01T00:00:00\+00:00"},"http":{}}$/D',
            $body,
        );
    }

    public function testSurvivesInvalidUtf8(): void
    {
        self::assertStringContainsString('{"AGENT":"a\ufffd"}', $this->get(['HTTP_USER_AGENT' => "a\xff"])->body);
    }

    public function testOnlyReads(): void
    {
        $response = $this->get(['REQUEST_METHOD' => 'POST']);
        self::assertSame(405, $response->status);
        self::assertSame('GET, HEAD', $response->headers['Allow']);
        self::assertSame(200, $this->get(['REQUEST_METHOD' => 'HEAD'])->status);
    }

    public function testAnswers429BeforeAnyLookup(): void
    {
        $response = $this->api(50)->handle(new Request(self::SERVER), 0);
        self::assertSame(429, $response->status);
        self::assertSame('50', $response->headers['Retry-After']);
        self::assertStringStartsWith('{"error":"', $response->body);
        self::assertSame([], $this->hostnames->asked);
    }

    public function testSendsSecurityHeaders(): void
    {
        self::assertSame([
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ], $this->get()->headers);
    }

    /** @param array<string, string> $server */
    private function get(array $server = []): Response
    {
        return $this->api()->handle(new Request($server + self::SERVER), 1_800_000_010);
    }

    /**
     * @param array<string, string> $server
     * @return array<string, array<string, mixed>>
     */
    private function ips(array $server): array
    {
        return json_decode($this->get($server)->body, true, flags: JSON_THROW_ON_ERROR)['client']['ips'];
    }

    private function api(int $wait = 0): Api
    {
        $limit = self::createStub(RequestLimit::class);
        $limit->method('secondsToWait')->willReturn($wait);
        return new Api(new DescribeClient($this->hostnames), $limit);
    }
}
