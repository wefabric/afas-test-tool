<?php

declare(strict_types=1);

use AfasTest\TestRunner;

it('shows every field of the GetConnector', function (): void {
    $result = (new TestRunner(mockConfig()))->viewMetadata();

    expect($result->succeeded())->toBeTrue()
        ->and(array_column($result->data['fields'], 'id'))->toBe(['VacatureId', 'Titel', 'UrenPerWeek'])
        ->and($result->data['general']['name'])->toBe('Test_Vacatures')
        ->and(array_slice($result->data['columns'], 0, 4))->toBe(['id', 'fieldId', 'label', 'dataType'])
        ->and($result->data['columns'])->toContain('values');
});

it('explains a GetConnector without metadata', function (): void {
    $result = (new TestRunner(mockConfig(['getConnector' => 'Missing'])))->viewMetadata();

    expect($result->error->title)->toBe('Niet gevonden (404)')
        ->and($result->data['linkCheck'])->toContain('staat niet in de lijst');
});
