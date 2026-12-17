<?php

declare(strict_types=1);

use AfasTest\TestRunner;
use Tests\MockServer;

beforeEach(fn () => mockServer()->forgetRequests());

it('reads one page of sorted records', function (): void {
    $result = (new TestRunner(mockConfig()))->testConnector(skip: 5, take: 5, orderBy: '-VacatureId');

    expect($result->succeeded())->toBeTrue()
        ->and(array_column($result->data['rows'], 'VacatureId'))->toBe([7, 6, 5, 4, 3])
        ->and($result->data['hasPreviousPage'])->toBeTrue()
        ->and($result->data['hasNextPage'])->toBeTrue()
        ->and($result->warnings)->toBe([])
        ->and(mockServer()->requests()[1]['uri'])
        ->toBe('/ProfitRestServices/connectors/Test_Vacatures?skip=5&take=5&orderbyfieldids=-VacatureId');
});

it('describes the fields in the response', function (): void {
    $result = (new TestRunner(mockConfig()))->testConnector(skip: 0, take: 5, orderBy: 'VacatureId');
    $fields = array_column($result->data['fields'], null, 'name');

    expect(array_keys($fields))->toContain('VacatureId', 'Titel', 'Contactpersoon')
        ->and($fields['Contactpersoon']['filled'])->toBe(4)
        ->and($fields['Actief']['types'])->toContain('boolean');
});

it('warns when no sort order is given', function (): void {
    $result = (new TestRunner(mockConfig()))->testConnector(skip: 0, take: 5, orderBy: null);

    expect($result->succeeded())->toBeTrue()
        ->and($result->warnings[0])->toContain('geen sortering');
});

it('reads records with a DPoP-bound token', function (): void {
    $result = (new TestRunner(mockConfig(['useDpop' => true])))->testConnector(skip: 0, take: 3, orderBy: 'VacatureId');

    expect($result->succeeded())->toBeTrue()
        ->and($result->data['rows'])->toHaveCount(3)
        ->and(array_column($result->trace, 'status'))->toBe([400, 200, 401, 200]);
});

it('refuses an invalid sort order before contacting AFAS', function (): void {
    expect(fn () => (new TestRunner(mockConfig()))->testConnector(skip: 0, take: 5, orderBy: 'VacatureId;DROP'))
        ->toThrow(InvalidArgumentException::class)
        ->and(mockServer()->requests())->toBe([]);
});

it('explains why a GetConnector cannot be read', function (string $connector, string $title, ?string $linkCheck): void {
    $result = (new TestRunner(mockConfig(['getConnector' => $connector])))->testConnector(skip: 0, take: 5, orderBy: 'VacatureId');

    expect($result->succeeded())->toBeFalse()
        ->and($result->error->title)->toBe($title);

    if ($linkCheck === null) {
        expect($result->data['linkCheck'])->toBeNull();

        return;
    }

    expect($result->data['linkCheck'])->toContain($linkCheck);
})->with([
    'unknown name' => ['Missing', 'Niet gevonden (404)', 'staat niet in de lijst'],
    'different capitals' => ['test_vacatures', 'Niet gevonden (404)', "staat in de lijst als 'Test_Vacatures'"],
    'not linked to the app connector' => ['NotLinked', 'Geen toegang tot deze GetConnector', 'staat niet in de lijst'],
    'blocked' => ['Blocked', 'GetConnector geblokkeerd', 'is wel gekoppeld'],
    'too many requests' => ['RateLimited', 'Te veel verzoeken (429)', null],
    'maintenance' => ['Maintenance', 'AFAS tijdelijk niet beschikbaar (503)', null],
]);

it('shows the log reference and retry hints from AFAS', function (string $connector, string $detail, string $value): void {
    $result = (new TestRunner(mockConfig(['getConnector' => $connector])))->testConnector(skip: 0, take: 5, orderBy: 'VacatureId');

    expect($result->error->details[$detail])->toBe($value);
})->with([
    'log reference' => ['NotLinked', 'profitLogReference', 'ABCDEF0123456789'],
    'Retry-After header' => ['RateLimited', 'Retry-After', '30'],
    'retry_after in the body' => ['Maintenance', 'retry_after', '7200'],
]);

it('explains an unknown sort field', function (): void {
    $result = (new TestRunner(mockConfig()))->testConnector(skip: 0, take: 5, orderBy: 'Onbekend');

    expect($result->error->title)->toBe('Onbekend veld in de sortering')
        ->and($result->error->details['externalMessage'])->toBe("Connector-veld 'Onbekend' niet gevonden.");
});

it('never sends anything but GET requests to the API', function (): void {
    (new TestRunner(mockConfig()))->testConnector(skip: 0, take: 5, orderBy: 'VacatureId');
    (new TestRunner(mockConfig(['getConnector' => 'Missing'])))->testConnector(skip: 0, take: 5, orderBy: 'VacatureId');

    $apiRequests = array_filter(mockServer()->requests(), fn (array $request): bool => ! str_ends_with($request['uri'], '/oauth/token'));

    expect(array_unique(array_column($apiRequests, 'method')))->toBe(['GET']);
});
