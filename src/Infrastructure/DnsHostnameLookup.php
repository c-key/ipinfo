<?php

declare(strict_types=1);

namespace IpInfo\Infrastructure;

use IpInfo\Application\HostnameLookup;
use IpInfo\Domain\IpAddress;

final readonly class DnsHostnameLookup implements HostnameLookup
{
    public function find(IpAddress $address): ?string
    {
        $name = gethostbyaddr($address->text);
        // PHP returns the address itself when it has no name.
        return $name === false || $name === $address->text ? null : $name;
    }

    public function leadsTo(string $hostname, IpAddress $address): bool
    {
        [$type, $key] = str_contains($address->text, ':') ? [DNS_AAAA, 'ipv6'] : [DNS_A, 'ip'];
        // The dot at the end stops the resolver from trying the domain of the web host.
        foreach (@dns_get_record(rtrim($hostname, '.') . '.', $type) ?: [] as $record) {
            if (IpAddress::parse((string) ($record[$key] ?? ''))?->text === $address->text) {
                return true;
            }
        }
        return false;
    }
}
