<?php

declare(strict_types=1);

namespace AfasTest;

use SensitiveParameter;

final class Secrets
{
    private const string REPLACEMENT = '[verborgen]';

    private const int MINIMUM_REGISTERED_LENGTH = 6;

    /** @var list<string> */
    private static array $registered = [];

    public static function register(#[SensitiveParameter] string $value): void
    {
        if (mb_strlen($value) < self::MINIMUM_REGISTERED_LENGTH) {
            return;
        }

        if (in_array($value, self::$registered, true)) {
            return;
        }

        self::$registered[] = $value;
    }

    public static function redact(string $text): string
    {
        $text = str_replace(self::$registered, self::REPLACEMENT, $text);

        return preg_replace(
            [
                '/\b(Bearer|DPoP)\s+[A-Za-z0-9._~+\/=-]{16,}/',
                '/eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]*/',
            ],
            [
                '$1 ' . self::REPLACEMENT,
                self::REPLACEMENT,
            ],
            $text,
        ) ?? self::REPLACEMENT;
    }

    public static function mask(#[SensitiveParameter] string $value, int $visibleCharacters = 4): string
    {
        $length = mb_strlen($value);

        if ($length <= $visibleCharacters * 3) {
            return self::REPLACEMENT . " ({$length} tekens)";
        }

        $prefix = mb_substr($value, 0, $visibleCharacters);

        return "{$prefix}… ({$length} tekens)";
    }
}
