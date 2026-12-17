<?php

declare(strict_types=1);

namespace AfasTest;

final class Log
{
    private static ?string $directory = null;

    public static function writeTo(string $directory): void
    {
        self::$directory = $directory;
    }

    public static function path(): string
    {
        $directory = self::$directory ?? dirname(__DIR__) . '/var/log';

        return "{$directory}/afas-test.log";
    }

    /** @param array<string, scalar|null> $context */
    public static function error(string $event, array $context = []): void
    {
        $path = self::path();

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }

        $line = json_encode(
            [
                'time' => date(DATE_ATOM),
                'event' => $event,
                'context' => $context,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        file_put_contents(
            $path,
            Secrets::redact((string) $line) . PHP_EOL,
            FILE_APPEND | LOCK_EX,
        );
    }
}
