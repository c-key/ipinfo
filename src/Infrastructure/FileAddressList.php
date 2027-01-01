<?php

declare(strict_types=1);

namespace IpInfo\Infrastructure;

use IpInfo\Application\AddressList;
use IpInfo\Domain\IpAddress;

/**
 * Sorted networks in one binary file, so that a request reads only a few records instead of the whole list.
 * Each record holds the first and the last address with 16 bytes each. IPv4 is stored as ::ffff:192.0.2.1.
 */
final readonly class FileAddressList implements AddressList
{
    private const int RECORD = 32;

    /**
     * @param int $oldest a list from before this time gives no answer, because its addresses may have changed hands
     * @param bool $onlyIpv4 the source has no IPv6 addresses, so there is no answer for them
     */
    public function __construct(private string $file, private int $oldest, private bool $onlyIpv4 = false)
    {
    }

    public function contains(IpAddress $address): ?bool
    {
        if (($this->time() ?? 0) < $this->oldest || $this->onlyIpv4 && str_contains($address->text, ':')) {
            return null;
        }
        $file = @fopen($this->file, 'rb');
        if ($file === false) {
            return null;
        }
        $wanted = self::bytes($address->text);
        $low = 0;
        $high = intdiv(fstat($file)['size'] ?? 0, self::RECORD) - 1;
        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            fseek($file, $middle * self::RECORD);
            $record = (string) fread($file, self::RECORD);
            if ($wanted < substr($record, 0, 16)) {
                $high = $middle - 1;
            } elseif ($wanted > substr($record, 16)) {
                $low = $middle + 1;
            } else {
                return true;
            }
        }
        return false;
    }

    public function time(): ?int
    {
        return is_file($this->file) ? (int) filemtime($this->file) : null;
    }

    /**
     * Finds addresses and networks such as 192.0.2.0/24 in any text, so plain lists and JSON need no parser of their own.
     *
     * @return list<string> records in ascending order, networks that overlap or follow each other are one record
     */
    public static function records(string $text): array
    {
        $networks = self::networks($text);
        sort($networks, SORT_STRING);
        $records = [];
        $first = $last = '';
        foreach ($networks as $network) {
            if ($first !== '' && substr($network, 0, 16) <= self::next($last)) {
                $last = max($last, substr($network, 16));
                continue;
            }
            $records[] = $first . $last;
            [$first, $last] = str_split($network, 16);
        }
        $records[] = $first . $last;
        // Before the first network there is nothing to store.
        return array_slice($records, 1);
    }

    /** @return list<string> */
    private static function networks(string $text): array
    {
        $networks = [];
        // Line by line, because all matches of a long list at once need more memory than many hosters allow.
        for ($line = strtok($text, "\n"); $line !== false; $line = strtok("\n")) {
            $matches = [];
            preg_match_all('~((?:\d+\.){3}\d+|[0-9a-f]*:[0-9a-f:]*:[0-9a-f:]*)(?:/(\d+))?~i', $line, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                if (filter_var($match[1], FILTER_VALIDATE_IP) !== false) {
                    $networks[] = self::network($match[1], $match[2] ?? null);
                }
            }
        }
        return $networks;
    }

    /** The address after this one. The last address of all stays, nothing can follow it. */
    private static function next(string $address): string
    {
        $kept = rtrim($address, "\xff");
        if ($kept === '') {
            return $address;
        }
        return str_pad(substr($kept, 0, -1) . chr(ord($kept[-1]) + 1 & 0xff), 16, "\0");
    }

    private static function network(string $address, ?string $prefix): string
    {
        $bits = $prefix === null ? 128 : min(128, (int) $prefix + (str_contains($address, ':') ? 0 : 96));
        $mask = str_repeat("\xff", intdiv($bits, 8));
        $mask = str_pad($bits % 8 === 0 ? $mask : $mask . chr(0xff << 8 - $bits % 8 & 0xff), 16, "\0");
        $bytes = self::bytes($address);
        return ($bytes & $mask) . ($bytes | ~$mask);
    }

    private static function bytes(string $address): string
    {
        return str_pad((string) inet_pton($address), 16, "\0\0\0\0\0\0\0\0\0\0\xff\xff", STR_PAD_LEFT);
    }
}
