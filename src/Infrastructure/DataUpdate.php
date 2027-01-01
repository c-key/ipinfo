<?php

declare(strict_types=1);

namespace IpInfo\Infrastructure;

use Closure;
use MaxMind\Db\Reader;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Downloads the lists and databases that are due. A failed download keeps the previous file. */
final readonly class DataUpdate
{
    private const string X4B = 'https://raw.githubusercontent.com/X4BNet/lists_vpn/main/output';
    private const string VPN_SERVERS = 'https://raw.githubusercontent.com/Joe12387/open-source-vpn-ip-lists/master';

    /**
     * "every" is a little shorter than the cron interval, because cron does not start to the second.
     * Fewer records than "minimum" mean that a source is broken.
     */
    private const array LISTS = [
        'tor' => ['every' => 55 * 60, 'minimum' => 250, 'urls' => [
            'https://check.torproject.org/torbulkexitlist',
            // Only this source knows IPv6 addresses.
            'https://onionoo.torproject.org/details?flag=Exit&running=true&fields=exit_addresses,or_addresses',
        ]],
        'vpn' => ['every' => 23 * 3600, 'minimum' => 5000, 'urls' => [
            self::X4B . '/vpn/ipv4.txt',
            self::X4B . '/vpn/ipv6.txt',
            self::VPN_SERVERS . '/airvpn.txt',
            self::VPN_SERVERS . '/ivpn.txt',
            self::VPN_SERVERS . '/mullvad.txt',
            self::VPN_SERVERS . '/nordvpn.txt',
            self::VPN_SERVERS . '/ovpn.txt',
            self::VPN_SERVERS . '/pia.txt',
            self::VPN_SERVERS . '/protonvpn.txt',
            self::VPN_SERVERS . '/riseupvpn.txt',
            self::VPN_SERVERS . '/surfshark.txt',
            self::VPN_SERVERS . '/windscribe.txt',
        ]],
        'datacenter' => ['every' => 23 * 3600, 'minimum' => 10000, 'urls' => [
            self::X4B . '/datacenter/ipv4.txt',
            self::X4B . '/datacenter/ipv6.txt',
        ]],
        'private_relay' => ['every' => 23 * 3600, 'minimum' => 1000, 'urls' => [
            'https://mask-api.icloud.com/egress-ip-ranges.csv',
        ]],
        // Addresses on at least 3 of more than 30 blocklists. With fewer, wrong entries are more likely.
        'blocklist' => ['every' => 23 * 3600, 'minimum' => 3000, 'urls' => [
            'https://raw.githubusercontent.com/stamparm/ipsum/master/levels/3.txt',
        ]],
    ];

    /**
     * @param Closure(string, string): bool $download gets the URL and the target file
     * @param string|null $proxyToken of an account at IP2Location, without it there is no list of public proxies
     */
    public function __construct(private string $directory, private Closure $download, private ?string $proxyToken = null)
    {
    }

    /** @return array<string, string|null> error by name of the updated file, null when it worked */
    public function run(int $now): array
    {
        $results = [];
        foreach (self::LISTS as $name => $list) {
            if ($now - $this->time("$name.bin") >= $list['every']) {
                $results[$name] = self::attempt(fn () => $this->updateList($name, $list['urls'], $list['minimum'], $now));
            }
        }
        foreach (['city', 'asn'] as $name) {
            if (gmdate('Y-m', $this->time("$name.mmdb")) < gmdate('Y-m', $now)) {
                $results[$name] = self::attempt(fn () => $this->updateDatabase($name, $now));
            }
        }
        $token = $this->proxyToken;
        if ($token !== null && $now - $this->time('public_proxy.mmdb') >= 23 * 3600) {
            $results['public_proxy'] = self::attempt(fn () => $this->updateProxies($token, $now));
        }
        return $results;
    }

    /** @param list<string> $urls */
    private function updateList(string $name, array $urls, int $minimum, int $now): void
    {
        $text = '';
        foreach ($urls as $url) {
            $text .= file_get_contents($this->fetch($url, $name)) . "\n";
        }
        $records = FileAddressList::records($text);
        if (count($records) < $minimum) {
            throw new RuntimeException('only ' . count($records) . ' records');
        }
        file_put_contents("$this->directory/$name.tmp", implode($records));
        $this->publish($name, "$name.bin", $now);
    }

    /** DB-IP publishes one file per month on its first day. Until then the previous month is the newest. */
    private function updateDatabase(string $name, int $now): void
    {
        $month = gmdate('Y-m', $now);
        try {
            $archive = $this->fetch(self::databaseUrl($name, $month), $name);
        } catch (RuntimeException $error) {
            $month = gmdate('Y-m', (int) strtotime("$month-01 -1 day UTC"));
            if (gmdate('Y-m', $this->time("$name.mmdb")) >= $month) {
                throw $error;
            }
            $archive = $this->fetch(self::databaseUrl($name, $month), $name);
        }
        $this->publishDatabase($name, "compress.zlib://$archive", (int) strtotime("$month-01 UTC"));
    }

    private function updateProxies(string $token, int $now): void
    {
        $url = 'https://www.ip2location.com/download?file=PX10LITEMMDB&token=' . rawurlencode($token);
        $archive = $this->fetch($url, 'public_proxy');
        $zip = new ZipArchive();
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            // A wrong token or too many downloads give status 200 and a short text such as NO PERMISSION.
            throw new RuntimeException('no ZIP file, IP2Location answers: ' . file_get_contents($archive, length: 100));
        }
        $names = array_map(static fn (int $index): string => (string) $zip->getNameIndex($index), range(0, $zip->count() - 1));
        $zip->close();
        $name = array_find($names, static fn (string $name): bool => str_ends_with(strtolower($name), '.mmdb'))
            ?? throw new RuntimeException('no database in the ZIP file');
        $this->publishDatabase('public_proxy', "zip://$archive#$name", $now);
    }

    private function publishDatabase(string $name, string $source, int $time): void
    {
        $file = "$this->directory/$name.tmp";
        copy($source, "$file.mmdb");
        rename("$file.mmdb", $file);
        // Fails for an incomplete file, because the description is at its end.
        new Reader($file)->close();
        $this->publish($name, "$name.mmdb", $time);
    }

    private static function databaseUrl(string $name, string $month): string
    {
        return "https://download.db-ip.com/free/dbip-$name-lite-$month.mmdb.gz";
    }

    private function fetch(string $url, string $name): string
    {
        $file = "$this->directory/$name.tmp";
        if (!($this->download)($url, $file)) {
            // Cron mails this message, therefore it must not contain the token.
            throw new RuntimeException('cannot download ' . preg_replace('/token=.*/', 'token=[hidden]', $url));
        }
        return $file;
    }

    /** Requests see either the old or the complete new file. */
    private function publish(string $name, string $target, int $time): void
    {
        touch("$this->directory/$name.tmp", $time);
        rename("$this->directory/$name.tmp", "$this->directory/$target");
    }

    private function time(string $file): int
    {
        return (int) @filemtime("$this->directory/$file");
    }

    private static function attempt(Closure $update): ?string
    {
        try {
            $update();
            return null;
        } catch (Throwable $error) {
            return $error->getMessage();
        }
    }
}
