<?php

declare(strict_types=1);

use AfasTest\ActionResult;
use AfasTest\AfasClient;
use AfasTest\Config;
use AfasTest\ConfigException;
use AfasTest\Log;
use AfasTest\TestRunner;

const MIN_SECONDS_BETWEEN_ACTIONS = 2;

$projectRoot = dirname(__DIR__);

ini_set('display_errors', '0');
error_reporting(E_ALL);
date_default_timezone_set('Europe/Amsterdam');

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

if (! isLocalRequest($_SERVER)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Deze testomgeving is alleen lokaal bereikbaar (via localhost of 127.0.0.1).\n";
    exit;
}

if (! is_file("{$projectRoot}/vendor/autoload.php")) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Afhankelijkheden ontbreken. Voer eerst composer install uit in de projectmap.\n";
    exit;
}

require "{$projectRoot}/vendor/autoload.php";

header('Content-Type: text/html; charset=utf-8');

session_name('afas_test');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'use_strict_mode' => true,
]);

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$csrfToken = $_SESSION['csrf'];

$config = null;
$configProblems = [];

try {
    $config = Config::load($projectRoot);
} catch (ConfigException $exception) {
    $configProblems = $exception->problems;
}

$form = [
    'take' => AfasClient::DEFAULT_TAKE,
    'skip' => 0,
    'orderBy' => '',
];

$result = null;
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'take' => boundedInt($_POST['take'] ?? null, AfasClient::DEFAULT_TAKE, 1, AfasClient::MAX_TAKE),
        'skip' => boundedInt($_POST['skip'] ?? null, 0, 0, AfasClient::MAX_SKIP),
        'orderBy' => trim((string) ($_POST['orderBy'] ?? '')),
    ];

    $notice = rejectionReason($_POST, $config, $csrfToken);

    if ($notice === null) {
        $_SESSION['lastActionAt'] = microtime(true);

        try {
            $result = runAction((string) ($_POST['action'] ?? ''), $config, $form);
        } catch (InvalidArgumentException $exception) {
            $notice = $exception->getMessage();
        } catch (Throwable $exception) {
            Log::error('unexpected', [
                'class' => $exception::class,
                'message' => mb_substr($exception->getMessage(), 0, 300),
                'location' => basename($exception->getFile()) . ':' . $exception->getLine(),
            ]);

            $notice = 'Er ging iets onverwachts mis. De technische melding staat in var/log/afas-test.log.';
        }
    }
}

session_write_close();

require "{$projectRoot}/templates/page.php";

/** @param array<string, mixed> $server */
function isLocalRequest(array $server): bool
{
    $remoteAddress = (string) ($server['REMOTE_ADDR'] ?? '');

    if (! in_array($remoteAddress, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
        return false;
    }

    // Checking the Host header as well blocks DNS rebinding from a website in the browser.
    $host = strtolower((string) ($server['HTTP_HOST'] ?? ''));
    $hostname = preg_replace('/:\d+$/', '', $host);

    if (in_array($hostname, ['localhost', '127.0.0.1', '[::1]'], true)) {
        return true;
    }

    return str_ends_with($hostname, '.localhost') || str_ends_with($hostname, '.test');
}

/** @param array<string, mixed> $input */
function rejectionReason(array $input, ?Config $config, string $csrfToken): ?string
{
    if (! hash_equals($csrfToken, (string) ($input['csrf'] ?? ''))) {
        return 'De sessie is verlopen. Laad de pagina opnieuw en probeer het nog eens.';
    }

    if ($config === null) {
        return 'Los eerst de configuratieproblemen op.';
    }

    $secondsSinceLastAction = microtime(true) - (float) ($_SESSION['lastActionAt'] ?? 0);

    if ($secondsSinceLastAction < MIN_SECONDS_BETWEEN_ACTIONS) {
        return 'Even geduld: tussen twee tests zitten minimaal ' . MIN_SECONDS_BETWEEN_ACTIONS . ' seconden, om AFAS niet onnodig te belasten.';
    }

    return null;
}

/** @param array{take: int, skip: int, orderBy: string} $form */
function runAction(string $action, Config $config, array $form): ?ActionResult
{
    $runner = new TestRunner($config);

    return match ($action) {
        'oauth' => $runner->testOAuth(),
        'connector' => $runner->testConnector(
            $form['skip'],
            $form['take'],
            $form['orderBy'] === '' ? null : $form['orderBy'],
        ),
        'metadata' => $runner->viewMetadata(),
        default => null,
    };
}

function boundedInt(mixed $value, int $default, int $minimum, int $maximum): int
{
    $integer = filter_var($value, FILTER_VALIDATE_INT);

    if ($integer === false) {
        return $default;
    }

    return max($minimum, min($maximum, $integer));
}
