<?php

declare(strict_types=1);

namespace IpInfo\Application;

use IpInfo\Domain\IpAddress;

interface LocationLookup
{
    /**
     * @return array{
     *     country: string|null,
     *     region: string|null,
     *     city: string|null,
     *     latitude: float|null,
     *     longitude: float|null,
     * }|null null when unknown
     */
    public function location(IpAddress $address): ?array;

    /** @return array{asn: int|null, name: string|null}|null null when unknown */
    public function provider(IpAddress $address): ?array;
}
