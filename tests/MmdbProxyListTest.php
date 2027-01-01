<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Domain\IpAddress;
use IpInfo\Infrastructure\MmdbProxyList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MmdbProxyListTest extends TestCase
{
    use TemporaryDirectory;

    /** @param array<string, mixed> $record */
    #[DataProvider('records')]
    public function testFindsProxies(array $record, bool $expected): void
    {
        file_put_contents('proxies', MmdbFile::build($record));
        self::assertSame($expected, new MmdbProxyList('proxies', 0)->contains(self::address()));
    }

    /** @return iterable<array{array<string, mixed>, bool}> */
    public static function records(): iterable
    {
        yield [['is_anonymous' => true, 'is_public_proxy' => true], true];
        yield [['is_public_proxy' => true, 'is_tor_exit_node' => true], true];
        yield [['is_anonymous' => true], true];
        yield [['is_anonymous' => true, 'is_tor_exit_node' => false], true];
        yield [['is_anonymous' => true, 'is_tor_exit_node' => true], false];
        yield [['is_anonymous' => false, 'is_public_proxy' => false], false];
        yield [['other' => 'x'], false];
    }

    public function testGivesNoAnswerFromAMissingOrOldList(): void
    {
        self::assertNull(new MmdbProxyList('missing', 0)->time());
        self::assertNull(new MmdbProxyList('missing', 1)->contains(self::address()));

        file_put_contents('proxies', MmdbFile::build(['is_public_proxy' => true]));
        touch('proxies', 1000);
        self::assertSame(1000, new MmdbProxyList('proxies', 1000)->time());
        self::assertTrue(new MmdbProxyList('proxies', 1000)->contains(self::address()));
        self::assertNull(new MmdbProxyList('proxies', 1001)->contains(self::address()));
    }

    private static function address(): IpAddress
    {
        return IpAddress::parse('2001:db8::1') ?? self::fail('This is an address.');
    }
}
