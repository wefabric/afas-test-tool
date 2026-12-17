<?php

declare(strict_types=1);

use AfasTest\LocalAccess;

it('allows requests from this computer', function (string $remoteAddress, string $host): void {
    expect(LocalAccess::allows(['REMOTE_ADDR' => $remoteAddress, 'HTTP_HOST' => $host]))->toBeTrue();
})->with([
    'localhost' => ['127.0.0.1', 'localhost:8000'],
    'loopback address' => ['127.0.0.1', '127.0.0.1:8000'],
    'IPv6 loopback' => ['::1', '[::1]:8000'],
    'Herd site' => ['127.0.0.1', 'afas-test-tool.test'],
    'localhost subdomain' => ['127.0.0.1', 'afas.localhost:8000'],
]);

it('refuses requests from other computers', function (): void {
    expect(LocalAccess::allows(['REMOTE_ADDR' => '192.168.1.20', 'HTTP_HOST' => 'localhost:8000']))->toBeFalse();
});

it('refuses unknown host names to block DNS rebinding', function (string $host): void {
    expect(LocalAccess::allows(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => $host]))->toBeFalse();
})->with(['attacker.example', 'localhost.attacker.example', '']);
