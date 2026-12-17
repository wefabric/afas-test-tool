<?php

declare(strict_types=1);

namespace AfasTest;

enum EnvironmentType: string
{
    case Production = 'productie';
    case Test = 'test';
    case Accept = 'accept';

    /** The first letter of an AFAS environment code (O12345AA, T12345AA, A12345AA) names its type. */
    public static function fromCodeLetter(string $letter): ?self
    {
        return match (strtoupper($letter)) {
            'O' => self::Production,
            'T' => self::Test,
            'A' => self::Accept,
            default => null,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function hostLabel(): string
    {
        return match ($this) {
            self::Production => 'rest',
            self::Test => 'resttest',
            self::Accept => 'restaccept',
        };
    }

    public function isProduction(): bool
    {
        return $this === self::Production;
    }
}
