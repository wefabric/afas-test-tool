<?php

declare(strict_types=1);

use AfasTest\TestRunner;
use Tests\MockServer;

beforeEach(fn () => mockServer()->forgetRequests());

it('requests a bearer token with the client credentials in the body', function (): void {
    $result = (new TestRunner(mockConfig()))->testOAuth();

    expect($result->succeeded())->toBeTrue()
        ->and($result->data['token']['type'])->toBe('Bearer')
        ->and($result->data['token']['expiresIn'])->toBe(3600);

    [$tokenRequest] = mockServer()->requests();
    parse_str($tokenRequest['body'], $form);

    expect($tokenRequest['method'])->toBe('POST')
        ->and($tokenRequest['headers']['content-type'])->toStartWith('application/x-www-form-urlencoded')
        ->and($tokenRequest['headers'])->not->toHaveKey('authorization')
        ->and($form)->toBe([
            'grant_type' => 'client_credentials',
            'client_id' => MockServer::CLIENT_ID,
            'client_secret' => MockServer::CLIENT_SECRET,
        ]);
});

it('checks the token against the metainfo endpoint', function (): void {
    $result = (new TestRunner(mockConfig()))->testOAuth();
    $apiRequest = mockServer()->requests()[1];

    expect($result->data['apiCheck']['succeeded'])->toBeTrue()
        ->and($result->data['apiCheck']['match']['id'])->toBe(MockServer::CONNECTOR)
        ->and($result->data['apiCheck']['info']['envid'])->toBe('O12345AA')
        ->and($apiRequest['uri'])->toBe('/ProfitRestServices/metainfo')
        ->and($apiRequest['headers']['authorization'])->toStartWith('Bearer ')
        ->and($apiRequest['headers']['accept'])->toBe('application/json')
        ->and($apiRequest['headers']['accept-language'])->toBe('nl-nl');
});

it('binds the token to a DPoP key after the nonce challenges', function (): void {
    $result = (new TestRunner(mockConfig(['useDpop' => true])))->testOAuth();

    expect($result->succeeded())->toBeTrue()
        ->and($result->data['token']['type'])->toBe('DPoP')
        ->and($result->data['token']['expiresIn'])->toBe(3600)
        ->and($result->data['token']['dpopBound'])->toBeTrue()
        ->and($result->data['token']['thumbprintMatches'])->toBeTrue()
        ->and($result->data['apiCheck']['succeeded'])->toBeTrue()
        ->and(array_column($result->trace, 'status'))->toBe([400, 200, 401, 200])
        ->and(mockServer()->requests()[3]['headers']['authorization'])->toStartWith('DPoP ');
});

it('explains rejected client credentials', function (): void {
    $result = (new TestRunner(mockConfig(['clientSecret' => 'wrong-secret-value'])))->testOAuth();

    expect($result->succeeded())->toBeFalse()
        ->and($result->error->title)->toBe('Client ID of client secret ongeldig')
        ->and($result->error->details['error'])->toBe('invalid_client')
        ->and($result->trace)->toHaveCount(1);
});
