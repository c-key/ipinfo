<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Application\AddressList;
use IpInfo\Application\DataFiles;
use IpInfo\Application\DescribeClient;
use IpInfo\Application\InspectAddress;
use IpInfo\Application\LocationLookup;
use IpInfo\Application\RequestLimit;
use IpInfo\Presentation\Api;
use IpInfo\Presentation\Request;
use IpInfo\Presentation\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private const array SERVER = [
        'REQUEST_METHOD' => 'GET',
        'REMOTE_ADDR' => '8.8.8.8',
        'REMOTE_PORT' => '51234',
        'UNIQUE_ID' => 'abc',
        'HTTP_HOST' => 'ip.example.org',
        'SERVER_PROTOCOL' => 'HTTP/2.0',
        'REQUEST_URI' => '/api',
    ];

    private FixedHostnameLookup $hostnames;

    protected function setUp(): void
    {
        $this->hostnames = new FixedHostnameLookup();
    }

    public function testDescribesTheRequest(): void
    {
        $response = $this->get(['HTTP_USER_AGENT' => 'curl/8.23.0', 'HTTP_DNT' => '1']);
        self::assertSame(200, $response->status);
        self::assertSame(
            '{"client":{"ip":"8.8.8.8","mac_address":null,"port":"51234","ips":{"8.8.8.8":{"ip":"8.8.8.8","hostname":"host.example","count":1,"valid":true}},'
            . '"browser":{"name":"curl","version":"8.23.0"},"os":null,"device":"other",'
            . '"location":{"country":"DE","region":"Bavaria","city":"Munich","latitude":48.1374,"longitude":11.5755,"utc_offsets":["+01:00"]},"provider":{"asn":64500,"name":"Example"},'
            . '"blocklist":{"detected":false,"list_time":null},"anonymizer":{"tor":{"detected":true,"list_time":"2027-01-15T08:00:00+00:00"},'
            . '"proxy":{"detected":false,"headers":[],"addresses":[]}}},"connection":{"http":"HTTP\/2.0","tls":null,"cipher":null},'
            . '"request":{"id":"abc","time":"2027-01-15T08:00:10+00:00"},"http":{"USER":{"AGENT":"curl\/8.23.0"},"DNT":"1"}}',
            $response->body,
        );
    }

    #[DataProvider('formats')]
    public function testReturnsOnlyTheAddress(string $path, string $type, string $body): void
    {
        $response = $this->get(['REQUEST_URI' => $path, 'REMOTE_ADDR' => '2001:4860:4860:0::8888']);
        self::assertSame(200, $response->status);
        self::assertSame($type, $response->headers['Content-Type']);
        self::assertSame('no-store', $response->headers['Cache-Control']);
        self::assertSame($body, $response->body);
        self::assertSame([], $this->hostnames->asked);
    }

    /** @return iterable<array{string, string, string}> */
    public static function formats(): iterable
    {
        yield ['/api/ip', 'text/plain; charset=utf-8', "2001:4860:4860::8888\n"];
        yield ['/api/ip.txt?a=1', 'text/plain; charset=utf-8', "2001:4860:4860::8888\n"];
        yield ['/api/ip.json', 'application/json; charset=utf-8', '{"ip":"2001:4860:4860::8888","mac_address":null}'];
        yield ['/api/ip.yaml', 'application/yaml', "ip: \"2001:4860:4860::8888\"\nmac_address: null\n"];
    }

    public function testShowsTheMacAddressInAnIpv6Address(): void
    {
        $server = ['REMOTE_ADDR' => '2003:a::21b:44ff:fe11:3ab7'];
        self::assertSame('00:1b:44:11:3a:b7', $this->client($server)['mac_address']);
        self::assertSame(
            "ip: \"2003:a::21b:44ff:fe11:3ab7\"\nmac_address: \"00:1b:44:11:3a:b7\"\n",
            $this->get($server + ['REQUEST_URI' => '/api/ip.yaml'])->body,
        );
    }

    public function testReportsOutdatedFiles(): void
    {
        $status = $this->get(['REQUEST_URI' => '/api/status']);
        self::assertSame(200, $status->status);
        self::assertSame('{"current":true,"files":{"tor":{"current":true,"time":"2027-01-15T08:00:00+00:00"}}}', $status->body);

        $files = ['tor' => ['time' => 1_800_000_000, 'current' => true], 'vpn' => ['time' => null, 'current' => false]];
        $status = $this->api(files: $files)->handle(new Request(['REQUEST_URI' => '/api/status'] + self::SERVER), 0);
        self::assertSame(503, $status->status);
        self::assertStringStartsWith('{"current":false,', $status->body);
        self::assertStringEndsWith('"vpn":{"current":false,"time":null}}}', $status->body);
        self::assertSame([], $this->hostnames->asked);
    }

    public function testKnowsNoOtherFormat(): void
    {
        self::assertSame(404, $this->get(['REQUEST_URI' => '/api/ip.xml'])->status);
        self::assertStringStartsWith('{"client":', $this->get(['REQUEST_URI' => '/api/ipx'])->body);
        self::assertStringStartsWith('{"client":', $this->get(['REQUEST_URI' => '/x/api/ip'])->body);
    }

    public function testShowsTlsAndClientHints(): void
    {
        $data = json_decode($this->get([
            'TLS_PROTOCOL' => 'TLSv1.3',
            'TLS_CIPHER' => 'TLS_AES_256_GCM_SHA384',
            'HTTP_SEC_CH_UA' => '"Brave";v="143"',
            'HTTP_SEC_CH_UA_PLATFORM' => '"Linux"',
        ])->body, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['http' => 'HTTP/2.0', 'tls' => 'TLSv1.3', 'cipher' => 'TLS_AES_256_GCM_SHA384'], $data['connection']);
        self::assertSame(['name' => 'Brave', 'version' => '143'], $data['client']['browser']);
        self::assertSame('Linux', $data['client']['os']);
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
            '/^{"client":{"ip":null,"mac_address":null,"port":"","ips":{},"browser":null,"os":null,"device":"other","location":null,"provider":null,'
            . '"blocklist":{"detected":null,"list_time":null},"anonymizer":{"tor":{"detected":null,"list_time":"2027-01-15T08:00:00\+00:00"},'
            . '"proxy":{"detected":false,"headers":\[\],"addresses":\[\]}}},"connection":{"http":"","tls":null,"cipher":null},"request":{"id":"[0-9a-f]{24}","time":"1970-01-01T00:00:00\+00:00"},"http":{}}$/D',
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

    public function testLooksUpNothingForPrivateAddresses(): void
    {
        $client = $this->client(['REMOTE_ADDR' => '10.0.0.1']);
        self::assertNull($client['location']);
        self::assertNull($client['provider']);
        self::assertNull($client['anonymizer']['tor']['detected']);
    }

    /** @param list<string> $expected */
    #[DataProvider('offsets')]
    public function testKnowsTheTimeZonesOfTheCountry(?string $country, string $date, array $expected): void
    {
        $response = $this->api(country: $country)->handle(new Request(self::SERVER), (int) strtotime($date));
        $data = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($expected, $data['client']['location']['utc_offsets']);
    }

    /** @return iterable<array{string|null, string, list<string>}> */
    public static function offsets(): iterable
    {
        yield ['DE', '2027-01-15 UTC', ['+01:00']];
        yield ['DE', '2027-07-15 UTC', ['+02:00']];
        yield ['PT', '2027-01-15 UTC', ['-01:00', '+00:00']];
        yield ['AU', '2027-07-15 UTC', ['+08:00', '+08:45', '+09:30', '+10:00', '+10:30']];
        yield ['ZZ', '2027-01-15 UTC', []];
        yield ['DEU', '2027-01-15 UTC', []];
        yield [null, '2027-01-15 UTC', []];
    }

    public function testShowsHowAProxyNamesItself(): void
    {
        self::assertSame(
            ['detected' => true, 'headers' => ['Via', 'X-Forwarded-For'], 'addresses' => ['1.1.1.1']],
            $this->client(['HTTP_VIA' => '1.1 proxy', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 8.8.8.8'])['anonymizer']['proxy'],
        );
    }

    public function testChecksTheHostnameOnlyOnRequest(): void
    {
        self::assertArrayNotHasKey('hostname_check', $this->client([]));
        self::assertArrayNotHasKey('hostname_check', $this->client(['QUERY_STRING' => 'verify[]=hostname']));

        $query = ['QUERY_STRING' => 'a=1&verify=hostname'];
        self::assertSame([
            'verified' => true,
            'method' => 'Forward-confirmed reverse DNS: the PTR record of 8.8.8.8 names host.example, '
                . 'and an A record of host.example contains 8.8.8.8.',
        ], $this->client($query)['hostname_check']);
        self::assertSame([
            'verified' => false,
            'method' => 'Forward-confirmed reverse DNS failed: the PTR record of 2606:4700::1111 names host.example, '
                . 'but no AAAA record of host.example contains 2606:4700::1111.',
        ], $this->client($query + ['REMOTE_ADDR' => '2606:4700::1111'])['hostname_check']);
        self::assertSame(
            ['verified' => null, 'method' => 'Not checked, the address has no public hostname.'],
            $this->client($query + ['REMOTE_ADDR' => '10.0.0.1'])['hostname_check'],
        );
    }

    #[DataProvider('origins')]
    public function testAllowsOnlyTheOwnPageToReadTheSubdomains(string $host, string $path, ?string $origin): void
    {
        $response = $this->get(['HTTP_HOST' => $host, 'HTTP_ORIGIN' => 'https://evil.example', 'REQUEST_URI' => $path]);
        self::assertSame($origin, $response->headers['Access-Control-Allow-Origin'] ?? null);
    }

    /** @return iterable<array{string, string, string|null}> */
    public static function origins(): iterable
    {
        yield ['v4.ip.example.org', '/api/ip.json', 'https://ip.example.org'];
        yield ['v6.ip.example.org', '/api/ip.json', 'https://ip.example.org'];
        yield ['v6.localhost:8114', '/api/ip.json', 'http://localhost:8114'];
        yield ['v4.localhost.example.org', '/api/ip.json', 'https://localhost.example.org'];
        yield ['ip.example.org', '/api/ip.json', null];
        yield ['x.v4.example.org', '/api/ip.json', null];
        yield ['v4.ip.example.org', '/api', null];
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
     * @return array<string, mixed>
     */
    private function client(array $server): array
    {
        return json_decode($this->get($server)->body, true, flags: JSON_THROW_ON_ERROR)['client'];
    }

    /**
     * @param array<string, string> $server
     * @return array<string, array<string, mixed>>
     */
    private function ips(array $server): array
    {
        return $this->client($server)['ips'];
    }

    /** @param array<string, array{time: int|null, current: bool}> $files */
    private function api(
        int $wait = 0,
        ?string $country = 'DE',
        array $files = ['tor' => ['time' => 1_800_000_000, 'current' => true]],
    ): Api {
        $limit = self::createStub(RequestLimit::class);
        $limit->method('secondsToWait')->willReturn($wait);
        $locations = self::createStub(LocationLookup::class);
        $locations->method('location')->willReturn([
            'country' => $country,
            'region' => 'Bavaria',
            'city' => 'Munich',
            'latitude' => 48.1374,
            'longitude' => 11.5755,
        ]);
        $locations->method('provider')->willReturn(['asn' => 64500, 'name' => 'Example']);
        $tor = self::createStub(AddressList::class);
        $tor->method('contains')->willReturn(true);
        $tor->method('time')->willReturn(1_800_000_000);
        $blocklist = self::createStub(AddressList::class);
        $blocklist->method('contains')->willReturn(false);
        $status = self::createStub(DataFiles::class);
        $status->method('status')->willReturn($files);
        $inspect = new InspectAddress($locations, ['blocklist' => $blocklist, 'tor' => $tor]);
        return new Api(new DescribeClient($this->hostnames), $inspect, $limit, $status);
    }
}
