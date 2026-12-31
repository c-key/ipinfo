<?php

declare(strict_types=1);

namespace IpInfo\Application;

use IpInfo\Domain\IpAddress;

/** Answers from files on this server. The address is not sent to anyone. */
final readonly class InspectAddress
{
    /** @param array<string, AddressList> $lists for example tor and vpn */
    public function __construct(private LocationLookup $locations, private array $lists)
    {
    }

    /**
     * @return array{
     *     location: array{country: string|null, region: string|null, city: string|null}|null,
     *     provider: array{asn: int|null, name: string|null}|null,
     *     lists: array<string, array{detected: bool|null, list_time: string|null}>,
     * }
     */
    public function inspect(string $connection): array
    {
        $address = IpAddress::parse($connection);
        $address = $address?->isPublic() === true ? $address : null;
        return [
            'location' => $address === null ? null : $this->locations->location($address),
            'provider' => $address === null ? null : $this->locations->provider($address),
            'lists' => array_map(static function (AddressList $list) use ($address): array {
                $time = $list->time();
                return [
                    'detected' => $address === null ? null : $list->contains($address),
                    'list_time' => $time === null ? null : gmdate('c', $time),
                ];
            }, $this->lists),
        ];
    }
}
