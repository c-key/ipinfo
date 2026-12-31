<?php

declare(strict_types=1);

namespace IpInfo\Application;

use IpInfo\Domain\IpAddress;

final readonly class DescribeClient
{
    public function __construct(private HostnameLookup $hostnames)
    {
    }

    /**
     * Only the connection address is certain. The client may write anything into the headers, therefore
     * header addresses are listed but never looked up. A lookup would reveal internal names of the web host.
     *
     * @param list<string> $claimed addresses from headers such as X-Forwarded-For
     * @return array{ip: string|null, ips: array<string, array{ip: string, hostname: string|null, count: int, valid: bool}>}
     */
    public function describe(string $connection, array $claimed): array
    {
        $connected = IpAddress::parse($connection);
        $ips = [];
        foreach ([$connected, ...array_map(IpAddress::parse(...), $claimed)] as $address) {
            if ($address === null) {
                continue;
            }
            $ips[$address->text] ??= [
                'ip' => $address->text,
                'hostname' => $address === $connected && $address->isPublic() ? $this->hostnames->find($address) : null,
                'count' => 0,
                'valid' => $address->isPublic(),
            ];
            $ips[$address->text]['count']++;
        }
        return ['ip' => $connected?->text, 'ips' => $ips];
    }

    /**
     * The network operator may set any hostname. It is only credible when the name also leads back to the address.
     * The answer leaves out where the name leads instead, because that could be an internal address of the web host.
     *
     * @return array{verified: bool|null, method: string} null when there is no hostname
     */
    public function checkHostname(string $connection, ?string $hostname): array
    {
        $address = IpAddress::parse($connection);
        $verified = $address === null || $hostname === null ? null : $this->hostnames->leadsTo($hostname, $address);
        $type = str_contains($connection, ':') ? 'AAAA' : 'A';
        $method = match ($verified) {
            null => 'Not checked, the address has no public hostname.',
            true => "Forward-confirmed reverse DNS: the PTR record of $connection names $hostname, "
                . "and an $type record of $hostname contains $connection.",
            false => "Forward-confirmed reverse DNS failed: the PTR record of $connection names $hostname, "
                . "but no $type record of $hostname contains $connection.",
        };
        return ['verified' => $verified, 'method' => $method];
    }
}
