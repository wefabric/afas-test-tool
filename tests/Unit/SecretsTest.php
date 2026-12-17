<?php

declare(strict_types=1);

use AfasTest\Secrets;

it('replaces registered values', function (): void {
    Secrets::register('registered-secret-value');

    expect(Secrets::redact('secret=registered-secret-value&x=1'))->toBe('secret=[verborgen]&x=1');
});

it('replaces tokens in authorization headers', function (string $header): void {
    expect(Secrets::redact("Authorization: {$header}"))->not->toContain('abcdefghijklmnopqrstuvwxyz0123');
})->with([
    'bearer' => 'Bearer abcdefghijklmnopqrstuvwxyz0123',
    'dpop' => 'DPoP abcdefghijklmnopqrstuvwxyz0123',
]);

it('replaces anything shaped like a JWT', function (): void {
    expect(Secrets::redact('token eyJhbGciOiJSUzI1NiJ9.eyJzdWIiOiIxMjM0NSJ9.c2lnbmF0dXJl'))
        ->not->toContain('eyJzdWIiOiIxMjM0NSJ9');
});

it('masks long values and hides short ones completely', function (): void {
    expect(Secrets::mask('client-id-abcdef'))->toBe('clie… (16 tekens)')
        ->and(Secrets::mask('abc123'))->toBe('[verborgen] (6 tekens)');
});
