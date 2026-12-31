<?php

declare(strict_types=1);

namespace IpInfo\Presentation;

use IpInfo\Domain\UserAgent;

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

    /** Headers that proxies add. */
    private const array PROXY_HEADERS = ['HTTP_VIA', 'HTTP_PROXY_CONNECTION', ...self::ADDRESS_HEADERS];

    /** @param array<array-key, mixed> $server */
    public function __construct(private array $server)
    {
    }

    public function method(): string
    {
        return $this->text('REQUEST_METHOD');
    }

    /** The path without the query, for example /api/ip.json. */
    public function path(): string
    {
        return explode('?', $this->text('REQUEST_URI'), 2)[0];
    }

    /** Whether the query asks for an additional check, for example ?verify=hostname. */
    public function wants(string $check): bool
    {
        $query = [];
        parse_str($this->text('QUERY_STRING'), $query);
        return ($query['verify'] ?? '') === $check;
    }

    /**
     * The page at ip.example.org also asks v4.ip.example.org and v6.ip.example.org. Only that page may read their answers.
     *
     * @return string|null the origin to allow
     */
    public function pageOrigin(): ?string
    {
        $match = [];
        if (preg_match('/^v[46]\.(.+)$/D', $this->text('HTTP_HOST'), $match) !== 1) {
            return null;
        }
        return (preg_match('/^localhost(:\d+)?$/D', $match[1]) === 1 ? 'http://' : 'https://') . $match[1];
    }

    public function userAgent(): UserAgent
    {
        return new UserAgent(
            $this->text('HTTP_USER_AGENT'),
            $this->text('HTTP_SEC_CH_UA'),
            $this->text('HTTP_SEC_CH_UA_PLATFORM'),
        );
    }

    /**
     * Behind a proxy this describes the connection between the proxy and Apache.
     *
     * @return array{http: string, tls: string|null, cipher: string|null} public/.htaccess passes on the TLS values
     */
    public function connection(): array
    {
        return [
            'http' => $this->text('SERVER_PROTOCOL'),
            'tls' => $this->text('TLS_PROTOCOL') ?: null,
            'cipher' => $this->text('TLS_CIPHER') ?: null,
        ];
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

    /** @return list<string> for example Via and X-Forwarded-For */
    public function proxyHeaders(): array
    {
        $found = array_filter(self::PROXY_HEADERS, fn (string $name): bool => $this->text($name) !== '');
        return array_values(array_map(
            static fn (string $name): string => ucwords(strtolower(strtr(substr($name, 5), '_', '-')), '-'),
            $found,
        ));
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
