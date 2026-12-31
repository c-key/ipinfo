<?php

declare(strict_types=1);

namespace IpInfo\Presentation;

/** Groups headers by their first word: ACCEPT_LANGUAGE becomes {"ACCEPT": {"LANGUAGE": […]}}. */
final readonly class HeaderTree
{
    /** A script must not be able to read these through the answer, for example cookies marked HttpOnly. */
    private const array SECRET = ['AUTHORIZATION', 'COOKIE', 'PROXY_AUTHORIZATION'];

    /**
     * @param array<array-key, string> $headers value by name, for example USER_AGENT
     * @return array<array-key, string|object>
     */
    public static function build(array $headers): array
    {
        $single = [];
        $groups = [];
        foreach ($headers as $name => $value) {
            $name = (string) $name;
            $value = in_array($name, self::SECRET, true) ? '[hidden]' : $value;
            $words = explode('_', $name === 'ACCEPT' ? 'ACCEPT_TYPE' : $name, 2);
            $first = $words[0];
            if (!isset($words[1])) {
                $single[$first] = $value;
            } else {
                $groups[$first][$words[1]] = $first === 'ACCEPT' ? self::byWeight($value) : $value;
            }
        }
        // "Upgrade" and "Upgrade-Insecure-Requests" share a group. The one without a second word gets the key 0.
        foreach (array_intersect_key($single, $groups) as $name => $value) {
            $groups[$name] = [$value] + $groups[$name];
        }
        return array_map(static fn (array $group): object => (object) $group, $groups) + $single;
    }

    /** @return list<string> the most wanted entry first, entries of equal weight keep their order */
    private static function byWeight(string $value): array
    {
        $entries = array_map(trim(...), explode(',', $value));
        $weight = static function (string $entry): float {
            $match = [];
            return preg_match('/;\s*q=([\d.]+)/i', $entry, $match) === 1 ? (float) $match[1] : 1.0;
        };
        usort($entries, static fn (string $a, string $b): int => $weight($b) <=> $weight($a));
        return $entries;
    }
}
