<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Domain\IpAddress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class IpAddressTest extends TestCase
{
    #[TestWith(['8.8.8.8', '8.8.8.8'])]
    #[TestWith([' 8.8.8.8 ', '8.8.8.8'])]
    #[TestWith(['8.8.8.8:1234', '8.8.8.8'])]
    #[TestWith(['2A00:1450:0:0::1', '2a00:1450::1'])]
    #[TestWith(['[2a00:1450::1]', '2a00:1450::1'])]
    #[TestWith(['[2a00:1450::1]:443', '2a00:1450::1'])]
    public function testReadsTheNotationsOfProxies(string $text, string $expected): void
    {
        self::assertSame($expected, IpAddress::parse($text)?->text);
    }

    #[TestWith([''])]
    #[TestWith(['unknown'])]
    #[TestWith(['8.8.8'])]
    #[TestWith(['8.8.8.256'])]
    #[TestWith(['8.8.8.8:x'])]
    #[TestWith(['x8.8.8.8:1'])]
    #[TestWith(['x[2a00:1450::1]'])]
    #[TestWith(['[x]:1'])]
    public function testRejectsEverythingElse(string $text): void
    {
        self::assertNull(IpAddress::parse($text));
    }

    #[TestWith(['8.8.8.8', true])]
    #[TestWith(['2a00:1450::1', true])]
    #[TestWith(['10.0.0.1', false])]
    #[TestWith(['100.64.0.1', false])]
    #[TestWith(['127.0.0.1', false])]
    #[TestWith(['169.254.1.1', false])]
    #[TestWith(['::1', false])]
    #[TestWith(['fd00::1', false])]
    public function testKnowsPublicAddresses(string $text, bool $expected): void
    {
        self::assertSame($expected, IpAddress::parse($text)?->isPublic());
    }

    #[TestWith(['2003:a:b::21b:44ff:fe11:3ab7', '00:1b:44:11:3a:b7'])]
    #[TestWith(['2003:a:b:0:f6ff:ffff:feff:ff01', 'f4:ff:ff:ff:ff:01'])]
    // Random, as with privacy extensions
    #[TestWith(['2003:a:b::21b:44ff:fd11:3ab7', null])]
    #[TestWith(['2003:a:b::21b:44fe:fe11:3ab7', null])]
    // Changed at random by the device or not an address of a single card
    #[TestWith(['2003:a:b::1b:44ff:fe11:3ab7', null])]
    #[TestWith(['2003:a:b::31b:44ff:fe11:3ab7', null])]
    #[TestWith(['8.8.8.8', null])]
    public function testFindsTheMacAddressOfTheDevice(string $text, ?string $expected): void
    {
        self::assertSame($expected, IpAddress::parse($text)?->macAddress());
    }
}
