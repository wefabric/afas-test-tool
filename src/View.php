<?php

declare(strict_types=1);

namespace AfasTest;

use DateTimeInterface;

final class View
{
    private const int MAX_BODY_CHARACTERS = 200_000;

    public static function e(mixed $value): string
    {
        return htmlspecialchars(self::stringify($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Escaped and shortened for a table cell; the full value is available as tooltip. */
    public static function cell(mixed $value, int $maxCharacters = 120): string
    {
        if ($value === null) {
            return '<span class="muted">null</span>';
        }

        $text = self::stringify($value);

        if (mb_strlen($text) <= $maxCharacters) {
            return self::e($text);
        }

        $shortened = mb_substr($text, 0, $maxCharacters) . '…';
        $title = mb_substr($text, 0, 2000);

        return '<span title="' . self::e($title) . '">' . self::e($shortened) . '</span>';
    }

    /** Pretty printed when the body is JSON, always redacted and capped in size. */
    public static function body(string $body): string
    {
        $decoded = json_decode($body, true);

        $text = is_array($decoded)
            ? (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : $body;

        if (mb_strlen($text) > self::MAX_BODY_CHARACTERS) {
            $text = mb_substr($text, 0, self::MAX_BODY_CHARACTERS) . "\n… (ingekort)";
        }

        return Secrets::redact($text);
    }

    /** @return array<string, string> */
    public static function headers(HttpResponse $response): array
    {
        $headers = [];

        foreach ($response->headers as $name => $values) {
            if ($name === 'set-cookie') {
                continue;
            }

            $headers[$name] = Secrets::redact(implode(', ', $values));
        }

        return $headers;
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s T'),
            default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }
}
