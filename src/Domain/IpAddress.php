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

    /**
     * Without privacy extensions, a device builds its IPv6 address from the MAC address of its network card (EUI-64).
     * Only addresses assigned by a manufacturer count, because many devices change the others at random.
     */
    public function macAddress(): ?string
    {
        $bytes = (string) inet_pton($this->text);
        // Bit 2 marks an address of a manufacturer, bit 1 one for groups, which no card has.
        if (strlen($bytes) !== 16 || substr($bytes, 11, 2) !== "\xff\xfe" || (ord($bytes[8]) & 3) !== 2) {
            return null;
        }
        $mac = chr(ord($bytes[8]) ^ 2) . substr($bytes, 9, 2) . substr($bytes, 13);
        return implode(':', str_split(bin2hex($mac), 2));
    }
}
