<?php

declare(strict_types=1);

use AfasTest\AfasException;
use AfasTest\HttpClient;

it('refuses requests outside the AFAS environment', function (Closure $request): void {
    $client = new HttpClient('https://12345.rest.afas.online/ProfitRestServices');

    expect(fn () => $request($client))->toThrow(LogicException::class)
        ->and($client->trace)->toBe([]);
})->with([
    'other host' => fn (HttpClient $client) => $client->get('https://attacker.example/ProfitRestServices/metainfo', []),
    'http instead of https' => fn (HttpClient $client) => $client->get('http://12345.rest.afas.online/ProfitRestServices/metainfo', []),
    'outside the base path' => fn (HttpClient $client) => $client->get('https://12345.rest.afas.online/Other/metainfo', []),
    'look-alike host' => fn (HttpClient $client) => $client->get('https://12345.rest.afas.online.attacker.example/ProfitRestServices/metainfo', []),
    'POST to a connector' => fn (HttpClient $client) => $client->postForm('https://12345.rest.afas.online/ProfitRestServices/connectors/Profit_Test', [], []),
]);

it('explains network failures', function (string $baseUrl, string $title): void {
    $client = new HttpClient($baseUrl);

    try {
        $client->get("{$baseUrl}/metainfo", []);
    } catch (AfasException $exception) {
        expect($exception->title)->toBe($title)
            ->and($exception->response)->toBeNull();

        return;
    }

    $this->fail('Het verzoek had moeten mislukken.');
})->with([
    'unknown host' => ['http://afas-test-tool.invalid/ProfitRestServices', 'Host niet gevonden'],
    'nothing listening' => ['http://127.0.0.1:1/ProfitRestServices', 'Geen verbinding'],
]);
