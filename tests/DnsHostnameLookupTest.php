<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Domain\IpAddress;
use IpInfo\Infrastructure\DnsHostnameLookup;
use PHPUnit\Framework\TestCase;

final class DnsHostnameLookupTest extends TestCase
{
    public function testFindsTheNameOfTheLocalMachine(): void
    {
        $address = IpAddress::parse('127.0.0.1');
        self::assertNotNull($address);
        // From /etc/hosts, needs no network.
        self::assertSame('localhost', new DnsHostnameLookup()->find($address));
        self::assertFalse(new DnsHostnameLookup()->leadsTo('name.invalid', $address));
    }
}
