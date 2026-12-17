<?php

declare(strict_types=1);

namespace AfasTest;

use DateTimeImmutable;

/**
 * Runs the three tests of the interface. Every test starts with fresh clients,
 * so tokens and DPoP keys never outlive a single page request.
 */
final class TestRunner
{
    private const array DISPLAYED_CLAIMS = ['iss', 'aud', 'exp', 'iat', 'nbf', 'scope', 'cnf'];

    private const array TIMESTAMP_CLAIMS = ['exp', 'iat', 'nbf'];

    private const array PREFERRED_METADATA_COLUMNS = [
        'id',
        'fieldId',
        'label',
        'dataType',
        'length',
        'controlType',
        'decimals',
        'decimalsFieldId',
    ];

    public function __construct(private readonly Config $config)
    {
    }

    public function testOAuth(): ActionResult
    {
        [$http, $oauth, $afas] = $this->createClients();

        try {
            $token = $oauth->requestToken();
        } catch (AfasException $exception) {
            return $this->failed('oauth', $exception, $http, $oauth);
        }

        $tokenResponse = $oauth->lastTokenResponse;

        $data = [
            'token' => $this->describeToken($token, $oauth),
            'tokenResponse' => $tokenResponse,
            'tokenResponseBody' => $this->maskedTokenBody($tokenResponse),
            'clockSkewSeconds' => $this->clockSkewSeconds($tokenResponse),
            'apiCheck' => $this->checkApiAccess($afas),
        ];

        return new ActionResult('oauth', $data, $http->trace, $oauth->warnings);
    }

    public function testConnector(int $skip, int $take, ?string $orderBy): ActionResult
    {
        [$http, $oauth, $afas] = $this->createClients();

        try {
            $response = $afas->connectorRows($skip, $take, $orderBy);
        } catch (AfasException $exception) {
            return $this->failed('connector', $exception, $http, $oauth, $afas);
        }

        $json = $response->json() ?? [];
        $rows = $json['rows'] ?? null;
        $warnings = $oauth->warnings;

        if (! is_array($rows) || ! array_is_list($rows)) {
            $warnings[] = 'Het antwoord bevat geen lijst "rows". Bekijk de volledige JSON-response.';
            $rows = [];
        }

        $rows = array_values(array_filter($rows, is_array(...)));

        if ($orderBy === null) {
            $warnings[] = 'Er is geen sortering (orderbyfieldids) opgegeven. AFAS schrijft een sortering voor bij skip en take, anders kan de volgorde per aanroep verschillen. Kies een uniek veld uit "Metadata bekijken".';
        }

        $data = [
            'skip' => $skip,
            'take' => $take,
            'orderBy' => $orderBy,
            'rows' => $rows,
            'fields' => $this->describeFields($rows),
            'hasPreviousPage' => $skip > 0,
            'hasNextPage' => count($rows) === $take && $skip + $take <= AfasClient::MAX_SKIP,
            'response' => $response,
        ];

        return new ActionResult('connector', $data, $http->trace, $warnings);
    }

    public function viewMetadata(): ActionResult
    {
        [$http, $oauth, $afas] = $this->createClients();

        try {
            $response = $afas->connectorMetadata();
        } catch (AfasException $exception) {
            return $this->failed('metadata', $exception, $http, $oauth, $afas);
        }

        $json = $response->json() ?? [];
        $fields = $json['fields'] ?? null;
        $warnings = $oauth->warnings;

        if (! is_array($fields) || ! array_is_list($fields)) {
            $warnings[] = 'Het antwoord bevat geen lijst "fields". Bekijk de volledige JSON-response.';
            $fields = [];
        }

        $fields = array_values(array_filter($fields, is_array(...)));

        $data = [
            'general' => array_diff_key($json, ['fields' => true]),
            'fields' => $fields,
            'columns' => $this->metadataColumns($fields),
            'response' => $response,
        ];

        return new ActionResult('metadata', $data, $http->trace, $warnings);
    }

    /** @return array{HttpClient, OAuthClient, AfasClient} */
    private function createClients(): array
    {
        $http = new HttpClient($this->config->baseUrl());

        $oauth = new OAuthClient(
            $this->config,
            $http,
            $this->config->useDpop ? DpopKey::generate() : null,
        );

        return [$http, $oauth, new AfasClient($this->config, $oauth, $http)];
    }

    private function failed(
        string $action,
        AfasException $exception,
        HttpClient $http,
        OAuthClient $oauth,
        ?AfasClient $afas = null,
    ): ActionResult {
        Log::error("{$action}.failed", $exception->logContext());

        $data = [
            'linkCheck' => $afas === null ? null : $this->connectorLinkCheck($exception, $afas),
        ];

        return new ActionResult($action, $data, $http->trace, $oauth->warnings, $exception);
    }

    /**
     * Distinguishes "connector not linked to the app connector" from other causes
     * by asking AFAS which GetConnectors this client can reach.
     */
    private function connectorLinkCheck(AfasException $exception, AfasClient $afas): ?string
    {
        $response = $exception->response;

        if ($response === null) {
            return null;
        }

        if (! in_array($response->status, [404, 500], true)) {
            return null;
        }

        if (str_ends_with($response->path(), '/oauth/token')) {
            return null;
        }

        try {
            $metaInfo = $afas->availableConnectors()->json() ?? [];
        } catch (AfasException $metaInfoException) {
            Log::error('metainfo.failed', $metaInfoException->logContext());

            return null;
        }

        $getConnectors = $this->connectorList($metaInfo['getConnectors'] ?? []);
        $configured = $this->config->getConnector;
        $match = $this->findConnector($getConnectors, $configured);
        $count = count($getConnectors);

        if ($match === null) {
            return "Controle via /metainfo: GetConnector '{$configured}' staat niet in de lijst van {$count} GetConnector(en) die aan deze app connector gekoppeld zijn. Vraag de AFAS-beheerder om hem toe te voegen, of controleer de naam.";
        }

        if ($match['id'] !== $configured) {
            return "Controle via /metainfo: de GetConnector staat in de lijst als '{$match['id']}'. Gebruik exact die schrijfwijze in AFAS_GETCONNECTOR.";
        }

        return "Controle via /metainfo: GetConnector '{$configured}' is wel gekoppeld aan de app connector. De oorzaak ligt dus elders, bijvoorbeeld bij rechten, een blokkade of de parameters.";
    }

    /** @return array<string, mixed> */
    private function checkApiAccess(AfasClient $afas): array
    {
        try {
            $metaInfo = $afas->availableConnectors()->json() ?? [];
        } catch (AfasException $exception) {
            Log::error('metainfo.failed', $exception->logContext());

            return [
                'succeeded' => false,
                'error' => $exception,
            ];
        }

        $getConnectors = $this->connectorList($metaInfo['getConnectors'] ?? []);
        $info = is_array($metaInfo['info'] ?? null) ? $metaInfo['info'] : [];

        return [
            'succeeded' => true,
            'info' => array_filter($info, is_scalar(...)),
            'getConnectors' => $getConnectors,
            'match' => $this->findConnector($getConnectors, $this->config->getConnector),
        ];
    }

    /** @return list<array{id: string, description: string}> */
    private function connectorList(mixed $connectors): array
    {
        if (! is_array($connectors)) {
            return [];
        }

        $list = [];

        foreach ($connectors as $connector) {
            if (! is_string($connector['id'] ?? null)) {
                continue;
            }

            $list[] = [
                'id' => $connector['id'],
                'description' => is_string($connector['description'] ?? null) ? $connector['description'] : '',
            ];
        }

        return $list;
    }

    /**
     * @param list<array{id: string, description: string}> $connectors
     * @return array{id: string, description: string}|null
     */
    private function findConnector(array $connectors, string $name): ?array
    {
        return array_find($connectors, fn (array $connector): bool => strcasecmp($connector['id'], $name) === 0);
    }

    /** @return array<string, mixed> */
    private function describeToken(AccessToken $token, OAuthClient $oauth): array
    {
        $claims = $token->unverifiedClaims();
        $thumbprint = $oauth->dpopKey?->thumbprint();
        $boundThumbprint = $claims['cnf']['jkt'] ?? null;

        return [
            'type' => $token->type,
            'masked' => $token->masked(),
            'expiresIn' => $token->expiresIn,
            'expiresAt' => $token->expiresAt(),
            'isJwt' => $claims !== null,
            'claims' => $claims === null ? [] : $this->displayableClaims($claims),
            'otherClaimNames' => $claims === null ? [] : array_values(array_diff(array_keys($claims), self::DISPLAYED_CLAIMS)),
            'dpopRequested' => $oauth->usesDpop(),
            'dpopBound' => $token->isDpopBound(),
            'dpopThumbprint' => $thumbprint,
            'thumbprintMatches' => is_string($boundThumbprint) ? $boundThumbprint === $thumbprint : null,
        ];
    }

    /**
     * @param array<string, mixed> $claims
     * @return array<string, string>
     */
    private function displayableClaims(array $claims): array
    {
        $displayable = [];

        foreach (self::DISPLAYED_CLAIMS as $name) {
            if (! array_key_exists($name, $claims)) {
                continue;
            }

            $value = $claims[$name];

            $displayable[$name] = match (true) {
                in_array($name, self::TIMESTAMP_CLAIMS, true) && is_int($value) => date('Y-m-d H:i:s T', $value) . " ({$value})",
                is_scalar($value) => (string) $value,
                default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            };
        }

        return $displayable;
    }

    private function maskedTokenBody(HttpResponse $response): string
    {
        $json = $response->json();

        if ($json === null) {
            return Secrets::redact($response->body);
        }

        foreach (['access_token', 'refresh_token', 'id_token'] as $key) {
            if (! is_string($json[$key] ?? null)) {
                continue;
            }

            $json[$key] = Secrets::mask($json[$key], 6);
        }

        return (string) json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function clockSkewSeconds(HttpResponse $response): ?int
    {
        $date = $response->header('date');

        if ($date === null) {
            return null;
        }

        $serverTime = strtotime($date);

        if ($serverTime === false) {
            return null;
        }

        return $serverTime - (new DateTimeImmutable())->getTimestamp();
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array{name: string, types: list<string>, filled: int, example: mixed}>
     */
    private function describeFields(array $rows): array
    {
        $fields = [];

        foreach ($rows as $row) {
            foreach ($row as $name => $value) {
                $fields[$name] ??= [
                    'name' => (string) $name,
                    'types' => [],
                    'filled' => 0,
                    'example' => null,
                ];

                $type = $this->jsonType($value);

                if (! in_array($type, $fields[$name]['types'], true)) {
                    $fields[$name]['types'][] = $type;
                }

                if ($value === null || $value === '') {
                    continue;
                }

                $fields[$name]['filled']++;
                $fields[$name]['example'] ??= $value;
            }
        }

        return array_values($fields);
    }

    private function jsonType(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value) === 1 => 'string (datum/tijd)',
            is_string($value) => 'string',
            is_array($value) && array_is_list($value) => 'array',
            default => 'object',
        };
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @return list<string>
     */
    private function metadataColumns(array $fields): array
    {
        $present = [];

        foreach ($fields as $field) {
            foreach (array_keys($field) as $key) {
                $present[(string) $key] = true;
            }
        }

        $preferred = array_filter(self::PREFERRED_METADATA_COLUMNS, fn (string $column): bool => isset($present[$column]));
        $others = array_diff(array_keys($present), self::PREFERRED_METADATA_COLUMNS);

        return [...array_values($preferred), ...array_values($others)];
    }
}
