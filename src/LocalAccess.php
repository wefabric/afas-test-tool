<?php

declare(strict_types=1);

namespace AfasTest;

final class LocalAccess
{
    private const array LOOPBACK_ADDRESSES = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];

    private const array LOCAL_HOSTNAMES = ['localhost', '127.0.0.1', '[::1]'];

    /** @param array<string, mixed> $server */
    public static function allows(array $server): bool
    {
        $remoteAddress = (string) ($server['REMOTE_ADDR'] ?? '');

        if (! in_array($remoteAddress, self::LOOPBACK_ADDRESSES, true)) {
            return false;
        }

        // Checking the Host header as well blocks DNS rebinding from a website in the browser.
        $host = strtolower((string) ($server['HTTP_HOST'] ?? ''));
        $hostname = (string) preg_replace('/:\d+$/', '', $host);

        if (in_array($hostname, self::LOCAL_HOSTNAMES, true)) {
            return true;
        }

        return str_ends_with($hostname, '.localhost') || str_ends_with($hostname, '.test');
    }
}
