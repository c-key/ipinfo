<?php

declare(strict_types=1);

namespace IpInfo\Application;

use DateTimeImmutable;
use DateTimeZone;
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
     *     location: array{
     *         country: string|null,
     *         region: string|null,
     *         city: string|null,
     *         latitude: float|null,
     *         longitude: float|null,
     *         utc_offsets: list<string>,
     *     }|null,
     *     provider: array{asn: int|null, name: string|null}|null,
     *     lists: array<string, array{detected: bool|null, list_time: string|null}>,
     * }
     */
    public function inspect(string $connection, int $now): array
    {
        $address = IpAddress::parse($connection);
        $address = $address?->isPublic() === true ? $address : null;
        $location = $address === null ? null : $this->locations->location($address);
        return [
            'location' => $location === null ? null : $location + ['utc_offsets' => self::offsets($location['country'], $now)],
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

    /**
     * The city is often wrong, the country rarely. Therefore all offsets of the country and not the one of the city.
     *
     * @return list<string> for example +01:00, from west to east
     */
    private static function offsets(?string $country, int $now): array
    {
        if ($country === null || strlen($country) !== 2) {
            return [];
        }
        $time = new DateTimeImmutable("@$now");
        $offsets = [];
        foreach (DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country) as $zone) {
            $local = $time->setTimezone(new DateTimeZone($zone));
            $offsets[$local->getOffset()] = $local->format('P');
        }
        ksort($offsets);
        return array_values($offsets);
    }
}
