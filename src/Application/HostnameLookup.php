<?php

declare(strict_types=1);

namespace IpInfo\Application;

use IpInfo\Domain\IpAddress;

interface HostnameLookup
{
    /** @return string|null null when the address has no name */
    public function find(IpAddress $address): ?string;
}
