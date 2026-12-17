<?php

declare(strict_types=1);

use AfasTest\Config;
use AfasTest\ConfigException;
use AfasTest\EnvironmentType;

/** @param array<string, ?string> $values */
function configProblems(array $values): array
{
    try {
        Config::fromArray($values);
    } catch (ConfigException $exception) {
        return $exception->problems;
    }

    return [];
}

it('accepts a complete configuration', function (): void {
    $config = Config::fromArray(validEnvironmentValues());

    expect($config->environment)->toBe('12345')
        ->and($config->environmentType)->toBe(EnvironmentType::Production)
        ->and($config->getConnector)->toBe('Profit_Test')
        ->and($config->useDpop)->toBeFalse();
});

it('builds the API host from the environment type', function (?string $type, string $baseUrl): void {
    $config = Config::fromArray(validEnvironmentValues(['AFAS_ENVIRONMENT_TYPE' => $type]));

    expect($config->baseUrl())->toBe($baseUrl)
        ->and($config->tokenUrl())->toBe("{$baseUrl}/oauth/token");
})->with([
    'not set' => [null, 'https://12345.rest.afas.online/ProfitRestServices'],
    'productie' => ['productie', 'https://12345.rest.afas.online/ProfitRestServices'],
    'test' => ['test', 'https://12345.resttest.afas.online/ProfitRestServices'],
    'accept in capitals' => ['ACCEPT', 'https://12345.restaccept.afas.online/ProfitRestServices'],
]);

it('rejects an unknown environment type', function (): void {
    expect(configProblems(validEnvironmentValues(['AFAS_ENVIRONMENT_TYPE' => 'production'])))
        ->toBe(['AFAS_ENVIRONMENT_TYPE moet een van deze waarden zijn: productie, test, accept. Laat de regel leeg of weg voor productie.']);
});

it('explains how to use an environment code', function (string $code, array $expectedFragments): void {
    $problems = configProblems(validEnvironmentValues(['AFAS_ENVIRONMENT' => $code]));

    expect($problems)->toHaveCount(1);

    foreach ($expectedFragments as $fragment) {
        expect($problems[0])->toContain($fragment);
    }
})->with([
    'production code' => ['O54321AA', ['AFAS_ENVIRONMENT=54321', 'AFAS_ENVIRONMENT_TYPE=productie']],
    'zero instead of O' => ['054321AA', ['AFAS_ENVIRONMENT=54321', 'AFAS_ENVIRONMENT_TYPE=productie', 'de letter O']],
    'test code' => ['T12345AA', ['AFAS_ENVIRONMENT=12345', 'AFAS_ENVIRONMENT_TYPE=test']],
    'accept code' => ['a12345aa', ['AFAS_ENVIRONMENT=12345', 'AFAS_ENVIRONMENT_TYPE=accept']],
    'code without type letter' => ['12345AA', ['AFAS_ENVIRONMENT=12345', 'productie, test of accept']],
]);

it('rejects values that are not an environment number', function (string $value): void {
    expect(configProblems(validEnvironmentValues(['AFAS_ENVIRONMENT' => $value])))
        ->toBe(['AFAS_ENVIRONMENT moet het omgevingsnummer zijn: 5 cijfers (10000 tot en met 99999), bijvoorbeeld 12345. Geen URL of omgevingscode.']);
})->with(['054321', '1234', '123456', 'https://12345.rest.afas.online']);

it('reports every missing value at once', function (): void {
    expect(configProblems([]))->toBe([
        'AFAS_ENVIRONMENT is leeg. Vul het omgevingsnummer in: 5 cijfers, bijvoorbeeld 12345.',
        'AFAS_CLIENT_ID is leeg.',
        'AFAS_CLIENT_SECRET is leeg.',
        'AFAS_GETCONNECTOR is leeg. Vul de exacte naam van de GetConnector in.',
    ]);
});

it('rejects invalid values', function (string $key, string $value, string $problem): void {
    expect(configProblems(validEnvironmentValues([$key => $value])))->toBe([$problem]);
})->with([
    'client id with a space' => ['AFAS_CLIENT_ID', 'client id', 'AFAS_CLIENT_ID bevat spaties of regeleinden.'],
    'connector with a slash' => ['AFAS_GETCONNECTOR', '../metainfo', 'AFAS_GETCONNECTOR bevat tekens die niet in een GetConnector-naam horen. Toegestaan zijn letters, cijfers, _ . en -.'],
    'dpop flag' => ['AFAS_USE_DPOP', 'misschien', 'AFAS_USE_DPOP moet true of false zijn.'],
]);

it('reports a missing .env file', function (): void {
    $directory = sys_get_temp_dir() . '/afas-config-' . bin2hex(random_bytes(4));
    mkdir($directory);

    try {
        Config::load($directory);
        $this->fail('Config::load had moeten falen.');
    } catch (ConfigException $exception) {
        expect($exception->problems[0])->toContain('.env ontbreekt');
    } finally {
        rmdir($directory);
    }
});

it('only accepts a local base URL for tests', function (string $url): void {
    new Config('12345', EnvironmentType::Production, 'client-id-abcdef', 'client-secret-value-123', 'Profit_Test', false, $url);
})->with([
    'https AFAS host' => 'https://12345.rest.afas.online/ProfitRestServices',
    'remote http host' => 'http://example.com/ProfitRestServices',
    'not a URL' => 'localhost',
])->throws(InvalidArgumentException::class);

it('accepts a base URL on this computer', function (): void {
    $config = new Config('12345', EnvironmentType::Production, 'client-id-abcdef', 'client-secret-value-123', 'Profit_Test', false, 'http://127.0.0.1:8099/ProfitRestServices');

    expect($config->baseUrl())->toBe('http://127.0.0.1:8099/ProfitRestServices');
});

it('hides the credentials when the configuration is dumped', function (): void {
    $config = Config::fromArray(validEnvironmentValues());

    ob_start();
    var_dump($config);
    $dump = ob_get_clean() . print_r($config, true);

    expect($dump)->not->toContain('client-secret-value-123')
        ->and($dump)->not->toContain('client-id-abcdef');
});

it('keeps the client secret out of stack traces', function (): void {
    try {
        new Config('12345', EnvironmentType::Production, 'client-id-abcdef', 'client-secret-value-123', 'Profit_Test', false, 'http://example.com');
    } catch (InvalidArgumentException $exception) {
        expect($exception->getTraceAsString())->not->toContain('client-secret-value-123');

        return;
    }

    $this->fail('De Config had een exception moeten geven.');
});
