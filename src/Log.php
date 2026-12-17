<?php

declare(strict_types=1);

namespace AfasTest;

final class Log
{
    /** @param array<string, scalar|null> $context */
    public static function error(string $event, array $context = []): void
    {
        $directory = dirname(__DIR__) . '/var/log';

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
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
            "{$directory}/afas-test.log",
            Secrets::redact((string) $line) . PHP_EOL,
            FILE_APPEND | LOCK_EX,
        );
    }
}
