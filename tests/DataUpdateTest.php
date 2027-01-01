<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Infrastructure\DataUpdate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class DataUpdateTest extends TestCase
{
    use TemporaryDirectory;

    /** 2027-01-15 08:00:00 UTC */
    private const int NOW = 1_800_000_000;

    /** @var list<string> */
    private array $asked = [];

    /** @var array<string, string|null> content by a part of the URL, null for a failed download */
    private array $answers = [];

    public function testDownloadsOnlyWhatIsDue(): void
    {
        $all = ['tor', 'vpn', 'datacenter', 'private_relay', 'blocklist', 'city', 'asn'];
        self::assertSame(array_fill_keys($all, null), $this->update(self::NOW));
        $files = ['asn.mmdb', 'blocklist.bin', 'city.mmdb', 'datacenter.bin', 'private_relay.bin', 'tor.bin', 'vpn.bin'];
        self::assertSame($files, glob('*'));
        self::assertCount(20, $this->asked);
        self::assertSame(self::NOW, filemtime('tor.bin'));
        self::assertSame('2027-01-01 00:00', gmdate('Y-m-d H:i', (int) filemtime('city.mmdb')));

        self::assertSame([], $this->update(self::NOW + 54 * 60));
        self::assertSame(['tor' => null], $this->update(self::NOW + 55 * 60));
        self::assertSame(['tor', 'vpn', 'datacenter', 'private_relay', 'blocklist'], array_keys($this->update(self::NOW + 23 * 3600)));
        self::assertSame($all, array_keys($this->update(self::NOW + 17 * 86_400)));
    }

    public function testKeepsTheOldFilesWhenASourceFails(): void
    {
        $this->update(self::NOW);
        $before = array_map(md5_file(...), glob('*.{bin,mmdb}', GLOB_BRACE) ?: []);
        $this->answers = ['torbulk' => 'Sorry', 'onionoo' => 'Sorry', 'mullvad' => null, 'datacenter' => '', 'icloud' => '<html>', 'city' => 'x', 'asn' => null];
        $results = $this->update(self::NOW + 17 * 86_400);
        self::assertSame('only 0 records', $results['tor']);
        self::assertStringStartsWith('cannot download https://raw.githubusercontent.com/', (string) $results['vpn']);
        self::assertSame('only 0 records', $results['datacenter']);
        self::assertSame('only 0 records', $results['private_relay']);
        self::assertStringContainsString('city.tmp', (string) $results['city']);
        self::assertSame('cannot download https://download.db-ip.com/free/dbip-asn-lite-2027-02.mmdb.gz', $results['asn']);
        self::assertSame($before, array_map(md5_file(...), glob('*.{bin,mmdb}', GLOB_BRACE) ?: []));
        self::assertSame(self::NOW, filemtime('tor.bin'));
    }

    public function testStartsWithThePreviousMonthUntilTheNewFileExists(): void
    {
        $this->answers = ['lite-2027-01' => null];
        self::assertNull($this->update(self::NOW)['city']);
        self::assertSame('2026-12-01', gmdate('Y-m-d', (int) filemtime('city.mmdb')));

        $this->asked = [];
        self::assertStringContainsString('2027-01', (string) $this->update(self::NOW + 60)['city']);
        self::assertSame([], preg_grep('/2026-12/', $this->asked));

        $this->answers = [];
        self::assertSame(['city' => null, 'asn' => null], $this->update(self::NOW + 120));
        self::assertSame('2027-01-01', gmdate('Y-m-d', (int) filemtime('city.mmdb')));
    }

    public function testDownloadsProxiesOnlyWithAToken(): void
    {
        $database = MmdbFile::build(['is_public_proxy' => true]);
        $this->answers = ['PX10LITEMMDB&token=a%26b' => self::zip(['LICENSE.TXT' => 'x', 'IP2PROXY.MMDB' => $database])];
        $this->finishOtherUpdates();
        self::assertSame([], $this->update(self::NOW));
        self::assertSame(['public_proxy' => null], $this->update(self::NOW, 'a&b'));
        self::assertStringEqualsFile('public_proxy.mmdb', $database);
        self::assertSame(self::NOW, filemtime('public_proxy.mmdb'));

        self::assertSame([], $this->update(self::NOW + 23 * 3600 - 1, 'a&b'));
        self::assertSame(['public_proxy' => null], $this->update(self::NOW + 23 * 3600, 'a&b'));
    }

    #[DataProvider('brokenProxies')]
    public function testKeepsTheOldProxiesAndHidesTheToken(?string $answer, string $error): void
    {
        $this->finishOtherUpdates();
        file_put_contents('public_proxy.mmdb', 'old');
        touch('public_proxy.mmdb', 1000);
        $this->answers = ['PX10' => $answer];
        $message = (string) $this->update(self::NOW, 'secret')['public_proxy'];
        self::assertStringContainsString($error, $message);
        self::assertStringNotContainsString('secret', $message);
        self::assertStringEqualsFile('public_proxy.mmdb', 'old');
    }

    /** @return iterable<array{string|null, string}> */
    public static function brokenProxies(): iterable
    {
        yield [null, 'cannot download https://www.ip2location.com/download?file=PX10LITEMMDB&token=[hidden]'];
        yield ['NO PERMISSION', 'no ZIP file, IP2Location answers: NO PERMISSION'];
        yield [self::zip(['README.TXT' => 'x']), 'no database in the ZIP file'];
        yield [self::zip(['A.MMDB' => 'x']), 'public_proxy.tmp'];
    }

    /** Building the large lists again would only make these tests slow. */
    private function finishOtherUpdates(): void
    {
        foreach (['tor.bin', 'vpn.bin', 'datacenter.bin', 'private_relay.bin', 'blocklist.bin', 'city.mmdb', 'asn.mmdb'] as $file) {
            touch($file, self::NOW + 86_400);
        }
    }

    /** @param array<string, string> $files */
    private static function zip(array $files): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ipinfo');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);
        return $content;
    }

    /** @return array<string, string|null> */
    private function update(int $now, ?string $token = null): array
    {
        clearstatcache();
        return new DataUpdate($this->directory, function (string $url, string $file): bool {
            $this->asked[] = $url;
            foreach ($this->answers as $part => $answer) {
                if (str_contains($url, $part)) {
                    return $answer !== null && file_put_contents($file, $answer) !== false;
                }
            }
            $answer = str_ends_with($url, '.gz') ? (string) gzencode(MmdbFile::build(['x' => 'y'])) : self::addresses();
            return file_put_contents($file, $answer) !== false;
        }, $token)->run($now);
    }

    private static function addresses(): string
    {
        return implode("\n", array_map(static fn (int $number): string => long2ip(2 * $number), range(1, 10_000)));
    }
}
