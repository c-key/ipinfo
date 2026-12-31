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
}
