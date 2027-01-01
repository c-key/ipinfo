<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Domain\IpAddress;
use IpInfo\Infrastructure\FileAddressList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FileAddressListTest extends TestCase
{
    use TemporaryDirectory;

    private const string TEXT = <<<'TEXT'
        # comment 10:20:30
        192.0.2.7
        198.51.100.77/25
        198.51.100.64/26
        203.0.113.0/30
        203.0.113.2/31
        999.1.1.1
        {"version":"8.0","or_addresses":["192.0.2.200:443","[2001:db8:1::5]:9001"]}
        2001:db8:2::/47
        TEXT;

    #[DataProvider('addresses')]
    public function testFindsAddresses(string $address, bool $expected): void
    {
        file_put_contents('list', implode(FileAddressList::records(self::TEXT)));
        self::assertSame($expected, new FileAddressList('list', 0)->contains(self::address($address)));
    }

    /** @return iterable<array{string, bool}> */
    public static function addresses(): iterable
    {
        yield ['192.0.2.7', true];
        yield ['192.0.2.6', false];
        yield ['192.0.2.8', false];
        yield ['192.0.2.200', true];
        yield ['198.51.99.255', false];
        yield ['198.51.100.0', true];
        yield ['198.51.100.127', true];
        yield ['198.51.100.128', false];
        yield ['203.0.113.3', true];
        yield ['203.0.113.4', false];
        yield ['1.1.1.1', false];
        yield ['255.255.255.255', false];
        yield ['2001:db8:1::5', true];
        yield ['2001:db8:1::6', false];
        yield ['2001:db8:2::', true];
        yield ['2001:db8:3:ffff:ffff:ffff:ffff:ffff', true];
        yield ['2001:db8:4::', false];
        yield ['::c000:207', false];
    }

    public function testMergesOverlapsAndIgnoresOtherText(): void
    {
        self::assertCount(6, FileAddressList::records(self::TEXT));
        self::assertSame([], FileAddressList::records('<html>12:30</html>'));
    }

    public function testMergesNetworksThatFollowEachOther(): void
    {
        self::assertSame(
            FileAddressList::records("10.0.0.0/23\n2001:db8::/47\nffff::/16"),
            FileAddressList::records("2001:db8:1::/48\n10.0.1.0/24,DE\nffff::/16\n10.0.0.0/24\n2001:db8::/48\nffff:ffff::/32"),
        );
        self::assertCount(2, FileAddressList::records("10.0.0.0/24\n10.0.1.1"));
    }

    public function testGivesNoAnswerFromAMissingOrOldList(): void
    {
        $address = self::address('192.0.2.7');
        self::assertNull(new FileAddressList('missing', 0)->contains($address));
        self::assertNull(new FileAddressList('missing', 0)->time());

        file_put_contents('list', implode(FileAddressList::records('192.0.2.7')));
        touch('list', 1000);
        self::assertSame(1000, new FileAddressList('list', 1000)->time());
        self::assertTrue(new FileAddressList('list', 1000)->contains($address));
        self::assertNull(new FileAddressList('list', 1001)->contains($address));
    }

    private static function address(string $text): IpAddress
    {
        return IpAddress::parse($text) ?? self::fail("$text is not an address.");
    }

    public function testGivesNoAnswerForIpv6WhenTheSourceHasOnlyIpv4(): void
    {
        file_put_contents('list', implode(FileAddressList::records(self::TEXT)));
        $list = new FileAddressList('list', 0, onlyIpv4: true);
        self::assertTrue($list->contains(self::address('192.0.2.7')));
        self::assertFalse($list->contains(self::address('192.0.2.8')));
        self::assertNull($list->contains(self::address('2001:db8:1::5')));
    }
}
