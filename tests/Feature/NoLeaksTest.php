<?php

declare(strict_types=1);

use AfasTest\Log;
use AfasTest\TestRunner;
use Tests\MockServer;

it('never shows credentials, tokens or DPoP proofs in the page or the log', function (array $overrides, string $action): void {
    $config = mockConfig($overrides);
    $runner = new TestRunner($config);

    $result = match ($action) {
        'oauth' => $runner->testOAuth(),
        'connector' => $runner->testConnector(skip: 0, take: 5, orderBy: 'VacatureId'),
        'metadata' => $runner->viewMetadata(),
    };

    $output = renderPage($config, $result);

    if (is_file(Log::path())) {
        $output .= file_get_contents(Log::path());
    }

    $secrets = [
        MockServer::CLIENT_ID,
        MockServer::CLIENT_SECRET,
        ...mockServer()->issuedTokens(),
        ...mockServer()->dpopProofs(),
    ];

    expect($output)->toContain('Resultaat');

    foreach ($secrets as $secret) {
        expect($output)->not->toContain($secret);
    }
})->with([
    'OAuth with bearer token' => [[], 'oauth'],
    'OAuth with DPoP' => [['useDpop' => true], 'oauth'],
    'rejected client secret' => [['clientSecret' => 'wrong-secret-value'], 'oauth'],
    'GetConnector with DPoP' => [['useDpop' => true], 'connector'],
    'GetConnector not linked' => [['getConnector' => 'NotLinked'], 'connector'],
    'metadata' => [[], 'metadata'],
]);
