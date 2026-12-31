<?php

declare(strict_types=1);

namespace IpInfo\Application;

use IpInfo\Domain\IpAddress;

interface AddressList
{
    /** @return bool|null null when the list is missing or too old for an answer */
    public function contains(IpAddress $address): ?bool;

    /** @return int|null when the list was downloaded */
    public function time(): ?int;
}
