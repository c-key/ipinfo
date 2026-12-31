<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Application\HostnameLookup;
use IpInfo\Domain\IpAddress;

/** Answers without DNS and remembers the questions. */
final class FixedHostnameLookup implements HostnameLookup
{
    /** @var list<string> */
    public array $asked = [];

    public function find(IpAddress $address): string
    {
        $this->asked[] = $address->text;
        return 'host.example';
    }

    public function leadsTo(string $hostname, IpAddress $address): bool
    {
        return $hostname === 'host.example' && $address->text === '8.8.8.8';
    }
}
