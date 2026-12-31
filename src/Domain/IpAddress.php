<?php

declare(strict_types=1);

namespace IpInfo\Domain;

final readonly class IpAddress
{
    private function __construct(public string $text)
    {
    }

    /** Accepts the notations of proxy headers: 192.0.2.1, 192.0.2.1:8080, 2001:db8::1 and [2001:db8::1]:8080. */
    public static function parse(string $text): ?self
    {
        $text = trim($text);
        $parts = [];
        if (preg_match('/^(?:\[([^\]]+)\]|(\d+\.\d+\.\d+\.\d+))(?::\d+)?$/D', $text, $parts) === 1) {
            $text = $parts[2] ?? $parts[1];
        }
        if (filter_var($text, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        // One IPv6 address has many notations, inet_ntop() always returns the short one.
        return new self((string) inet_ntop((string) inet_pton($text)));
    }

    /** Whether the address belongs to the internet and not to a private, shared or reserved network. */
    public function isPublic(): bool
    {
        return filter_var($this->text, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
