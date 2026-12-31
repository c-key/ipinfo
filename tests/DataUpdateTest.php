<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Infrastructure\DataUpdate;
use PHPUnit\Framework\TestCase;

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
        $all = ['tor', 'vpn', 'datacenter', 'private_relay', 'city', 'asn'];
        self::assertSame(array_fill_keys($all, null), $this->update(self::NOW));
        self::assertSame(['asn.mmdb', 'city.mmdb', 'datacenter.bin', 'private_relay.bin', 'tor.bin', 'vpn.bin'], glob('*'));
        self::assertCount(19, $this->asked);
        self::assertSame(self::NOW, filemtime('tor.bin'));
        self::assertSame('2027-01-01 00:00', gmdate('Y-m-d H:i', (int) filemtime('city.mmdb')));

        self::assertSame([], $this->update(self::NOW + 54 * 60));
        self::assertSame(['tor' => null], $this->update(self::NOW + 55 * 60));
        self::assertSame(['tor', 'vpn', 'datacenter', 'private_relay'], array_keys($this->update(self::NOW + 23 * 3600)));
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

    /** @return array<string, string|null> */
    private function update(int $now): array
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
        })->run($now);
    }

    private static function addresses(): string
    {
        return implode("\n", array_map(static fn (int $number): string => long2ip(2 * $number), range(1, 10_000)));
    }
}
