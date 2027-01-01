<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Domain\IpAddress;
use IpInfo\Infrastructure\MmdbLocationLookup;
use PHPUnit\Framework\TestCase;

final class MmdbLocationLookupTest extends TestCase
{
    use TemporaryDirectory;

    public function testReadsTheDatabases(): void
    {
        file_put_contents('city', MmdbFile::build([
            'country' => ['iso_code' => 'DE', 'names' => ['en' => 'Germany']],
            'subdivisions' => [['names' => ['en' => 'Bavaria']]],
            'city' => ['names' => ['en' => 'Munich']],
            'location' => ['latitude' => 48.1374, 'longitude' => -11.5],
        ]));
        file_put_contents('asn', MmdbFile::build(['autonomous_system_number' => 64500, 'autonomous_system_organization' => 'Example']));
        self::assertSame(
            [
                ['country' => 'DE', 'region' => 'Bavaria', 'city' => 'Munich', 'latitude' => 48.1374, 'longitude' => -11.5],
                ['asn' => 64500, 'name' => 'Example'],
            ],
            self::find(new MmdbLocationLookup('city', 'asn')),
        );
    }

    public function testAcceptsMissingFieldsAndFiles(): void
    {
        file_put_contents('city', MmdbFile::build(['country' => ['iso_code' => 'DE'], 'city' => 'x', 'subdivisions' => [], 'location' => ['latitude' => 'x']]));
        file_put_contents('asn', MmdbFile::build(['autonomous_system_number' => 'x', 'autonomous_system_organization' => '']));
        self::assertSame(
            [
                ['country' => 'DE', 'region' => null, 'city' => null, 'latitude' => null, 'longitude' => null],
                ['asn' => null, 'name' => null],
            ],
            self::find(new MmdbLocationLookup('city', 'asn')),
        );
        self::assertSame([null, null], self::find(new MmdbLocationLookup('missing', 'missing')));
    }

    /** @return array{mixed, mixed} */
    private static function find(MmdbLocationLookup $lookup): array
    {
        $address = IpAddress::parse('2001:db8::1');
        self::assertNotNull($address);
        return [$lookup->location($address), $lookup->provider($address)];
    }
}
