<?php

/*
 * Imitation of the AFAS Profit REST API for the tests, run with the PHP built-in server.
 * It follows the AFAS documentation for the token endpoint, DPoP (RFC 9449), GetConnectors
 * and metainfo, and checks DPoP proofs with an independent JWT library.
 *
 * Connector names trigger the error scenarios: NotLinked, Blocked, RateLimited, Maintenance;
 * any other unknown name gives a 404.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;

const CLIENT_ID = 'mock-client-id';
const CLIENT_SECRET = 'mock-client-secret-value';
const CONNECTOR = 'Test_Vacatures';

$stateDirectory = getenv('AFAS_MOCK_STATE_DIR') ?: sys_get_temp_dir();

define('NONCE_FILE', "{$stateDirectory}/nonce.txt");
define('TOKENS_FILE', "{$stateDirectory}/tokens.json");
define('REQUESTS_FILE', "{$stateDirectory}/requests.jsonl");
define('BASE_URL', "http://{$_SERVER['HTTP_HOST']}/ProfitRestServices");

$method = $_SERVER['REQUEST_METHOD'];
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$headers = array_change_key_case(getallheaders(), CASE_LOWER);
$rawBody = (string) file_get_contents('php://input');

file_put_contents(REQUESTS_FILE, json_encode([
    'method' => $method,
    'uri' => $_SERVER['REQUEST_URI'],
    'headers' => $headers,
    'body' => $rawBody,
]) . PHP_EOL, FILE_APPEND | LOCK_EX);

/**
 * @param string|array<string, mixed> $body
 * @param array<string, string> $extraHeaders
 */
function respond(int $status, string|array $body, array $extraHeaders = []): never
{
    http_response_code($status);
    header('Date: ' . gmdate('D, d M Y H:i:s') . ' GMT');

    foreach ($extraHeaders as $name => $value) {
        header("{$name}: {$value}");
    }

    if (is_array($body)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body);
        exit;
    }

    header('Content-Type: application/xml; charset=utf-8');
    echo $body;
    exit;
}

function currentNonce(): string
{
    if (! is_file(NONCE_FILE)) {
        rotateNonce();
    }

    return trim((string) file_get_contents(NONCE_FILE));
}

function rotateNonce(): void
{
    file_put_contents(NONCE_FILE, bin2hex(random_bytes(12)));
}

function base64Url(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

/** @return array{ok: bool, error?: string, detail?: string, jkt?: string} */
function verifyDpop(string $proof, string $method, string $url, ?string $accessToken): array
{
    $parts = explode('.', $proof);

    if (count($parts) !== 3) {
        return ['ok' => false, 'error' => 'invalid_dpop_proof', 'detail' => 'not a JWS'];
    }

    $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true);

    if (($header['typ'] ?? null) !== 'dpop+jwt') {
        return ['ok' => false, 'error' => 'invalid_dpop_proof', 'detail' => 'typ'];
    }

    if (($header['alg'] ?? null) !== 'ES256') {
        return ['ok' => false, 'error' => 'invalid_dpop_proof', 'detail' => 'alg'];
    }

    $jwk = $header['jwk'] ?? null;

    if (! is_array($jwk) || isset($jwk['d'])) {
        return ['ok' => false, 'error' => 'invalid_dpop_proof', 'detail' => 'jwk missing or private'];
    }

    try {
        $claims = (array) JWT::decode($proof, JWK::parseKey($jwk, 'ES256'));
    } catch (Throwable $exception) {
        return ['ok' => false, 'error' => 'invalid_dpop_proof', 'detail' => "signature: {$exception->getMessage()}"];
    }

    $problem = match (true) {
        ($claims['htm'] ?? null) !== $method => 'htm',
        ($claims['htu'] ?? null) !== $url => 'htu',
        abs(time() - (int) ($claims['iat'] ?? 0)) > 60 => 'iat',
        ! is_string($claims['jti'] ?? null) || strlen($claims['jti']) < 16 => 'jti',
        $accessToken !== null && ($claims['ath'] ?? null) !== base64Url(hash('sha256', $accessToken, true)) => 'ath',
        default => null,
    };

    if ($problem !== null) {
        return ['ok' => false, 'error' => 'invalid_dpop_proof', 'detail' => $problem];
    }

    if (($claims['nonce'] ?? null) !== currentNonce()) {
        return ['ok' => false, 'error' => 'use_dpop_nonce'];
    }

    $publicKey = json_encode(['crv' => $jwk['crv'], 'kty' => $jwk['kty'], 'x' => $jwk['x'], 'y' => $jwk['y']]);

    return ['ok' => true, 'jkt' => base64Url(hash('sha256', (string) $publicKey, true))];
}

/** @return array<string, array{type: string, jkt: ?string}> */
function issuedTokens(): array
{
    return is_file(TOKENS_FILE) ? json_decode((string) file_get_contents(TOKENS_FILE), true) : [];
}

/** @param array<string, string> $headers */
function requireAccessToken(array $headers, string $url): void
{
    $authorization = $headers['authorization'] ?? '';

    if ($authorization === '') {
        respond(401, '', ['WWW-Authenticate' => 'Bearer, DPoP algs="ES256"']);
    }

    [$scheme, $token] = array_pad(explode(' ', $authorization, 2), 2, '');
    $issued = issuedTokens()[$token] ?? null;

    if ($issued === null) {
        respond(401, '', ['WWW-Authenticate' => "{$scheme} error=\"invalid_token\""]);
    }

    if ($issued['type'] === 'Bearer') {
        if ($scheme !== 'Bearer') {
            respond(401, '', ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }

        return;
    }

    if ($scheme !== 'DPoP' || ! isset($headers['dpop'])) {
        respond(401, '', ['WWW-Authenticate' => 'DPoP error="invalid_token"']);
    }

    $check = verifyDpop($headers['dpop'], 'GET', $url, $token);

    if (! $check['ok']) {
        $extraHeaders = ['WWW-Authenticate' => "DPoP error=\"{$check['error']}\""];

        if ($check['error'] === 'use_dpop_nonce') {
            $extraHeaders['DPoP-Nonce'] = currentNonce();
        }

        respond(401, '', $extraHeaders);
    }

    if ($check['jkt'] !== $issued['jkt']) {
        respond(401, '', ['WWW-Authenticate' => 'DPoP error="invalid_token"']);
    }
}

/** @return list<array<string, mixed>> */
function vacancies(): array
{
    $rows = [];

    for ($id = 1; $id <= 12; $id++) {
        $rows[] = [
            'VacatureId' => $id,
            'Titel' => "Testvacature {$id}",
            'Omschrijving' => str_repeat("<p>Voorbeeldtekst voor vacature {$id}.</p>", 6),
            'Locatie' => $id % 2 === 0 ? 'Utrecht' : 'Zwolle',
            'UrenPerWeek' => 24.5 + $id,
            'Publicatiedatum' => sprintf('2026-11-%02dT00:00:00Z', $id),
            'Actief' => $id % 3 !== 0,
            'Contactpersoon' => $id % 4 === 0 ? null : 'Afdeling HR',
        ];
    }

    return $rows;
}

if ($method === 'POST' && $path === '/ProfitRestServices/oauth/token') {
    if (! str_starts_with($headers['content-type'] ?? '', 'application/x-www-form-urlencoded')) {
        respond(400, ['error' => 'invalid_request', 'error_description' => 'content type']);
    }

    parse_str($rawBody, $form);

    if (($form['grant_type'] ?? null) !== 'client_credentials') {
        respond(400, ['error' => 'unsupported_grant_type']);
    }

    if (($form['client_id'] ?? null) !== CLIENT_ID || ($form['client_secret'] ?? null) !== CLIENT_SECRET) {
        respond(400, ['error' => 'invalid_client', 'error_description' => 'Client authentication failed']);
    }

    $type = 'Bearer';
    $jkt = null;
    $expiresIn = 3600;

    if (isset($headers['dpop'])) {
        $check = verifyDpop($headers['dpop'], 'POST', BASE_URL . '/oauth/token', null);

        if (! $check['ok']) {
            $nonceHeader = $check['error'] === 'use_dpop_nonce' ? ['DPoP-Nonce' => currentNonce()] : [];

            respond(400, ['error' => $check['error'], 'error_description' => $check['detail'] ?? null], $nonceHeader);
        }

        $type = 'DPoP';
        $jkt = $check['jkt'];
        // Before Profit 9, AFAS returns expires_in as a string.
        $expiresIn = '3600';
    }

    $claims = [
        'iss' => BASE_URL,
        'aud' => 'ProfitRestServices',
        'iat' => time(),
        'exp' => time() + 3600,
        'client_id' => CLIENT_ID,
        'sub' => '12345.WEBUSER',
    ];

    if ($jkt !== null) {
        $claims['cnf'] = ['jkt' => $jkt];
    }

    $token = implode('.', [
        base64Url('{"alg":"RS256","typ":"JWT"}'),
        base64Url((string) json_encode($claims)),
        base64Url(random_bytes(64)),
    ]);

    $tokens = issuedTokens();
    $tokens[$token] = ['type' => $type, 'jkt' => $jkt];
    file_put_contents(TOKENS_FILE, json_encode($tokens), LOCK_EX);

    if ($jkt !== null) {
        // A new nonce forces the client through the 401 use_dpop_nonce retry on its first API call.
        rotateNonce();
    }

    respond(200, ['access_token' => $token, 'token_type' => $type, 'expires_in' => $expiresIn]);
}

if ($method !== 'GET') {
    respond(405, ['error' => 'method not allowed']);
}

requireAccessToken($headers, BASE_URL . substr($path, strlen('/ProfitRestServices')));

if ($path === '/ProfitRestServices/metainfo') {
    respond(200, [
        'updateConnectors' => [['id' => 'KnPerson', 'description' => 'Persoon']],
        'getConnectors' => [
            ['id' => CONNECTOR, 'description' => 'Vacatures'],
            ['id' => 'Blocked', 'description' => 'Geblokkeerde GetConnector'],
            ['id' => 'Profit_Functions', 'description' => 'Functies'],
        ],
        'customConnectors' => [],
        'info' => [
            'envid' => 'O12345AA',
            'appName' => 'Mock app connector',
            'group' => 'AuthorizationGroup 101 (12345.WEBUSER)',
            'tokenExpiry' => '0',
        ],
    ]);
}

if (preg_match('#^/ProfitRestServices/metainfo/get/([^/]+)$#', $path, $matches) === 1) {
    if (rawurldecode($matches[1]) !== CONNECTOR) {
        respond(404, '<error>Not found</error>');
    }

    respond(200, [
        'name' => CONNECTOR,
        'description' => 'Vacatures',
        'fields' => [
            ['id' => 'VacatureId', 'fieldId' => 'U001', 'dataType' => 'int', 'label' => 'Vacature', 'length' => 9, 'controlType' => 2, 'decimals' => 0, 'decimalsFieldId' => ''],
            ['id' => 'Titel', 'fieldId' => 'U002', 'dataType' => 'string', 'label' => 'Titel', 'length' => 255, 'controlType' => 1, 'decimals' => 0, 'decimalsFieldId' => ''],
            ['id' => 'UrenPerWeek', 'fieldId' => 'U003', 'dataType' => 'decimal', 'label' => 'Uren', 'length' => 9, 'controlType' => 3, 'decimals' => 2, 'decimalsFieldId' => '', 'values' => [['id' => '1', 'description' => 'Een']]],
        ],
    ]);
}

if (preg_match('#^/ProfitRestServices/connectors/([^/]+)$#', $path, $matches) === 1) {
    match (rawurldecode($matches[1])) {
        CONNECTOR => null,
        'NotLinked' => respond(500, [
            'externalMessage' => 'GetConnector niet ondersteund voor deze app of de gebruiker is niet geautoriseerd.',
            'errorNumber' => -2147180999,
            'profitLogReference' => 'ABCDEF0123456789',
        ]),
        'Blocked' => respond(500, [
            'externalMessage' => 'Deze GetConnector (definitie) is geblokkeerd.',
            'errorNumber' => -2147180999,
            'profitLogReference' => 'FEDCBA9876543210',
        ]),
        'RateLimited' => respond(429, '', ['Retry-After' => '30']),
        'Maintenance' => respond(503, ['retry_after' => 7200]),
        default => respond(404, '<error>Not found</error>'),
    };

    $rows = vacancies();
    $orderBy = $_GET['orderbyfieldids'] ?? null;

    if ($orderBy !== null) {
        $descending = str_starts_with($orderBy, '-');
        $field = ltrim(explode(',', $orderBy)[0], '-');

        if (! array_key_exists($field, $rows[0])) {
            respond(500, [
                'externalMessage' => "Connector-veld '{$field}' niet gevonden.",
                'errorNumber' => -1,
                'profitLogReference' => '0011223344556677',
            ]);
        }

        usort($rows, fn (array $first, array $second): int => $descending
            ? $second[$field] <=> $first[$field]
            : $first[$field] <=> $second[$field]);
    }

    $skip = (int) ($_GET['skip'] ?? 0);
    $take = (int) ($_GET['take'] ?? 100);

    respond(200, ['skip' => $skip, 'take' => $take, 'rows' => array_slice($rows, $skip, $take)]);
}

respond(404, '<error>Not found</error>');
