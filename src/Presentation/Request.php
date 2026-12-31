<?php

declare(strict_types=1);

namespace IpInfo\Presentation;

/** Typed access to $_SERVER. */
final readonly class Request
{
    private const array ADDRESS_HEADERS = [
        'HTTP_CLIENT_IP',
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_FORWARDED',
        'HTTP_X_CLUSTER_CLIENT_IP',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
    ];

    /** @param array<array-key, mixed> $server */
    public function __construct(private array $server)
    {
    }

    public function method(): string
    {
        return $this->text('REQUEST_METHOD');
    }

    public function address(): string
    {
        return $this->text('REMOTE_ADDR');
    }

    public function port(): string
    {
        return $this->text('REMOTE_PORT');
    }

    /** The ID also appears in the Apache log. Without mod_unique_id there is none, then a random one takes its place. */
    public function id(): string
    {
        $id = $this->text('UNIQUE_ID');
        return $id === '' ? bin2hex(random_bytes(12)) : $id;
    }

    /** @return list<string> */
    public function claimedAddresses(): array
    {
        $found = [];
        foreach (self::ADDRESS_HEADERS as $name) {
            foreach (explode(',', $this->text($name)) as $entry) {
                // "Forwarded" uses pairs: for="[2001:db8::1]:8080";proto=https
                $parts = [];
                $found[] = preg_match('/(?:^|;)\s*for="?([^";]+)/i', $entry, $parts) === 1 ? $parts[1] : $entry;
            }
        }
        return $found;
    }

    /** @return array<string, string> value by name as in $_SERVER but without the prefix HTTP_ */
    public function headers(): array
    {
        $headers = [];
        foreach (array_keys($this->server) as $key) {
            if (is_string($key) && str_starts_with($key, 'HTTP_') && $key !== 'HTTP_HOST') {
                $headers[substr($key, 5)] = $this->text($key);
            }
        }
        return $headers;
    }

    private function text(string $name): string
    {
        $value = $this->server[$name] ?? '';
        return is_scalar($value) ? (string) $value : '';
    }
}
