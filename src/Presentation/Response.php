<?php

declare(strict_types=1);

namespace IpInfo\Presentation;

final readonly class Response
{
    /** @param array<string, string> $headers */
    private function __construct(public int $status, public array $headers, public string $body)
    {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public static function json(int $status, array $data, array $headers = []): self
    {
        $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        return self::of($status, 'application/json; charset=utf-8', $body, $headers);
    }

    public function allowOrigin(?string $origin): self
    {
        $headers = $origin === null ? [] : ['Access-Control-Allow-Origin' => $origin];
        return new self($this->status, $this->headers + $headers, $this->body);
    }

    /** @param array<string, string> $headers */
    public static function of(int $status, string $type, string $body, array $headers = []): self
    {
        // Every answer is personal, therefore no cache may keep it and no other site may embed it.
        return new self($status, $headers + [
            'Content-Type' => $type,
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ], $body);
    }
}
