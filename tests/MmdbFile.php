<?php

declare(strict_types=1);

namespace IpInfo\Tests;

/** Builds a database in the MaxMind format that gives the same record for every address. */
final readonly class MmdbFile
{
    /** @param array<string, mixed> $record */
    public static function build(array $record): string
    {
        // One node, whose two branches point to the start of the data: number of nodes + 16 separator bytes.
        $tree = str_repeat("\0\0\x11", 2) . str_repeat("\0", 16);
        return $tree . self::encode($record) . "\xab\xcd\xefMaxMind.com" . self::encode([
            'binary_format_major_version' => 2,
            'binary_format_minor_version' => 0,
            'build_epoch' => 1_800_000_000,
            'database_type' => 'Test',
            'description' => ['en' => 'Test'],
            'ip_version' => 6,
            'languages' => ['en'],
            'node_count' => 1,
            'record_size' => 24,
        ]);
    }

    private static function encode(mixed $value): string
    {
        if (is_bool($value)) {
            return pack('C2', (int) $value, 14 - 7);
        }
        if (is_float($value)) {
            return chr(3 << 5 | 8) . pack('E', $value);
        }
        if (is_int($value)) {
            return chr(6 << 5 | 4) . pack('N', $value);
        }
        if (is_string($value)) {
            $length = strlen($value);
            // From 29 on the rest of the length has its own byte.
            return pack('C*', ...($length < 29 ? [2 << 5 | $length] : [2 << 5 | 29, $length - 29])) . $value;
        }
        assert(is_array($value));
        // Types above 7 store the type minus 7 in a second byte, 11 is a list.
        $text = array_is_list($value) ? pack('C2', count($value), 4) : pack('C', 7 << 5 | count($value));
        foreach ($value as $key => $item) {
            $text .= (is_string($key) ? self::encode($key) : '') . self::encode($item);
        }
        return $text;
    }
}
