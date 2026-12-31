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
}
