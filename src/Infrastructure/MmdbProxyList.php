<?php

declare(strict_types=1);

namespace IpInfo\Infrastructure;

use IpInfo\Application\AddressList;
use IpInfo\Domain\IpAddress;
use MaxMind\Db\Reader;

/** Reads IP2Proxy LITE, whose records have the fields of the GeoIP2 Anonymous IP database. */
final readonly class MmdbProxyList implements AddressList
{
    /** @param int $oldest a list from before this time gives no answer */
    public function __construct(private string $file, private int $oldest)
    {
    }

    public function contains(IpAddress $address): ?bool
    {
        if (($this->time() ?? 0) < $this->oldest) {
            return null;
        }
        $record = new Reader($this->file)->get($address->text);
        if (!is_array($record)) {
            return false;
        }
        // Web proxies may be marked only as anonymous. Tor has its own list.
        return ($record['is_public_proxy'] ?? false) === true
            || ($record['is_anonymous'] ?? false) === true && ($record['is_tor_exit_node'] ?? false) !== true;
    }

    public function time(): ?int
    {
        return is_file($this->file) ? (int) filemtime($this->file) : null;
    }
}
