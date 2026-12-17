<?php

declare(strict_types=1);

use AfasTest\ActionResult;
use AfasTest\AfasClient;
use AfasTest\Config;
use AfasTest\EnvironmentType;
use AfasTest\Log;
use Tests\MockServer;

$logDirectory = sys_get_temp_dir() . '/afas-test-log-' . bin2hex(random_bytes(6));
Log::writeTo($logDirectory);

register_shutdown_function(function () use ($logDirectory): void {
    if (is_file(Log::path())) {
        unlink(Log::path());
    }

    if (is_dir($logDirectory)) {
        rmdir($logDirectory);
    }
});

pest()->beforeEach(function (): void {
    if (is_file(Log::path())) {
        unlink(Log::path());
    }
})->in('Feature');

function mockServer(): MockServer
{
    return MockServer::shared();
}

/** @param array{clientSecret?: string, getConnector?: string, useDpop?: bool} $overrides */
function mockConfig(array $overrides = []): Config
{
    return new Config(
        environment: '12345',
        environmentType: EnvironmentType::Production,
        clientId: MockServer::CLIENT_ID,
        clientSecret: $overrides['clientSecret'] ?? MockServer::CLIENT_SECRET,
        getConnector: $overrides['getConnector'] ?? MockServer::CONNECTOR,
        useDpop: $overrides['useDpop'] ?? false,
        localBaseUrl: mockServer()->baseUrl(),
    );
}

/** @param array<string, ?string> $overrides */
function validEnvironmentValues(array $overrides = []): array
{
    return [
        'AFAS_ENVIRONMENT' => '12345',
        'AFAS_CLIENT_ID' => 'client-id-abcdef',
        'AFAS_CLIENT_SECRET' => 'client-secret-value-123',
        'AFAS_GETCONNECTOR' => 'Profit_Test',
        'AFAS_USE_DPOP' => 'false',
        ...$overrides,
    ];
}

function renderPage(Config $config, ?ActionResult $result): string
{
    $configProblems = [];
    $notice = null;
    $form = ['take' => AfasClient::DEFAULT_TAKE, 'skip' => 0, 'orderBy' => ''];
    $csrfToken = str_repeat('a', 64);

    ob_start();
    require dirname(__DIR__) . '/templates/page.php';

    return (string) ob_get_clean();
}
