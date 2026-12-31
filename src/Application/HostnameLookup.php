<?php

declare(strict_types=1);

namespace IpInfo\Application;

use IpInfo\Domain\IpAddress;

interface HostnameLookup
{
    /** @return string|null null when the address has no name */
    public function find(IpAddress $address): ?string;

    /** Whether the name leads back to the address. */
    public function leadsTo(string $hostname, IpAddress $address): bool;
}
