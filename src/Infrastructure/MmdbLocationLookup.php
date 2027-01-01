<?php

declare(strict_types=1);

namespace IpInfo\Infrastructure;

use IpInfo\Application\LocationLookup;
use IpInfo\Domain\IpAddress;
use MaxMind\Db\Reader;

/** Reads the free databases of DB-IP. Without them the answers are null. */
final readonly class MmdbLocationLookup implements LocationLookup
{
    public function __construct(private string $cityFile, private string $providerFile)
    {
    }

    public function location(IpAddress $address): ?array
    {
        $record = self::record($this->cityFile, $address);
        return $record === null ? null : [
            'country' => self::text($record, 'country', 'iso_code'),
            'region' => self::text($record, 'subdivisions', 0, 'names', 'en'),
            'city' => self::text($record, 'city', 'names', 'en'),
            'latitude' => self::number($record, 'location', 'latitude'),
            'longitude' => self::number($record, 'location', 'longitude'),
        ];
    }

    public function provider(IpAddress $address): ?array
    {
        $record = self::record($this->providerFile, $address);
        $number = $record['autonomous_system_number'] ?? null;
        return $record === null ? null : [
            'asn' => is_int($number) ? $number : null,
            'name' => self::text($record, 'autonomous_system_organization'),
        ];
    }

    /** @return array<array-key, mixed>|null */
    private static function record(string $file, IpAddress $address): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $record = new Reader($file)->get($address->text);
        return is_array($record) ? $record : null;
    }

    /** @param array<array-key, mixed> $record */
    private static function text(array $record, string|int ...$path): ?string
    {
        $value = self::value($record, $path);
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @param array<array-key, mixed> $record */
    private static function number(array $record, string ...$path): ?float
    {
        $value = self::value($record, $path);
        return is_float($value) ? $value : null;
    }

    /**
     * @param array<array-key, mixed> $record
     * @param array<string|int> $path
     */
    private static function value(array $record, array $path): mixed
    {
        $value = $record;
        foreach ($path as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }
        return $value;
    }
}
