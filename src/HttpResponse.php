<?php

declare(strict_types=1);

namespace AfasTest;

use JsonException;

final readonly class HttpResponse
{
    /** @param array<string, list<string>> $headers Header names in lowercase. */
    public function __construct(
        public string $method,
        public string $url,
        public int $status,
        public array $headers,
        public string $body,
        public int $durationMs,
    ) {
    }

    public function header(string $name): ?string
    {
        return array_first($this->headers[strtolower($name)] ?? []);
    }

    /** @return array<mixed>|null */
    public function json(): ?array
    {
        if ($this->body === '') {
            return null;
        }

        try {
            $decoded = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function isRedirect(): bool
    {
        return $this->status >= 300 && $this->status < 400;
    }

    public function path(): string
    {
        return (string) parse_url($this->url, PHP_URL_PATH);
    }
}
